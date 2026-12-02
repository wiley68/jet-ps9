<?php

declare(strict_types=1);

// Render the pinned PHP entry points with local WP/WC test doubles.
$woo = dirname(__DIR__, 2) . '/jet-woo';
[$page, $mode] = array_slice($argv, 1);
define('JET_IMAGES_URI', 'woo/images');
require $woo . '/tests/basket-bootstrap.php';

function esc_attr(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_html(mixed $value): string { return esc_attr($value); }
function esc_url(string $value): string { return esc_attr($value); }
function wp_json_encode(mixed $value): string { return json_encode($value, JSON_THROW_ON_ERROR); }
function wpautop(string $text): string { return '<p>' . esc_attr($text) . '</p>'; }
function wptexturize(string $text): string { return $text; }
function wc_get_order_statuses(): array { return ['wc-processing' => 'Processing']; }
function apply_filters(string $name, mixed $value): mixed { return $value; }
function WC(): object { return $GLOBALS['woocommerce']; }
function wc_get_product(int $id = 42): WC_Product { return new WC_Product($id); }
function wc_get_price_including_tax(WC_Product $product): float { return $GLOBALS['amount']; }

class WC_Product
{
    public function __construct(private int $id) {}
    public function get_id(): int { return $this->id; }
}

class WC_Payment_Gateway
{
    public $id, $icon, $has_fields, $method_title, $method_description, $title, $description, $form_fields;
    public function init_settings(): void {}
    public function get_option(string $key, mixed $default = ''): mixed { return $this->form_fields[$key]['default'] ?? $default; }
    public function get_description(): string { return $this->description; }
}

$amount = 439.35;
$woocommerce = (object) ['cart' => new class {
    public function get_total(string $context): float { return $GLOBALS['amount']; }
    public function get_fee_tax(): float { return 0; }
    public function get_cart_hash(): string { return "visual-fixture"; }
    public function get_cart(): array
    {
        return [[
            'product_id' => 42, 'variation_id' => 0, 'quantity' => 1, 'data' => new WC_Product(42),
            'line_subtotal' => $GLOBALS['amount'], 'line_subtotal_tax' => 0,
            'line_total' => $GLOBALS['amount'], 'line_tax' => 0,
        ]];
    }
}];
$basket_options += ['jet_cart_show' => 1, 'jet_vnoska' => 1, 'jet_button_type' => $mode];
if ($page === 'product') {
    jet_credit_button();
} elseif ($page === 'cart') {
    jet_credit_button_cart();
} else {
    require JET_INCLUDES_DIR . '/class-jet-payment-gateway.php';
    require JET_INCLUDES_DIR . '/class-card-jet-payment-gateway.php';
    foreach (['jet' => new Jet_Payment_Gateway(), 'jet_card' => new Jet_Card_Payment_Gateway()] as $channel => $gateway) {
        echo "<div data-reference-channel=\"$channel\" hidden>";
        $gateway->payment_fields();
        echo '</div>';
    }
}
