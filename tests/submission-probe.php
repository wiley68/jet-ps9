<?php

declare(strict_types=1);

use PrestaShop\Module\CreditJet\Model\JetApplicationCustomer;
use PrestaShop\Module\CreditJet\Model\JetBankMessage;
use PrestaShop\Module\CreditJet\Model\JetBasketEligibility;
use PrestaShop\Module\CreditJet\Model\JetFinancialRules;
use PrestaShop\Module\CreditJet\Model\JetRequestIntegrity;
use PrestaShop\Module\CreditJet\Model\JetSubmissionStore;
use PrestaShop\Module\CreditJet\Model\JetVerifiedOffer;

if ($operation === 'foreign-confirmation') {
    FixtureLifecycle::mail($module, 'order_conf', $case['marker'] ?? [], (int) $context->shop->id);
    return;
}

if ($operation === 'admin-install-scope') {
    class PrestaShopException extends Exception {}

    Db::$shops = [1, 2];
    Order::$records[90] = ['current_state' => 10, 'id_cart' => 80];
    $orders = Order::$records;
    $settings = Configuration::$settings;
    $denied = [];
    foreach (['install', 'uninstall'] as $action) {
        try {
            $module->$action();
        } catch (PrestaShopException) {
            $denied[] = $action;
        }
    }
    $rendered = [$denied, Order::$records === $orders, Configuration::$settings === $settings];
    return;
}

if ($operation === 'counter-installation') {
    OrderState::$records = [];
    unset(Configuration::$settings['JET_COUNT']);
    $module->install() || throw new RuntimeException('fixture installation failed');
    $stateId = array_key_first(OrderState::$records);
    $initial = Configuration::get('JET_COUNT');
    $store = new JetSubmissionStore();
    $reserve = static function (string $key) use ($store): int {
        $claim = $store->claim($key, ['cart_scope' => null, 'cart_id' => 82, 'shop_id' => 1, 'flow' => 'product', 'card' => 0,
            'source' => str_repeat('a', 64), 'body_proof' => str_repeat('b', 64), 'delivery_plan' => str_repeat('c', 64)]);
        $result = $store->reserve($store->transition($claim, 'reconciled'), 'fixture-merchant');
        return $result['bank_number'];
    };
    $first = $reserve(str_repeat('b', 64));
    Configuration::updateValue('JET_COUNT', 1);
    $afterLowering = $reserve(str_repeat('c', 64));
    Configuration::updateValue('JET_COUNT', 10);
    $afterRaising = $reserve(str_repeat('d', 64));
    Order::$records[90] = ['current_state' => $stateId, 'id_cart' => 80];
    $module->uninstall() || throw new RuntimeException('fixture uninstall failed');
    $removed = Configuration::get('JET_COUNT') === false && !Db::$counters && !Db::$submissions;
    $historyRetained = isset(Order::$records[90], OrderState::$records[$stateId]);
    $module->install() || throw new RuntimeException('fixture reinstall failed');
    $rendered = [$initial, $first, $afterLowering, $afterRaising, $removed, $historyRetained,
        Configuration::get('JET_COUNT'), array_keys(OrderState::$records), $reserve(str_repeat('e', 64))];
    return;
}

