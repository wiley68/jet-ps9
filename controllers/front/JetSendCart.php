<?php

use PrestaShop\Module\CreditJet\Model\JetFinancialRules;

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
        // Security check - only allow AJAX requests (before any other logic)
        if (!$this->isXmlHttpRequest()) {
            die('Forbidden - AJAX requests only');
        }

        // CSRF protection - use general token for AJAX
        $csrf_token = \Tools::getToken();
        if (!Tools::isSubmit('jet_token') || Tools::getValue('jet_token') !== $csrf_token) {
            die('CSRF protection - invalid token');
        }

        $cart = $this->context->cart ?? null;
        $eurCurrencyId = Creditjet::getEurCartCurrencyId($this->context, $cart);
        if ($eurCurrencyId === null) {
            Creditjet::rejectFinancing('non_eur_currency');
        }

        parent::initContent();

        $json = [];

        if (!empty((string)Tools::getValue('jet_lname'))) die();
        $jet_vnoski = Tools::getValue('jet_vnoski', Configuration::get("JET_VNOSKI_DEFAULT"));
        $jet_vnoska = Tools::getValue('jet_vnoska', 0.00);
        $jet_parva = Tools::getValue('jet_parva', 0.00);
        $jet_name = filter_var(Tools::getValue('jet_name', ' - '), FILTER_SANITIZE_SPECIAL_CHARS);
        $jet_lastname = filter_var(Tools::getValue('jet_lastname', ' - '), FILTER_SANITIZE_SPECIAL_CHARS);
        $jet_egn = filter_var(Tools::getValue('jet_egn', ' - '), FILTER_SANITIZE_SPECIAL_CHARS);
        $jet_email = filter_var(Tools::getValue('jet_email', ' - '), FILTER_SANITIZE_EMAIL);
        $jet_phone = filter_var(Tools::getValue('jet_phone', ' - '), FILTER_SANITIZE_SPECIAL_CHARS);
        $jet_card = Tools::getValue('jet_card', 0);

        $jet_products = $cart->getProducts(true);
        $jet_priceall = round((float) $cart->getOrderTotal(true, Cart::BOTH), 2);
        if (!$jet_products || !Creditjet::matchesPrice(Tools::getValue('jet_priceall'), $jet_priceall)) {
            Creditjet::rejectFinancing('stale_financial_values');
        }

        try {
            $jet_card = JetFinancialRules::card($jet_card);
            JetFinancialRules::validateSubmission($jet_priceall, $jet_parva, $jet_vnoski, $jet_vnoska, implode('_', array_column($jet_products, 'id_product')), $jet_card);
        } catch (DomainException $error) {
            Creditjet::rejectFinancing($error->getMessage(), ['message' => JetFinancialRules::message($error->getMessage())]);
        }
        $jet_vnoski = filter_var($jet_vnoski, FILTER_SANITIZE_NUMBER_INT);
        $jet_vnoska = filter_var($jet_vnoska, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $jet_parva = filter_var($jet_parva, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

        $jet_name = Creditjet::sanitizeBankField($jet_name);
        $jet_lastname = Creditjet::sanitizeBankField($jet_lastname);
        $jet_egn = Creditjet::sanitizeBankField($jet_egn);
        $jet_phone = Creditjet::sanitizeBankField($jet_phone);
        $jet_email = Creditjet::sanitizeBankField($jet_email);

        $body = "Данни за потребителя:\r\n";

        $body .= "Собствено име: $jet_name;\r\n";
        $body .= "Фамилия: $jet_lastname;\r\n";
        $body .= "ЕГН: $jet_egn;\r\n";
        $body .= "Телефон за връзка: $jet_phone;\r\n";
        $body .= "Имейл адрес: $jet_email;\r\n\r\n";

        $body .= "Данни за стоката:\r\n";

        foreach ($jet_products as $line) {
            $jet_product_id = (int) $line['id_product'];
            $product = new Product($jet_product_id, false, $this->context->language->id);
            $cat = new Category((int) $line['id_category_default'], $this->context->language->id);
            if (isset($cat) && $cat->name) {
                $product_c_txt = $cat->name;
            } else {
                $product_c_txt = ' - ';
            }

            $product_m_txt = $product->name;
            if ($product_m_txt == '') {
                $product_m_txt = ' - ';
            }

            $product_p_txt = round((float) $line['price_wt'], 2);
            $product_q_txt = (int) $line['cart_quantity'];
            $product_v_txt = (int) $line['id_product_attribute'];

            $sql = 'SELECT al.name AS attribute_name, pa.id_product_attribute
            FROM ' . _DB_PREFIX_ . 'product_attribute pa
            JOIN ' . _DB_PREFIX_ . 'product_attribute_combination pac ON pa.id_product_attribute = pac.id_product_attribute
            JOIN ' . _DB_PREFIX_ . 'attribute a ON pac.id_attribute = a.id_attribute
            JOIN ' . _DB_PREFIX_ . 'attribute_lang al ON a.id_attribute = al.id_attribute
            WHERE pa.id_product_attribute = ' . $product_v_txt . '
            AND al.id_lang = ' . (int)$this->context->language->id;

            $result = Db::getInstance()->executeS($sql);
            if (sizeof($result) > 0) {
                $jet_product_vp = ' - ';
                foreach ($result as $row) {
                    $jet_product_vp .= $row['attribute_name'] . ', ';
                }
            } else {
                $jet_product_vp = '';
            }
            $jet_product_vp = substr($jet_product_vp, 0, -2);

            $product_c_txt = Creditjet::sanitizeBankField($product_c_txt);
            $product_m_txt = Creditjet::sanitizeBankField($product_m_txt);
            $jet_product_vp = Creditjet::sanitizeBankField($jet_product_vp);

            $body .= "Тип стока: " . $product_c_txt . ";\r\n";
            $body .= "Марка: " . "(" . $jet_product_id . ") " . $product_m_txt .  $jet_product_vp . ";\r\n";
            $body .= "Единична цена с ДДС: " . number_format($product_p_txt, 2, ".", "") . ";\r\n";
            $body .= "Брой стоки: " . $product_q_txt . ";\r\n";
            $body .= "Обща сума с ДДС: " . number_format((float)$product_q_txt * (float)$product_p_txt, 2, ".", "") . ";\r\n\r\n";
        }

        if ($jet_card == 1) {
            $body .= "Тип стока: Кредитна Карта;\r\n";
            $body .= "Марка: -;\r\n";
            $body .= "Единична цена с ДДС: 0.00;\r\n";
            $body .= "Брой стоки: 1;\r\n";
            $body .= "Обща сума с ДДС: 0.00;\r\n\r\n";
        }

        $body .= "Данни за кредита:\r\n";

        $body .= "Размер на кредита: " . number_format($jet_priceall - $jet_parva, 2, '.', '') . ";\r\n";
        $body .= "Срок на изплащане в месеца: $jet_vnoski;\r\n";
        $body .= "Месечна вноска: $jet_vnoska;\r\n";
        $body .= "Първоначална вноска: " . number_format(floatval($jet_parva), 2, ".", "") . ";\r\n";

        $jetcredit_id = (string)Configuration::get('JET_ID');
        $creditjet_count = (int)Configuration::get('JET_COUNT');
        Configuration::updateValue('JET_COUNT', $creditjet_count + 1);
        $subject = $jetcredit_id . ", онлайн заявка по поръчка - $creditjet_count";

        $psMailType = intval(Configuration::get('PS_MAIL_TYPE'));
        $psMailSubjectPrefix = Configuration::get('PS_MAIL_SUBJECT_PREFIX');
        Configuration::updateValue('PS_MAIL_TYPE', 2);
        Configuration::updateValue('PS_MAIL_SUBJECT_PREFIX', false);

        $fromName = (string)Configuration::get('PS_SHOP_NAME');
        $fromEmail = (string)Configuration::get('PS_SHOP_EMAIL');
        $toName_admin = (string)Configuration::get('PS_SHOP_NAME');
        $toEmail_admin = (string)Configuration::get('PS_SHOP_EMAIL');
        $toEmail_other = (string)Configuration::get('JET_EMAIL');
        $file_attachment = null;
        $mode_smtp = null;
        $die = false;
        $id_shop = null;
        $bcc = null;
        $replyTo = $jet_email;
        $replyToName = $jet_name . ' ' . $jet_lastname;

        $toml = explode(",", str_replace(' ', '', $toEmail_other));

        $resultMail = Mail::Send(
            (int)(Configuration::get('PS_LANG_DEFAULT')),
            'ordersend',
            $subject,
            ['{message}' => $body],
            $toEmail_admin,
            $toName_admin,
            $fromEmail,
            $fromName,
            $file_attachment,
            $mode_smtp,
            _PS_MODULE_DIR_ . 'creditjet/mails',
            $die,
            $id_shop,
            $bcc,
            $replyTo,
            $replyToName
        );

        foreach ($toml as $mail_address) {
            $resultMail = Mail::Send(
                (int)(Configuration::get('PS_LANG_DEFAULT')),
                'ordersend',
                $subject,
                ['{message}' => $body],
                $mail_address,
                null,
                $fromEmail,
                $fromName,
                $file_attachment,
                $mode_smtp,
                _PS_MODULE_DIR_ . 'creditjet/mails',
                $die,
                $id_shop,
                null,
                null,
                null
            );
        }
        Configuration::updateValue('PS_MAIL_TYPE', $psMailType);
        Configuration::updateValue('PS_MAIL_SUBJECT_PREFIX', $psMailSubjectPrefix);

        if ($resultMail) {
            //create order
            $jetCustomer = $this->context->customer;
            if ($jetCustomer->isLogged()) {
                $cart = new Cart();
                $cart->id_customer = (int)$jetCustomer->id;
                $cart->id_address_delivery = (int)$jetCustomer->getAddresses($this->context->language->id)[0]['id_address'];
                $cart->id_address_invoice = (int)$jetCustomer->getAddresses($this->context->language->id)[0]['id_address'];
                $cart->id_currency = $eurCurrencyId;
                $cart->id_shop = (int) $this->context->shop->id;
                $cart->id_shop_group = (int) $this->context->shop->id_shop_group;
                $cart->id_carrier = 1;
                $cart->recyclable = 0;
                $cart->gift = 0;
                if (!$cart->add() || Creditjet::getEurCartCurrencyId($this->context, $cart) !== $eurCurrencyId) {
                    Creditjet::rejectFinancing('non_eur_order_currency');
                }

                foreach ($jet_products as $line) {
                    $cart->updateQty((int) $line['cart_quantity'], (int) $line['id_product'], (int) $line['id_product_attribute']);
                }

                $this->context->cart = $cart;
                $this->context->customer = $jetCustomer;
                $this->context->language = new Language($cart->id_lang);
                $this->context->country = new Country($this->context->country->id);

                $payment_module = \Module::getInstanceByName('creditjet');
                if (!$payment_module) {
                    die('Payment module not found');
                }

                $payment_module->validateOrder(
                    (int)$cart->id,
                    Configuration::get('PS_OS_PAYMENT'),
                    (float)$cart->getOrderTotal(true, Cart::BOTH),
                    $jet_card == 1 ? $payment_module->displayName_card : $payment_module->displayName,
                    null,
                    [],
                    $eurCurrencyId,
                    false,
                    $jetCustomer->secure_key
                );

                $order = Order::getByCartId((int)$cart->id);
                if (!$order || (int) $order->id_currency !== $eurCurrencyId) {
                    Creditjet::rejectFinancing('non_eur_order_currency');
                }
            }
            $this->context->cart->delete();
            $this->context->cookie->id_cart = 0;

            $json['success'] = 'success';
        } else {
            $json['success'] = 'unsuccess';
        }

        header('Content-Type: application/json; charset=utf-8');
        die(json_encode($json));
    }
}
