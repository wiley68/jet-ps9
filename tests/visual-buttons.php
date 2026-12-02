<?php

declare(strict_types=1);

use PrestaShop\Module\CreditJet\Model\JetButtonDesign;

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php tests/visual-buttons.php <extracted PrestaShop 9.2.1 release> [extracted creditjet module]\n");
    exit(1);
}

$release = rtrim($argv[1], '/');
$root = $argv[2] ?? dirname(__DIR__);
$woo = dirname(__DIR__, 2) . '/jet-woo';
require $release . '/vendor/autoload.php';
require $release . '/classes/Smarty/SmartyResourceModule.php';
require __DIR__ . '/controller-cases.php';
require $root . '/src/Model/JetButtonDesign.php';

define('ABSPATH', $woo . '/');
define('_PS_MODE_DEV_', false);
require $woo . '/includes/class-jet-button-schemes.php';

class Tools
{
    public static function file_exists_cache(string $path): bool { return is_file($path); }
}

expect(JetButtonDesign::PALETTES === Jet_Button_Schemes::get_schemes(), 'The palette values differ from pinned Woo.');
foreach (['jet.png', 'jet_card.png', 'jet_logo.png'] as $image) {
    expect(hash_file('sha256', "$root/views/templates/img/$image") === hash_file('sha256', "$woo/images/$image"),
        "Asset $image differs from pinned Woo.");
}
expect(hash_file('sha256', "$root/views/fonts/exo-2/Exo2-Variable.ttf") === hash_file('sha256', "$woo/fonts/Exo2-Variable.ttf")
    && is_file("$root/views/fonts/exo-2/OFL.txt"), 'The Admin font or its license differs.');
expect(is_file("$root/css/creditjet_wide_button.css"), 'The shared custom button stylesheet is missing.');

$moduleParent = dirname($root);
if (basename($root) !== 'creditjet') {
    $moduleParent = sys_get_temp_dir() . '/jet-visual-module-' . bin2hex(random_bytes(6));
    mkdir($moduleParent, 0700);
    symlink($root, $moduleParent . '/creditjet');
    register_shutdown_function(static function () use ($moduleParent): void {
        unlink($moduleParent . '/creditjet');
        rmdir($moduleParent);
    });
}
$compile = sys_get_temp_dir() . '/jet-visual-smarty-' . bin2hex(random_bytes(6));
register_shutdown_function(static function () use ($compile): void {
    foreach (glob($compile . '/*') as $file) {
        unlink($file);
    }
    if (is_dir($compile)) {
        rmdir($compile);
    }
});

$smarty = new Smarty();
$smarty->setCompileDir($compile);
$smarty->escape_html = true;
$smarty->registerResource('module', new SmartyResourceModuleCore([$moduleParent . '/']));
// PrestaShop's Smarty modifier passes HTML escaping through to Smarty's auto-escape.
$smarty->registerPlugin('modifier', 'escape', static fn ($value) => $value);

function renderButtons(string $page, array $settings = [], array $financial = [], bool $logged = true): DOMXPath
{
    global $smarty;
    $result = runCurrencyCase("$page-card", ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'], 'render', [
        'financial' => ['settings' => $settings] + $financial, 'visualButtons' => true, 'logged' => $logged,
    ]);
    expectNoEffects($result, "$page hook");
    $smarty->clearAllAssign();
    $smarty->assign($result['rendered']['variables']);
    $html = $smarty->fetch($result['rendered']['result']);
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

