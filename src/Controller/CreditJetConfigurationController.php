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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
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
        $permission = $request->isMethod('POST') ? Permission::UPDATE : Permission::READ;
        $shopId = $this->authorize($permission);
        if (!JetAdminShopScope::allows($shopId)) {
            return $this->page('management', ['restriction' => JetAdminShopScope::MESSAGE], Response::HTTP_FORBIDDEN);
        }

        $tab = $request->query->getString('tab', 'management');
        if (!isset(self::TABS[$tab])) {
            throw $this->createNotFoundException();
        }
        if ($tab === 'filters') {
            if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) {
                throw new MethodNotAllowedHttpException(['GET', 'HEAD']);
            }

            return $this->filterPage();
        }

        $canUpdate = $this->hasPermission(Permission::UPDATE);
        $configuration = $this->settings->getConfiguration($tab);
        if ($tab === 'visual' && $request->isMethod('POST') && $request->request->getString('jet_reset_visual_defaults') === '1') {
            return $this->resetButtonDesign($request, $configuration['jet_button_type']);
        }

        $form = $this->forms->createNamed('creditjet_' . $tab, CreditJetConfigurationType::class, $configuration, [
            'section' => $tab,
            'action' => $this->generateUrl(self::PAGE, ['tab' => $tab]),
            'disabled' => !$canUpdate,
            'csrf_protection' => true,
            'csrf_token_id' => 'creditjet-settings-' . $tab,
        ]);
        $form->handleRequest($request);

        if ($request->isMethod('POST')) {
            if (!$form->isSubmitted()) {
                $form->addError(new FormError('Имате непопълнени данни!'));
            } elseif ($form->isValid()) {
                try {
                    $errors = $this->settings->updateConfiguration($tab, $form->getData());
                } catch (Exception) {
                    $this->addFlash('error', 'Настройките не бяха записани.');
                    return $this->redirectToRoute(self::PAGE, ['tab' => $tab], Response::HTTP_SEE_OTHER);
                }
                if (!$errors) {
                    $this->addFlash('success', 'Настройките са записани успешно.');
                    return $this->redirectToRoute(self::PAGE, ['tab' => $tab], Response::HTTP_SEE_OTHER);
                }
                $this->addFormErrors($form, $errors);
            }
        }

        $data = [
            'settingsForm' => $form->createView(),
            'canUpdate' => $canUpdate,
            'nextReference' => $tab === 'functional' ? $this->settings->nextReference() : null,
        ];
        if ($tab === 'visual') {
            $data += [
                'design' => $configuration,
                'designStyle' => JetButtonDesign::style($configuration),
                'designDefaults' => JetButtonDesign::DEFAULTS,
                'designLimits' => JetButtonDesign::LIMITS,
                'buttonCssVersion' => filemtime(_PS_MODULE_DIR_ . 'creditjet/css/creditjet_wide_button.css'),
                'palettes' => array_map(static fn (array $palette): array => $palette + [
                    'style' => JetButtonDesign::paletteStyle($palette),
                ], JetButtonDesign::PALETTES),
                'cardEnabled' => $this->settings->getConfiguration('management')['jet_card_in'] === '1',
            ];
        }

        return $this->page($tab, $data, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    private function resetButtonDesign(Request $request, string $savedType): Response
    {
        $submitted = $request->request->all('creditjet_visual');
        $token = $submitted['_token'] ?? null;
        if (!is_string($token) || !$this->tokens->isTokenValid(new CsrfToken('creditjet-settings-visual', $token))) {
            throw $this->createAccessDeniedException('Невалиден или липсващ защитен код.');
        }

        $type = $submitted['jet_button_type'] ?? $savedType;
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
        $this->authorizeFilter(Permission::UPDATE);

        return $this->filterPage($this->filterForm($id), $id);
    }

    public function create(Request $request): Response
    {
        return $this->saveFilter($request, null, $this->authorizeFilter(Permission::CREATE));
    }

    public function update(Request $request, int $id): Response
    {
        return $this->saveFilter($request, $id, $this->authorizeFilter(Permission::UPDATE));
    }

    public function delete(Request $request, int $id): Response
    {
        $this->authorizeFilter(Permission::DELETE);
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

        return $this->filterPage($form, $id, Response::HTTP_UNPROCESSABLE_ENTITY);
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

    private function filterPage(?FormInterface $form = null, ?int $id = null, int $status = Response::HTTP_OK): Response
    {
        $rows = $this->filters->all();
        $canDelete = $this->hasPermission(Permission::DELETE);
        if ($canDelete) {
            foreach ($rows as &$row) {
                $row['delete_token'] = $this->tokens->getToken('creditjet-delete-filter-' . (int) $row['id'])->getValue();
            }
            unset($row);
        }
        if ($form === null && $this->hasPermission(Permission::CREATE)) {
            $form = $this->filterForm(null);
        }

        return $this->page('filters', [
            'filterForm' => $form?->createView(),
            'editId' => $id,
            'filters' => $rows,
            'canUpdate' => $this->hasPermission(Permission::UPDATE),
            'canDelete' => $canDelete,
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

    private function authorizeFilter(string $permission): int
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
            ($form->has($field) ? $form->get($field) : $form)->addError(new FormError($message));
        }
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
