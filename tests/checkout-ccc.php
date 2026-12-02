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
require $release . '/vendor/autoload.php';
require $release . '/src/Adapter/Assets/AssetUrlGeneratorTrait.php';
foreach (['AbstractAssetManager', 'JavascriptManager', 'StylesheetManager', 'JsMinifier', 'CssMinifier', 'CccReducer'] as $class) {
    require "$release/classes/assets/$class.php";
    class_alias($class . 'Core', $class);
}

class Configuration
{
    public static function get(string $key): int
    {
        expect(in_array($key, ['PS_CCCJS_VERSION', 'PS_CCCCSS_VERSION'], true), 'Unexpected CCC configuration key.');
        return 113;
    }
}

class Tools
{
    public static function uasort(array &$items, callable $compare): void { uasort($items, $compare); }
    public static function hasMediaServer(): bool { return false; }
}

class Context
{
    public static function getContext(): object { return (object) ['language' => (object) ['is_rtl' => false]]; }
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
    foreach (glob("$moduleRoot/css/*.css") as $file) {
        $filesystem->copy($file, "$modulePath/css/" . basename($file));
    }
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

    $controller = new class {
        public string $php_self = 'order';
        public JavascriptManagerCore $scripts;
        public StylesheetManagerCore $styles;
        public function registerStylesheet(string $id, string $path, array $params): void
        {
            $this->styles->register($id, $path, $params['media'], $params['priority'], false, 'local', true,
                (string) $params['version']);
        }
        public function registerJavascript(string $id, string $path, array $params): void
        {
            $this->scripts->register($id, $path, $params['position'] ?? 'bottom', $params['priority'],
                $params['inline'] ?? false, $params['attribute'] ?? null, $params['server'] ?? 'local',
                isset($params['version']) ? (string) $params['version'] : null);
        }
    };
    $module = (new ReflectionClass(Creditjet::class))->newInstanceWithoutConstructor();
    $module->context = (object) ['controller' => $controller];
    $controller->scripts = new JavascriptManager(['/'], $config);
    $controller->styles = new StylesheetManager(['/'], $config);
    $module->hookActionFrontControllerSetMedia([]);
    $assets = $controller->scripts->getList();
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

    foreach (['product' => 'product-offers', 'cart' => 'cart-eligibility'] as $page => $test) {
        $controller->php_self = $page;
        $controller->scripts = new JavascriptManager(['/'], $config);
        $controller->styles = new StylesheetManager(['/'], $config);
        $module->hookActionFrontControllerSetMedia([]);
        $scripts = $controller->scripts->getList();
        $styles = $controller->styles->getList();
        $wideStyle = 'module-creditjet-wide-button-css';
        expect(array_keys($scripts['bottom']['external']) === ['module-creditjet-basket-js', "module-creditjet-$page-js"]
            && array_keys($styles['external']) === ["module-creditjet-$page-css", $wideStyle],
            "Uncombined $page assets are missing, duplicated or out of order.");
        $oldStyles = $styles;
        unset($oldStyles['external'][$wideStyle]);
        $oldCss = $reducer->reduceCss($oldStyles)['external']['theme-ccc'];
        $currentCss = $reducer->reduceCss($styles)['external']['theme-ccc'];
        expect($oldCss['uri'] !== $currentCss['uri']
            && !str_contains(file_get_contents($oldCss['path']), '.jet_wide_button')
            && str_contains(file_get_contents($currentCss['path']), '.jet_wide_button'), "Stale $page CCC CSS was reused.");
        $script = $reducer->reduceJs($scripts)['bottom']['external']['bottom-js-ccc'];
        $process = proc_open(['node', __DIR__ . "/$test.cjs", $script['path']], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes);
        expect(is_resource($process), "Could not start the $page combined script test.");
        fclose($pipes[0]);
        expect(proc_close($process) === 0, "The combined $page script failed its handler regression.");
        $directory = getenv('JET_VISUAL_HTML_DIR');
        if ($directory !== false) {
            copy($script['path'], "$directory/$page-ccc.js");
            copy($currentCss['path'], "$directory/$page-ccc.css");
        }
    }
    echo "PASS native Product and Cart CCC, fresh CSS bundle paths, asset order and combined script behavior.\n";
} finally {
    $filesystem->remove($root);
}
