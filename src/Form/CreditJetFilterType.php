<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CreditJetFilterType extends AbstractType
{
    private const LABELS = [
        'jet_product_id' => 'Продуктов ID номер. Идентификатора на даден продукт в системата на PrestaShop. Id #. Филтъра действа за всички продукти ако използвате глобалния символ *:',
        'jet_product_percent' => 'Избери процент оскъпяване. Избирате процента оскъпяване който да действа за филтъра. Ако изберете "Не показвай бутона", бутона няма да се показва в продуктовата страница.:',
        'jet_product_meseci' => 'За кои месечни вноски действа филтъра. За разделител между цифрите за месеци се използва подчертаващо тире.:',
        'jet_product_price' => 'Цена на продукта над която да се задейства този филтър. Ако оставите 0 филтъра ще действа за всяка цена.:',
        'jet_product_start' => 'Начало за действие на филтъра. Датата от която започва да действа този филтър.:',
        'jet_product_end' => 'Край за действие на филтъра. Датата на която приклчва действието на филтъра.:',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (self::LABELS as $field => $label) {
            $common = ['label' => $label, 'invalid_message' => 'Невалидна стойност.'];
            if ($field === 'jet_product_percent') {
                $builder->add($field, ChoiceType::class, $common + [
                    'choices' => ['Не показвай бутона' => '-1.00'] + CreditJetConfigurationType::rateChoices(CreditJetConfigurationType::REGULAR_RATES),
                    'placeholder' => false,
                    'choice_translation_domain' => false,
                ]);
            } else {
                $attributes = $field === 'jet_product_price' ? ['step' => '0.01', 'min' => '0'] : [];
                $builder->add($field, TextType::class, $common + ['trim' => false, 'attr' => $attributes]);
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => false,
            'csrf_message' => 'Невалиден или липсващ защитен код. Презаредете страницата.',
        ]);
    }
}
