<?php

declare(strict_types=1);

use PrestaShop\Module\CreditJet\Controller\CreditJetConfigurationController;
use PrestaShop\Module\CreditJet\Form\CreditJetConfigurationType;
use PrestaShop\Module\CreditJet\Form\CreditJetFilterType;
use PrestaShop\Module\CreditJet\Model\JetDeliveryBoundary;
use PrestaShop\PrestaShop\Adapter\Configuration as NativeConfiguration;
use PrestaShop\PrestaShop\Core\Security\AccessCheckerInterface;
use PrestaShopBundle\Entity\Employee\Employee;
use PrestaShopBundle\Entity\Employee\Profile;
use PrestaShopBundle\Form\Extension\DataListExtension;
use PrestaShopBundle\Security\Voter\PageVoter;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ContainerControllerResolver;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Loader\YamlFileLoader as RouteLoader;
use Symfony\Component\Routing\Router;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\Validation;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php tests/admin-alignment.php <extracted PrestaShop 9.2.1 release> [extracted creditjet module]\n");
    exit(1);
}

$release = rtrim($argv[1], '/');
$root = isset($argv[2]) ? rtrim($argv[2], '/') : dirname(__DIR__);
require $release . '/vendor/autoload.php';
require __DIR__ . '/controller-cases.php';
require __DIR__ . '/admin-platform-fixture.php';

if (isset($argv[2])) {
    expect(basename($root) === 'creditjet', 'Use the extracted creditjet directory.');
    require $root . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class) use ($root): void {
        $prefix = 'PrestaShop\\Module\\CreditJet\\';
        if (str_starts_with($class, $prefix)) {
            require $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        }
    });
}
$moduleParent = dirname($root);
if (basename($root) !== 'creditjet') {
    // Module files are still in the repository checkout for pre-package testing.
    $moduleParent = sys_get_temp_dir() . '/jet-admin-' . bin2hex(random_bytes(6));
    mkdir($moduleParent, 0700);
    symlink($root, $moduleParent . '/creditjet');
    register_shutdown_function(static function () use ($moduleParent): void {
        unlink($moduleParent . '/creditjet');
        rmdir($moduleParent);
    });
}
define('_PS_MODULE_DIR_', $moduleParent . '/');

$requests = new RequestStack();
$session = new Session(new MockArraySessionStorage());
$tokens = new CsrfTokenManager(null, new SessionTokenStorage($requests), $requests);
$forms = Forms::createFormFactoryBuilder()
    ->addExtension(new HttpFoundationExtension())
    ->addExtension(new CsrfExtension($tokens))
    ->addExtension(new ValidatorExtension(Validation::createValidator()))
    ->addTypeExtension(new DataListExtension())
    ->addType(new CreditJetConfigurationType())
    ->addType(new CreditJetFilterType())
    ->getFormFactory();
$router = new Router(new RouteLoader(new FileLocator($root . '/config')), 'routes.yml');

$files = new FilesystemLoader($release . '/vendor/symfony/twig-bridge/Resources/views/Form');
$files->addPath($moduleParent, 'Modules');
$files->addPath($release . '/src/PrestaShopBundle/Resources/views', 'PrestaShop');
$twig = new Environment(new ChainLoader([new ArrayLoader([
    '@PrestaShop/Admin/layout.html.twig' => '{% block extra_stylesheets %}{% endblock %}{% block session_alert %}{% endblock %}{% block content %}{% endblock %}{% block javascripts %}{% endblock %}',
]), $files]), ['strict_variables' => true]);
$twig->addGlobal('multistore_field_prefix', 'multistore_');
$twig->addGlobal('disabling_switch_prefix', 'disabling_switch_');
$twig->addExtension(new FormExtension());
$twig->addExtension(new RoutingExtension($router));
$twig->addExtension(new TranslationExtension(new Translator('bg-BG')));
$twig->addFilter(new TwigFilter('raw_purified', static fn (string $text) => strip_tags($text)));
$twig->addFunction(new TwigFunction('get_context_iso_code', static fn () => 'bg'));
$twig->addFunction(new TwigFunction('update_form_vars', static fn () => throw new LogicException('Unexpected form theme hook.')));
$renderer = new FormRenderer(new TwigRendererEngine(['form_div_layout.html.twig'], $twig), $tokens);
$twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn () => $renderer]));

$tokenStorage = new TokenStorage();
$access = new class implements AccessCheckerInterface {
    public array $permissions = ['read', 'create', 'update', 'delete'];

    public function isEmployeeGranted(string $action, int $employeeProfileId): bool
    {
        expect($employeeProfileId === 7, 'Native voter used the wrong employee profile.');
        return in_array($action, array_map(static fn ($permission) => 'AdminCreditJetConfiguration_' . $permission, $this->permissions), true);
    }
};
$checker = new AuthorizationChecker($tokenStorage, new AccessDecisionManager([new PageVoter($access)]));
$employee = (new Employee())->setProfile(new Profile(7));
(new ReflectionProperty(Employee::class, 'id'))->setValue($employee, 11);
$token = new UsernamePasswordToken($employee, 'main', ['ROLE_EMPLOYEE']);
$tokenStorage->setToken($token);
Context::$current = (object) [
    'shop' => (object) ['id' => 1],
    'employee' => new class {
        public int $id = 11;
        public array $shops = [1];

        public function hasAuthOnShop(int $id): bool
        {
            return in_array($id, $this->shops, true);
        }
    },
];

$container = new ContainerBuilder();
$container->register('prestashop.adapter.legacy.configuration', NativeConfiguration::class)->setSynthetic(true);
$container->register('form.factory', FormFactoryInterface::class)->setSynthetic(true);
$container->register('security.csrf.token_manager', CsrfTokenManagerInterface::class)->setSynthetic(true);
$container->setAlias(FormFactoryInterface::class, 'form.factory');
$container->setAlias(CsrfTokenManagerInterface::class, 'security.csrf.token_manager');
$container->setAlias(Psr\Container\ContainerInterface::class, 'service_container');
$container->set('twig', $twig);
$container->set('router', $router);
$container->set('request_stack', $requests);
$container->set('security.token_storage', $tokenStorage);
$container->set('security.authorization_checker', $checker);
(new YamlFileLoader($container, new FileLocator($root . '/config')))->load('services.yml');
$container->compile();
$container->set('prestashop.adapter.legacy.configuration', new NativeConfiguration());
$container->set('form.factory', $forms);
$container->set('security.csrf.token_manager', $tokens);
$controller = $container->get('prestashop.module.creditjet.controller.credit_jet_configuration');
expect($controller instanceof CreditJetConfigurationController, 'Module service wiring failed.');
$controller->setContainer($container);
expect(!class_exists('Creditjet', false), 'The BO service preloaded the global module class.');

