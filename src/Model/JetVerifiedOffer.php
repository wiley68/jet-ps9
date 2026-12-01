<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Cart;
use Creditjet;
use Db;
use DomainException;

final class JetVerifiedOffer
{
    private const TTL = 1800;

    public static function productSelection(array $request): array
    {
        $combination = $request['jet_product_attribute_id'] ?? '0';

        $selection = [
            JetFinancialRules::positiveInteger($request['jet_product_id'] ?? null),
            in_array($combination, [0, '0'], true) ? 0 : JetFinancialRules::positiveInteger($combination),
            JetFinancialRules::positiveInteger($request['jet_quantity'] ?? null),
        ];
        if (max($selection) > 2147483647) {
            throw new DomainException('invalid_application_product');
        }

        return $selection;
    }

    public static function productDigest($context, array $selection, array $pricing): string
    {
        $taxAddressType = (string) \Configuration::get('PS_TAX_ADDRESS_TYPE');
        return hash('sha256', self::encode([
            'line' => $selection,
            'amount' => JetFinancialRules::format($pricing['amount']),
            'unit' => sprintf('%.12F', $pricing['unit']),
            'unit_net' => sprintf('%.12F', $pricing['unit_net']),
            'tax_address' => self::addressDigest((int) ($context->cart->{$taxAddressType} ?? 0)),
            'country' => (int) ($context->country->id ?? 0),
        ]));
    }

    public static function issue($context, string $flow, bool $card, string $source, array $calculation, $attempt, ?int $now = null): array
    {
        $now ??= time();
        $attempt ??= bin2hex(random_bytes(16));
        self::assertAttempt($attempt);
        $payload = self::identity($context, $flow, $card, $attempt) + [
            'issued' => $now,
            'expires' => $now + self::TTL,
            'source' => JetRequestIntegrity::mac('source', $source),
            'calculation' => self::calculation($calculation),
        ];
        $encoded = rtrim(strtr(base64_encode(self::encode($payload)), '+/', '-_'), '=');

        return [
            'jet_offer' => $encoded . '.' . JetRequestIntegrity::mac('offer', $encoded),
            'jet_submission_id' => $attempt,
            'jet_expires' => $payload['expires'],
        ];
    }

    public static function verify($context, string $flow, bool $card, array $request, string $source, array $calculation, ?int $now = null): void
    {
        $offer = self::readIdentity($context, $flow, $card, $request);
        $quoted = self::calculation($calculation);
        self::verifyClaimSource($offer, $source, $now);
        self::verifySubmittedCalculation($flow, $card, $request, $quoted);
        if (($offer['calculation'] ?? null) !== $quoted) {
            throw new DomainException('stale_offer');
        }
    }

    public static function verifyClaimSource(array $offer, string $source, ?int $now = null): void
    {
        $now ??= time();
        if (!is_int($offer['issued'] ?? null) || !is_int($offer['expires'] ?? null)
            || $offer['issued'] > $now || $offer['expires'] <= $now || $offer['expires'] - $offer['issued'] !== self::TTL
            || !is_string($offer['source'] ?? null) || !hash_equals(JetRequestIntegrity::mac('source', $source), $offer['source'])) {
            throw new DomainException('stale_offer');
        }
    }

    public static function guestCartProof(array $offer, string $basketSource, array $expected, array $bankLines): string
    {
        return JetRequestIntegrity::mac('guest-cart-recovery', self::encode([$offer, $basketSource, $expected, $bankLines]));
    }

