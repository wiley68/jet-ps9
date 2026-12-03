<?php

use PrestaShop\Module\CreditJet\Model\JetAdminShopScope;
use PrestaShop\Module\CreditJet\Model\JetBasketEligibility;
use PrestaShop\Module\CreditJet\Model\JetFinancialRules;
use PrestaShop\Module\CreditJet\Model\JetRequestIntegrity;
use PrestaShop\Module\CreditJet\Model\JetVerifiedOffer;

class CreditJetJetCalculateModuleFrontController extends ModuleFrontController
{
    /** Quote the selected scheme using native PrestaShop EUR prices. */
    public function initContent()
    {
        try {
            $json = $this->quote();
        } catch (DomainException $error) {
            Creditjet::rejectFinancing($error->getMessage(), ['message' => JetBasketEligibility::message($error->getMessage())]);
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        die(json_encode($json));
    }

    public function quote(?int $now = null): array
    {
        $context = $_POST['jet_context'] ?? null;
        if (!in_array($context, ['product', 'cart', 'checkout'], true)) {
            throw new DomainException('invalid_offer_context');
        }
        $request = JetRequestIntegrity::accept($this->context, 'calculate.' . $context);

        $productPreview = $context === 'product';
        $cart = $this->context->cart ?? null;
        $currency = $productPreview ? Creditjet::getEurCurrencyId($this->context) : Creditjet::getEurCartCurrencyId($this->context, $cart);
        if ($currency === null) {
            throw new DomainException('non_eur_currency');
        }
        JetAdminShopScope::requireFinancing((int) $this->context->shop->id);

        $basket = null;
        if ($productPreview) {
            $selection = JetVerifiedOffer::productSelection($request);
            $jet_product_id = $selection[0];
            $pricing = Creditjet::getProductPricing($this->context, ...$selection);
            $jet_priceall = $pricing['amount'] ?? null;
        } else {
            $basket = JetBasketEligibility::fromCart($cart);
            $jet_priceall = $basket->amount;
        }

        if ($jet_priceall === null || !is_finite($jet_priceall) || $jet_priceall <= 0) {
            throw new DomainException('invalid_financial_source');
        }

        $allowedTerms = JetFinancialRules::allowedTerms($jet_priceall);
        try {
            $discovery = $request['jet_basket_discovery'] ?? null;
            if ($discovery !== null) {
                if ($basket === null || !in_array($discovery, ['1', 1], true)) {
                    throw new DomainException('invalid_financial_source');
                }
                $schemes = $context === 'cart' && ((int) Configuration::get('JET_CART_SHOW') === 0 || (int) Configuration::get('JET_STATUS_IN') !== 1)
                    ? ['jet' => null, 'jet_card' => null] : $basket->initialSchemes();
                foreach ($schemes as &$scheme) {
                    if ($scheme && $scheme['valid']) {
                        $scheme['calculation'] = JetBasketEligibility::formatCalculation($scheme['calculation']);
                    }
                }
                unset($scheme);
                return [
                    'success' => 'success', 'jet_schemes' => $schemes, 'jet_source' => $basket->fingerprint(),
                    'jet_priceall' => JetFinancialRules::format($basket->amount), 'jet_allowed_terms' => $allowedTerms,
                ];
            }

            if ($context === 'cart' && (int) Configuration::get('JET_CART_SHOW') === 0) {
                throw new DomainException('financing_unavailable');
            }
            $card = JetFinancialRules::card($request['jet_card'] ?? '0');
            $term = $request['jet_vnoski'] ?? '';
            if ($term === '' || ($productPreview && empty($term))) {
                $term = JetFinancialRules::initialTerm($jet_priceall, Configuration::get('JET_VNOSKI_DEFAULT'));
            }

            $initial = $request['jet_parva'] ?? 0;
            if ($basket !== null) {
                $basket->assertCurrent($request['jet_expected_source'] ?? null, 'stale_cart_source');
                $calculation = JetVerifiedOffer::basketCalculation($basket, $card, $term, $initial);
                $alternative = $basket->check(!$card, $term, $initial)['calculation'];
            } else {
                [$terms, $rates] = JetFinancialRules::termsWithRates($jet_priceall, $initial, $term, (string) $jet_product_id);
                $rate = $rates[$card ? 'jet_purcent_card' : 'jet_purcent'];
                $calculation = JetFinancialRules::calculate($terms, $rate, false) + ['jet_rate' => (float) $rate];
                $alternative = null;
                $alternativeRate = $rates[$card ? 'jet_purcent' : 'jet_purcent_card'];
                if ($alternativeRate !== null) {
                    try {
                        $alternative = JetFinancialRules::calculate($terms, $alternativeRate, false);
                    } catch (DomainException $error) {
                        // The selected Product quote remains usable.
                    }
                }
            }
        } catch (DomainException $error) {
            $code = $error->getMessage();
            return ['success' => 'unsuccess', 'code' => $code,
                'jet_allowed_terms' => $allowedTerms,
                'message' => JetBasketEligibility::message($code),
            ] + ($basket === null ? [] : ['jet_priceall' => JetFinancialRules::format($basket->amount), 'jet_source' => $basket->fingerprint()]);
        }

        $eligible = JetFinancialRules::isEligibleInstallment($calculation['jet_vnoska']);
        $json = [
            'success' => 'success',
            'jet_show_button' => true,
            'jet_eligible' => $eligible,
            'jet_allowed_terms' => $allowedTerms,
            'message' => $eligible ? '' : JetFinancialRules::message('installment_below_minimum'),
        ] + JetBasketEligibility::formatCalculation($calculation);
        $json[$card ? 'jet_vnoska_card' : 'jet_vnoska_regular'] = $json['jet_vnoska'];
        if ($alternative !== null) {
            $json[$card ? 'jet_vnoska_regular' : 'jet_vnoska_card'] = JetFinancialRules::format($alternative['jet_vnoska']);
        }
        if ($basket !== null) {
            $json['jet_source'] = $basket->fingerprint();
        }
        if ($eligible) {
            $source = $basket === null ? JetVerifiedOffer::productDigest($this->context, $selection, $pricing)
                : JetVerifiedOffer::cartSource($this->context, $cart, $basket);
            $json += JetVerifiedOffer::issue($this->context, $context, $card, $source, $calculation, $request['jet_submission_id'] ?? null, $now);
        }

        return $json;
    }
}
