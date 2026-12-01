<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/controller-cases.php';

const EUR = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];
const EGN = '0001010003';
const BANK = 'bank@example.invalid';
const BANK_SECOND = 'bank-two@example.invalid';

function r1(string $scenario, array $case = [], string $operation = 'submit'): array
{
    return runCurrencyCase($scenario, EUR, $operation, $case);
}

function expectNoDelivery(array $result, string $label): void
{
    expect(!$result['bank'] && !$result['deliveryAttempts'] && !$result['messages'] && !$result['counters']
        && $result['counterNext'] === 42, "$label crossed the delivery or counter boundary.");
}

foreach (['cart-regular', 'checkout-card'] as $scenario) {
    foreach (['before_snapshot', 'after_preparation', 'after_creation'] as $point) {
        foreach (['quantity', 'combination', 'coupon', 'shipping', 'carrier', 'tax_address', 'wrapping'] as $field) {
            $label = "$scenario $point $field";
            $result = r1($scenario, ['r1' => ['change' => [$point, $field]]]);
            expect($result['changes'] === [[$point, $field]], "$label did not trigger the intended concurrent change.");
            expectNoDelivery($result, $label);
            if ($point === 'before_snapshot') {
                expectNoEffects($result, $label);
            } else {
                expect($result['attempts'][0]['state'] === 'order_held'
                    && count($result['nativeOrders']) === ($point === 'after_creation' ? 1 : 0), "$label lost order state or crossed creation.");
            }
        }
    }
}

$rules = [['id_cart_rule' => 72, 'value_real' => 3, 'value_tax_exc' => 3]];
$productCart = ['logged' => false, 'financial' => ['rules' => $rules], 'r1' => ['globalCart' => true]];
$original = r1('product-regular', $productCart, 'calculate')['originalProducts'];
foreach (['normal', 'replay', 'refusal', 'exception'] as $case) {
    $request = $productCart;
    if ($case === 'refusal') {
        $request['fail'] = ['cart_update' => true];
    } elseif ($case === 'exception') {
        $request['r1']['productException'] = true;
    }
    $result = r1('product-regular', $request, $case === 'replay' ? 'lifecycle-probe' : 'submit');
    expect($result['observedCart'] === [[82, 82, 52]] && $result['activeCart'] === 81
        && $result['activeCustomer'] === 51 && $result['cookieCart'] === 81 && $result['originalRules'] === $rules
        && $result['originalProducts'] === $original, "$case lost the shopper's native cart or mutated its contents.");
    if (in_array($case, ['refusal', 'exception'], true)) {
        expectNoDelivery($result, "Product $case");
    } else {
        expect(count($result['bank']) === 1 && count($result['nativeOrders']) === 1 && $result['counterNext'] === 43,
            "$case lost or repeated the isolated application.");
    }
}

foreach ([false, null] as $nativeResult) {
    foreach (['cart-card', 'checkout-regular'] as $scenario) {
        $result = r1($scenario, ['r1' => ['cookieResult' => [$nativeResult, true]]], 'lifecycle-probe');
        expect($result['rendered']['first']['code'] === 'processing' && $result['rendered']['replay']['success'] === 'success'
            && $result['cookieCart'] === null && count($result['nativeOrders']) === 1 && count($result['messages']) === 3
            && $result['counterNext'] === 43, "$scenario completed before verifying the cookie write or repeated application effects.");
    }
}
$pending = r1('cart-regular', ['r1' => ['cookieResult' => [false, null]]], 'lifecycle-probe');
expect($pending['cookieCart'] === 81 && $pending['attempts'][0]['state'] === 'finalizing'
    && $pending['rendered']['replay']['code'] === 'processing' && count($pending['messages']) === 3,
    'Unverified native cleanup ceased to be recoverable.');

foreach ([
    ['purchasability' => ['active' => false]],
    ['purchasability' => ['available' => false]],
    ['purchasability' => ['access' => false]],
    ['purchasability' => ['minimum' => 3]],
    ['purchasability' => ['stock' => 1]],
    ['purchasability' => ['packStock' => 1]],
    ['purchasability' => ['required' => [['type' => 1]]]],
    ['financial' => ['settings' => ['PS_CATALOG_MODE' => true]]],
    ['post' => ['jet_product_attribute_id' => '999']],
    ['post' => ['jet_quantity' => '0']],
] as $input) {
    expectNoEffects(r1('product-regular', $input + ['logged' => false]), 'Invalid initial Product request');
}
$oversell = r1('product-card', ['purchasability' => ['stock' => 0, 'backorder' => 1]]);
expect(count($oversell['nativeOrders']) === 1 && count($oversell['bank']) === 1, 'Native backorder policy was narrowed.');

