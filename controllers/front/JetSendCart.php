<?php

use PrestaShop\Module\CreditJet\Model\JetBasketEligibility;
use PrestaShop\Module\CreditJet\Model\JetFinancialRules;
use PrestaShop\Module\CreditJet\Model\JetAdminShopScope;
use PrestaShop\Module\CreditJet\Model\JetRequestIntegrity;
use PrestaShop\Module\CreditJet\Model\JetVerifiedOffer;
use PrestaShop\Module\CreditJet\Model\JetApplicationCustomer;
use PrestaShop\Module\CreditJet\Model\JetBankMessage;
use PrestaShop\Module\CreditJet\Model\JetSubmissionLog;

/**
 * CreditJet Send Cart Front Controller
 *
 * Handles AJAX requests for sending cart data and creating credit applications.
 * This controller processes credit requests from the frontend, validates input,
 * generates email notifications, and creates orders for credit applications.
 *
 * Provides functionality for both regular credit and credit card payment requests,
 * including customer data collection, product information processing, and order creation.
 *
 * @extends ModuleFrontController
 */
class CreditJetJetSendCartModuleFrontController extends ModuleFrontController
{

    /**
     * Process AJAX request for credit application submission
     *
     * Handles the complete credit application flow including:
     * - Security validation (AJAX requests only, CSRF protection)
     * - Input sanitization for customer and credit data
     * - Email content generation with customer and product details
     * - Email sending to administrators and PB Personal Finance
     * - Cart creation and order processing for successful applications
     * - JSON response generation for frontend feedback
     *
     * Supports both regular credit and credit card applications with different
     * processing logic and email content generation.
     *
     * Expected input parameters include customer info (name, email, EGN, phone),
     * credit details (amounts, installments, down payment), and product information.
     *
     * @return void Outputs JSON response and terminates execution
     */
    public function initContent()
    {
        try {
            $request = JetRequestIntegrity::accept($this->context, 'submit.cart');
            $lifecycle = $this->module->submissionLifecycle();
            $existing = $lifecycle->replay($this->context, 'cart', $request);
            if ($existing !== null) {
                Creditjet::respondStandaloneSubmission($existing);
            }
            $cart = $this->context->cart ?? null;
            $eurCurrencyId = Creditjet::getEurCartCurrencyId($this->context, $cart);
            if ($eurCurrencyId === null) {
                throw new DomainException('non_eur_currency');
            }
            JetAdminShopScope::requireFinancing((int) $this->context->shop->id);
            if ((int) Configuration::get('JET_CART_SHOW') === 0) {
                throw new DomainException('financing_unavailable');
            }
            $jet_card = JetFinancialRules::card($request['jet_card'] ?? null);
            $basket = JetBasketEligibility::fromCart($cart);
            $calculation = $basket->validateSubmission($jet_card, $request['jet_vnoski'] ?? null, $request['jet_parva'] ?? null,
                $request['jet_vnoska'] ?? null, $request['jet_priceall'] ?? null, $request['jet_source'] ?? null);
            $source = JetVerifiedOffer::cartSource($this->context, $cart, $basket);
            JetVerifiedOffer::verify($this->context, 'cart', $jet_card, $request, $source, $calculation);
            $jet_egn = JetApplicationCustomer::standalone($this->context, $request);
        } catch (DomainException $error) {
            JetSubmissionLog::rejected($this->context, 'cart', $error);
            $code = $error->getMessage();
            Creditjet::rejectFinancing($code, ['message' => JetApplicationCustomer::message($code) ?? JetBasketEligibility::message($code)]);
        } catch (Throwable $error) {
            JetSubmissionLog::rejected($this->context, 'cart', $error);
            Creditjet::rejectFinancing('submission_storage_error');
        }

        try {
            $body = JetBankMessage::body($this->context, 'cart', [
                $request['jet_name'], $request['jet_lastname'], $jet_egn, $request['jet_phone'], $request['jet_email'],
            ], $basket->products, $basket->amount, $calculation, $jet_card);
            $result = $lifecycle->submit($this->context, 'cart', $jet_card, $request, $source, $body, $eurCurrencyId, $jet_egn, basket: $basket);
            Creditjet::respondStandaloneSubmission($result);
        } catch (DomainException $error) {
            JetSubmissionLog::rejected($this->context, 'cart', $error);
            Creditjet::rejectFinancing($error->getMessage());
        } catch (Throwable $error) {
            JetSubmissionLog::rejected($this->context, 'cart', $error);
            Creditjet::rejectFinancing('submission_storage_error');
        }
    }
}
