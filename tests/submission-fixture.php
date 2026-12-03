<?php

declare(strict_types=1);

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mime\Crypto\DkimSigner;
use Symfony\Component\Mime\Email;

final class FixtureLifecycle
{
    public static array $r1 = [];
    public static array $observedCart = [];
    public static array $changes = [];
    public static array $failure = [
        'claim' => false, 'hook' => false, 'guest' => false, 'address' => false, 'cart_create' => false,
        'cart_update' => false, 'order' => false, 'partial_order' => false, 'wrong_total' => false,
        'wrong_line' => false, 'wrong_state' => false, 'wrong_carrier' => false, 'wrong_currency' => false,
        'shipping_change' => false, 'counter' => false, 'before_dispatch' => false,
        'after_delivery' => false, 'cleanup' => false, 'secondary' => false, 'transport_throws' => false,
        'unavailable' => false,
    ];
    public static bool $split = false;
    public static bool $predictedSplit = false;
    public static array $productCarriers = [1];
    public static array $productLine = [];
    public static array $productTotals = [];
    public static array $orderCarriers = [];
    public static array $r3 = [];
    public static array $mailScript = [];
    public static array $capturedMail = [];
    public static array $smtpConfigured = [];
    private static ?string $lastBankApplication = null;
    private static ?string $lastNoticeApplication = null;
    public static array $delivery = [];
    public static array $secondary = [];
    public static array $mail = [];
    public static ?Closure $duringOrder = null;
    public static ?Closure $duringClaim = null;
    public static array $lastMarker = [];

    public static function changeCart(string $point): void
    {
        $change = self::$r1['change'] ?? [];
        if (($change[0] ?? null) !== $point || self::$changes) {
            return;
        }
        $cart = Cart::$carts[81];
        $field = $change[1];
        self::$changes[] = [$point, $field];
        if (in_array($field, ['quantity', 'combination'], true)) {
            $cart->products = $cart->getProducts(false);
            if ($field === 'quantity') {
                ++$cart->products[0]['cart_quantity'];
                $cart->products[0]['total'] += $cart->products[0]['price'];
                $cart->products[0]['total_wt'] += $cart->products[0]['price_wt'];
                $cart->total += $cart->products[0]['price_wt'];
            } else {
                $cart->products[0]['id_product_attribute'] = 702;
            }
        } elseif ($field === 'carrier') {
            $cart->id_carrier = 2;
        } elseif ($field === 'tax_address') {
            Address::$taxContext['postcode'] = '2000';
        } elseif ($field === 'comment') {
            self::$r1['text']['comment'] = 'Fixture ' . FIXTURE_EGN;
        } else {
            $type = match ($field) {
                'coupon' => Cart::ONLY_DISCOUNTS, 'shipping' => Cart::ONLY_SHIPPING, 'wrapping' => Cart::ONLY_WRAPPING,
            };
            $cart->totals[$type] = [5.0, 5.0];
            $cart->total += $field === 'coupon' ? -5.0 : 5.0;
            if ($field === 'coupon') {
                $cart->rules[] = ['id_cart_rule' => 72, 'value_real' => 5.0, 'value_tax_exc' => 5.0];
            }
        }
    }

    public static function captureMail(Email $message, Envelope $envelope, string $transport): ?object
    {
        // Find the active row, including when a second application has already been claimed.
        $active = array_filter(Db::$submissions, static fn (array $row): bool => in_array($row['state'], ['dispatching', 'notifying'], true));
        $row = end($active);
        if (!$row || !$row['order_ids'] || ($row['state'] === 'dispatching' && !$row['bank_number'])) {
            throw new LogicException('Mail preceded durable order reconciliation or reservation.');
        }
        $bank = $row['state'] === 'dispatching';
        if ($bank && self::$lastBankApplication !== $row['attempt_key']) {
            self::$lastBankApplication = $row['attempt_key'];
            self::$delivery[] = ['order_ids' => $row['order_ids'], 'number' => $row['bank_number']];
        } elseif (!$bank && self::$lastNoticeApplication !== $row['attempt_key']) {
            self::$lastNoticeApplication = $row['attempt_key'];
            self::$secondary[] = [$row['delivery'], json_decode($row['order_ids'], true, 16, JSON_THROW_ON_ERROR)];
        }
        $recipient = $message->recipient->getAddress();
        $script = self::$mailScript[$recipient] ?? 'accepted';
        if (($bank && self::$failure['transport_throws']) || (!$bank && self::$failure['secondary'])) {
            $script = 'uncertain';
        }
        $mime = $message->toString();
        [$headers, $encoded] = explode("\r\n\r\n", $mime, 2);
        $body = base64_decode($encoded, true);
        if ($bank && $script === 'accepted') {
            Mail::$bankMessages[] = ['subject' => $message->subject, 'body' => $body];
        }
        Mail::$recipients[] = $recipient;
        self::$capturedMail[] = [
            'address' => $recipient, 'envelope' => array_map(static fn ($address): string => $address->getAddress(), $envelope->recipients),
            'sender' => $envelope->sender->getAddress(), 'senderName' => $message->sender->getName(),
            'subject' => $message->subject, 'body' => $body, 'headers' => $headers, 'mime' => $mime,
            'bank' => $bank, 'transport' => $transport, 'signed' => DkimSigner::$signed,
            'cookieCart' => Module::$fixtureModule->context->cookie->id_cart ?? null,
        ];

        return match ($script) {
            'accepted' => new stdClass(),
            'failed' => throw new UnexpectedResponseException('synthetic RCPT refused', 550),
            'uncertain' => throw new TransportException('synthetic timeout after DATA'),
            'smtp_start_failure' => throw new TransportException('synthetic TLS connection refusal before DATA'),
            'unknown_reply' => throw new UnexpectedResponseException('synthetic missing reply', 0),
            'null' => null,
            'pre_data' => self::rejectInTlsGuard(),
            default => throw new LogicException('Unexpected fixture script.'),
        };
    }

