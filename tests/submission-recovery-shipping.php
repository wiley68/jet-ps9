<?php

declare(strict_types=1);

require __DIR__ . '/controller-cases.php';

function application(string $scenario, array $input = [], string $operation = 'submit'): array
{
    $currency = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];
    if ($operation === 'submit' && isset($input['financial']['nativeAmount'])) {
        $quote = runCurrencyCase($scenario, $currency, 'calculate', $input)['response'];
        $input['quotedPrice'] = $quote['jet_priceall'];
        $input['financial'] += ['installment' => $quote['jet_vnoska'], 'source' => $quote['jet_source']];
    }

    return runCurrencyCase($scenario, $currency, $operation, $input);
}

function assertHeldOrder(array $result, int $orders, string $label): void
{
    $attempt = $result['attempts'][0] ?? [];
    expect(count($result['nativeOrders']) === $orders && $attempt['state'] === 'order_held'
        && json_decode($attempt['order_ids'], true, 16, JSON_THROW_ON_ERROR) === array_keys($result['nativeOrders'])
        && $attempt['bank_number'] === null && $result['counterNext'] === 42
        && !$result['counters'] && !$result['deliveryAttempts'] && !$result['messages'], "$label crossed the reconciliation boundary.");
}

$counterFailure = ['logged' => false, 'fail' => ['counter' => true], 'clearFailure' => true];
$recovery = ['recoveryProbe' => true, 'detach' => true, 'authorization' => true];
foreach (['cart-regular', 'cart-card'] as $scenario) {
    foreach (['lifecycle-probe', 'r3-controller-resume'] as $operation) {
        $result = application($scenario, $counterFailure + ['r3' => $recovery], $operation);
        $before = $result['rendered']['beforeRetry'];
        expect($before['first']['code'] === 'processing' && $before['state'] === 'reconciled'
            && $before['number'] === null && $before['next'] === 42 && $before['dispatches'] === 0
            && count($before['orders']) === 1 && count($before['customers']) === 1 && count($before['addresses']) === 1,
            "$scenario did not preserve the unpaid first attempt at the failed counter boundary.");
        expect($result['customers'] === $before['customers'] && $result['addresses'] === $before['addresses']
            && $result['cartEffects'] === $before['cartEffects'] && array_keys($result['nativeOrders']) === $before['orders']
            && $result['deliveryAttempts'] === [['order_ids' => '[91]', 'number' => 42]]
            && count($result['bank']) === 1 && count($result['secondary']) === 1 && $result['counterNext'] === 43
            && $result['cookieCart'] === 100 && $result['activeCart'] === 100
            && $result['nativeOrders'][91]['total_paid_real'] == 0 && !$result['nativeOrders'][91]['valid'],
            "$scenario did not reuse the original unpaid order or touched the replacement cart.");
        expect($result['bank'] === application($scenario, ['logged' => false])['bank'], "$scenario changed the bank bytes on recovery.");

        $rejected = $result['rendered']['unauthorized'];
        expect($rejected['session'] === null && $rejected['context'] === null && $rejected['shop'] === null
            && $rejected['channel']['success'] === 'unsuccess' && $rejected['expired']['success'] === 'unsuccess'
            && $rejected['source'] === 'stale_offer' && $rejected['reissued'] === 'stale_offer' && $rejected['contact'] === 'stale_offer'
            && $rejected['amount'] === 'stale_financial_values' && $rejected['effects'] === [0, 42, 1],
            "$scenario let an unrelated, changed or expired request authorize recovery.");
        if ($operation === 'r3-controller-resume') {
            expect($result['response'] === ['success' => 'success'], "$scenario could not recover through the Cart controller.");
        } else {
            expect($result['rendered']['resumed']['success'] === 'success'
                && $result['rendered']['resumed'] === $result['rendered']['completedReplay'], "$scenario could not retrieve its completed outcome.");
        }
    }

    $reserved = application($scenario, [
        'logged' => false, 'fail' => ['before_dispatch' => true], 'clearFailure' => true, 'r3' => $recovery,
    ], 'lifecycle-probe');
    $before = $reserved['rendered']['beforeRetry'];
    expect($before['state'] === 'reserved' && $before['number'] === 42 && $before['next'] === 43 && $before['dispatches'] === 0
        && $reserved['rendered']['resumed']['success'] === 'success' && $reserved['counterNext'] === 43
        && $reserved['rendered']['unauthorized']['expired']['success'] === 'unsuccess'
        && $reserved['rendered']['unauthorized']['effects'] === [0, 43, 1]
        && array_column($reserved['deliveryAttempts'], 'number') === [42] && count($reserved['bank']) === 1,
        "$scenario did not reuse its reserved reference.");
}

