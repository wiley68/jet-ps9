<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

final class JetButtonDesign
{
    public const DEFAULTS = [
        'jet_button_type' => 'standard',
        'jet_button_scheme' => '0',
        'jet_btn_text' => 'Купи на изплащане с',
        'jet_btn_text_card' => 'На вноски с твоята кредитна карта',
        'jet_btn_logo' => '1',
        'jet_btn_max_width' => '570',
        'jet_btn_round' => '16',
        'jet_btn_font' => '14',
    ];

    public const LIMITS = [
        'jet_btn_max_width' => [30, 1200, '--jet-wide-max-width'],
        'jet_btn_round' => [0, 25, '--jet-wide-radius'],
        'jet_btn_font' => [6, 36, '--jet-wide-font-size'],
    ];

    // Palette values and labels from JET-WOO 2.0.4, Jet_Button_Schemes.
    public const PALETTES = [
        [
            'short' => 'Класик',
            'label' => 'Класик — зелена рамка',
            'background' => '#ffffff',
            'hover' => '#f0fdf4',
            'border' => '#166534',
            'color' => '#166534',
            'color_second' => '#000000',
        ],
        [
            'short' => 'Синьо',
            'label' => 'Синьо — като WooCommerce',
            'background' => '#f6f7f7',
            'hover' => '#e8f4fc',
            'border' => '#2271b1',
            'color' => '#1d2327',
            'color_second' => '#50575e',
        ],
        [
            'short' => 'Тъмно',
            'label' => 'Тъмна тема',
            'background' => '#1e293b',
            'hover' => '#334155',
            'border' => '#475569',
            'color' => '#f8fafc',
            'color_second' => '#94a3b8',
        ],
        [
            'short' => 'Топло',
            'label' => 'Топли акценти',
            'background' => '#fff7ed',
            'hover' => '#ffedd5',
            'border' => '#ea580c',
            'color' => '#9a3412',
            'color_second' => '#7c2d12',
        ],
        [
            'short' => 'Лилав',
            'label' => 'Лилав акцент',
            'background' => '#faf5ff',
            'hover' => '#f3e8ff',
            'border' => '#7c3aed',
            'color' => '#5b21b6',
            'color_second' => '#6d28d9',
        ],
        [
            'short' => 'Роза',
            'label' => 'Розов акцент',
            'background' => '#fff1f2',
            'hover' => '#ffe4e6',
            'border' => '#e11d48',
            'color' => '#881337',
            'color_second' => '#9f1239',
        ],
        [
            'short' => 'Сиво',
            'label' => 'Минимално сиво',
            'background' => '#ffffff',
            'hover' => '#f4f4f5',
            'border' => '#a1a1aa',
            'color' => '#18181b',
            'color_second' => '#71717a',
        ],
    ];

    public const PALETTE_PROPERTIES = [
        'background' => '--jet-wide-bg',
        'hover' => '--jet-wide-hover',
        'border' => '--jet-wide-border',
        'color' => '--jet-wide-color',
        'color_second' => '--jet-wide-color-second',
    ];

    public static function isValid(string $field, mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        return match ($field) {
            'jet_button_type' => in_array($value, ['standard', 'wide'], true),
            'jet_button_scheme' => array_key_exists($value, self::PALETTES),
            'jet_btn_logo' => in_array($value, ['0', '1'], true),
            'jet_btn_text', 'jet_btn_text_card' => strlen($value) <= 65535
                && JetBankMessage::validText($value) && strip_tags($value) === $value,
            default => preg_match('/\A[0-9]{1,10}\z/', $value) === 1
                && $value >= self::LIMITS[$field][0] && $value <= self::LIMITS[$field][1],
        };
    }

    /** Read safely before the first save on an existing installation. */
    public static function read(callable $get): array
    {
        $values = [];
        foreach (self::DEFAULTS as $field => $default) {
            $value = $get(strtoupper($field));
            if (is_int($value)) {
                $value = (string) $value;
            }
            $values[$field] = self::isValid($field, $value) ? $value : $default;
        }

        return $values;
    }

    public static function style(array $values): string
    {
        $style = self::paletteStyle(self::PALETTES[$values['jet_button_scheme']]);
        foreach (self::LIMITS as $field => [, , $property]) {
            $style .= sprintf('%s:%dpx;', $property, $values[$field]);
        }

        return $style;
    }

    public static function paletteStyle(array $palette): string
    {
        $style = '';
        foreach (self::PALETTE_PROPERTIES as $key => $property) {
            $style .= $property . ':' . $palette[$key] . ';';
        }

        return $style;
    }
}
