<?php

declare(strict_types=1);

use PrestaShop\PrestaShop\Adapter\Module\Module as ModuleAdapter;
use PrestaShop\PrestaShop\Core\Module\ConfigReader;
use PrestaShopBundle\Translation\TranslatorComponent;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Loader\XliffFileLoader;

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php tests/module-metadata.php <extracted PrestaShop 9.2.1 release> [extracted creditjet]\n");
    exit(1);
}

require __DIR__ . '/controller-cases.php';
$release = rtrim($argv[1], '/\\');
require "$release/vendor/autoload.php";
require "$release/classes/module/Module.php";
require "$release/classes/Tools.php";
require "$release/classes/Translate.php";
class_alias(ModuleCore::class, 'Module');
class_alias(ToolsCore::class, 'Tools');
class_alias(TranslateCore::class, 'Translate');

class PaymentModule extends Module
{
    public $currencies;
    public $currencies_mode;

    public function install(): bool
    {
        Db::$installed = true;
        return true;
    }

    public function registerHook($hook_name, $shop_list = null): bool { return true; }
}

class Context
{
    public static self $current;
    public object $language;
    public object $shop;
    public $controller = null;
    public $smarty = null;

    public function __construct(string $locale, private TranslatorComponent $translator)
    {
        $this->language = new Language($locale);
        $this->shop = (object) ['id' => 1, 'id_shop_group' => 1];
    }

    public static function getContext(): self { return self::$current; }
    public function getTranslator(): TranslatorComponent { return $this->translator; }
}

class Configuration
{
    public static array $values = [];

    public static function get($key, $language = null, $group = null, $shop = null): mixed
    {
        return self::$values[$key] ?? false;
    }

    public static function updateValue($key, $value, $html = false, $group = null, $shop = null): bool
    {
        self::$values[$key] = $value;
        return true;
    }
}

class Db
{
    public static bool $installed = false;

    public static function getInstance(): self { return new self(); }
    public function executeS($sql, $array = true, $cache = true): array
    {
        if (str_contains($sql, '`fixture_shop`')) {
            return [['id_shop' => 1]];
        }
        return self::$installed ? [['id_module' => 1, 'name' => 'creditjet', 'mshop' => 1]] : [];
    }
    public function execute($sql): bool { return true; }
    public function getValue($sql, $cache = true): false { return false; }
}

class Validate { public static function isLoadedObject($object): bool { return isset($object->id); } }
class Currency
{
    public bool $active = true;
    public function __construct(public int $id) {}
    public static function getIdByIsoCode($currency, $shop): int { return 1; }
}
class Language
{
    public string $iso_code;

    public function __construct(public string $locale) { $this->iso_code = substr($locale, 0, 2); }

    public static function getLanguages($active): array { return [['id_lang' => 1], ['id_lang' => 2]]; }
    public static function getIsoByLocale($locale): string { return substr($locale, 0, 2); }
}
class OrderState extends stdClass
{
    public function __construct($id) {}
    public function add(): bool { return true; }
}

$files = new Filesystem();
$temporary = $files->tempnam(sys_get_temp_dir(), 'jet-module-metadata-');
$files->remove($temporary);
$source = $argv[2] ?? dirname(__DIR__);
$expected = [
    'en-US' => [
        'displayName' => 'PB Personal Finance',
        'description' => 'Allows your customers to purchase goods on installments with PB Personal Finance',
        'confirmUninstall' => 'Are you sure you want to uninstall this module?',
    ],
    'bg-BG' => [
        'displayName' => 'ПБ Лични Финанси',
        'description' => 'Позволява на Вашите клиенти да закупуват стоки на изплащане чрез ПБ Лични Финанси',
        'confirmUninstall' => 'Сигурни ли сте, че искате да деинсталирате този модул?',
    ],
];

try {
    $modulePath = "$temporary/modules/creditjet";
    foreach (['src', 'sql', 'translations'] as $directory) {
        $files->mirror("$source/$directory", "$modulePath/$directory");
    }
    foreach (['creditjet.php', 'config.xml', 'config_bg.xml'] as $file) {
        $files->copy("$source/$file", "$modulePath/$file");
    }
    define('_PS_MODULE_DIR_', "$temporary/modules/");
    define('_PS_THEME_DIR_', "$temporary/theme/");
    define('_THEME_NAME_', 'hummingbird');
    define('_PS_VERSION_', '9.2.1');
    define('__PS_BASE_URI__', '/');
    define('_DB_PREFIX_', 'fixture_');
    require "$modulePath/creditjet.php";

    $reader = new ConfigReader(_PS_MODULE_DIR_);
    $generator = new ReflectionMethod(ModuleCore::class, '_generateConfigXml');
    $generationMode = new ReflectionProperty(ModuleCore::class, '_generate_config_xml_mode');
    $domain = 'ModulesCreditjetCreditjet';
    $catalogue = (new XliffFileLoader())->load("$modulePath/translations/bg-BG/$domain.bg-BG.xlf", 'bg-BG', $domain);
    foreach ($expected['en-US'] as $field => $message) {
        expect($catalogue->get($message, $domain) === $expected['bg-BG'][$field], "Bulgarian XLIFF $field differs.");
    }

    foreach ($expected as $locale => $metadata) {
        $iso = substr($locale, 0, 2);
        $cacheFile = $iso === 'bg' ? 'config_bg.xml' : 'config.xml';
        $translator = new TranslatorComponent($locale);
        if ($iso === 'en') {
            $translator->getCatalogue('bg-BG')->addCatalogue($catalogue);
        }
        Context::$current = new Context($locale, $translator);
        Db::$installed = false;
        Configuration::$values = [];
        $assertMetadata = static function (array $values, string $stage) use ($metadata, $locale): void {
            foreach ($metadata + ['version' => '2.0.4'] as $field => $value) {
                expect(($values[$field] ?? null) === $value, "$locale $stage: unexpected $field.");
            }
        };

        $assertMetadata($reader->read('creditjet', $locale)->get(), 'packaged XML');
        $files->remove("$modulePath/$cacheFile");
        $generationMode->setValue(true);
        try {
            $generator->invoke(new Creditjet());
        } finally {
            $generationMode->setValue(false);
        }
        $assertMetadata($reader->read('creditjet', $locale)->get(), 'regenerated XML before catalogue loading');

        if ($iso === 'bg') {
            $translator->getCatalogue($locale)->addCatalogue($catalogue);
        }
        $module = new Creditjet();
        $adapter = new ModuleAdapter(get_object_vars($module), ['is_present' => true, 'is_valid' => true]);
        $adapter->instance = $module;
        expect($adapter->onInstall() && $adapter->isInstalled() && (int) Configuration::get('JET_COUNT') === 1,
            "$locale clean installation failed.");
        $assertMetadata(get_object_vars(new Creditjet()), 'installed module instance');
        $assertMetadata(Module::loadModuleXMLConfig('creditjet', $iso), 'installed XML');
        expect(Module::getModuleName('creditjet') === $metadata['displayName'], "$locale installed module label differs.");

        $generator->invoke(new Creditjet());
        $assertMetadata($reader->read('creditjet', $locale)->get(), 'regenerated XML after installation');
        echo "PASS $locale metadata in packaged XML, regenerated XML without the catalogue, and after clean installation.\n";
    }
} finally {
    $files->remove($temporary);
}
