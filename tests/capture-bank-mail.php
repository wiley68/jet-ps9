<?php

declare(strict_types=1);

// Runs one controller in its own process because the original controllers exit.
if (PHP_SAPI !== 'cli' || function_exists('mail')) {
    exit(1);
}

$scenario = $argv[1] ?? '';
if (!preg_match('/\A(product|cart|checkout)-(regular|card)\z/', $scenario, $selection)) {
    fwrite(STDERR, "Expected a Product, Cart or Checkout scenario with a regular or card channel.\n");
    exit(1);
}
[, $page, $channel] = $selection;
$currencyTest = ($argv[2] ?? '') === '--currency-test';

const FIXTURE_BANK = 'bank@example.invalid';
const FIXTURE_MERCHANT = 'merchant@example.invalid';
const FIXTURE_CUSTOMER = 'applicant@example.invalid';
const FIXTURE_EGN = '0001010003';
const FIXTURE_PHONE = '0000000000';

define('_PS_VERSION_', '9.2.1');
define('_PS_MODULE_DIR_', __DIR__ . '/');
define('_DB_PREFIX_', 'fixture_');
define('_DB_NAME_', 'fixture');
define('_COOKIE_KEY_', 'offline-fixture-key-for-signing-and-request-integrity');

class Configuration
{
    public static array $updates = [];
    public static ?string $failedCccWrite = null;
    public static array $settings = [
        'PS_CURRENCY_DEFAULT' => 17,
        'PS_CARRIER_DEFAULT' => 1,
        'PS_ROUND_TYPE' => Order::ROUND_ITEM,
        'PS_PRICE_ROUND_MODE' => 2,
        'JET_ID' => 'PS9-FIXTURE',
        'JET_COUNT' => 42,
        'JET_VNOSKI_DEFAULT' => 12,
        'JET_STATUS_IN' => 1,
        'JET_CARD_IN' => 1,
        'JET_CART_SHOW' => 1,
        'JET_GAP' => 0,
        'JET_Z1' => '',
        'JET_VNOSKA' => 1,
        'JET_MINPRICE' => 75,
        'JET_PURCENT' => 1.40,
        'JET_PURCENT_CARD' => 1.00,
        'JET_EMAIL' => FIXTURE_BANK,
        'PS_OS_PAYMENT' => 2,
        'PS_MAIL_METHOD' => 1,
        'PS_MAIL_TYPE' => 3,
        'PS_MAIL_SUBJECT_PREFIX' => true,
        'PS_SHOP_NAME' => 'Fixture shop',
        'PS_SHOP_EMAIL' => FIXTURE_MERCHANT,
        'PS_LANG_DEFAULT' => 1,
        'PS_TAX_ADDRESS_TYPE' => 'id_address_delivery',
        'PS_COUNTRY_DEFAULT' => 1,
        'PS_GUEST_GROUP' => 2,
    ];

    public static function get(string $key, $language = null, $group = null, $shop = null): mixed
    {
        return self::$settings[$key] ?? false;
    }

    public static function getMultiple(array $keys, $language = null, $group = null, $shop = null): array
    {
        return array_combine($keys, array_map(self::get(...), $keys));
    }

    public static function updateValue(string $key, mixed $value, bool $html = false, $group = null, $shop = null): bool
    {
        if (in_array($key, ['PS_CCCJS_VERSION', 'PS_CCCCSS_VERSION'], true) && [$group, $shop] !== [1, 1]) {
            throw new LogicException('Expected the Single Shop CCC configuration scope.');
        }
        if ($key === self::$failedCccWrite) {
            return false;
        }
        self::$updates[] = $key;
        self::$settings[$key] = $value;
        return true;
    }

    public static function deleteByName(string $key): bool { unset(self::$settings[$key]); return true; }
    public static function isCatalogMode(): bool { return (bool) self::get('PS_CATALOG_MODE'); }
}

class FixtureFeatureFlagSettings
{
    public const FEATURE_FLAG_IMPROVED_SHIPMENT = 'improved_shipment';
}
class_alias(FixtureFeatureFlagSettings::class, 'PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings');

class Cache
{
    public static function clean(string $key): void {}
}

class Tools
{
    public static ?string $redirect = null;
    public static function getValue(string $key, mixed $default = false): mixed
    {
        return $_POST[$key] ?? $_GET[$key] ?? $default;
    }

    public static function isSubmit(string $key): bool
    {
        return isset($_POST[$key]) || isset($_GET[$key]);
    }

    public static function getToken(): string
    {
        return 'fixture-token';
    }

    public static function ps_round(float $value, int $precision): float
    {
        return round($value, $precision, (int) Configuration::get('PS_PRICE_ROUND_MODE') - 1);
    }

    public static function redirect(string $url): never
    {
        self::$redirect = $url;
        exit;
    }
}

class PrestaShopLogger
{
    public static array $entries = [];
    public static bool $fail = false;

    public static function addLog(string $message, int $severity, ?int $errorCode, string $objectType,
        ?int $objectId, bool $allowDuplicate = false): bool
    {
        self::$entries[] = [$message, $severity, $objectType, $objectId, $allowDuplicate];
        if (self::$fail) {
            throw new RuntimeException('fixture logger failure');
        }

        return true;
    }
}

class Module
{
    public static PaymentModule $fixtureModule;

    public static function getPaymentModules(): array
    {
        return [['name' => 'creditjet']];
    }

    public static function getInstanceByName(string $name): PaymentModule
    {
        return self::$fixtureModule;
    }
}

