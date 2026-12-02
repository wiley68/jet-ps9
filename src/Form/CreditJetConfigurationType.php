<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Form;

use PrestaShop\Module\CreditJet\Model\JetButtonDesign;
use PrestaShop\Module\CreditJet\Model\JetFinancialRules;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CreditJetConfigurationType extends AbstractType
{
    public const FIELDS = [
        'management' => ['jet_status_in', 'jet_cart_show', 'jet_card_in', 'jet_vnoska'],
        'functional' => ['jet_email', 'jet_id', 'jet_vnoski_default', 'jet_purcent', 'jet_purcent_card', 'jet_minprice'],
        'visual' => [
            'jet_gap', 'jet_z1', 'jet_button_type', 'jet_button_scheme', 'jet_btn_text', 'jet_btn_text_card',
            'jet_btn_logo', 'jet_btn_max_width', 'jet_btn_round', 'jet_btn_font',
        ],
    ];
    public const REGULAR_RATES = ['0.00', '0.80', '0.99', '1.00', '1.10', '1.20', '1.40'];
    public const CARD_RATES = ['0.00', '0.80', '0.90', '0.99', '1.00', '1.10', '1.20', '1.40'];

    private const TEXT = [
        'jet_status_in' => [
            'Включи модула',
            'Показвай бутоните за закупуване на кредит през ПБ Лични Финанси',
        ],
        'jet_cart_show' => [
            'Покажи бутоните в количката',
            'Показвай бутоните за закупуване на кредит през ПБ Лични Финанси в количката',
        ],
        'jet_card_in' => [
            'Използвайте метод на плащане чрез кредитна карта',
            'Предоставя се възможност за закупуване на кредит през ПБ Лични Финанси със заявката за лизинг направена по метода с кредитна карта',
        ],
        'jet_vnoska' => [
            'Покажи вноска',
            'Дали да се показва текст, в дясно от бутона указващ месечната вноска за избрания период на лизинг?',
        ],
        'jet_email' => [
            'Избери email за изпращане',
            'Получатели на банковите заявления. Използвайте "pf-online.shop@postbank.bg" за изпращане на заявките към ПБ Лични Финанси. Въведете валидни адреси, разделени със запетая. При празен списък заявката се регистрира в магазина за ръчна обработка, без изпращане до банката. При невалиден адрес заявката не се приема. Няма автоматичен резервен получател.',
        ],
        'jet_id' => [
            'Избери идентификатор на магазина за изпращане',
            'Избери идентификатор на магзина, който да се изпраща към Банката заедно със заявката за лизинг. По този идентификатор Банката ще разпознава Вашите заявки',
        ],
        'jet_vnoski_default' => [
            'Избор на брой вноски по-подразбиране',
            'Избор на брой вноски по-подразбиране в продуктовата страница',
        ],
        'jet_purcent' => ['Избор на процент лихва', 'Избор на процент лихва'],
        'jet_purcent_card' => [
            'Процент за лихва чрез кредитна карта',
            'Избор на таблица за процент за лихва за заявката за лизинг направена по метода с кредитна карта',
        ],
        'jet_minprice' => [
            'Минимална сума',
            'Минимално възможната сума на стоките за закупуване на кредит през ПБ Лични Финанси',
        ],
        'jet_gap' => [
            'Празно място над бутона',
            'Празно място над бутона в px. Използва се за подредба на бутоните, когато са повече от един',
        ],
        'jet_z1' => [
            'Заглавие на блока',
            'Удебелен текст над бутона. Ако се остави празно, текстът няма да се показва.',
        ],
        'jet_button_type' => [
            'Вид на бутона',
            'От тук можете да си изберете вида на бутоните които ще се показват в продуктовата и в страницата количка.',
        ],
        'jet_button_scheme' => ['Цветова схема на бутона', null],
        'jet_btn_text' => ['Текст на основния бутон', 'Текстът в първия ред на персонализирания бутон.'],
        'jet_btn_text_card' => ['Текст на картовия бутон', 'Текстът в първия ред на бутона за кредитна карта.'],
        'jet_btn_logo' => [
            'Покажи лого в бутона',
            'Определя дали да се показва логото на ПБ Лични Финанси в персонализирания бутон.',
        ],
        'jet_btn_max_width' => [
            'Максимална ширина на бутона',
            'Ширина в px. Може да зададете стойност ръчно или с плъзгача (30–1200).',
        ],
        'jet_btn_round' => ['Радиус на закръгление', 'Радиус в px. 0 означава бутони без закръгление.'],
        'jet_btn_font' => [
            'Размер на шрифт в бутона',
            'Размер в px за текстовете в персонализирания бутон (6–36).',
        ],
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $section = $options['section'];
        $fields = self::FIELDS[$section];
        $terms = array_map('strval', JetFinancialRules::allowedTerms(301));
        $choices = [
            'jet_vnoski_default' => array_combine(array_map(static fn (string $term) => $term . ' месеца', $terms), $terms),
            'jet_purcent' => self::rateChoices(self::REGULAR_RATES),
            'jet_purcent_card' => self::rateChoices(self::CARD_RATES),
            'jet_button_type' => ['Стандартен бутон' => 'standard', 'Персонализиран дизайн' => 'wide'],
            'jet_button_scheme' => array_combine(
                array_column(JetButtonDesign::PALETTES, 'short'),
                array_map('strval', array_keys(JetButtonDesign::PALETTES))
            ),
        ];

        foreach ($fields as $field) {
            [$label, $help] = self::TEXT[$field];
            $common = ['label' => $label, 'help' => $help, 'invalid_message' => 'Невалидна стойност.'];
            if ($section === 'management' || $field === 'jet_btn_logo') {
                $builder->add($field, HiddenType::class, $common + ['trim' => false]);
            } elseif (isset($choices[$field])) {
                $builder->add($field, ChoiceType::class, $common + [
                    'choices' => $choices[$field],
                    'choice_translation_domain' => false,
                    'expanded' => $field === 'jet_button_scheme',
                ]);
            } else {
                $builder->add($field, TextType::class, $common + ['required' => false, 'trim' => false, 'empty_data' => '']);
            }
        }

        // An omitted bank recipient field must not become an explicit blank list.
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use ($fields): void {
            $submitted = $event->getData();
            if (!is_array($submitted) || array_diff($fields, array_keys($submitted))) {
                $event->getForm()->addError(new FormError('Имате непопълнени данни!'));
            } elseif (array_diff(array_keys($submitted), [...$fields, '_token'])) {
                $event->getForm()->addError(new FormError('Невалидни полета в настройките.'));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('section');
        $resolver->setAllowedValues('section', array_keys(self::FIELDS));
        $resolver->setDefaults([
            'translation_domain' => false,
            'csrf_message' => 'Невалиден или липсващ защитен код. Презаредете страницата.',
        ]);
    }

    public static function rateChoices(array $rates): array
    {
        return array_combine(array_map(static fn (string $rate) => $rate . '% за целия период', $rates), $rates);
    }
}
