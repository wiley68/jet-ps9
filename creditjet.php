<?php

/**
 * @File: creditjet.php
 * @Author: Ilko Ivanov
 * @Author e-mail: ilko.iv@gmail.com
 * @Publisher: Avalon Ltd
 * @Publisher e-mail: home@avalonbg.com
 * @Owner: Avalon Ltd
 * @Version: 2.0.2
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Module constants are now defined as class constants above

use PrestaShop\Module\CreditJet\Model\JetBasketEligibility;
use PrestaShop\Module\CreditJet\Model\JetApplicationCustomer;
use PrestaShop\Module\CreditJet\Model\JetAdminShopScope;
use PrestaShop\Module\CreditJet\Model\JetButtonDesign;
use PrestaShop\Module\CreditJet\Model\JetFinancialRules;
use PrestaShop\Module\CreditJet\Model\JetRequestIntegrity;
use PrestaShop\Module\CreditJet\Model\JetDeliveryBoundary;
use PrestaShop\Module\CreditJet\Model\JetNativeConfirmation;
use PrestaShop\Module\CreditJet\Model\JetOrderState;
use PrestaShop\Module\CreditJet\Model\JetSubmissionLifecycle;
use PrestaShop\Module\CreditJet\Model\JetSubmissionStore;
use PrestaShop\PrestaShop\Adapter\SymfonyContainer;
use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

require_once __DIR__ . '/src/Model/JetFinancialRules.php';
require_once __DIR__ . '/src/Model/JetBasketEligibility.php';
require_once __DIR__ . '/src/Model/JetRequestIntegrity.php';
require_once __DIR__ . '/src/Model/JetVerifiedOffer.php';
require_once __DIR__ . '/src/Model/JetApplicationCustomer.php';
require_once __DIR__ . '/src/Model/JetAdminShopScope.php';
require_once __DIR__ . '/src/Model/JetButtonDesign.php';
require_once __DIR__ . '/src/Model/JetOrderState.php';
require_once __DIR__ . '/src/Model/JetSubmissionFailure.php';
require_once __DIR__ . '/src/Model/JetSubmissionLog.php';
require_once __DIR__ . '/src/Model/JetNativeConfirmation.php';
require_once __DIR__ . '/src/Model/JetNativeOrder.php';
require_once __DIR__ . '/src/Model/JetBankMessage.php';
require_once __DIR__ . '/src/Model/JetMailTransport.php';
require_once __DIR__ . '/src/Model/JetDeliveryBoundary.php';
require_once __DIR__ . '/src/Model/JetSubmissionStore.php';
require_once __DIR__ . '/src/Model/JetSubmissionLifecycle.php';

/**
 * CreditJet Payment Module for PrestaShop 9.x
 * PB Personal Finance Credit Calculator
 *
 * This module provides credit payment options for customers using PB Personal Finance services.
 * It allows customers to purchase products on installments with credit card payments.
 *
 * @property int $is_eu_compatible Whether the module is EU compatible
 * @property array|string $currencies Supported currencies for the module
 * @property string $currencies_mode Currency selection mode
 */
class Creditjet extends PaymentModule
{
    // Module constants

    /**
     * Minimum price for credit calculations
     */
    const JET_MINPRICE = JetFinancialRules::MIN_PRINCIPAL;

    /**
     * Display name for card payment option
     *
     * @var string
     */
    public $displayName_card;

    /**
     * Check if current user is on mobile device
     *
     * This method detects mobile devices based on user agent string patterns
     * to provide appropriate styling and functionality for mobile users.
     *
     * @return bool True if mobile device detected, false otherwise
     */
    public static function isMobileDevice(): bool
    {
        $useragent = array_key_exists('HTTP_USER_AGENT', $_SERVER) ? $_SERVER['HTTP_USER_AGENT'] : '';
        return preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows (ce|phone)|xda|xiino/i', $useragent)
            || preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i', substr($useragent, 0, 4));
    }

    public static function getEurCurrencyId($context): ?int
    {
        $currency = $context->currency ?? null;
        $shopId = (int) ($context->shop->id ?? 0);
        $rate = $currency->conversion_rate ?? null;
        if (!$currency instanceof Currency || !Validate::isLoadedObject($currency)
            || ($currency->iso_code ?? null) !== 'EUR' || empty($currency->active) || ($currency->deleted ?? true)
            || !is_numeric($rate) || !is_finite((float) $rate) || $rate <= 0 || $shopId <= 0) {
            return null;
        }

        $id = (int) $currency->id;
        return Currency::getIdByIsoCode('EUR', $shopId) === $id ? $id : null;
    }

