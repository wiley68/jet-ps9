<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php tests/opc-restriction.php <extracted PrestaShop 9.2.1 release>\n");
    exit(1);
}

require __DIR__ . '/controller-cases.php';

$release = rtrim($argv[1], '/');
$opc = $release . '/modules/ps_onepagecheckout';
expect(str_contains(file_get_contents("$opc/config.xml"), '<![CDATA[0.6.7]]>'), 'Use the target OPC 0.6.7 source.');

foreach ([
    'absent' => 'checkout',
    'uninstalled' => 'checkout',
    'layout-off' => 'checkout',
    'core-fallback' => 'checkout',
    'before-bootstrap' => 'checkout',
    'active' => 'checkout',
    'refresh' => 'checkout',
    'product' => 'product',
    'cart' => 'cart',
    'disabled' => 'checkout',
] as $flow => $page) {
    $result = runCurrencyCase("$page-regular", ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'], 'render', [
        'opcCheckout' => ['release' => $release, 'flow' => $flow],
        'checkoutForms' => true,
        'financial' => ['settings' => ['JET_STATUS_IN' => 1, 'JET_CART_SHOW' => 1, 'JET_CARD_IN' => 1]],
    ]);
    expectNoEffects($result, $flow);
    $render = $result['rendered'];
    if ($page !== 'checkout') {
        $template = $page === 'product' ? 'creditjet' : 'shoppingbag';
        expect($render['result'] === "module:creditjet/views/templates/hook/$template.tpl" && $render['card'] === 1,
            "OPC configuration changed Product or Cart financing for $flow.");
        expect($page === 'product' ? !empty($render['variables']['jet_vnoski'])
            : !empty($render['terms']['jet']) && !empty($render['terms']['jet_card']),
            "OPC configuration changed the initial financing terms for $flow.");
    } elseif (in_array($flow, ['active', 'refresh'], true)) {
        expect($render['result'] === [] && $render['options'] === [] && $render['variables'] === [],
            "OPC exposed a payment option or created financing form data for $flow.");
    } else {
        expect($render['result'] === ['creditjet', 'creditjetcard'], "Standard Checkout lost an option for $flow.");
    }
    echo "PASS $flow\n";
}