class PaymentModule extends Module
{
    public static array $orders = [];
    public static int $installCalls = 0;
    protected array $_errors = [];
    public int $id = 31;
    public string $name = 'creditjet';
    public object $context;
    public string $displayName = 'Fixture financing';
    public int $currentOrder = 0;

    public function install(): bool { ++self::$installCalls; return true; }
    public function uninstall(): bool { return true; }
    public function getErrors(): array { return $this->_errors; }
    public function registerHook(string $hook): bool { return true; }
    public function isRegisteredInHook(string $hook): bool { return !FixtureLifecycle::$failure['hook']; }
    public function get(string $service): object
    {
        return new class {
            public function isEnabled(string $flag): bool { return FixtureLifecycle::$r1['shipmentMode'] ?? false; }
        };
    }

    public function validateOrder(mixed ...$arguments): bool
    {
        return FixtureLifecycle::validateOrder($this, $arguments);
    }

    public function fetch(string $template): string
    {
        return $template;
    }
}

class ModuleFrontController
{
    public object $context;
    public PaymentModule $module;
    public array $errors = [];
    public array $success = [];

    public function initContent() {}

    public function redirectWithNotifications(string $url): never
    {
        Tools::redirect($url);
    }

    public function isXmlHttpRequest(): bool
    {
        return true;
    }
}

class Product
{
    public const CUSTOMIZE_TEXTFIELD = 1;
    public static array $priceRequests = [];
    public static array $purchasability = [];
    public static float $eurUnitPrice = 179.45;
    public static ?float $eurUnitNetPrice = null;
    public string $name;
    public static array $names = [];
    public int $id_category_default;
    public bool $active = true;
    public bool $available_for_order = true;
    public bool $is_virtual = false;
    public int $minimal_quantity = 1;

    public function __construct(public int $id, bool $full = false, ?int $lang = null, ?int $shop = null)
    {
        [$this->name, $this->id_category_default] = match ($id) {
            1 => ['Тестов модел', 31],
            201 => ['Тестова лампа', 31],
            202 => ['Тестова поставка', 32],
            default => ['', 0],
        };
        $this->name = self::$names[$id] ?? $this->name;
        $this->active = self::$purchasability['active'] ?? true;
        $this->available_for_order = self::$purchasability['available'] ?? true;
        $this->is_virtual = self::$purchasability['virtual'] ?? false;
        $this->minimal_quantity = self::$purchasability['minimum'] ?? 1;
        if ($this->id_category_default === 0) {
            $this->id = 0;
        }
    }

    public function hasAttributes(): bool { return in_array($this->id, [1, 201], true); }
    public function isAssociatedToShop(int $shop): bool { return $shop > 0; }
    public function getRequiredCustomizableFields(): array { return self::$purchasability['required'] ?? []; }
    public function checkAccess(int $customer): bool { return self::$purchasability['access'] ?? true; }
    public static function isAvailableWhenOutOfStock(int $mode): bool { return $mode === 1; }
    public static function flushPriceCache(): void {}

    public static function getPriceStatic(int $id, bool $tax, ?int $combinationId, int $quantity, object $context): float
    {
        self::$priceRequests[] = [$id, $tax, $combinationId, $quantity, $context->currency->iso_code];
        return $context->currency->iso_code === 'EUR'
            ? ($tax ? self::$eurUnitPrice : self::$eurUnitNetPrice ?? self::$eurUnitPrice) : 901.00;
    }
}

class ProductAttribute
{
    public static function getAttributeMinimalQty(int $attribute): int { return Product::$purchasability['minimum'] ?? 1; }
}

class StockAvailable
{
    public static function outOfStock(int $id, int $shop): int { return Product::$purchasability['backorder'] ?? 0; }
    public static function getQuantityAvailableByProduct(int $id, int $attribute, int $shop): int { return Product::$purchasability['stock'] ?? PHP_INT_MAX; }
}

class Pack
{
    public static function isPack(int $id): bool { return isset(Product::$purchasability['packStock']); }
    public static function getQuantity(int $id, int $attribute): int { return Product::$purchasability['packStock']; }
}

class Combination
{
    public int $id_product = 201;

    public function __construct(public int $id, ?int $lang, int $shop)
    {
        $this->id_product = match ($id) {
            1 => 1,
            701, 702 => 201,
            default => 202,
        };
    }

    public function isAssociatedToShop(int $shop): bool { return $shop > 0; }
}

class Address
{
    public static int $owner = 51;
    public static array $invalid = [];
    public static array $taxContext = ['id_country' => 1, 'postcode' => '1000'];
    public static array $creates = [];
    public static array $records = [];
    public int $id_customer;
    public int $id_country = 1;
    public string $address1 = 'ул. Примерна 1';
    public string $firstname = '';
    public string $lastname = '';
    public string $city = '';
    public string $postcode = '';
    public string $alias = '';
    public string $phone = FIXTURE_PHONE;
    public string $phone_mobile = '';

    public function __construct(public int $id = 0)
    {
        $this->id_customer = self::$owner;
        foreach (self::$records[$id] ?? [] as $field => $value) {
            $this->$field = $value;
        }
    }

    public static function isValid(int $id): bool { return ($id === 61 || isset(self::$records[$id])) && !in_array($id, self::$invalid, true); }
    public static function isCountryActiveById(int $id): bool { return self::isValid($id); }
    public static function getCountryAndState(int $id): array { return self::$taxContext; }
    public static function dniRequired(int $id): bool { return false; }
    public function add(): bool
    {
        if (FixtureLifecycle::$failure['address']) return false;
        $this->id = 62 + count(self::$records);
        self::$records[$this->id] = self::$creates[] = get_object_vars($this);

        return true;
    }
}

