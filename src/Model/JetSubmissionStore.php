<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Configuration;
use Db;
use DomainException;
use Order;
use Throwable;

class JetSubmissionStore
{
    private static array $localLocks = [];

    public function __construct(private ?Db $connection = null)
    {
    }

    public function find(string $key): ?array
    {
        $row = $this->db()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'jet_submission` WHERE ' . $this->predicate($key), false);

        return is_array($row) ? $row : null;
    }

    public function isManualCheckoutReceipt(Order $order): bool
    {
        $row = $this->db()->getRow('SELECT `order_ids` FROM `' . _DB_PREFIX_ . "jet_submission` WHERE `flow` = 'checkout'"
            . " AND `state` = 'completed' AND `delivery` = 'manual_registered' AND `order_reference` = '" . pSQL($order->reference) . "'"
            . ' AND `shop_id` = ' . (int) $order->id_shop . ' AND `cart_id` = ' . (int) $order->id_cart
            . ' AND `customer_id` = ' . (int) $order->id_customer, false);
        $ids = is_array($row) ? json_decode($row['order_ids'] ?? '[]', true) : [];

        return is_array($ids) && in_array((int) $order->id, $ids, true);
    }

    public function claim(string $key, array $fields): ?array
    {
        $db = $this->db();
        if (!$db->insert('jet_submission', $this->escape(['attempt_key' => $key, 'state' => 'claimed'] + $fields), true, false, Db::INSERT_IGNORE)) {
            throw new DomainException('submission_storage_error');
        }

        // A conflict on the cart key belongs to a different attempt and exposes no outcome.
        return $this->find($key);
    }

    public function transition(array $row, string $next, array $fields = []): array
    {
        $db = $this->db();
        $where = $this->predicate($row['attempt_key']) . " AND `state` = '" . pSQL($row['state']) . "'";
        if (!$db->update('jet_submission', $this->escape(['state' => $next] + $fields), $where, 1, true, false)
            || $db->Affected_Rows() !== 1) {
            throw new DomainException('submission_storage_error');
        }

        return ['state' => $next] + $fields + $row;
    }

    public function exclusive(string $key, callable $work): array
    {
        $db = $this->db();
        $lock = hash('sha256', _DB_NAME_ . ':' . _DB_PREFIX_ . ':' . $key);
        if (isset(self::$localLocks[$lock]) || (int) $db->getValue("SELECT GET_LOCK('$lock', 0)", false) !== 1) {
            return ['state' => 'processing'];
        }
        self::$localLocks[$lock] = true;
        try {
            return $work();
        } finally {
            unset(self::$localLocks[$lock]);
            $db->getValue("SELECT RELEASE_LOCK('$lock')", false);
        }
    }

    /** Reserve the next PS9 number and attach it to the application in one short transaction. */
    public function reserve(array $row, string $merchant): array
    {
        $db = $this->db();
        $scope = hash('sha256', $merchant);
        // Initialize under autocommit. Holding the duplicate-key lock while upgrading to
        // SELECT FOR UPDATE can deadlock multiple workers on an existing merchant row.
        if (!$db->insert('jet_bank_counter', ['merchant_scope' => $scope, 'next_number' => 1], false, false, Db::INSERT_IGNORE)) {
            throw new DomainException('counter_storage_error');
        }
        if (!$db->execute('START TRANSACTION', false)) {
            throw new DomainException('counter_storage_error');
        }
        try {
            $where = "`merchant_scope` = '$scope'";
            // Db::getValue appends LIMIT 1 after the query, which is invalid after FOR UPDATE.
            $locked = $db->executeS('SELECT `next_number` FROM `' . _DB_PREFIX_ . 'jet_bank_counter` WHERE ' . $where . ' FOR UPDATE', true, false);
            $floor = $locked[0]['next_number'] ?? false;
            $configured = Configuration::get('JET_COUNT');
            $number = max($this->number($floor), $this->number($configured));
            if (!$db->update('jet_bank_counter', ['next_number' => $number + 1], $where, 1, false, false)
                || !Configuration::updateValue('JET_COUNT', $number + 1)) {
                throw new DomainException('counter_storage_error');
            }
            $row = $this->transition($row, 'reserved', ['merchant_scope' => $scope, 'bank_number' => $number]);
            if (!$db->execute('COMMIT', false)) {
                throw new DomainException('counter_storage_error');
            }

            return $row;
        } catch (Throwable $error) {
            $db->execute('ROLLBACK', false);
            throw $error;
        }
    }

    private function db(): Db
    {
        return $this->connection ??= Db::getInstance();
    }

    private function predicate(string $key): string
    {
        return "`attempt_key` = '" . pSQL($key) . "'";
    }

    private function escape(array $fields): array
    {
        return array_map(static fn ($value) => is_string($value) ? pSQL($value, true) : $value, $fields);
    }

    private function number($value): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[0-9]{1,18}\z/', (string) $value)
            || (int) $value < 1 || (int) $value >= PHP_INT_MAX) {
            throw new DomainException('counter_storage_error');
        }

        return (int) $value;
    }
}
