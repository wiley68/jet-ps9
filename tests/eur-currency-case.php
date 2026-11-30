<?php

declare(strict_types=1);

// Loaded by the isolated bank capture worker to use the same synthetic input and doubles.
$case = json_decode($argv[3], true, 512, JSON_THROW_ON_ERROR);
$financial = $case['financial'] ?? [];
$operation = $case['operation'];
$effective = $case['effective'];
$cartCurrency = $case['cart'];
Configuration::$settings['PS_CURRENCY_DEFAULT'] = Currency::IDS[$case['default']];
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
    $context->cart->total = $financial['nativeAmount'] ?? $context->cart->total;
}
Product::$eurUnitPrice = isset($financial['nativeAmount']) ? $financial['nativeAmount'] / 2 : Product::$eurUnitPrice;
Db::$promotions = $financial['promotions'] ?? [];
Configuration::$settings = ($financial['settings'] ?? []) + Configuration::$settings;
if ($case['missingShop'] ?? false) {
    $context->shop = null;
}
Customer::$logged = true;
Configuration::$settings['JET_CARD_IN'] = $financial['settings']['JET_CARD_IN'] ?? (int) $card;

$controller->context = $context;
$controller->module = $module;
$rendered = null;
ob_start();
register_shutdown_function(static function () use (&$rendered, $context): void {
    $response = ob_get_clean();
    echo json_encode([
        'response' => $response === '' ? null : json_decode($response, true, 512, JSON_THROW_ON_ERROR),
        'redirect' => Tools::$redirect,
        'bank' => Mail::$bankMessages,
        'recipients' => Mail::$recipients,
        'writes' => Configuration::$updates,
        'cartEffects' => Cart::$effects,
        'orders' => PaymentModule::$orders,
        'inserts' => Db::$inserts,
        'cookieCart' => $context->cookie->id_cart,
        'rendered' => $rendered,
        'productPricing' => Product::$priceRequests,
        'cartPricing' => Cart::$priceRequests,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
});

if ($operation === 'install-restrictions') {
    $rendered = [$module->addCheckboxCurrencyRestrictionsForModule([1]), Creditjet::JET_MINPRICE];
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

if ($operation === 'render') {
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
    ];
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
if ($operation === 'submit') {
    foreach (['term' => 'vnoski', 'down' => 'parva', 'installment' => 'vnoska'] as $key => $field) {
        if (array_key_exists($key, $financial)) {
            $_POST[$page === 'checkout' ? $prefix . $field . '_input' : 'jet_' . $field] = $financial[$key];
        }
    }
}

if ($operation === 'calculate') {
    $_POST = [
        'jet_context' => $page,
        'jet_card' => $card ? '1' : '0',
        'jet_token' => Tools::getToken(),
        'jet_product_id' => $isProduct ? '201' : '999',
        'jet_product_attribute_id' => '701',
        'jet_quantity' => '2',
        'jet_priceall' => '9999.00',
        'jet_parva' => $financial['down'] ?? '25.50',
        'jet_vnoski' => $financial['term'] ?? '12',
        'id_currency' => (string) Currency::IDS['EUR'],
    ];
    require dirname(__DIR__) . '/controllers/front/JetCalculate.php';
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