    private static function rejectInTlsGuard(): never
    {
        require_once dirname(__DIR__) . '/src/Model/JetTlsSmtpTransport.php';
        $transport = new \PrestaShop\Module\CreditJet\Model\JetTlsSmtpTransport('smtp.example.invalid', 587);
        $transport->executeCommand("MAIL FROM:<merchant@example.invalid>\r\n", [250]);
        throw new LogicException('TLS guard did not refuse the synthetic cleartext envelope.');
    }

    public static function validateOrder(PaymentModule $module, array $arguments): bool
    {
        [$cartId, $state, $paid, $method, , $vars, $currency, , $secureKey, $shop, $reference] = $arguments;
        if (self::$failure['order']) return false;
        $cart = Cart::$carts[$cartId];
        if ($cart->orderExists() || $secureKey !== $cart->secure_key) return false;
        $rows = $cart->getProducts(false);
        $options = $cart->getDeliveryOption();
        $option = $options[$cart->id_address_delivery] ?? '';
        $carrier = (int) explode(',', $option)[0];
        $split = self::$split || $cart->getNbOfPackages() > 1;
        $groups = $split ? array_map(static fn (array $row): array => [$row], $rows) : [$rows];
        foreach ($groups as $index => $group) {
            $id = max([90, ...array_keys(Order::$records)]) + 1;
            $record = [
                'id_cart' => $cartId, 'id_shop' => (int) $shop->id, 'id_customer' => $cart->id_customer, 'id_currency' => $currency,
                'id_address_invoice' => $cart->id_address_invoice, 'id_address_delivery' => $cart->id_address_delivery,
                'id_carrier' => $cart->virtual ? 0 : $carrier + (int) self::$failure['wrong_carrier'],
                'reference' => $reference, 'module' => 'creditjet', 'id_lang' => $cart->id_lang, 'payment' => $method,
                'total_paid_real' => $paid,
                'current_state' => self::$failure['wrong_state'] ? 2 : $state, 'valid' => false, 'invoice_number' => 0,
                'delivery_number' => 0, 'payments' => $paid ? [$paid] : [],
                'detail' => array_map(static function (array $line): array {
                    return ['product_id' => $line['id_product'], 'product_attribute_id' => $line['id_product_attribute'],
                        'product_quantity' => $line['cart_quantity'] + (int) self::$failure['wrong_line'],
                        'unit_price_tax_incl' => $line['price_wt'], 'unit_price_tax_excl' => $line['price'],
                        'total_price_tax_incl' => $line['total_wt'], 'total_price_tax_excl' => $line['total']];
                }, $group),
                'rules' => !$index ? array_map(static fn (array $rule): array => [
                    'id_cart_rule' => $rule['id_cart_rule'], 'value' => $rule['value_real'], 'value_tax_excl' => $rule['value_tax_exc'],
                    'free_shipping' => $rule['free_shipping'] ?? false,
                ], $cart->rules) : [],
            ];
            $totals = [Cart::BOTH => ['total_paid_tax_incl', 'total_paid_tax_excl'],
                Cart::ONLY_PRODUCTS => ['total_products_wt', 'total_products'],
                Cart::ONLY_DISCOUNTS => ['total_discounts_tax_incl', 'total_discounts_tax_excl'],
                Cart::ONLY_SHIPPING => ['total_shipping_tax_incl', 'total_shipping_tax_excl'],
                Cart::ONLY_WRAPPING => ['total_wrapping_tax_incl', 'total_wrapping_tax_excl']];
            foreach ($totals as $type => [$gross, $net]) {
                foreach ([1 => $gross, 0 => $net] as $withTax => $field) {
                    $total = $cart->getOrderTotal((bool) $withTax, $type);
                    if ($split && in_array($type, [Cart::BOTH, Cart::ONLY_PRODUCTS], true)) {
                        $column = $withTax ? 'total_wt' : 'total';
                        $total = $index ? array_sum(array_column($group, $column))
                            : $total - array_sum(array_column(array_slice($rows, 1), $column));
                    } elseif ($split && $index) {
                        $total = 0.0;
                    }
                    $record[$field] = $total;
                }
            }
            $record['total_paid_tax_incl'] += (int) self::$failure['wrong_total'];
            if (self::$failure['wrong_currency']) $record['id_currency'] = Currency::IDS['USD'];
            Order::$records[$id] = $record;
            if (!$cart->isVirtualCart()) {
                self::$orderCarriers[] = [
                    'id_order' => $id,
                    'id_carrier' => $record['id_carrier'],
                    'shipping_cost_tax_incl' => $record['total_shipping_tax_incl'],
                    'shipping_cost_tax_excl' => $record['total_shipping_tax_excl'],
                ];
            }
            PaymentModule::$orders[] = [$cart->id_currency, $currency, (float) $record['total_paid_tax_incl'], $method];
            $module->currentOrder = $id;
            $vars['{id_order}'] = $id;
            self::$lastMarker = $vars;
            self::mail($module, 'order_conf', $vars, (int) $shop->id);
            if (self::$duringOrder) (self::$duringOrder)($module, $vars, (int) $shop->id);
            if (self::$failure['partial_order']) throw new RuntimeException('fixture order interrupted after writes');
        }

        if (isset(self::$r3['shipping'])) {
            self::changeShipping(self::$r3['shipping']);
        }

        return true;
    }

