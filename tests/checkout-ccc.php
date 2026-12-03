<?php

declare(strict_types=1);

use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use Symfony\Component\Filesystem\Filesystem;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (!isset($argv[1])) {
    fwrite(STDERR, "Usage: php tests/checkout-ccc.php <extracted PrestaShop 9.2.1 release> [extracted creditjet]\n");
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
    public static array $versions = ['PS_CCCJS_VERSION' => 113, 'PS_CCCCSS_VERSION' => 57];

    public static function get(string $key): int
    {
        expect(array_key_exists($key, self::$versions), 'Unexpected CCC configuration key.');
        return self::$versions[$key];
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
$moduleRoot = $argv[2] ?? dirname(__DIR__);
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
    expect(str_ends_with($registered['module-creditjet-basket-js']['uri'], '?' . filemtime("$modulePath/js/creditjet_front.js")),
        'The unbundled shared JS must include its file version.');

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

    $oldFrontPath = '/modules/creditjet/js/creditjet_basket.js';
    $filesystem->dumpFile($root . $oldFrontPath, 'window.legacyFrontFixture=true;');
    $oldAssets = $assets;
    $oldAssets['bottom']['external']['module-creditjet-basket-js']['path'] = $oldFrontPath;
    $old = $reducer->reduceJs($oldAssets)['bottom']['external']['bottom-js-ccc'];
    expect($old['uri'] !== $current['uri'] && str_contains($bundle, 'data-jet-pending'),
        'Checkout reused the ALIGN-07 JavaScript bundle.');

    $directory = getenv('JET_VISUAL_HTML_DIR');
    $currentStyles = $controller->styles->getList();
    expect(array_keys($currentStyles['external']) === ['module-creditjet-financing-css', 'module-creditjet-checkout-css'],
        'Checkout CSS is missing, duplicated or out of order.');
    $checkoutCss = $reducer->reduceCss($currentStyles)['external']['theme-ccc'];
    expect(str_contains(file_get_contents($checkoutCss['path']), 'RobotoCondensed-Variable.ttf'),
        'Checkout CCC bundle lacks the local font.');

    // Generate the old cache from earlier contents at the exact same registered paths.
    $installationReducer = new CccReducer("$root/install-cache/", $config, $filesystem);
    $sharedScript = "$modulePath/js/creditjet_front.js";
    $sharedStyle = "$modulePath/css/creditjet_financing.css";
    $filesystem->dumpFile($sharedScript, 'window.earlierJetAsset=true;');
    $filesystem->dumpFile($sharedStyle, '.earlierJetAsset{color:red}');
    $staleJs = $installationReducer->reduceJs($assets)['bottom']['external']['bottom-js-ccc'];
    $staleCss = $installationReducer->reduceCss($currentStyles)['external']['theme-ccc'];
    $filesystem->copy("$moduleRoot/js/creditjet_front.js", $sharedScript, true);
    $filesystem->copy("$moduleRoot/css/creditjet_financing.css", $sharedStyle, true);
    expect($installationReducer->reduceJs($assets)['bottom']['external']['bottom-js-ccc']['uri'] === $staleJs['uri']
        && $installationReducer->reduceCss($currentStyles)['external']['theme-ccc']['uri'] === $staleCss['uri']
        && str_contains(file_get_contents($staleJs['path']), 'earlierJetAsset')
        && str_contains(file_get_contents($staleCss['path']), 'earlierJetAsset'), 'Expected native same-version cache reuse.');
    echo "PASS before installation: native CCC kept the old JS and CSS at the same paths after source replacement.\n";

    $currency = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];
    $installation = ['financial' => ['settings' => Configuration::$versions]];
    $expectedVersions = ['PS_CCCJS_VERSION' => 114, 'PS_CCCCSS_VERSION' => 58];
    foreach (array_keys(Configuration::$versions) as $key) {
        $failed = runCurrencyCase('checkout-regular', $currency, 'install-ccc', $installation + ['failedCccWrite' => $key]);
        expect($failed['rendered']['installed'] === false && $failed['rendered']['registrationCalls'] === 0
            && $failed['rendered']['errors'] !== [] && $failed['rendered']['versions'][$key] === Configuration::$versions[$key],
            "Installation reported success or registered the module after $key failed.");
    }
    $installed = runCurrencyCase('checkout-regular', $currency, 'install-ccc', $installation);
    expect($installed['rendered'] === ['installed' => true, 'versions' => $expectedVersions, 'registrationCalls' => 1, 'errors' => []]
        && array_slice($installed['writes'], 0, 2) === array_keys($expectedVersions), 'Fresh installation did not advance both CCC versions.');
    Configuration::$versions = $installed['rendered']['versions'];
    $freshJs = $installationReducer->reduceJs($assets)['bottom']['external']['bottom-js-ccc'];
    $freshCss = $installationReducer->reduceCss($currentStyles)['external']['theme-ccc'];
    expect($freshJs['uri'] !== $staleJs['uri'] && $freshCss['uri'] !== $staleCss['uri']
        && str_contains(file_get_contents($freshJs['path']), 'data-jet-pending')
        && str_contains(file_get_contents($freshCss['path']), 'RobotoCondensed-Variable.ttf')
        && !str_contains(file_get_contents($freshJs['path']), 'earlierJetAsset')
        && !str_contains(file_get_contents($freshCss['path']), 'earlierJetAsset')
        && str_contains(file_get_contents($staleJs['path']), 'earlierJetAsset')
        && str_contains(file_get_contents($staleCss['path']), 'earlierJetAsset'), 'Native CCC reused the obsolete bundle after installation.');
    printf("PASS installation changed native CCC versions JS 113 to 114 and CSS 57 to 58. Bundles %s and %s serve current assets while old files remain.\n",
        basename($freshJs['path']), basename($freshCss['path']));
    echo "PASS installation stops before registration when either native CCC version write fails.\n";

    $current = $reducer->reduceJs($assets)['bottom']['external']['bottom-js-ccc'];
    $checkoutCss = $reducer->reduceCss($currentStyles)['external']['theme-ccc'];
    expect($current['uri'] !== $staleJs['uri'] && str_contains(file_get_contents($current['path']), 'clearSubmissionStatus')
        && $checkoutCss['uri'] !== $staleCss['uri']
        && str_contains(file_get_contents($checkoutCss['path']), 'jet_financial_message[data-jet-pending]'),
        'Native cache invalidation must serve the current Checkout JS and CSS.');
    if ($directory !== false) {
        copy($current['path'], "$directory/checkout-ccc.js");
        copy($checkoutCss['path'], "$directory/checkout-ccc.css");
    }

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
            && array_keys($styles['external']) === ['module-creditjet-financing-css', $wideStyle],
            "Uncombined $page assets are missing, duplicated or out of order.");
        $oldStyles = $styles;
        $oldCssPath = "/modules/creditjet/css/creditjet_$page.css";
        $filesystem->dumpFile($root . $oldCssPath, '.legacyFrontFixture{color:red}');
        $oldStyles['external']['module-creditjet-financing-css']['path'] = $oldCssPath;
        $oldCss = $reducer->reduceCss($oldStyles)['external']['theme-ccc'];
        $currentCss = $reducer->reduceCss($styles)['external']['theme-ccc'];
        expect($oldCss['uri'] !== $currentCss['uri']
            && str_contains(file_get_contents($oldCss['path']), 'legacyFrontFixture')
            && str_contains(file_get_contents($currentCss['path']), 'RobotoCondensed-Variable.ttf')
            && str_contains(file_get_contents($currentCss['path']), '.jet_wide_button'), "Stale $page CCC CSS was reused.");
        $oldAssets = $scripts;
        $oldAssets['bottom']['external']['module-creditjet-basket-js']['path'] = $oldFrontPath;
        $old = $reducer->reduceJs($oldAssets)['bottom']['external']['bottom-js-ccc'];
        $script = $reducer->reduceJs($scripts)['bottom']['external']['bottom-js-ccc'];
        expect($old['uri'] !== $script['uri'] && str_contains(file_get_contents($script['path']), 'data-jet-pending'),
            "$page reused the ALIGN-07 JavaScript bundle.");
        $process = proc_open(['node', __DIR__ . "/$test.cjs", $script['path']], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
        expect(is_resource($process), "Could not start the $page combined script test.");
        fclose($pipes[0]);
        echo stream_get_contents($pipes[1]);
        fclose($pipes[1]);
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
