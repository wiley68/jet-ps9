<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

use PrestaShop\Module\CreditJet\Model\JetBankMessage;
use PrestaShop\Module\CreditJet\Model\JetTlsSmtpTransport;

require __DIR__ . '/controller-cases.php';
require dirname(__DIR__) . '/src/Model/JetBankMessage.php';
require __DIR__ . '/mail-platform-fixture.php';
require dirname(__DIR__) . '/src/Model/JetTlsSmtpTransport.php';

$reference = dirname(__DIR__, 2) . '/jet-woo/includes/jet-submission-mail.php';
require $reference;

const MAIL_BANK = 'bank@example.invalid';
const MAIL_OTHER_BANK = 'second-bank@example.invalid';
const MAIL_SHOP = 'merchant@example.invalid';
const MAIL_APPLICANT = 'applicant@example.invalid';
const MAIL_EGN = '0001010003';
const MAIL_MANUAL_SUBJECT = 'PS9-FIXTURE, заявка за ръчна обработка';
const MAIL_AUTOMATIC_INTRO = 'Вашата заявка за кредитно финансиране чрез ПБ Лични Финанси беше подадена успешно за обработка.';

function get_option(string $key): mixed
{
    return $key === 'jet_email' ? $GLOBALS['fixtureWooBankOption'] : false;
}

function is_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function wp_mail($recipient, string $subject, string $body, array $headers): bool
{
    $GLOBALS['fixtureWooNotices'][] = [$recipient, $subject, $body];

    return true;
}

function wooNoticeParity(array $shop, array $customer, string $subject, string $body, bool $manual): bool
{
    $GLOBALS['fixtureWooNotices'] = [];
    jet_submission_notify([
        'admin' => MAIL_SHOP, 'customer' => MAIL_APPLICANT, 'body' => $body,
        'subject' => $subject, 'manual' => $manual, 'headers' => [],
    ]);

    return $GLOBALS['fixtureWooNotices'] === [
        [$shop['address'], $shop['subject'], $shop['body']],
        [$customer['address'], $customer['subject'], $customer['body']],
    ];
}

