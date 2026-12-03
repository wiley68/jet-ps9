<?php

use PrestaShop\Module\CreditJet\Model\JetFinancialRules;
use PrestaShop\Module\CreditJet\Model\JetAdminShopScope;
use PrestaShop\Module\CreditJet\Model\JetRequestIntegrity;
use PrestaShop\Module\CreditJet\Model\JetVerifiedOffer;
use PrestaShop\Module\CreditJet\Model\JetApplicationCustomer;
use PrestaShop\Module\CreditJet\Model\JetBankMessage;
use PrestaShop\Module\CreditJet\Model\JetSubmissionLog;

/**
 * CreditJet Send Front Controller
 *
 * Handles AJAX requests for sending single product credit applications.
 * This controller processes credit requests for individual products from the frontend,
 * validates input, generates email notifications, and creates orders for credit applications.
 *
 * Similar to JetSendCart but focused on single product purchases rather than entire carts.
 * Supports both regular credit and credit card payment requests.
 *
 * @property \Cart $cart
 * @property \Currency $currency
 * @property \Language $language
 * @property \Country $country
 * @property \Order $order
 *
 * @method static \Module getInstanceByName(string $module_name)
 *
 * @extends ModuleFrontController
 */
class CreditJetJetSendModuleFrontController extends ModuleFrontController
{

    /**
     * Process AJAX request for single product credit application
     *
     * Handles credit application submission for individual products including:
     * - Security validation (AJAX requests only, CSRF protection)
     * - Input sanitization for customer and credit data
     * - Product information retrieval and formatting
     * - Email content generation with customer and single product details
     * - Email sending to administrators and PB Personal Finance
     * - Cart creation and order processing for successful applications
     * - JSON response generation for frontend feedback
     *
     * Supports both regular credit and credit card applications.
     * Creates a cart with a single product for order processing.
     *
     * Expected input parameters include customer info, credit details,
     * and single product information (ID, quantity, attributes).
     *
     * @return void Outputs JSON response and terminates execution
     */
    public function initContent()
    {
        try {
            $request = JetRequestIntegrity::accept($this->context, 'submit.product');
            $lifecycle = $this->module->submissionLifecycle();
            $existing = $lifecycle->replay($this->context, 'product', $request);
            if ($existing !== null) {
                Creditjet::respondStandaloneSubmission($existing);
            }
            $eurCurrencyId = Creditjet::getEurCurrencyId($this->context);
            if ($eurCurrencyId === null) {
                throw new DomainException('non_eur_currency');
            }
            JetAdminShopScope::requireFinancing((int) $this->context->shop->id);
            [$jet_product_id, $jet_product_attribute_id, $jet_quantity] = $selection = JetVerifiedOffer::productSelection($request);
            $pricing = Creditjet::getProductPricing($this->context, ...$selection);
            $jet_priceall = $pricing['amount'] ?? null;
            if ($jet_priceall === null || !Creditjet::matchesPrice($request['jet_priceall'] ?? null, $jet_priceall)) {
                throw new DomainException('stale_financial_values');
            }
            $jet_card = JetFinancialRules::card($request['jet_card'] ?? null);
            $calculation = JetFinancialRules::validateSubmission($jet_priceall, $request['jet_parva'] ?? null,
                $request['jet_vnoski'] ?? null, $request['jet_vnoska'] ?? null, (string) $jet_product_id, $jet_card);
            $source = JetVerifiedOffer::productDigest($this->context, $selection, $pricing);
            JetVerifiedOffer::verify($this->context, 'product', $jet_card, $request, $source, $calculation);
            $jet_egn = JetApplicationCustomer::standalone($this->context, $request);
        } catch (DomainException $error) {
            JetSubmissionLog::rejected($this->context, 'product', $error);
            $code = $error->getMessage();
            Creditjet::rejectFinancing($code, ['message' => JetApplicationCustomer::message($code) ?? JetFinancialRules::message($code)]);
        } catch (Throwable $error) {
            JetSubmissionLog::rejected($this->context, 'product', $error);
            Creditjet::rejectFinancing('submission_storage_error');
        }

        try {
            $body = JetBankMessage::body($this->context, 'product', [
                $request['jet_name'], $request['jet_lastname'], $jet_egn, $request['jet_phone'], $request['jet_email'],
            ], [[
                'id_product' => $jet_product_id, 'id_product_attribute' => $jet_product_attribute_id, 'cart_quantity' => $jet_quantity,
            ]], $jet_priceall, $calculation, $jet_card);
            $result = $lifecycle->submit($this->context, 'product', $jet_card, $request, $source, $body, $eurCurrencyId,
                $jet_egn, ['selection' => $selection, 'pricing' => $pricing]);
            Creditjet::respondStandaloneSubmission($result);
        } catch (DomainException $error) {
            JetSubmissionLog::rejected($this->context, 'product', $error);
            Creditjet::rejectFinancing($error->getMessage());
        } catch (Throwable $error) {
            JetSubmissionLog::rejected($this->context, 'product', $error);
            Creditjet::rejectFinancing('submission_storage_error');
        }
    }
}
