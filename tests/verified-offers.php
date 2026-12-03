<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/controller-cases.php';

const EUR = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];

function offerCase(string $scenario, string $operation, array $data = [], array $currency = EUR): array
{
    return runCurrencyCase($scenario, $currency, $operation, $data);
}

function payload(array $quote): array
{
    $encoded = explode('.', $quote['jet_offer'])[0];

    return json_decode(base64_decode(strtr($encoded, '-_', '+/'), true), true, 16, JSON_THROW_ON_ERROR);
}

function rejected(string $scenario, string $label, array $data, string $code): void
{
    $result = offerCase($scenario, 'submit', $data);
    expectNoEffects($result, $label);
    if (str_starts_with($scenario, 'checkout')) {
        expect($result['redirect'] !== null, "$label did not return to Checkout.");
    } else {
        expect(($result['response']['code'] ?? null) === $code, "$label expected $code, got " . ($result['response']['code'] ?? 'no code'));
    }
}

$quotes = [];
foreach (['product', 'cart', 'checkout'] as $page) {
    foreach (['regular', 'card'] as $channel) {
        $scenario = "$page-$channel";
        $result = offerCase($scenario, 'calculate');
        expectNoEffects($result, "$scenario quote");
        $quote = $quotes[$scenario] = $result['response'];
        $offer = payload($quote);
        expect($offer['version'] === 1 && $offer['currency'] === 'EUR' && $offer['context'] === $page
            && $offer['card'] === ($channel === 'card') && $offer['shop'] === 1
            && $offer['expires'] - $offer['issued'] === 1800 && $offer['expires'] === $quote['jet_expires']
            && $offer['submission_id'] === $quote['jet_submission_id'] && $offer['calculation']['jet_rate'] !== '', "$scenario malformed signed claim.");
        $fields = array_merge(array_values($offer), array_values($offer['calculation']));
        foreach (['Примерно', 'Лице', '0001010003', 'applicant@example.invalid', '0000000000', 'ул. Примерна'] as $pii) {
            expect(!in_array($pii, $fields, true), "$scenario offer contains customer data.");
        }
        $submit = offerCase($scenario, 'submit', ['offer' => $quote]);
        expect(count($submit['bank']) === 1, "$scenario legitimately issued offer was rejected.");

        $prefix = $scenario === 'checkout-card' ? 'jet_card_' : 'jet_';
        rejected($scenario, "$scenario missing offer", ['skipOffer' => true], 'invalid_offer');
        rejected($scenario, "$scenario invalid EGN", ['offer' => $quote, 'post' => [$prefix . 'egn' => '000000000x']], 'missing_financing_identity');
        rejected($scenario, "$scenario absent consent", ['offer' => $quote, 'remove' => [$prefix . 'uslovia']], 'missing_financing_consent');
        rejected($scenario, "$scenario invalid consent", ['offer' => $quote, 'post' => [$prefix . 'uslovia1' => 'yes']], 'missing_financing_consent');
        rejected($scenario, "$scenario GET submission", ['offer' => $quote, 'method' => 'GET'], 'invalid_request_method');
    }
}

foreach (['cart', 'checkout'] as $page) {
    $result = offerCase("$page-regular", 'calculate', ['financial' => ['discover' => '1']]);
    expectNoEffects($result, "$page discovery");
    expect(isset($result['response']['jet_schemes']) && !isset($result['response']['jet_offer']), "$page discovery issued an offer.");
}
$preview = offerCase('product-card', 'calculate', ['financial' => ['nativeAmount' => 80.00, 'term' => 9, 'down' => '0']]);
expect($preview['response']['jet_eligible'] === false && !isset($preview['response']['jet_offer']), 'Ineligible Product preview issued an offer.');
expectNoEffects($preview, 'Informational quote');
$boundaries = offerCase('cart-regular', 'offer-time-boundaries');
expect($boundaries['rendered'] === ['stale_offer', 'valid', 'valid', 'stale_offer'], 'Offer lifetime boundaries changed.');
expectNoEffects($boundaries, 'Lifetime checks');