function mailCase(string $scenario, array $case = [], string $operation = 'submit'): array
{
    return runCurrencyCase($scenario, ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'], $operation, $case);
}

function mailResults(array $result): array
{
    return json_decode($result['attempts'][0]['mail_results'], true, 16, JSON_THROW_ON_ERROR);
}

$fixture = json_decode(file_get_contents(__DIR__ . '/fixtures/ps9-bank-protocol-v2.0.2.json'), true, 512, JSON_THROW_ON_ERROR);
$scenarios = ['product-regular', 'product-card', 'cart-regular', 'cart-card', 'checkout-regular', 'checkout-card'];
foreach ($scenarios as $scenario) {
    $result = mailCase($scenario);
    $expected = $fixture['cases'][$scenario];
    $masked = jet_submission_admin_body($expected['body']);
    expect(JetBankMessage::masked($expected['body']) === [$masked, MAIL_EGN], "$scenario EGN masking deviated from pinned Woo.");
    expect(count($result['messages']) === 3 && $result['bank'] === [$expected], "$scenario changed the frozen application.");
    [$bank, $shop, $customer] = $result['messages'];
    foreach ([$bank, $shop, $customer] as $message) {
        expect($message['subject'] === $expected['subject'] && $message['envelope'] === [$message['address']]
            && $message['sender'] === MAIL_SHOP && $message['senderName'] === 'PS9-FIXTURE'
            && str_contains($message['headers'], "Content-Type: text/plain; charset=UTF-8\r\n")
            && str_contains($message['headers'], 'Content-Transfer-Encoding: base64')
            && !preg_match('/^(?:Cc|Bcc):/im', $message['headers']), "$scenario altered MIME mode, envelope, subject or sender.");
        $wire = str_replace("\r\n", "\n", $message['mime']); // Emulate sendmail's native line-ending conversion.
        [$headers, $encoded] = explode("\n\n", $wire, 2);
        preg_match('/^Subject: =\?UTF-8\?B\?([^?]+)\?=$/m', $headers, $subject);
        expect(base64_decode($subject[1], true) === $expected['subject']
            && base64_decode($encoded, true) === $message['body'], "$scenario MIME round trip changed its decoded message.");
    }
    expect($bank['bank'] && $bank['envelope'] === [MAIL_BANK] && str_contains($bank['body'], "ЕГН: " . MAIL_EGN . ";\r\n")
        && str_ends_with($bank['body'], ";\r\n") && preg_match('/(?<!\r)\n|\r(?!\n)/', $bank['body']) === 0,
        "$scenario did not preserve the synthetic EGN or CRLF bank bytes.");
    expect(!$shop['bank'] && $shop['address'] === MAIL_SHOP && $shop['body'] === $masked
        && !$customer['bank'] && $customer['address'] === MAIL_APPLICANT && $customer['body'] === MAIL_AUTOMATIC_INTRO . "\r\n" . $masked,
        "$scenario did not match the two automatic notification bodies.");
    expect(wooNoticeParity($shop, $customer, $expected['subject'], $expected['body'], false), "$scenario diverged from Woo notification composition.");
    expect(!str_contains($shop['body'] . $customer['body'], MAIL_EGN) && str_contains($masked, "ЕГН: **********;\r\n")
        && $shop['cookieCart'] === 81 && $customer['cookieCart'] === 81
        && $result['writes'] === ['JET_COUNT'] && $result['nativeMail'] === [['order_conf', false]],
        "$scenario disclosed the identifier, notified after cleanup, or modified shared state.");
    expect(mailResults($result) === ['accepted' => 1, 'failed' => 0, 'uncertain' => 0, 'merchant' => 'accepted', 'customer' => 'accepted'],
        "$scenario did not record the primary and independent notification outcomes.");
}

$manualIntroduction = jet_submission_manual_message();
$manualSubject = '';
$bankAttempted = false;
expect(jet_submission_deliver([], 'PS9-FIXTURE', '', [], $manualSubject, $bankAttempted) === 'manual_registered'
    && $manualSubject === MAIL_MANUAL_SUBJECT && !$bankAttempted, 'Pinned Woo manual policy differs from the expected reference.');
foreach (['', " \t "] as $savedEmpty) {
    foreach ($scenarios as $scenario) {
        $result = mailCase($scenario, ['financial' => ['settings' => ['JET_EMAIL' => $savedEmpty]]], 'lifecycle-probe');
        [$shop, $customer] = $result['messages'];
        $masked = jet_submission_admin_body($fixture['cases'][$scenario]['body']);
        expect(count($result['nativeOrders']) === 1 && count($result['messages']) === 2 && !$result['bank'] &&
            !$result['writes'] && !$result['counters'] && !isset($result['attempts'][0]['bank_number']) && $result['counterNext'] === 42,
            "$scenario manual registration allocated a reference, duplicated effects, or omitted notifications.");
        expect($result['rendered']['first'] === $result['rendered']['replay'] && $result['rendered']['first']['code'] === 'manual_registered'
            && $result['rendered']['first']['message'] === $manualIntroduction, "$scenario manual outcome or replay changed.");
        expect($shop['subject'] === MAIL_MANUAL_SUBJECT && $shop['body'] === $manualIntroduction . "\r\n\r\n" . $masked
            && $customer['subject'] === MAIL_MANUAL_SUBJECT && $customer['body'] === $manualIntroduction . "\r\n" . $masked,
            "$scenario manual notification parity failed.");
        expect(wooNoticeParity($shop, $customer, $manualSubject, $fixture['cases'][$scenario]['body'], true),
            "$scenario manual notice differs from pinned Woo.");
        expect(mailResults($result) === ['merchant' => 'accepted', 'customer' => 'accepted'], "$scenario manual result claimed bank delivery.");
    }
}

$GLOBALS['fixtureWooBankOption'] = ' ' . MAIL_BANK . ', ' . MAIL_OTHER_BANK . ', ' . MAIL_BANK;
$multiple = mailCase('product-regular', ['financial' => ['settings' => ['JET_EMAIL' => $GLOBALS['fixtureWooBankOption']]]]);
expect(jet_submission_bank_recipients() === [MAIL_BANK, MAIL_OTHER_BANK], 'Reference bank list deduplication changed.');
expect(array_column($multiple['messages'], 'address') === [MAIL_BANK, MAIL_OTHER_BANK, MAIL_SHOP, MAIL_APPLICANT]
    && $multiple['bank'] === array_fill(0, 2, $fixture['cases']['product-regular'])
    && $multiple['counterNext'] === 43 && mailResults($multiple)['accepted'] === 2, 'Bank list deduplication or routing failed.');
$caseDistinct = mailCase('product-regular', ['financial' => ['settings' => ['JET_EMAIL' => MAIL_BANK . ', BANK@example.invalid']]]);
expect(array_column($caseDistinct['messages'], 'address') === [MAIL_BANK, MAIL_SHOP, MAIL_APPLICANT]
    && mailResults($caseDistinct)['accepted'] === 1, 'Case-only bank aliases duplicated a delivery or replaced the first address.');

foreach ([false, 'invalid', MAIL_BANK . ',broken', MAIL_BANK . ',', "\t" . MAIL_BANK, "\r\n", 'x@-a.example', 'x@y..example',
    "bank@example.invalid\r\nBcc: other@example.invalid", "bank@example.invalid\0", 'Bank <' . MAIL_BANK . '>',
    MAIL_BANK . ';' . MAIL_OTHER_BANK, MAIL_SHOP . ', ' . MAIL_APPLICANT . ', broken'] as $setting) {
    $result = mailCase('product-regular', ['financial' => ['settings' => ['JET_EMAIL' => $setting]]]);
    expectNoEffects($result, 'Missing or invalid complete list');
    expect($result['response']['code'] === 'invalid_bank_configuration' && $result['counterNext'] === 42, 'Invalid bank list was accepted.');
}
foreach ($scenarios as $scenario) {
    $expected = $fixture['cases'][$scenario];
    $masked = jet_submission_admin_body($expected['body']);
    foreach ([[MAIL_SHOP], [MAIL_APPLICANT], [strtoupper(MAIL_SHOP), strtoupper(MAIL_APPLICANT)]] as $shared) {
        $bankRecipients = [MAIL_BANK, ...$shared];
        $configured = implode(', ', [...$bankRecipients, ...array_map('strtolower', $shared)]);
        $result = mailCase($scenario, ['financial' => ['settings' => ['JET_EMAIL' => $configured]]], 'lifecycle-probe');
        $addresses = [...$bankRecipients, MAIL_SHOP, MAIL_APPLICANT];
        $bankCount = count($bankRecipients);
        expect(array_column($result['messages'], 'address') === $addresses
            && array_column($result['messages'], 'envelope') === array_map(static fn(string $address): array => [$address], $addresses)
            && array_column($result['messages'], 'bank') === [...array_fill(0, $bankCount, true), false, false]
            && $result['bank'] === array_fill(0, $bankCount, $expected), "$scenario changed bank recipients or frozen messages for shared addresses.");
        [$shop, $customer] = array_slice($result['messages'], $bankCount);
        expect(wooNoticeParity($shop, $customer, $expected['subject'], $expected['body'], false)
            && $shop['body'] === $masked && $customer['body'] === MAIL_AUTOMATIC_INTRO . "\r\n" . $masked
            && !str_contains($shop['body'] . $customer['body'], MAIL_EGN), "$scenario changed masked notifications for shared addresses.");
        expect(mailResults($result) === ['accepted' => $bankCount, 'failed' => 0, 'uncertain' => 0, 'merchant' => 'accepted', 'customer' => 'accepted']
            && $result['rendered']['first'] === $result['rendered']['replay'] && $result['counterNext'] === 43
            && count($result['nativeOrders']) === 1, "$scenario changed delivery outcomes or duplicated submission effects for shared addresses.");
    }
}
$invalidCustomer = mailCase('product-regular', ['post' => ['jet_email' => '"applicant"@example.invalid']]);
expect(array_column($invalidCustomer['messages'], 'address') === [MAIL_BANK, MAIL_SHOP]
    && mailResults($invalidCustomer)['customer'] === 'invalid_recipient', 'Invalid customer notice address affected primary or merchant delivery.');
$invalidShop = mailCase('product-regular', ['financial' => ['settings' => ['JET_EMAIL' => '', 'PS_SHOP_EMAIL' => 'broken']]]);
expect(!$invalidShop['messages'] && $invalidShop['response']['code'] === 'manual_registered'
    && mailResults($invalidShop) === ['merchant' => 'invalid_recipient', 'customer' => 'failed'],
    'An invalid merchant address or unavailable shop sender affected manual completion.');
$disabledSettings = ['financial' => ['settings' => ['PS_MAIL_METHOD' => '3']]];
expectNoEffects(mailCase('product-regular', $disabledSettings), 'Automatic delivery with mail disabled');
$disabledManual = mailCase('product-regular', ['financial' => ['settings' => ['PS_MAIL_METHOD' => 3, 'JET_EMAIL' => '']]]);
expect(!$disabledManual['messages'] && $disabledManual['response']['code'] === 'manual_registered'
    && mailResults($disabledManual) === ['merchant' => 'disabled', 'customer' => 'disabled'], 'Disabled mail appeared as accepted delivery.');
$heldManual = mailCase('product-regular', [
    'financial' => ['settings' => ['JET_EMAIL' => '']], 'fail' => ['wrong_total' => true],
], 'lifecycle-probe');
expect($heldManual['rendered']['first'] === $heldManual['rendered']['replay']
    && $heldManual['rendered']['first']['code'] === 'manual_registration_failed'
    && $heldManual['rendered']['first']['message'] === 'Регистрацията в магазина изисква проверка. Не е направен опит за изпращане до банката. Моля, свържете се с магазина.'
    && $heldManual['counterNext'] === 42 && !$heldManual['messages'], 'Held manual registration dispatched mail or reported success.');

$smtp = ['PS_MAIL_METHOD' => '2', 'PS_MAIL_SERVER' => 'smtp.example.invalid', 'PS_MAIL_SMTP_PORT' => '587',
    'PS_MAIL_SMTP_ENCRYPTION' => 'off', 'PS_MAIL_USER' => 'synthetic-user', 'PS_MAIL_PASSWD' => 'synthetic-password',
    'PS_MAIL_DKIM_ENABLE' => '1', 'PS_MAIL_DKIM_KEY' => 'synthetic-key', 'PS_MAIL_DKIM_DOMAIN' => 'example.invalid',
    'PS_MAIL_DKIM_SELECTOR' => 'fixture'];
$result = mailCase('product-regular', ['financial' => ['settings' => $smtp]]);
expect($result['smtpConfigured'] === ['host' => 'smtp.example.invalid', 'port' => 587, 'implicit' => false, 'auth' => true,
    'options' => ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]]
    && array_column($result['messages'], 'transport') === array_fill(0, 3, 'smtp')
    && array_column($result['messages'], 'signed') === [1, 2, 3] && $result['writes'] === ['JET_COUNT'], 'Configured SMTP, TLS validation or DKIM was bypassed.');