$woo = dirname(__DIR__, 2) . '/jet-woo/includes/';
$regular = file_get_contents($woo . 'class-jet-payment-gateway.php');
$card = file_get_contents($woo . 'class-card-jet-payment-gateway.php');
preg_match_all("/wc_add_notice\( '([^']+)', 'error' \);/", $regular, $notices);
[$financeNotice, $consentNotice] = array_slice($notices[1], -2);
expect(str_contains($card, $financeNotice) && str_contains($card, $consentNotice), 'Woo gateway sources disagree on the pinned notices.');
require $woo . 'jet-submission-mail.php';
foreach (['checkout-regular', 'checkout-card'] as $scenario) {
    $prefix = $scenario === 'checkout-card' ? 'jet_card_' : 'jet_';
    foreach ([$prefix . 'egn', $prefix . 'uslovia'] as $field) {
        $failed = r1($scenario, ['remove' => [$field]]);
        expectNoEffects($failed, "$scenario invalid customer submission");
        expect($failed['errors'] === [$consentNotice], "$scenario changed the reference customer notice.");
    }
    expect(r1($scenario, ['skipOffer' => true])['errors'] === [$financeNotice], "$scenario changed the reference financial notice.");
    $addresses = [62 => ['phone' => '1111111111'], 63 => ['phone' => '2222222222']];
    $case = ['r1' => ['addresses' => $addresses, 'invoiceAddress' => 62, 'deliveryAddress' => 63]];
    $invoice = r1($scenario, $case);
    expect(str_contains($invoice['bank'][0]['body'], "Телефон за връзка: 1111111111;\r\n"), 'Checkout used an unrelated native telephone.');
    $case['r1']['addresses'][62]['phone'] = '';
    $fallback = r1($scenario, $case);
    expect(str_contains($fallback['bank'][0]['body'], "Телефон за връзка: 2222222222;\r\n"), 'Checkout ignored a verified delivery fallback.');
    $case['r1']['addresses'][63]['id_customer'] = 999;
    expectNoEffects(r1($scenario, $case), 'Unowned Checkout delivery address');

    $receipts = ['r1' => ['receipts' => true]];
    $manual = r1($scenario, ['financial' => ['settings' => ['JET_EMAIL' => '']]] + $receipts, 'lifecycle-probe');
    $notice = '<p>' . jet_submission_manual_message() . '</p>';
    expect($manual['rendered']['receipts'] === [$notice, $notice, '', '']
        && $manual['rendered']['first'] === $manual['rendered']['replay']
        && $manual['counterNext'] === 42 && !$manual['bank'], "$scenario manual receipt must use its durable, scoped outcome.");
    expect(r1($scenario, $receipts, 'lifecycle-probe')['rendered']['receipts'] === ['', '', '', ''], 'Automatic application rendered a manual receipt.');
}

foreach ([
    ['pre_data', false, 'bank_failed', [0, 1, 0]],
    ['pre_data', true, 'partial', [1, 1, 0]],
    ['uncertain', true, 'uncertain', [1, 0, 1]],
    ['smtp_start_failure', false, 'bank_failed', [0, 1, 0]],
] as [$script, $addAddress, $outcome, $totals]) {
    $settings = ['JET_EMAIL' => BANK . ($addAddress ? ',' . BANK_SECOND : '')];
    if (in_array($script, ['smtp_start_failure', 'uncertain'], true)) {
        $settings += ['PS_MAIL_METHOD' => 2, 'PS_MAIL_SERVER' => 'smtp.example.invalid', 'PS_MAIL_SMTP_PORT' => 587];
    }
    $result = r1('cart-regular', ['financial' => ['settings' => $settings], 'mailScript' => [BANK => $script]], 'lifecycle-probe');
    expect($result['rendered']['first']['code'] === $outcome && $result['rendered']['replay'] === $result['rendered']['first']
        && array_values(json_decode($result['attempts'][0]['mail_results'], true, 16, JSON_THROW_ON_ERROR)) === $totals
        && count($result['nativeOrders']) === 1 && $result['counterNext'] === 43 && !$result['secondary'],
        'Transport stage classification lost a proven outcome, order or reserved reference.');
}

