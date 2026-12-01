<?php

declare(strict_types=1);

function runCurrencyCase(string $scenario, array $case, string $operation, array $input = []): array
{
    $process = proc_open(
        [PHP_BINARY, '-n', '-d', 'disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,socket_create',
            '-d', 'display_errors=stderr', '-d', 'error_reporting=-1',
            __DIR__ . '/capture-bank-mail.php', $scenario, '--currency-test',
            json_encode($input + $case + ['operation' => $operation], JSON_THROW_ON_ERROR)],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes
    );
    if ($process === false) {
        throw new RuntimeException('Could not start the currency test worker.');
    }

    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $diagnostics = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $diagnostics !== '') {
        throw new RuntimeException("$scenario $operation worker failed. $diagnostics");
    }

    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectNoEffects(array $result, string $label): void
{
    foreach (['bank', 'recipients', 'messages', 'writes', 'orders', 'customers', 'addresses', 'cartEffects', 'inserts',
        'attempts', 'deliveryAttempts', 'secondary', 'nativeMail', 'counters'] as $effect) {
        expect($result[$effect] === [], "$label had unexpected $effect.");
    }
    expect($result['cookieCart'] === 81, "$label changed the active cart cookie.");
}