$tls = new JetTlsSmtpTransport('smtp.example.invalid', 587);
$tls->executeCommand("HELO localhost\r\n", [250]);
foreach (["AUTH LOGIN\r\n", "MAIL FROM:<merchant@example.invalid>\r\n", "DATA\r\n"] as $command) {
    try {
        $tls->executeCommand($command, [250]);
        throw new RuntimeException('TLS-off submission unexpectedly reached the SMTP stream.');
    } catch (\Symfony\Component\Mailer\Exception\TransportException $error) {
        expect(!in_array($command, $tls->commands, true), 'Protected SMTP command reached the unencrypted stream.');
    }
}
$tls->executeCommand("STARTTLS\r\n", [220]);
$tls->executeCommand("EHLO localhost\r\n", [250]);
expect($tls->executeCommand("AUTH LOGIN\r\n", [334]) === '334', 'SMTP authentication could not proceed after simulated STARTTLS.');
$tls->executeCommand("HELO localhost\r\n", [250]);
try {
    $tls->executeCommand("MAIL FROM:<merchant@example.invalid>\r\n", [250]);
    throw new RuntimeException('STARTTLS state leaked into a reconnected stream.');
} catch (\Symfony\Component\Mailer\Exception\TransportException $error) {
    expect(end($tls->commands) === "HELO localhost\r\n", 'New SMTP connection used stale TLS state.');
}
$implicit = new JetTlsSmtpTransport('smtp.example.invalid', 465);
expect($implicit->executeCommand("AUTH LOGIN\r\n", [334]) === '334', 'Implicit TLS blocked configured SMTP authentication.');

