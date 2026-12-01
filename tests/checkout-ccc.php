<?php

declare(strict_types=1);

use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use Symfony\Component\Filesystem\Filesystem;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (!isset($argv[1])) {
    fwrite(STDERR, "Usage: php tests/checkout-ccc.php <extracted PrestaShop 9.2.1 release>\n");
    exit(1);
}

require __DIR__ . '/controller-cases.php';

$release = rtrim($argv[1], '/\\');
require $release . '/src/Core/ConfigurationInterface.php';
require $release . '/src/Adapter/Assets/AssetUrlGeneratorTrait.php';
require $release . '/vendor/symfony/filesystem/Filesystem.php';
foreach (['Exception', 'Exceptions/BasicException', 'Exceptions/FileImportException', 'Exceptions/IOException', 'Minify', 'JS'] as $file) {
    require "$release/vendor/matthiasmullie/minify/src/$file.php";
}
foreach (['AbstractAssetManager', 'JavascriptManager', 'JsMinifier', 'CccReducer'] as $class) {
    require "$release/classes/assets/$class.php";
    class_alias($class . 'Core', $class);
}

class Configuration
{
    public static function get(string $key): int
    {
        expect($key === 'PS_CCCJS_VERSION', 'Unexpected CCC configuration key.');
        return 113;
    }
}

class Tools
{
    public static function uasort(array &$items, callable $compare): void { uasort($items, $compare); }
    public static function hasMediaServer(): bool { return false; }
}

class PaymentModule
{
    public string $name = 'creditjet';
    public object $context;
}

$filesystem = new Filesystem();
$root = $filesystem->tempnam(sys_get_temp_dir(), 'jet-checkout-ccc-');
$filesystem->remove($root);
$moduleRoot = dirname(__DIR__);
try {
    $modulePath = "$root/modules/creditjet";
    $filesystem->mkdir(["$modulePath/js", "$modulePath/css"], 0700);
    foreach (glob("$moduleRoot/js/*.js") as $file) {
        $filesystem->copy($file, "$modulePath/js/" . basename($file));
    }
    $filesystem->copy("$moduleRoot/css/creditjet_checkout.css", "$modulePath/css/creditjet_checkout.css");
    define('_PS_MODULE_DIR_', "$root/modules/");
    define('_PS_VERSION_', '9.2.1');
    require "$moduleRoot/creditjet.php";

    $config = new class ($root) implements ConfigurationInterface {
        public function __construct(private string $root) {}
        public function get($key)
        {
            return match ($key) {
                '_PS_ROOT_DIR_' => $this->root, '__PS_BASE_URI__' => '/',
                '_PS_BASE_URL_' => '', 'PS_SSL_ENABLED' => false,
            };
        }
        public function set($key, $value) { throw new LogicException('Unexpected CCC configuration write.'); }
    };

    $manager = new JavascriptManager(['/'], $config);
    $controller = new class ($manager) {
        public string $php_self = 'order';
        public function __construct(private JavascriptManagerCore $manager) {}
        public function registerStylesheet(string $id, string $path, array $params): void {}
        public function registerJavascript(string $id, string $path, array $params): void
        {
            $this->manager->register($id, $path, $params['position'] ?? 'bottom', $params['priority'],
                $params['inline'] ?? false, $params['attribute'] ?? null, $params['server'] ?? 'local',
                isset($params['version']) ? (string) $params['version'] : null);
        }
    };
    $module = (new ReflectionClass(Creditjet::class))->newInstanceWithoutConstructor();
    $module->context = (object) ['controller' => $controller];
    $module->hookActionFrontControllerSetMedia([]);
    $assets = $manager->getList();
    $id = 'module-creditjet-checkout-js';
    $registered = $assets['bottom']['external'];
    expect(array_keys($registered) === ['module-creditjet-basket-js', $id], 'Checkout asset order changed.');
    expect($registered[$id]['server'] === 'local' && $registered[$id]['attribute'] === '', 'Checkout is excluded from CCC.');

    // Keep an old generated file at the same CCC version used by the current asset list.
    $oldPath = '/modules/creditjet/js/creditjet_checkout.js';
    $filesystem->dumpFile($root . $oldPath, 'window.legacyCheckoutFixture=true;');
    $oldAssets = $assets;
    $oldAssets['bottom']['external'][$id]['path'] = $oldPath;
    $reducer = new CccReducer("$root/cache/", $config, $filesystem);
    $old = $reducer->reduceJs($oldAssets)['bottom']['external']['bottom-js-ccc'];
    $current = $reducer->reduceJs($assets)['bottom']['external']['bottom-js-ccc'];
    expect($old['uri'] !== $current['uri'], 'Current Checkout reuses the legacy CCC key.');
    expect(str_contains(file_get_contents($old['path']), 'legacyCheckoutFixture'), 'Legacy CCC fixture changed.');
    $bundle = file_get_contents($current['path']);
    expect(str_contains($bundle, 'calculateForConfirmation') && !str_contains($bundle, 'legacyCheckoutFixture'),
        'The new bundle must contain F02 continuation.');

    echo "PASS native CCC selects the current Checkout bundle at the same cache version.\n";
} finally {
    $filesystem->remove($root);
}