class ConditionsToApproveFinder
{
    public static array $conditions = [];

    public function __construct(object $context, object $translator) {}
    public function getConditionsToApproveForTemplate(): array { return self::$conditions; }
}

class Category
{
    public static array $names = [];
    public string $name;

    public function __construct(int $id, int $lang)
    {
        $this->name = self::$names[$id] ?? match ($id) {
            31 => 'Осветление',
            32 => 'Аксесоари',
        };
    }
}

class ObjectModel
{
    public const TYPE_STRING = 1;
    public const TYPE_FLOAT = 2;
    public const TYPE_DATE = 3;
}

class DbQuery
{
    private array $conditions = [];
    private string $field;
    private string $table;
    private string $order;

    public function select(string $field): void { $this->field = $field; }
    public function from(string $table): void { $this->table = $table; }
    public function where(string $condition): void { $this->conditions[] = $condition; }
    public function orderBy(string $order): void { $this->order = $order; }

    public function __toString(): string
    {
        return "SELECT {$this->field} FROM {$this->table} WHERE " . implode(' AND ', $this->conditions) . " ORDER BY {$this->order}";
    }
}

function pSQL(string $value): string
{
    return addslashes($value);
}

class Db
{
    public const INSERT_IGNORE = 2;
    public static array $inserts = [];
    public static array $promotions = [];
    public static array $shops = [1];
    public static ?string $shopLookupFailure = null;
    public static array $attributeNames = [];
    public static array $promotionRequests = [];
    public static array $submissions = [];
    public static array $counters = [];
    public static array $locks = [];
    private int $affected = 0;
    private ?array $transaction = null;

    public static function getInstance(): self
    {
        return new self();
    }

    public function execute(string $sql, bool $cache = true): bool
    {
        if ($sql === 'START TRANSACTION') {
            $this->transaction = [self::$submissions, self::$counters, Configuration::$settings];
        } elseif ($sql === 'COMMIT') {
            $this->transaction = null;
        } elseif ($sql === 'ROLLBACK') {
            [self::$submissions, self::$counters, Configuration::$settings] = $this->transaction;
            $this->transaction = null;
        } elseif ($sql === 'DROP TABLE IF EXISTS `fixture_jet_submission`') {
            self::$submissions = [];
        } elseif ($sql === 'DROP TABLE IF EXISTS `fixture_jet_bank_counter`') {
            self::$counters = [];
        } elseif (!preg_match('/\A(?:CREATE TABLE IF NOT EXISTS|DROP TABLE IF EXISTS) `fixture_jet_(?:kop|submission|bank_counter)`/', $sql)) {
            throw new LogicException('Unexpected SQL execution in the fixture.');
        }

        return true;
    }

    public function query(string $sql): object
    {
        $pattern = "/^SELECT jet_product_percent FROM jet_kop WHERE jet_product_id = '([\d_*]+)'"
            . " AND FIND_IN_SET\((\d+), REPLACE\(jet_product_meseci, '_', ','\)\)"
            . " AND ([\d.]+) >= jet_product_price AND jet_product_start <= CURDATE\(\)"
            . " AND jet_product_end >= CURDATE\(\) ORDER BY id ASC$/D";
        if (!preg_match($pattern, $sql, $match)) {
            throw new LogicException('Unexpected promotion query in the fixture.');
        }
        [, $key, $term, $principal] = $match;
        self::$promotionRequests[] = [$key, (int) $term, (float) $principal];
        $date = '2026-01-15';
        $rows = array_filter(self::$promotions, static function (array $row) use ($key, $term, $principal, $date): bool {
            return $row['product'] === $key
                && in_array((int) $term, $row['terms'], true)
                && $principal >= $row['minimum']
                && $row['start'] <= $date
                && $row['end'] >= $date;
        });
        usort($rows, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);
        $row = $rows ? ['jet_product_percent' => $rows[0]['rate']] : null;

        return new class ($row) {
            public function __construct(private ?array $row) {}
            public function fetch_assoc(): ?array { return $this->row; }
        };
    }

