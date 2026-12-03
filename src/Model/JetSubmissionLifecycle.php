<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Cart;
use Configuration;
use Creditjet;
use Customer;
use DomainException;
use Order;
use Throwable;
use Validate;

final class JetSubmissionLifecycle
{
    private const PREPARATION = ['claimed', 'customer_ready', 'address_creating', 'address_ready', 'cart_created', 'populating_cart'];
    private const CREATED_ORDER = ['order_created', 'reconciled', 'reserved'];
    private const VERIFIED_ORDER = ['prepared', ...self::CREATED_ORDER];
    private const ORDER_CONTACT = ['jet_name' => true, 'jet_lastname' => true, 'jet_email' => true, 'jet_phone' => true, 'jet_address' => true];

    private JetNativeOrder $native;

    public function __construct(private Creditjet $module, private JetSubmissionStore $store, private JetDeliveryBoundary $delivery)
    {
        $this->native = new JetNativeOrder($module);
    }

    public function replay($context, string $flow, #[\SensitiveParameter] array $request): ?array
    {
        if (!in_array($request['jet_card'] ?? null, [0, 1, '0', '1'], true)) {
            return null;
        }
        try {
            $offer = JetVerifiedOffer::readIdentity($context, $flow, (bool) $request['jet_card'], $request);
        } catch (DomainException $error) {
            return null;
        }
        $key = $this->key($offer);
        $record = $this->store->find($key);
        if ($record === null) {
            return null;
        }
        if (!$this->matchesClaim($record, $offer)) {
            return $this->result(['state' => 'cart_claimed']);
        }
        if (!JetAdminShopScope::allows((int) $context->shop->id)) {
            // Return the authenticated outcome without resuming order or delivery processing.
            return $this->result($record);
        }
        if (in_array($record['state'], self::PREPARATION, true)) {
            return null;
        }
        if ($flow === 'cart' && !$context->customer->isLogged(true) && in_array($record['state'], self::CREATED_ORDER, true)) {
            if (($offer['expires'] ?? 0) <= time()) {
                return $this->result($record);
            }

            return $this->result($this->store->exclusive($key, fn (): array => $this->resumeGuestCart($context, $offer, $request, $key)));
        }
        if (in_array($record['state'], self::VERIFIED_ORDER, true) && ($offer['expires'] ?? 0) > time()
            && ($flow === 'product' || (int) ($context->cart->id ?? 0) === (int) $record['cart_id'])) {
            // Resume through the full request, eligibility and source checks in the controller.
            return null;
        }
        if (in_array($record['state'], ['notifying', 'finalizing'], true)) {
            try {
                $record = $this->store->exclusive($key, function () use ($key, $context): array {
                    $row = $this->store->find($key);
                    if ($row['state'] === 'notifying') {
                        // The primary outcome is durable. A notice may have left the process.
                        $row = $this->store->transition($row, 'finalizing');
                    }

                    return $row['state'] === 'finalizing' ? $this->complete($context, $row) : $row;
                });
            } catch (Throwable $error) {
                JetSubmissionLog::event($record, 'submission_storage_error', 'completion_replay');
                $record = ['state' => 'processing'];
            }
        }

        return $this->result($record);
    }

    private function resumeGuestCart($context, array $offer, #[\SensitiveParameter] array $request, string $key): array
    {
        $record = $this->store->find($key);
        if ($record === null || !$this->matchesClaim($record, $offer)) {
            return ['state' => 'cart_claimed'];
        }
        if (!in_array($record['state'], self::CREATED_ORDER, true) || $offer['expires'] <= time()) {
            return $record;
        }
        if ((int) Configuration::get('JET_CART_SHOW') === 0 || (int) Configuration::get('JET_STATUS_IN') !== 1
            || ($offer['card'] && (int) Configuration::get('JET_CARD_IN') !== 1)) {
            throw new DomainException('financing_unavailable');
        }
        $currency = Creditjet::getEurCurrencyId($context);
        if ($currency === null) {
            throw new DomainException('non_eur_currency');
        }
        $expected = json_decode($record['snapshot'], true, 16, JSON_THROW_ON_ERROR);
        $recovery = $expected['guest_recovery'] ?? [];
        unset($expected['guest_recovery']);
        $quote = JetVerifiedOffer::verifyGuestCart($offer, $request, $record['source'], $expected, $recovery);
        $egn = JetApplicationCustomer::standalone($context, $request);
        $routing = $this->delivery->routing((int) $context->shop->id, $request['jet_email']);
        $body = JetBankMessage::body($context, 'cart', [
            $request['jet_name'], $request['jet_lastname'], $egn, $request['jet_phone'], $request['jet_email'],
        ], $recovery['lines'], (float) $quote['jet_priceall'], [
            'jet_parva' => (float) $quote['jet_parva'], 'jet_vnoska' => (float) $quote['jet_vnoska'], 'jet_vnoski' => $quote['jet_vnoski'],
        ], $offer['card']);
        if (!hash_equals($record['body_proof'], JetRequestIntegrity::mac('application-body', $body))
            || !hash_equals($record['delivery_plan'], JetRequestIntegrity::mac('delivery-plan', json_encode($routing, JSON_THROW_ON_ERROR)))) {
            throw new DomainException('stale_offer');
        }
        $state = $this->orderState($routing);
        try {
            $cart = $this->native->reload(new Cart((int) $record['cart_id']));
            $customer = new Customer((int) $record['customer_id']);
            if ((int) $record['cart_scope'] !== (int) $cart->id || !Validate::isLoadedObject($customer)
                || !(bool) $customer->is_guest || (int) $customer->id_shop !== (int) $record['shop_id']
                || (int) $cart->id_guest <= 0 || (int) $cart->id_guest !== (int) ($context->cookie->id_guest ?? 0)
                || (int) $cart->id_customer !== (int) $customer->id || $cart->secure_key !== $customer->secure_key
                || (int) $cart->id_address_invoice !== (int) $record['address_id']
                || (int) $cart->id_address_delivery !== (int) $record['address_id']
                || !JetApplicationCustomer::loadOwnedAddress((int) $record['address_id'], (int) $customer->id)
                || !$this->canResumeDelivery($record, $routing)) {
                throw new JetSubmissionFailure('financing_order_unreconciled', 'guest_cart_recovery');
            }
            $record = $this->reconcileOrder($context, $record, $cart, $customer, $expected, $currency, $state, $egn);
        } catch (Throwable $error) {
            return $this->holdBeforeDelivery($key, $error, $routing['bank'] === []);
        }

        return $this->finish($context, $record, $routing, $body, $offer);
    }

    private function canResumeDelivery(array $record, array $routing): bool
    {
        if ($record['delivery'] !== null) {
            return false;
        }
        if ($record['state'] === 'reserved') {
            return $routing['bank'] && (int) $record['bank_number'] > 0
                && $record['merchant_scope'] === hash('sha256', $routing['merchant_id']);
        }

        return $record['bank_number'] === null && $record['merchant_scope'] === null;
    }

    private function orderState(array $routing): int
    {
        if ($routing['bank'] && !$this->delivery->available()) {
            throw new DomainException('financing_delivery_unavailable');
        }
        if (!$this->module->isRegisteredInHook('actionEmailSendBefore')) {
            throw new DomainException('financing_confirmation_hook_unavailable');
        }

        return JetOrderState::requireUnpaid();
    }

    private function reconcileOrder($context, array $record, Cart $cart, Customer $customer, array $expected,
        int $currency, int $state, #[\SensitiveParameter] string $egn): array
    {
        $cart = $this->native->reload($cart);
        $this->native->assertPrivateCartText($cart, $egn);
        if (Creditjet::getEurCartCurrencyId($context, $cart) !== $currency
            || (int) $cart->id !== (int) $record['cart_id'] || (int) $cart->id_customer !== (int) $record['customer_id']) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'prepared_cart_identity_or_currency');
        }
        if (!$this->matchesPreparedCart($cart, $context, $customer, $expected)) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'prepared_cart_snapshot_changed');
        }
        $orderIds = $this->native->reconcile($cart, $state, $record['order_reference'], $expected);
        if ($record['state'] === 'order_created') {
            return $this->store->transition($record, 'reconciled', ['order_ids' => json_encode($orderIds, JSON_THROW_ON_ERROR)]);
        }
        if ($orderIds !== json_decode($record['order_ids'], true, 16, JSON_THROW_ON_ERROR)) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_order_ids_changed');
        }

        return $record;
    }

    public function submit($context, string $flow, bool $card, #[\SensitiveParameter] array $request, string $source, #[\SensitiveParameter] string $body,
        int $currency, #[\SensitiveParameter] string $egn, ?array $product = null, ?JetBasketEligibility $basket = null): array
    {
        $offer = JetVerifiedOffer::readIdentity($context, $flow, $card, $request);
        JetVerifiedOffer::verifyClaimSource($offer, $source);
        $key = $this->key($offer);
        $shop = (int) $context->shop->id;
        $routing = $this->delivery->routing($shop, $flow === 'checkout' ? $context->customer->email : $request['jet_email']);
        $state = $this->orderState($routing);
        $bodyProof = JetRequestIntegrity::mac('application-body', $body);
        $plan = JetRequestIntegrity::mac('delivery-plan', json_encode($routing, JSON_THROW_ON_ERROR));
        $contact = array_intersect_key($request, self::ORDER_CONTACT);
        if ($flow !== 'checkout' && str_contains($contact['jet_phone'], $request['jet_egn'])) {
            // An archival address can omit the optional phone. The original bank row retains it.
            $contact['jet_phone'] = '';
        }
        $cart = $flow === 'product' ? null : $context->cart;
        $cartId = $cart ? (int) $cart->id : null;
        if ($product) {
            $this->native->assertProductPurchasable($context, $product['selection']);
        }
        $record = $this->store->exclusive($key, function () use ($context, $flow, $card, $contact, $source, $body,
            $currency, $product, $basket, $key, $routing, $state, $cart, $cartId, $bodyProof, $plan, $egn, $offer): array {
            JetAdminShopScope::requireFinancing((int) $context->shop->id);
            $existing = $this->store->find($key);
            $before = null;
            if ($cart) {
                if ($existing === null) {
                    $this->native->assertShoppingCart($context, $cart);
                }
                // Build the expected order from the same basket that produced the body and verified offer.
                $before = $this->native->capture($cart, $context, null, $basket);
                $cart = $this->native->reload($cart);
                $this->native->assertPrivateCartText($cart, $egn);
                $current = $this->native->refreshBasket($cart, $context);
                $addresses = JetVerifiedOffer::cartAddresses($cart);
                if (Creditjet::getEurCartCurrencyId($context, $cart) !== $currency
                    || !hash_equals($source, JetVerifiedOffer::cartSource($context, $cart, $current, $addresses))
                    || $before !== $this->native->capture($cart, $context, null, $current)) {
                    throw new DomainException('stale_offer');
                }
                $before['address_proof'] = $addresses;
            }
            $record = $this->store->claim($key, [
                'cart_scope' => $cartId, 'cart_id' => $cartId ?? 0, 'shop_id' => (int) $context->shop->id,
                'flow' => $flow, 'card' => (int) $card, 'source' => $source,
                'body_proof' => $bodyProof, 'delivery_plan' => $plan, 'mail_results' => null,
            ]);
            if ($record === null) {
                return ['state' => 'cart_claimed'];
            }
            if (!$this->matchesClaim($record, $offer)
                || !hash_equals($record['body_proof'], $bodyProof) || !hash_equals($record['delivery_plan'], $plan)) {
                return ['state' => 'cart_claimed'];
            }
            $resumeOrder = in_array($record['state'], self::VERIFIED_ORDER, true);
            if (!$resumeOrder && !in_array($record['state'], self::PREPARATION, true)) {
                return $record;
            }

            try {
                if ($resumeOrder) {
                    $preparedCart = new Cart((int) $record['cart_id']);
                    $customer = new Customer((int) $record['customer_id']);
                    $expected = json_decode($record['snapshot'], true, 16, JSON_THROW_ON_ERROR);
                    unset($expected['guest_recovery']);
                    $reference = $record['order_reference'];
                } else {
                    [$record, $preparedCart, $customer, $expected, $reference] = $this->prepareOrder(
                        $record, $context, $contact, $cart, $currency, $product, $before, $egn, $offer, $basket
                    );
                }
                $preparedCart = $this->native->reload($preparedCart);
                if (Creditjet::getEurCartCurrencyId($context, $preparedCart) !== $currency) {
                    throw new DomainException('non_eur_order_currency');
                }
                if ($record['state'] === 'prepared') {
                    if ($preparedCart->orderExists()) {
                        throw new JetSubmissionFailure('financing_cart_changed', 'prepared_cart_already_ordered');
                    }
                    if (!$this->matchesPreparedCart($preparedCart, $context, $customer, $expected)) {
                        throw new JetSubmissionFailure('financing_cart_changed', 'prepared_cart_snapshot_changed');
                    }
                    $this->native->assertPrivateCartText($preparedCart, $egn);
                    $record = $this->store->transition($record, 'ordering');
                    if (!$this->native->create($context, $preparedCart, $customer, $state, $card, $reference)) {
                        throw new DomainException('financing_order_failed');
                    }
                    $record = $this->store->transition($record, 'order_created');
                }
                $record = $this->reconcileOrder($context, $record, $preparedCart, $customer, $expected, $currency, $state, $egn);
            } catch (Throwable $error) {
                return $this->holdBeforeDelivery($key, $error, $routing['bank'] === []);
            }

            return $this->finish($context, $record, $routing, $body, $offer);
        });

        return $this->result($record);
    }

    private function finish($context, array $record, array $routing, #[\SensitiveParameter] string $body, array $offer): array
    {
        JetVerifiedOffer::verifyClaimSource($offer, $record['source']);
        $merchant = $routing['merchant_id'];
        $counts = [];
        if ($routing['bank']) {
            $stage = 'counter_allocation';
            try {
                if ($record['state'] !== 'reserved') {
                    $record = $this->store->reserve($record, $merchant);
                }
                $stage = 'bank_dispatch_preparation';
                JetVerifiedOffer::verifyClaimSource($offer, $record['source']);
                $record = $this->store->transition($record, 'dispatching');
            } catch (Throwable $error) {
                $code = $stage === 'counter_allocation' ? 'counter_storage_error'
                    : ($error instanceof DomainException && $error->getMessage() === 'stale_offer' ? 'stale_offer' : 'submission_storage_error');
                JetSubmissionLog::observed($record, $error, $code, $stage);
                if ($record['flow'] !== 'cart' || $context->customer->isLogged(true)) {
                    throw $error;
                }

                // Retain the original offer in the Cart UI for a same-attempt retry.
                return $this->store->find($record['attempt_key']) ?? ['state' => 'processing'];
            }
            try {
                $subject = $merchant . ', онлайн заявка по поръчка - ' . $record['bank_number'];
                [$outcome, $counts] = $this->delivery->deliver($routing['bank'], $subject, $body);
            } catch (Throwable $error) {
                $outcome = 'uncertain';
            }
            if (!in_array($outcome, ['bank_accepted', 'bank_failed', 'partial', 'uncertain'], true)) {
                $outcome = 'uncertain';
            }
        } else {
            $outcome = 'manual_registered';
            $subject = $merchant . ', заявка за ръчна обработка';
        }
        $completed = in_array($outcome, ['bank_accepted', 'manual_registered'], true);
        if (!$completed) {
            $detail = $counts ? sprintf('accepted=%d failed=%d uncertain=%d', $counts['accepted'], $counts['failed'], $counts['uncertain']) : null;
            JetSubmissionLog::event($record, $outcome, 'bank_delivery', $detail);
        }
        try {
            $record = $this->store->transition($record, $completed ? 'notifying' : 'delivery_held', [
                'delivery' => $outcome, 'mail_results' => json_encode($counts, JSON_THROW_ON_ERROR),
            ]);
        } catch (Throwable $error) {
            JetSubmissionLog::event($record, 'submission_storage_error', 'record_delivery_outcome');
            return ['state' => $routing['bank'] ? 'dispatching' : 'processing'];
        }
        if (!$completed) {
            return $record;
        }
        try {
            $notices = $this->delivery->notify($outcome, $routing, $subject, $body);
        } catch (Throwable $error) {
            $notices = ['merchant' => 'uncertain', 'customer' => 'uncertain'];
        }
        foreach (['merchant', 'customer'] as $audience) {
            if (in_array($notices[$audience] ?? null, ['failed', 'uncertain', 'invalid_recipient', 'withheld', 'disabled'], true)) {
                JetSubmissionLog::event($record, $notices[$audience], $audience . '_notification');
            }
        }
        try {
            $record = $this->store->transition($record, 'finalizing', [
                'mail_results' => json_encode($counts + $notices, JSON_THROW_ON_ERROR),
            ]);

            return $this->complete($context, $record);
        } catch (Throwable $error) {
            JetSubmissionLog::event($record, 'submission_storage_error', 'complete_submission');
            return ['state' => 'processing'];
        }
    }

    private function prepareOrder(array $record, $context, array $request, ?Cart $cart, int $currency, ?array $product,
        ?array $before, #[\SensitiveParameter] string $egn, array $offer, ?JetBasketEligibility $basket): array
    {
        $original = $record['flow'] === 'cart' ? clone $cart : null;
        $condition = 'native_customer_address_or_cart_preparation';
        try {
            [$record, $preparedCart, $customer] = $this->prepare($record, $context, $request, $cart, $currency, $product, $before);
            $condition = 'native_cart_privacy_check';
            $this->native->assertPrivateCartText($preparedCart, $egn);
            $condition = 'native_cart_capture';
            $prepared = $this->native->capture($preparedCart, $context, $customer);
            $condition = 'prepared_cart_address_proof';
            $addresses = JetVerifiedOffer::cartAddresses($preparedCart);
            $condition = 'prepared_cart_financial_check';
            if ($product) {
                $this->native->assertProduct($prepared, $product['selection'], $product['pricing'], $context->getComputingPrecision());
                $expected = $prepared;
            } else {
                $expected = array_diff_key($before, ['address_proof' => true]);
                foreach (['invoice', 'delivery'] as $kind) {
                    if ($before['address_proof'][$kind][0] === $addresses[$kind][0]
                        && $before['address_proof'][$kind] !== $addresses[$kind]) {
                        throw new JetSubmissionFailure('financing_cart_changed', 'prepared_cart_address_changed');
                    }
                }
                if ($expected['options']) {
                    $expected['options'] = [(int) $preparedCart->id_address_delivery => reset($expected['options'])];
                }
                if ($expected !== $prepared || $before['address_proof']['tax_address_type'] !== $addresses['tax_address_type']) {
                    throw new JetSubmissionFailure('financing_cart_changed', 'prepared_basket_snapshot_changed');
                }
            }
            $condition = 'native_order_reference';
            do {
                $reference = Order::generateReference();
            } while (count(Order::getByReference($reference)));
            $expected['address_proof'] = $addresses;
            $snapshot = $expected;
            if ($record['flow'] === 'cart' && !$context->customer->isLogged(true) && $basket !== null) {
                $fields = array_flip(['id_product', 'id_product_attribute', 'id_category_default', 'cart_quantity', 'price_wt']);
                $lines = array_map(static fn (array $line): array => array_intersect_key($line, $fields), $basket->products);
                $snapshot['guest_recovery'] = [
                    'lines' => $lines,
                    'proof' => JetVerifiedOffer::guestCartProof($offer, $basket->fingerprint(), $expected, $lines),
                ];
            }
            $condition = 'prepared_snapshot_storage';
            $record = $this->store->transition($record, 'prepared', [
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'order_reference' => $reference,
            ]);
        } catch (Throwable $error) {
            if ($original) $this->native->restoreUnorderedAssociation($original, $cart);
            throw $error instanceof DomainException ? $error
                : new JetSubmissionFailure('financing_order_unreconciled', $condition, $error);
        }

        return [$record, $preparedCart, $customer, $expected, $reference];
    }

    private function matchesPreparedCart(Cart $cart, $context, Customer $customer, array $expected): bool
    {
        return ($expected['address_proof'] ?? null) === JetVerifiedOffer::cartAddresses($cart)
            && array_diff_key($expected, ['address_proof' => true]) === $this->native->capture($cart, $context, $customer);
    }

    private function prepare(array $row, $context, array $request, ?Cart $cart, int $currency, ?array $product, ?array $before): array
    {
        $customer = $context->customer;
        if ((int) $row['customer_id'] > 0) {
            $customer = new Customer((int) $row['customer_id']);
            if (!Validate::isLoadedObject($customer)) {
                throw new DomainException('financing_guest_failed');
            }
        } elseif ($row['flow'] !== 'checkout' && !$customer->isLogged()) {
            $row = $this->store->transition($row, 'customer_creating');
            $customer = $this->native->createGuest($context, $request);
        }
        if ((int) $row['customer_id'] === 0) {
            $row = $this->store->transition($row, 'customer_ready', ['customer_id' => (int) $customer->id]);
        }

        if ((int) $row['address_id'] === 0) {
            $address = $row['flow'] === 'checkout'
                ? (int) $cart->id_address_invoice : (int) (JetApplicationCustomer::ownedAddress($context)?->id ?? 0);
            if ($address === 0) {
                if ($row['state'] !== 'address_creating') {
                    $row = $this->store->transition($row, 'address_creating');
                }
                $existing = $this->native->findAttemptAddress((int) $customer->id, $row['attempt_key']);
                $address = (int) ($existing ?? $this->native->createAddress($customer, $request, $row['attempt_key']))->id;
            }
            if (!JetApplicationCustomer::loadOwnedAddress($address, (int) $customer->id)) {
                throw new DomainException('financing_address_failed');
            }
            $row = $this->store->transition($row, 'address_ready', ['address_id' => $address]);
        }

        if ($product) {
            if ((int) $row['cart_id'] === 0) {
                $row = $this->store->transition($row, 'cart_creating');
                $cart = $this->native->productCart($context, $customer, (int) $row['address_id'], $currency);
                $row = $this->store->transition($row, 'cart_created', ['cart_id' => (int) $cart->id]);
            } else {
                $cart = new Cart((int) $row['cart_id']);
            }
            if (!Validate::isLoadedObject($cart) || (int) $cart->id_customer !== (int) $customer->id) {
                throw new DomainException('financing_cart_failed');
            }
            if ($row['state'] !== 'populating_cart') {
                $row = $this->store->transition($row, 'populating_cart');
            }
            $this->native->populateProductCart($context, $cart, $customer, $product['selection']);
        } elseif ($row['flow'] === 'cart') {
            $row = $this->store->transition($row, 'associating_cart');
            $this->native->assignCart($cart, $customer, (int) $row['address_id'], $before['options']);
        }

        return [$row, $cart, $customer];
    }

    private function holdBeforeDelivery(string $key, Throwable $error, bool $manual): array
    {
        $row = $this->store->find($key);
        if (in_array($row['state'], ['address_creating', 'address_ready', 'cart_created'], true)) {
            JetSubmissionLog::held($row, $error, 'processing');
            return ['state' => 'preparation_incomplete'];
        }
        $reason = $error instanceof DomainException && $error->getMessage() === 'non_eur_order_currency'
            ? 'non_eur_order_currency' : ($manual ? 'manual_order_held' : 'not_attempted');
        JetSubmissionLog::held($row, $error, match ($reason) {
            'non_eur_order_currency' => 'non_eur_order_currency',
            'manual_order_held' => 'manual_registration_failed',
            default => 'financing_order_unreconciled',
        });
        $orderIds = $this->native->heldOrderIds((int) $row['cart_id'], $row['order_reference'] ?? '');

        return $this->store->transition($row, 'order_held', [
            'delivery' => $reason,
            'order_ids' => json_encode($orderIds, JSON_THROW_ON_ERROR),
        ]);
    }

    private function complete($context, array $row): array
    {
        if ($row['flow'] !== 'product' && (int) ($context->cookie->id_cart ?? 0) === (int) $row['cart_id']) {
            unset($context->cookie->id_cart);
            try {
                if ($context->cookie->write() !== true) {
                    throw new DomainException('financing_cleanup_unconfirmed');
                }
            } catch (Throwable $error) {
                $context->cookie->id_cart = (int) $row['cart_id'];
                throw $error;
            }
        }
        return $this->store->transition($row, 'completed');
    }

    private function result(array $row): array
    {
        if ($row['state'] === 'completed') {
            $result = ['success' => 'success', 'order_ids' => json_decode($row['order_ids'], true, 16, JSON_THROW_ON_ERROR),
                'cart_id' => (int) $row['cart_id'], 'customer_id' => (int) $row['customer_id']];
            if ($row['delivery'] === 'manual_registered') {
                $result += ['code' => 'manual_registered', 'message' => JetDeliveryBoundary::MANUAL_MESSAGE];
            }

            return $result;
        }
        $code = match ($row['state']) {
            'dispatching' => 'uncertain',
            'delivery_held' => $row['delivery'],
            'order_held' => match ($row['delivery']) {
                'non_eur_order_currency' => 'non_eur_order_currency',
                'manual_order_held' => 'manual_registration_failed',
                default => 'financing_order_unreconciled',
            },
            default => 'processing',
        };

        $result = ['success' => 'unsuccess', 'code' => $code];
        if (in_array($code, ['processing', 'uncertain', 'partial'], true)) {
            $result['message'] = JetDeliveryBoundary::HELD_MESSAGE;
        } elseif ($code === 'manual_registration_failed') {
            $result['message'] = JetDeliveryBoundary::MANUAL_HELD_MESSAGE;
        }

        return $result;
    }

    private function key(array $offer): string
    {
        return JetRequestIntegrity::mac('submission', implode(':', [$offer['shop'], $offer['binding'], $offer['context'], $offer['submission_id']]));
    }

    private function matchesClaim(array $record, array $offer): bool
    {
        return (int) $record['shop_id'] === $offer['shop'] && $record['flow'] === $offer['context']
            && (bool) $record['card'] === $offer['card'] && is_string($offer['source'] ?? null)
            && hash_equals(JetRequestIntegrity::mac('source', $record['source']), $offer['source']);
    }
}
