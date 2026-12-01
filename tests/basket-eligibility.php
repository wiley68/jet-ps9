<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/controller-cases.php';
require __DIR__ . '/../../jet-woo/tests/basket-bootstrap.php';

const EUR = ['default' => 'USD', 'effective' => 'EUR', 'cart' => 'EUR'];
const TERMS = [3, 6, 9, 10, 12, 15, 18, 24, 30, 36];

function promo(int $id, string $product, string $rate, array $overrides = []): array
{
    return $overrides + [
        'id' => $id, 'product' => $product, 'rate' => $rate, 'minimum' => 75.00,
        'terms' => TERMS, 'start' => '2026-01-15', 'end' => '2026-01-15',
    ];
}

function item(int $id, int $combination = 0, int $quantity = 1, float $price = 100.00): array
{
    return [
        'id_product' => $id, 'id_product_attribute' => $combination, 'id_category_default' => 31,
        'cart_quantity' => $quantity, 'price_wt' => $price, 'total_wt' => $price * $quantity,
    ];
}

function wooSource(array $financial): array
{
    basket_reset();
    $GLOBALS['wpdb']->today = '2026-01-15 00:00:00';
    foreach ($financial['promotions'] ?? [] as $row) {
        basket_promo($row['product'], $row['rate'], implode('_', $row['terms']), [
            'id' => $row['id'], 'jet_product_price' => $row['minimum'],
            'jet_product_start' => $row['start'] . ' 00:00:00',
            'jet_product_end' => $row['end'] . ' 00:00:00',
        ]);
    }
    foreach ($financial['settings'] ?? [] as $key => $value) {
        $GLOBALS['basket_options'][strtolower($key)] = $value;
    }

    return jet_financial_source($financial['nativeAmount'], array_map(
        static fn (array $line) => jet_financial_line(
            $line['id_product'], $line['id_product_attribute'], $line['cart_quantity'], $line['price_wt']
        ),
        $financial['products']
    ));
}

function basketRequest(string $scenario, string $operation, array $financial, array $input = [], array $currency = EUR): array
{
    $financial['settings'] = ($financial['settings'] ?? []) + ['JET_CARD_IN' => 1];

    return runCurrencyCase($scenario, $currency, $operation, ['financial' => $financial] + $input);
}

function expectCalculation(array $actual, array $expected, string $label): void
{
    foreach ($expected as $field => $value) {
        $normalized = $field === 'jet_vnoski' ? (string) $value : number_format($value, 2, '.', '');
        expect(($actual[$field] ?? null) === $normalized, "$label differs from Woo for $field.");
    }
}