$kernel = new HttpKernel(new EventDispatcher(), new ContainerControllerResolver($container), $requests, new ArgumentResolver());
function requestPage(string $url, string $method = 'GET', array $data = []): Response
{
    global $kernel, $router, $session;
    $request = Request::create($url, $method, $data);
    $request->setSession($session);
    try {
        $request->attributes->add($router->matchRequest($request));
        return $kernel->handle($request, HttpKernel::MAIN_REQUEST, false);
    } catch (MethodNotAllowedException) {
        return new Response('', 405);
    } catch (AccessDeniedException) {
        return new Response('', 403);
    } catch (NotFoundHttpException) {
        return new Response('', 404);
    }
}

function pageDom(Response $response): DOMXPath
{
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($document);
}

function formValues(DOMXPath $page, string $selector): array
{
    $values = [];
    foreach ($page->query($selector . '//input[@name]') as $field) {
        $values[$field->getAttribute('name')] = $field->getAttribute('value');
    }

    return $values;
}

function formToken(DOMXPath $page, string $formName): string
{
    $token = formValues($page, '//form')[$formName . '[_token]'] ?? '';
    expect($token !== '', "Missing token in $formName.");
    return $token;
}

function settingsPayload(DOMXPath $page): array
{
    $values = [];
    foreach ($page->query('//*[@id="creditjet-settings"]//*[@name]') as $field) {
        if ($field->getAttribute('type') === 'radio' && !$field->hasAttribute('checked')) {
            continue;
        }
        if (preg_match('/^creditjet_settings\[([^\]]+)\]$/', $field->getAttribute('name'), $match)) {
            $values[$match[1]] = $field->tagName === 'select'
                ? $page->evaluate('string(option[@selected]/@value)', $field)
                : $field->getAttribute('value');
        }
    }

    return $values;
}

function fieldNames(DOMXPath $page, string $scope): array
{
    $names = [];
    foreach ($page->query("$scope//input[@name]|$scope//select[@name]") as $field) {
        if (preg_match('/\[(jet_[a-z0-9_]+)\]$/', $field->getAttribute('name'), $match)) {
            $names[] = $match[1];
        }
    }
    return $names;
}

function texts(DOMXPath $page, string $selector): array
{
    return array_map(static fn (DOMNode $element) => trim($element->textContent), iterator_to_array($page->query($selector)));
}

function assertRedirect(Response $response, string $url): void
{
    expect($response->getStatusCode() === 303 && $response->headers->get('location') === $url, 'Unexpected save redirect.');
}

function exportVisualPage(string $name, Response $response): void
{
    $directory = getenv('JET_VISUAL_HTML_DIR');
    if ($directory !== false) {
        file_put_contents("$directory/$name.html", str_replace('="' . __PS_BASE_URI__ . 'modules/', '="modules/', $response->getContent()));
    }
}

$configure = '/creditjet/configure';
$managementUrl = $configure . '?tab=management';
$functionalUrl = $configure . '?tab=functional';
$visualUrl = $configure . '?tab=visual';
$resetUrl = $configure . '/visual/reset';
$filterUrl = $configure . '?tab=filters';
$createUrl = '/creditjet/schema/create';
$editUrl = '/creditjet/schema/1/edit';
$updateUrl = '/creditjet/schema/1/update';
$deleteUrl = '/creditjet/schema/1/delete';
$managementOn = ['JET_STATUS_IN' => 1, 'JET_CART_SHOW' => 1, 'JET_CARD_IN' => 1, 'JET_VNOSKA' => 1];
$visualDefaults = [
    'jet_button_type' => 'standard', 'jet_button_scheme' => '0',
    'jet_btn_text' => 'Купи на изплащане с', 'jet_btn_text_card' => 'На вноски с твоята кредитна карта',
    'jet_btn_logo' => '1', 'jet_btn_max_width' => '570', 'jet_btn_round' => '16', 'jet_btn_font' => '14',
];
$expectedInstall = $managementOn + array_change_key_case($visualDefaults, CASE_UPPER);
[$fresh, $afterUninstall, $reinstalled] = runCurrencyCase(
    'checkout-regular',
    ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'],
    'install-settings-defaults'
)['rendered'];
expect($afterUninstall === [], 'Uninstall left Management or Visual keys.');
foreach ([$fresh, $reinstalled] as $installed) {
    expect(count($installed) === count($expectedInstall) && array_replace($expectedInstall, $installed) === $expectedInstall,
        'Installation must persist all four Management switches as ON and all eight Visual defaults.');
}
$installedManagement = array_intersect_key($fresh, $managementOn);
Configuration::$settings = $fresh + [
    'JET_EMAIL' => 'bank@example.test', 'JET_ID' => 'Fixture', 'JET_VNOSKI_DEFAULT' => '12',
    'JET_PURCENT' => '1.40', 'JET_PURCENT_CARD' => '1.00', 'JET_COUNT' => '41', 'JET_MINPRICE' => '75',
    'JET_GAP' => '0', 'JET_Z1' => 'Кредит & лизинг', 'PS_SHOP_EMAIL' => 'merchant@example.test', 'OTHER_MODULE' => 'keep',
];
Db::$floor = 42;

$labels = ['Управление', 'Функционални настройки', 'Визуални настройки', 'Форма за въвеждане на лихвени филтри'];
$pages = [];
foreach ([$managementUrl, $functionalUrl, $visualUrl, $filterUrl] as $i => $url) {
    $response = requestPage($url);
    expect($response->getStatusCode() === 200, 'Could not render the administrative tab.');
    $page = $pages[] = pageDom($response);
    expect(texts($page, '//*[@role="tab"]') === $labels, 'Pinned tabs or tab order changed.');
    expect(texts($page, '//*[@role="tab"][@aria-selected="true"]') === [$labels[$i]], 'Wrong active tab.');
}
[$managementPage, $functionalPage, $visualPage, $filterPage] = $pages;
exportVisualPage('visual', requestPage($visualUrl));
exportVisualPage('functional', requestPage($functionalUrl));
expect(texts(pageDom(requestPage($configure)), '//*[@role="tab"][@aria-selected="true"]') === ['Управление'],
    'Default configure route must open management.');
