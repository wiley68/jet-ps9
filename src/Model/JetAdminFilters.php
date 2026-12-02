<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use DateTimeImmutable;
use Db;
use PrestaShop\Module\CreditJet\Form\CreditJetConfigurationType;
use Product;
use RuntimeException;
use Validate;

final class JetAdminFilters
{
    public function all(): array
    {
        $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'jet_kop` ORDER BY `id`', true, false);
        if (!is_array($rows)) {
            throw new RuntimeException('Could not read the interest filters.');
        }

        return $rows;
    }

    public function find(int $id): ?array
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'jet_kop` WHERE `id` = ' . $id, false);

        return $row ?: null;
    }

    public function save(array $data, int $shopId, ?int $id): array
    {
        $errors = $this->errors($data, $shopId);
        if ($errors) {
            return $errors;
        }

        return JetAdminWriteLock::run('filters', function (Db $db) use ($data, $id): array {
            $target = $data['jet_product_id'];
            $current = $id === null ? null : $this->find($id);
            if ($id !== null && $current === null) {
                return ['' => 'Филтърът вече не съществува.'];
            }
            // Existing rows keep their precedence even if historical data has duplicate targets.
            if ($current === null || $target !== $current['jet_product_id']) {
                $duplicate = $db->getValue('SELECT `id` FROM `' . _DB_PREFIX_ . 'jet_kop` WHERE `jet_product_id` = \''
                    . pSQL($target) . '\'', false);
                if ($duplicate) {
                    return ['jet_product_id' => 'Вече имате такъв филтър'];
                }
            }

            $row = array_map(static fn (string $value) => pSQL($value), $data);
            $saved = $id === null ? $db->insert('jet_kop', $row) : $db->update('jet_kop', $row, '`id` = ' . $id, 1);

            return $saved ? [] : ['' => 'Не можете да запишете филтъра.'];
        });
    }

    public function delete(int $id): bool
    {
        return JetAdminWriteLock::run('filters', static function (Db $db) use ($id): bool {
            return $db->delete('jet_kop', '`id` = ' . $id, 1) && $db->Affected_Rows() === 1;
        });
    }

    private function errors(array $data, int $shopId): array
    {
        $errors = [];
        $target = $data['jet_product_id'] ?? '';
        if ($target !== '*' && !$this->isShopProduct($target, $shopId)) {
            $errors['jet_product_id'] = 'Въведете ID на продукт от този магазин или *.';
        }
        if (!in_array($data['jet_product_percent'] ?? null, ['-1.00', ...CreditJetConfigurationType::REGULAR_RATES], true)) {
            $errors['jet_product_percent'] = 'Изберете допустим лихвен процент или „Не показвай бутона“.';
        }
        $terms = $data['jet_product_meseci'] ?? '';
        if (!is_string($terms) || strlen($terms) > 50
            || array_diff(explode('_', $terms), JetFinancialRules::allowedTerms(301))) {
            $errors['jet_product_meseci'] = 'Въведете допустими срокове, разделени с подчертаващо тире, например 3_6_12.';
        }
        $price = $data['jet_product_price'] ?? '';
        if (!is_string($price) || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $price)) {
            $errors['jet_product_price'] = 'Въведете неотрицателна сума с до два знака след десетичната точка.';
        }
        $start = $data['jet_product_start'] ?? '';
        $end = $data['jet_product_end'] ?? '';
        if (!$this->isDate($start)) {
            $errors['jet_product_start'] = 'Въведете валидна начална дата.';
        }
        if (!$this->isDate($end) || (!isset($errors['jet_product_start']) && $end < $start)) {
            $errors['jet_product_end'] = 'Въведете валидна крайна дата, която е на или след началната дата.';
        }

        return $errors;
    }

    private function isShopProduct(mixed $id, int $shopId): bool
    {
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id) || (float) $id > 4294967295) {
            return false;
        }
        $product = new Product((int) $id, false, null, $shopId);

        return Validate::isLoadedObject($product) && $product->isAssociatedToShop($shopId);
    }

    private function isDate(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