$guestA = ['logged' => false, 'session' => str_repeat('b', 64)];
$guestB = ['logged' => false, 'session' => str_repeat('c', 64)];
$guestQuote = offerCase('product-regular', 'calculate', $guestA)['response'];
expect(payload($guestQuote)['binding'] !== payload(offerCase('product-regular', 'calculate', $guestB)['response'])['binding'], 'Guest bindings collided.');
$guestSubmit = offerCase('product-regular', 'submit', $guestA + ['offer' => $guestQuote, 'post' => ['jet_egn' => '0000000000']]);
expect(count($guestSubmit['bank']) === 1 && str_contains($guestSubmit['bank'][0]['body'], 'ЕГН: 0000000000;'), 'Leading-zero EGN was changed or subjected to a date/checksum rule.');
rejected('product-regular', 'cross-guest-session offer', $guestB + ['offer' => $guestQuote], 'stale_offer');
rejected('product-regular', 'guest offer after login', ['session' => $guestA['session'], 'offer' => $guestQuote], 'stale_offer');

$product = $quotes['product-regular'];
[$encoded, $signature] = explode('.', $product['jet_offer']);
$encodeTampered = ($encoded[0] === 'A' ? 'B' : 'A') . substr($encoded, 1);
$signatureTampered = ($signature[0] === '0' ? '1' : '0') . substr($signature, 1);
foreach ([$encodeTampered . '.' . $signature, $encoded . '.' . $signatureTampered, $encoded, str_repeat('x', 8192)] as $token) {
    rejected('product-regular', 'malformed or tampered offer', ['offer' => $product, 'post' => ['jet_offer' => $token]], 'invalid_offer');
}
rejected('product-regular', 'expired offer', ['offerIssued' => time() - 1800], 'stale_offer');
rejected('product-regular', 'cross-shop offer', ['shop' => 2, 'shops' => [2], 'offer' => $product], 'stale_offer');
rejected('product-regular', 'cross-channel offer', ['offer' => $quotes['product-card']], 'stale_offer');
rejected('cart-regular', 'cross-context offer', ['offer' => $quotes['checkout-regular']], 'stale_offer');
rejected('product-regular', 'changed attempt', ['offer' => $product, 'post' => ['jet_submission_id' => str_repeat('d', 32)]], 'stale_offer');
rejected('product-regular', 'incorrect product combination', ['offer' => $product, 'post' => ['jet_product_attribute_id' => '999']], 'stale_financial_values');
rejected('product-regular', 'same-price combination changed', ['offer' => $product, 'post' => ['jet_product_attribute_id' => '702']], 'stale_offer');
rejected('product-regular', 'changed quantity', ['offer' => $product, 'post' => ['jet_quantity' => '1']], 'stale_financial_values');
rejected('product-regular', 'changed native price', ['offer' => $product, 'financial' => ['nativeAmount' => 300.00]], 'stale_financial_values');
rejected('product-regular', 'changed native price precision', ['offer' => $product, 'financial' => ['nativeAmount' => 358.901]], 'stale_offer');
rejected('product-regular', 'changed effective rate', ['offer' => $product, 'financial' => ['settings' => ['JET_PURCENT' => '1.4000001']]], 'stale_offer');
rejected('product-regular', 'changed installment', ['offer' => $product, 'post' => ['jet_vnoska' => '44.00']], 'stale_financial_values');
rejected('product-regular', 'invalid request token', ['offer' => $product, 'post' => ['jet_token' => str_repeat('0', 64)]], 'invalid_request_token');
rejected('product-regular', 'calculation token used for submission', ['offer' => $product, 'tokenAction' => 'calculate.product'], 'invalid_request_token');
rejected('product-regular', 'valid token in query instead of POST', ['offer' => $product, 'remove' => ['jet_token'], 'tokenInQuery' => true], 'invalid_request_token');
rejected('product-regular', 'oversized token', ['offer' => $product, 'post' => ['jet_offer' => str_repeat('x', 8193)]], 'invalid_request_field');
rejected('product-regular', 'array-shaped field', ['offer' => $product, 'post' => ['jet_name' => ['invalid']]], 'invalid_request_field');

foreach ([
    'coupon' => ['rules' => [['id_cart_rule' => 17]]],
    'shipping' => ['totals' => [5 => [1.50, 2.00]]],
    'carrier' => ['carrier' => 3],
    'tax' => ['totals' => [3 => [400.00, 449.35]]],
    'wrapping' => ['totals' => [6 => [1.00, 1.20]]],
] as $label => $financial) {
    foreach (['cart', 'checkout'] as $page) {
        rejected("$page-regular", "$page changed $label with the same gross total",
            ['offer' => $quotes["$page-regular"], 'financial' => $financial], 'stale_offer');
    }
}
rejected('cart-regular', 'updated tax address', ['offer' => $quotes['cart-regular'], 'taxAddress' => ['postcode' => '2000']], 'stale_offer');
$otherCurrency = offerCase('cart-regular', 'submit', ['offer' => $quotes['cart-regular']], ['effective' => 'USD'] + EUR);
expect($otherCurrency['response']['code'] === 'non_eur_currency', 'EUR guard stopped rejecting other currencies.');
expectNoEffects($otherCurrency, 'Other currency');