    public static function changeShipping(string $change): void
    {
        switch ($change) {
            case 'missing':
                array_shift(self::$orderCarriers);
                break;
            case 'carrier':
                self::$orderCarriers[0]['id_carrier'] = 999;
                break;
            case 'gross':
                self::$orderCarriers[0]['shipping_cost_tax_incl'] += 1;
                break;
            case 'net':
                self::$orderCarriers[0]['shipping_cost_tax_excl'] += 1;
                break;
            case 'association':
                self::$orderCarriers[0]['id_order'] = 999;
                break;
            case 'duplicate':
                self::$orderCarriers[] = self::$orderCarriers[0];
                break;
            case 'unexpected':
                self::$orderCarriers[] = [
                    'id_order' => array_key_first(Order::$records), 'id_carrier' => 1,
                    'shipping_cost_tax_incl' => 0, 'shipping_cost_tax_excl' => 0,
                ];
                break;
            case 'offsetting':
            case 'coordinated_offsetting':
                foreach (['shipping_cost_tax_incl', 'shipping_cost_tax_excl'] as $field) {
                    self::$orderCarriers[0][$field] -= 1;
                    self::$orderCarriers[1][$field] += 1;
                }
                if ($change === 'coordinated_offsetting') {
                    foreach (self::$orderCarriers as $carrier) {
                        $order = &Order::$records[$carrier['id_order']];
                        foreach (['incl', 'excl'] as $tax) {
                            $shippingField = 'total_shipping_tax_' . $tax;
                            $amount = $carrier['shipping_cost_tax_' . $tax];
                            $order['total_paid_tax_' . $tax] += $amount - $order[$shippingField];
                            $order[$shippingField] = $amount;
                        }
                        unset($order);
                    }
                }
                break;
            default:
                throw new LogicException('Unknown shipping fixture change.');
        }
    }

    public static function splitPersistedOrder(): void
    {
        $id = array_key_first(Order::$records);
        $first = &Order::$records[$id];
        $second = $first;
        $line = array_pop($first['detail']);
        $second['detail'] = [$line];
        $second['rules'] = [];
        foreach ([
            'total_price_tax_incl' => ['total_paid_tax_incl', 'total_products_wt'],
            'total_price_tax_excl' => ['total_paid_tax_excl', 'total_products'],
        ] as $detail => $fields) {
            foreach ($fields as $field) {
                $second[$field] = $line[$detail];
                $first[$field] -= $line[$detail];
            }
        }
        foreach (['shipping', 'discounts', 'wrapping'] as $component) {
            foreach (['incl', 'excl'] as $tax) {
                $second['total_' . $component . '_tax_' . $tax] = 0.0;
            }
        }
        Order::$records[$id + 1] = $second;
        self::$orderCarriers[] = [
            'id_order' => $id + 1,
            'id_carrier' => $second['id_carrier'],
            'shipping_cost_tax_incl' => 0.0,
            'shipping_cost_tax_excl' => 0.0,
        ];
    }

    public static function mail(Creditjet $module, string $template, array $variables, int $shop): void
    {
        $allowed = $module->hookActionEmailSendBefore(['template' => $template, 'templateVars' => $variables, 'idShop' => $shop]);
        self::$mail[] = [$template, $allowed];
    }
}
