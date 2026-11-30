<?php

use PrestaShop\Module\CreditJet\Model\JetFinancialRules;

class CreditJetJetCalculateModuleFrontController extends ModuleFrontController
{
    /** Quote the selected scheme using native PrestaShop EUR prices. */
    public function initContent()
    {
        // Security check - only allow AJAX requests
        if (!$this->isXmlHttpRequest()) {
            die('Forbidden - AJAX requests only');
        }

        // CSRF protection - use general token for AJAX
        $csrf_token = \Tools::getToken();
        if (!Tools::isSubmit('jet_token') || Tools::getValue('jet_token') !== $csrf_token) {
            die('CSRF protection - invalid token');
        }

        $context = Tools::getValue('jet_context');
        if (!in_array($context, ['product', 'cart', 'checkout'], true)) {
            Creditjet::rejectFinancing('invalid_financial_source');
        }

        if ($context === 'product') {
            if (Creditjet::getEurCurrencyId($this->context) === null) {
                Creditjet::rejectFinancing('non_eur_currency');
            }
            $jet_product_id = (int) filter_var(Tools::getValue('jet_product_id'), FILTER_VALIDATE_INT);
            $combinationId = filter_var(Tools::getValue('jet_product_attribute_id', 0), FILTER_VALIDATE_INT);
            $quantity = (int) filter_var(Tools::getValue('jet_quantity', 1), FILTER_VALIDATE_INT);
            $jet_priceall = $combinationId === false ? null : Creditjet::getProductAmount($this->context, $jet_product_id, $combinationId, $quantity);
        } else {
            $cart = $this->context->cart ?? null;
            if (Creditjet::getEurCartCurrencyId($this->context, $cart) === null) {
                Creditjet::rejectFinancing('non_eur_currency');
            }
            $jet_product_id = implode('_', array_column($cart->getProducts(true), 'id_product'));
            $jet_priceall = $jet_product_id === '' ? null : round((float) $cart->getOrderTotal(true, Cart::BOTH), 2);
        }

        if ($jet_priceall === null || !is_finite($jet_priceall) || $jet_priceall <= 0) {
            Creditjet::rejectFinancing('invalid_financial_source');
        }

        parent::initContent();

        $allowedTerms = JetFinancialRules::allowedTerms($jet_priceall);
        $productPreview = $context === 'product';
        try {
            $card = JetFinancialRules::card(Tools::getValue('jet_card', '0'));
            $term = Tools::getValue('jet_vnoski', '');
            if ($term === '' || ($productPreview && empty($term))) {
                $term = JetFinancialRules::initialTerm($jet_priceall, Configuration::get('JET_VNOSKI_DEFAULT'));
            }

            [$terms, $rates] = JetFinancialRules::termsWithRates(
                $jet_priceall,
                Tools::getValue('jet_parva', 0),
                $term,
                (string) $jet_product_id
            );
            $calculation = JetFinancialRules::calculate($terms, $rates[$card ? 'jet_purcent_card' : 'jet_purcent'], !$productPreview);
        } catch (DomainException $error) {
            Creditjet::rejectFinancing($error->getMessage(), [
                'jet_allowed_terms' => $allowedTerms,
                'message' => JetFinancialRules::message($error->getMessage()),
            ]);
        }

        $eligible = JetFinancialRules::isEligibleInstallment($calculation['jet_vnoska']);
        $json = [
            'success' => 'success',
            'jet_show_button' => true,
            'jet_eligible' => $eligible,
            'jet_allowed_terms' => $allowedTerms,
            'message' => $eligible ? '' : JetFinancialRules::message('installment_below_minimum'),
        ];
        foreach ($calculation as $field => $value) {
            $json[$field] = $field === 'jet_vnoski' ? (string) $value : JetFinancialRules::format($value);
        }
        $json[$card ? 'jet_vnoska_card' : 'jet_vnoska_regular'] = $json['jet_vnoska'];
        $alternativeRate = $rates[$card ? 'jet_purcent' : 'jet_purcent_card'];
        if ($alternativeRate !== null) {
            try {
                $alternative = JetFinancialRules::calculate($terms, $alternativeRate, !$productPreview);
                $json[$card ? 'jet_vnoska_regular' : 'jet_vnoska_card'] = JetFinancialRules::format($alternative['jet_vnoska']);
            } catch (DomainException $error) {
                // An unavailable alternative must not block the selected calculation.
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        die(json_encode($json));
    }
}
