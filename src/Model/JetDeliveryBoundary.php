<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Configuration;
use DomainException;
use Symfony\Component\Mime\Address;
use Throwable;

class JetDeliveryBoundary
{
    public const MANUAL_MESSAGE = 'Вашата заявка е регистрирана в магазина за ръчна обработка. Не е изпратена до банката и не означава одобрение на кредит.';
    public const MANUAL_HELD_MESSAGE = 'Регистрацията в магазина изисква проверка. Не е направен опит за изпращане до банката. Моля, свържете се с магазина.';
    public const HELD_MESSAGE = 'Заявката вече е приета за обработка, но резултатът още не е потвърден. Моля, свържете се с магазина за проверка, преди да правите нова заявка.';
    private const CUSTOMER_MESSAGE = 'Вашата заявка за кредитно финансиране чрез ПБ Лични Финанси беше подадена успешно за обработка.';

    private ?JetMailTransport $transport = null;

    public function routing(int $shop, $customerEmail): array
    {
        $settings = Configuration::getMultiple([
            'JET_EMAIL', 'JET_ID', 'PS_SHOP_EMAIL', 'PS_MAIL_METHOD', 'PS_MAIL_SERVER', 'PS_MAIL_SMTP_PORT',
            'PS_MAIL_SMTP_ENCRYPTION', 'PS_MAIL_USER', 'PS_MAIL_PASSWD', 'PS_MAIL_DKIM_ENABLE', 'PS_MAIL_DKIM_KEY',
            'PS_MAIL_DKIM_DOMAIN', 'PS_MAIL_DKIM_SELECTOR',
        ], null, null, $shop);
        $bank = self::bankRecipients($settings['JET_EMAIL']);
        $merchant = self::singleEmail($settings['PS_SHOP_EMAIL']);
        $customer = self::singleEmail($customerEmail);
        $merchantId = $settings['JET_ID'] === false ? '' : $settings['JET_ID'];
        if (!JetBankMessage::validText($merchantId) || ($bank && $merchantId === '')) {
            throw new DomainException('financing_delivery_unavailable');
        }
        $this->transport = new JetMailTransport($settings, $merchantId);

        return ['bank' => $bank, 'merchant' => $merchant, 'customer' => $customer, 'merchant_id' => $merchantId];
    }

    private static function bankRecipients($configured): array
    {
        if (!is_string($configured) || preg_match('/[\r\n]/', $configured)) {
            throw new DomainException('invalid_bank_configuration');
        }
        if (trim($configured, " \t") === '') {
            return [];
        }
        $recipients = [];
        foreach (explode(',', $configured) as $candidate) {
            $email = self::singleEmail($candidate);
            if ($email === '') {
                throw new DomainException('invalid_bank_configuration');
            }
            $recipients[strtolower($email)] ??= $email;
        }

        return array_values($recipients);
    }

    private static function singleEmail($email): string
    {
        if (!is_string($email) || preg_match('/[\x00-\x1f\x7f,;]/', $email)) {
            return '';
        }
        $email = trim($email);
        // WordPress is_email's ASCII mailbox and domain syntax, plus a native envelope check.
        if (strlen($email) < 6 || !preg_match(
            "/\\A[a-z0-9!#\$%&'*+\\/=?^_`{|}~.\\-]+@[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+\\z/i",
            $email
        )) {
            return '';
        }
        try {
            new Address($email);

            return $email;
        } catch (Throwable $error) {
            return '';
        }
    }

    public function available(): bool
    {
        return $this->transport?->available() ?? false;
    }

    public function deliver(array $recipients, #[\SensitiveParameter] string $subject, #[\SensitiveParameter] string $body): array
    {
        $counts = ['accepted' => 0, 'failed' => 0, 'uncertain' => 0];
        foreach ($recipients as $recipient) {
            $status = $this->transport->send($recipient, $subject, $body);
            ++$counts[$status === 'disabled' ? 'failed' : $status];
        }
        $outcome = match (true) {
            $counts['uncertain'] > 0 => 'uncertain',
            $counts['accepted'] === 0 => 'bank_failed',
            $counts['failed'] > 0 => 'partial',
            default => 'bank_accepted',
        };

        return [$outcome, $counts];
    }

    public function notify(string $outcome, array $routing, #[\SensitiveParameter] string $subject, #[\SensitiveParameter] string $body): array
    {
        $masked = JetBankMessage::masked($body);
        $manual = $outcome === 'manual_registered';
        $results = [];
        foreach (['merchant', 'customer'] as $audience) {
            $recipient = $routing[$audience];
            if ($recipient === '') {
                $results[$audience] = 'invalid_recipient';
                continue;
            }
            if ($masked === null || str_contains($subject, $masked[1]) || str_contains($recipient, $masked[1])) {
                $results[$audience] = 'withheld';
                continue;
            }
            $notice = $masked[0];
            if ($audience === 'customer') {
                $notice = ($manual ? self::MANUAL_MESSAGE : self::CUSTOMER_MESSAGE) . "\r\n" . $notice;
            } elseif ($manual) {
                $notice = self::MANUAL_MESSAGE . "\r\n\r\n" . $notice;
            }
            try {
                $results[$audience] = $this->transport->send($recipient, $subject, $notice, $masked[1]);
            } catch (Throwable $error) {
                $results[$audience] = 'uncertain';
            }
        }

        return $results;
    }
}
