<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Controller;

use Context;
use Exception;
use Module;
use PrestaShop\Module\CreditJet\Form\CreditJetConfigurationDataConfiguration;
use PrestaShop\Module\CreditJet\Form\CreditJetConfigurationType;
use PrestaShop\Module\CreditJet\Form\CreditJetFilterType;
use PrestaShop\Module\CreditJet\Model\JetAdminFilters;
use PrestaShop\Module\CreditJet\Model\JetAdminShopScope;
use PrestaShop\Module\CreditJet\Model\JetButtonDesign;
use PrestaShop\PrestaShop\Core\Security\Permission;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Entity\Employee\Employee;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class CreditJetConfigurationController extends PrestaShopAdminController
{
    private const PAGE = 'credit_jet_configuration_form';
    private const PERMISSIONS = 'AdminCreditJetConfiguration';

    private const TABS = [
        'management' => 'Управление',
        'functional' => 'Функционални настройки',
        'visual' => 'Визуални настройки',
        'filters' => 'Форма за въвеждане на лихвени филтри',
    ];

    public function __construct(
        private readonly FormFactoryInterface $forms,
        private readonly CsrfTokenManagerInterface $tokens,
        private readonly CreditJetConfigurationDataConfiguration $settings,
        private readonly JetAdminFilters $filters,
    ) {
    }

    public function index(Request $request): Response
    {
        $isPost = $request->isMethod('POST');
        $permission = $isPost ? Permission::UPDATE : Permission::READ;
        $shopId = $this->authorize($permission);
        if (!JetAdminShopScope::allows($shopId)) {
            return $this->page('management', ['restriction' => JetAdminShopScope::MESSAGE], Response::HTTP_FORBIDDEN);
        }

        $tab = $request->query->getString('tab', 'management');
        if (!isset(self::TABS[$tab])) {
            throw $this->createNotFoundException();
        }
        $form = $this->settingsForm($tab);
        $form->handleRequest($request);

        if ($isPost) {
            if (!$form->isSubmitted()) {
                $form->addError(new FormError('Имате непопълнени данни!'));
            } else {
                if ($request->request->keys() !== [$form->getName()] || $request->files->count() !== 0) {
                    $form->addError(new FormError('Невалидни полета в настройките.'));
                }
                if ($form->isValid()) {
                    try {
                        $errors = $this->settings->updateConfiguration($form->getData());
                        if (!$errors) {
                            $this->addFlash('success', 'Настройките са записани успешно.');
                            return $this->redirectToRoute(self::PAGE, ['tab' => $tab], Response::HTTP_SEE_OTHER);
                        }
                    } catch (Exception) {
                        $errors = ['' => 'Настройките не бяха записани.'];
                    }
                } else {
                    // Report independent business-rule errors alongside Symfony's field and form errors.
                    $errors = $this->settings->validateConfiguration((array) $form->getData());
                }
                $this->addFormErrors($form, $errors);
            }
        }

        return $this->configurationPage($tab, $form, status: $isPost
            ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK, settingsPending: $isPost);
    }

    private function settingsForm(string $tab): FormInterface
    {
        return $this->forms->createNamed('creditjet_settings', CreditJetConfigurationType::class, $this->settings->getConfiguration(), [
            'action' => $this->generateUrl(self::PAGE, ['tab' => $tab]),
            'disabled' => !$this->hasPermission(Permission::UPDATE),
            'csrf_protection' => true,
            'csrf_token_id' => 'creditjet-settings',
        ]);
    }

    public function resetButtonDesign(Request $request): Response
    {
        $this->authorizeInSingleShop(Permission::UPDATE);
        $token = $request->request->getString('_token');
        if (!$this->tokens->isTokenValid(new CsrfToken('creditjet-reset-design', $token))) {
            throw $this->createAccessDeniedException('Невалиден или липсващ защитен код.');
        }

        $type = $request->request->getString('jet_button_type');
        if ($type === 'wide') {
            try {
                $this->settings->resetButtonDesign();
                $this->addFlash('success', 'Визуалните настройки на бутона са върнати по подразбиране.');
            } catch (Exception) {
                $this->addFlash('error', 'Настройките не бяха записани.');
            }
        } else {
            $this->addFlash('warning', 'Връщането на визуалните настройки е достъпно само при тип „Персонализиран дизайн“.');
        }

        return $this->redirectToRoute(self::PAGE, ['tab' => 'visual'], Response::HTTP_SEE_OTHER);
    }

    public function edit(int $id): Response
    {
        $this->authorizeInSingleShop(Permission::UPDATE);

        return $this->configurationPage('filters', $this->settingsForm('filters'), $this->filterForm($id), $id);
    }

    public function create(Request $request): Response
    {
        return $this->saveFilter($request, null, $this->authorizeInSingleShop(Permission::CREATE));
    }

    public function update(Request $request, int $id): Response
    {
        return $this->saveFilter($request, $id, $this->authorizeInSingleShop(Permission::UPDATE));
    }

    public function delete(Request $request, int $id): Response
    {
        $this->authorizeInSingleShop(Permission::DELETE);
        if (!$this->tokens->isTokenValid(new CsrfToken('creditjet-delete-filter-' . $id, $request->request->getString('_token')))) {
            throw $this->createAccessDeniedException('Невалиден или липсващ защитен код.');
        }

        try {
            $deleted = $this->filters->delete($id);
        } catch (Exception) {
            $deleted = false;
        }
        $this->addFlash($deleted ? 'success' : 'error', $deleted ? 'Успешно изтрихте филтъра.' : 'Филтърът не беше изтрит.');

        return $this->redirectToRoute(self::PAGE, ['tab' => 'filters'], Response::HTTP_SEE_OTHER);
    }

    private function saveFilter(Request $request, ?int $id, int $shopId): Response
    {
        $form = $this->filterForm($id);
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            $form->addError(new FormError('Имате непопълнени данни!'));
        } elseif ($form->isValid()) {
            try {
                $errors = $this->filters->save($form->getData(), $shopId, $id);
            } catch (Exception) {
                $errors = ['' => 'Не можете да запишете филтъра.'];
            }
            if (!$errors) {
                $this->addFlash('success', 'Успешно записахте филтъра.');
                return $this->redirectToRoute(self::PAGE, ['tab' => 'filters'], Response::HTTP_SEE_OTHER);
            }
            $this->addFormErrors($form, $errors);
        }

        return $this->configurationPage('filters', $this->settingsForm('filters'), $form, $id, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function filterForm(?int $id): FormInterface
    {
        $data = $id === null
            ? ['jet_product_percent' => '0.00', 'jet_product_price' => '0']
            : $this->filters->find($id);
        if ($data === null) {
            throw $this->createNotFoundException('Филтърът вече не съществува.');
        }
        unset($data['id']);

        return $this->forms->createNamed('creditjet_filter', CreditJetFilterType::class, $data, [
            'action' => $id === null
                ? $this->generateUrl('creditjet_admin_create_schema')
                : $this->generateUrl('creditjet_admin_update_schema', ['id' => $id]),
            'csrf_protection' => true,
            'csrf_token_id' => $id === null ? 'creditjet-create-filter' : 'creditjet-update-filter-' . $id,
        ]);
    }

    private function configurationPage(
        string $tab,
        FormInterface $settings,
        ?FormInterface $filter = null,
        ?int $id = null,
        int $status = Response::HTTP_OK,
        bool $settingsPending = false,
    ): Response
    {
        $rows = $this->filters->all();
        $canDelete = $this->hasPermission(Permission::DELETE);
        if ($canDelete) {
            foreach ($rows as &$row) {
                $row['delete_token'] = $this->tokens->getToken('creditjet-delete-filter-' . (int) $row['id'])->getValue();
            }
            unset($row);
        }
        if ($filter === null && $this->hasPermission(Permission::CREATE)) {
            $filter = $this->filterForm(null);
        }

        $settingsView = $settings->createView();
        $filterView = $filter?->createView();
        $canUpdate = !$settings->isDisabled();
        $errors = $this->errorSummary($settings, $settingsView, CreditJetConfigurationType::FIELDS);
        if ($filter !== null) {
            $errors = array_merge($errors, $this->errorSummary($filter, $filterView, [
                'filters' => array_keys($filter->all()),
            ], 'filters'));
        }
        $design = JetButtonDesign::read(static fn (string $key) => $settingsView[strtolower($key)]->vars['value']);

        return $this->page($tab, [
            'settingsForm' => $settingsView,
            'settingsPending' => $settingsPending,
            'fieldGroups' => CreditJetConfigurationType::FIELDS,
            'errors' => $errors,
            'errorTabs' => array_column($errors, 'tab'),
            'filterForm' => $filterView,
            'editId' => $id,
            'filters' => $rows,
            'canUpdate' => $canUpdate,
            'canDelete' => $canDelete,
            'nextReference' => $this->settings->nextReference(),
            'resetToken' => $canUpdate ? $this->tokens->getToken('creditjet-reset-design')->getValue() : null,
            'design' => $design,
            'designStyle' => JetButtonDesign::style($design),
            'designDefaults' => JetButtonDesign::DEFAULTS,
            'designLimits' => JetButtonDesign::LIMITS,
            'buttonCssVersion' => filemtime(_PS_MODULE_DIR_ . 'creditjet/css/creditjet_wide_button.css'),
            'palettes' => array_map(static fn (array $palette): array => $palette + [
                'style' => JetButtonDesign::paletteStyle($palette),
            ], JetButtonDesign::PALETTES),
            'cardEnabled' => $settingsView->children['jet_card_in']->vars['value'] === '1',
        ], $status);
    }

    private function authorize(string $permission): int
    {
        $user = $this->getUser();
        $context = Context::getContext();
        $shopId = (int) ($context->shop->id ?? 0);
        if (!$user instanceof Employee || $user->getId() !== (int) ($context->employee->id ?? 0)
            || !$context->employee->hasAuthOnShop($shopId)
            || !$this->hasPermission(Permission::READ) || !$this->hasPermission($permission)) {
            throw $this->createAccessDeniedException('Нямате права за тази операция.');
        }

        return $shopId;
    }

    private function authorizeInSingleShop(string $permission): int
    {
        $shopId = $this->authorize($permission);
        if (!JetAdminShopScope::allows($shopId)) {
            throw $this->createAccessDeniedException(JetAdminShopScope::MESSAGE);
        }

        return $shopId;
    }

    private function hasPermission(string $permission): bool
    {
        $moduleId = (int) Module::getModuleIdByName('creditjet');

        return $moduleId > 0 && $this->isGranted($permission, self::PERMISSIONS)
            && Module::getPermissionStatic($moduleId, $permission === Permission::READ ? 'view' : 'configure');
    }

    private function addFormErrors(FormInterface $form, array $errors): void
    {
        foreach ($errors as $field => $message) {
            $origin = $form->has($field) ? $form->get($field) : $form;
            if ($origin === $form || count($origin->getErrors(true)) === 0) {
                $origin->addError(new FormError($message));
            }
        }
    }

    private function errorSummary(FormInterface $form, FormView $view, array $sections, ?string $defaultTab = null): array
    {
        $summary = [];
        foreach ($form->getErrors(true) as $error) {
            $origin = $error->getOrigin() ?? $form;
            while ($origin !== $form && $origin->getParent() !== $form) {
                $origin = $origin->getParent();
            }
            $name = $origin === $form ? '' : $origin->getName();
            $field = $view->children[$name] ?? null;
            $id = ($field ?? $view)->vars['id'] . '-error';
            $tab = $defaultTab;
            foreach ($sections as $section => $fields) {
                if (in_array($name, $fields, true)) {
                    $tab = $section;
                    break;
                }
            }
            $target = $field?->vars['id'];
            if ($field !== null) {
                $attributes = ['aria-invalid' => 'true', 'aria-describedby' => $id];
                if ($field->vars['help']) {
                    $attributes['aria-describedby'] .= ' ' . $target . '_help';
                }
                $field->vars['attr'] = $attributes + $field->vars['attr'];
                if ($name === 'jet_button_scheme') {
                    foreach ($field->children as $choice) {
                        $choice->vars['attr'] = $attributes + $choice->vars['attr'];
                    }
                    $target = reset($field->children)->vars['id'];
                } elseif ($tab === 'management' || $name === 'jet_btn_logo') {
                    $target .= '_switch';
                }
            }

            $summary[$id] ??= ['id' => $id, 'tab' => $tab, 'label' => $field?->vars['label'], 'target' => $target, 'messages' => []];
            $message = $error->getMessage();
            $summary[$id]['messages'][$message] = $message;
        }

        return $summary;
    }

    private function page(string $tab, array $data, int $status): Response
    {
        $assets = _PS_MODULE_DIR_ . 'creditjet/views/';
        $opc = Module::isEnabled('ps_onepagecheckout') ? Module::getInstanceByName('ps_onepagecheckout') : null;
        $response = new Response('', $status);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $this->render('@Modules/creditjet/views/templates/admin/form.html.twig', $data + [
            'tabs' => self::TABS,
            'activeTab' => $tab,
            'layoutTitle' => 'ПБ Лични Финанси - кредитен калкулатор',
            'showOpcWarning' => $opc instanceof \Ps_Onepagecheckout && $opc->isOnePageCheckoutEnabled(),
            'cssVersion' => filemtime($assets . 'css/creditjetAdmin.css'),
            'jsVersion' => filemtime($assets . 'js/creditjetForms.js'),
        ], $response);
    }
}
