<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/controller-cases.php';

try {
    $bankFixture = json_decode(file_get_contents(__DIR__ . '/fixtures/ps9-bank-protocol-v2.0.2.json'), true, 512, JSON_THROW_ON_ERROR);
    // Each row specifies the expected currency eligibility for Product and then Cart/Checkout.
    $matrix = [
        ['EUR', 'EUR', 'EUR', true, true],
        ['USD', 'EUR', 'EUR', true, true],
        ['BGN', 'EUR', 'EUR', true, true],
        ['GBP', 'EUR', 'EUR', true, true],
        ['EUR', 'BGN', 'BGN', false, false],
        ['EUR', 'USD', 'USD', false, false],
        ['USD', 'USD', 'USD', false, false],
        ['EUR', 'missing', 'EUR', false, false],
        ['EUR', 'invalid-id', 'EUR', false, false],
        ['EUR', 'mismatched-id', 'EUR', false, false],
        ['EUR', 'inactive', 'EUR', false, false],
        ['EUR', 'deleted', 'EUR', false, false],
        ['EUR', 'unavailable', 'EUR', false, false],
        ['EUR', 'invalid-rate', 'EUR', false, false],
        ['USD', 'EUR', 'USD', true, false],
        ['GBP', 'EUR', 'missing', true, false],
        ['EUR', 'EUR', 'invalid-id', true, false],
        ['EUR', 'USD', 'EUR', false, false],
        ['EUR', 'EUR', 'EUR', false, false, true],
    ];
    $checks = 0;
    foreach ($matrix as $row) {
        [$default, $effective, $cart, $productAllowed, $basketAllowed] = $row;
        $case = ['default' => $default, 'effective' => $effective, 'cart' => $cart, 'missingShop' => $row[5] ?? false];
        foreach (['product', 'cart', 'checkout'] as $page) {
            foreach (['regular', 'card'] as $channel) {
                $scenario = "$page-$channel";
                $isProduct = $page === 'product';
                $allowed = $isProduct ? $productAllowed : $basketAllowed;
                $label = "$default/$effective/$cart $scenario";

                $render = runCurrencyCase($scenario, $case, 'render');
                $output = $render['rendered']['result'];
                if ($page === 'checkout') {
                    $expectedOptions = $channel === 'card' ? ['creditjet', 'creditjetcard'] : ['creditjet'];
                    expect($output === ($allowed ? $expectedOptions : []), "$label payment options.");
                } else {
                    expect(is_string($output) === $allowed, "$label render availability.");
                    if ($allowed) {
                        expect($render['rendered']['card'] === ($channel === 'card' ? 1 : 0), "$label channel visibility.");
                    }
                }
                expect($render['rendered']['sign'] === ($allowed ? 'евро' : null), "$label EUR display.");
                expectNoEffects($render, "$label render");

                $quote = runCurrencyCase($scenario, $case, 'calculate');
                expectNoEffects($quote, "$label calculate");
                if ($allowed) {
                    $expectedAmount = $isProduct ? '358.90' : '449.35';
                    expect($quote['response']['jet_priceall'] === $expectedAmount, "$label native EUR total.");
                    $installment = $channel === 'card' ? 'jet_vnoska_card' : 'jet_vnoska';
                    $expectedInstallment = $isProduct
                        ? ($channel === 'card' ? '31.12' : '32.45')
                        : ($channel === 'card' ? '39.56' : '41.25');
                    expect($quote['response'][$installment] === $expectedInstallment, "$label installment.");
                    if ($isProduct) {
                        expect($quote['productPricing'] === [[201, true, 701, 2, 'EUR'], [201, false, 701, 2, 'EUR']], "$label native Product pricing and tax.");
                    } else {
                        expect($quote['cartPricing'] === [
                            [17, true, 3], [17, false, 3], [17, true, 1], [17, false, 1],
                            [17, true, 2], [17, false, 2], [17, true, 5], [17, false, 5],
                            [17, true, 6], [17, false, 6],
                        ], "$label native EUR Cart pricing and adjustments.");
                    }
                    $submit = runCurrencyCase($scenario, $case, 'submit', ['quotedPrice' => $quote['response']['jet_priceall']]);
                    expect($submit['bank'] === [$bankFixture['cases'][$scenario]], "$label changed the bank message.");
                    $method = $channel === 'card' ? 'PB Personal Finance - in installments with a credit card' : 'PB Personal Finance';
                    expect($submit['orders'] === [[17, 17, (float) $expectedAmount, $method]], "$label EUR Cart and order.");
                    $isProduct
                        ? expect($submit['cartEffects'][0] === ['add', 17], "$label standalone EUR cart construction.")
                        : expect(!array_filter($submit['cartEffects'], static fn (array $effect) => $effect[0] === 'add' || $effect[0] === 'delete'), "$label native cart reused.");
                } else {
                    expect(($quote['response']['code'] ?? null) === 'non_eur_currency', "$label calculator rejection.");
                    expect($quote['productPricing'] === [] && $quote['cartPricing'] === [], "$label priced a refused transaction.");
                    $submit = runCurrencyCase($scenario, $case, 'submit');
                    expectNoEffects($submit, "$label submit");
                    if ($page === 'checkout') {
                        expect($submit['redirect'] === 'https://shop.example.invalid/order', "$label Checkout rejection.");
                    } else {
                        expect(($submit['response']['code'] ?? null) === 'non_eur_currency', "$label direct submit rejection.");
                    }
                }
                $checks += 3;
            }
        }
    }

    $eur = ['default' => 'GBP', 'effective' => 'EUR', 'cart' => 'EUR'];
    $usd = ['default' => 'GBP', 'effective' => 'USD', 'cart' => 'USD'];
    foreach (array_keys($bankFixture['cases']) as $scenario) {
        $quote = runCurrencyCase($scenario, $eur, 'calculate');
        $afterSwitch = runCurrencyCase($scenario, $usd, 'submit', ['quotedPrice' => $quote['response']['jet_priceall']]);
        expectNoEffects($afterSwitch, "$scenario submit after currency switch");
        $wrongPrice = runCurrencyCase($scenario, $eur, 'submit', ['quotedPrice' => '9999.00']);
        expectNoEffects($wrongPrice, "$scenario submit with unverified price");
        $checks += 3;
    }

    $restrictions = runCurrencyCase('checkout-regular', $eur, 'install-restrictions');
    expect($restrictions['rendered'] === [true, 75], 'Fresh minimum must be €75.');
    expect($restrictions['inserts'] === [['module_currency', ['id_module' => 31, 'id_shop' => 1, 'id_currency' => 17]]],
        'Native payment restrictions must register only EUR in the GBP-base shop.');
    $checks++;

    echo "PASS $checks offline EUR controller and hook scenarios.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