    public static function getEurCartCurrencyId($context, $cart): ?int
    {
        $id = self::getEurCurrencyId($context);
        if ($id === null || !$cart instanceof Cart || !Validate::isLoadedObject($cart)
            || (int) ($cart->id_shop ?? 0) !== (int) $context->shop->id || (int) ($cart->id_currency ?? 0) !== $id) {
            return null;
        }

        return $id;
    }

    public static function getProductAmount($context, int $productId, int $combinationId, int $quantity): ?float
    {
        return self::getProductPricing($context, $productId, $combinationId, $quantity)['amount'] ?? null;
    }

    public static function getProductPricing($context, int $productId, int $combinationId, int $quantity): ?array
    {
        if ($productId <= 0 || $quantity <= 0 || $combinationId < 0) {
            return null;
        }
        $shopId = (int) $context->shop->id;
        $product = new Product($productId, false, null, $shopId);
        if (!Validate::isLoadedObject($product) || !$product->active || !$product->available_for_order
            || !$product->isAssociatedToShop($shopId) || ($combinationId === 0 && $product->hasAttributes())) {
            return null;
        }
        if ($combinationId > 0) {
            $combination = new Combination($combinationId, null, $shopId);
            if (!Validate::isLoadedObject($combination) || (int) $combination->id_product !== $productId
                || !$combination->isAssociatedToShop($shopId)) {
                return null;
            }
        }

        if (!($context->cart ?? null) instanceof Cart) {
            $context = clone $context;
            $context->cart = new Cart();
        }

        $unitPrice = Product::getPriceStatic(
            $productId,
            true,
            $combinationId ?: null,
            quantity: $quantity,
            context: $context
        );
        $amount = (float) $unitPrice * $quantity;

        if (!is_finite($amount) || $amount <= 0) {
            return null;
        }
        $net = Product::getPriceStatic($productId, false, $combinationId ?: null, quantity: $quantity, context: $context);

        return ['amount' => round($amount, 2), 'unit' => (float) $unitPrice, 'unit_net' => JetFinancialRules::number($net)];
    }

    public static function matchesPrice($submitted, float $native): bool
    {
        return is_finite($native) && $native > 0 && is_numeric($submitted)
            && is_finite((float) $submitted) && round((float) $submitted, 2) === round($native, 2);
    }

