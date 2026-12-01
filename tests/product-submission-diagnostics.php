<?php

declare(strict_types=1);

require __DIR__ . '/controller-cases.php';

const EUR_CONTEXT = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];

function roundingApplication(string $scenario, int $type, int $quantity, float $lineNet, float $cartNet, array $case = []): array
{
    $financial = $case['financial'] ?? [];
    $financial += [
        'productSelection' => [1, 1, $quantity],
        'productGrossUnit' => 1000.0,
        'productNetUnit' => 833.333333,
        'productLine' => ['total_wt' => 1000.0 * $quantity, 'total' => $lineNet],
        'productTotals' => [1 => [$cartNet, 1000.0 * $quantity], 3 => [$cartNet, 1000.0 * $quantity]],
        'settings' => ['PS_ROUND_TYPE' => $type],
    ];
    $case['financial'] = $financial;
    $quote = runCurrencyCase($scenario, EUR_CONTEXT, 'calculate', $case)['response'];
    expect(isset($quote['jet_vnoska']), 'The reference Product quote could not be issued.');
    $case['quotedPrice'] = $quote['jet_priceall'];
    $case['financial']['installment'] = $quote['jet_vnoska'];

    return runCurrencyCase($scenario, EUR_CONTEXT, 'submit', $case);
}

function expectLog(array $result, string $code, string $stage, int $cart, ?string $detail = null, string $flow = 'product'): void
{
    $message = "[JET] $code flow=$flow shop=1 cart=$cart stage=$stage";
    if ($detail !== null) {
        $message .= ' detail=' . $detail;
    }
    expect(in_array([$message, 3, 'MailerMessage', $cart, false], $result['diagnostics'], true), "Missing diagnostic $code $stage $detail.");
}

foreach (['product-regular', 'product-card'] as $scenario) {
    foreach ([true, false] as $logged) {
        $result = roundingApplication($scenario, 2, 1, 833.33, 833.33, ['logged' => $logged]);
        $order = reset($result['nativeOrders']);
        $line = $order['detail'][0];
        expect($result['response']['success'] === 'success' && count($result['nativeOrders']) === 1 && count($result['bank']) === 1
            && !$result['diagnostics'] && $order['id_carrier'] === 1 && $result['nativeCartDelivery'][$order['id_cart']] === [0, '']
            && $result['cookieCart'] === 81 && $order['total_paid_tax_incl'] === 1000 && $order['total_paid_tax_excl'] === 833.33
            && $line['product_id'] === 1 && $line['product_attribute_id'] === 1 && $line['product_quantity'] === 1
            && $line['unit_price_tax_incl'] === 1000 && $line['unit_price_tax_excl'] === 833.333333
            && $line['total_price_tax_incl'] === 1000 && $line['total_price_tax_excl'] === 833.33
            && $order['total_shipping_tax_incl'] === 0 && $order['total_shipping_tax_excl'] === 0,
            "$scenario failed the runtime Product rounding regression.");
    }
}

// Independently specified native rows, in the order of the native round-type constants.
foreach ([1 => [2499.99, 2499.99], 2 => [2500.0, 2500.0], 3 => [2499.999999, 2500.0]] as $type => [$lineNet, $cartNet]) {
    $result = roundingApplication('product-regular', $type, 3, $lineNet, $cartNet);
    $order = reset($result['nativeOrders']);
    expect($result['response']['success'] === 'success' && count($result['bank']) === 1 && !$result['diagnostics']
        && $order['detail'][0]['total_price_tax_excl'] == $lineNet && $order['total_paid_tax_excl'] == $cartNet,
        "Product multi-quantity rounding failed for PS_ROUND_TYPE=$type.");
}
$precise = roundingApplication('product-card', 2, 1, 833.333, 833.333, ['financial' => ['computingPrecision' => 3]]);
expect($precise['response']['success'] === 'success', 'Product used hardcoded two-decimal rounding.');
$halfEven = roundingApplication('product-card', 2, 1, 833.32, 833.32, ['financial' => [
    'productNetUnit' => 833.325, 'settings' => ['PS_ROUND_TYPE' => 2, 'PS_PRICE_ROUND_MODE' => 4],
]]);
expect($halfEven['response']['success'] === 'success', 'Product ignored the configured native rounding mode.');

foreach ([
    'product_line_net_total' => ['productLine' => ['total' => 833.34]],
    'product_line_gross_total' => ['productLine' => ['total_wt' => 1000.01, 'total' => 833.33]],
    'product_line_identity_unit_or_quantity' => ['productLine' => ['price' => 833.333334, 'total' => 833.33]],
    'product_signed_gross_total' => ['productTotals' => [1 => [833.33, 1000.01], 3 => [833.33, 1000.01]]],
    'product_cart_total' => ['productTotals' => [1 => [833.33, 1000.0], 3 => [833.34, 1000.0]]],
    'product_shipping_total' => ['productTotals' => [1 => [833.33, 1000.0], 3 => [834.33, 1001.0], 5 => [1.0, 1.0]]],
] as $detail => $financial) {
    $result = roundingApplication('product-regular', 2, 1, 833.33, 833.33, ['financial' => $financial]);
    expect($result['response']['code'] === 'financing_order_unreconciled' && !$result['nativeOrders']
        && !$result['messages'] && $result['counterNext'] === 42 && $result['cookieCart'] === 81,
        "A genuine $detail difference reached the order or changed the shopper's cart.");
    expectLog($result, 'financing_order_unreconciled', 'cart_preparation', 82, $detail);
}
$persisted = roundingApplication('product-regular', 2, 1, 833.33, 833.33, ['fail' => ['wrong_total' => true]]);
expect(count($persisted['nativeOrders']) === 1 && !$persisted['messages'] && $persisted['counterNext'] === 42,
    'A persisted order mismatch reached delivery.');