foreach ([
    [[MAIL_BANK => 'failed', MAIL_OTHER_BANK => 'failed'], 'bank_failed', [0, 2, 0]],
    [[MAIL_BANK => 'failed'], 'partial', [1, 1, 0]],
    [[MAIL_OTHER_BANK => 'failed'], 'partial', [1, 1, 0]],
    [[MAIL_BANK => 'uncertain'], 'uncertain', [1, 0, 1]],
    [[MAIL_OTHER_BANK => 'null'], 'uncertain', [1, 0, 1]],
    [[MAIL_OTHER_BANK => 'unknown_reply'], 'uncertain', [1, 0, 1]],
] as [$script, $outcome, $totals]) {
    $result = mailCase('cart-regular', [
        'financial' => ['settings' => ['JET_EMAIL' => MAIL_BANK . ',' . MAIL_OTHER_BANK]], 'mailScript' => $script,
    ], 'lifecycle-probe');
    expect(array_values(mailResults($result)) === $totals
        && $result['rendered']['first'] === $result['rendered']['replay'] && $result['rendered']['first']['code'] === $outcome
        && array_column($result['messages'], 'address') === [MAIL_BANK, MAIL_OTHER_BANK]
        && $result['attempts'][0]['state'] === 'delivery_held' && $result['counterNext'] === 43
        && $result['cookieCart'] === 81 && count($result['nativeOrders']) === 1,
        "$outcome was overwritten, retried, reported as success or cleaned up.");
}