function prepareProbe(object $context, Creditjet $module, string $flow, array $request, ?int $issued = null): array
{
    $card = JetFinancialRules::card($request['jet_card']);
    $prefix = $flow === 'checkout' && $card ? 'jet_card_' : 'jet_';
    $suffix = $flow === 'checkout' ? '_input' : '';
    $product = null;
    if ($flow === 'product') {
        $selection = JetVerifiedOffer::productSelection($request);
        $pricing = Creditjet::getProductPricing($context, ...$selection);
        $source = JetVerifiedOffer::productDigest($context, $selection, $pricing);
        $product = compact('selection', 'pricing');
    } else {
        $source = JetVerifiedOffer::cartSource($context, $context->cart, JetBasketEligibility::fromCart($context->cart));
    }
    $quote = fixtureQuote($context, $module, [
        'jet_context' => $flow, 'jet_parva' => '25.50', 'jet_vnoski' => '12', 'jet_card' => $request['jet_card'],
        'jet_token' => JetRequestIntegrity::issue($context, 'calculate.' . $flow),
    ] + array_intersect_key($request, array_flip(['jet_product_id', 'jet_product_attribute_id', 'jet_quantity', 'jet_submission_id'])), $issued);
    $request[$prefix . 'offer'] = $quote['jet_offer'];
    $request[$prefix . 'submission_id'] = $quote['jet_submission_id'];
    if ($flow !== 'product') {
        $request[$prefix . 'source'] = $quote['jet_source'];
    }
    $request['jet_token'] = JetRequestIntegrity::issue($context, 'submit.' . $flow);
    foreach (['priceall', 'parva', 'vnoska', 'vnoski'] as $name) {
        $request[$prefix . $name . $suffix] = $quote['jet_' . $name];
    }
    $basket = $flow === 'product' ? null : JetBasketEligibility::fromCart($context->cart);
    $calculation = $basket ? JetVerifiedOffer::basketCalculation($basket, $card, '12', '25.50')
        : JetFinancialRules::validateSubmission($pricing['amount'], '25.50', '12', $quote['jet_vnoska'], (string) $selection[0], $card);
    JetVerifiedOffer::verify($context, $flow, $card, $request, $source, $calculation, $issued);
    if ($flow === 'checkout') {
        $identity = JetApplicationCustomer::checkout($context, $request, $card);
        $customer = $context->customer;
        $egn = $identity['egn'];
        $fields = [$customer->firstname, $customer->lastname, $identity['egn'], $identity['phone'], $customer->email];
    } else {
        $egn = JetApplicationCustomer::standalone($context, $request);
        $fields = [$request['jet_name'], $request['jet_lastname'], $egn, $request['jet_phone'], $request['jet_email']];
    }
    $lines = $basket?->products ?? [[
        'id_product' => $selection[0], 'id_product_attribute' => $selection[1], 'cart_quantity' => $selection[2],
    ]];
    $body = JetBankMessage::body($context, $flow, $fields, $lines, $basket?->amount ?? $pricing['amount'], $calculation, $card);

    return [$context, $flow, $card, $request, $source, $body, 17, $egn, $product, $basket];
}

$request = $_POST;
$original = prepareProbe($context, $module, $page, $request, $case['issued'] ?? null);
if ($operation === 'shop-scope-transition') {
    $lifecycle = $module->submissionLifecycle();
    $history = $case['history'] ?? null;
    $first = $history ? $lifecycle->submit(...$original) : null;
    $snapshot = static fn (): array => [
        Configuration::$settings, Configuration::$updates, Db::$promotions, Db::$submissions, Db::$counters, Db::$inserts,
        Order::$records, OrderState::$records, Customer::$creates, Address::$creates, Cart::$effects, $context->cookie->id_cart ?? null,
        FixtureLifecycle::$delivery, FixtureLifecycle::$capturedMail, FixtureLifecycle::$mail,
    ];
    $before = $snapshot();
    $state = Db::$submissions ? reset(Db::$submissions)['state'] : null;
    Db::$shops = [1, ['id_shop' => 2, 'active' => 0, 'deleted' => 0]];
    $replay = $lifecycle->replay($context, $page, $original[3]);
    $blocked = null;
    if (!$history) {
        try {
            $lifecycle->submit(...$original);
        } catch (DomainException $error) {
            $blocked = $error->getMessage();
        }
    }
    $preserved = $before === $snapshot();

    // The disabled shop is now deleted. Use the original application and persisted settings.
    Db::$shops[1]['deleted'] = 1;
    FixtureLifecycle::$failure['before_dispatch'] = false;
    $restored = $history ? $lifecycle->replay($context, $page, $original[3]) : $lifecycle->submit(...$original);
    $rendered = compact('first', 'state', 'replay', 'blocked', 'preserved', 'restored');
    return;
}