$wide = [
    'JET_BUTTON_TYPE' => 'wide', 'JET_BTN_TEXT' => 'Регулярен "А" & Б', 'JET_BTN_TEXT_CARD' => 'Твоята карта',
    'JET_BTN_MAX_WIDTH' => '30', 'JET_BTN_ROUND' => '0', 'JET_BTN_FONT' => '36', 'JET_GAP' => '14',
    'JET_Z1' => 'Покупка & кредит',
];
foreach (['product', 'cart'] as $page) {
    $standard = renderButtons($page);
    expect($standard->query('//button[@id="btn_jet" and @type="button"]/img[contains(@src, "/jet.png")]')->length === 1
        && $standard->query('//button[@id="btn_jet_card" and @type="button"]/img[contains(@src, "/jet_card.png")]')->length === 1
        && $standard->query('//button[@id="btn_jet" and contains(@class, "jet_wide_button")]')->length === 0, "Default Standard changed on $page.");

    foreach (Jet_Button_Schemes::get_schemes() as $id => $palette) {
        $buttons = renderButtons($page, $wide + ['JET_BUTTON_SCHEME' => (string) $id]);
        $style = $buttons->evaluate('string(//*[@class="jet_wide_button_wrap"]/@style)');
        expect($style === Jet_Button_Schemes::wrap_inline_style($id)
            . '--jet-wide-max-width:30px;--jet-wide-radius:0px;--jet-wide-font-size:36px;',
            "The $page style differs from Woo palette $id.");
        expect($buttons->query('//button[@type="button" and (@id="btn_jet" or @id="btn_jet_card")]')->length === 2
            && $buttons->evaluate('string(//*[@id="btn_jet"]//*[@class="jet_wide_button_label"])') === $wide['JET_BTN_TEXT']
            && $buttons->evaluate('string(//*[@id="btn_jet_card"]//*[@class="jet_wide_button_label"])') === $wide['JET_BTN_TEXT_CARD']
            && $buttons->query('//img[@class="jet_wide_button_logo" and contains(@src, "/jet_logo.png")]')->length === 2,
            "The Custom $page labels, triggers or logos are incorrect.");
        expect(trim($buttons->evaluate('string(//*[@class="jet_button_div_txt"])')) === $wide['JET_Z1']
            && $buttons->query('//*[@id="jet_static_token" and @value != ""]')->length === 1
            && $buttons->query('//*[@id="jet_submit_token" and @value != ""]')->length === 1,
            "The $page title or request tokens changed.");
        if ($page === 'cart') {
            expect($buttons->query('//button[@data-jet-cart-channel="jet" and @data-jet-term and not(@hidden)]')->length === 1
                && $buttons->query('//button[@data-jet-cart-channel="jet_card" and @data-jet-term and not(@hidden)]')->length === 1
                && $buttons->evaluate('string(//*[@id="jet-product-button-container"]/@data-jet-source)') !== ''
                && $buttons->evaluate('string(//*[@id="jet_vnoska_card"])') !== ''
                && str_contains($buttons->evaluate('string(//*[@id="jet-product-button-container"]/@style)'), 'padding-top:14px;'),
                'Cart Custom channel availability, installment, spacing or source changed.');
        } else {
            expect($buttons->evaluate('string(//*[@id="jet-product-button-container"]/@style)') === 'padding-top:14px;'
                && $buttons->query('//*[@id="jet_product_id" and @value="201"]')->length === 1
                && $buttons->query('//*[@id="jet_vnoska" and string(.)=""]')->length === 1
                && $buttons->query('//*[@id="jet_vnoska_card" and string(.)=""]')->length === 1,
                'Product Custom spacing or live installment targets changed.');
        }
    }

    $hidden = renderButtons($page, $wide + ['JET_BTN_LOGO' => '0', 'JET_VNOSKA' => 0, 'JET_CARD_IN' => 0]);
    expect($hidden->query('//img[@class="jet_wide_button_logo"]|//*[@id="jet_vnoska"]|//*[@id="btn_jet_card"]')->length === 0,
        "An OFF setting did not suppress the corresponding $page content.");
    $marker = '<img data-visual-injection src=x onerror=alert(1)>';
    $malformed = renderButtons($page, array_replace($wide, [
        'JET_BTN_TEXT' => $marker, 'JET_Z1' => $marker, 'JET_BTN_FONT' => '12;visibility:hidden',
    ]));
    expect($malformed->query('//*[@data-visual-injection or @onerror]')->length === 0
        && $malformed->evaluate('string(//*[@id="btn_jet"]//*[@class="jet_wide_button_label"])') === 'Купи на изплащане с'
        && str_contains($malformed->evaluate('string(//*[@class="jet_wide_button_wrap"]/@style)'), '--jet-wide-font-size:14px;'),
        "Stored unsafe input reached output on $page.");
}
$unavailable = renderButtons('cart', $wide, ['nativeAmount' => 10]);
expect($unavailable->query('//button[@data-jet-cart-channel and @hidden and not(@data-jet-term)]')->length === 2,
    'Custom Cart buttons became available below the principal threshold.');

$directory = getenv('JET_VISUAL_HTML_DIR');
if ($directory !== false) {
    foreach (['product', 'cart'] as $page) {
        $buttons = renderButtons($page, ['JET_BUTTON_TYPE' => 'wide']);
        $html = $buttons->document->saveHTML($buttons->query('//*[@id="jet-product-button-container"]')->item(0))
            . $buttons->document->saveHTML($buttons->query('//*[@id="jet-product-popup-container"]')->item(0));
        file_put_contents("$directory/$page.html", preg_replace('~https?://[^/]+/modules/~', 'modules/', $html));
    }
}
echo "PASS native Smarty renders Product and Cart Standard and Custom, exact palettes/assets, channel state, installments and escaping.\n";