expect(fieldNames($managementPage, '//*[@id="creditjet-panel-management"]') === ['jet_status_in', 'jet_cart_show', 'jet_card_in', 'jet_vnoska'], 'Management field order changed.');
expect(fieldNames($functionalPage, '//*[@id="creditjet-panel-functional"]') === ['jet_email', 'jet_id', 'jet_vnoski_default', 'jet_purcent', 'jet_purcent_card', 'jet_minprice'],
    'Functional field order changed.');
expect(array_values(array_unique(fieldNames($visualPage, '//*[@id="creditjet-panel-visual"]'))) === ['jet_gap', 'jet_z1', ...array_keys($visualDefaults)],
    'Visual field order changed.');
expect(fieldNames($filterPage, '//*[@id="creditjet-panel-filters"]') === ['jet_product_id', 'jet_product_percent', 'jet_product_meseci', 'jet_product_price', 'jet_product_start', 'jet_product_end'],
    'Filter field order changed.');
expect(texts($managementPage, '//*[@id="creditjet-panel-management"]//label') === [
    'Включи модула', 'Покажи бутоните в количката', 'Използвайте метод на плащане чрез кредитна карта', 'Покажи вноска',
], 'Management copy changed.');
expect($managementPage->query('//*[@id="creditjet-panel-management"]//*[@role="switch" and @aria-checked="true"]')->length === 4
    && array_intersect_key(Configuration::$settings, $managementOn) === $installedManagement,
    'Management did not show all four installed switches as ON.');
expect($functionalPage->evaluate('string(//*[@id="creditjet-next-reference"]/@value)') === '42'
    && $functionalPage->query('//*[@id="creditjet-next-reference"][@readonly and not(@name)]')->length === 1,
    'The displayed counter must be the next reference and must not be a submitted setting.');
expect($functionalPage->evaluate('string(//option[@value="0.80"][1])') === '0.80% за целия период',
    'Pinned rate option copy changed.');
expect($functionalPage->query('//*[@id="creditjet_settings_jet_email_help"]')->length === 1,
    'The bank-recipient warning was not rendered exactly once.');
expect($functionalPage->query('//*[@id="creditjet_settings_jet_id" and @aria-required="true"]')->length === 1
    && texts($functionalPage, '//*[@data-jet-merchant-required and not(@hidden)]') === ['*'],
    'Automatic registration did not visibly require the merchant ID.');
expect($filterPage->query('//*[@id="creditjet-panel-filters"]//input[@type="date"]')->length === 2
    && $filterPage->query('//*[@id="creditjet-panel-filters"]//input[@type="number"]')->length === 1,
    'Filter widgets do not match the reference.');
expect($filterPage->query('//select/option[@value="0.00"][@selected]')->length === 1, 'Default filter rate is not zero.');
echo "PASS native Symfony forms, Twig widgets and all four pinned tab labels and field groups.\n";

$baseline = Configuration::$settings;
$tabUrls = [$managementUrl, $functionalUrl, $visualUrl, $filterUrl];
$allSettings = array_merge(...array_values(CreditJetConfigurationType::FIELDS));
foreach ($pages as $i => $page) {
    expect(array_keys(settingsPayload($page)) === [...$allSettings, '_token']
        && texts($page, '//button[@form="creditjet-settings"]') === ['Запиши промените']
        && $page->query('//form[@id="creditjet-settings" and @novalidate]//form')->length === 0
        && $page->evaluate('string(//form[@id="creditjet-settings"]/@action)') === $tabUrls[$i]
        && $page->query('//*[@role="tabpanel" and not(@hidden)]')->length === 1,
        'The global save is incomplete, duplicated or attached to the wrong tab.');
}

$original = settingsPayload($managementPage);
$invalidDraft = array_replace($original, [
    'jet_status_in' => '0', 'jet_cart_show' => '2', 'jet_id' => '', 'jet_vnoski_default' => '20',
    'jet_z1' => 'Несъхранено заглавие', 'jet_btn_font' => '37',
]);
$session->getFlashBag()->get('success');
foreach ([$managementUrl, $functionalUrl] as $i => $url) {
    Db::$transactionLog = [];
    $rejected = requestPage($url, 'POST', ['creditjet_settings' => $invalidDraft]);
    $invalidPage = pageDom($rejected);
    expect($rejected->getStatusCode() === 422 && Configuration::$settings === $baseline
        && Db::$transactionLog === [] && $session->getFlashBag()->peek('success') === [],
        'Cross-tab validation started a write or announced success.');
    expect(texts($invalidPage, '//*[@id="creditjet-errors"]//a') === [
        'Управление — Покажи бутоните в количката',
        'Функционални настройки — Избери идентификатор на магазина за изпращане',
        'Функционални настройки — Избор на брой вноски по-подразбиране',
        'Визуални настройки — Размер на шрифт в бутона',
    ], 'The summary omitted, duplicated or mislabelled a field error.');
    expect($invalidPage->query('//*[@id="creditjet-settings"]//form')->length === 0
        && $invalidPage->query('//*[@role="tab"]/*[@class="jet_tab_error"]')->length === 3
        && $invalidPage->query('//*[@aria-selected="true" and @id="creditjet-tab-' . ['management', 'functional'][$i] . '"]')->length === 1
        && $invalidPage->query('//*[@id="creditjet_settings_jet_cart_show_switch" and @aria-invalid="true"]')->length === 1
        && $invalidPage->query('//*[@id="creditjet_settings_jet_btn_font" and @aria-invalid="true" and @value="37"]')->length === 1
        && $invalidPage->query('//*[@data-jet-reveal-invalid and not(@hidden)]')->length === 1
        && settingsPayload($invalidPage)['jet_z1'] === $invalidDraft['jet_z1'],
        'Failed settings lost the selected tab, submitted draft or field accessibility.');
    expect(substr_count($rejected->getContent(), 'Въведете валиден идентификатор на магазина.') === 1,
        'The field error was displayed more than once.');
    if ($i === 0) {
        exportVisualPage('configuration-errors', $rejected);
    }
}

