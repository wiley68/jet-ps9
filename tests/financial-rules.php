<?php

declare(strict_types=1);

use PrestaShop\Module\CreditJet\Model\JetFinancialRules as Rules;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/controller-cases.php';
require dirname(__DIR__) . '/src/Model/JetFinancialRules.php';

const WOO = __DIR__ . '/../../jet-woo';
const FINANCIAL_FIELDS = ['jet_vnoska', 'jet_glp', 'jet_gpr', 'jet_obshto', 'jet_total_credit_price'];

function add_action(...$args): void {}

function get_option(string $name): mixed
{
    if ($name !== 'jet_minprice') {
        throw new LogicException("Unexpected Woo option: $name.");
    }

    return $GLOBALS['wooMinimum'];
}

require WOO . '/includes/jet-financial-rules.php';
require WOO . '/includes/jet_calculate.php';

function resultOrReason(callable $calculate): array|string
{
    try {
        return $calculate();
    } catch (DomainException | Jet_Financial_Validation_Exception $error) {
        return $error->getMessage();
    }
}

$wooMinimum = false;
$mathCases = 0;
function compareCalculation(
    string $label,
    mixed $amount,
    mixed $down,
    mixed $term,
    mixed $rate,
    ?string $reason = null,
    mixed $minimum = false,
    bool $requireFloor = true
): array|string {
    global $wooMinimum, $mathCases;
    $wooMinimum = $minimum;
    $reference = resultOrReason(static fn () => jet_financial_calculation($amount, $down, $term, $rate, $requireFloor));
    $target = resultOrReason(static fn () => Rules::calculate(Rules::terms($amount, $down, $term, $minimum), $rate, $requireFloor));
    expect($reason === null ? is_array($reference) : $reference === $reason, "$label: unexpected reference result.");
    expect($target === $reference, "$label: financial result differs from Woo.");
    ++$mathCases;

    return $target;
}

function runFinancialCase(string $scenario, string $operation, array $financial = []): array
{
    $case = ['default' => 'USD', 'effective' => 'EUR', 'cart' => 'EUR'];
    $financial['settings'] = ($financial['settings'] ?? []) + ['JET_CARD_IN' => 1];
    $input = ['financial' => $financial];
    if ($operation === 'submit' && isset($financial['nativeAmount'])) {
        $input['quotedPrice'] = Rules::format($financial['nativeAmount']);
    }

    return runCurrencyCase($scenario, $case, $operation, $input);
}

if (($argv[1] ?? '') === '--checkout-json') {
    echo json_encode([
        'regular' => runFinancialCase('checkout-regular', 'calculate')['response'],
        'card' => runFinancialCase('checkout-card', 'calculate')['response'],
        'belowFloor' => runFinancialCase('checkout-card', 'calculate', [
            'nativeAmount' => 80, 'term' => '9', 'down' => '0',
        ])['response'],
    ], JSON_THROW_ON_ERROR);
    exit;
}

function promotion(int $id, string $product, string $rate, array $overrides = []): array
{
    return $overrides + [
        'id' => $id, 'product' => $product, 'rate' => $rate, 'minimum' => 75.00,
        'terms' => [12], 'start' => '2026-01-15', 'end' => '2026-01-15',
    ];
}

function expectResponse(array $result, ?string $code, string $label): array
{
    expectNoEffects($result, $label);
    $response = $result['response'];
    expect(($response['code'] ?? null) === $code && ($response['success'] ?? null) === ($code === null ? 'success' : 'unsuccess'), "$label: response code.");
    return $response;
}

function expectQuote(array $response, float $amount, float $down, int $term, float $rate, string $label, bool $eligible = true): void
{
    $expected = jet_financial_calculation($amount, $down, $term, $rate, $eligible);
    foreach (FINANCIAL_FIELDS as $field) {
        expect($response[$field] === Rules::format($expected[$field]), "$label: incorrect $field.");
    }
    expect($response['jet_priceall'] === Rules::format($amount), "$label: incorrect authoritative price.");
    expect($response['jet_vnoski'] === (string) $term && $response['jet_eligible'] === $eligible, "$label: term or eligibility.");
}

