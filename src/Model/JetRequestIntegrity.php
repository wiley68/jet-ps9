<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use DomainException;

final class JetRequestIntegrity
{
    public static function issue($context, string $action): string
    {
        $session = $context->cookie->jet_offer_session ?? null;
        if (!self::validSession($session)) {
            $context->cookie->jet_offer_session = bin2hex(random_bytes(32));
        }

        return self::token($context, $action);
    }

    public static function accept($context, string $action): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new DomainException('invalid_request_method');
        }
        $token = $_POST['jet_token'] ?? null;
        if (!is_string($token) || strlen($token) !== 64 || !hash_equals(self::token($context, $action), $token)) {
            throw new DomainException('invalid_request_token');
        }

        foreach ($_POST as $field => $value) {
            if (!str_starts_with((string) $field, 'jet_')) {
                continue;
            }
            $limit = match ($field) {
                'jet_offer', 'jet_card_offer' => 8192,
                'jet_name', 'jet_lastname', 'jet_address' => 1020,
                'jet_email' => 254,
                default => 128,
            };
            if ((!is_string($value) && !is_int($value)) || strlen((string) $value) > $limit) {
                throw new DomainException('invalid_request_field');
            }
        }

        return $_POST;
    }

    public static function binding($context): string
    {
        $session = $context->cookie->jet_offer_session ?? null;
        if (!self::validSession($session)) {
            throw new DomainException('offer_session_required');
        }
        $customer = $context->customer ?? null;
        $customerId = $customer && $customer->isLogged(true) ? (int) $customer->id : 0;

        return self::mac('session', $session . ':' . $customerId);
    }

    public static function mac(string $purpose, #[\SensitiveParameter] string $value): string
    {
        // Derive separate module keys from the native installation secret. No key is written on requests.
        $key = hash_hkdf('sha256', _COOKIE_KEY_, 32, 'creditjet/v1/' . $purpose);

        return hash_hmac('sha256', $value, $key);
    }

    private static function token($context, string $action): string
    {
        $shop = (int) ($context->shop->id ?? 0);

        return self::mac('request', $shop . ':' . $action . ':' . self::binding($context));
    }

    private static function validSession($value): bool
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/', $value) === 1;
    }
}
