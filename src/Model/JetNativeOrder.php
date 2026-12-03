<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Address;
use Cache;
use Cart;
use CartRule;
use Configuration;
use Country;
use Creditjet;
use Customer;
use Db;
use DomainException;
use Order;
use Pack;
use Product;
use ProductAttribute;
use StockAvailable;
use Tools;
use PrestaShop\PrestaShop\Core\Crypto\Hashing;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagStateCheckerInterface;
use Validate;

final class JetNativeOrder
{
    private const ASSOCIATION_FIELDS = ['id_customer', 'secure_key', 'id_address_invoice', 'id_address_delivery', 'delivery_option'];
    private const TOTALS = [
        Cart::BOTH => ['total_paid_tax_incl', 'total_paid_tax_excl'],
        Cart::ONLY_PRODUCTS => ['total_products_wt', 'total_products'],
        Cart::ONLY_DISCOUNTS => ['total_discounts_tax_incl', 'total_discounts_tax_excl'],
        Cart::ONLY_SHIPPING => ['total_shipping_tax_incl', 'total_shipping_tax_excl'],
        Cart::ONLY_WRAPPING => ['total_wrapping_tax_incl', 'total_wrapping_tax_excl'],
    ];
    private const CART_TOTALS = [
        Cart::BOTH => 'total', Cart::ONLY_PRODUCTS => 'products', Cart::ONLY_DISCOUNTS => 'discounts',
        Cart::ONLY_SHIPPING => 'shipping', Cart::ONLY_WRAPPING => 'wrapping',
    ];

    public function __construct(private Creditjet $module)
    {
    }

    public function assertShoppingCart($context, Cart $cart): void
    {
        $customer = $context->customer;
        $ownsCart = $customer->isLogged(true)
            ? (int) $cart->id_customer === (int) $customer->id
            : (int) $cart->id_customer === 0 && (int) ($cart->id_guest ?? 0) > 0
                && (int) $cart->id_guest === (int) ($context->cookie->id_guest ?? 0);
        if (!$ownsCart || (int) ($context->cookie->id_cart ?? 0) !== (int) $cart->id || $cart->orderExists()) {
            throw new DomainException('financing_cart_unavailable');
        }
    }

    public function assertProductPurchasable($context, array $selection): void
    {
        [$id, $attribute, $quantity] = $selection;
        $shop = (int) $context->shop->id;
        $product = new Product($id, false, null, $shop);
        $minimum = $attribute ? (int) ProductAttribute::getAttributeMinimalQty($attribute) : (int) $product->minimal_quantity;
        if (!Validate::isLoadedObject($product) || !$product->active || !$product->available_for_order || !$product->checkAccess((int) $context->customer->id)
            || Configuration::isCatalogMode() || $quantity < $minimum || $product->getRequiredCustomizableFields() !== []) {
            throw new DomainException('financing_product_unavailable');
        }
        if (!Product::isAvailableWhenOutOfStock((int) StockAvailable::outOfStock($id, $shop))) {
            $available = Pack::isPack($id) ? Pack::getQuantity($id, $attribute)
                : StockAvailable::getQuantityAvailableByProduct($id, $attribute, $shop);
            if ($quantity > $available) {
                throw new DomainException('financing_product_unavailable');
            }
        }
        $this->assertShipmentMode((bool) $product->is_virtual);
    }

    public function assertShipmentMode(bool $virtual): void
    {
        $flag = FeatureFlagSettings::class . '::FEATURE_FLAG_IMPROVED_SHIPMENT';
        if (!$virtual && defined($flag)) {
            $checker = $this->module->get(FeatureFlagStateCheckerInterface::class);
            if (!$checker || $checker->isEnabled(constant($flag))) {
                throw new DomainException('financing_carrier_unavailable');
            }
        }
    }