try {
    foreach ([3, 6, 9, 10, 12, 15, 18, 24, 30, 36] as $term) {
        foreach ([0.0, 1.4, 1.0] as $rate) {
            compareCalculation("term $term at $rate%", '1000.01', '20.00', (string) $term, $rate);
        }
    }
    foreach ([0, -1, '0', '12.0', '+12', '12abc', ' 12', '1e1', [], true, INF, NAN, PHP_INT_MAX] as $term) {
        compareCalculation('malformed term', 1000, 0, $term, 1.4, 'invalid_integer');
    }
    foreach ([1, 5, 13, 25, 48] as $term) {
        compareCalculation("unsupported term $term", 1000, 0, $term, 1.4, 'invalid_financing_term');
    }
    foreach ([74.99, 75.00, 75.01] as $principal) {
        compareCalculation("absolute minimum $principal", $principal, 0, 3, 0, $principal < 75 ? 'principal_below_minimum' : null);
    }
    foreach ([99.99, 100.00, 100.01] as $principal) {
        compareCalculation("configured minimum $principal", $principal, 0, 3, 0, $principal < 100 ? 'principal_below_minimum' : null, '100.00');
    }
    compareCalculation('configured minimum cannot lower floor', 74.99, 0, 3, 0, 'principal_below_minimum', 20);
    compareCalculation('empty minimum uses floor', 75.00, 0, 3, 0, null, '');
    compareCalculation('invalid configured minimum', 200, 0, 3, 0, 'invalid_number', '75 EUR');
    compareCalculation('principal cents survive subtraction', '150.01', '75.01', 3, 0);
    compareCalculation('principal one cent short', '150.00', '75.01', 3, 0, 'principal_below_minimum');
    foreach ([200.99, 201.00, 201.01, 300.99, 301.00, 301.01] as $amount) {
        $expected = [3, 6, 9, 10, 12];
        if ($amount >= 201) {
            array_push($expected, 15, 18, 24);
        }
        if ($amount >= 301) {
            array_push($expected, 30, 36);
        }
        expect(Rules::allowedTerms($amount) === $expected && $expected === jet_allowed_financing_terms($amount), "incorrect term list at $amount.");
        foreach ([15, 18, 24, 30, 36] as $term) {
            $reason = in_array($term, $expected, true) ? null : 'invalid_financing_term';
            compareCalculation("tier $amount for $term", $amount, 75, $term, 1.4, $reason, false, false);
        }
    }
    foreach ([[124.99, 9, 12], [125.00, 12, 12], [125.01, 12, 12], [125.00, 6, 6]] as [$amount, $expected, $default]) {
        expect(Rules::initialTerm($amount, $default) === $expected && $expected === jet_initial_financing_term($amount, $default), "initial term at $amount.");
    }
    compareCalculation('rounded installment one cent short', 89.95, 0, 9, 0, 'installment_below_minimum');
    $preview = compareCalculation('below-floor Product preview', 89.95, 0, 9, 0, null, false, false);
    expect(Rules::format($preview['jet_vnoska']) === '9.99' && !Rules::isEligibleInstallment($preview['jet_vnoska']), 'Below-floor installment was eligible.');
    $installment = compareCalculation('rounds up to exact minimum', 89.96, 0, 9, 0);
    expect(Rules::format($installment['jet_vnoska']) === '10.00', 'Minimum installment rounding changed.');
    compareCalculation('exact minimum before rounding', 90.00, 0, 9, 0);
    compareCalculation('just above minimum', 90.01, 0, 9, 0);

    foreach (['0', '-0.01', NAN, INF, '-INF', '1e3', '100,50', '100 EUR', [], false, null, str_repeat('9', 400), '100.001'] as $amount) {
        $reason = in_array($amount, ['0', '-0.01'], true) ? 'invalid_financial_amount'
            : ($amount === '100.001' ? 'invalid_money_precision' : 'invalid_number');
        compareCalculation('invalid amount', $amount, 0, 3, 0, $reason);
    }
    foreach ([-0.01, 200.00, 200.01, '0.001', '1e1', '1,50', NAN, INF, []] as $down) {
        $reason = in_array($down, [-0.01, 200.00, 200.01], true) ? 'invalid_financial_amount'
            : ($down === '0.001' ? 'invalid_money_precision' : 'invalid_number');
        compareCalculation('invalid down payment', 200, $down, 3, 0, $reason);
    }
    foreach ([-0.01, 'invalid', '1e0', NAN, INF, false, []] as $rate) {
        compareCalculation('invalid interest', 500, 0, 3, $rate, $rate === -0.01 ? 'invalid_financial_amount' : 'invalid_number');
    }
    compareCalculation('largest eligible down payment', 200, 125, 3, 0);
    compareCalculation('one cent beyond eligible down payment', 200, 125.01, 3, 0, 'principal_below_minimum');
    $zeroInterest = compareCalculation('zero interest and total before installment rounding', 100, 0, 3, 0);
    expect(Rules::format($zeroInterest['jet_glp']) === '0.00' && Rules::format($zeroInterest['jet_gpr']) === '0.00', '0% promotion changed annual rate.');
    expect(Rules::format($zeroInterest['jet_vnoska']) === '33.33' && Rules::format($zeroInterest['jet_obshto']) === '100.00', 'Total must use unrounded installment.');
    echo "PASS $mathCases financial calculations and rejections against Woo, six term-list boundaries and four initial-term boundaries.\n";
    $wooMinimum = false;
    $install = runFinancialCase('checkout-card', 'install-financial-defaults');
    $defaults = $install['rendered'];
    $wooSettings = file_get_contents(WOO . '/includes/jet_import_admin.php');
    foreach (['JET_VNOSKI_DEFAULT' => 12, 'JET_PURCENT' => 1.4, 'JET_PURCENT_CARD' => 1.0] as $key => $expected) {
        $wooKey = strtolower($key);
        expect(preg_match("/'$wooKey' => ([0-9.]+),/", $wooSettings, $found) === 1
            && (float) $found[1] === (float) $expected
            && (float) $defaults[$key] === (float) $expected, "Fresh default $key differs from Woo.");
    }
    expect((float) $defaults['JET_MINPRICE'] === JET_MIN_PRINCIPAL_EUR, 'Fresh minimum principal differs from Woo.');
    foreach (['recipients', 'orders', 'cartEffects', 'inserts'] as $effect) {
        expect($install[$effect] === [], "Offline installation had an unexpected $effect.");
    }
    echo "PASS four fresh-install financial defaults.\n";

    $quoteCases = 0;
    $rejectedSubmissions = 0;
    $wooMessages = file_get_contents(WOO . '/js/jetcredit_offers.js');
    $floorMessage = 'Минималната месечна вноска е 10.00 евро.';
    expect(str_contains($wooMessages, "'Минималната месечна вноска е ' + Number(rules.min_installment).toFixed(2) + ' евро.'"), 'Woo installment message changed.');
    $termMessage = 'Изберете допустим срок за изплащане.';
    expect(str_contains($wooMessages, "'" . $termMessage . "'"), 'Woo term message changed.');
    foreach (['product' => 358.90, 'cart' => 449.35, 'checkout' => 449.35] as $page => $amount) {
        foreach (['regular' => 1.4, 'card' => 1.0] as $channel => $rate) {
            $scenario = "$page-$channel";
            $quote = expectResponse(runFinancialCase($scenario, 'calculate'), null, $scenario);
            expectQuote($quote, $amount, 25.50, 12, $rate, $scenario);
            $otherField = $channel === 'card' ? 'jet_vnoska_regular' : 'jet_vnoska_card';
            $otherRate = $channel === 'card' ? 1.4 : 1.0;
            $other = jet_financial_calculation($amount, 25.50, 12, $otherRate);
            expect($quote[$otherField] === Rules::format($other['jet_vnoska']), "$scenario: alternative uses the wrong rate.");
            ++$quoteCases;

            $settings = ['JET_PURCENT' => '2.25', 'JET_PURCENT_CARD' => '0.25'];
            $quote = expectResponse(runFinancialCase($scenario, 'calculate', ['settings' => $settings]), null, "$scenario configured rates");
            expectQuote($quote, $amount, 25.50, 12, $channel === 'card' ? 0.25 : 2.25, "$scenario configured rates");
            ++$quoteCases;

            $quote = expectResponse(runFinancialCase($scenario, 'calculate', ['term' => '5']), 'invalid_financing_term', "$scenario term");
            expect($quote['message'] === $termMessage && $quote['jet_allowed_terms'] === jet_allowed_financing_terms($amount), "$scenario term: response content.");
            ++$quoteCases;

            $input = ['nativeAmount' => 80, 'term' => '9', 'down' => '0', 'installment' => '9.69'];
            $label = "$scenario floor";
            $belowFloor = $channel === 'card';
            $preview = $page === 'product' && $belowFloor;
            $quote = expectResponse(runFinancialCase($scenario, 'calculate', $input), $belowFloor && !$preview ? 'installment_below_minimum' : null, $label);
            if ($preview || !$belowFloor) {
                expectQuote($quote, 80, 0, 9, $rate, $label, !$belowFloor);
            }
            expect($quote['message'] === ($belowFloor ? $floorMessage : ''), "$label: message.");
            ++$quoteCases;

            foreach ([
                ['invalid_financing_term', ['term' => '5']],
                ['invalid_money_precision', ['down' => '25.5001']],
                ['principal_below_minimum', ['down' => Rules::format($amount - 74.99)]],
                ['stale_financial_values', ['installment' => '123.45']],
                ['invalid_money_precision', ['installment' => '12.345']],
            ] as [$reason, $invalid]) {
                $label = "$scenario submit $reason";
                $result = runFinancialCase($scenario, 'submit', $invalid);
                expectNoEffects($result, $label);
                if ($page === 'checkout') {
                    expect(str_contains($result['redirect'] ?? '', '/order'), "$label: must return to checkout.");
                } else {
                    expect(($result['response']['code'] ?? null) === $reason, "$label: response code.");
                }
                ++$rejectedSubmissions;
            }

            if ($belowFloor) {
                $result = runFinancialCase($scenario, 'submit', $input);
                expectNoEffects($result, "$scenario rejected floor submission");
                expect($page === 'checkout' ? str_contains($result['redirect'] ?? '', '/order') : $result['response']['message'] === $floorMessage, "$scenario submission floor.");
                ++$rejectedSubmissions;
            }
        }
    }
    $product = expectResponse(runFinancialCase('product-regular', 'calculate', ['term' => '0', 'nativeAmount' => 124.99, 'down' => '0']), null, 'Product historical zero-term default');
    expectQuote($product, 124.99, 0, 9, 1.4, 'Product historical zero-term default');
    ++$quoteCases;
    foreach (['cart', 'checkout'] as $page) {
        expectResponse(runFinancialCase("$page-regular", 'calculate', ['term' => '0']), 'invalid_integer', "$page zero term");
        ++$quoteCases;
    }
    $label = 'malformed selected configured rate';
    expectResponse(runFinancialCase('checkout-card', 'calculate', ['settings' => ['JET_PURCENT_CARD' => 'invalid']]), 'invalid_number', $label);
    $quote = expectResponse(runFinancialCase('checkout-regular', 'calculate', ['settings' => ['JET_PURCENT_CARD' => 'invalid']]), null, 'unavailable alternative rate');
    expect(!isset($quote['jet_vnoska_card']), 'An invalid Card rate was exposed as an alternative.');
    $quoteCases += 2;
    echo "PASS $quoteCases controller quotes and $rejectedSubmissions pre-effect submission rejections.\n";

    $wildcard = promotion(1, '*', '2.50');
    $preferred = promotion(4, '201', '0.00', ['minimum' => 333.40]);
    $later = promotion(5, '201', '4.00');
    $promotions = [
        $later, promotion(3, '201', '4.00', ['minimum' => 333.41]),
        promotion(2, '201', '4.00', ['start' => '2026-01-16']),
        promotion(1, '201', '4.00', ['end' => '2026-01-14']),
        promotion(0, '201', '4.00', ['terms' => [9]]),
        $wildcard, $preferred,
    ];
    $promoCases = 0;
    foreach (['regular', 'card'] as $channel) {
        $scenario = "product-$channel";
        foreach ([
            [$promotions, 0.0],
            [[$wildcard, promotion(3, '202', '4.00'), promotion(2, '201', '4.00', ['minimum' => 333.41])], 2.5],
            [[$wildcard, promotion(4, '201', '-1.00')], null],
            [[promotion(1, '*', '-1.00'), $preferred], 0.0],
            [[promotion(1, '*', '-1.00')], null],
        ] as [$records, $rate]) {
            $label = "$scenario promotion";
            $response = expectResponse(runFinancialCase($scenario, 'calculate', ['promotions' => $records]), $rate === null ? 'financing_unavailable' : null, $label);
            if ($rate !== null) {
                expectQuote($response, 358.90, 25.50, 12, $rate, $label);
                expect($response['jet_vnoska_regular'] === $response['jet_vnoska_card'], "$label: override must apply to both channels.");
            }
            ++$promoCases;
        }
    }
    echo "PASS $promoCases product promotion and exclusion cases with a synthetic promotion table.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