    public function executeS(string $sql, bool $array = true, bool $cache = true): array|false
    {
        if ($sql === 'SELECT `id_shop` FROM `fixture_shop` WHERE `deleted` = 0 LIMIT 2') {
            if ($cache || self::$shopLookupFailure === 'exception') {
                throw new RuntimeException('Fixture shop lookup unavailable.');
            }
            if (self::$shopLookupFailure === 'false') {
                return false;
            }
            $rows = [];
            foreach (self::$shops as $shop) {
                if (is_int($shop)) {
                    $rows[] = ['id_shop' => $shop];
                } elseif (!$shop['deleted']) {
                    $rows[] = ['id_shop' => $shop['id_shop']];
                }
            }

            return array_slice($rows, 0, 2);
        }
        if (preg_match('/FROM `fixture_order_carrier` WHERE `id_order` = (\d+)/', $sql, $matches)) {
            return array_values(array_filter(FixtureLifecycle::$orderCarriers,
                static fn (array $row): bool => $row['id_order'] === (int) $matches[1]));
        }
        if (preg_match('/FROM `fixture_order_(detail|cart_rule)` WHERE `id_order` = (\d+)/', $sql, $matches)) {
            return Order::$records[(int) $matches[2]][$matches[1] === 'detail' ? 'detail' : 'rules'] ?? [];
        }
        if (str_contains($sql, 'AS `text`')) {
            $type = str_contains($sql, '`fixture_message`') ? 'comment' : 'customization';
            $field = FixtureLifecycle::$r1['text'][$type] ?? null;
            if ($field !== null && preg_match('/`id_cart` = 81\b/', $sql)) {
                return [['text' => $field]];
            }
            return [];
        }
        if (str_contains($sql, '`fixture_address`')) {
            preg_match("/id_customer` = (\d+) AND `alias` = '([^']+)'/", $sql, $matches);
            $rows = [];
            foreach (Address::$records as $address) {
                if ($address['id_customer'] === (int) $matches[1] && $address['alias'] === $matches[2]) $rows[] = ['id_address' => $address['id']];
            }
            return $rows;
        }
        if (str_contains($sql, '`fixture_jet_bank_counter`') && str_ends_with($sql, 'FOR UPDATE')) {
            if ($this->transaction === null) throw new LogicException('Counter read must hold a transaction.');
            return [['next_number' => self::$counters[$this->key($sql, 'merchant_scope')]]];
        }
        if (preg_match('/FROM `fixture_orders` WHERE `id_cart` = (\d+)/', $sql, $matches)) {
            $rows = array_filter(Order::$records, static fn (array $row) => $row['id_cart'] === (int) $matches[1]);
            return array_map(static fn (int $id) => ['id_order' => $id], array_keys($rows));
        }
        if (!preg_match('/WHERE pa\.id_product_attribute = (\d+)/', $sql, $matches)) {
            throw new LogicException('Unexpected query in the fixture.');
        }

        $names = self::$attributeNames[$matches[1]] ?? match ($matches[1]) {
            '701' => ['Синьо', 'Матов'],
            default => [],
        };

        return array_map(static fn ($name): array => ['attribute_name' => $name], $names);
    }

    public function insert(string $table, array $row, bool $nulls = false, bool $cache = true, int $type = 0): bool
    {
        if ($table === 'jet_submission') {
            if (FixtureLifecycle::$failure['claim']) return false;
            foreach (self::$submissions as $other) {
                if ($other['attempt_key'] === $row['attempt_key'] || ($row['cart_scope'] !== null && $row['cart_scope'] === $other['cart_scope'])) return true;
            }
            self::$submissions[$row['attempt_key']] = $row + [
                'customer_id' => 0, 'address_id' => 0, 'bank_number' => null, 'merchant_scope' => null, 'delivery' => null,
            ];
            if (FixtureLifecycle::$duringClaim) (FixtureLifecycle::$duringClaim)();
            return true;
        }
        if ($table === 'jet_bank_counter') {
            if (FixtureLifecycle::$failure['counter']) return false;
            self::$counters[$row['merchant_scope']] ??= $row['next_number'];
            return true;
        }
        self::$inserts[] = [$table, $row];
        return true;
    }

    public function getRow(string $sql, bool $cache = true): array|false
    {
        if (str_contains($sql, '`fixture_address`') && preg_match('/`id_address` = (\d+)/', $sql, $matches)) {
            return (Address::$records[(int) $matches[1]] ?? []) + Address::$taxContext;
        }
        if (str_contains($sql, "`flow` = 'checkout'")) {
            foreach (self::$submissions as $row) {
                if ($row['flow'] === 'checkout' && $row['state'] === 'completed' && $row['delivery'] === 'manual_registered'
                    && $row['order_reference'] === $this->key($sql, 'order_reference')
                    && str_contains($sql, '`shop_id` = ' . $row['shop_id']) && str_contains($sql, '`cart_id` = ' . $row['cart_id'])
                    && str_contains($sql, '`customer_id` = ' . $row['customer_id'])) {
                    return ['order_ids' => $row['order_ids']];
                }
            }
            return false;
        }
        $key = $this->key($sql, 'attempt_key');
        return self::$submissions[$key] ?? false;
    }

    public function getValue(string $sql, bool $cache = true): mixed
    {
        if (str_contains($sql, '`fixture_order_payment`')) {
            $reference = $this->key($sql, 'order_reference');
            return array_sum(array_map(static fn ($row): int => $row['reference'] === $reference ? count($row['payments']) : 0, Order::$records));
        }
        if (preg_match("/GET_LOCK\('([a-f0-9]+)'/", $sql, $matches)) {
            if (isset(self::$locks[$matches[1]])) return 0;
            self::$locks[$matches[1]] = true;
            return 1;
        }
        if (preg_match("/RELEASE_LOCK\('([a-f0-9]+)'/", $sql, $matches)) {
            unset(self::$locks[$matches[1]]);
            return 1;
        }
        if (str_contains($sql, '`fixture_order_state`')) return array_key_first(OrderState::$records);
        if (preg_match('/FROM `fixture_orders` WHERE `id_order` = (\d+) AND `id_cart` = (\d+) AND `id_shop` = (\d+)/', $sql, $matches)) {
            $order = Order::$records[(int) $matches[1]] ?? [];
            return ($order['id_cart'] ?? null) === (int) $matches[2] && $order['id_shop'] === (int) $matches[3]
                && $order['module'] === 'creditjet' && $order['reference'] === $this->key($sql, 'reference');
        }
        if (str_contains($sql, '`fixture_jet_bank_counter`')) return self::$counters[$this->key($sql, 'merchant_scope')] ?? false;
        throw new LogicException('Unexpected fixture scalar read.');
    }

