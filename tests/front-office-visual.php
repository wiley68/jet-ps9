<?php

declare(strict_types=1);

require __DIR__ . '/visual-buttons.php';

expect(hash_file('sha256', "$root/views/fonts/roboto-condensed/RobotoCondensed-Variable.ttf")
    === hash_file('sha256', "$woo/fonts/RobotoCondensed-Variable.ttf")
    && is_file("$root/views/fonts/roboto-condensed/OFL.txt"), 'Roboto Condensed or its license is missing.');
expect(!str_contains(file_get_contents("$root/css/creditjet_financing.css"), 'https:'), 'The storefront font must load locally.');

function visualDocument(string $html): DOMXPath
{
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($document);
}

function referenceMarkup(string $page, string $mode): string
{
    $process = proc_open([PHP_BINARY, '-n', __DIR__ . '/woo-visual-fixture.php', $page, $mode],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    expect(is_resource($process), "Cannot start the pinned $page renderer.");
    fclose($pipes[0]);
    $html = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    expect(proc_close($process) === 0 && $html !== '', "Pinned $page rendering failed.");
    return $html;
}

function financingLabels(DOMXPath $document, string $scope): array
{
    return array_map(static fn (DOMNode $label): string => trim(preg_replace('/\s+/u', ' ', $label->textContent)),
        iterator_to_array($document->query($scope . '//*[@class="jet_column_left"]')));
}

function consentCopy(DOMXPath $document, string $scope): array
{
    return array_map(static fn (DOMNode $label): string => trim(preg_replace('/\s+/u', ' ', $label->textContent)),
        iterator_to_array($document->query($scope . '//a[@class="jet_uslovia_a"]')));
}

$currency = ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'];
$settings = ['JET_CARD_IN' => 1, 'JET_VNOSKI' => 1, 'JET_VNOSKI_DEFAULT' => 12];
$financial = ['nativeAmount' => 439.35];
foreach (['product', 'cart', 'checkout'] as $page) {
    $quotes = [];
    foreach (['regular', 'card'] as $channel) {
        foreach (['0', '25.50'] as $down) {
            $result = runCurrencyCase("$page-$channel", $currency, 'calculate', [
                'financial' => $financial + ['down' => $down, 'settings' => $settings],
            ]);
            expectNoEffects($result, "$page $channel quote");
            $response = $result['response'];
            expect($response['jet_eligible'] && $response['jet_priceall'] === '439.35'
                && $response['jet_total_credit_price'] === ($down === '0' ? '439.35' : '413.85'),
                "Unexpected $page $channel amount.");
            $quotes[$channel][$down] = $response;
        }
        if ($page !== 'checkout') {
            foreach (['-1', '0.001', '439.35'] as $down) {
                $result = runCurrencyCase("$page-$channel", $currency, 'calculate', [
                    'financial' => $financial + ['down' => $down, 'settings' => $settings],
                ]);
                expectNoEffects($result, "$page $channel invalid down payment");
                $response = $result['response'];
                expect($response['success'] === 'unsuccess' && !isset($response['jet_offer']),
                    "$page $channel signed an invalid down payment.");
                $quotes[$channel][$down] = $response;
            }
        }
    }
    if ($directory !== false) {
        file_put_contents("$directory/$page-quotes.json", json_encode($quotes, JSON_THROW_ON_ERROR));
    }

    $reference = referenceMarkup($page, 'standard');
    $referenceDom = visualDocument($reference);
    if ($page === 'checkout') {
        $result = runCurrencyCase('checkout-regular', $currency, 'render', [
            'financial' => $financial + ['settings' => $settings], 'checkoutForms' => true,
        ]);
        expectNoEffects($result, 'Checkout form hook');
        expect($result['rendered']['result'] === ['creditjet', 'creditjetcard'], 'Native PaymentOption channels differ.');
        $html = '';
        foreach ($result['rendered']['options'] as $index => $option) {
            $channel = $index === 0 ? 'jet' : 'jet_card';
            $id = 'payment-option-' . ($index + 1);
            $module = $option['moduleName'];
            $title = $index === 0 ? 'ПБ Лични Финанси' : 'ПБ Лични Финанси - на вноски с кредитна карта';
            $smarty->clearAllAssign();
            $smarty->assign($result['rendered']['variables']);
            $smarty->assign('jet_vnoski', $option['term']);
            $form = $smarty->fetch($option['form']);
            $target = visualDocument($form);
            $scope = '//*[@data-reference-channel="' . $channel . '"]';
            expect(financingLabels($target, '//form') === financingLabels($referenceDom, $scope)
                && consentCopy($target, '//form') === consentCopy($referenceDom, $scope),
                "Exact Checkout $channel labels or consents differ.");
            expect($target->query('//form[@method="post" and @data-jet-checkout="' . $channel . '_"]')->length === 1
                && $target->query('//input[@required and @maxlength="10"]')->length === 1
                && $target->query('//input[@type="checkbox" and @required and @aria-labelledby]')->length === 2
                && $target->query('//button')->length === 1
                && $target->query('//*[@class="jet_panel"]/*[@role="status" and @hidden]')->length === 1,
                "Checkout $channel must retain native confirmation and required fields.");
            $html .= "<div id=\"$id-container\"><label><input id=\"$id\" type=\"radio\" name=\"payment-option\" data-module-name=\"$module\"> $title</label></div>"
                . "<div id=\"pay-with-$id-form\">$form</div>";
        }
        $html .= '<label><input id="payment-option-3" type="radio" name="payment-option" data-module-name="other"> Друго</label>'
            . '<div id="pay-with-payment-option-3-form">Друго плащане</div>'
            . '<div id="payment-confirmation"><button type="button">Поръчай</button></div>';
        if ($directory !== false) {
            file_put_contents("$directory/checkout-front.html", $html);
            file_put_contents("$directory/woo-checkout-front.html", $reference);
        }
        continue;
    }

    foreach (['standard', 'wide'] as $mode) {
        $target = renderButtons($page, $settings + ['JET_BUTTON_TYPE' => $mode], $financial, false);
        $referenceMarkup = $mode === 'standard' ? $reference : referenceMarkup($page, $mode);
        $referenceDom = visualDocument($referenceMarkup);
        $calculator = '//*[@id="jet_step_1"]';
        $application = '//*[@id="jet_step_2"]';
        $labels = financingLabels($target, $application);
        expect(financingLabels($target, $calculator) === financingLabels($referenceDom, $calculator)
            && array_values(array_diff($labels, ['Адрес *'])) === financingLabels($referenceDom, $application)
            && consentCopy($target, $calculator) === consentCopy($referenceDom, $calculator)
            && consentCopy($target, $application) === consentCopy($referenceDom, $application),
            "$page $mode labels and consents differ from Woo.");
        expect($target->query($application . '//input[@required and @type="text"]')->length === 6
            && $target->query($application . '//input[@id="jet_address" and @maxlength="128" and @required and @aria-describedby]')->length === 1
            && $target->query($calculator . '//input[@required and @type="checkbox"]')->length === 2
            && $target->query('//*[@role="dialog"]//*[@class="jet_offer_loader"]')->length === 1,
            "$page $mode application requirements or calculator loader differ.");
        expect(renderButtons($page, $settings + ['JET_BUTTON_TYPE' => $mode], $financial)
            ->query($application . '//input[@id="jet_address"]')->length === 0, "$page $mode shows Address for an owned native address.");
        if ($directory !== false) {
            $markup = '';
            foreach (['jet-product-button-container', 'jet-product-popup-container'] as $id) {
                $markup .= $target->document->saveHTML($target->query('//*[@id="' . $id . '"]')->item(0));
            }
            file_put_contents("$directory/$page-$mode-front.html", preg_replace('~https?://[^/]+/modules/~', 'modules/', $markup));
            file_put_contents("$directory/woo-$page-$mode-front.html", $referenceMarkup);
        }
    }
}
echo "PASS reference labels and consents, native Checkout forms, required Address, local font and authoritative display quotes.\n";
