<?php

use PrestaShop\Module\CreditJet\Model\JetAdminShopScope;
use PrestaShop\Module\CreditJet\Model\JetBasketEligibility;
use PrestaShop\Module\CreditJet\Model\JetFinancialRules;
use PrestaShop\Module\CreditJet\Model\JetRequestIntegrity;
use PrestaShop\Module\CreditJet\Model\JetVerifiedOffer;
use PrestaShop\Module\CreditJet\Model\JetApplicationCustomer;
use PrestaShop\Module\CreditJet\Model\JetBankMessage;
use PrestaShop\Module\CreditJet\Model\JetSubmissionLog;

/**
 * CreditJet Validation Front Controller
 *
 * Handles payment validation and order processing for the CreditJet payment module.
 * This controller processes credit payment requests, validates customer and cart data,
 * creates orders, and sends notification emails to administrators and PB Personal Finance.
 *
 * @property \Creditjet $module Instance of this payment module (validateOrder, currentOrder, …)
 *
 * @extends ModuleFrontController
 */
class CreditJetValidationModuleFrontController extends ModuleFrontController
{
    /**
     * Process credit payment validation and order creation
     *
     * Handles the complete credit payment flow including:
     * - Input sanitization from POST data (regular or card payments)
     * - Context and payment option validation
     * - Customer validation
     * - Order creation through module
     * - Email notification generation with customer and product details
     * - Email sending to administrators and PB Personal Finance
     * - Redirect to order confirmation page
     *
     * Supports both regular credit payments and credit card payments with different
     * input parameters and processing logic.
     *
     * @return void Redirects to order confirmation or back to order step 1 on errors
     *
     * @see FrontController::postProcess()
     */
    public function postProcess()
    {

        try {
            $request = JetRequestIntegrity::accept($this->context, 'submit.checkout');
            $lifecycle = $this->module->submissionLifecycle();
            $existing = $lifecycle->replay($this->context, 'checkout', $request);
            if ($existing !== null) {
                $this->finishSubmission($existing);
                return;
            }
            $cart = $this->context->cart ?? null;
            $eurCurrencyId = Creditjet::getEurCartCurrencyId($this->context, $cart);
            if ($eurCurrencyId === null || !$this->checkIfContextIsValid() || !$this->checkIfPaymentOptionIsAvailable()) {
                Tools::redirect($this->context->link->getPageLink('order', true, (int) $this->context->language->id, ['step' => 1]));
                return;
            }
            JetAdminShopScope::requireFinancing((int) $this->context->shop->id);

            $customer = $this->context->customer;
            $jet_card = JetFinancialRules::card($request['jet_card'] ?? null);
            $prefix = $jet_card ? 'jet_card_' : 'jet_';
            $basket = JetBasketEligibility::fromCart($cart);
            $calculation = $basket->validateSubmission($jet_card, $request[$prefix . 'vnoski_input'] ?? null,
                $request[$prefix . 'parva_input'] ?? null, $request[$prefix . 'vnoska_input'] ?? null,
                $request[$prefix . 'priceall_input'] ?? null, $request[$prefix . 'source'] ?? null);
            $source = JetVerifiedOffer::cartSource($this->context, $cart, $basket);
            JetVerifiedOffer::verify($this->context, 'checkout', $jet_card, $request, $source, $calculation);
        } catch (Throwable $error) {
            JetSubmissionLog::rejected($this->context, 'checkout', $error);
            $this->errors[] = 'Условията за финансиране са невалидни или променени. Моля, преизчислете.';
            $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
            return;
        }
        try {
            $identity = JetApplicationCustomer::checkout($this->context, $request, $jet_card);
        } catch (DomainException $error) {
            JetSubmissionLog::rejected($this->context, 'checkout', $error);
            if (in_array($error->getMessage(), ['missing_financing_identity', 'missing_financing_consent'], true)) {
                $this->errors[] = 'Попълнете ЕГН и потвърдете двете условия за кандидатстване.';
                $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
            } else {
                $this->finishSubmission(['success' => 'unsuccess']);
            }
            return;
        } catch (Throwable $error) {
            JetSubmissionLog::rejected($this->context, 'checkout', $error);
            $this->finishSubmission(['success' => 'unsuccess']);
            return;
        }
        try {
            $body = JetBankMessage::body($this->context, 'checkout', [
                $customer->firstname, $customer->lastname, $identity['egn'], $identity['phone'], $customer->email,
            ], $basket->products, $basket->amount, $calculation, $jet_card);
            $result = $lifecycle->submit($this->context, 'checkout', $jet_card, $request, $source, $body, $eurCurrencyId, $identity['egn'], basket: $basket);
            $this->finishSubmission($result);
        } catch (Throwable $error) {
            JetSubmissionLog::rejected($this->context, 'checkout', $error);
            $this->finishSubmission(['success' => 'unsuccess']);
        }
    }

    private function finishSubmission(array $result): void
    {
        if ($result['success'] !== 'success') {
            $held = in_array($result['code'] ?? null, ['processing', 'uncertain', 'partial', 'financing_order_unreconciled', 'manual_registration_failed'], true);
            $this->errors[] = $held
                ? 'Заявката за тази поръчка се обработва или изисква проверка. Моля, свържете се с магазина.'
                : 'Заявката за кредит не беше подадена. Моля, опитайте отново или се свържете с магазина.';
            $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
            return;
        }

        $customer = new Customer($result['customer_id']);
        $this->redirectWithNotifications($this->context->link->getPageLink('order-confirmation', true,
            (int) $this->context->language->id, [
                'id_cart' => $result['cart_id'],
                'id_module' => (int) $this->module->id,
                'id_order' => $result['order_ids'][0],
                'key' => $customer->secure_key,
            ]));
    }

    /**
     * Validate the current context for payment processing
     *
     * Checks if the cart, customer, delivery address, and invoice address are valid.
     *
     * @return bool True if context is valid for payment processing, false otherwise
     */
    private function checkIfContextIsValid()
    {
        $cart = $this->context->cart;
        $customer = $this->context->customer;
        $customerId = (int) $cart->id_customer;
        $deliveryId = (int) $cart->id_address_delivery;

        return Validate::isLoadedObject($customer) && $customer->isLogged(true) && (int) $customer->id === $customerId
            && JetApplicationCustomer::loadOwnedAddress((int) $cart->id_address_invoice, $customerId) !== null
            && ($cart->isVirtualCart() && $deliveryId === 0 || JetApplicationCustomer::loadOwnedAddress($deliveryId, $customerId) !== null);
    }

    /**
     * Check if CreditJet payment option is available
     *
     * Verifies that the creditjet module is active and available
     * among the installed payment modules.
     *
     * @return bool True if CreditJet payment is available, false otherwise
     */
    private function checkIfPaymentOptionIsAvailable()
    {
        $modules = Module::getPaymentModules();

        if (empty($modules)) {
            return false;
        }

        foreach ($modules as $module) {
            if (isset($module['name']) && 'creditjet' === $module['name']) {
                return true;
            }
        }

        return false;
    }
}
