<?php

declare(strict_types=1);

// Loaded by the isolated bank capture worker to use the same synthetic input and doubles.
$case = json_decode($argv[3], true, 512, JSON_THROW_ON_ERROR);
$financial = $case['financial'] ?? [];
FixtureLifecycle::$r1 = $case['r1'] ?? [];
FixtureLifecycle::$r3 = $case['r3'] ?? [];
Product::$purchasability = $case['purchasability'] ?? [];
$operation = $case['operation'];
$effective = $case['effective'];
$cartCurrency = $case['cart'];
Configuration::$settings['PS_CURRENCY_DEFAULT'] = Currency::IDS[$case['default']];
if (isset($case['requestLanguage'])) {
    $context->language = new Language($case['requestLanguage']);
}
$context->currency = new Currency(Currency::IDS[$effective] ?? Currency::IDS['EUR']);
switch ($effective) {
    case 'missing':
        $context->currency = null;
        break;
    case 'invalid-id':
        $context->currency->id = 0;
        break;
    case 'mismatched-id':
        $context->currency->id = Currency::IDS['USD'];
        break;
    case 'inactive':
        $context->currency->active = false;
        break;
    case 'deleted':
        $context->currency->deleted = true;
        break;
    case 'unavailable':
        Currency::$shopHasEur = false;
        break;
    case 'invalid-rate':
        $context->currency->conversion_rate = 0.0;
        break;
}

if ($cartCurrency === 'missing') {
    $context->cart = null;
} else {
    $context->cart->id_currency = Currency::IDS[$cartCurrency] ?? 0;
    $context->cart->id_lang = $case['cartLanguage'] ?? $context->cart->id_lang;
    $context->cart->total = $financial['nativeAmount'] ?? $context->cart->total;
    $context->cart->products = $financial['products'] ?? null;
    $context->cart->totals = $financial['totals'] ?? [];
    $context->cart->rules = $financial['rules'] ?? [];
    $context->cart->id_carrier = $financial['carrier'] ?? 1;
    $context->cart->delivery_option = $financial['deliveryOption'] ?? '';
    $context->cart->virtual = $financial['virtual'] ?? false;
}
Product::$eurUnitPrice = isset($financial['nativeAmount']) ? $financial['nativeAmount'] / 2 : Product::$eurUnitPrice;
Product::$eurUnitPrice = $financial['productGrossUnit'] ?? Product::$eurUnitPrice;
Product::$eurUnitNetPrice = $financial['productNetUnit'] ?? null;
$context->computingPrecision = $financial['computingPrecision'] ?? 2;
FixtureLifecycle::$productLine = $financial['productLine'] ?? [];
FixtureLifecycle::$productTotals = $financial['productTotals'] ?? [];
Db::$promotions = $financial['promotions'] ?? [];
Db::$shops = $case['shops'] ?? Db::$shops;
Db::$shopLookupFailure = $case['shopLookupFailure'] ?? null;
Configuration::$settings = ($financial['settings'] ?? []) + Configuration::$settings;
if ($case['missingShop'] ?? false) {
    $context->shop = null;
} elseif (isset($case['shop'])) {
    $context->shop->id = $case['shop'];
    if ($context->cart) {
        $context->cart->id_shop = $case['shop'];
    }
}
Customer::$logged = $case['logged'] ?? true;
if ($context->cart && $page !== 'checkout' && Customer::$logged) {
    $context->cart->id_customer = 51;
    $context->cart->id_address_invoice = 61;
    $context->cart->id_address_delivery = 61;
}
$context->cookie->jet_offer_session = $case['session'] ?? $context->cookie->jet_offer_session;
Address::$owner = $case['addressOwner'] ?? 51;
Address::$taxContext = ($case['taxAddress'] ?? []) + Address::$taxContext;
Address::$records = FixtureLifecycle::$r1['addresses'] ?? [];
if ($context->cart && FixtureLifecycle::$r1) {
    $context->cart->gift_message = FixtureLifecycle::$r1['text']['gift'] ?? '';
    $context->cart->id_address_delivery = FixtureLifecycle::$r1['deliveryAddress'] ?? $context->cart->id_address_delivery;
    $context->cart->id_address_invoice = FixtureLifecycle::$r1['invoiceAddress'] ?? $context->cart->id_address_invoice;
}
ConditionsToApproveFinder::$conditions = $case['nativeConditions'] ?? [];
FixtureLifecycle::$failure = ($case['fail'] ?? []) + FixtureLifecycle::$failure;
FixtureLifecycle::$split = $case['split'] ?? false;
FixtureLifecycle::$predictedSplit = $case['predictedSplit'] ?? false;
FixtureLifecycle::$productCarriers = $case['productCarriers'] ?? [1];
FixtureLifecycle::$mailScript = $case['mailScript'] ?? [];
PrestaShopLogger::$fail = $case['fail']['logger'] ?? false;
if (FixtureLifecycle::$failure['unavailable']) {
    Configuration::$settings['PS_MAIL_METHOD'] = Mail::METHOD_DISABLE;
}
Product::$names = $case['productNames'] ?? [];
Category::$names = $case['categoryNames'] ?? [];
Db::$attributeNames = $case['attributeNames'] ?? [];
foreach ($case['nativeCustomer'] ?? [] as $field => $value) {
    $context->customer->$field = $value;
}
if (isset($case['rawField'], $case['rawHex'])) {
    $value = hex2bin($case['rawHex']);
    if (str_starts_with($case['rawField'], 'jet_')) {
        $_POST[$case['rawField']] = $value;
    } else {
        Product::$names[(int) $case['rawField']] = $value;
    }
}
Configuration::$settings['JET_CARD_IN'] = $financial['settings']['JET_CARD_IN'] ?? (int) $card;

