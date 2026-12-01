<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use DomainException;
use PrestaShopLogger;
use Throwable;
use WeakMap;

final class JetSubmissionLog
{
    private static ?WeakMap $logged = null;

    private const FAILURE_CODES = [
        'invalid_bank_configuration', 'invalid_offer', 'invalid_submission_id', 'stale_offer', 'stale_financial_values',
        'invalid_financial_source', 'invalid_financial_amount', 'financing_cart_privacy',
        'financing_delivery_unavailable', 'financing_confirmation_hook_unavailable', 'financing_order_state_unavailable',
        'financing_product_unavailable', 'financing_carrier_unavailable', 'financing_split_order_unavailable',
        'financing_guest_failed', 'financing_address_failed', 'financing_archival_address_unavailable',
        'financing_cart_failed', 'financing_cart_changed', 'financing_cart_restore_failed',
        'financing_order_failed', 'financing_order_unreconciled', 'non_eur_order_currency',
        'financing_cleanup_unconfirmed', 'counter_storage_error', 'submission_storage_error',
    ];

    public static function rejected($context, string $flow, Throwable $error): void
    {
        if (isset(self::$logged[$error])) {
            return;
        }
        $code = self::failureCode($error);
        if ($code !== null) {
            self::event(['flow' => $flow, 'shop_id' => $context->shop->id ?? 0, 'cart_id' => $context->cart->id ?? 0],
                $code, 'submission', $error instanceof JetSubmissionFailure ? $error->condition : null);
        }
    }

    public static function observed(array $record, Throwable $error, string $code, string $stage): void
    {
        self::$logged ??= new WeakMap();
        self::$logged[$error] = true;
        self::event($record, $code, $stage);
    }

    public static function held(array $record, Throwable $error, string $outcome): void
    {
        $stage = match ($record['state']) {
            'claimed', 'customer_creating', 'customer_ready' => 'customer_preparation',
            'address_creating', 'address_ready' => 'address_preparation',
            'cart_creating', 'cart_created', 'populating_cart', 'associating_cart' => 'cart_preparation',
            'prepared' => 'prepared_cart_check',
            'ordering' => 'native_order_creation',
            'order_created', 'reconciled', 'reserved' => 'order_reconciliation',
            default => 'submission',
        };
        $cause = self::failureCode($error);
        $condition = $error instanceof JetSubmissionFailure ? $error->condition : $cause;
        if ($condition === $outcome) {
            $condition = null;
        }
        self::event($record, $outcome, $stage, $condition);
    }

    /** Codes, stages and details must come from the module. Never pass request or exception text. */
    public static function event(array $record, string $code, string $stage, ?string $detail = null): void
    {
        $flow = $record['flow'];
        if (!in_array($flow, ['product', 'cart', 'checkout'], true)) {
            return;
        }
        $cart = (int) $record['cart_id'];
        $message = sprintf('[JET] %s flow=%s shop=%d cart=%d stage=%s', $code, $flow, (int) $record['shop_id'], $cart, $stage);
        if ($detail !== null) {
            $message .= ' detail=' . $detail;
        }
        try {
            // PrestaShop 9 skips log-alert email for this native object type.
            PrestaShopLogger::addLog($message, 3, null, 'MailerMessage', $cart ?: null);
        } catch (Throwable) {
            // A logging failure must never affect application processing or delivery.
        }
    }

    private static function failureCode(Throwable $error): ?string
    {
        if (!$error instanceof DomainException) {
            return 'submission_storage_error';
        }
        $code = $error->getMessage();

        return in_array($code, self::FAILURE_CODES, true) ? $code : null;
    }
}