foreach (['gift', 'comment', 'customization'] as $field) {
    $input = ['r1' => ['text' => [$field => 'Synthetic ' . EGN]]];
    foreach (['cart-regular', 'checkout-card'] as $scenario) {
        $rejected = r1($scenario, $input);
        expectNoEffects($rejected, "$scenario $field privacy");
        expect(!str_contains(json_encode($rejected['response']) . json_encode($rejected['errors']), EGN), 'Privacy rejection exposed the identifier.');
    }
    expect(count(r1('product-card', $input)['bank']) === 1, 'Product treated the unrelated shopper cart text as order data.');
}
$lateText = r1('checkout-regular', ['r1' => ['change' => ['after_preparation', 'comment']]]);
expect(!$lateText['nativeOrders'] && $lateText['changes'] === [['after_preparation', 'comment']], 'New native order text bypassed the preparation recheck.');
expectNoDelivery($lateText, 'Late native comment privacy');

$legacy = json_decode(file_get_contents(__DIR__ . '/fixtures/ps9-legacy-catalog-delimiters.json'), true, 32, JSON_THROW_ON_ERROR);
expect(r1($legacy['scenario'], $legacy['inputs'])['bank'] === [$legacy['expected']], 'Valid catalog delimiters changed original bank bytes.');
expectNoEffects(r1('cart-regular', ['post' => ['jet_lastname' => 'Име;тест']]), 'Applicant delimiter still unsafe');

foreach ([
    ['financial' => ['deliveryOption' => '{"61":"1,2,"}']],
    ['financial' => ['deliveryOption' => '{"61":"1,","62":"1,"}']],
    ['financial' => ['products' => [
        ['id_product' => 201, 'id_category_default' => 31, 'id_product_attribute' => 701, 'id_address_delivery' => 61,
            'cart_quantity' => 2, 'price_wt' => 179.45],
        ['id_product' => 202, 'id_category_default' => 32, 'id_product_attribute' => 0, 'id_address_delivery' => 62,
            'cart_quantity' => 1, 'price_wt' => 90.45],
    ]]],
    ['r1' => ['shipmentMode' => true]],
] as $input) {
    expectNoEffects(r1('cart-regular', $input), 'Unsupported native carrier or shipment mode');
}
expectNoEffects(r1('product-regular', ['r1' => ['shipmentMode' => true], 'logged' => false]), 'Unsupported Product shipment mode');
$split = r1('cart-card', ['predictedSplit' => true]);
expectNoEffects($split, 'Predictable one-carrier split');
expect($split['response']['code'] === 'financing_split_order_unavailable', 'Predictable split did not use the unsupported-order rejection.');
$virtual = r1('checkout-regular', ['r1' => ['shipmentMode' => true], 'financial' => ['virtual' => true]]);
expect(count($virtual['nativeOrders']) === 1 && count($virtual['bank']) === 1, 'Shipment guard rejected a cart without shipments.');
$virtualProduct = r1('product-regular', ['r1' => ['shipmentMode' => true], 'purchasability' => ['virtual' => true]]);
expect(count($virtualProduct['nativeOrders']) === 1 && count($virtualProduct['bank']) === 1, 'Shipment guard rejected a virtual product.');

$caseVariants = r1('product-card', ['financial' => ['settings' => [
    'JET_EMAIL' => 'BANK@EXAMPLE.INVALID, ' . BANK . ', ' . BANK_SECOND,
]]]);
expect(array_slice($caseVariants['recipients'], 0, 2) === ['BANK@EXAMPLE.INVALID', BANK_SECOND] && count($caseVariants['bank']) === 2,
    'Case-insensitive deduplication changed the first validated spelling or dispatched a case alias.');
expectNoEffects(r1('product-card', ['financial' => ['settings' => ['JET_EMAIL' => BANK . ', BANK@EXAMPLE.INVALID, broken']]]),
    'Deduplication skipped complete-list validation');

$docs = file_get_contents(dirname(__DIR__) . '/documents/USI.md');
expect(str_contains($docs, '**JET_EMAIL** само за упълномощени банкови получатели') && str_contains($docs, 'с маскирано ЕГН')
    && str_contains($docs, 'Всеки изрично вписан адрес получава банковото съобщение с пълното ЕГН, включително ако същият адрес получава отделно известие като търговец или клиент.')
    && !str_contains($docs, 'добавете и вътрешен получател') && !str_contains($docs, 'и/или вътрешен адрес'),
    'Shipped bank and notification recipients are ambiguously documented.');

echo "PASS R1-01 through R1-11 integrated source, cart isolation, cleanup, checkout, privacy, transport and compatibility regressions.\n";
