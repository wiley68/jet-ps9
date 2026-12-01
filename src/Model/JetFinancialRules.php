<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Configuration;
use DomainException;

final class JetFinancialRules
{
    public const MIN_PRINCIPAL = 75.00;
    public const MIN_INSTALLMENT = 10.00;
    public const DEFAULT_TERM = 12;
    public const DEFAULT_REGULAR_RATE = 1.40;
    public const DEFAULT_CARD_RATE = 1.00;
    private const PRECISION = 1.0e-08;
    private const MAX_ITERATIONS = 128;

    public static function number($value): float
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value))
            || (is_string($value) && !preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', trim($value)))
            || !is_finite((float) $value)) {
            throw new DomainException('invalid_number');
        }

        return (float) $value;
    }

    public static function money($value): float
    {
        $number = self::number($value);
        if (abs($number - (float) self::format($number)) > self::PRECISION) {
            throw new DomainException('invalid_money_precision');
        }

        return $number;
    }

    public static function positiveInteger($value): int
    {
        if ((!is_int($value)
                && !(is_float($value) && is_finite($value) && floor($value) === $value)
                && !(is_string($value) && preg_match('/^[0-9]+$/D', $value)))
            || (float) $value <= 0 || (float) $value >= PHP_INT_MAX) {
            throw new DomainException('invalid_integer');
        }

        return (int) $value;
    }

    public static function format(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    public static function minimumPrincipal($configured): float
    {
        return $configured === false || $configured === '' ? self::MIN_PRINCIPAL : max(self::MIN_PRINCIPAL, self::money($configured));
    }

    public static function allowedTerms(float $amount): array
    {
        $terms = [3, 6, 9, 10, 12];
        if ($amount >= 201.00) {
            $terms = array_merge($terms, [15, 18, 24]);
        }
        if ($amount >= 301.00) {
            $terms = array_merge($terms, [30, 36]);
        }

        return $terms;
    }

    public static function initialTerm(float $amount, $configured): int
    {
        return $amount < 125.00 ? 9 : self::positiveInteger($configured);
    }

    public static function terms($amount, $initial, $term, $configuredMinimum): array
    {
        $amount = self::money($amount);
        $initial = self::money($initial);
        $term = self::positiveInteger($term);
        $principal = $amount - $initial;
        if ($amount <= 0 || $initial < 0 || $principal <= 0) {
            throw new DomainException('invalid_financial_amount');
        }

        // Validate the boundary in cents and retain the unrounded difference for the formula.
        $minimum = self::minimumPrincipal($configuredMinimum);
        $belowMinimum = max($amount, $initial, $minimum) <= PHP_FLOAT_MAX / 100
            ? round($amount * 100) - round($initial * 100) < round($minimum * 100)
            : $principal < $minimum;
        if ($belowMinimum) {
            throw new DomainException('principal_below_minimum');
        }
        if (!in_array($term, self::allowedTerms($amount), true)) {
            throw new DomainException('invalid_financing_term');
        }

        return [
            'jet_priceall' => $amount,
            'jet_parva' => $initial,
            'jet_total_credit_price' => $principal,
            'jet_vnoski' => $term,
        ];
    }

    public static function termsWithRates(float $amount, $initial, $term, string $productKey): array
    {
        if ((int) Configuration::get('JET_STATUS_IN') !== 1) {
            throw new DomainException('financing_unavailable');
        }
        $terms = self::terms($amount, $initial, $term, Configuration::get('JET_MINPRICE'));
        $promotion = JetCreditModel::getPromo($productKey, $terms['jet_vnoski'], $terms['jet_total_credit_price']);
        if (!$promotion['jet_show_button']) {
            throw new DomainException('financing_unavailable');
        }

        return [$terms, $promotion];
    }

    public static function isEligibleInstallment(float $installment): bool
    {
        return is_finite($installment) && (float) self::format($installment) >= self::MIN_INSTALLMENT;
    }

    public static function calculate(array $terms, $rate, bool $requireMinimumInstallment = true): array
    {
        $rate = self::number($rate);
        if ($rate < 0) {
            throw new DomainException('invalid_financial_amount');
        }
        $term = $terms['jet_vnoski'];
        $principal = $terms['jet_total_credit_price'];
        $installment = ($principal / $term) * (1 + ($term * $rate) / 100);
        if (!is_finite($installment) || ($requireMinimumInstallment && !self::isEligibleInstallment($installment))) {
            throw new DomainException('installment_below_minimum');
        }

        $annualRate = self::rate($term, $installment, -1 * $principal) * 12;
        $glp = $annualRate * 100;
        $gpr = (pow(1 + $annualRate / 12, 12) - 1) * 100;
        $total = $installment * $term;
        if (!is_finite($glp) || !is_finite($gpr) || !is_finite($total)) {
            throw new DomainException('invalid_financial_result');
        }

        return $terms + ['jet_vnoska' => $installment, 'jet_obshto' => $total, 'jet_glp' => $glp, 'jet_gpr' => $gpr];
    }

    public static function card($value): bool
    {
        if (!in_array($value, ['0', '1', 0, 1], true)) {
            throw new DomainException('invalid_financing_scheme');
        }
        if ((string) $value === '1' && (int) Configuration::get('JET_CARD_IN') !== 1) {
            throw new DomainException('financing_unavailable');
        }

        return (string) $value === '1';
    }

    public static function validateSubmission(float $amount, $initial, $term, $installment, string $productKey, bool $card): array
    {
        [$terms, $rates] = self::termsWithRates($amount, $initial, $term, $productKey);
        $rate = $rates[$card ? 'jet_purcent_card' : 'jet_purcent'];
        $calculation = self::calculate($terms, $rate);
        if (self::format(self::money($installment)) !== self::format($calculation['jet_vnoska'])) {
            throw new DomainException('stale_financial_values');
        }

        return $calculation + ['jet_rate' => (float) $rate];
    }

    public static function message(string $code): string
    {
        return match ($code) {
            'installment_below_minimum' => 'Минималната месечна вноска е ' . self::format(self::MIN_INSTALLMENT) . ' евро.',
            'principal_below_minimum' => 'Минималният размер на кредита е ' . self::format(self::minimumPrincipal(Configuration::get('JET_MINPRICE'))) . ' евро.',
            'invalid_financing_term' => 'Изберете допустим срок за изплащане.',
            'non_eur_currency', 'non_eur_order_currency' => 'Финансирането е достъпно само в евро.',
            'stale_financial_values', 'stale_financial_products' => 'Цената или избраните опции не могат да бъдат потвърдени. Преизчислете или се свържете с магазина.',
            default => 'Няма актуална потвърдена оферта. Моля, преизчислете условията.',
        };
    }

    // Preserve the existing PS9 RATE iteration and precision.
    public static function rate($nper, $pmt, $pv, $fv = 0.0, $type = 0, $guess = 0.1)
    {
        $rate = $guess;
        $f = exp($nper * log(1 + $rate));
        if (abs($rate) < self::PRECISION) {
            $y = $pv * (1 + $nper * $rate) + $pmt * (1 + $rate * $type) * $nper + $fv;
        } else {
            $y = $pv * $f + $pmt * (1 / $rate + $type) * ($f - 1) + $fv;
        }
        $y0 = $pv + $pmt * $nper + $fv;
        $y1 = $pv * $f + $pmt * (1 / $rate + $type) * ($f - 1) + $fv;
        $i = $x0 = 0.0;
        $x1 = $rate;
        while ((abs($y0 - $y1) > self::PRECISION) && ($i < self::MAX_ITERATIONS)) {
            $rate = ($y1 * $x0 - $y0 * $x1) / ($y1 - $y0);
            $x0 = $x1;
            $x1 = $rate;
            if (abs($rate) < self::PRECISION) {
                $y = $pv * (1 + $nper * $rate) + $pmt * (1 + $rate * $type) * $nper + $fv;
            } else {
                $f = exp($nper * log(1 + $rate));
                $y = $pv * $f + $pmt * (1 / $rate + $type) * ($f - 1) + $fv;
            }
            $y0 = $y1;
            $y1 = $y;
            ++$i;
        }

        return $rate;
    }
}