Configuration::$simulateCache = true;
Configuration::resetStaticCache();
foreach ($tabUrls as $i => $url) {
    $changes = [
        'jet_status_in' => (string) ($i % 2), 'jet_card_in' => '1', 'jet_id' => 'Настройки ' . $i,
        'jet_button_type' => 'wide', 'jet_btn_font' => (string) (20 + $i),
    ];
    $complete = array_replace($original, $changes);
    Db::$transactionLog = [];
    assertRedirect(requestPage($url, 'POST', ['creditjet_settings' => $complete]), $url);
    $savedPage = pageDom(requestPage($url));
    expect(array_intersect_key(settingsPayload($savedPage), $changes) === $changes
        && texts($savedPage, '//*[@role="tab" and @aria-selected="true"]') === [$labels[$i]]
        && Db::$transactionLog === ['START TRANSACTION', 'COMMIT']
        && Db::$rows === [] && Db::$floor === 42 && Configuration::$settings['JET_COUNT'] === '41',
        'Global save lost readback, tab state or transaction isolation.');
    expect($session->getFlashBag()->get('success') === ['Настройките са записани успешно.'],
        'Expected one global save notice.');
}
Configuration::$simulateCache = false;
Configuration::$settings = $baseline;
Configuration::resetStaticCache();

foreach ([
    ['creditjet_management' => ['jet_status_in' => '0', '_token' => $original['_token']]],
    ['creditjet_settings' => ['jet_status_in' => '0', '_token' => $original['_token']]],
    ['creditjet_settings' => $original, 'jet_count' => '1'],
] as $oldOrForged) {
    expect(requestPage($managementUrl, 'POST', $oldOrForged)->getStatusCode() === 422
        && Configuration::$settings === $baseline, 'A partial save or forged counter bypassed validation.');
}
echo "PASS one global form on all tabs, inactive-tab errors, correction, one commit and protected counter.\n";

$opcTitle = 'Информация за съвместимостта';
$opcMessage = 'Модулът на ПБ Лични Финанси не поддържа One Page Checkout. При използването му методите за плащане чрез ПБ Лични Финанси няма да се показват в страницата за завършване на поръчката. Финансирането от продуктовата страница и количката остава достъпно.';
$opcNotice = '//*[@role="alert" and contains(concat(" ", normalize-space(@class), " "), " alert-warning ")]//p';
foreach ([$managementUrl, $functionalUrl, $visualUrl, $filterUrl] as $tabUrl) {
    expect(texts(pageDom(requestPage($tabUrl)), $opcNotice) === [], 'Absent OPC produced a warning.');
}
define('_PS_VERSION_', '9.2.1');
require $release . '/modules/ps_onepagecheckout/ps_onepagecheckout.php';
Module::$opc = (new ReflectionClass(Ps_Onepagecheckout::class))->newInstanceWithoutConstructor();
$opcConfiguration = Ps_Onepagecheckout::CONFIG_ONE_PAGE_CHECKOUT_ENABLED;
Configuration::$settings[$opcConfiguration] = '1';
expect(texts(pageDom(requestPage($managementUrl)), $opcNotice) === [], 'Disabled OPC produced a warning.');
Module::$opcEnabled = true;
Configuration::$settings[$opcConfiguration] = '0';
expect(texts(pageDom(requestPage($managementUrl)), $opcNotice) === [], 'Off checkout setting produced a warning.');
Configuration::$settings[$opcConfiguration] = '1';
foreach ([$managementUrl, $functionalUrl, $visualUrl, $filterUrl] as $tabUrl) {
    $response = requestPage($tabUrl);
    expect($response->getStatusCode() === 200 && texts(pageDom($response), $opcNotice) === [$opcTitle, $opcMessage],
        "Expected one OPC warning on $tabUrl.");
}
$managementForm = pageDom(requestPage($managementUrl));
$managementData = settingsPayload($managementForm);
assertRedirect(requestPage($managementUrl, 'POST', ['creditjet_settings' => $managementData]), $managementUrl);
expect(texts(pageDom(requestPage($managementUrl)), $opcNotice) === [$opcTitle, $opcMessage],
    'OPC warning disappeared after saving Management.');
$session->getFlashBag()->get('success');
Module::$opcEnabled = false;
Module::$opc = null;
unset(Configuration::$settings[$opcConfiguration]);
echo "PASS native OPC availability, the shared warning on all four tabs, and nonblocking configuration save.\n";

$before = Configuration::$settings;
$managementOff = array_fill_keys(array_keys($managementOn), '0');
$management = [
    'jet_status_in' => '0', 'jet_cart_show' => '0', 'jet_card_in' => '0', 'jet_vnoska' => '0',
] + settingsPayload($managementPage);
assertRedirect(requestPage($managementUrl, 'POST', ['creditjet_settings' => $management]), $managementUrl);
expect(Configuration::$settings === array_replace($before, $managementOff),
    'Explicit OFF settings or unrelated values changed.');
$before = Configuration::$settings;
$functional = [
    'jet_email' => 'merchant@example.test,MERCHANT@example.test,bank@example.test',
    'jet_id' => 'Филиал "А" & Б', 'jet_vnoski_default' => '24', 'jet_purcent' => '0.00',
    'jet_purcent_card' => '0.90', 'jet_minprice' => '75.50',
] + settingsPayload(pageDom(requestPage($functionalUrl)));
assertRedirect(requestPage($functionalUrl, 'POST', ['creditjet_settings' => $functional]), $functionalUrl);
expect(JetDeliveryBoundary::bankRecipients(Configuration::$settings['JET_EMAIL']) === ['merchant@example.test', 'bank@example.test'],
    'D09 merchant overlap and deduplication changed.');
$readback = pageDom(requestPage($functionalUrl));
expect(formValues($readback, '//form')['creditjet_settings[jet_id]'] === $functional['jet_id']
    && Configuration::$settings === array_replace($before, [
        'JET_EMAIL' => $functional['jet_email'], 'JET_ID' => $functional['jet_id'], 'JET_VNOSKI_DEFAULT' => '24',
        'JET_PURCENT' => '0.00', 'JET_PURCENT_CARD' => '0.90', 'JET_MINPRICE' => '75.50',
    ]), 'Functional values failed readback or unrelated data changed.');