    public static function verifyGuestCart(array $offer, #[\SensitiveParameter] array $request, string $source, array $expected, array $recovery): array
    {
        self::verifyClaimSource($offer, $source);
        $basketSource = $request['jet_source'] ?? null;
        if (!is_string($basketSource) || !is_array($recovery['lines'] ?? null) || !is_string($recovery['proof'] ?? null)
            || !hash_equals($recovery['proof'], self::guestCartProof($offer, $basketSource, $expected, $recovery['lines']))) {
            throw new DomainException('stale_offer');
        }
        $quoted = $offer['calculation'];
        self::verifySubmittedCalculation('cart', (bool) $offer['card'], $request, $quoted);

        return $quoted;
    }

    private static function verifySubmittedCalculation(string $flow, bool $card, #[\SensitiveParameter] array $request, array $quoted): void
    {
        $prefix = $flow === 'checkout' && $card ? 'jet_card_' : 'jet_';
        $suffix = $flow === 'checkout' ? '_input' : '';
        foreach ($quoted as $key => $value) {
            $name = $prefix . substr($key, 4) . $suffix;
            $submitted = $request[$name] ?? null;
            if (in_array($key, ['jet_vnoski', 'jet_parva', 'jet_priceall', 'jet_vnoska'], true) || array_key_exists($name, $request)) {
                $normalized = $key === 'jet_vnoski' ? (string) JetFinancialRules::positiveInteger($submitted)
                    : JetFinancialRules::format(JetFinancialRules::money($submitted));
                if ($normalized !== $value) {
                    throw new DomainException('stale_financial_values');
                }
            }
        }
    }

    /** Authenticate a recorded outcome even when the offer has expired or its active cart is gone. */
    public static function readIdentity($context, string $flow, bool $card, array $request): array
    {
        $prefix = $flow === 'checkout' && $card ? 'jet_card_' : 'jet_';
        $token = $request[$prefix . 'offer'] ?? null;
        if (!is_string($token) || strlen($token) > 8192 || !preg_match('/\A([A-Za-z0-9_-]+)\.([a-f0-9]{64})\z/', $token, $parts)
            || !hash_equals(JetRequestIntegrity::mac('offer', $parts[1]), $parts[2])) {
            throw new DomainException('invalid_offer');
        }
        $attempt = $request[$prefix . 'submission_id'] ?? null;
        self::assertAttempt($attempt);
        $raw = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $offer = $raw === false ? null : json_decode($raw, true, 16);
        if (!is_array($offer)) {
            throw new DomainException('invalid_offer');
        }
        $expected = self::identity($context, $flow, $card, $attempt);
        if (array_intersect_key($offer, $expected) !== $expected) {
            throw new DomainException('stale_offer');
        }

        return $offer;
    }

    public static function cartSource($context, Cart $cart, JetBasketEligibility $basket, ?array $addresses = null): string
    {
        $addresses ??= self::cartAddresses($cart);
        return hash('sha256', self::encode([
            'basket' => $basket->fingerprint(),
            'native_customer' => (int) $cart->id_customer,
            'delivery' => $addresses['delivery'][1],
            'invoice' => $addresses['invoice'][1],
            'tax_address_type' => $addresses['tax_address_type'],
            'country' => (int) ($context->country->id ?? 0),
        ]));
    }

    public static function cartAddresses(Cart $cart): array
    {
        return [
            'invoice' => [(int) $cart->id_address_invoice, self::addressDigest((int) $cart->id_address_invoice)],
            'delivery' => [(int) $cart->id_address_delivery, self::addressDigest((int) $cart->id_address_delivery)],
            'tax_address_type' => (string) \Configuration::get('PS_TAX_ADDRESS_TYPE'),
        ];
    }

    private static function addressDigest(int $id): string
    {
        $address = $id > 0 ? Db::getInstance()->getRow(
            'SELECT `id_country`, `id_state`, `vat_number`, `postcode` FROM `' . _DB_PREFIX_ . 'address` WHERE `id_address` = ' . $id,
            false
        ) : [];

        return JetRequestIntegrity::mac('address', self::encode([
            $id,
            (int) ($address['id_country'] ?? 0),
            (int) ($address['id_state'] ?? 0),
            (string) ($address['postcode'] ?? ''),
            (string) ($address['vat_number'] ?? ''),
        ]));
    }

    public static function basketCalculation(JetBasketEligibility $basket, bool $card, $term, $initial): array
    {
        $scheme = $basket->check($card, $term, $initial);

        return JetBasketEligibility::calculation($scheme) + ['jet_rate' => (float) $scheme['percent']];
    }

    private static function calculation(array $calculation): array
    {
        $rate = $calculation['jet_rate'];
        $calculation = JetBasketEligibility::formatCalculation($calculation);
        $calculation['jet_rate'] = sprintf('%.12F', $rate);
        ksort($calculation);

        return $calculation;
    }

    private static function identity($context, string $flow, bool $card, string $attempt): array
    {
        return [
            'version' => 1,
            'currency' => 'EUR',
            'shop' => (int) $context->shop->id,
            'context' => $flow,
            'card' => $card,
            'binding' => JetRequestIntegrity::binding($context),
            'submission_id' => $attempt,
        ];
    }

    private static function assertAttempt($attempt): void
    {
        if (!is_string($attempt) || !preg_match('/\A[a-f0-9]{16,64}\z/', $attempt)) {
            throw new DomainException('invalid_submission_id');
        }
    }

    private static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }
}
