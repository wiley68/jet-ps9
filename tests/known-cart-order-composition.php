<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/controller-cases.php';

$currency = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];
$cartTotal = 439.35;
$down = 25.50;
$expectedPrincipal = '413.85';
$expectedOrderTotal = 439.35;
$financial = [
    'nativeAmount' => $cartTotal, 'down' => '25.50', 'term' => 12,
    'totals' => [2 => [10.00, 10.00]],
];

foreach (['checkout', 'cart'] as $page) {
    $scenario = "$page-regular";
    $label = "$scenario adjusted cart";
    $quoted = runCurrencyCase($scenario, $currency, 'calculate', ['financial' => $financial]);
    expectNoEffects($quoted, $label);
    $quote = $quoted['response'];
    expect($quote['jet_priceall'] === number_format($cartTotal, 2, '.', '')
        && $quote['jet_parva'] === number_format($down, 2, '.', '')
        && $quote['jet_total_credit_price'] === $expectedPrincipal, "$label: unexpected financing calculation.");

    $submitted = runCurrencyCase($scenario, $currency, 'submit', [
        'quotedPrice' => $quote['jet_priceall'],
        'financial' => $financial + ['source' => $quote['jet_source'], 'installment' => $quote['jet_vnoska']],
    ]);
    expect(count($submitted['orders']) === 1 && count($submitted['bank']) === 1, "$label: expected mocked order and bank message.");
    expect(str_contains($submitted['bank'][0]['body'], "Размер на кредита: $expectedPrincipal;\r\n"),
        "$label: bank principal differs from the original financial cart.");
    $actual = $submitted['orders'][0][2];
    if ($page === 'checkout') {
        expect($actual === $expectedOrderTotal, "$label: native Checkout order differs from the live cart.");
        continue;
    }
    if ($actual !== $expectedOrderTotal) {
        fprintf(STDERR,
            "RELEASE BLOCKED (PS9-ALIGN-06)\n"
            . "Live cart EUR %.2f, down payment EUR %.2f, bank principal EUR %s.\n"
            . "Standalone Cart order EUR %.2f, expected EUR %.2f. Standard Checkout uses the expected total.\n",
            $cartTotal, $down, $expectedPrincipal, $actual, $expectedOrderTotal
        );
        exit(1);
    }
}

echo "PASS both native orders match the financed live cart total.\n";
