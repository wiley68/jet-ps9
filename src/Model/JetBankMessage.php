<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Category;
use Db;
use DomainException;
use Product;

final class JetBankMessage
{
    private const CUSTOMER_HEADING = 'Данни за потребителя:';
    private const CUSTOMER_FIELDS = ['Собствено име: ', 'Фамилия: ', 'ЕГН: ', 'Телефон за връзка: ', 'Имейл адрес: '];

    public static function validText(#[\SensitiveParameter] $value): bool
    {
        return is_string($value) && preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $value) === 0;
    }

    private static function field(#[\SensitiveParameter] $value): string
    {
        if (!self::validText($value) || str_contains($value, ';')) {
            throw new DomainException('invalid_bank_field');
        }

        return $value;
    }

    private static function catalogField($value): string
    {
        if (!self::validText($value)) {
            throw new DomainException('invalid_bank_field');
        }

        return self::field(str_replace(';', '', $value));
    }

    public static function body($context, string $flow, #[\SensitiveParameter] array $identity, array $lines, float $total, array $calculation, bool $card): string
    {
        $fields = array_map(self::field(...), $identity);
        if ($flow !== 'checkout') {
            // Preserve the standalone serializer's existing escaping for representable values.
            foreach ([0, 1, 3] as $index) {
                $fields[$index] = str_replace(';', '', filter_var(trim($fields[$index]), FILTER_SANITIZE_SPECIAL_CHARS));
            }
            $fields[4] = filter_var($fields[4], FILTER_SANITIZE_EMAIL);
        }

        $body = self::CUSTOMER_HEADING . "\r\n";
        foreach (self::CUSTOMER_FIELDS as $index => $label) {
            $body .= $label . $fields[$index] . ";\r\n";
        }
        $body .= "\r\nДанни за стоката:\r\n";

        foreach ($lines as $line) {
            $id = (int) $line['id_product'];
            $attribute = (int) $line['id_product_attribute'];
            $quantity = (int) $line['cart_quantity'];
            $language = (int) $context->language->id;
            $product = new Product($id, false, $language);
            $categoryId = $flow === 'product' ? $product->id_category_default : $line['id_category_default'];
            $category = new Category((int) $categoryId, $language);
            $name = self::catalogField($product->name === '' ? ' - ' : $product->name);
            $type = self::catalogField($category->name ?: ' - ');
            $variant = self::combination($attribute, $language);
            $unit = $flow === 'product' ? $total / $quantity : round((float) $line['price_wt'], 2);
            $lineTotal = $flow === 'product' ? $total : $quantity * $unit;
            $body .= self::item($type, "($id) " . $name . $variant, $unit, $quantity, $lineTotal);
        }
        if ($card) {
            $body .= self::item('Кредитна Карта', '-', 0.0, 1, 0.0);
        }

        $downPayment = JetFinancialRules::format($calculation['jet_parva']);
        $installment = JetFinancialRules::format($calculation['jet_vnoska']);
        $body .= "Данни за кредита:\r\n";
        $body .= 'Размер на кредита: ' . self::amount($total - (float) $downPayment) . ";\r\n";
        $body .= 'Срок на изплащане в месеца: ' . $calculation['jet_vnoski'] . ";\r\n";
        $body .= 'Месечна вноска: ' . ($flow === 'checkout' ? self::amount((float) $installment) : $installment) . ";\r\n";
        $body .= 'Първоначална вноска: ' . self::amount((float) $downPayment) . ";\r\n";

        return $body;
    }

    private static function combination(int $attribute, int $language): string
    {
        $rows = Db::getInstance()->executeS('SELECT al.name AS attribute_name, pa.id_product_attribute
        FROM ' . _DB_PREFIX_ . 'product_attribute pa
        JOIN ' . _DB_PREFIX_ . 'product_attribute_combination pac ON pa.id_product_attribute = pac.id_product_attribute
        JOIN ' . _DB_PREFIX_ . 'attribute a ON pac.id_attribute = a.id_attribute
        JOIN ' . _DB_PREFIX_ . 'attribute_lang al ON a.id_attribute = al.id_attribute
        WHERE pa.id_product_attribute = ' . $attribute . '
        AND al.id_lang = ' . $language);
        if (!is_array($rows)) {
            throw new DomainException('invalid_bank_field');
        }
        $names = [];
        foreach ($rows as $row) {
            $names[] = self::catalogField($row['attribute_name'] ?? null);
        }

        return $names ? ' - ' . implode(', ', $names) : '';
    }

    private static function item(string $type, string $name, float $unit, int $quantity, float $total): string
    {
        return "Тип стока: $type;\r\n"
            . "Марка: $name;\r\n"
            . 'Единична цена с ДДС: ' . self::amount($unit) . ";\r\n"
            . "Брой стоки: $quantity;\r\n"
            . 'Обща сума с ДДС: ' . self::amount($total) . ";\r\n\r\n";
    }

    private static function amount(float $number): string
    {
        return number_format($number, 2, '.', '');
    }

    /** Return the masked copy and the identifier for residual-disclosure checks. */
    public static function masked(#[\SensitiveParameter] string $body): ?array
    {
        $lines = explode("\r\n", $body, 8);
        if (count($lines) !== 8 || $lines[0] !== self::CUSTOMER_HEADING || $lines[6] !== '') {
            return null;
        }
        foreach (self::CUSTOMER_FIELDS as $index => $label) {
            $line = $lines[$index + 1];
            if (!str_starts_with($line, $label) || !str_ends_with($line, ';') || preg_match('/[\r\n]/', $line)) {
                return null;
            }
        }
        $egn = substr($lines[3], strlen(self::CUSTOMER_FIELDS[2]), -1);
        if (!preg_match('/\A[0-9]{10}\z/', $egn)) {
            return null;
        }
        $lines[3] = 'ЕГН: **********;';
        $masked = implode("\r\n", $lines);

        return str_contains($masked, $egn) ? null : [$masked, $egn];
    }
}