foreach (['cart-regular', 'product-regular', 'checkout-regular'] as $scenario) {
    $result = application($scenario, ['fail' => ['counter' => true], 'clearFailure' => true, 'resume' => true], 'lifecycle-probe');
    expect($result['rendered']['resumed']['success'] === 'success' && count($result['nativeOrders']) === 1
        && array_column($result['deliveryAttempts'], 'number') === [42], "$scenario recovery regressed.");
}

foreach (['partial', 'uncertain'] as $outcome) {
    $result = application('cart-regular', [
        'logged' => false, 'r3' => ['recoveryProbe' => true],
        'financial' => ['settings' => ['JET_EMAIL' => 'bank@example.invalid, second-bank@example.invalid']],
        'mailScript' => ['second-bank@example.invalid' => $outcome === 'partial' ? 'failed' : 'uncertain'],
    ], 'lifecycle-probe');
    expect($result['rendered']['resumed']['code'] === $outcome && $result['rendered']['completedReplay']['code'] === $outcome
        && count($result['nativeOrders']) === 1 && count($result['messages']) === 2
        && array_column($result['deliveryAttempts'], 'number') === [42] && $result['counterNext'] === 43,
        "$outcome was retried.");
}

$physical = ['nativeAmount' => 461.35, 'totals' => [3 => [459.35, 461.35], 5 => [10.00, 12.00]]];
foreach (['missing', 'carrier', 'gross', 'net', 'association', 'duplicate'] as $fault) {
    $result = application('cart-regular', ['financial' => $physical, 'r3' => ['shipping' => $fault]]);
    assertHeldOrder($result, 1, $fault);
}
$virtual = application('checkout-card', ['financial' => ['virtual' => true]]);
expect(!$virtual['orderCarriers'] && count($virtual['bank']) === 1, 'Virtual-only order requires no physical shipping row.');
assertHeldOrder(application('checkout-card', ['financial' => ['virtual' => true], 'r3' => ['shipping' => 'unexpected']]), 1, 'Virtual order with a shipping record');

$mixed = [
    ['id_product' => 201, 'id_category_default' => 31, 'id_product_attribute' => 701, 'cart_quantity' => 2, 'price_wt' => 179.45, 'is_virtual' => 0],
    ['id_product' => 202, 'id_category_default' => 32, 'id_product_attribute' => 0, 'cart_quantity' => 1, 'price_wt' => 90.45, 'is_virtual' => 1],
];
foreach ([
    'paid' => [['financial' => $physical], [12, 10]],
    'free' => [[], [0, 0]],
    'mixed' => [['financial' => $physical + ['products' => $mixed]], [12, 10]],
] as $label => [$input, $expected]) {
    $result = application('cart-card', $input);
    expect(count($result['bank']) === 1 && count($result['orderCarriers']) === 1
        && count($result['nativeOrders']) === 1 && count(reset($result['nativeOrders'])['detail']) === 2
        && array_column($result['orderCarriers'], 'id_order') === array_keys($result['nativeOrders'])
        && [$result['orderCarriers'][0]['shipping_cost_tax_incl'], $result['orderCarriers'][0]['shipping_cost_tax_excl']] === $expected,
        "$label physical carrier composition did not reconcile.");
}

foreach (['cart-regular', 'cart-card', 'checkout-regular', 'checkout-card'] as $scenario) {
    $standalone = str_starts_with($scenario, 'cart-');
    foreach ($standalone ? [false, true] : [true] as $logged) {
        $result = application($scenario, ['financial' => $physical + ['products' => $mixed], 'predictedSplit' => true, 'logged' => $logged]);
        expectNoEffects($result, "$scenario predictable split");
        if ($standalone) {
            expect($result['response']['code'] === 'financing_split_order_unavailable', "$scenario missed its package rejection.");
        } else {
            expect(count($result['errors']) === 1, "$scenario missed its unsupported Checkout rejection.");
        }
    }
}
assertHeldOrder(application('cart-card', ['financial' => $physical + ['products' => $mixed], 'split' => true]), 2, 'Unexpected mixed split');