$manual = array_replace($functional, ['jet_email' => '', 'jet_id' => '']);
assertRedirect(requestPage($functionalUrl, 'POST', ['creditjet_settings' => $manual]), $functionalUrl);
expect(Configuration::$settings['JET_EMAIL'] === '' && JetDeliveryBoundary::bankRecipients(Configuration::$settings['JET_EMAIL']) === [],
    'The explicitly saved empty list did not select manual registration.');
$manualPage = pageDom(requestPage($functionalUrl));
expect($manualPage->query('//*[@id="creditjet_settings_jet_id" and @aria-required="false"]')->length === 1
    && $manualPage->query('//*[@data-jet-merchant-required and @hidden]')->length === 1,
    'Manual registration visibly required a merchant ID.');

$before = Configuration::$settings;
$resetToken = formValues($visualPage, '//form[@id="creditjet-reset-design"]')['_token'];
$cases = [
    $functional + ['jet_count' => '1'],
    array_diff_key($functional, ['jet_email' => true]),
    array_diff_key($functional, ['_token' => true]),
    array_replace($functional, ['_token' => 'invalid']),
    array_replace($functional, ['_token' => $resetToken]),
    array_replace($functional, ['jet_email' => 'a@bad,valid@example.test']),
    array_replace($functional, ['jet_email' => ['valid@example.test']]),
    array_replace($functional, ['jet_email' => "valid@example.test\r\n"]),
    array_replace($functional, ['jet_id' => '']),
    array_replace($functional, ['jet_id' => "Филиал\nДруг"]),
    array_replace($functional, ['jet_purcent' => '0.90']),
    array_replace($functional, ['jet_purcent_card' => '-1.00']),
    array_replace($functional, ['jet_vnoski_default' => '20']),
    array_replace($functional, ['jet_minprice' => '74.99']),
    array_replace($functional, ['jet_minprice' => '75.001']),
    array_replace($functional, ['jet_minprice' => 'x75']),
    array_replace($functional, ['jet_minprice' => ['75']]),
];
foreach ($cases as $index => $case) {
    $response = requestPage($functionalUrl, 'POST', ['creditjet_settings' => $case]);
    expect($response->getStatusCode() === 422 && Configuration::$settings === $before, "Invalid functional input at index $index reached persistence.");
}
foreach (['2', 'true', [], '', '1 '] as $value) {
    $response = requestPage($managementUrl, 'POST', ['creditjet_settings' => array_replace($management, ['jet_cart_show' => $value])]);
    expect($response->getStatusCode() === 422 && Configuration::$settings === $before, 'Malformed boolean reached persistence.');
}
$visual = $visualDefaults + ['jet_gap' => '0', 'jet_z1' => 'Кредит "А" & Б'] + settingsPayload($manualPage);
assertRedirect(requestPage($visualUrl, 'POST', ['creditjet_settings' => $visual]), $visualUrl);
expect(Configuration::$settings === array_replace($before, ['JET_Z1' => $visual['jet_z1']]), 'Visual save affected unrelated data.');
expect(pageDom(requestPage($managementUrl))->query('//*[@id="creditjet-panel-management"]//*[@role="switch" and @aria-checked="false"]')->length === 4
    && array_intersect_key(Configuration::$settings, $managementOn) === array_replace($installedManagement, $managementOff),
    'Saved OFF values did not survive the other tab saves and Management readback.');
$before = Configuration::$settings;
foreach ([
    array_diff_key($before, $managementOn),
    array_replace($before, array_fill_keys(array_keys($managementOn), 'invalid')),
] as $settings) {
    Configuration::$settings = $settings;
    expect(pageDom(requestPage($managementUrl))->query('//*[@id="creditjet-panel-management"]//*[@role="switch" and @aria-checked="false"]')->length === 4
        && Configuration::$settings === $settings, 'Missing or invalid settings changed on read or enabled a switch.');
}
Configuration::$settings = $before;
echo "PASS fresh and clean reinstall Management defaults, ON/OFF readback, global save and safe fallback.\n";
expect(requestPage($visualUrl, 'POST', ['creditjet_settings' => array_replace($visual, ['jet_gap' => '0abc'])])->getStatusCode() === 422
    && Configuration::$settings === $before, 'Malformed spacing was coerced.');

expect($visualPage->query('//img[@data-jet-standard-only and not(@hidden) and @alt="Преглед на вид бутон"]')->length === 1
    && $visualPage->query('//*[@data-jet-wide-only and not(@hidden)]')->length === 0
    && $visualPage->query('//*[@data-jet-preview]//button')->length === 2,
    'Standard preview or Custom visibility does not match the reference.');
$referenceAdmin = file_get_contents(dirname(__DIR__, 2) . '/jet-woo/includes/jet_import_admin.php');
$referenceCopy = [
    ...texts($visualPage, '//select[@id="creditjet_settings_jet_button_type"]/option'),
    ...texts($visualPage, '//*[@data-jet-visual]//label[@for]|//*[@data-jet-visual]//*[contains(@id, "_help")]'),
    ...texts($visualPage, '//*[@class="jet_scheme_block_title"]|//*[@form="creditjet-reset-design"]'),
];
expect(count($referenceCopy) === 18
    && !array_filter($referenceCopy, static fn (string $text): bool => $text === '' || !str_contains($referenceAdmin, $text)),
    'Rendered visual labels or help copy differ from pinned Woo.');
