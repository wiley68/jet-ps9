<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);

require __DIR__ . '/controller-cases.php';

const EUR_CONTEXT = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];

function app(string $scenario, array $case = [], string $operation = 'submit'): array
{
    return runCurrencyCase($scenario, EUR_CONTEXT, $operation, $case);
}

foreach (['product', 'cart', 'checkout'] as $page) {
    foreach (['regular', 'card'] as $channel) {
        foreach ($page === 'checkout' ? [true] : [false, true] as $logged) {
            $label = "$page $channel " . ($logged ? 'customer' : 'guest');
            $result = app("$page-$channel", ['logged' => $logged]);
            expect(count($result['orders']) === 1 && count($result['bank']) === 1, "$label did not create an order and dispatch through the mock.");
            $order = reset($result['nativeOrders']);
            expect($order['current_state'] === 4 && $order['total_paid_real'] == 0 && $order['payments'] === [] && !$order['valid']
                && $order['invoice_number'] === 0 && $order['delivery_number'] === 0, "$label is not an unpaid order.");
            expect($result['nativeMail'] === [['order_conf', false]], "$label native confirmation was sent.");
            expect(!array_filter($result['cartEffects'], static fn (array $effect): bool => $effect[0] === 'delete'), "$label deleted a native cart.");
            expect(($page === 'product' && $result['cookieCart'] === 81 && $order['id_cart'] !== 81)
                || ($page !== 'product' && $result['cookieCart'] === null && $order['id_cart'] === 81), "$label used or cleared the wrong cart.");
            if ($page === 'product') {
                expect($result['nativeCartDelivery'][$order['id_cart']] === [0, ''] && $order['id_carrier'] === 1,
                    "$label did not obtain the native order carrier from the automatically selected option.");
            }
            if ($logged) {
                expect(!$result['customers'] && !$result['addresses'] && $order['id_customer'] === 51 && $order['id_address_invoice'] === 61,
                    "$label did not reuse native owned data.");
            } else {
                $customer = $result['customers'][0];
                $address = $result['addresses'][0];
                expect(count($result['customers']) === 1 && count($result['addresses']) === 1 && $customer['is_guest'] === 1
                    && $customer['email'] === 'applicant@example.invalid' && $customer['id'] !== 51
                    && $address['id_customer'] === $customer['id'] && $order['id_customer'] === $customer['id']
                    && $address['city'] === '-' && $address['postcode'] === '0000' && $address['address1'] === 'ул. Примерна 1',
                    "$label did not create an isolated guest and archival address.");
                expect(!str_contains(json_encode($address), '0001010003') && !str_contains(json_encode($customer), '0001010003'), "$label persisted EGN.");
            }
            $attempt = $result['attempts'][0];
            expect($attempt['state'] === 'completed' && $attempt['delivery'] === 'bank_accepted' && $attempt['bank_number'] === 42,
                "$label lacks the completed reservation.");
            foreach (['applicant@example.invalid', '0001010003', '0000000000', 'Примерна', 'Данни за потребителя'] as $private) {
                expect(!in_array($private, $attempt, true) && !str_contains($attempt['snapshot'], $private), "$label claim stores private data.");
            }
        }
    }
}

foreach ([
    'eligible configured default' => [3, 3],
    'ineligible configured default' => [7, 4],
] as $label => [$default, $selected]) {
    $result = app('product-regular', [
        'productCarriers' => [4, 3],
        'financial' => ['settings' => ['PS_CARRIER_DEFAULT' => $default]],
    ]);
    $order = reset($result['nativeOrders']);
    expect(count($result['bank']) === 1 && count($result['nativeOrders']) === 1
        && $order['id_carrier'] === $selected && $result['orderCarriers'][0]['id_carrier'] === $selected
        && $result['nativeCartDelivery'][$order['id_cart']] === [0, ''], "Product carrier selection failed with $label.");
}
$noCarrier = app('product-regular', ['productCarriers' => []]);
expect($noCarrier['response']['code'] === 'financing_order_unreconciled'
    && $noCarrier['attempts'][0]['state'] === 'order_held' && !isset($noCarrier['attempts'][0]['snapshot'])
    && !$noCarrier['nativeOrders'] && !$noCarrier['messages'] && $noCarrier['counterNext'] === 42
    && array_values($noCarrier['nativeCartDelivery']) === [[0, '']], 'Missing Product delivery options crossed preparation.');

$split = app('cart-card', ['split' => true]);
expect(count($split['nativeOrders']) === 2 && !$split['messages'] && !$split['deliveryAttempts'] && $split['counterNext'] === 42
    && $split['attempts'][0]['state'] === 'order_held' && $split['attempts'][0]['order_ids'] === '[91,92]'
    && $split['nativeMail'] === [['order_conf', false], ['order_conf', false]],
    'Unexpected split orders were dispatched, lost, or emitted a native confirmation.');