$lines = [
    ['id_product' => 201, 'id_product_attribute' => 701, 'cart_quantity' => 2, 'price_wt' => 179.45],
    ['id_product' => 202, 'id_product_attribute' => 0, 'cart_quantity' => 1, 'price_wt' => 90.45],
];
$native = offerCase('cart-regular', 'calculate', ['financial' => ['products' => $lines]]);
$reordered = offerCase('cart-regular', 'calculate', ['financial' => ['products' => array_reverse(array_map(
    static fn (array $line) => array_reverse(array_map('strval', $line), true), $lines
))]]);
expect(payload($native['response'])['source'] === payload($reordered['response'])['source'], 'Equivalent native cart snapshots have different digests.');

foreach (['', '123456789', '12345678901', '１２３４５６７８９０', ' 0000000000'] as $egn) {
    rejected('product-regular', 'nonconforming EGN', ['offer' => $product, 'post' => ['jet_egn' => $egn]], 'missing_financing_identity');
}
rejected('product-regular', 'missing EGN', ['offer' => $product, 'remove' => ['jet_egn']], 'missing_financing_identity');
rejected('product-regular', 'absent final consent', ['offer' => $product, 'remove' => ['jet_uslovia2']], 'missing_financing_consent');
foreach (['product', 'cart'] as $page) {
    foreach (['regular', 'card'] as $channel) {
        $scenario = "$page-$channel";
        $quote = offerCase($scenario, 'calculate', $guestA)['response'];
        rejected($scenario, "$scenario missing guest Address",
            $guestA + ['offer' => $quote, 'remove' => ['jet_address']], 'missing_application_address');
        rejected($scenario, "$scenario down payment changed while using previous offer",
            $guestA + ['offer' => $quote, 'post' => ['jet_parva' => '0.00']], 'stale_financial_values');
    }
}
rejected('product-regular', 'wrong address owner', ['offer' => $product, 'addressOwner' => 52, 'remove' => ['jet_address']], 'missing_application_address');
rejected('product-regular', 'invalid Address', $guestA + ['offer' => $guestQuote, 'post' => ['jet_address' => 'ул. <невалидна>']], 'invalid_application_address');
rejected('product-regular', 'oversized Address', $guestA + ['offer' => $guestQuote, 'post' => ['jet_address' => str_repeat('а', 129)]], 'invalid_application_address');
$addressBoundary = offerCase('product-regular', 'submit', $guestA + ['offer' => $guestQuote, 'post' => ['jet_address' => str_repeat('а', 128)]]);
expect(count($addressBoundary['bank']) === 1 && !str_contains($addressBoundary['bank'][0]['body'], 'Адрес:'), 'The native Address limit or frozen protocol changed.');
$reused = offerCase('product-regular', 'submit', ['offer' => $product, 'remove' => ['jet_address']]);
expect(count($reused['bank']) === 1 && $reused['addresses'] === [], 'Usable owned address did not satisfy validation.');
$conditions = ['nativeConditions' => ['terms-and-conditions' => 'Fixture shop terms']];
rejected('checkout-card', 'missing PrestaShop condition', $conditions + ['offer' => $quotes['checkout-card']], 'missing_financing_consent');
$approved = offerCase('checkout-card', 'submit', $conditions + ['offer' => $quotes['checkout-card'], 'post' => ['conditions_to_approve' => ['terms-and-conditions' => '1']]]);
expect(count($approved['bank']) === 1, 'Accepted native shop condition did not validate.');

foreach (['invalid_request_method' => ['method' => 'GET'], 'invalid_request_token' => ['post' => ['jet_token' => str_repeat('b', 64)]]] as $code => $data) {
    $result = offerCase('product-regular', 'calculate', $data);
    expect(($result['response']['code'] ?? null) === $code, 'Unauthenticated calculation issued an offer.');
    expectNoEffects($result, $code . ' quote');
}

echo "PASS verified offers, source parity, expiry, context isolation, identity, consent, Address and zero effects on rejection.\n";