    public static function rejectFinancing(string $code, array $details = []): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        exit(json_encode(['success' => 'unsuccess', 'code' => $code] + $details));
    }

    /**
     * List of hooks that this module registers
     */
    const HOOKS = [
        'ActionFrontControllerSetMedia',
        'displayProductAdditionalInfo',
        'displayShoppingCart',
        'paymentOptions',
        'actionEmailSendBefore',
        'displayPaymentReturn',
    ];

    public function hookActionEmailSendBefore(array $params): bool
    {
        return JetNativeConfirmation::allow($params);
    }

    public function hookDisplayPaymentReturn(array $params): string
    {
        $order = $params['order'] ?? null;
        if (!$order instanceof Order || !Validate::isLoadedObject($order) || $order->module !== $this->name
            || (int) $order->id_shop !== (int) $this->context->shop->id
            || !(new JetSubmissionStore())->isManualCheckoutReceipt($order)) {
            return '';
        }

        return '<p>' . htmlspecialchars(JetDeliveryBoundary::MANUAL_MESSAGE, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    protected function deliveryBoundary(): JetDeliveryBoundary
    {
        return new JetDeliveryBoundary();
    }

    public function submissionLifecycle(): JetSubmissionLifecycle
    {
        return new JetSubmissionLifecycle($this, new JetSubmissionStore(), $this->deliveryBoundary());
    }

    public static function respondStandaloneSubmission(array $result): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        exit(json_encode(array_intersect_key($result, array_flip(['success', 'code', 'message']))));
    }

    /**
     * Constructor
     *
     * Initializes the module with configuration settings and checks for required currencies.
     * Sets up module properties and validates system requirements.
     */
    public function __construct()
    {
        $this->name = 'creditjet';
        $this->tab = 'payments_gateways';
        $this->version = '2.0.2';
        $this->author = 'Ilko Ivanov';
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => '9.99.99'];
        $this->bootstrap = true;
        $this->is_eu_compatible = 1;
        $this->currencies = ['EUR'];
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = $this->l('PB Personal Finance');
        $this->displayName_card = $this->l('PB Personal Finance - in installments with a credit card');
        $this->description = $this->l('Allows your customers to purchase goods on installments with PB Personal Finance');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall this module?');

        if ($this->active) {
            $eur = new Currency(Currency::getIdByIsoCode('EUR', (int) ($this->context->shop->id ?? 0)));
            if (!Validate::isLoadedObject($eur) || !$eur->active) {
                $this->warning = $this->l('EUR currency must be enabled in the system.');
            }
        }

        if (!Configuration::get('CREDITJET_NAME')) {
            $this->warning = $this->l('No merchant ID provided');
        }
    }

    /**
     * Install the module
     *
     * Creates database tables, registers hooks, and sets default configuration values.
     *
     * @return bool True if installation was successful, false otherwise
     */
    public function install(): bool
    {
        $this->requireSingleShopLifecycle();

        return parent::install()
            && $this->installDb()
            && JetOrderState::install()
            && $this->registerHooks()
            && (Configuration::get('JET_COUNT') !== false || Configuration::updateValue('JET_COUNT', 1))
            && Configuration::updateValue(
                'CREDITJET_NAME',
                'PB Personal Finance'
            )
            && Configuration::updateValue(
                'JET_EMAIL',
                'pf-online.shop@postbank.bg'
            )
            && Configuration::updateValue(
                'JET_PURCENT',
                JetFinancialRules::DEFAULT_REGULAR_RATE
            )
            && Configuration::updateValue(
                'JET_VNOSKI_DEFAULT',
                JetFinancialRules::DEFAULT_TERM
            )
            && Configuration::updateValue(
                'JET_PURCENT_CARD',
                JetFinancialRules::DEFAULT_CARD_RATE
            )
            && Configuration::updateValue(
                'JET_GAP',
                0
            )
            && Configuration::updateValue(
                'JET_MINPRICE',
                self::JET_MINPRICE
            )
            && Configuration::updateValue('JET_CART_SHOW', 1)
            && Configuration::updateValue('JET_CARD_IN', 1)
            && Configuration::updateValue('JET_VNOSKA', 1)
            && Configuration::updateValue('JET_STATUS_IN', 1)
            && $this->installButtonDesign();
    }

    private function installButtonDesign(): bool
    {
        foreach (JetButtonDesign::DEFAULTS as $field => $default) {
            if (!Configuration::updateValue(strtoupper($field), $default)) {
                return false;
            }
        }

        return true;
    }

    public function addCheckboxCurrencyRestrictionsForModule(array $shops = []): bool
    {
        foreach ($shops ?: Shop::getShops(true, null, true) as $shopId) {
            $currencyId = Currency::getIdByIsoCode('EUR', (int) $shopId);
            if ($currencyId && !Db::getInstance()->insert('module_currency', [
                'id_module' => (int) $this->id,
                'id_shop' => (int) $shopId,
                'id_currency' => $currencyId,
            ])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Register module hooks
     *
     * Registers all hooks defined in the HOOKS constant.
     *
     * @return bool True if all hooks were registered successfully, false otherwise
     */
    private function registerHooks(): bool
    {
        foreach (static::HOOKS as $hook) {
            if (!$this->registerHook($hook)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Uninstall the module
     *
     * Removes database tables and configuration values created during installation.
     *
     * @return bool True if uninstallation was successful, false otherwise
     */
    public function uninstall(): bool
    {
        $this->requireSingleShopLifecycle();

        return $this->uninstallDb()
            && Configuration::deleteByName('CREDITJET_NAME')
            && Configuration::deleteByName('PS_OS_CREDITJET')
            && Configuration::deleteByName('JET_STATUS_IN')
            && Configuration::deleteByName('JET_EMAIL')
            && Configuration::deleteByName('JET_ID')
            && Configuration::deleteByName('JET_PURCENT')
            && Configuration::deleteByName('JET_VNOSKI_DEFAULT')
            && Configuration::deleteByName('JET_CART_SHOW')
            && Configuration::deleteByName('JET_CARD_IN')
            && Configuration::deleteByName('JET_PURCENT_CARD')
            && Configuration::deleteByName('JET_COUNT')
            && Configuration::deleteByName('JET_GAP')
            && Configuration::deleteByName('JET_Z1')
            && Configuration::deleteByName('JET_VNOSKA')
            && Configuration::deleteByName('JET_MINPRICE')
            && Configuration::deleteByName('JET_EUR')
            && $this->uninstallButtonDesign()
            && parent::uninstall();
    }

    private function uninstallButtonDesign(): bool
    {
        foreach (array_keys(JetButtonDesign::DEFAULTS) as $field) {
            if (!Configuration::deleteByName(strtoupper($field))) {
                return false;
            }
        }

        return true;
    }

    private function requireSingleShopLifecycle(): void
    {
        $shopId = (int) ($this->context->shop->id ?? 0);
        $employee = $this->context->employee ?? null;
        if (!JetAdminShopScope::allows($shopId) || ($employee && !$employee->hasAuthOnShop($shopId))) {
            // ModuleManager dispatches the native tab-uninstall event even when uninstall() returns false.
            throw new PrestaShopException('Инсталирането и деинсталирането на модула изискват инсталация с един достъпен магазин.');
        }
    }

    /**
     * Install database tables
     *
     * Executes SQL queries from the install.sql file to create required database tables.
     *
     * @return bool True if all queries executed successfully, false otherwise
     */
    private function installDb(): bool
    {
        $sql = file_get_contents(__DIR__ . '/sql/install.sql');
        $sql = str_replace('ps_', _DB_PREFIX_, $sql);

        foreach (array_filter(array_map('trim', explode(';', $sql))) as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Uninstall database tables
     *
     * Executes SQL queries from the uninstall.sql file to remove database tables.
     *
     * @return bool True if all queries executed successfully, false otherwise
     */
    private function uninstallDb(): bool
    {
        $sql = file_get_contents(__DIR__ . '/sql/uninstall.sql');
        $sql = str_replace('ps_', _DB_PREFIX_, $sql);

        foreach (array_filter(array_map('trim', explode(';', $sql))) as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check if the module uses the new translation system
     *
     * @return bool Always returns true for this module
     */
    public function isUsingNewTranslationSystem()
    {
        return true;
    }

    /**
     * Get module configuration content
     *
     * Redirects to the module configuration form in the admin panel.
     *
     * @return string Empty string (redirects via Tools::redirectAdmin)
     */
    public function getContent(): string
    {
        $router = SymfonyContainer::getInstance()->get('router');
        $url = $router->generate('credit_jet_configuration_form');

        Tools::redirectAdmin($url);
        return '';
    }

    private function buttonDesign(): array
    {
        $design = JetButtonDesign::read(Configuration::get(...));

        return $design + ['style' => JetButtonDesign::style($design)];
    }

    /**
     * Hook for adding CSS and JS files to frontend pages
     *
     * Registers module-specific CSS and JavaScript files for product, cart, and order pages.
     *
     * @param array $params Hook parameters
     *
     * @return void
     */
    public function hookActionFrontControllerSetMedia($params)
    {
        if (in_array($this->context->controller->php_self, ['product', 'cart', 'order'], true)) {
            $this->context->controller->registerJavascript(
                'module-creditjet-basket-js',
                'modules/' . $this->name . '/js/creditjet_basket.js',
                ['priority' => 199, 'position' => 'bottom']
            );
        }
        if (in_array($this->context->controller->php_self, ['product', 'cart'], true)) {
            $buttonCss = '/css/creditjet_wide_button.css';
            $this->context->controller->registerStylesheet(
                'module-creditjet-wide-button-css',
                'modules/' . $this->name . $buttonCss,
                [
                    'media' => 'all',
                    'priority' => 201,
                    'version' => filemtime(_PS_MODULE_DIR_ . $this->name . $buttonCss),
                ]
            );
        }
        if ('product' === $this->context->controller->php_self) {
            $this->context->controller->registerJavascript(
                'module-creditjet-product-js',
                'modules/' . $this->name . '/js/creditjet_product.js',
                [
                    'priority' => 200,
                    'version' => filemtime(_PS_MODULE_DIR_ . $this->name . '/js/creditjet_product.js')
                ]
            );
            $this->context->controller->registerStylesheet(
                'module-creditjet-product-css',
                'modules/' . $this->name . '/css/creditjet_product.css',
                [
                    'media' => 'all',
                    'priority' => 200,
                    'version' => filemtime(_PS_MODULE_DIR_ . $this->name . '/css/creditjet_product.css')
                ]
            );
        }
        if ('cart' === $this->context->controller->php_self) {
            $this->context->controller->registerStylesheet(
                'module-creditjet-cart-css',
                'modules/' . $this->name . '/css/creditjet_cart.css',
                [
                    'media' => 'all',
                    'priority' => 200,
                    'version' => filemtime(_PS_MODULE_DIR_ . $this->name . '/css/creditjet_cart.css')
                ]
            );
            $this->context->controller->registerJavascript(
                'module-creditjet-cart-js',
                'modules/' . $this->name . '/js/creditjet_cart.js',
                [
                    'priority' => 200,
                    'version' => filemtime(_PS_MODULE_DIR_ . $this->name . '/js/creditjet_cart.js')
                ]
            );
        }
        if ('order' === $this->context->controller->php_self) {
            // PrestaShop CCC keys on asset paths, independently of per-file versions.
            $checkoutScript = '/js/creditjet_checkout_payment.js';
            $this->context->controller->registerStylesheet(
                'module-creditjet-checkout-css',
                'modules/' . $this->name . '/css/creditjet_checkout.css',
                [
                    'media' => 'all',
                    'priority' => 200,
                    'version' => filemtime(_PS_MODULE_DIR_ . $this->name . '/css/creditjet_checkout.css')
                ]
            );
            $this->context->controller->registerJavascript(
                'module-creditjet-checkout-js',
                'modules/' . $this->name . $checkoutScript,
                [
                    'priority' => 200,
                    'version' => filemtime(_PS_MODULE_DIR_ . $this->name . $checkoutScript)
                ]
            );
        }
    }

    /**
     * Hook for displaying additional product information
     *
     * Displays credit calculator widget on product pages with installment options.
     *
     * @param array $params Hook parameters containing product information
     *
     * @return string|null HTML content for the credit calculator or null if not applicable
     */
    public function hookDisplayProductAdditionalInfo($params)
    {
        // Validate params
        if (!isset($params['product']) || !$params['product']) {
            return null;
        }

        if (self::getEurCurrencyId($this->context) === null) {
            return null;
        }

        $jet_id_product = (int) $params['product']->id;
        $jet_price = self::getProductAmount($this->context, $jet_id_product, (int) ($params['product']->id_product_attribute ?? 0), 1);
        if ($jet_price === null) {
            return null;
        }

        $jet_status = (int)Configuration::get('JET_STATUS_IN');
        if ($jet_status == 0) {
            return null;
        }

        $jet_sign = 'евро';

        $jet_gap = (int)Configuration::get("JET_GAP");
        $zaiavka1jet_text = Configuration::get("JET_Z1");
        try {
            $jet_vnoski = JetFinancialRules::initialTerm($jet_price, Configuration::get('JET_VNOSKI_DEFAULT'));
        } catch (DomainException $error) {
            return null;
        }

        $jet_card_in = (int)Configuration::get("JET_CARD_IN");
        $is_vnoska = (int)Configuration::get("JET_VNOSKA");

        $jet_name = "";
        $jet_lastname = "";
        $jet_email = "";
        $jet_phone = "";
        $jetCustomer = $this->context->customer;
        if ($jetCustomer->isLogged()) {
            $jet_name = $jetCustomer->firstname;
            $jet_lastname = $jetCustomer->lastname;
            $jet_email = $jetCustomer->email;
            $jet_phone = $jetCustomer->getAddresses($this->context->language->id)[0]['phone'] ?? '';
        }

        if (self::isMobileDevice()) {
            $jet_PopUp_Detailed_v1 = "jetm_PopUp_Detailed_v1";
            $jet_Mask = "jetm_Mask";
            $jet_column_left = "jetm_column_left";
            $jet_column_right = "jetm_column_right";
            $obshto_credit_text = 'Общо кредит';
            $obshto_plashtania = 'Общо плащания';
            $modalpayment_jet = 'modalpayment_jetm';
        } else {
            $jet_PopUp_Detailed_v1 = "jet_PopUp_Detailed_v1";
            $jet_Mask = "jet_Mask";
            $jet_column_left = "jet_column_left";
            $jet_column_right = "jet_column_right";
            $obshto_credit_text = 'Общ размер на кредита';
            $obshto_plashtania = 'Обща стойност на плащанията';
            $modalpayment_jet = 'modalpayment_jet';
        }

        $this->context->smarty->assign([
            'modules_dir' => $this->context->link->getBaseLink() . 'modules/',
            'static_token' => JetRequestIntegrity::issue($this->context, 'calculate.product'),
            'jet_submit_token' => JetRequestIntegrity::issue($this->context, 'submit.product'),
            'jet_owned_address' => JetApplicationCustomer::ownedAddress($this->context) !== null,
            'jet_address_required_message' => JetApplicationCustomer::REQUIRED,
            'jet_address_invalid_message' => JetApplicationCustomer::INVALID_ADDRESS,
            'jet_gap' => $jet_gap,
            'jet_button_design' => $this->buttonDesign(),
            'jet_card_in' => $jet_card_in,
            'zaiavka1jet_text' => $zaiavka1jet_text,
            'is_vnoska' => $is_vnoska,
            'jet_sign' => $jet_sign,
            'jet_id_product' => $jet_id_product,
            'modalpayment_jet' => $modalpayment_jet,
            'jet_PopUp_Detailed_v1' => $jet_PopUp_Detailed_v1,
            'jet_Mask' => $jet_Mask,
            'jet_column_left' => $jet_column_left,
            'jet_column_right' => $jet_column_right,
            'obshto_credit_text' => $obshto_credit_text,
            'obshto_plashtania' => $obshto_plashtania,
            'jet_vnoski' => $jet_vnoski,
            'jet_name' => $jet_name,
            'jet_lastname' => $jet_lastname,
            'jet_email' => $jet_email,
            'jet_phone' => $jet_phone
        ]);

        return $this->fetch('module:creditjet/views/templates/hook/creditjet.tpl');
    }

    /**
     * Hook for displaying shopping cart information
     *
     * Displays credit calculator widget on shopping cart page with cart total calculations.
     *
     * @param array $params Hook parameters containing cart information
     *
     * @return string|null HTML content for the credit calculator or null if not applicable
     */
    public function hookDisplayShoppingCart($params)
    {
        $cart = $params['cart'] ?? null;
        if (self::getEurCartCurrencyId($this->context, $cart) === null) {
            return null;
        }

        $jet_status = (int)Configuration::get('JET_STATUS_IN');
        if ($jet_status !== 1) {
            return null;
        }

        $jet_cart_show = (int)Configuration::get("JET_CART_SHOW");
        if ($jet_cart_show == 0) {
            return null;
        }

        $zaiavka1jet_text = Configuration::get("JET_Z1");
        $jet_card_in = (int)Configuration::get("JET_CARD_IN");
        $is_vnoska = (int)Configuration::get("JET_VNOSKA");

        $jet_sign = 'евро';

        try {
            $basket = JetBasketEligibility::fromCart($cart);
            $schemes = $basket->initialSchemes();
        } catch (DomainException $error) {
            // Classic refreshes cart totals without rerunning this hook.
            $schemes = [];
        }
        $regular = $schemes['jet']['calculation'] ?? null;
        $card = $schemes['jet_card']['calculation'] ?? null;

        $jet_name = "";
        $jet_lastname = "";
        $jet_email = "";
        $jet_phone = "";
        $jetCustomer = $this->context->customer;
        if ($jetCustomer->isLogged()) {
            $jet_name = $jetCustomer->firstname;
            $jet_lastname = $jetCustomer->lastname;
            $jet_email = $jetCustomer->email;
            $jet_phone = $jetCustomer->getAddresses($this->context->language->id)[0]['phone'] ?? '';
        }

        if (self::isMobileDevice()) {
            $jet_PopUp_Detailed_v1 = "jetm_PopUp_Detailed_v1";
            $jet_Mask = "jetm_Mask";
            $jet_column_left = "jetm_column_left";
            $jet_column_right = "jetm_column_right";
            $obshto_credit_text = 'Общо кредит';
            $obshto_plashtania = 'Общо плащания';
            $modalpayment_jet = 'modalpayment_jetm';
        } else {
            $jet_PopUp_Detailed_v1 = "jet_PopUp_Detailed_v1";
            $jet_Mask = "jet_Mask";
            $jet_column_left = "jet_column_left";
            $jet_column_right = "jet_column_right";
            $obshto_credit_text = 'Общ размер на кредита';
            $obshto_plashtania = 'Обща стойност на плащанията';
            $modalpayment_jet = 'modalpayment_jet';
        }

        $this->context->smarty->assign([
            'modules_dir' => $this->context->link->getBaseLink() . 'modules/',
            'static_token' => JetRequestIntegrity::issue($this->context, 'calculate.cart'),
            'jet_submit_token' => JetRequestIntegrity::issue($this->context, 'submit.cart'),
            'jet_owned_address' => JetApplicationCustomer::ownedAddress($this->context) !== null,
            'jet_address_required_message' => JetApplicationCustomer::REQUIRED,
            'jet_address_invalid_message' => JetApplicationCustomer::INVALID_ADDRESS,
            'jet_card_in' => $jet_card_in,
            'jet_gap' => (int) Configuration::get('JET_GAP'),
            'jet_button_design' => $this->buttonDesign(),
            'zaiavka1jet_text' => $zaiavka1jet_text,
            'is_vnoska' => $is_vnoska,
            'jet_sign' => $jet_sign,
            'modalpayment_jet' => $modalpayment_jet,
            'jet_PopUp_Detailed_v1' => $jet_PopUp_Detailed_v1,
            'jet_Mask' => $jet_Mask,
            'jet_column_left' => $jet_column_left,
            'jet_column_right' => $jet_column_right,
            'jet_cart_source' => isset($basket) ? $basket->fingerprint() : '',
            'jet_regular' => $regular ? JetBasketEligibility::formatCalculation($regular) : null,
            'jet_card' => $card ? JetBasketEligibility::formatCalculation($card) : null,
            'jet_vnoski' => $regular['jet_vnoski'] ?? $card['jet_vnoski'] ?? '',
            'obshto_credit_text' => $obshto_credit_text,
            'obshto_plashtania' => $obshto_plashtania,
            'jet_name' => $jet_name,
            'jet_lastname' => $jet_lastname,
            'jet_phone' => $jet_phone,
            'jet_email' => $jet_email
        ]);

        return $this->fetch('module:creditjet/views/templates/hook/shoppingbag.tpl');
    }

    /**
     * Hook for adding payment options during checkout
     *
     * Creates payment options for credit payment and optional credit card payment
     * based on module configuration and cart contents.
     *
     * @param array $params Hook parameters containing cart information
     *
     * @return array Array of PaymentOption objects or empty array if not applicable
     */
    public function hookPaymentOptions($params)
    {
        $cart = $params['cart'] ?? null;
        if (self::getEurCartCurrencyId($this->context, $cart) === null) {
            return [];
        }

        $jet_status_in = (int)Configuration::get('JET_STATUS_IN');
        if ($jet_status_in !== 1) {
            return [];
        }

        $jet_sign = 'евро';

        try {
            $schemes = JetBasketEligibility::fromCart($cart)->initialSchemes();
        } catch (DomainException $error) {
            return [];
        }

        if (self::isMobileDevice()) {
            $jet_column_left = "jetm_column_left";
            $jet_column_right = "jetm_column_right";
        } else {
            $jet_column_left = "jet_column_left";
            $jet_column_right = "jet_column_right";
        }

        $action = $this->context->link->getModuleLink($this->name, 'validation', [], true);
        $this->context->smarty->assign([
            'static_token' => JetRequestIntegrity::issue($this->context, 'calculate.checkout'),
            'jet_checkout_submit_token' => JetRequestIntegrity::issue($this->context, 'submit.checkout'),
            'jet_checkout_cart_id' => (int) $cart->id,
            'jet_column_left' => $jet_column_left,
            'jet_sign' => $jet_sign,
            'jet_column_right' => $jet_column_right,
            'jet_action' => $action,
        ]);

        $payment_options = [];

        foreach (['jet' => '', 'jet_card' => '_card'] as $channel => $suffix) {
            if (empty($schemes[$channel]['valid'])) {
                continue;
            }
            $this->context->smarty->assign(['jet_vnoski' => $schemes[$channel]['calculation']['jet_vnoski']]);
            $option = new PaymentOption();
            $option->setModuleName($this->name . ($suffix ? 'card' : ''));
            $option->setCallToActionText($suffix ? $this->displayName_card : $this->displayName);
            $option->setAction($action);
            $option->setForm($this->fetch('module:creditjet/views/templates/hook/jet_checkout' . $suffix . '.tpl'));
            $payment_options[] = $option;
        }

        return $payment_options;
    }
}