$wide = array_replace($visual, [
    'jet_button_type' => 'wide', 'jet_gap' => '12', 'jet_btn_logo' => '0', 'jet_btn_max_width' => '1200',
    'jet_btn_round' => '0', 'jet_btn_font' => '6', 'jet_btn_text' => 'Редовен "А" & Б', 'jet_btn_text_card' => 'Само с карта',
]);
$paletteNames = ['Класик', 'Синьо', 'Тъмно', 'Топло', 'Лилав', 'Роза', 'Сиво'];
foreach ($paletteNames as $id => $label) {
    $wide['jet_button_scheme'] = (string) $id;
    assertRedirect(requestPage($visualUrl, 'POST', ['creditjet_settings' => $wide]), $visualUrl);
    $readback = pageDom(requestPage($visualUrl));
    expect($readback->query('//input[@type="radio" and @checked and @value="' . $id . '"]')->length === 1
        && texts($readback, '//*[@class="jet_scheme_preview_text"]') === $paletteNames
        && Configuration::$settings['JET_BUTTON_SCHEME'] === (string) $id,
        "Palette {$label} did not persist.");
}
$visualInputs = formValues($readback, '//form');
foreach (['jet_btn_text', 'jet_btn_text_card', 'jet_btn_logo', 'jet_btn_max_width', 'jet_btn_round', 'jet_btn_font'] as $name) {
    expect($visualInputs['creditjet_settings[' . $name . ']'] === $wide[$name], "Visual readback changed $name.");
}
expect($readback->query('//img[@data-jet-standard-only and @hidden]')->length === 1
    && $readback->query('//*[@data-jet-wide-only and @hidden]')->length === 0
    && $readback->query('//*[@data-jet-preview]//button[not(@hidden)]')->length === 1
    && $readback->query('//*[@data-jet-preview-logo and @hidden]')->length === 2
    && texts($readback, '//*[@data-jet-preview-label]') === [$wide['jet_btn_text'], $wide['jet_btn_text_card']],
    'Custom visibility, label or management-gated Card preview is incorrect.');
foreach (['jet_btn_max_width' => [30, 1200], 'jet_btn_round' => [0, 25], 'jet_btn_font' => [6, 36]] as $field => [$min, $max]) {
    $condition = ' and @min="' . $min . '" and @max="' . $max . '" and @step="1"]';
    $id = 'creditjet_settings_' . $field;
    expect($readback->query('//*[@id="' . $id . '" and @type="number"' . $condition
        . '/following-sibling::*[1][@id="' . $id . '_range" and @type="range"' . $condition
        . '/following-sibling::*[1][@id="' . $id . '_help"]')->length === 1,
        "Numeric input, slider or help order differs from Woo for $field.");
}
$visualSaved = Configuration::$settings;
$visualMarker = 'Кредит <img data-visual-injection src=x onerror=alert(1)>';
foreach ([
    ['jet_button_type' => 'custom'], ['jet_button_scheme' => '7'], ['jet_button_scheme' => '00'],
    ['jet_btn_logo' => 'true'], ['jet_btn_logo' => '1 '], ['jet_btn_round' => '26'], ['jet_btn_round' => '-1'],
    ['jet_btn_max_width' => '1201'], ['jet_btn_max_width' => '29'], ['jet_btn_max_width' => '30.5'],
    ['jet_btn_font' => '5'], ['jet_btn_font' => '37'], ['jet_btn_font' => ['14']], ['jet_btn_font' => '14;display:none'],
    ['jet_btn_text_card' => "Два\nреда"], ['jet_btn_text' => str_repeat('а', 32768)], ['jet_btn_text' => $visualMarker],
    ['_token' => $resetToken],
] as $invalid) {
    $rejected = requestPage($visualUrl, 'POST', ['creditjet_settings' => array_replace($wide, $invalid)]);
    expect($rejected->getStatusCode() === 422 && Configuration::$settings === $visualSaved
        && pageDom($rejected)->query('//*[@data-visual-injection or @onerror]')->length === 0,
        'An invalid visual value was saved or executable.');
}
assertRedirect(requestPage($visualUrl, 'POST', ['creditjet_settings' => array_replace($wide, [
    'jet_button_type' => 'standard', 'jet_btn_text' => 'Несъхранен текст', 'jet_btn_max_width' => '30',
])]), $visualUrl);
expect(Configuration::$settings === array_replace($visualSaved, ['JET_BUTTON_TYPE' => 'standard']),
    'Switching to Standard overwrote saved Custom settings.');
$reset = ['jet_button_type' => 'wide', '_token' => $resetToken];
$visualSaved = Configuration::$settings;
expect(requestPage($resetUrl)->getStatusCode() === 405
    && requestPage($resetUrl, 'POST', array_replace($reset, ['_token' => 'invalid']))->getStatusCode() === 403
    && requestPage($resetUrl, 'POST', array_replace($reset, ['_token' => $wide['_token']]))->getStatusCode() === 403
    && Configuration::$settings === $visualSaved, 'Visual reset accepted GET or invalid CSRF.');
assertRedirect(requestPage($resetUrl, 'POST', array_replace($reset, ['jet_button_type' => 'standard'])), $visualUrl);
expect(Configuration::$settings === $visualSaved
    && in_array('Връщането на визуалните настройки е достъпно само при тип „Персонализиран дизайн“.', $session->getFlashBag()->get('warning'), true),
    'Reset in Standard changed settings or omitted the reference warning.');
Configuration::$failAt = 'JET_BTN_MAX_WIDTH';
assertRedirect(requestPage($resetUrl, 'POST', $reset), $visualUrl);
Configuration::$failAt = null;
expect(Configuration::$settings === $visualSaved && !Db::$locked, 'Reset left a partial write or the write lock held.');
assertRedirect(requestPage($resetUrl, 'POST', $reset), $visualUrl);
expect(Configuration::$settings === array_replace($visualSaved, array_change_key_case($visualDefaults, CASE_UPPER))
    && in_array('Визуалните настройки на бутона са върнати по подразбиране.', $session->getFlashBag()->get('success'), true),
    'Visual reset changed its scope or the reference notice.');
assertRedirect(requestPage($visualUrl, 'POST', ['creditjet_settings' => $wide]), $visualUrl);
$visualSaved = Configuration::$settings;
assertRedirect(requestPage($resetUrl, 'POST', $reset), $visualUrl);
expect(Configuration::$settings === array_replace(
    $visualSaved,
    array_diff_key(array_change_key_case($visualDefaults, CASE_UPPER), ['JET_BUTTON_TYPE' => true])
), 'Reset overwrote the saved Custom mode.');
Configuration::$settings = $before;
echo "PASS visual mode, seven palettes, rendering, scoped save/reset, rollback, CSRF and invalid input rejection.\n";