$controller->context = $context;
$controller->module = $module;
$rendered = null;
ob_start();
register_shutdown_function(static function () use (&$rendered, $context, $controller): void {
    $response = ob_get_clean();
    echo json_encode([
        'response' => $response === '' ? null : json_decode($response, true, 512, JSON_THROW_ON_ERROR),
        'redirect' => Tools::$redirect,
        'bank' => Mail::$bankMessages,
        'recipients' => Mail::$recipients,
        'messages' => FixtureLifecycle::$capturedMail,
        'diagnostics' => PrestaShopLogger::$entries,
        'smtpConfigured' => FixtureLifecycle::$smtpConfigured,
        'writes' => Configuration::$updates,
        'cartEffects' => Cart::$effects,
        'orders' => PaymentModule::$orders,
        'customers' => Customer::$creates,
        'addresses' => Address::$creates,
        'inserts' => Db::$inserts,
        'cookieCart' => $context->cookie->id_cart ?? null,
        'rendered' => $rendered,
        'productPricing' => Product::$priceRequests,
        'cartPricing' => Cart::$priceRequests,
        'promotionRequests' => Db::$promotionRequests,
        'errors' => $controller->errors,
        'nativeOrders' => Order::$records,
        'orderCarriers' => FixtureLifecycle::$orderCarriers,
        'nativeMail' => FixtureLifecycle::$mail,
        'attempts' => array_values(Db::$submissions),
        'deliveryAttempts' => FixtureLifecycle::$delivery,
        'secondary' => FixtureLifecycle::$secondary,
        'counters' => Db::$counters,
        'counterNext' => Configuration::get('JET_COUNT'),
        'originalCartOwner' => Cart::$carts[81]->id_customer ?? null,
        'originalRules' => Cart::$carts[81]->rules ?? [],
        'originalProducts' => Cart::$carts[81]?->getProducts(false),
        'nativeCartDelivery' => array_map(static fn (Cart $cart): array => [$cart->id_carrier, $cart->delivery_option],
            array_diff_key(Cart::$carts, [81 => true])),
        'changes' => FixtureLifecycle::$changes,
        'observedCart' => FixtureLifecycle::$observedCart,
        'activeCart' => $context->cart->id ?? null,
        'activeCustomer' => $context->customer->id ?? null,
        'successMessages' => $controller->success,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
});

if (in_array($operation, ['lifecycle-probe', 'foreign-confirmation', 'counter-installation', 'admin-install-scope',
    'r3-controller-resume', 'shop-scope-transition'], true)) {
    require __DIR__ . '/submission-probe.php';
    return;
}

if ($operation === 'install-restrictions') {
    $rendered = [$module->addCheckboxCurrencyRestrictionsForModule([1]), Creditjet::JET_MINPRICE];
    return;
}

if ($operation === 'install-ccc') {
    Configuration::$failedCccWrite = $case['failedCccWrite'] ?? null;
    $rendered = [
        'installed' => $module->install(),
        'versions' => Configuration::getMultiple(['PS_CCCJS_VERSION', 'PS_CCCCSS_VERSION']),
        'registrationCalls' => PaymentModule::$installCalls,
        'errors' => $module->getErrors(),
    ];
    return;
}

if ($operation === 'install-financial-defaults') {
    $keys = ['JET_MINPRICE', 'JET_VNOSKI_DEFAULT', 'JET_PURCENT', 'JET_PURCENT_CARD'];
    foreach ($keys as $key) {
        unset(Configuration::$settings[$key]);
    }
    if (!$module->install()) {
        throw new LogicException('Module installation failed in the fixture.');
    }
    $rendered = array_intersect_key(Configuration::$settings, array_flip($keys));
    return;
}

if ($operation === 'install-settings-defaults') {
    $keys = array_flip([
        'JET_STATUS_IN', 'JET_CART_SHOW', 'JET_CARD_IN', 'JET_VNOSKA',
        'JET_BUTTON_TYPE', 'JET_BUTTON_SCHEME', 'JET_BTN_TEXT', 'JET_BTN_TEXT_CARD',
        'JET_BTN_LOGO', 'JET_BTN_MAX_WIDTH', 'JET_BTN_ROUND', 'JET_BTN_FONT',
    ]);
    Configuration::$settings = array_diff_key(Configuration::$settings, $keys);
    $module->install() || throw new LogicException('Fresh installation failed in the fixture.');
    $fresh = array_intersect_key(Configuration::$settings, $keys);

    foreach (array_keys($keys) as $key) {
        Configuration::updateValue($key, 0);
    }
    $module->uninstall() || throw new LogicException('Uninstall failed in the fixture.');
    $afterUninstall = array_intersect_key(Configuration::$settings, $keys);
    $module->install() || throw new LogicException('Reinstallation failed in the fixture.');
    $rendered = [$fresh, $afterUninstall, array_intersect_key(Configuration::$settings, $keys)];
    return;
}

if ($operation === 'render') {
    if (isset($case['opcCheckout'])) {
        require __DIR__ . '/opc-platform-fixture.php';
        $context->controller = fixtureOpcController($case['opcCheckout']['release'], $case['opcCheckout']['flow']);
    }
    $params = ['product' => (object) ['id' => 201, 'id_product_attribute' => 701], 'cart' => $context->cart];
    $result = match ($page) {
        'product' => $module->hookDisplayProductAdditionalInfo($params),
        'cart' => $module->hookDisplayShoppingCart($params),
        'checkout' => $module->hookPaymentOptions($params),
    };
    $rendered = [
        'result' => is_array($result) ? array_column($result, 'moduleName') : $result,
        'sign' => $context->smarty->variables['jet_sign'] ?? null,
        'card' => $context->smarty->variables['jet_card_in'] ?? null,
        'terms' => is_array($result) ? array_column($result, 'term', 'moduleName') : [
            'jet' => $context->smarty->variables['jet_regular']['jet_vnoski'] ?? null,
            'jet_card' => $context->smarty->variables['jet_card']['jet_vnoski'] ?? null,
        ],
    ];
    if ($page === 'checkout' && ($case['checkoutForms'] ?? false)) {
        $rendered['options'] = $result;
    }
    if (($case['checkoutForms'] ?? false) || ($case['visualButtons'] ?? false)) {
        $rendered['variables'] = $context->smarty->variables;
    }
    return;
}

if ($operation === 'checkout-browser-quote') {
    $rendered = fixtureQuote($context, $module, $case['post'], $case['quoteTime'] ?? null);
    return;
}

if ($operation === 'checkout-browser-post') {
    parse_str($case['body'], $_POST);
    $controller->postProcess();
    return;
}

if ($operation === 'offer-time-boundaries') {
    $rules = \PrestaShop\Module\CreditJet\Model\JetVerifiedOffer::class;
    $basket = \PrestaShop\Module\CreditJet\Model\JetBasketEligibility::fromCart($context->cart);
    $calculation = $rules::basketCalculation($basket, $card, '12', '25.50');
    $source = $rules::cartSource($context, $context->cart, $basket);
    $issued = 1600000000;
    fixtureAuthorizeSubmission($context, $module, $page, ['offerIssued' => $issued]);
    $rendered = [];
    foreach ([-1, 0, 1799, 1800] as $seconds) {
        try {
            $rules::verify($context, $page, $card, $_POST, $source, $calculation, $issued + $seconds);
            $rendered[] = 'valid';
        } catch (DomainException $error) {
            $rendered[] = $error->getMessage();
        }
    }
    return;
}

// Attempts to influence the native currency and item pricing must have no effect.
$_POST['id_currency'] = (string) Currency::IDS['EUR'];
$_POST['jet_currency'] = 'EUR';
$_POST['jet_products_pr'] = '1.00_1.00';
$_POST['jet_card_products_pr'] = '1.00_1.00';
if (isset($case['quotedPrice'])) {
    $key = $page === 'checkout' ? $prefix . 'priceall_input' : 'jet_priceall';
    $_POST[$key] = $case['quotedPrice'];
}
$productFields = isset($financial['productSelection'])
    ? array_combine(['jet_product_id', 'jet_product_attribute_id', 'jet_quantity'], array_map('strval', $financial['productSelection']))
    : [];
if ($operation === 'submit') {
    $_POST = $productFields + $_POST;
    foreach (['term' => 'vnoski', 'down' => 'parva', 'installment' => 'vnoska'] as $key => $field) {
        if (array_key_exists($key, $financial)) {
            $_POST[$page === 'checkout' ? $prefix . $field . '_input' : 'jet_' . $field] = (string) $financial[$key];
        }
    }
    if (isset($financial['source'])) {
        $_POST[$page === 'checkout' ? $prefix . 'source' : 'jet_source'] = $financial['source'];
    }
    fixtureAuthorizeSubmission($context, $module, $page, $case);
}

if ($operation === 'calculate') {
    $_POST = $productFields + [
        'jet_context' => $page,
        'jet_card' => $card ? '1' : '0',
        'jet_token' => \PrestaShop\Module\CreditJet\Model\JetRequestIntegrity::issue($context, 'calculate.' . $page),
        'jet_product_id' => $isProduct ? '201' : '999',
        'jet_product_attribute_id' => '701',
        'jet_quantity' => '2',
        'jet_priceall' => '9999.00',
        'jet_parva' => (string) ($financial['down'] ?? '25.50'),
        'jet_vnoski' => (string) ($financial['term'] ?? '12'),
        'id_currency' => (string) Currency::IDS['EUR'],
    ];
    if (isset($financial['source'])) {
        $_POST['jet_expected_source'] = $financial['source'];
    }
    if (isset($financial['discover'])) {
        $_POST['jet_basket_discovery'] = $financial['discover'];
    }
}

if (isset($case['tokenAction'])) {
    $_POST['jet_token'] = \PrestaShop\Module\CreditJet\Model\JetRequestIntegrity::issue($context, $case['tokenAction']);
}
$_GET = ($case['tokenInQuery'] ?? false) ? ['jet_token' => $_POST['jet_token']] : ($case['query'] ?? []);
$_POST = ($case['post'] ?? []) + $_POST;
foreach ($case['remove'] ?? [] as $field) {
    unset($_POST[$field]);
}
$_SERVER['REQUEST_METHOD'] = $case['method'] ?? 'POST';

if ($operation === 'calculate') {
    $calculator = new CreditJetJetCalculateModuleFrontController();
    $calculator->context = $context;
    $calculator->module = $module;
    $calculator->initContent();
}

if ($page === 'checkout') {
    $controller->postProcess();
} else {
    $controller->initContent();
}
