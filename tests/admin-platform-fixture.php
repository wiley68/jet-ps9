<?php

declare(strict_types=1);

define('_DB_NAME_', 'jet_admin_fixture');
define('_DB_PREFIX_', 'fixture_');
define('__PS_BASE_URI__', '/shop/');

class Context
{
    public static object $current;

    public static function getContext(): object
    {
        return self::$current;
    }
}

class Shop
{
    public const CONTEXT_SHOP = 1;
    public const CONTEXT_GROUP = 2;

    public static function getContext(): int
    {
        return 4;
    }
}

class Module
{
    public static bool $configure = true;
    public static bool $view = true;
    public static int $id = 31;
    public static bool $opcEnabled = false;
    public static ?Module $opc = null;

    public static function isEnabled(string $name): bool
    {
        expect($name === 'ps_onepagecheckout', 'Unexpected module availability check.');
        return self::$opcEnabled;
    }

    public static function getInstanceByName(string $name): Module|false
    {
        expect($name === 'ps_onepagecheckout' && self::$opcEnabled, 'Inactive OPC was loaded.');
        return self::$opc ?? false;
    }

    public static function getModuleIdByName(string $name): int
    {
        expect($name === 'creditjet', 'Permission checked the wrong module.');
        return self::$id;
    }

    public static function getPermissionStatic(int $id, string $operation): bool
    {
        expect($id === self::$id && in_array($operation, ['view', 'configure'], true), 'Unexpected native module permission.');
        return self::${$operation};
    }
}

class Configuration
{
    public static array $settings = [];
    public static ?string $failAt = null;
    public static bool $simulateCache = false;
    private static ?array $cache = null;
    public static array $writeAttempts = [];

    public static function configurationIsLoaded(): bool
    {
        return true;
    }

    public static function isLangKey(string $key): bool
    {
        return false;
    }

    public static function hasKey(string $key): bool
    {
        return array_key_exists($key, self::$settings);
    }

    public static function get(string $key): mixed
    {
        $values = self::$simulateCache ? (self::$cache ??= self::$settings) : self::$settings;
        return $values[$key] ?? false;
    }

    public static function resetStaticCache(): void
    {
        self::$cache = null;
    }

    public static function updateValue(string $key, mixed $value, bool $html, int $group, int $shop): bool
    {
        expect(!$html && $group === 0 && $shop === 0, 'Settings must use native single-store scope.');
        expect(Db::$locked, 'A configuration write escaped the administrative lock.');
        self::$writeAttempts[] = $key;
        if (self::$simulateCache) {
            self::$cache[$key] = $value;
        }
        if ($key === self::$failAt) {
            return false;
        }
        self::$settings[$key] = $value;
        return true;
    }
}

class Db
{
    public static array $shops = [1];
    public static array $rows = [];
    public static int $floor = 0;
    public static bool $locked = false;
    public static bool $denyLocks = false;
    public static array $transactionLog = [];
    private static int $nextId = 1;
    private ?array $transaction = null;
    private int $affected = 0;

    public static function getInstance(): self
    {
        static $instance;

        return $instance ??= new self();
    }

    public function executeS(string $sql, bool $array, bool $cache): array
    {
        expect(!$cache, 'Admin reads used a cached database result.');
        return match ($sql) {
            'SELECT `id_shop` FROM `fixture_shop` WHERE `deleted` = 0 LIMIT 2' => array_map(
                static fn (int $id) => ['id_shop' => $id], array_slice(self::$shops, 0, 2)
            ),
            'SELECT * FROM `fixture_jet_kop` ORDER BY `id`' => array_values(self::$rows),
            default => throw new LogicException('Unexpected admin listing query.'),
        };
    }

    public function getRow(string $sql, bool $cache): array|false
    {
        expect(!$cache && preg_match('/FROM `fixture_jet_kop` WHERE `id` = ([0-9]+)$/', $sql, $match),
            'Unexpected read by filter ID.');
        return self::$rows[(int) $match[1]] ?? false;
    }

    public function getValue(string $sql, bool $cache): int|false
    {
        expect(!$cache, 'Admin reads used a cached database result.');
        if (str_starts_with($sql, 'SELECT GET_LOCK(')) {
            if (self::$denyLocks) {
                return 0;
            }
            expect(!self::$locked, 'Took an administrative lock twice.');
            self::$locked = true;
            return 1;
        }
        if (str_starts_with($sql, 'SELECT RELEASE_LOCK(')) {
            expect(self::$locked, 'Released an unheld administrative lock.');
            self::$locked = false;
            return 1;
        }
        if (preg_match("/FROM `fixture_jet_kop` WHERE `jet_product_id` = '([0-9*]+)'$/", $sql, $match)) {
            expect(self::$locked, 'Duplicate lookup must be serialized with the write.');
            foreach (self::$rows as $id => $row) {
                if ($row['jet_product_id'] === $match[1]) {
                    return $id;
                }
            }
            return false;
        }
        expect(preg_match("/FROM `fixture_jet_bank_counter` WHERE `merchant_scope` = '[a-f0-9]{64}'$/", $sql) === 1,
            'Unexpected administrative scalar query.');
        return self::$floor ?: false;
    }

    public function execute(string $sql, bool $cache): bool
    {
        expect(!$cache && self::$locked, 'Admin configuration transactions require the write lock.');
        self::$transactionLog[] = $sql;
        if ($sql === 'START TRANSACTION') {
            $this->transaction = Configuration::$settings;
        } elseif ($sql === 'ROLLBACK') {
            Configuration::$settings = $this->transaction;
            $this->transaction = null;
        } else {
            expect($sql === 'COMMIT', 'Unexpected administrative write query.');
            $this->transaction = null;
        }
        return true;
    }

    public function insert(string $table, array $row): bool
    {
        expect($table === 'jet_kop' && self::$locked, 'Unexpected filter insert.');
        $id = self::$nextId++;
        self::$rows[$id] = ['id' => $id] + $row;
        return true;
    }

    public function update(string $table, array $row, string $where, int $limit): bool
    {
        expect($table === 'jet_kop' && $limit === 1 && self::$locked && preg_match('/^`id` = ([0-9]+)$/', $where, $match),
            'Filter update is not scoped to one record.');
        self::$rows[(int) $match[1]] = ['id' => (int) $match[1]] + $row;
        return true;
    }

    public function delete(string $table, string $where, int $limit): bool
    {
        expect($table === 'jet_kop' && $limit === 1 && self::$locked && preg_match('/^`id` = ([0-9]+)$/', $where, $match),
            'Filter deletion is not scoped to one record.');
        $id = (int) $match[1];
        $this->affected = (int) isset(self::$rows[$id]);
        unset(self::$rows[$id]);
        return true;
    }

    public function Affected_Rows(): int
    {
        return $this->affected;
    }
}

class Product
{
    public function __construct(public int $id, bool $full, ?int $lang, int $shop)
    {
        expect($shop === 1, 'Product lookup escaped the active shop.');
        if (!in_array($id, [201, 202, 301], true)) {
            $this->id = 0;
        }
    }

    public function isAssociatedToShop(int $id): bool
    {
        return $id === 1 && in_array($this->id, [201, 202], true);
    }
}

class Validate
{
    public static function isLoadedObject(object $object): bool
    {
        return $object->id > 0;
    }
}

function pSQL(string $value): string
{
    return addslashes($value);
}