    public function update(string $table, array $data, string $where, int $limit = 0, bool $nulls = false, bool $cache = true): bool
    {
        $this->affected = 0;
        if ($table === 'jet_bank_counter') {
            self::$counters[$this->key($where, 'merchant_scope')] = $data['next_number'];
        } elseif ($table === 'jet_submission') {
            $key = $this->key($where, 'attempt_key');
            if ($data['state'] === 'dispatching' && FixtureLifecycle::$failure['before_dispatch']) return false;
            if ($data['state'] === 'notifying' && FixtureLifecycle::$failure['after_delivery']) return false;
            if ($data['state'] === 'finalizing' && (FixtureLifecycle::$failure['after_notices'] ?? false)) return false;
            if (self::$submissions[$key]['state'] !== $this->key($where, 'state')) return true;
            self::$submissions[$key] = array_map(static fn ($value) => is_string($value) ? stripslashes($value) : $value, $data) + self::$submissions[$key];
            if ($data['state'] === 'prepared') FixtureLifecycle::changeCart('after_preparation');
            if ($data['state'] === 'order_created') FixtureLifecycle::changeCart('after_creation');
        } else {
            throw new LogicException('Unexpected fixture row update.');
        }
        $this->affected = 1;
        return true;
    }

    public function Affected_Rows(): int { return $this->affected; }

    private function key(string $sql, string $field): string
    {
        if (!preg_match("/\x60$field\x60 = '([^']+)'/", $sql, $matches)) throw new LogicException('Missing fixture lookup key.');
        return $matches[1];
    }
}

class Customer
{
    public static bool $logged = false;
    public static array $creates = [];
    public static array $records = [];
    public string $firstname = 'Примерно';
    public string $lastname = 'Лице';
    public string $email = FIXTURE_CUSTOMER;
    public string $secure_key = 'fixture-customer-key';
    public string $passwd = '';
    public int $is_guest = 0;
    public int $active = 1;
    public int $id_default_group = 0;
    public int $id_lang = 1;
    public int $id_shop = 1;
    public int $id_shop_group = 1;

    public function __construct(public int $id = 0)
    {
        foreach (self::$records[$id] ?? [] as $field => $value) {
            $this->$field = $value;
        }
    }

    public function isLogged(bool $withGuest = false): bool
    {
        return $this->id === 51 && self::$logged && (!$this->is_guest || $withGuest);
    }

    public function getAddresses(int $lang): array
    {
        return [['id_address' => 61, 'phone' => FIXTURE_PHONE]];
    }

    public function add(): bool
    {
        if (FixtureLifecycle::$failure['guest']) return false;
        $this->id = 52 + count(self::$records);
        $this->secure_key = 'fixture-guest-' . $this->id;
        self::$records[$this->id] = get_object_vars($this);
        self::$creates[] = array_diff_key(self::$records[$this->id], ['passwd' => true, 'secure_key' => true]);

        return true;
    }
}

class CartRule
{
    public const FILTER_ACTION_ALL = 1;
    public static function cleanCache(): void {}
}

class Cart
{
    public const BOTH = 3;
    public const ONLY_PRODUCTS = 1;
    public const ONLY_DISCOUNTS = 2;
    public const ONLY_SHIPPING = 5;
    public const ONLY_WRAPPING = 6;
    public static array $effects = [];
    public static array $carts = [];
    public static array $priceRequests = [];
    public int $id = 0;
    public int $id_currency = 17;
    public int $id_shop = 1;
    public int $id_shop_group = 1;
    public int $id_carrier = 0;
    public int $id_guest = 35;
    public string $secure_key = 'fixture-customer-key';
    public string $delivery_option = '';
    public int $recyclable = 0;
    public int $gift = 0;
    public string $gift_message = '';
    public int $id_lang = 1;
    public int $id_customer = 51;
    public int $id_address_delivery = 61;
    public int $id_address_invoice = 61;
    public float $total = 449.35;
    public ?array $products = null;
    public array $totals = [];
    public array $rules = [];
    public bool $virtual = false;
    private ?array $productCarriers = null;

    public function __construct(int $id = 0)
    {
        if (isset(self::$carts[$id])) {
            foreach (get_object_vars(self::$carts[$id]) as $field => $value) {
                $this->$field = $value;
            }
        }
    }

    public function getAssociatedLanguage(): Language { return new Language($this->id_lang); }

    public function getOrderTotal(bool $withTax, int $type): float
    {
        self::$priceRequests[] = [$this->id_currency, $withTax, $type];
        if ($this->id_currency !== Currency::IDS['EUR']) {
            return 901.00;
        }
        if (FixtureLifecycle::$failure['shipping_change'] && $this->id_customer === 52 && in_array($type, [self::BOTH, self::ONLY_SHIPPING], true)) {
            return ($type === self::BOTH ? $this->total : 0) + 10;
        }
        return $this->totals[$type][(int) $withTax] ?? match ($type) {
            self::BOTH => round($this->total, 2),
            self::ONLY_PRODUCTS => array_sum(array_column($this->getProducts(false), $withTax ? 'total_wt' : 'total')),
            default => 0.0,
        };
    }

    public function getProducts(bool $refresh): array
    {
        $rows = $this->products ?? [
            ['id_product' => 201, 'id_category_default' => 31, 'id_product_attribute' => 701, 'cart_quantity' => 2, 'price_wt' => 179.45],
            ['id_product' => 202, 'id_category_default' => 32, 'id_product_attribute' => 0, 'cart_quantity' => 1, 'price_wt' => 90.45],
        ];
        return array_map(static function (array $row): array {
            $row['price'] ??= $row['price_wt'];
            $row['total'] ??= $row['price'] * $row['cart_quantity'];
            $row['total_wt'] ??= $row['price_wt'] * $row['cart_quantity'];
            return $row;
        }, $rows);

    }

    public function getCartRules(int $filter, bool $autoAdd): array
    {
        if ($autoAdd) {
            self::$effects[] = 'autoAddCartRules';
        }
        return $this->rules;
    }