$virtual = app('checkout-card', ['financial' => ['virtual' => true]]);
expect(count($virtual['bank']) === 1 && reset($virtual['nativeOrders'])['id_carrier'] === 0, 'Eligible virtual-only Checkout failed.');
$mixed = app('cart-card', ['financial' => ['products' => [
    ['id_product' => 201, 'id_product_attribute' => 701, 'id_category_default' => 31, 'cart_quantity' => 2, 'price_wt' => 179.45, 'is_virtual' => 1],
    ['id_product' => 202, 'id_product_attribute' => 0, 'id_category_default' => 32, 'cart_quantity' => 1, 'price_wt' => 90.45, 'is_virtual' => 0],
]]]);
expect(count($mixed['bank']) === 1 && count(reset($mixed['nativeOrders'])['detail']) === 2, 'Mixed native basket failed.');
$adjusted = app('cart-regular', [
    'quotedPrice' => '449.35',
    'financial' => ['carrier' => 3, 'totals' => [3 => [419.00, 449.35], 2 => [10.00, 12.00], 5 => [9.00, 11.00], 6 => [1.50, 1.80]],
        'rules' => [['id_cart_rule' => 92, 'value_real' => 12, 'value_tax_exc' => 10]]],
]);
$order = reset($adjusted['nativeOrders']);
expect(count($adjusted['bank']) === 1 && $order['id_carrier'] === 3 && $order['total_paid_tax_excl'] == 419
    && $order['total_shipping_tax_incl'] == 11 && $order['total_wrapping_tax_incl'] == 1.80
    && $order['total_discounts_tax_incl'] == 12 && $order['rules'][0]['id_cart_rule'] === 92
    && $order['detail'][0]['product_attribute_id'] === 701, 'Native adjustments or combinations were lost.');

$manual = app('cart-regular', ['financial' => ['settings' => ['JET_EMAIL' => '']]]);
expect($manual['response']['code'] === 'manual_registered' && count($manual['orders']) === 1 && !$manual['bank']
    && !$manual['deliveryAttempts'] && !$manual['counters'] && $manual['counterNext'] === 42, 'Manual registration allocated or sent a bank reference.');
foreach ([false, 'bad-address', 'ok@example.invalid,invalid@example'] as $recipient) {
    $result = app('product-regular', ['financial' => ['settings' => ['JET_EMAIL' => $recipient]]]);
    expectNoEffects($result, 'Invalid recipient setting');
    expect($result['response']['code'] === 'invalid_bank_configuration', 'Invalid recipient setting became manual registration.');
}
$unavailable = app('product-regular', ['fail' => ['unavailable' => true]]);
expectNoEffects($unavailable, 'Disabled PrestaShop mail');
expect($unavailable['response']['code'] === 'financing_delivery_unavailable', 'Disabled mail reached native effects.');

foreach (['claim', 'hook', 'guest', 'address', 'cart_create', 'cart_update', 'order', 'partial_order', 'wrong_total', 'wrong_line', 'wrong_state', 'wrong_carrier', 'wrong_currency', 'counter'] as $fault) {
    $result = app('product-regular', ['logged' => false, 'fail' => [$fault => true]]);
    expect(!$result['bank'] && !$result['deliveryAttempts'] && !$result['secondary'] && !$result['counters']
        && $result['cookieCart'] === 81, "$fault reached bank delivery, allocation or session cleanup.");
    $expectedOrders = in_array($fault, ['partial_order', 'wrong_total', 'wrong_line', 'wrong_state', 'wrong_carrier', 'wrong_currency', 'counter'], true) ? 1 : 0;
    expect(count($result['nativeOrders']) === $expectedOrders, "$fault retained unexpected native orders.");
    if ($fault === 'claim' || $fault === 'hook') expect(!$result['customers'] && !$result['addresses'] && !$result['cartEffects'], "$fault happened after native effects.");
}
foreach (['product', 'cart'] as $page) {
    $changed = app("$page-regular", ['logged' => false, 'fail' => ['shipping_change' => true]]);
    expect(!$changed['nativeOrders'] && !$changed['deliveryAttempts'] && $changed['cookieCart'] === 81 && $changed['originalCartOwner'] === 0,
        "$page changed the approved price or lost the original cart after archival address repricing.");
}
foreach (['bank_failed', 'partial', 'uncertain'] as $outcome) {
    $bank = 'bank@example.invalid';
    $other = 'second-bank@example.invalid';
    $setting = $outcome === 'partial' ? "$bank, $other" : $bank;
    $script = match ($outcome) {
        'bank_failed' => [$bank => 'failed'],
        'partial' => [$other => 'failed'],
        'uncertain' => [$bank => 'uncertain'],
    };
    $result = app('cart-regular', ['financial' => ['settings' => ['JET_EMAIL' => $setting]], 'mailScript' => $script], 'lifecycle-probe');
    expect($result['rendered']['first']['code'] === $outcome && $result['rendered']['replay']['code'] === $outcome
        && count($result['nativeOrders']) === 1 && count($result['deliveryAttempts']) === 1 && $result['counterNext'] === 43
        && $result['cookieCart'] === 81 && !$result['secondary'], "$outcome was retried or treated as complete.");
}
$persistFail = app('cart-regular', ['fail' => ['after_delivery' => true]], 'lifecycle-probe');
expect($persistFail['rendered']['replay']['code'] === 'uncertain' && count($persistFail['deliveryAttempts']) === 1
    && $persistFail['attempts'][0]['state'] === 'dispatching' && !$persistFail['secondary'], 'Unrecorded delivery triggered a second attempt.');
