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

class Configuration
{
    public static array $updates = [];
    public static array $settings = [
        'PS_CURRENCY_DEFAULT' => 17,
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
        'PS_MAIL_TYPE' => 3,
        'PS_MAIL_SUBJECT_PREFIX' => true,
        'PS_SHOP_NAME' => 'Fixture shop',
        'PS_SHOP_EMAIL' => FIXTURE_MERCHANT,
        'PS_LANG_DEFAULT' => 1,
    ];

    public static function get(string $key): mixed
    {
        return self::$settings[$key];
    }

    public static function updateValue(string $key, mixed $value): bool
    {
        self::$updates[] = $key;
        self::$settings[$key] = $value;
        return true;
    }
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

    public static function redirect(string $url): never
    {
        self::$redirect = $url;
        exit;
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
    public int $id = 31;
    public string $name = 'creditjet';
    public object $context;
    public string $displayName = 'Fixture financing';
    public int $currentOrder = 0;

    public function install(): bool { return true; }
    public function registerHook(string $hook): bool { return true; }

    public function validateOrder(mixed ...$arguments): bool
    {
        $this->currentOrder = 91;
        [$cartId, , $amount, $method, , , $currencyId] = $arguments;
        Order::$currencyId = $currencyId;
        self::$orders[] = [Cart::$carts[$cartId]->id_currency, $currencyId, $amount, $method];
        return true;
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

    public function initContent() {}

    public function isXmlHttpRequest(): bool
    {
        return true;
    }
}

class Product
{
    public static array $priceRequests = [];
    public static float $eurUnitPrice = 179.45;
    public string $name;
    public int $id_category_default;

    public function __construct(public int $id, bool $full = false, ?int $lang = null, ?int $shop = null)
    {
        [$this->name, $this->id_category_default] = match ($id) {
            201 => ['Тестова лампа', 31],
            202 => ['Тестова поставка', 32],
        };
    }

    public static function getPriceStatic(int $id, bool $tax, ?int $combinationId, int $quantity, object $context): float
    {
        self::$priceRequests[] = [$id, $tax, $combinationId, $quantity, $context->currency->iso_code];
        return $context->currency->iso_code === 'EUR' ? self::$eurUnitPrice : 901.00;
    }
}

class Combination
{
    public int $id_product = 201;

    public function __construct(public int $id, ?int $lang, int $shop) {}
}

class Category
{
    public string $name;

    public function __construct(int $id, int $lang)
    {
        $this->name = match ($id) {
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
    public static array $inserts = [];
    public static array $promotions = [];

    public static function getInstance(): self
    {
        return new self();
    }

    public function execute(string $sql): bool
    {
        if (!str_starts_with($sql, 'CREATE TABLE IF NOT EXISTS `fixture_jet_kop`')) {
            throw new LogicException('Unexpected installation query in the fixture.');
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

    public function executeS(string $sql): array
    {
        if (!preg_match('/WHERE pa\.id_product_attribute = (\d+)/', $sql, $matches)) {
            throw new LogicException('Unexpected query in the fixture.');
        }

        return match ($matches[1]) {
            '701' => [['attribute_name' => 'Синьо'], ['attribute_name' => 'Матов']],
            '0' => [],
        };
    }

    public function insert(string $table, array $row): bool
    {
        self::$inserts[] = [$table, $row];
        return true;
    }
}

class Customer
{
    public static bool $logged = false;
    public string $firstname = 'Примерно';
    public string $lastname = 'Лице';
    public string $email = FIXTURE_CUSTOMER;
    public string $secure_key = 'fixture-customer-key';

    public function __construct(public int $id) {}

    public function isLogged(): bool
    {
        // Product and Cart build the same bank body before the logged-in order branch.
        return self::$logged;
    }

    public function getAddresses(int $lang): array
    {
        return [['id_address' => 61, 'phone' => FIXTURE_PHONE]];
    }
}

class Cart
{
    public const BOTH = 3;
    public static array $effects = [];
    public static array $carts = [];
    public static array $priceRequests = [];
    public int $id = 0;
    public int $id_currency = 17;
    public int $id_shop = 1;
    public int $id_shop_group = 1;
    public int $id_carrier;
    public int $recyclable;
    public int $gift;
    public int $id_lang = 1;
    public int $id_customer = 51;
    public int $id_address_delivery = 61;
    public int $id_address_invoice = 61;
    public float $total = 449.35;

    public function getOrderTotal(bool $withTax, int $type): float
    {
        self::$priceRequests[] = [$this->id_currency, $withTax, $type];
        return $this->id_currency === Currency::IDS['EUR'] ? round($this->total, 2) : 901.00;
    }

    public function getProducts(bool $refresh): array
    {
        return [
            ['id_product' => 201, 'id_category_default' => 31, 'id_product_attribute' => 701, 'cart_quantity' => 2, 'price_wt' => 179.45],
            ['id_product' => 202, 'id_category_default' => 32, 'id_product_attribute' => 0, 'cart_quantity' => 1, 'price_wt' => 90.45],
        ];
    }

    public function add(): bool
    {
        $this->id = 82;
        $this->total = 0;
        self::$carts[$this->id] = $this;
        self::$effects[] = ['add', $this->id_currency];
        return true;
    }

    public function updateQty(int $quantity, int $product, int $combination): bool
    {
        self::$effects[] = ['quantity', $quantity, $product, $combination];
        $this->total += $quantity * ($product === 201 ? 179.45 : 90.45);
        return true;
    }

    public function isVirtualCart(): bool
    {
        return false;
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
        return $shopId === 1 && self::$shopHasEur ? self::IDS[$iso] : 0;
    }
}

class Order
{
    public static int $currencyId;
    public int $id_currency;

    public function __construct(public int $id)
    {
        $this->id_currency = self::$currencyId;
    }

    public static function getByCartId(int $id): self
    {
        return new self(91);
    }
}

class Language
{
    public function __construct(public int $id) {}
}

class Country
{
    public function __construct(public int $id) {}
}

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

    public function setModuleName(string $name): void
    {
        $this->moduleName = $name;
    }

    public function setCallToActionText(string $text): void {}
    public function setAdditionalInformation(string $html): void {}
}
class_alias(FixturePaymentOption::class, 'PrestaShop\PrestaShop\Core\Payment\PaymentOption');

require dirname(__DIR__) . '/src/Model/JetCreditModel.php';

class FixtureSmarty
{
    public array $variables = [];

    public function assign(array $variables): void
    {
        $this->variables = $variables;
    }
}

class Mail
{
    public static array $bankMessages = [];
    public static array $recipients = [];

    public static function Send(
        int $language,
        string $template,
        string $subject,
        array $variables,
        string $to,
        mixed ...$options
    ): bool {
        if ($to === FIXTURE_BANK) {
            if ($language !== 1 || $template !== 'ordersend') {
                throw new LogicException('Unexpected bank mail template in the fixture.');
            }
            $plainTextTemplate = file_get_contents(dirname(__DIR__) . '/mails/bg/ordersend.txt');
            self::$bankMessages[] = ['subject' => $subject, 'body' => strtr($plainTextTemplate, $variables)];
        } elseif (!in_array($to, [FIXTURE_MERCHANT, FIXTURE_CUSTOMER], true)) {
            throw new LogicException('Non-fixture mail recipient.');
        }

        self::$recipients[] = $to;
        return true;
    }
}

require dirname(__DIR__) . '/creditjet.php';
$module = (new ReflectionClass(Creditjet::class))->newInstanceWithoutConstructor();
$module->displayName_card = 'Fixture card financing';
Module::$fixtureModule = $module;
$customer = new Customer(51);
$context = (object) [
    'customer' => $customer,
    'language' => (object) ['id' => 1],
    'currency' => new Currency(Currency::IDS['EUR']),
    'shop' => (object) ['id' => 1, 'id_shop_group' => 1],
    'cart' => new Cart(),
    'cookie' => (object) ['id_cart' => 81],
    'link' => new Link(),
    'country' => new Country(1),
    'smarty' => new FixtureSmarty(),
];
$module->context = $context;
$context->cart->id = 81;
Cart::$carts[$context->cart->id] = $context->cart;

$card = $channel === 'card';
$isProduct = $page === 'product';
$total = $isProduct ? '358.90' : '449.35';
$installment = $isProduct ? ($card ? '31.12' : '32.45') : ($card ? '39.56' : '41.25');

$_GET = [];
if ($page === 'checkout') {
    $_GET['jet_card'] = (string) (int) $card;
    $prefix = $card ? 'jet_card_' : 'jet_';
    $_POST = [];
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
        'jet_token' => Tools::getToken(),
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

if ($currencyTest) {
    require __DIR__ . '/eur-currency-case.php';
    exit;
}

$controller->context = $context;
$controller->module = $module;
ob_start();
register_shutdown_function(static function (): void {
    ob_end_clean();
    if (count(Mail::$bankMessages) !== 1) {
        fwrite(STDERR, "Expected exactly one intercepted bank message.\n");
        exit(1);
    }

    echo json_encode(Mail::$bankMessages[0], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
});

if ($page === 'checkout') {
    $controller->postProcess();
} else {
    $controller->initContent();
}