foreach ([MAIL_SHOP, MAIL_APPLICANT] as $address) {
    $result = mailCase('cart-regular', ['mailScript' => [$address => 'failed']], 'lifecycle-probe');
    $audience = $address === MAIL_SHOP ? 'merchant' : 'customer';
    $other = $audience === 'merchant' ? 'customer' : 'merchant';
    expect(mailResults($result)[$audience] === 'failed' && mailResults($result)[$other] === 'accepted'
        && $result['rendered']['first'] === $result['rendered']['replay'] && $result['rendered']['first']['success'] === 'success'
        && count($result['messages']) === 3, 'A secondary failure prevented the other notice or reopened the application.');
}

$interrupted = mailCase('cart-regular', ['fail' => ['after_delivery' => true]], 'lifecycle-probe');
expect($interrupted['rendered']['first']['code'] === 'uncertain' && $interrupted['rendered']['replay']['code'] === 'uncertain'
    && count($interrupted['messages']) === 1,
    'Interrupted primary outcome recording sent another message.');
$noticesInterrupted = mailCase('cart-regular', ['fail' => ['after_notices' => true], 'clearFailure' => true], 'lifecycle-probe');
expect($noticesInterrupted['rendered']['first']['code'] === 'processing' && $noticesInterrupted['rendered']['replay']['success'] === 'success'
    && count($noticesInterrupted['messages']) === 3
    && mailResults($noticesInterrupted) === ['accepted' => 1, 'failed' => 0, 'uncertain' => 0] && $noticesInterrupted['cookieCart'] === null,
    'Interrupted notice recording repeated dispatch or prevented recovery.');
foreach (['order', 'wrong_total'] as $fault) {
    $result = mailCase('cart-regular', ['fail' => [$fault => true]]);
    expect(!$result['messages'] && !$result['writes'] && $result['counterNext'] === 42, 'Delivery began before successful order reconciliation.');
}