expectLog($persisted, 'financing_order_unreconciled', 'order_reconciliation', 82, 'persisted_order_totals');

foreach ([
    'invalid_bank_configuration' => ['financial' => ['settings' => ['JET_EMAIL' => 'bank@example.invalid,invalid']]],
    'invalid_offer' => ['skipOffer' => true],
    'stale_offer' => ['offerIssued' => time() - 1801],
] as $code => $input) {
    $result = runCurrencyCase('product-regular', EUR_CONTEXT, 'submit', $input);
    expectNoEffects($result, $code);
    expectLog($result, $code, 'submission', 81);
    expect(count($result['diagnostics']) === 1, 'A rejected application was logged repeatedly.');
}

foreach ([
    'guest' => ['financing_order_unreconciled', 'customer_preparation', 'financing_guest_failed', 0],
    'address' => ['processing', 'address_preparation', 'financing_address_failed', 0],
    'cart_update' => ['financing_order_unreconciled', 'cart_preparation', 'financing_cart_failed', 82],
    'order' => ['financing_order_unreconciled', 'native_order_creation', 'financing_order_failed', 82],
    'counter' => ['counter_storage_error', 'counter_allocation', null, 82],
] as $fault => [$code, $stage, $detail, $cart]) {
    $result = runCurrencyCase('product-regular', EUR_CONTEXT, 'submit', ['logged' => false, 'fail' => [$fault => true]]);
    if ($cart === 0) {
        expect(in_array(["[JET] $code flow=product shop=1 cart=0 stage=$stage detail=$detail", 3, 'MailerMessage', null, false],
            $result['diagnostics'], true), "Missing diagnostic for $fault before cart creation.");
    } else {
        expectLog($result, $code, $stage, $cart, $detail);
    }
    expect(count($result['diagnostics']) === 1 && !$result['messages'], "Failure $fault was logged repeatedly or reached delivery.");
}

$split = runCurrencyCase('product-regular', EUR_CONTEXT, 'submit', ['predictedSplit' => true]);
expectLog($split, 'financing_order_unreconciled', 'cart_preparation', 82, 'native_package_count');
$replay = runCurrencyCase('product-regular', EUR_CONTEXT, 'lifecycle-probe', ['fail' => ['wrong_total' => true]]);
expect(count($replay['diagnostics']) === 1, 'Replay logged an already held order again.');

$secrets = '0001010003 private-name private-phone outsider@example.invalid private-street SMTP-secret signed-offer-token';
$privateFailure = runCurrencyCase('product-regular', EUR_CONTEXT, 'submit', [
    'r1' => ['globalCart' => true, 'productException' => $secrets], 'fail' => ['logger' => true],
]);
expect($privateFailure['response']['code'] === 'financing_order_unreconciled' && !$privateFailure['messages']
    && $privateFailure['counterNext'] === 42 && count($privateFailure['diagnostics']) === 1,
    'A logger exception changed the lifecycle outcome.');
$loggedText = json_encode($privateFailure['diagnostics'], JSON_THROW_ON_ERROR);
foreach (explode(' ', $secrets) as $secret) {
    expect(!str_contains($loggedText, $secret), 'Diagnostic output exposed exception or applicant data.');
}

foreach (['bank_failed' => ['failed', 'failed'], 'partial' => ['accepted', 'failed'], 'uncertain' => ['accepted', 'uncertain']] as $outcome => [$first, $second]) {
    $result = runCurrencyCase('product-card', EUR_CONTEXT, 'submit', [
        'financial' => ['settings' => ['JET_EMAIL' => 'bank@example.invalid,other@example.invalid']],
        'mailScript' => ['bank@example.invalid' => $first, 'other@example.invalid' => $second],
    ]);
    $counts = array_count_values([$first, $second]);
    expectLog($result, $outcome, 'bank_delivery', 82,
        sprintf('accepted=%d failed=%d uncertain=%d', $counts['accepted'] ?? 0, $counts['failed'] ?? 0, $counts['uncertain'] ?? 0));
    expect(count($result['diagnostics']) === 1, 'Bank delivery logged more than one outcome.');
}
$secondary = runCurrencyCase('checkout-regular', EUR_CONTEXT, 'submit', [
    'mailScript' => ['merchant@example.invalid' => 'failed', 'applicant@example.invalid' => 'uncertain'],
]);
expect(count($secondary['diagnostics']) === 2 && count($secondary['bank']) === 1 && count($secondary['nativeOrders']) === 1,
    'Secondary logging changed the primary outcome.');
expectLog($secondary, 'failed', 'merchant_notification', 81, null, 'checkout');
expectLog($secondary, 'uncertain', 'customer_notification', 81, null, 'checkout');
$calculation = runCurrencyCase('product-regular', EUR_CONTEXT, 'calculate');
expect($calculation['diagnostics'] === [], 'Routine calculator AJAX wrote a diagnostic.');

echo "PASS native Product rounding, exact financial integrity and privacy-safe submission diagnostics.\n";
