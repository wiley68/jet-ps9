<?php

declare(strict_types=1);

use PrestaShop\Module\PsOnePageCheckout\Checkout\OnePageCheckoutAvailability;
use PrestaShop\Module\PsOnePageCheckout\Checkout\OnePageCheckoutProcess;
use PrestaShop\PrestaShop\Adapter\Order\Checkout\CheckoutProcessProviderInterface;
use PrestaShop\PrestaShop\Adapter\Order\Checkout\CheckoutProcessProviderResolver;
use PrestaShopBundle\Translation\TranslatorComponent;

class FrontController {}

class Hook
{
    public static array $checkoutProviders = [];

    public static function exec(string $name, array $parameters, ?int $module, bool $arrayReturn): array
    {
        if ($name !== 'actionCheckoutBuildProcess' || $parameters !== [] || $module !== null || !$arrayReturn) {
            throw new LogicException('Unexpected checkout provider hook.');
        }

        return self::$checkoutProviders;
    }
}

function fixtureOpcController(string $release, string $flow): object
{
    require "$release/vendor/autoload.php";
    require "$release/classes/checkout/CheckoutProcess.php";
    require "$release/classes/checkout/CheckoutSession.php";
    require "$release/controllers/front/OrderController.php";
    class_alias(CheckoutProcessCore::class, 'CheckoutProcess');
    class_alias(CheckoutSessionCore::class, 'CheckoutSession');
    class_alias(OrderControllerCore::class, 'OrderController');

    $module = "$release/modules/ps_onepagecheckout";
    if ($flow !== 'absent') {
        require "$module/ps_onepagecheckout.php";
        require "$module/src/Checkout/OnePageCheckoutProcess.php";
    }
    if ($flow === 'refresh') {
        Configuration::$settings[Ps_Onepagecheckout::CONFIG_ONE_PAGE_CHECKOUT_ENABLED] = '1';
        require "$module/controllers/front/paymentmethods.php";
        return new Ps_OnepagecheckoutPaymentMethodsModuleFrontController();
    }
    if (in_array($flow, ['product', 'cart'], true)) {
        Configuration::$settings[Ps_Onepagecheckout::CONFIG_ONE_PAGE_CHECKOUT_ENABLED] = '1';
        return new FrontController();
    }

    $controller = new class extends OrderController {
        public function setProcess(CheckoutProcess $process): void
        {
            $this->checkoutProcess = $process;
        }
    };
    if ($flow === 'before-bootstrap') {
        return $controller;
    }

    if (!in_array($flow, ['absent', 'uninstalled', 'disabled'], true)) {
        Configuration::$settings[Ps_Onepagecheckout::CONFIG_ONE_PAGE_CHECKOUT_ENABLED] = (string) (int) ($flow !== 'layout-off');
        Hook::$checkoutProviders['ps_onepagecheckout'] = new class implements CheckoutProcessProviderInterface {
            public function isEnabled(): bool
            {
                return (new OnePageCheckoutAvailability(Ps_Onepagecheckout::CONFIG_ONE_PAGE_CHECKOUT_ENABLED))->isEnabled();
            }

            public function buildCheckoutProcess(CheckoutSession $session, TranslatorComponent $translator): CheckoutProcess
            {
                return (new ReflectionClass(OnePageCheckoutProcess::class))->newInstanceWithoutConstructor();
            }
        };
        if ($flow === 'core-fallback') {
            Hook::$checkoutProviders['another_provider'] = Hook::$checkoutProviders['ps_onepagecheckout'];
        }
    }

    $process = (new CheckoutProcessProviderResolver())->resolve(
        (new ReflectionClass(CheckoutSession::class))->newInstanceWithoutConstructor(),
        (new ReflectionClass(TranslatorComponent::class))->newInstanceWithoutConstructor()
    );
    $controller->setProcess($process ?? (new ReflectionClass(CheckoutProcess::class))->newInstanceWithoutConstructor());

    return $controller;
}