    public function add(): bool
    {
        if (FixtureLifecycle::$failure['cart_create']) return false;
        $this->id = max([81, ...array_keys(self::$carts)]) + 1;
        $this->total = 0;
        $this->products = [];
        $this->productCarriers = FixtureLifecycle::$productCarriers;
        self::$carts[$this->id] = $this;
        self::$effects[] = ['add', $this->id_currency];
        return true;
    }

    public function updateQty(int $quantity, int $product, ?int $combination, mixed ...$arguments): bool
    {
        if (FixtureLifecycle::$r1['globalCart'] ?? false) {
            $active = Module::$fixtureModule->context->cart;
            FixtureLifecycle::$observedCart[] = [$this->id, $active->id, Module::$fixtureModule->context->customer->id];
            // Mirrors Core's CartRule::autoRemoveFromCart(null).
            $active->rules = [];
            if ($exception = FixtureLifecycle::$r1['productException'] ?? false) {
                throw new RuntimeException(is_string($exception) ? $exception : 'fixture native quantity exception');
            }
        }
        if (FixtureLifecycle::$failure['cart_update']) return false;
        self::$effects[] = ['quantity', $quantity, $product, $combination];
        $this->products[] = FixtureLifecycle::$productLine + ['id_product' => $product, 'id_product_attribute' => $combination ?? 0,
            'cart_quantity' => $quantity, 'price_wt' => Product::$eurUnitPrice, 'price' => Product::$eurUnitNetPrice ?? Product::$eurUnitPrice];
        $this->totals = FixtureLifecycle::$productTotals;
        $this->total += $quantity * Product::$eurUnitPrice;
        $this->virtual = Product::$purchasability['virtual'] ?? false;

        return true;
    }

    public function update(): bool
    {
        self::$effects[] = ['update', $this->id];
        if (FixtureLifecycle::$failure['cart_update']) return false;
        self::$carts[$this->id] = $this;
        return true;
    }

    public static function resetStaticCache(): void
    {
        if ((FixtureLifecycle::$r1['change'][0] ?? null) === 'before_snapshot'
            && in_array('capture', array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6), 'function'), true)) {
            FixtureLifecycle::changeCart('before_snapshot');
        }
    }
    public function clearCache(): void {}
    public function setTaxCalculationMethod(): void {}
    public function setFieldsToUpdate(array $fields): void {}

    public function orderExists(): bool
    {
        return (bool) array_filter(Order::$records, fn (array $row) => $row['id_cart'] === $this->id);
    }

    public function getDeliveryOption($country = null, bool $dontAutoSelect = false, bool $useCache = true): array|false
    {
        if ($this->productCarriers === null) {
            return $this->delivery_option !== '' ? json_decode($this->delivery_option, true) : [$this->id_address_delivery => $this->id_carrier . ','];
        }

        $choices = $this->getDeliveryOptionList()[$this->id_address_delivery] ?? [];
        $saved = json_decode($this->delivery_option, true);
        $key = $saved[$this->id_address_delivery] ?? null;
        if (isset($choices[$key])) {
            return $saved;
        }
        if ($dontAutoSelect) {
            return false;
        }
        if (!$choices) {
            return [];
        }
        $default = Configuration::get('PS_CARRIER_DEFAULT') . ',';

        return [$this->id_address_delivery => isset($choices[$default]) ? $default : array_key_first($choices)];
    }

    public function getDeliveryOptionList(mixed ...$arguments): array
    {
        if ($this->productCarriers !== null) {
            $choices = [];
            foreach ($this->productCarriers as $carrier) {
                $choices[$carrier . ','] = ['carrier_list' => [$carrier => ['package_list' => [0]]]];
            }

            return $choices ? [$this->id_address_delivery => $choices] : [];
        }
        $options = [];
        foreach ($this->getDeliveryOption() as $id => $option) $options[$id][$option] = [];
        return $options;
    }

    public function getNbOfPackages(): int
    {
        return FixtureLifecycle::$predictedSplit ? 2 : 1;
    }

    public function newCalculator(array $products, array $rules, ?int $carrier): object
    {
        return new class ($rules) {
            public function __construct(private array $rules) {}
            public function processCalculation(): void {}
            public function getCartRulesData(): array
            {
                return array_map(static fn (array $rule) => new class ($rule) {
                    public function __construct(private array $rule) {}
                    public function getCartRule(): object
                    {
                        return (object) ['id' => $this->rule['id_cart_rule'], 'free_shipping' => $this->rule['free_shipping'] ?? false, 'gift_product' => 0];
                    }
                    public function getDiscountApplied(): object
                    {
                        return new class ($this->rule) {
                            public function __construct(private array $rule) {}
                            public function getTaxIncluded(): float { return $this->rule['value_real'] ?? 0; }
                            public function getTaxExcluded(): float { return $this->rule['value_tax_exc'] ?? 0; }
                        };
                    }
                }, $this->rules);
            }
        };
    }

    public function isVirtualCart(): bool
    {
        return $this->virtual;
    }

    public function delete(): bool
    {
        self::$effects[] = ['delete', $this->id];
        return true;
    }
}

class Currency
{
    public const IDS = ['EUR' => 17, 'BGN' => 28, 'USD' => 39, 'GBP' => 40];
    public static bool $shopHasEur = true;
    public string $iso_code;
    public bool $active = true;
    public bool $deleted = false;
    public float $conversion_rate = 0.83;

    public function __construct(public int $id)
    {
        $this->iso_code = array_search($id, self::IDS, true) ?: '';
    }

