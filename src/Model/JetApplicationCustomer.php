<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Address;
use ConditionsToApproveFinder;
use DomainException;
use Validate;

final class JetApplicationCustomer
{
    public const REQUIRED = 'Полето е задължително.';
    public const INVALID_ADDRESS = 'Адресът може да съдържа букви, цифри, интервали и стандартни знаци. Не използвайте символи като <, >, =, +, @, {, }, _, $, %, !, ?.';

    public static function standalone($context, array $request): string
    {
        self::consents($request, 'jet_', ['uslovia', 'uslovia1', 'uslovia2']);
        $egn = self::egn($request['jet_egn'] ?? null);
        self::validateContact($request['jet_name'] ?? null, $request['jet_lastname'] ?? null, $request['jet_email'] ?? null);
        $phone = $request['jet_phone'] ?? '';
        if (!is_string($phone) || !preg_match('/\A[+0-9]{10,32}\z/', $phone) || !preg_match('/[0-9]/', $phone)) {
            throw new DomainException('invalid_customer_data');
        }
        if (($request['jet_lname'] ?? '') !== '') {
            throw new DomainException('invalid_request_field');
        }
        $street = trim((string) ($request['jet_address'] ?? ''));
        $ownedAddress = self::ownedAddress($context);
        if ($street === '' && $ownedAddress === null) {
            throw new DomainException('missing_application_address');
        }
        if ($street !== '' && !self::validStreet($street)) {
            throw new DomainException('invalid_application_address');
        }
        if ($ownedAddress === null) {
            foreach ([$request['jet_name'], $request['jet_lastname'], $request['jet_email'], $street] as $contactField) {
                if (str_contains($contactField, $egn)) {
                    throw new DomainException('invalid_customer_data');
                }
            }
        }

        return $egn;
    }

    public static function checkout($context, array $request, bool $card): array
    {
        $prefix = $card ? 'jet_card_' : 'jet_';
        self::consents($request, $prefix, ['uslovia', 'uslovia1']);
        $native = $request['conditions_to_approve'] ?? [];
        if (!is_array($native) || count($native) > 64) {
            throw new DomainException('missing_financing_consent');
        }
        $finder = new ConditionsToApproveFinder($context, $context->getTranslator());
        self::consents($native, '', array_keys($finder->getConditionsToApproveForTemplate()));
        $customer = $context->customer;
        self::validateContact($customer->firstname, $customer->lastname, $customer->email);
        $cart = $context->cart;
        $owner = (int) $customer->id;
        $invoice = self::loadOwnedAddress((int) $cart->id_address_invoice, $owner);
        if ($invoice === null) {
            throw new DomainException('invalid_customer_data');
        }
        $phone = self::addressPhone($invoice);
        if ($phone === '' && (int) $cart->id_address_delivery !== (int) $invoice->id) {
            $delivery = self::loadOwnedAddress((int) $cart->id_address_delivery, $owner);
            if ($delivery !== null) {
                $phone = self::addressPhone($delivery);
            }
        }

        return ['egn' => self::egn($request[$prefix . 'egn'] ?? null), 'phone' => $phone];
    }

    private static function addressPhone(Address $address): string
    {
        foreach ([$address->phone, $address->phone_mobile] as $value) {
            $phone = (string) $value;
            if ($phone !== '') {
                if (strlen($phone) > 32 || !Validate::isPhoneNumber($phone)) {
                    throw new DomainException('invalid_customer_data');
                }

                return $phone;
            }
        }

        return '';
    }

    public static function ownedAddress($context): ?Address
    {
        $customer = $context->customer ?? null;
        if (!$customer || !$customer->isLogged()) {
            return null;
        }
        $ids = [(int) ($context->cart->id_address_delivery ?? 0), (int) ($context->cart->id_address_invoice ?? 0)];
        foreach ($customer->getAddresses((int) $context->language->id) as $address) {
            $ids[] = (int) ($address['id_address'] ?? 0);
        }
        foreach (array_unique($ids) as $id) {
            $address = self::loadOwnedAddress($id, (int) $customer->id);
            if ($address !== null && self::validStreet((string) $address->address1)) {
                return $address;
            }
        }

        return null;
    }

    public static function loadOwnedAddress(int $id, int $customerId): ?Address
    {
        if ($id <= 0 || $customerId <= 0) {
            return null;
        }
        $address = new Address($id);

        return Validate::isLoadedObject($address) && (int) $address->id_customer === $customerId
            && Address::isValid($id) && Address::isCountryActiveById($id) ? $address : null;
    }

    public static function message(string $code): ?string
    {
        return match ($code) {
            'missing_application_address' => self::REQUIRED,
            'invalid_application_address' => self::INVALID_ADDRESS,
            default => null,
        };
    }

    private static function consents(array $request, string $prefix, array $fields): void
    {
        foreach ($fields as $field) {
            if (!in_array($request[$prefix . $field] ?? null, [1, '1'], true)) {
                throw new DomainException('missing_financing_consent');
            }
        }
    }

    private static function validateContact($firstName, $lastName, $email): void
    {
        foreach ([$firstName, $lastName] as $name) {
            if (!is_string($name) || !self::fits(trim($name), 255) || preg_match('/[\x00-\x1f\x7f]/', $name)
                || !Validate::isName(trim($name))) {
                throw new DomainException('invalid_customer_data');
            }
        }
        if (!is_string($email) || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('invalid_customer_data');
        }
    }

    private static function egn($value): string
    {
        if (!is_string($value) || !preg_match('/\A[0-9]{10}\z/', $value)) {
            throw new DomainException('missing_financing_identity');
        }

        return $value;
    }

    private static function validStreet(string $address): bool
    {
        return trim($address) !== '' && self::fits($address, 128) && !preg_match('/[\x00-\x1f\x7f]/', $address)
            && Validate::isAddress($address);
    }

    private static function fits(string $value, int $characters): bool
    {
        return preg_match('/\A.{1,' . $characters . '}\z/us', $value) === 1;
    }
}
