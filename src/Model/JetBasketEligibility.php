<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Cart;
use CartRule;
use Cache;
use Configuration;
use DomainException;
use Product;

final class JetBasketEligibility
{
    private function __construct(
        public readonly float $amount,
        public readonly float $orderTotal,
        public readonly array $products,
        private readonly array $cartIdentity,
        private readonly array $adjustments,
        public readonly array $nativeRules,
        public readonly array|false $deliveryOptions,
        public readonly bool $virtual
    ) {
    }

    /** Capture the native cart after the effective EUR guard. */
    public static function fromCart(Cart $cart): self
    {
        Cache::clean('Cart::getCartRules_' . (int) $cart->id . '-*');
        Cache::clean('getContextualValue_*');
        CartRule::cleanCache();
        Product::flushPriceCache();
        $products = $cart->getProducts(true);
        $amount = $cart->getOrderTotal(true, Cart::BOTH);
        if (!$products || !is_finite($amount) || $amount <= 0) {
            throw new DomainException('invalid_financial_source');
        }

        $lines = [];
        foreach ($products as $product) {
            JetFinancialRules::positiveInteger($product['id_product'] ?? null);
            JetFinancialRules::positiveInteger($product['cart_quantity'] ?? null);
            $line = [];
            foreach (['id_product', 'id_product_attribute', 'id_customization', 'id_shop', 'id_address_delivery', 'cart_quantity', 'is_gift', 'id_tax_rules_group'] as $field) {
                $line[$field] = (int) ($product[$field] ?? 0);
            }
            foreach (['price', 'price_wt', 'total', 'total_wt', 'rate', 'ecotax'] as $field) {
                $line[$field] = isset($product[$field]) ? self::nativeNumber($product[$field]) : null;
            }
            $lines[] = $line;
        }
        usort($lines, static fn (array $a, array $b): int => $a <=> $b);

        // Native totals already include applicable rules. Capture their identity and
        // the breakdown for refresh checks, without auto-adding rules or rebuilding prices.
        $totals = [];
        foreach ([
            'total' => Cart::BOTH, 'products' => Cart::ONLY_PRODUCTS, 'discounts' => Cart::ONLY_DISCOUNTS,
            'shipping' => Cart::ONLY_SHIPPING, 'wrapping' => Cart::ONLY_WRAPPING,
        ] as $key => $type) {
            $totals[$key] = [
                self::nativeNumber($type === Cart::BOTH ? $amount : $cart->getOrderTotal(true, $type)),
                self::nativeNumber($cart->getOrderTotal(false, $type)),
            ];
        }
        $nativeRules = $cart->getCartRules(CartRule::FILTER_ACTION_ALL, false);
        if (!is_array($nativeRules)) {
            throw new DomainException('invalid_financial_source');
        }
        $rules = [];
        foreach ($nativeRules as $rule) {
            $rules[] = [
                (int) $rule['id_cart_rule'],
                self::nativeNumber($rule['value_real'] ?? 0),
                self::nativeNumber($rule['value_tax_exc'] ?? 0),
                (int) ($rule['reduction_product'] ?? 0),
                (int) ($rule['gift_product'] ?? 0),
                (int) ($rule['gift_product_attribute'] ?? 0),
                (bool) ($rule['free_shipping'] ?? false),
            ];
        }
        $options = json_decode((string) ($cart->delivery_option ?? ''), true);
        if (is_array($options)) {
            ksort($options, SORT_NUMERIC);
        }
        $virtual = $cart->isVirtualCart();
        $deliveryOptions = $virtual ? [] : $cart->getDeliveryOption(null, !empty($cart->delivery_option), false);
        if (is_array($deliveryOptions)) {
            ksort($deliveryOptions, SORT_NUMERIC);
        } else {
            $deliveryOptions = false;
        }
        $identity = [
            (int) $cart->id, (int) $cart->id_currency, (int) $cart->id_shop,
            (int) ($cart->id_carrier ?? 0), $options ?? (string) ($cart->delivery_option ?? ''),
            (bool) ($cart->gift ?? false), $deliveryOptions,
            $lines,
        ];

        return new self(round($amount, 2), $amount, $products, $identity, ['totals' => $totals, 'cart_rules' => $rules],
            $nativeRules, $deliveryOptions, $virtual);
    }