$bankBody = $fixture['cases']['product-regular']['body'];
foreach ([
    "Unexpected\r\n" . $bankBody,
    str_replace('Собствено име: ', 'ЕГН: ', $bankBody),
    str_replace("ЕГН: " . MAIL_EGN . ';', 'ЕГН: ' . MAIL_EGN, $bankBody),
    str_replace("Собствено име: Примерно;", "Собствено име: Примерно\nInjected;", $bankBody),
    str_replace(";\r\n\r\nДанни за стоката:", ";\r\nНеочакван ред\r\nДанни за стоката:", $bankBody),
] as $malformed) {
    expect(jet_submission_admin_body($malformed) === '' && JetBankMessage::masked($malformed) === null,
        'Malformed secondary content passed the masking guard.');
}
$residual = mailCase('product-regular', [
    'productNames' => [201 => 'Тестов модел ' . MAIL_EGN],
    'financial' => ['settings' => ['JET_EMAIL' => MAIL_SHOP . ', ' . MAIL_APPLICANT]],
]);
expect(array_column($residual['messages'], 'address') === [MAIL_SHOP, MAIL_APPLICANT]
    && array_column($residual['messages'], 'bank') === [true, true]
    && substr_count($residual['messages'][0]['body'], MAIL_EGN) === 2
    && $residual['messages'][1]['body'] === $residual['messages'][0]['body']
    && mailResults($residual)['merchant'] === 'withheld' && mailResults($residual)['customer'] === 'withheld',
    'Residual identifier was disclosed or the valid bank message was changed.');
$headerResidual = mailCase('cart-regular', ['financial' => ['settings' => ['JET_ID' => 'FIXTURE-' . MAIL_EGN]]]);
expect(count($headerResidual['messages']) === 1 && mailResults($headerResidual)['merchant'] === 'withheld'
    && mailResults($headerResidual)['customer'] === 'withheld', 'Identifier in the subject was disclosed.');
$guest = mailCase('product-regular', ['logged' => false, 'post' => ['jet_address' => 'Улица ' . MAIL_EGN]]);
expectNoEffects($guest, 'Identifier in a native address field');
$guestPhone = mailCase('product-regular', ['logged' => false, 'post' => ['jet_phone' => MAIL_EGN]]);
expect(count($guestPhone['messages']) === 1 && count($guestPhone['addresses']) === 1
    && $guestPhone['addresses'][0]['phone_mobile'] === '' && substr_count($guestPhone['messages'][0]['body'], MAIL_EGN) === 2,
    'Archival address handling stored the identifier or changed the approved bank phone row.');

foreach ([
    ['product-regular', ['productNames' => [201 => "Lamp\r\nТип стока: New"]]],
    ['cart-regular', ['categoryNames' => [31 => "Lamp\r\nOther"]]],
    ['checkout-card', ['attributeNames' => [701 => ["model\x1f", 'finish']]]],
    ['product-card', ['rawField' => '201', 'rawHex' => 'c328']],
    ['product-regular', ['post' => ['jet_name' => "Name\r\nLine"]]],
    ['cart-regular', ['post' => ['jet_lastname' => 'Last;Name']]],
    ['cart-card', ['post' => ['jet_name' => "Name\u{2028}Line"]]],
    ['product-card', ['rawField' => 'jet_name', 'rawHex' => 'c328']],
    ['checkout-regular', ['nativeCustomer' => ['firstname' => "Name\u{0085}Line"]]],
] as [$scenario, $unsafe]) {
    expectNoEffects(mailCase($scenario, $unsafe), "$scenario unsafe bank field");
}
$legacy = mailCase('product-regular', ['post' => ['jet_name' => '  Жан & Anne  '], 'productNames' => [201 => 'L’amp & Plus']]);
expect(str_contains($legacy['bank'][0]['body'], "Собствено име: Жан &#38 Anne;\r\n")
    && str_contains($legacy['bank'][0]['body'], "Марка: (201) L’amp & Plus - Синьо, Матов;\r\n"), 'Valid legacy escaping or catalog bytes changed.');

echo "PASS synthetic MIME and envelopes, recipient routing, automatic and manual parity, durable outcomes, TLS guard and bank field integrity.\n";
