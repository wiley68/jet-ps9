<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function captureBankMail(string $scenario): array
{
    $process = proc_open(
        [PHP_BINARY, '-n', '-d', 'disable_functions=mail', '-d', 'display_errors=stderr',
            '-d', 'error_reporting=-1', __DIR__ . '/capture-bank-mail.php', $scenario],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes
    );
    if ($process === false) {
        throw new RuntimeException("Could not start capture for $scenario.");
    }

    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $diagnostics = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || $diagnostics !== '') {
        throw new RuntimeException("Capture failed for $scenario (exit $status). $diagnostics");
    }

    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

try {
    $fixture = json_decode(
        file_get_contents(__DIR__ . '/fixtures/ps9-bank-protocol-v2.0.2.json'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    $scenarios = ['product-regular', 'product-card', 'cart-regular', 'cart-card', 'checkout-regular', 'checkout-card'];
    if ($fixture['baseline_commit'] !== 'c063ddee3aff9023a4e62d6b3cf52e8cfd585f70'
        || array_keys($fixture['cases']) !== $scenarios) {
        throw new RuntimeException('The fixture must describe the pinned PS9 baseline and all six scenarios.');
    }

    foreach ($scenarios as $scenario) {
        $actual = captureBankMail($scenario);
        foreach (['subject', 'body'] as $field) {
            $expected = $fixture['cases'][$scenario][$field];
            if ($actual[$field] !== $expected) {
                throw new RuntimeException(sprintf(
                    '%s: %s bytes differ (expected SHA-256 %s, actual SHA-256 %s).',
                    $scenario,
                    $field,
                    hash('sha256', $expected),
                    hash('sha256', $actual[$field])
                ));
            }
        }
        echo "PASS $scenario (subject and body bytes)\n";
    }
    echo "PASS all six PS9 bank protocol scenarios.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