    public function nativeTotals(): array
    {
        return $this->adjustments['totals'];
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->cartIdentity, $this->adjustments], JSON_THROW_ON_ERROR));
    }

    private static function nativeNumber($value): string
    {
        return sprintf('%.12F', JetFinancialRules::number($value));
    }

    public function check(bool $card, $term, $initial = 0): array
    {
        $result = ['valid' => false, 'reason' => 'financial_constraint', 'constraint' => null, 'percent' => null, 'calculation' => null];
        try {
            if ((int) Configuration::get('JET_STATUS_IN') !== 1 || ($card && (int) Configuration::get('JET_CARD_IN') !== 1)) {
                throw new DomainException('financing_unavailable');
            }
            $initial = JetFinancialRules::money($initial);
            $term = JetFinancialRules::positiveInteger($term);
            $principal = $this->amount - $initial;
            if ($initial < 0 || $principal <= 0) {
                throw new DomainException('invalid_financial_amount');
            }
            if (!in_array($term, JetFinancialRules::allowedTerms($this->amount), true)) {
                throw new DomainException('invalid_financing_term');
            }

            $percent = null;
            $different = false;
            foreach ($this->products as $product) {
                $promo = JetCreditModel::getPromo((string) (int) $product['id_product'], $term, round($principal, 2));
                if (!$promo['jet_show_button']) {
                    $result['reason'] = 'excluded';
                    return $result;
                }
                $rate = JetFinancialRules::number($promo[$card ? 'jet_purcent_card' : 'jet_purcent']);
                if ($rate < 0) {
                    throw new DomainException('invalid_financial_amount');
                }
                $current = JetFinancialRules::format($rate);
                $percent ??= $current;
                $different = $different || $percent !== $current;
            }
            if ($different) {
                $result['reason'] = 'different_rates';
                return $result;
            }

            $terms = JetFinancialRules::terms($this->amount, $initial, $term, Configuration::get('JET_MINPRICE'));
            return [
                'valid' => true, 'reason' => 'valid', 'constraint' => null, 'percent' => $percent,
                'calculation' => JetFinancialRules::calculate($terms, $percent),
            ];
        } catch (DomainException $error) {
            $result['constraint'] = $error->getMessage();
            return $result;
        }
    }

    public function initial(bool $card): array
    {
        try {
            $preferred = JetFinancialRules::initialTerm($this->amount, Configuration::get('JET_VNOSKI_DEFAULT'));
        } catch (DomainException $error) {
            $preferred = null;
        }
        $result = $this->check($card, $preferred);
        if ($result['valid']) {
            return $result;
        }
        foreach (JetFinancialRules::allowedTerms($this->amount) as $term) {
            if ($term === $preferred) {
                continue;
            }
            $result = $this->check($card, $term);
            if ($result['valid']) {
                return $result;
            }
        }
        $result['reason'] = 'no_scheme';
        return $result;
    }

    public function initialSchemes(): array
    {
        return [
            'jet' => $this->initial(false),
            'jet_card' => (int) Configuration::get('JET_CARD_IN') === 1 ? $this->initial(true) : null,
        ];
    }

    public function assertCurrent($source, string $reason = 'stale_financial_values'): void
    {
        if ($source !== null && (!is_string($source) || !hash_equals($this->fingerprint(), $source))) {
            throw new DomainException($reason);
        }
    }

    public function validateSubmission(bool $card, $term, $initial, $installment, $amount, $source): array
    {
        $scheme = $this->check($card, $term, $initial);
        $calculation = self::calculation($scheme);
        $this->assertCurrent($source);
        if (JetFinancialRules::money($amount) !== $this->amount
            || JetFinancialRules::format(JetFinancialRules::money($installment)) !== JetFinancialRules::format($calculation['jet_vnoska'])) {
            throw new DomainException('stale_financial_values');
        }

        return $calculation + ['jet_rate' => (float) $scheme['percent']];
    }

    public static function calculation(array $scheme): array
    {
        if (!$scheme['valid']) {
            throw new DomainException($scheme['constraint'] ?? $scheme['reason']);
        }
        return $scheme['calculation'];
    }

    public static function formatCalculation(array $calculation): array
    {
        foreach ($calculation as $field => $value) {
            $calculation[$field] = $field === 'jet_vnoski' ? (string) $value : JetFinancialRules::format($value);
        }
        return $calculation;
    }

    public static function message(string $code): string
    {
        return in_array($code, ['different_rates', 'excluded'], true) ? '' : JetFinancialRules::message($code);
    }
}
