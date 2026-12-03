<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/controller-cases.php';

$currency = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];
$labels = [
    1 => ['regular' => 'PB Personal Finance', 'card' => 'PB Personal Finance - in installments with a credit card'],
    2 => ['regular' => 'ПБ Лични Финанси', 'card' => 'ПБ Лични Финанси - на вноски с кредитна карта'],
];
$frozen = json_decode(file_get_contents(__DIR__ . '/fixtures/ps9-bank-protocol-v2.0.2.json'), true, 512, JSON_THROW_ON_ERROR)['cases'];

foreach ($labels as $language => $names) {
    $otherLanguage = $language === 1 ? 2 : 1;
    $locale = $language === 1 ? 'en-US' : 'bg-BG';
    foreach ([false, true] as $guest) {
        $customer = ['is_guest' => (int) $guest, 'id_lang' => $otherLanguage];
        $render = runCurrencyCase('checkout-regular', $currency, 'render', [
            'requestLanguage' => $otherLanguage,
            'cartLanguage' => $language,
            'nativeCustomer' => $customer,
            'checkoutForms' => true,
            'financial' => ['settings' => ['JET_CARD_IN' => 1]],
        ]);
        expect(array_column($render['rendered']['options'], 'callToActionText', 'moduleName') === [
            'creditjet' => $names['regular'], 'creditjetcard' => $names['card'],
        ], "$locale Checkout labels did not follow the cart language.");

        foreach (['product', 'cart', 'checkout'] as $page) {
            foreach ($names as $channel => $name) {
                $scenario = "$page-$channel";
                foreach ([false, true] as $manual) {
                    $label = "$locale $scenario " . ($guest ? 'guest' : 'authenticated') . ($manual ? ' manual' : ' automatic');
                    // Product creates a new transaction cart. Cart and Checkout keep their persisted cart language.
                    $input = [
                        'requestLanguage' => $page === 'product' ? $language : $otherLanguage,
                        'cartLanguage' => $page === 'product' ? $otherLanguage : $language,
                        'logged' => $page === 'checkout' || !$guest,
                        'nativeCustomer' => $customer,
                    ];
                    if ($manual) {
                        $input['financial'] = ['settings' => ['JET_EMAIL' => '']];
                    }
                    $result = runCurrencyCase($scenario, $currency, 'submit', $input);
                    expect(count($result['nativeOrders']) === 1, "$label did not create exactly one order.");
                    $order = reset($result['nativeOrders']);
                    expect($order['id_lang'] === $language && $order['payment'] === $name && $order['module'] === 'creditjet',
                        "$label did not persist the correct language, payment name and module.");
                    expect($order['current_state'] === 4 && $order['total_paid_real'] == 0 && $order['payments'] === []
                        && !$order['valid'] && $order['invoice_number'] === 0 && $order['delivery_number'] === 0,
                        "$label changed the native unpaid order state.");
                    expect(($result['attempts'][0]['delivery'] ?? null) === ($manual ? 'manual_registered' : 'bank_accepted')
                        && $result['bank'] === ($manual ? [] : [$frozen[$scenario]])
                        && $result['counterNext'] === ($manual ? 42 : 43), "$label changed registration, references or the bank message.");
                    expect($page === 'checkout' ? $result['redirect'] === 'https://shop.example.invalid/order-confirmation'
                        : ($result['response']['success'] ?? null) === 'success', "$label was not confirmed.");
                    if ($guest && $page !== 'checkout') {
                        expect($order['id_customer'] === ($result['customers'][0]['id'] ?? null)
                            && $result['customers'][0]['is_guest'] === 1, "$label did not use the generated guest.");
                    } else {
                        expect($order['id_customer'] === 51 && $result['customers'] === [], "$label did not retain the native customer.");
                    }
                }
            }
        }
    }
    echo "PASS $locale Checkout Regular/Card labels and 24 unpaid Product, Cart and Checkout orders across both customer and registration modes.\n";
}