$args = $original;
$r3 = $case['r3'] ?? [];
$retry = $original[3];
$otherChannel = $expired = $reissued = null;
if ($r3['authorization'] ?? false) {
    $sameAttempt = ['jet_submission_id' => $retry['jet_submission_id']] + $request;
    $expired = prepareProbe($context, $module, $page, $sameAttempt, time() - 1801)[3];
    $reissued = prepareProbe($context, $module, $page, $sameAttempt, time() - 30)[3];
    Configuration::$settings['JET_CARD_IN'] = 1;
    $otherChannel = prepareProbe($context, $module, $page, ['jet_card' => $card ? '0' : '1'] + $sameAttempt)[3];
}
$competing = null;
if ($case['compete'] ?? false) {
    $same = $request;
    $same['jet_card'] = $card ? '0' : '1';
    $same['jet_submission_id'] = $original[3]['jet_submission_id'];
    Configuration::$settings['JET_CARD_IN'] = 1;
    $otherChannel = prepareProbe($context, $module, $page, $same);
    $otherContext = $page !== 'product' ? prepareProbe($context, $module, 'checkout', [
        'jet_card' => '0', 'jet_egn' => FIXTURE_EGN, 'jet_uslovia' => '1', 'jet_uslovia1' => '1',
    ]) : null;
    FixtureLifecycle::$duringClaim = static function () use ($module, $otherChannel, $otherContext, &$competing): void {
        FixtureLifecycle::$duringClaim = null;
        $competing = [$module->submissionLifecycle()->submit(...$otherChannel)];
        if ($otherContext) $competing[] = $module->submissionLifecycle()->submit(...$otherContext);
    };
}
if ($case['isolateMail'] ?? false) {
    require_once __DIR__ . '/controller-cases.php';
    FixtureLifecycle::$duringOrder = static function ($module, $marker, $shop): void {
        FixtureLifecycle::mail($module, 'order_conf', [], $shop);
        FixtureLifecycle::mail($module, 'payment', $marker, $shop);
        FixtureLifecycle::mail($module, 'order_conf', $marker, $shop + 1);
        Order::$records[510] = ['id_cart' => 510, 'id_shop' => $shop, 'module' => 'otherpay', 'reference' => 'UNRELATED'];
        FixtureLifecycle::mail($module, 'order_conf', ['{id_order}' => 510] + $marker, $shop);
        $external = runCurrencyCase('checkout-regular', ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'],
            'foreign-confirmation', ['marker' => $marker]);
        FixtureLifecycle::$mail[] = ['concurrent', $external['nativeMail'] === [['order_conf', true]]];
    };
}
try {
    $first = $module->submissionLifecycle()->submit(...$args);
} catch (Throwable $error) {
    $first = ['error' => $error->getMessage()];
}
if (FixtureLifecycle::$lastMarker) FixtureLifecycle::mail($module, 'order_conf', FixtureLifecycle::$lastMarker, (int) $context->shop->id);
if ($case['expiredReplay'] ?? false) {
    $prefix = $page === 'checkout' && $card ? 'jet_card_' : 'jet_';
    $request['jet_submission_id'] = $original[3][$prefix . 'submission_id'];
    $args = prepareProbe($context, $module, $page, $request, time() - 1801);
}
if ($case['clearCart'] ?? false) $context->cart = null;
if ($case['changeCookie'] ?? false) $context->cookie->id_cart = 100;
if ($case['clearFailure'] ?? false) FixtureLifecycle::$failure = array_fill_keys(array_keys(FixtureLifecycle::$failure), false);
if ($r3['recoveryProbe'] ?? false) {
    $lifecycle = $module->submissionLifecycle();
    $row = reset(Db::$submissions);
    $beforeRetry = [
        'first' => $first, 'state' => $row['state'], 'number' => $row['bank_number'], 'next' => Configuration::get('JET_COUNT'),
        'customers' => Customer::$creates, 'addresses' => Address::$creates, 'cartEffects' => Cart::$effects,
        'orders' => array_keys(Order::$records), 'dispatches' => count(FixtureLifecycle::$delivery),
    ];
    if ($r3['detach'] ?? false) {
        $context->cart = new Cart();
        $context->cart->id = 100;
        $context->cookie->id_cart = 100;
    }
    if (isset($r3['recoveryShipping'])) {
        FixtureLifecycle::changeShipping($r3['recoveryShipping']);
    }
    if ($r3['changedOrder'] ?? false) {
        ++Order::$records[array_key_first(Order::$records)]['total_paid_tax_incl'];
    }
    if ($r3['changedAddressOwner'] ?? false) {
        Address::$records[$row['address_id']]['id_customer'] = 999;
    }
    if ($r3['recoverySplit'] ?? false) {
        FixtureLifecycle::splitPersistedOrder();
        if ($r3['recoverySplit'] === 'recorded') {
            Db::$submissions[$row['attempt_key']]['order_ids'] = json_encode(array_keys(Order::$records), JSON_THROW_ON_ERROR);
        }
    }
    $unauthorized = [];
    if ($r3['authorization'] ?? false) {
        $session = $context->cookie->jet_offer_session;
        $context->cookie->jet_offer_session = str_repeat('f', 64);
        $unauthorized['session'] = $lifecycle->replay($context, $page, $retry);
        $context->cookie->jet_offer_session = $session;
        $unauthorized['context'] = $lifecycle->replay($context, 'product', $retry);
        $shop = $context->shop->id;
        $context->shop->id = $shop + 1;
        $unauthorized['shop'] = $lifecycle->replay($context, $page, $retry);
        $context->shop->id = $shop;
        $unauthorized['channel'] = $lifecycle->replay($context, $page, $otherChannel);
        $unauthorized['expired'] = $lifecycle->replay($context, $page, $expired);
        foreach ([
            'reissued' => $reissued, 'source' => ['jet_source' => str_repeat('0', 64)] + $retry,
            'amount' => ['jet_priceall' => '439.00'] + $retry, 'contact' => ['jet_phone' => '0123456789'] + $retry,
        ] as $type => $changed) {
            try {
                $unauthorized[$type] = $lifecycle->replay($context, $page, $changed);
            } catch (DomainException $error) {
                $unauthorized[$type] = $error->getMessage();
            }
        }
        $unauthorized['effects'] = [count(FixtureLifecycle::$delivery), Configuration::get('JET_COUNT'), count(Order::$records)];
    }
    $rendered = compact('beforeRetry', 'unauthorized');
    if ($operation === 'r3-controller-resume') {
        $_POST = $retry;
        $controller->initContent();
        throw new LogicException('Expected an HTTP Cart response.');
    }
    $resumed = $lifecycle->replay($context, $page, $retry);
    $completedReplay = $lifecycle->replay($context, $page, $expired ?? $retry);
    $rendered += compact('resumed', 'completedReplay');
    return;
}
$replay = $module->submissionLifecycle()->replay($context, $page, $args[3]);
$resumed = ($case['resume'] ?? false) ? $module->submissionLifecycle()->submit(...$original) : null;
$context->cookie->jet_offer_session = str_repeat('f', 64);
$unrelated = $module->submissionLifecycle()->replay($context, $page, $args[3]);
$newAttempt = ($case['newAttempt'] ?? false) ? $module->submissionLifecycle()->submit(...prepareProbe($context, $module, $page, $request)) : null;
$receipts = [];
if (($case['r1']['receipts'] ?? false) && Order::$records) {
    $order = new Order(array_key_first(Order::$records));
    $receipts[] = $module->hookDisplayPaymentReturn(['order' => $order]);
    $receipts[] = $module->hookDisplayPaymentReturn(['order' => $order]);
    $foreign = clone $order;
    ++$foreign->id;
    $receipts[] = $module->hookDisplayPaymentReturn(['order' => $foreign]);
    $foreign = clone $order;
    ++$foreign->id_cart;
    $receipts[] = $module->hookDisplayPaymentReturn(['order' => $foreign]);
}
$rendered = compact('first', 'replay', 'resumed', 'competing', 'unrelated', 'newAttempt', 'receipts');