foreach (['offsetting', 'coordinated_offsetting'] as $fault) {
    $split = application('cart-card', ['financial' => $physical, 'split' => true, 'r3' => ['shipping' => $fault]]);
    $gross = array_column($split['orderCarriers'], 'shipping_cost_tax_incl');
    $net = array_column($split['orderCarriers'], 'shipping_cost_tax_excl');
    expect($gross === [11, 1] && $net === [9, 1], "$fault did not preserve the aggregate amounts while moving shipping.");
    if ($fault === 'coordinated_offsetting') {
        expect(array_column($split['nativeOrders'], 'total_shipping_tax_incl') === $gross
            && array_column($split['nativeOrders'], 'total_shipping_tax_excl') === $net
            && abs(array_sum(array_column($split['nativeOrders'], 'total_paid_tax_incl')) - 461.35) < 0.000001
            && abs(array_sum(array_column($split['nativeOrders'], 'total_paid_tax_excl')) - 459.35) < 0.000001,
            'The R4 regression did not keep both headers and carrier rows consistent in the offsetting split.');
    }
    assertHeldOrder($split, 2, $fault);
}

foreach ([['changedOrder' => true], ['changedAddressOwner' => true], ['recoveryShipping' => 'net']] as $fault) {
    $result = application('cart-card', $counterFailure + ['financial' => $physical, 'r3' => $fault + ['recoveryProbe' => true]], 'lifecycle-probe');
    expect($result['rendered']['beforeRetry']['state'] === 'reconciled'
        && $result['rendered']['resumed']['code'] === 'financing_order_unreconciled'
        && $result['rendered']['completedReplay'] === $result['rendered']['resumed'], 'Recovery did not persist the order hold.');
    assertHeldOrder($result, 1, 'Changed native order during recovery');
}

$reservedMismatch = application('cart-card', [
    'logged' => false, 'fail' => ['before_dispatch' => true], 'clearFailure' => true, 'financial' => $physical,
    'r3' => ['recoveryProbe' => true, 'recoveryShipping' => 'missing'],
], 'lifecycle-probe');
expect($reservedMismatch['rendered']['beforeRetry']['state'] === 'reserved'
    && $reservedMismatch['attempts'][0]['state'] === 'order_held' && $reservedMismatch['attempts'][0]['bank_number'] === 42
    && $reservedMismatch['counterNext'] === 43 && !$reservedMismatch['deliveryAttempts'] && count($reservedMismatch['nativeOrders']) === 1,
    'Shipping mismatch on a reserved attempt discarded its reservation or repeated effects.');

foreach (['counter', 'before_dispatch'] as $failure) {
    $result = application('cart-card', [
        'logged' => false, 'clearFailure' => true, 'fail' => [$failure => true], 'financial' => $physical,
        'r3' => ['recoveryProbe' => true, 'recoverySplit' => $failure === 'counter' ? true : 'recorded'],
    ], 'lifecycle-probe');
    $before = $result['rendered']['beforeRetry'];
    $attempt = $result['attempts'][0];
    expect($before['state'] === ($failure === 'counter' ? 'reconciled' : 'reserved')
        && $before['orders'] === [91] && array_keys($result['nativeOrders']) === [91, 92]
        && $attempt['state'] === 'order_held' && $attempt['order_ids'] === '[91,92]'
        && $attempt['bank_number'] === $before['number'] && $result['counterNext'] === $before['next']
        && $result['customers'] === $before['customers'] && $result['addresses'] === $before['addresses']
        && $result['cartEffects'] === $before['cartEffects'] && !$result['deliveryAttempts'] && !$result['messages']
        && $result['rendered']['resumed']['code'] === 'financing_order_unreconciled'
        && $result['rendered']['completedReplay'] === $result['rendered']['resumed'],
        "Persisted split during $failure recovery did not retain the hold and original reservation state.");
}

echo "PASS guest Cart recovery, single-order shipping reconciliation and split-order rejection.\n";