try {
    $base = ['nativeAmount' => 449.35, 'products' => [item(201, 701, 2, 179.45), item(202, 0, 1, 90.45)]];
    $rows = [
        ['one without promotions', ['products' => [item(201)]], [true, true]],
        ['multiple without promotions', [], [true, true]],
        ['one with a promotion', ['products' => [item(201)], 'promotions' => [promo(1, '201', '0.50')]], [true, true]],
        ['both at zero', ['promotions' => [promo(1, '201', '0.00'), promo(2, '202', '0.00')]], [true, true]],
        ['different promos', ['promotions' => [promo(1, '201', '0.00'), promo(2, '202', '1.00')]], [false, false]],
        ['regular only', ['promotions' => [promo(1, '201', '1.40')]], [true, false]],
        ['card only', ['promotions' => [promo(1, '202', '1.00')]], [false, true]],
        ['wildcard overrides standard', ['promotions' => [promo(1, '*', '0.00')]], [true, true]],
        ['specific before wildcard and lowest applicable row', ['promotions' => [
            promo(1, '*', '0.00'), promo(4, '201', '-1.00'), promo(3, '201', '0.00'),
            promo(2, '201', '-1.00', ['start' => '2026-01-16']), promo(1, '201', '-1.00', ['end' => '2026-01-14']),
        ]], [true, true]],
        ['minimum at principal boundary', ['promotions' => [promo(1, '201', '0.00', ['minimum' => 423.85])]], [false, false]],
        ['minimum one cent above principal', ['promotions' => [promo(1, '201', '0.00', ['minimum' => 423.86])]], [true, true]],
        ['exclusion first', ['promotions' => [promo(1, '201', '-1.00')]], [false, false]],
        ['exclusion last after conflict', ['products' => [item(201), item(203), item(202)], 'promotions' => [
            promo(1, '201', '0.00'), promo(2, '202', '-1.00'),
        ]], [false, false]],
        ['specific exclusion wins', ['promotions' => [promo(1, '*', '0.00'), promo(2, '202', '-1.00')]], [false, false]],
        ['combination uses parent and repeated lines remain separate', [
            'products' => [item(201, 701, 2), item(201, 702), item(201, 702, 4), item(202)],
            'promotions' => [promo(1, '701', '-1.00'), promo(2, '201', '0.00'), promo(3, '202', '0.00')],
        ], [true, true]],
        ['historic composite ignored', ['promotions' => [promo(1, '201_202', '-1.00')]], [true, true]],
        ['equal at reference rate precision', ['settings' => ['JET_PURCENT' => '1.404'], 'promotions' => [promo(1, '201', '1.40')]], [true, false]],
        ['master disabled', ['settings' => ['JET_STATUS_IN' => 0]], [false, false]],
        ['card disabled', ['settings' => ['JET_CARD_IN' => 0]], [true, false]],
        ['term-specific exclusion', ['promotions' => [promo(1, '201', '-1.00', ['terms' => [12]])]], [false, false]],
        ['term-specific conflict', ['promotions' => [promo(1, '201', '0.00', ['terms' => [12]])]], [false, false]],
        ['listed invalid term', ['term' => 5], [false, false]],
        ['zero term', ['term' => 0], [false, false]],
        ['term becomes out of range', ['term' => 36, 'nativeAmount' => 300.99], [false, false]],
        ['term at threshold', ['term' => 30, 'nativeAmount' => 301, 'down' => 0], [true, true]],
        ['principal one cent below floor', ['nativeAmount' => 100, 'down' => 25.01, 'term' => 3], [false, false]],
        ['principal at floor', ['nativeAmount' => 100, 'down' => 25, 'term' => 3], [true, true]],
        ['installment floor separates channels', ['nativeAmount' => 80, 'down' => 0, 'term' => 9], [true, false]],
        ['display rounding at installment floor', ['nativeAmount' => 89.96, 'down' => 0, 'term' => 9, 'promotions' => [promo(1, '*', '0.00')]], [true, true]],
        ['virtual cart shares eligibility', ['virtual' => true], [true, true]],
    ];

    foreach ($rows as [$label, $overrides, $eligibility]) {
        $financial = $overrides + $base + ['term' => 12, 'down' => '25.50'];
        $source = wooSource($financial);
        foreach (['jet' => 'regular', 'jet_card' => 'card'] as $gateway => $method) {
            $card = $method === 'card';
            $expected = jet_check_basket_scheme($source, $gateway, $financial['term'], $financial['down']);
            expect($expected['valid'] === $eligibility[(int) $card], "$label $method unexpected reference eligibility.");
            $cart = basketRequest("cart-$method", 'calculate', $financial);
            $checkout = basketRequest("checkout-$method", 'calculate', $financial);
            expectNoEffects($cart, "$label $method Cart quote");
            expectNoEffects($checkout, "$label $method Checkout quote");
            $offerFields = array_flip(['jet_offer', 'jet_expires', 'jet_submission_id']);
            expect(array_diff_key($cart['response'], $offerFields) === array_diff_key($checkout['response'], $offerFields),
                "$label $method Cart and Checkout eligibility differs.");
            $quote = $cart['response'];
            if ($expected['valid']) {
                expectCalculation($quote, $expected['calculation'], "$label $method");
                expect($quote['jet_eligible'] === true, "$label $method missing eligibility.");
                $alternative = jet_check_basket_scheme($source, $card ? 'jet' : 'jet_card', $financial['term'], $financial['down']);
                $field = $card ? 'jet_vnoska_regular' : 'jet_vnoska_card';
                expect(($quote[$field] ?? null) === ($alternative['valid'] ? number_format($alternative['calculation']['jet_vnoska'], 2, '.', '') : null),
                    "$label $method leaked or misquoted its alternative.");
            } else {
                expect($quote['code'] === ($expected['constraint'] ?? $expected['reason']), "$label $method rejection differs from Woo.");
                expect(!isset($quote['jet_vnoska']), "$label $method returned figures on rejection.");
            }
            $ids = array_map(static fn (array $item) => (string) $item['id_product'], $financial['products']);
            foreach ($cart['promotionRequests'] as [$id, $term, $principal]) {
                expect(($id === '*' || in_array($id, $ids, true)) && $term === $financial['term']
                    && abs($principal - ($financial['nativeAmount'] - (float) $financial['down'])) < 0.000001,
                    "$label $method looked up a different identity, term or principal.");
            }
            if ($label === 'combination uses parent and repeated lines remain separate') {
                $lookups = array_filter(array_column($cart['promotionRequests'], 0), static fn ($id) => $id !== '*');
                expect(array_values($lookups) === array_merge($ids, $ids), "$label collapsed the cart lines.");
            }
        }
    }

    $discoveries = [
        ['retains default', [], ['12', '12']],
        ['fallback after exclusion', ['promotions' => [promo(1, '*', '-1.00', ['terms' => [12]])]], ['3', '3']],
        ['fallback after conflict', ['promotions' => [promo(1, '201', '0.00', ['terms' => [12]])]], ['3', '3']],
        ['separate defaults after installment check', ['nativeAmount' => 80], ['9', '3']],
        ['initial total below minimum', ['nativeAmount' => 74.99], [null, null]],
        ['card only', ['promotions' => [promo(1, '201', '1.00')]], [null, '12']],
        ['regular only', ['promotions' => [promo(1, '201', '1.40')]], ['12', null]],
        ['neither', ['promotions' => [promo(1, '201', '-1.00')]], [null, null]],
        ['unsupported default', ['settings' => ['JET_VNOSKI_DEFAULT' => 5]], ['3', '3']],
        ['malformed default', ['settings' => ['JET_VNOSKI_DEFAULT' => 'malformed']], ['3', '3']],
    ];
    foreach ($discoveries as [$label, $overrides, $expectedTerms]) {
        $financial = $overrides + $base + ['discover' => '1'];
        $source = wooSource($financial);
        $preferred = jet_initial_financing_term($source['amount'], get_option('jet_vnoski_default'));
        $cart = basketRequest('cart-regular', 'calculate', $financial);
        $checkout = basketRequest('checkout-regular', 'calculate', $financial);
        $cartHook = basketRequest('cart-regular', 'render', $financial);
        $checkoutHook = basketRequest('checkout-regular', 'render', $financial);
        expect($cart['response'] === $checkout['response'], "$label discovery mismatch.");
        foreach ([$cart, $checkout, $cartHook, $checkoutHook] as $result) {
            expectNoEffects($result, "$label discovery");
        }
        foreach (['jet', 'jet_card'] as $index => $gateway) {
            $expected = jet_resolve_initial_basket_scheme($source, $gateway, $preferred);
            $scheme = $cart['response']['jet_schemes'][$gateway];
            expect($scheme['reason'] === $expected['reason'] && $scheme['constraint'] === $expected['constraint'], "$label wrong discovery outcome.");
            $term = $scheme['calculation']['jet_vnoski'] ?? null;
            expect($term === $expectedTerms[$index], "$label wrong discovered term for $gateway.");
            expect($cartHook['rendered']['terms'][$gateway] === $term, "$label Cart hook did not use discovered term.");
            $checkoutTerm = $checkoutHook['rendered']['terms'][$index ? 'creditjetcard' : 'creditjet'] ?? null;
            expect(($checkoutTerm === null ? null : (string) $checkoutTerm) === $term, "$label Checkout hook did not use discovered term.");
            if ($expected['valid']) {
                expectCalculation($scheme['calculation'], $expected['calculation'], "$label $gateway");
            }
        }
    }

    $hidden = basketRequest('cart-regular', 'calculate', ['settings' => ['JET_CART_SHOW' => 0], 'discover' => '1'] + $base);
    expect($hidden['response']['jet_schemes'] === ['jet' => null, 'jet_card' => null], 'Cart display switch ignored.');
    $disabled = basketRequest('cart-regular', 'calculate', ['settings' => ['JET_STATUS_IN' => 0], 'discover' => '1'] + $base);
    expect($disabled['response']['jet_schemes'] === ['jet' => null, 'jet_card' => null], 'Cart master switch ignored.');
    $empty = basketRequest('cart-regular', 'calculate', ['products' => []] + $base);
    expect($empty['response']['code'] === 'invalid_financial_source', 'Empty cart was quoted.');
    expectNoEffects($empty, 'Empty cart');

    $old = basketRequest('cart-regular', 'calculate', $base)['response'];
    $submit = ['quotedPrice' => $old['jet_priceall']];
    $fields = ['source' => $old['jet_source'], 'term' => 12, 'down' => '25.50', 'installment' => $old['jet_vnoska']];
    $changes = [
        'added line' => ['products' => [...$base['products'], item(203)]],
        'removed line' => ['products' => [item(201, 701, 2)]],
        'different combination' => ['products' => [item(201, 702, 2), item(202)]],
        'updated quantity' => ['products' => [item(201, 701, 3), item(202)]],
        'updated amount' => ['nativeAmount' => 439.35],
        'same total, changed coupon' => ['rules' => [['id_cart_rule' => 41]]],
        'same total, changed carrier' => ['carrier' => 2],
        'same total, changed tax breakdown' => ['totals' => [3 => [389.35, 449.35]]],
        'same total, changed shipping and discounts' => ['totals' => [2 => [4.50, 5.00], 5 => [4.50, 5.00]]],
        'same total, changed wrapping' => ['totals' => [6 => [1.50, 2.00]]],
    ];
    foreach ($changes as $label => $change) {
        foreach (['cart', 'checkout'] as $page) {
            $financial = $change + $fields + $base;
            $result = basketRequest("$page-regular", 'calculate', $financial);
            expect($result['response']['code'] === 'stale_cart_source', "$page accepted an old source after $label.");
            expectNoEffects($result, "$page quote after $label");
            $result = basketRequest("$page-regular", 'submit', $financial, $submit);
            expectNoEffects($result, "$page submit after $label");
            expect($page === 'cart' ? $result['response']['code'] === 'stale_financial_values' : $result['redirect'] !== null,
                "$page accepted a stale application after $label.");
        }
    }

    $rejections = [
        ['different_rates', 'regular', ['promotions' => [promo(1, '202', '1.00')]]],
        ['excluded', 'regular', ['promotions' => [promo(1, '202', '-1.00')]]],
        ['different_rates', 'card', ['promotions' => [promo(1, '202', '1.40')]]],
        ['financing_unavailable', 'card', ['settings' => ['JET_CARD_IN' => 0]]],
        ['invalid_financing_term', 'regular', ['term' => 5]],
        ['invalid_financing_term', 'card', ['term' => 36, 'nativeAmount' => 300]],
        ['financing_unavailable', 'regular', ['settings' => ['JET_STATUS_IN' => 0]]],
    ];
    $invalidCheckout = 'Условията за финансиране са невалидни или променени. Моля, преизчислете.';
    foreach ($rejections as [$reason, $channel, $overrides]) {
        foreach (['cart', 'checkout'] as $page) {
            foreach ([[], ['source' => $old['jet_source']]] as $current) {
                $result = basketRequest("$page-$channel", 'submit', $overrides + $current + $base);
                expectNoEffects($result, "$page $channel $reason");
                expect($result['bank'] === [], "$page $channel $reason produced a bank message.");
                if ($page === 'cart') {
                    expect(($result['response']['code'] ?? null) === $reason, "$page $channel $reason rejection mismatch.");
                } else {
                    expect($result['redirect'] !== null && $result['errors'] === [$invalidCheckout], "$page $channel $reason notice mismatch.");
                }
            }
        }
    }
    $switched = ['default' => 'USD', 'effective' => 'USD', 'cart' => 'USD'];
    foreach (['cart', 'checkout'] as $page) {
        $result = basketRequest("$page-regular", 'calculate', $base, [], $switched);
        expect($result['response']['code'] === 'non_eur_currency', "$page quoted a different currency.");
        expectNoEffects(basketRequest("$page-regular", 'submit', $fields + $base, $submit, $switched), "$page currency switch");
    }

    $sourceMessages = file_get_contents(__DIR__ . '/../../jet-woo/js/jetcredit_offers.js');
    $targetMessages = file_get_contents(__DIR__ . '/../js/creditjet_basket.js');
    foreach ([
        'Информация', 'Добре', 'Преизчисляване…', 'Изберете допустим срок за изплащане.',
        'Няма актуална потвърдена оферта. Моля, преизчислете условията.', 'Финансирането е достъпно само в евро.',
        'За избраните условия продуктите в количката не могат да бъдат закупени заедно на изплащане. Моля, изберете друг срок или условия.',
        'Ако желаете, можете да закупите на изплащане всеки продукт поотделно.',
    ] as $message) {
        expect(str_contains($sourceMessages, "'$message'") && str_contains($targetMessages, "\"$message\""), "Reference message mismatch.");
    }
    foreach (['class-jet-payment-gateway.php', 'class-card-jet-payment-gateway.php'] as $file) {
        expect(str_contains(file_get_contents(__DIR__ . "/../../jet-woo/includes/$file"), "'$invalidCheckout'"), 'Woo Checkout notice mismatch.');
    }
    $sending = 'Изпращане на заявката. Моля, изчакайте…';
    expect(str_contains(file_get_contents(__DIR__ . '/../../jet-woo/js/jetcredit_cart.js'), "'$sending'")
        && str_contains($targetMessages, "\"$sending\""), 'Woo Cart pending submission text mismatch.');

    printf(
        "PASS %d Woo/PS9 basket policies, %d discoveries, %d stale source changes, %d direct/stale reject cases, and exact message checks.\n",
        count($rows), count($discoveries), count($changes), count($rejections) * 4
    );
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