    public function assertPrivateCartText(Cart $cart, #[\SensitiveParameter] string $egn): void
    {
        if (str_contains((string) $cart->gift_message, $egn)) {
            throw new DomainException('financing_cart_privacy');
        }
        $id = (int) $cart->id;
        $db = Db::getInstance();
        $comments = $db->executeS('SELECT `message` AS `text` FROM `' . _DB_PREFIX_ . 'message` WHERE `id_cart` = '
            . $id . ' AND `private` = 0', true, false);
        $customizations = $db->executeS('SELECT cd.`value` AS `text` FROM `' . _DB_PREFIX_ . 'cart_product` cp JOIN `'
            . _DB_PREFIX_ . 'customization` c ON c.`id_customization` = cp.`id_customization` AND c.`id_cart` = cp.`id_cart` JOIN `'
            . _DB_PREFIX_ . 'customized_data` cd ON cd.`id_customization` = c.`id_customization` WHERE cp.`id_cart` = '
            . $id . ' AND c.`in_cart` = 1 AND cd.`type` = ' . Product::CUSTOMIZE_TEXTFIELD, true, false);
        if (!is_array($comments) || !is_array($customizations)) {
            throw new DomainException('financing_cart_privacy');
        }
        foreach (array_merge($comments, $customizations) as $row) {
            if (str_contains((string) $row['text'], $egn)) {
                throw new DomainException('financing_cart_privacy');
            }
        }
    }

    public function createGuest($context, array $request): Customer
    {
        $customer = new Customer();
        $customer->firstname = trim($request['jet_name']);
        $customer->lastname = trim($request['jet_lastname']);
        $customer->email = $request['jet_email'];
        $customer->passwd = (new Hashing())->hash(bin2hex(random_bytes(32)));
        $customer->is_guest = 1;
        $customer->active = 1;
        $customer->id_default_group = (int) Configuration::get('PS_GUEST_GROUP');
        $customer->id_lang = (int) $context->language->id;
        $customer->id_shop = (int) $context->shop->id;
        $customer->id_shop_group = (int) $context->shop->id_shop_group;
        if ($customer->id_default_group <= 0 || !$customer->add()) {
            throw new DomainException('financing_guest_failed');
        }

        return $customer;
    }

    public function createAddress(Customer $customer, array $request, string $attempt): Address
    {
        $countryId = (int) Configuration::get('PS_COUNTRY_DEFAULT') ?: (int) Country::getByIso('BG');
        $country = new Country($countryId);
        $street = trim($request['jet_address'] ?? '');
        if ($street === '' || !Validate::isLoadedObject($country) || !$country->active || Address::dniRequired($countryId)) {
            throw new DomainException('financing_archival_address_unavailable');
        }
        $address = new Address();
        $address->id_customer = (int) $customer->id;
        $address->firstname = trim($request['jet_name']);
        $address->lastname = trim($request['jet_lastname']);
        $address->address1 = $street;
        $address->city = '-';
        $address->postcode = '0000';
        $address->id_country = $countryId;
        $address->phone_mobile = $request['jet_phone'];
        $address->alias = $this->addressAlias($attempt);
        if (!$address->add()) {
            throw new DomainException('financing_address_failed');
        }

        return $address;
    }

    public function findAttemptAddress(int $customer, string $attempt): ?Address
    {
        $rows = Db::getInstance()->executeS('SELECT `id_address` FROM `' . _DB_PREFIX_ . 'address` WHERE `id_customer` = '
            . $customer . " AND `alias` = '" . $this->addressAlias($attempt) . "' AND `deleted` = 0", true, false);
        if (!is_array($rows) || count($rows) > 1) {
            throw new DomainException('financing_address_failed');
        }
        $id = (int) ($rows[0]['id_address'] ?? 0);
        $address = JetApplicationCustomer::loadOwnedAddress($id, $customer);
        if ($id && !$address) {
            throw new DomainException('financing_address_failed');
        }

        return $address;
    }

    public function productCart($context, Customer $customer, int $address, int $currency): Cart
    {
        $cart = new Cart();
        $cart->id_customer = (int) $customer->id;
        $cart->id_guest = (int) ($context->cookie->id_guest ?? 0);
        $cart->secure_key = $customer->secure_key;
        $cart->id_address_delivery = $address;
        $cart->id_address_invoice = $address;
        $cart->id_currency = $currency;
        $cart->id_shop = (int) $context->shop->id;
        $cart->id_shop_group = (int) $context->shop->id_shop_group;
        $cart->id_lang = (int) $context->language->id;
        if (!$this->withCart($context, $cart, $customer, fn (): bool => $cart->add())) {
            throw new DomainException('financing_cart_failed');
        }

        return $cart;
    }

    public function populateProductCart($context, Cart $cart, Customer $customer, array $selection): void
    {
        $this->withCart($context, $cart, $customer, function () use ($cart, $selection, $context): void {
            if (!$cart->getProducts(true)) {
                [$id, $attribute, $quantity] = $selection;
                if ($cart->updateQty($quantity, $id, $attribute ?: null, false, 'up', 0, $context->shop, false) !== true) {
                    throw new DomainException('financing_cart_failed');
                }
            }
        });
    }

    public function assignCart(Cart $cart, Customer $customer, int $address, array $options): void
    {
        $owner = (int) $customer->id;
        $oldDelivery = (int) $cart->id_address_delivery;
        $invoice = JetApplicationCustomer::loadOwnedAddress((int) $cart->id_address_invoice, $owner) ? (int) $cart->id_address_invoice : $address;
        $delivery = JetApplicationCustomer::loadOwnedAddress($oldDelivery, $owner) ? $oldDelivery : $address;
        if ((int) $cart->id_customer === $owner && (int) $cart->id_address_invoice === $invoice && $oldDelivery === $delivery) {
            return;
        }
        $cart->id_customer = $owner;
        $cart->secure_key = $customer->secure_key;
        $cart->id_address_invoice = $invoice;
        $cart->id_address_delivery = $delivery;
        if ($oldDelivery !== $delivery && array_key_exists($oldDelivery, $options)) {
            $options[$delivery] = $options[$oldDelivery];
            unset($options[$oldDelivery]);
        }
        $cart->delivery_option = json_encode($options, JSON_THROW_ON_ERROR);
        $cart->setFieldsToUpdate(array_fill_keys(self::ASSOCIATION_FIELDS, true));
        if (!$cart->update()) {
            throw new DomainException('financing_cart_failed');
        }
        Cart::resetStaticCache();
        $available = $cart->getDeliveryOptionList(null, true);
        foreach ($options as $addressId => $option) {
            if (!isset($available[$addressId][$option])) {
                throw new DomainException('financing_cart_changed');
            }
        }
    }

    public function restoreUnorderedAssociation(Cart $original, Cart $attempt): void
    {
        $current = new Cart((int) $original->id);
        if (!Validate::isLoadedObject($current) || $current->orderExists()) return;

        $changed = false;
        foreach (self::ASSOCIATION_FIELDS as $field) {
            if ((string) $current->$field !== (string) $attempt->$field) return;
            $changed = $changed || (string) $current->$field !== (string) $original->$field;
            $current->$field = $original->$field;
        }
        if ($changed) {
            $current->setFieldsToUpdate(array_fill_keys(self::ASSOCIATION_FIELDS, true));
            if (!$current->update()) throw new DomainException('financing_cart_restore_failed');
            Cart::resetStaticCache();
        }
    }

    /** Native cart data used unchanged for prepared-cart and persisted-order comparison. */
    public function capture(Cart $cart, $context, ?Customer $customer = null, ?JetBasketEligibility $basket = null): array
    {
        return $this->withCart($context, $cart, $customer ?? $context->customer, fn (): array => $this->captureNative(
            $cart, $basket ?? JetBasketEligibility::fromCart($cart)
        ));
    }

    public function refreshBasket(Cart $cart, $context): JetBasketEligibility
    {
        return $this->withCart($context, $cart, $context->customer, fn (): JetBasketEligibility => JetBasketEligibility::fromCart($cart));
    }

    public function reload(Cart $cart): Cart
    {
        $cart->clearCache();

        return new Cart((int) $cart->id);
    }

    private function captureNative(Cart $cart, JetBasketEligibility $basket): array
    {
        $products = $basket->products;
        $lines = [];
        foreach ($products as $line) {
            $this->addLine($lines, [$line['id_product'], $line['id_product_attribute'], $line['id_customization'] ?? 0],
                $line['cart_quantity'], [$line['price_wt'], $line['price']], [$line['total_wt'], $line['total']]);
        }
        $totals = [];
        foreach (self::CART_TOTALS as $type => $name) {
            $totals[$type] = array_map($this->minor(...), $basket->nativeTotals()[$name]);
        }
        $virtual = $basket->virtual;
        $this->assertShipmentMode($virtual);
        // The supported native order path creates one order per cart package.
        if ($cart->getNbOfPackages() !== 1) {
            throw new JetSubmissionFailure('financing_split_order_unavailable', 'native_package_count');
        }
        $options = $basket->deliveryOptions;
        $addresses = array_filter(array_unique(array_map('intval', array_column($products, 'id_address_delivery'))));
        if (!is_array($options) || (!$virtual && (!$options || array_diff_key($cart->getDeliveryOptionList(), $options)
            || array_diff($addresses, array_map('intval', array_keys($options)))))) {
            throw new JetSubmissionFailure('financing_carrier_unavailable', 'native_delivery_options');
        }
        $nativeRules = $basket->nativeRules;
        $rules = [];
        if ($nativeRules) {
            $calculator = $cart->newCalculator($products, $nativeRules, (int) $cart->id_carrier ?: null);
            $calculator->processCalculation();
            foreach ($calculator->getCartRulesData() as $applied) {
                $rule = $applied->getCartRule();
                $value = $applied->getDiscountApplied();
                if ($value->getTaxExcluded() || $rule->gift_product) {
                    $this->addRule($rules, $rule->id, $rule->free_shipping, $value->getTaxIncluded(), $value->getTaxExcluded());
                }
            }
        }
        $carriers = $virtual ? [0] : $this->carrierIds($options);
        if (count($carriers) !== 1 || count($options) > 1 || (!$virtual && (int) ($cart->id_carrier ?? 0) > 0 && $carriers[0] !== (int) $cart->id_carrier)) {
            throw new JetSubmissionFailure('financing_carrier_unavailable', 'native_carrier_selection');
        }
        ksort($lines);
        ksort($rules);
        ksort($options);

        return compact('lines', 'totals', 'carriers', 'rules', 'options');
    }

    public function assertProduct(array $snapshot, array $selection, array $pricing, int $precision): void
    {
        [$id, $attribute, $quantity] = $selection;
        $unitPrices = [$pricing['unit'], $pricing['unit_net']];
        $roundType = (int) Configuration::get('PS_ROUND_TYPE');
        // Match native Cart product rows. Unit prices retain their original precision.
        $lineTotals = array_map(static fn (float $unit): float => match ($roundType) {
            Order::ROUND_TOTAL => $unit * $quantity,
            Order::ROUND_LINE => Tools::ps_round($unit * $quantity, $precision),
            default => Tools::ps_round($unit, $precision) * $quantity,
        }, $unitPrices);
        $expected = [];
        $this->addLine($expected, [$id, $attribute, 0], $quantity, $unitPrices, $lineTotals);
        $lineKey = array_key_first($expected);
        $line = $snapshot['lines'][$lineKey] ?? [];
        [$quantityExpected, $grossExpected, $netExpected] = $expected[$lineKey];
        // The signed offer covers the product gross amount. Native shipping or rules cannot change that sale.
        $condition = match (true) {
            count($snapshot['lines']) !== 1 || ($line[0] ?? null) !== $quantityExpected => 'product_line_identity_unit_or_quantity',
            $line[1] !== $grossExpected => 'product_line_gross_total',
            $line[2] !== $netExpected => 'product_line_net_total',
            $snapshot['totals'][Cart::ONLY_SHIPPING] !== [0, 0] => 'product_shipping_total',
            $snapshot['totals'][Cart::ONLY_WRAPPING] !== [0, 0] => 'product_wrapping_total',
            (bool) $snapshot['rules'] || $snapshot['totals'][Cart::ONLY_DISCOUNTS] !== [0, 0] => 'product_discounts',
            $snapshot['totals'][Cart::BOTH][0] !== $this->minor($pricing['amount']) => 'product_signed_gross_total',
            $snapshot['totals'][Cart::BOTH] !== $snapshot['totals'][Cart::ONLY_PRODUCTS] => 'product_cart_total',
            default => null,
        };
        if ($condition !== null) {
            throw new JetSubmissionFailure('financing_cart_changed', $condition);
        }
    }

    public function create($context, Cart $cart, Customer $customer, int $state, bool $card, string $reference): bool
    {
        return $this->withCart($context, $cart, $customer, fn (): bool => JetNativeConfirmation::create(
            (int) $cart->id_shop, (int) $cart->id, $reference, fn (array $marker) => $this->module->validateOrder(
                (int) $cart->id, $state, 0.0, $this->module->paymentMethodName($card, $cart->getAssociatedLanguage()),
                null, $marker, (int) $cart->id_currency, false, $customer->secure_key, $context->shop, $reference
            )
        ));
    }

    private function withCart($context, Cart $cart, Customer $customer, callable $work): mixed
    {
        $scope = [];
        foreach (['cart', 'customer', 'shop', 'country', 'currency', 'language'] as $name) {
            $scope[$name] = $context->$name;
        }
        $browserCart = $context->cookie->id_cart ?? null;
        $context->cart = $cart;
        $context->customer = $customer;
        Cart::resetStaticCache();
        try {
            $cart->setTaxCalculationMethod();
            return $work();
        } finally {
            foreach ($scope as $name => $value) {
                $context->$name = $value;
            }
            Cart::resetStaticCache();
            if (($context->cookie->id_cart ?? null) !== $browserCart) {
                if ($browserCart === null) unset($context->cookie->id_cart);
                else $context->cookie->id_cart = $browserCart;
                if ($context->cookie->write() !== true) {
                    throw new DomainException('financing_cleanup_unconfirmed');
                }
            }
        }
    }

    public function reconcile(Cart $cart, int $state, string $reference, array $expected): array
    {
        $db = Db::getInstance();
        $rows = $db->executeS('SELECT `id_order` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_cart` = '
            . (int) $cart->id . ' ORDER BY `id_order`', true, false);
        if (!is_array($rows) || count($rows) !== 1) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_order_count');
        }
        $payments = $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "order_payment` WHERE `order_reference` = '" . pSQL($reference) . "'", false);
        if (!in_array($payments, [0, '0'], true)) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_order_payment');
        }
        $id = (int) $rows[0]['id_order'];
        Cache::clean('objectmodel_Order_' . $id . '_*');
        $order = new Order($id);
        if (Validate::isLoadedObject($order) && (int) $order->id_currency !== (int) $cart->id_currency) {
            throw new DomainException('non_eur_order_currency');
        }
        $detail = $db->executeS('SELECT `product_id`, `product_attribute_id`, `id_customization`, `product_quantity`,'
            . ' `unit_price_tax_incl`, `unit_price_tax_excl`, `total_price_tax_incl`, `total_price_tax_excl`'
            . ' FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order` = ' . $id, true, false);
        $orderRules = $db->executeS('SELECT `id_cart_rule`, `free_shipping`, `value`, `value_tax_excl` FROM `'
            . _DB_PREFIX_ . 'order_cart_rule` WHERE `id_order` = ' . $id . ' AND `deleted` = 0', true, false);
        if (!Validate::isLoadedObject($order) || $order->reference !== $reference || $order->module !== 'creditjet'
            || (int) $order->id_cart !== (int) $cart->id || (int) $order->id_shop !== (int) $cart->id_shop
            || (int) $order->id_customer !== (int) $cart->id_customer) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_order_identity');
        }
        if ((int) $order->current_state !== $state || (bool) $order->valid || $this->minor($order->total_paid_real) !== 0
            || (int) $order->invoice_number !== 0 || (int) $order->delivery_number !== 0) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_unpaid_order_state');
        }
        if ((int) $order->id_address_invoice !== (int) $cart->id_address_invoice
            || !in_array((int) $order->id_address_delivery, array_map('intval', array_keys($expected['options'] ?: [(int) $cart->id_address_delivery => ''])), true)) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_order_addresses');
        }
        if (!is_array($detail) || !$detail || !is_array($orderRules)) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_order_details');
        }
        $lines = $rules = $totals = [];
        foreach ($detail as $line) {
            $this->addLine($lines, [$line['product_id'], $line['product_attribute_id'], $line['id_customization'] ?? 0],
                $line['product_quantity'], [$line['unit_price_tax_incl'], $line['unit_price_tax_excl']],
                [$line['total_price_tax_incl'], $line['total_price_tax_excl']]);
        }
        foreach ($orderRules as $rule) {
            $this->addRule($rules, $rule['id_cart_rule'], $rule['free_shipping'], $rule['value'], $rule['value_tax_excl']);
        }
        foreach (self::TOTALS as $type => [$gross, $net]) {
            $totals[$type] = [$this->minor($order->$gross), $this->minor($order->$net)];
        }
        ksort($lines);
        ksort($rules);
        $condition = match (true) {
            $lines !== $expected['lines'] => 'persisted_order_lines',
            $rules !== $expected['rules'] => 'persisted_order_discounts',
            $totals !== $expected['totals'] => 'persisted_order_totals',
            [(int) $order->id_carrier] !== $expected['carriers'] => 'persisted_order_carrier',
            $this->persistedShipping($db, $order, $expected['carriers'] === [0]) !== $expected['totals'][Cart::ONLY_SHIPPING] => 'persisted_shipping_total',
            default => null,
        };
        if ($condition !== null) {
            throw new JetSubmissionFailure('financing_order_unreconciled', $condition);
        }

        return [$id];
    }

    private function persistedShipping(Db $db, Order $order, bool $virtual): array
    {
        // PrestaShop writes an OrderCarrier even when physical shipping costs zero.
        $rows = $db->executeS('SELECT `id_order`, `id_carrier`, `shipping_cost_tax_incl`, `shipping_cost_tax_excl` FROM `'
            . _DB_PREFIX_ . 'order_carrier` WHERE `id_order` = ' . (int) $order->id, true, false);
        $header = [$this->minor($order->total_shipping_tax_incl), $this->minor($order->total_shipping_tax_excl)];
        if (!is_array($rows) || count($rows) !== ($virtual ? 0 : 1)) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_shipping_record_count');
        }

        $amounts = [0, 0];
        if (!$virtual) {
            $row = $rows[0];
            if ((int) $row['id_order'] !== (int) $order->id || (int) $order->id_carrier <= 0
                || (int) $row['id_carrier'] !== (int) $order->id_carrier) {
                throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_shipping_carrier');
            }
            $amounts = [$this->minor($row['shipping_cost_tax_incl']), $this->minor($row['shipping_cost_tax_excl'])];
        }
        if ($amounts !== $header || min($amounts) < 0) {
            throw new JetSubmissionFailure('financing_order_unreconciled', 'persisted_shipping_amounts');
        }

        return $amounts;
    }

    public function heldOrderIds(int $cartId, string $reference): array
    {
        if ($cartId <= 0 || $reference === '') return [];
        $rows = Db::getInstance()->executeS('SELECT `id_order` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_cart` = '
            . $cartId . " AND `reference` = '" . pSQL($reference) . "' AND `module` = 'creditjet' ORDER BY `id_order`", true, false);

        return is_array($rows) ? array_map('intval', array_column($rows, 'id_order')) : [];
    }

    private function addLine(array &$target, array $identity, $quantity, array $unit, array $totals): void
    {
        $key = implode(':', [...array_map('intval', $identity), ...array_map($this->minor(...), $unit)]);
        $prior = $target[$key] ?? [0, 0, 0];
        $target[$key] = [$prior[0] + JetFinancialRules::positiveInteger($quantity),
            $prior[1] + $this->minor($totals[0]), $prior[2] + $this->minor($totals[1])];
    }

    private function addRule(array &$target, $rule, $shipping, $gross, $net): void
    {
        $key = (int) $rule . ':' . (int) (bool) $shipping;
        $prior = $target[$key] ?? [0, 0];
        $target[$key] = [$prior[0] + $this->minor(abs((float) $gross)), $prior[1] + $this->minor(abs((float) $net))];
    }

    private function carrierIds(array $options): array
    {
        $carriers = [];
        foreach ($options as $option) {
            $carriers = array_merge($carriers, array_map('intval', explode(',', rtrim($option, ','))));
        }
        $carriers = array_values(array_unique($carriers));
        sort($carriers, SORT_NUMERIC);

        return $carriers;
    }

    private function addressAlias(string $attempt): string
    {
        return 'JET ' . substr($attempt, 0, 28);
    }

    private function minor($amount): int
    {
        $amount = JetFinancialRules::number($amount);
        if (abs($amount) > PHP_INT_MAX / 1000000) {
            throw new DomainException('invalid_financial_amount');
        }

        return (int) round($amount * 1000000);
    }
}