$rollback = array_replace($functional, [
    'jet_status_in' => '1', 'jet_id' => 'Несъхранен идентификатор',
    'jet_button_type' => 'wide', 'jet_btn_font' => '36',
]);
Configuration::$simulateCache = true;
Configuration::$failAt = 'JET_BTN_FONT';
Configuration::$writeAttempts = [];
Db::$transactionLog = [];
$failed = requestPage($functionalUrl, 'POST', ['creditjet_settings' => $rollback]);
Configuration::$failAt = null;
expect($failed->getStatusCode() === 422 && Configuration::$settings === $before && !Db::$locked
    && Db::$transactionLog === ['START TRANSACTION', 'ROLLBACK']
    && Configuration::$writeAttempts === array_map('strtoupper', array_merge(...array_values(CreditJetConfigurationType::FIELDS))),
    'A later write was not reached, a partial save survived rollback, or the lock was not released.');
expect(Configuration::get('JET_STATUS_IN') === $before['JET_STATUS_IN'] && Configuration::get('JET_ID') === $before['JET_ID']
    && Configuration::get('JET_BTN_FONT') === $before['JET_BTN_FONT'], 'Rolled-back values leaked through the native configuration cache.');
expect(str_contains($failed->getContent(), 'Настройките не бяха записани.')
    && settingsPayload(pageDom($failed))['jet_id'] === $rollback['jet_id'], 'Failure notice or submitted draft missing.');
expect(settingsPayload(pageDom(requestPage($functionalUrl)))['jet_id'] === $before['JET_ID'], 'Rollback readback exposed draft values.');
Configuration::$simulateCache = false;
Configuration::resetStaticCache();
echo "PASS unified validation, manual mode, counter forgery denial, complete rollback and cache readback.\n";

$filter = [
    'jet_product_id' => '201', 'jet_product_percent' => '0.00', 'jet_product_meseci' => '3_6_12',
    'jet_product_price' => '0', 'jet_product_start' => '2026-12-01', 'jet_product_end' => '2026-12-31',
    '_token' => formToken($filterPage, 'creditjet_filter'),
];
foreach ([
    ['jet_product_id' => '301'], ['jet_product_id' => '999'], ['jet_product_id' => 'category:201'], ['jet_product_id' => '**'],
    ['jet_product_percent' => '-1.10'], ['jet_product_percent' => '0.90'], ['jet_product_meseci' => '3__12'],
    ['jet_product_meseci' => '3_11'], ['jet_product_price' => '0.001'], ['jet_product_price' => '-1'],
    ['jet_product_price' => ''], ['jet_product_start' => '2026-02-29'], ['jet_product_end' => '2026-11-30'],
    ['_token' => $functional['_token']], ['_token' => ''],
] as $index => $invalid) {
    $response = requestPage($createUrl, 'POST', ['creditjet_filter' => array_replace($filter, $invalid)]);
    expect($response->getStatusCode() === 422 && !Db::$rows, "Invalid filter input at index $index reached persistence.");
}
expect(requestPage($createUrl, 'POST', ['creditjet_filter' => array_diff_key($filter, ['_token' => true])])->getStatusCode() === 422,
    'Missing create token was accepted.');
assertRedirect(requestPage($createUrl, 'POST', ['creditjet_filter' => $filter]), $filterUrl);
expect(Db::$rows[1]['jet_product_percent'] === '0.00' && Db::$rows[1]['jet_product_price'] === '0', 'Filter lost a valid zero.');
$response = requestPage($createUrl, 'POST', ['creditjet_filter' => $filter]);
expect($response->getStatusCode() === 422 && count(Db::$rows) === 1
    && str_contains($response->getContent(), 'Вече имате такъв филтър'), 'Duplicate target was not reported.');
assertRedirect(requestPage($createUrl, 'POST', [
    'creditjet_filter' => array_replace($filter, ['jet_product_id' => '*', 'jet_product_percent' => '-1.00']),
]), $filterUrl);
expect(Db::$rows[2]['jet_product_percent'] === '-1.00', 'Exclusion selection was lost.');

$editPage = pageDom(requestPage($editUrl));
expect(formValues($editPage, '//form')['creditjet_filter[jet_product_id]'] === '201'
    && $editPage->query('//form[@action="/creditjet/schema/1/update"]')->length === 1, 'Edit did not load row 1.');
$wantsEdit = array_replace($filter, ['jet_product_price' => '100.25', 'jet_product_percent' => '0.80']);
expect(requestPage($updateUrl, 'POST', ['creditjet_filter' => $wantsEdit])->getStatusCode() === 422,
    'Create token was accepted for update.');
$wantsEdit['_token'] = formToken($editPage, 'creditjet_filter');
expect(requestPage('/creditjet/schema/2/update', 'POST', ['creditjet_filter' => $wantsEdit])->getStatusCode() === 422,
    'Update token was accepted for another record.');
assertRedirect(requestPage($updateUrl, 'POST', ['creditjet_filter' => $wantsEdit]), $filterUrl);
$listing = pageDom(requestPage($filterUrl));
exportVisualPage('filters', requestPage($filterUrl));
expect($listing->query('//tbody/tr[1]//div[@class="jet_filter_actions"]/a[normalize-space(.)="Редактирай"]')->length === 1
    && $listing->query('//tbody/tr[1]//div[@class="jet_filter_actions"]/form[@method="post"]/button[contains(@class, "btn-danger")]')->length === 1,
    'Filter actions are not grouped in one column or Delete lacks the danger style.');
expect(texts($listing, '//tbody/tr[1]/td[position()<7]') === ['201', '0.80', '3_6_12', '100.25', '2026-12-01', '2026-12-31']
    && texts($listing, '//tbody/tr[2]/td[2]') === ['Не показвай бутона'],
    'Filter listing or ID-preserving update changed.');
$deleteToken = formValues($listing, '//form[@action="/creditjet/schema/1/delete"]')['_token'];
expect(requestPage($deleteUrl, 'POST')->getStatusCode() === 403
    && requestPage($deleteUrl, 'POST', ['_token' => 'invalid'])->getStatusCode() === 403
    && requestPage($deleteUrl . '?_token=' . rawurlencode($deleteToken), 'POST')->getStatusCode() === 403
    && requestPage('/creditjet/schema/2/delete', 'POST', ['_token' => $deleteToken])->getStatusCode() === 403
    && count(Db::$rows) === 2, 'Deletion accepted a missing, invalid, query or wrong-record token.');
