<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php tests/single-shop.php <extracted PrestaShop 9.2.1 release>\n");
    exit(1);
}

require __DIR__ . '/controller-cases.php';

$release = rtrim($argv[1], '/');
$currency = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];
$settings = ['financial' => ['settings' => ['JET_CARD_IN' => 1]]];
$disabled = ['id_shop' => 2, 'active' => 0, 'deleted' => 0];
$standard = ['release' => $release, 'flow' => 'core-fallback'];
$checks = 0;
foreach (['product', 'cart', 'checkout'] as $page) {
    foreach (['regular', 'card'] as $channel) {
        $scenario = "$page-$channel";
        $renderInput = $settings + ['checkoutForms' => true, 'opcCheckout' => $standard];
        $render = runCurrencyCase($scenario, $currency, 'render', $renderInput);
        $quote = runCurrencyCase($scenario, $currency, 'calculate')['response'];
        expect(isset($quote['jet_offer']) && $render['rendered']['result'] === match ($page) {
            'product' => 'module:creditjet/views/templates/hook/creditjet.tpl',
            'cart' => 'module:creditjet/views/templates/hook/shoppingbag.tpl',
            'checkout' => ['creditjet', 'creditjetcard'],
        }, "$scenario lost Single Shop controls or quoting.");
        $checks++;

        foreach ([
            'existing shop after activation' => ['shops' => [1, 2]],
            'second shop with inherited configuration' => ['shop' => 2, 'shops' => [1, 2]],
            'disabled second shop' => ['shops' => [1, $disabled]],
            'failed scope query' => ['shopLookupFailure' => 'false'],
            'scope query exception' => ['shopLookupFailure' => 'exception'],
            'no non-deleted shop' => ['shops' => []],
        ] as $label => $scope) {
            $label = "$scenario $label";
            $render = runCurrencyCase($scenario, $currency, 'render', $scope + $renderInput);
            expect($render['rendered']['result'] === ($page === 'checkout' ? [] : null)
                && $render['rendered']['variables'] === [], "$label exposed financing controls or tokens.");
            expectNoEffects($render, "$label render");
            $deniedQuote = runCurrencyCase($scenario, $currency, 'calculate', $scope + $settings);
            expect(($deniedQuote['response']['code'] ?? null) === 'financing_unavailable'
                && !isset($deniedQuote['response']['jet_offer']), "$label issued an offer or exposed an internal error.");
            expectNoEffects($deniedQuote, "$label quote");

            foreach ([['skipOffer' => true], ['offer' => $quote]] as $form) {
                $submission = runCurrencyCase($scenario, $currency, 'submit', $scope + $settings + $form);
                if ($page === 'checkout') {
                    expect($submission['redirect'] === 'https://shop.example.invalid/order'
                        && count($submission['errors']) === 1, "$label Checkout failed to reject the form safely.");
                } else {
                    expect(($submission['response']['code'] ?? null) === 'financing_unavailable', "$label accepted the form.");
                }
                expectNoEffects($submission, "$label submission");
                expect($submission['counterNext'] === 42 && !$submission['nativeOrders'], "$label changed native history or the counter.");
                $checks++;
            }
        }

        $transition = runCurrencyCase($scenario, $currency, 'shop-scope-transition', $settings);
        expect($transition['rendered']['blocked'] === 'financing_unavailable' && $transition['rendered']['preserved']
            && $transition['rendered']['restored']['success'] === 'success'
            && count($transition['nativeOrders']) === 1 && count($transition['attempts']) === 1
            && $transition['counterNext'] === 43 && array_column($transition['deliveryAttempts'], 'number') === [42],
            "$scenario did not restore the original configuration and counter after deleting shop 2.");
        $checks++;
    }
}

$refresh = runCurrencyCase('checkout-card', $currency, 'render', [
    'shops' => [1, 2], 'shop' => 2, 'checkoutForms' => true,
    'opcCheckout' => ['release' => $release, 'flow' => 'refresh'],
] + $settings);
expect($refresh['rendered']['result'] === [] && $refresh['rendered']['variables'] === [], 'OPC refresh exposed JET in unsupported scope.');
expectNoEffects($refresh, 'OPC refresh');
$checks++;

foreach (['cart-regular', 'cart-card'] as $scenario) {
    $reserved = runCurrencyCase($scenario, $currency, 'shop-scope-transition', [
        'history' => 'reserved', 'logged' => false, 'fail' => ['before_dispatch' => true],
    ] + $settings);
    $history = $reserved['rendered'];
    expect($history['state'] === 'reserved' && $history['replay']['code'] === 'processing' && $history['preserved']
        && $history['restored']['success'] === 'success' && $reserved['counterNext'] === 43
        && count($reserved['attempts']) === 1 && count($reserved['nativeOrders']) === 1
        && array_column($reserved['deliveryAttempts'], 'number') === [42],
        "$scenario did not pause recovery or resume with its original order and reservation.");

    $completed = runCurrencyCase($scenario, $currency, 'shop-scope-transition', ['history' => 'completed'] + $settings);
    $history = $completed['rendered'];
    expect($history['state'] === 'completed' && $history['preserved'] && $history['replay'] === $history['first']
        && $history['restored'] === $history['first'] && $completed['counterNext'] === 43
        && count($completed['attempts']) === 1 && count($completed['nativeOrders']) === 1
        && array_column($completed['deliveryAttempts'], 'number') === [42],
        "$scenario could not retrieve the historical outcome without changes or redelivery.");
    $checks += 2;
}

echo "PASS $checks Single Shop checks across Product, Cart, native Checkout, OPC refresh and historical recovery.\n";