    public static function getIdByIsoCode(string $iso, int $shopId): int
    {
        return in_array($shopId, [1, 2], true) && self::$shopHasEur ? self::IDS[$iso] : 0;
    }
}

class Order extends stdClass
{
    public const ROUND_ITEM = 1;
    public const ROUND_LINE = 2;
    public const ROUND_TOTAL = 3;
    public static array $records = [];

    public function __construct(public int $id)
    {
        foreach (self::$records[$id] ?? [] as $field => $value) $this->$field = $value;
        if (!isset(self::$records[$id])) $this->id = 0;
    }

    public function getProductsDetail(): array { return $this->detail ?? []; }
    public function getCartRules(): array { return $this->rules ?? []; }
    public function getOrderPaymentCollection(): array { return $this->payments ?? []; }
    public static function generateReference(): string { return strtoupper(substr(bin2hex(random_bytes(5)), 0, 9)); }
    public static function getByReference(string $reference): array
    {
        return array_filter(self::$records, static fn (array $order) => $order['reference'] === $reference);
    }
}

class OrderState extends stdClass
{
    public static array $records = [
        4 => ['module_name' => 'creditjet', 'deleted' => false, 'send_email' => false, 'logable' => false, 'paid' => false,
            'invoice' => false, 'delivery' => false, 'shipped' => false, 'pdf_invoice' => false, 'pdf_delivery' => false],
    ];

    public function __construct(public ?int $id = null)
    {
        foreach (self::$records[$id] ?? [] as $field => $value) $this->$field = $value;
    }

    public function add(): bool
    {
        $this->id = max([3, ...array_keys(self::$records)]) + 1;
        $this->deleted = false;
        return $this->update();
    }

    public function update(): bool
    {
        self::$records[$this->id] = get_object_vars($this);
        return true;
    }
}

class Language
{
    public string $iso_code;
    public string $locale;

    public function __construct(public int $id)
    {
        $this->iso_code = $id === 2 ? 'bg' : 'en';
        $this->locale = $id === 2 ? 'bg-BG' : 'en-US';
    }

    public static function getLanguages(bool $active): array { return [['id_lang' => 1]]; }
}

class Country
{
    public bool $active = true;
    public function __construct(public int $id) {}
    public static function getByIso(string $iso): int { return 1; }
}

class FixtureCookie extends stdClass
{
    public function write(): ?bool
    {
        if (FixtureLifecycle::$failure['cleanup']) throw new RuntimeException('fixture cookie write interrupted');
        if (!empty(FixtureLifecycle::$r1['cookieResult'])) {
            return array_shift(FixtureLifecycle::$r1['cookieResult']);
        }

        return true;
    }
}

class FixtureHashing
{
    public function hash(string $password): string { return password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]); }
}
class_alias(FixtureHashing::class, 'PrestaShop\PrestaShop\Core\Crypto\Hashing');

class Validate
{
    public static function isLoadedObject(object $object): bool
    {
        return $object->id > 0;
    }

    public static function isUnsignedInt(int $value): bool
    {
        return $value >= 0;
    }

    public static function isName(string $value): bool { return !preg_match('/[0-9!<>?=+()@{}_$%:;]/u', $value); }
    public static function isAddress(string $value): bool { return !preg_match('/[!<>?=+@{}_$%]/u', $value); }
    public static function isPhoneNumber(string $value): bool { return preg_match('/^[+0-9() .-]+$/', $value) === 1; }
}

class Link
{
    public function getPageLink(string $page, mixed ...$arguments): string
    {
        return 'https://shop.example.invalid/' . $page;
    }

    public function getBaseLink(): string
    {
        return 'https://shop.example.invalid/';
    }

    public function getModuleLink(string $module, string $controller, array $query, bool $ssl): string
    {
        return $this->getBaseLink() . $controller;
    }
}

class FixturePaymentOption
{
    public string $moduleName;
    public string $callToActionText;
    public string $action;
    public string $form;
    public int $term;

    public function setModuleName(string $name): void
    {
        $this->moduleName = $name;
    }

    public function setCallToActionText(string $text): void { $this->callToActionText = $text; }
    public function setAction(string $action): void { $this->action = $action; }
    public function setForm(string $html): void
    {
        $this->form = $html;
        $this->term = Module::$fixtureModule->context->smarty->variables['jet_vnoski'];
    }
}
class_alias(FixturePaymentOption::class, 'PrestaShop\PrestaShop\Core\Payment\PaymentOption');

require dirname(__DIR__) . '/src/Model/JetCreditModel.php';

class FixtureSmarty
{
    public array $variables = [];

    public function assign(array $variables): void
    {
        $this->variables = $variables + $this->variables;
    }
}

class Mail
{
    public const METHOD_SMTP = 2;
    public const METHOD_DISABLE = 3;
    public static array $bankMessages = [];
    public static array $recipients = [];
}