foreach ([$createUrl, $updateUrl, $deleteUrl] as $url) {
    expect(requestPage($url)->getStatusCode() === 405 && count(Db::$rows) === 2, 'A mutation route allowed GET.');
}
echo "PASS filter defaults, listing, insert, edit, duplicate protection, record-specific tokens and POST-only mutations.\n";

$beforeRows = Db::$rows;
$beforeSettings = Configuration::$settings;
$attempts = [
    ['read', $filterUrl, 'GET', []],
    ['update', $functionalUrl, 'POST', ['creditjet_settings' => $functional]],
    ['update', $visualUrl, 'POST', ['creditjet_settings' => $visual]],
    ['update', $resetUrl, 'POST', $reset],
    ['create', $createUrl, 'POST', ['creditjet_filter' => $filter]],
    ['update', $editUrl, 'GET', []],
    ['update', $updateUrl, 'POST', ['creditjet_filter' => $wantsEdit]],
    ['delete', $deleteUrl, 'POST', ['_token' => $deleteToken]],
];
foreach ($attempts as [$permission, $url, $method, $data]) {
    $tokenStorage->setToken(null);
    expect(requestPage($url, $method, $data)->getStatusCode() === 403, 'An unauthenticated request reached an admin action.');
    $tokenStorage->setToken($token);
    $access->permissions = array_diff(['read', 'create', 'update', 'delete'], [$permission]);
    expect(requestPage($url, $method, $data)->getStatusCode() === 403
        && Db::$rows === $beforeRows && Configuration::$settings === $beforeSettings, "Missing $permission permission was ignored.");
}
$access->permissions = ['read'];
$readOnly = pageDom(requestPage($filterUrl));
expect($readOnly->query('//tbody/tr')->length === 2 && $readOnly->query('//form')->length === 1
    && $readOnly->query('//*[@form="creditjet-settings" or @form="creditjet-reset-design"]')->length === 0
    && $readOnly->query('//tbody//a')->length === 0, 'A read-only profile saw mutation controls.');
$access->permissions = ['read', 'create', 'update', 'delete'];
Module::$view = false;
expect(requestPage($managementUrl)->getStatusCode() === 403, 'Module view permission was ignored.');
Module::$view = true;
Module::$configure = false;
expect(requestPage($managementUrl, 'POST', ['creditjet_settings' => $management])->getStatusCode() === 403,
    'Module configure permission was ignored.');
Module::$configure = true;
Context::$current->employee->shops = [2];
expect(requestPage($filterUrl)->getStatusCode() === 403, 'Employee lacking shop association can view filters.');
Context::$current->employee->shops = [1];
Context::$current->employee->id = 12;
expect(requestPage($managementUrl)->getStatusCode() === 403, 'Mismatched legacy and Symfony employee identities were accepted.');
Context::$current->employee->id = 11;

Db::$shops = [1, 2];
foreach ($attempts as [$permission, $url, $method, $data]) {
    $response = requestPage($url, $method, $data);
    expect($response->getStatusCode() === 403 && !str_contains($response->getContent(), 'creditjet_filter['),
        'A multi-store employee saw or could access an installation-wide action.');
}
expect(Db::$rows === $beforeRows && Configuration::$settings === $beforeSettings,
    'Multi-store denial occurred after mutation.');
Db::$shops = [1];
echo "PASS authenticated employee, native profile/module permissions and shop-scope isolation.\n";

$marker = 'Име "<span data-fixture-html>пример</span>" & текст';
Configuration::$settings['JET_Z1'] = $marker;
$storedSettings = pageDom(requestPage($visualUrl));
expect(formValues($storedSettings, '//form')['creditjet_settings[jet_z1]'] === $marker
    && $storedSettings->query('//*[@data-fixture-html]')->length === 0,
    'Stored settings escaped their attribute context.');
$reflected = requestPage($visualUrl, 'POST', ['creditjet_settings' => array_replace($visual, ['jet_z1' => $marker])]);
$reflectedPage = pageDom($reflected);
expect($reflected->getStatusCode() === 422
    && formValues($reflectedPage, '//form')['creditjet_settings[jet_z1]'] === $marker
    && $reflectedPage->query('//*[@data-fixture-html]')->length === 0, 'Rejected input escaped its reflected attribute context.');

Db::$rows[1]['jet_product_id'] = $marker;
$storedFilters = pageDom(requestPage($filterUrl));
expect(texts($storedFilters, '//tbody/tr[1]/td[1]') === [$marker]
    && $storedFilters->query('//*[@data-fixture-html or @onclick or @onerror]')->length === 0,
    'Stored filter data escaped its HTML text context.');
expect(formValues(pageDom(requestPage($editUrl)), '//form')['creditjet_filter[jet_product_id]'] === $marker,
    'The edit form modified stored text on read.');
$reflectedFilter = requestPage($createUrl, 'POST', ['creditjet_filter' => array_replace($filter, ['jet_product_id' => $marker])]);
expect($reflectedFilter->getStatusCode() === 422
    && pageDom($reflectedFilter)->query('//*[@data-fixture-html]')->length === 0, 'Reflected filter text became an element.');
Db::$rows = $beforeRows;

assertRedirect(requestPage($deleteUrl, 'POST', ['_token' => $deleteToken]), $filterUrl);
expect(array_keys(Db::$rows) === [2] && !Db::$locked, 'Delete modified a different record or left the write lock held.');
expect(in_array('Успешно изтрихте филтъра.', $session->getFlashBag()->get('success'), true), 'Delete success notice missing.');
expect(requestPage($editUrl)->getStatusCode() === 404, 'A deleted row remained editable.');
expect(!class_exists('Creditjet', false), 'The BO request preloaded the global module class.');
echo "PASS stored and reflected output escaping, authorized deletion, and global-class-independent admin loading.\n";

if (!isset($argv[2])) {
    $multiStore = runCurrencyCase('checkout-regular', ['default' => 'EUR', 'effective' => 'EUR', 'cart' => 'EUR'], 'admin-install-scope');
    expect($multiStore['rendered'] === [['install', 'uninstall'], true, true], 'Multi-store lifecycle touched shared state.');
    expectNoEffects($multiStore, 'Multi-store lifecycle');
    echo "PASS module install and uninstall denied before changing shared state in a multi-shop installation.\n";
}