$cleanup = app('cart-regular', ['fail' => ['cleanup' => true], 'clearFailure' => true, 'changeCookie' => true], 'lifecycle-probe');
expect($cleanup['rendered']['replay']['success'] === 'success' && count($cleanup['deliveryAttempts']) === 1 && count($cleanup['secondary']) === 1
    && $cleanup['cookieCart'] === 100, 'Cleanup recovery changed an unrelated cart or repeated delivery.');
$secondary = app('cart-regular', ['fail' => ['secondary' => true], 'clearCart' => true], 'lifecycle-probe');
expect($secondary['rendered']['first'] === $secondary['rendered']['replay'] && $secondary['rendered']['unrelated'] === null
    && count($secondary['secondary']) === 1 && count($secondary['deliveryAttempts']) === 1, 'Lost response or secondary failure repeated effects or leaked results.');
$addressResume = app('product-regular', ['logged' => false, 'fail' => ['address' => true], 'clearFailure' => true, 'resume' => true], 'lifecycle-probe');
expect(count($addressResume['customers']) === 1 && count($addressResume['addresses']) === 1
    && $addressResume['rendered']['resumed']['success'] === 'success', 'Address recovery duplicated the recorded guest.');
$counterResume = app('product-regular', ['fail' => ['counter' => true], 'clearFailure' => true, 'resume' => true], 'lifecycle-probe');
expect(count($counterResume['nativeOrders']) === 1 && count($counterResume['deliveryAttempts']) === 1
    && $counterResume['rendered']['resumed']['success'] === 'success', 'Counter recovery recreated the verified order.');
$expiredReplay = app('product-regular', ['expiredReplay' => true], 'lifecycle-probe');
expect($expiredReplay['rendered']['first'] === $expiredReplay['rendered']['replay'] && count($expiredReplay['deliveryAttempts']) === 1,
    'Completed replay incorrectly required a current quote or repeated delivery.');
$newPurchase = app('product-regular', ['newAttempt' => true], 'lifecycle-probe');
expect($newPurchase['rendered']['newAttempt']['success'] === 'success' && count($newPurchase['nativeOrders']) === 2
    && array_column($newPurchase['deliveryAttempts'], 'number') === [42, 43], 'Genuine new Product purchase was treated as a replay.');

$concurrent = app('cart-regular', ['compete' => true], 'lifecycle-probe');
expect(count($concurrent['attempts']) === 1 && count($concurrent['nativeOrders']) === 1 && count($concurrent['deliveryAttempts']) === 1
    && array_column($concurrent['rendered']['competing'], 'success') === ['unsuccess', 'unsuccess'], 'Concurrent channel or context produced duplicate effects.');
$mail = app('cart-regular', ['split' => true, 'isolateMail' => true], 'lifecycle-probe')['nativeMail'];
expect(count(array_filter($mail, static fn (array $entry) => $entry === ['order_conf', false])) === 2
    && count(array_filter($mail, static fn (array $entry) => $entry === ['order_conf', true])) === 7
    && count(array_filter($mail, static fn (array $entry) => $entry === ['concurrent', true])) === 2
    && count(array_filter($mail, static fn (array $entry) => $entry === ['payment', true])) === 2
    && end($mail) === ['order_conf', true], 'Suppression changed unrelated, concurrent or subsequent mail.');
$exception = app('cart-regular', ['fail' => ['partial_order' => true]], 'lifecycle-probe');
expect($exception['nativeMail'] === [['order_conf', false], ['order_conf', true]] && !$exception['bank'], 'Order creation exception leaked suppression state.');

$counter = app('product-regular', [], 'counter-installation');
expect($counter['rendered'] === [1, 1, 2, 10, true, true, 1, [4], 1], 'Counter install, monotonic reservation, uninstall, state retention or reinstall failed.');
echo "PASS order lifecycle, scoped mail, guest isolation, reconciliation, claims, delivery recovery, counter and reinstall.\n";