require __DIR__ . '/mail-platform-fixture.php';
require dirname(__DIR__) . '/creditjet.php';
require __DIR__ . '/submission-fixture.php';
$module = (new ReflectionClass(Creditjet::class))->newInstanceWithoutConstructor();
$module->displayName_card = 'Fixture card financing';
Module::$fixtureModule = $module;
$customer = new Customer(51);
$context = new class extends stdClass {
    public int $computingPrecision = 2;
    public function getTranslator(): object { return new stdClass(); }
    public function getComputingPrecision(): int { return $this->computingPrecision; }
};
foreach ([
    'customer' => $customer,
    'language' => (object) ['id' => 1],
    'currency' => new Currency(Currency::IDS['EUR']),
    'shop' => (object) ['id' => 1, 'id_shop_group' => 1],
    'cart' => new Cart(),
    'cookie' => new FixtureCookie(),
    'link' => new Link(),
    'country' => new Country(1),
    'smarty' => new FixtureSmarty(),
] as $key => $value) {
    $context->$key = $value;
}
$module->context = $context;
$context->cookie->id_cart = 81;
$context->cookie->id_guest = 35;
$context->cookie->jet_offer_session = str_repeat('a', 64);
$context->cart->id = 81;
$context->cart->id_carrier = 1;
if ($page !== 'checkout') {
    $context->cart->id_customer = 0;
    $context->cart->id_address_invoice = 0;
    $context->cart->id_address_delivery = 0;
}
Cart::$carts[$context->cart->id] = $context->cart;

$card = $channel === 'card';
$isProduct = $page === 'product';
$total = $isProduct ? '358.90' : '449.35';
$installment = $isProduct ? ($card ? '31.12' : '32.45') : ($card ? '39.56' : '41.25');

$_GET = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
if ($page === 'checkout') {
    Customer::$logged = true;
    $prefix = $card ? 'jet_card_' : 'jet_';
    $_POST = ['jet_card' => (string) (int) $card];
    foreach ([
        'priceall_input' => $total,
        'parva_input' => '25.50',
        'vnoska_input' => $installment,
        'vnoski_input' => '12',
        'egn' => FIXTURE_EGN,
        'uslovia' => '1',
        'uslovia1' => '1',
    ] as $key => $value) {
        $_POST[$prefix . $key] = $value;
    }
    require dirname(__DIR__) . '/controllers/front/validation.php';
    $controller = new CreditJetValidationModuleFrontController();
} else {
    $_POST = [
        'jet_card' => (string) (int) $card,
        'jet_priceall' => $total,
        'jet_parva' => '25.50',
        'jet_vnoski' => '12',
        'jet_vnoska' => $installment,
        'jet_name' => $customer->firstname,
        'jet_lastname' => $customer->lastname,
        'jet_egn' => FIXTURE_EGN,
        'jet_email' => $customer->email,
        'jet_phone' => FIXTURE_PHONE,
        'jet_address' => 'ул. Примерна 1',
        'jet_uslovia' => '1',
        'jet_uslovia1' => '1',
        'jet_uslovia2' => '1',
    ];
    if ($isProduct) {
        $_POST += ['jet_product_id' => '201', 'jet_quantity' => '2', 'jet_product_attribute_id' => '701'];
        require dirname(__DIR__) . '/controllers/front/JetSend.php';
        $controller = new CreditJetJetSendModuleFrontController();
    } else {
        require dirname(__DIR__) . '/controllers/front/JetSendCart.php';
        $controller = new CreditJetJetSendCartModuleFrontController();
    }
}

require dirname(__DIR__) . '/controllers/front/JetCalculate.php';

function fixtureQuote(object $context, Creditjet $module, array $quote, ?int $now = null): array
{
    $before = $_POST;
    $_POST = $quote;
    $calculator = new CreditJetJetCalculateModuleFrontController();
    $calculator->context = $context;
    $calculator->module = $module;
    try {
        return $calculator->quote($now);
    } finally {
        $_POST = $before;
    }
}

function fixtureAuthorizeSubmission(object $context, Creditjet $module, string $page, array $case = []): void
{
    $prefix = $page === 'checkout' && $_POST['jet_card'] === '1' ? 'jet_card_' : 'jet_';
    $suffix = $page === 'checkout' ? '_input' : '';
    $_POST['jet_token'] = \PrestaShop\Module\CreditJet\Model\JetRequestIntegrity::issue($context, 'submit.' . $page);
    if ($case['skipOffer'] ?? false) {
        return;
    }
    try {
        $quote = $case['offer'] ?? fixtureQuote($context, $module, [
            'jet_context' => $page,
            'jet_card' => $_POST['jet_card'],
            'jet_parva' => $_POST[$prefix . 'parva' . $suffix],
            'jet_vnoski' => $_POST[$prefix . 'vnoski' . $suffix],
            'jet_token' => \PrestaShop\Module\CreditJet\Model\JetRequestIntegrity::issue($context, 'calculate.' . $page),
        ] + array_intersect_key($_POST, array_flip(['jet_product_id', 'jet_product_attribute_id', 'jet_quantity'])), $case['offerIssued'] ?? null);
    } catch (DomainException $error) {
        // The controller still handles the original request when this selection cannot be quoted.
        return;
    }
    if (isset($quote['jet_offer'])) {
        $_POST[$prefix . 'offer'] = $quote['jet_offer'];
        $_POST[$prefix . 'submission_id'] = $quote['jet_submission_id'];
    }
}

if ($currencyTest) {
    require __DIR__ . '/eur-currency-case.php';
    exit;
}

$controller->context = $context;
$controller->module = $module;
fixtureAuthorizeSubmission($context, $module, $page);
ob_start();
register_shutdown_function(static function (): void {
    ob_end_clean();
    if (count(Mail::$bankMessages) !== 1) {
        fwrite(STDERR, "Expected exactly one intercepted bank message.\n");
        exit(1);
    }
    if (count(PaymentModule::$orders) !== 1 || FixtureLifecycle::$mail !== [['order_conf', false]]) {
        fwrite(STDERR, "Expected one reconciled native order and a suppressed JET confirmation.\n");
        exit(1);
    }

    echo json_encode(Mail::$bankMessages[0], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
});

if ($page === 'checkout') {
    $controller->postProcess();
} else {
    $controller->initContent();
}
