<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Form;

use Configuration;
use Db;
use DomainException;
use PrestaShop\Module\CreditJet\Model\JetAdminWriteLock;
use PrestaShop\Module\CreditJet\Model\JetBankMessage;
use PrestaShop\Module\CreditJet\Model\JetButtonDesign;
use PrestaShop\Module\CreditJet\Model\JetDeliveryBoundary;
use PrestaShop\Module\CreditJet\Model\JetFinancialRules;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use RuntimeException;
use Throwable;

final class CreditJetConfigurationDataConfiguration
{
    public function __construct(private readonly ConfigurationInterface $configuration)
    {
    }

    public function getConfiguration(): array
    {
        $values = [];
        $design = JetButtonDesign::read($this->configuration->get(...));
        foreach (array_merge(...array_values(CreditJetConfigurationType::FIELDS)) as $field) {
            $value = $design[$field] ?? (string) $this->configuration->get(strtoupper($field));
            if (in_array($field, CreditJetConfigurationType::FIELDS['management'], true)) {
                $value = (int) $value === 1 ? '1' : '0';
            } elseif (in_array($field, ['jet_purcent', 'jet_purcent_card'], true) && preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $value)) {
                $value = JetFinancialRules::format((float) $value);
            }
            $values[$field] = $value;
        }

        return $values;
    }

    public function nextReference(): string
    {
        $configured = $this->configuration->get('JET_COUNT');
        $scope = hash('sha256', (string) $this->configuration->get('JET_ID'));
        $floor = Db::getInstance()->getValue(
            'SELECT `next_number` FROM `' . _DB_PREFIX_ . "jet_bank_counter` WHERE `merchant_scope` = '$scope'",
            false
        );

        return preg_match('/\A[0-9]{1,18}\z/', (string) $configured) && (int) $configured > 0
            ? (string) max((int) $configured, (int) $floor)
            : '';
    }

    public function validateConfiguration(array $data): array
    {
        $fields = CreditJetConfigurationType::FIELDS;
        $expected = array_merge(...array_values($fields));
        if (array_diff($expected, array_keys($data)) || array_diff(array_keys($data), $expected)) {
            return ['' => 'Невалидни полета в настройките.'];
        }

        $switches = array_intersect_key($data, array_flip($fields['management']));
        return array_map(
            static fn () => 'Изберете една от двете стойности.',
            array_filter($switches, static fn ($value) => !in_array($value, ['0', '1'], true))
        ) + $this->functionalErrors($data) + $this->visualErrors($data);
    }

    public function updateConfiguration(array $data): array
    {
        $errors = $this->validateConfiguration($data);
        if ($errors) {
            return $errors;
        }

        if ($data['jet_button_type'] === 'standard') {
            $data = array_diff_key($data, $this->customDesignDefaults());
        }
        $this->writeConfiguration($data);

        return [];
    }

    public function resetButtonDesign(): void
    {
        $this->writeConfiguration($this->customDesignDefaults());
    }

    private function customDesignDefaults(): array
    {
        return array_diff_key(JetButtonDesign::DEFAULTS, ['jet_button_type' => true]);
    }

    private function writeConfiguration(array $data): void
    {
        JetAdminWriteLock::run('configuration', function (Db $db) use ($data): void {
            if (!$db->execute('START TRANSACTION', false)) {
                throw new RuntimeException('Could not start the configuration transaction.');
            }
            try {
                foreach ($data as $field => $value) {
                    $this->configuration->set(strtoupper($field), $value);
                }
                if (!$db->execute('COMMIT', false)) {
                    throw new RuntimeException('Configuration commit failed.');
                }
            } catch (Throwable $error) {
                try {
                    $db->execute('ROLLBACK', false);
                } finally {
                    // Legacy Configuration caches its writes before the transaction commits.
                    Configuration::resetStaticCache();
                }
                throw new RuntimeException('Could not write the configuration.', 0, $error);
            }
        });
    }

    private function visualErrors(array $data): array
    {
        $errors = [];
        if (!is_string($data['jet_gap']) || !preg_match('/\A[0-9]{1,10}\z/', $data['jet_gap'])
            || (float) $data['jet_gap'] > 2147483647) {
            $errors['jet_gap'] = 'Въведете цяло неотрицателно число.';
        }
        if (!$this->isPlainText($data['jet_z1'])) {
            $errors['jet_z1'] = 'Въведете текст на един ред без HTML.';
        }
        foreach (array_keys(JetButtonDesign::DEFAULTS) as $field) {
            if (!JetButtonDesign::isValid($field, $data[$field])) {
                $errors[$field] = match ($field) {
                    'jet_btn_text', 'jet_btn_text_card' => 'Въведете текст на един ред без HTML.',
                    'jet_btn_logo' => 'Изберете една от двете стойности.',
                    default => 'Невалидна стойност.',
                };
            }
        }
        return $errors;
    }

    private function functionalErrors(array $data): array
    {
        $errors = [];
        $recipients = [];
        try {
            if (!is_string($data['jet_email']) || strlen($data['jet_email']) > 65535) {
                throw new DomainException('invalid_bank_configuration');
            }
            $recipients = JetDeliveryBoundary::bankRecipients($data['jet_email']);
        } catch (DomainException) {
            $errors['jet_email'] = 'Въведете валидни адреси, разделени със запетая, или оставете полето празно за ръчна обработка.';
        }
        if (!$this->isPlainText($data['jet_id']) || ($recipients && trim($data['jet_id']) === '')) {
            $errors['jet_id'] = 'Въведете валиден идентификатор на магазина. Той е задължителен при изпращане до банка.';
        }
        if (!in_array($data['jet_vnoski_default'], array_map('strval', JetFinancialRules::allowedTerms(301)), true)) {
            $errors['jet_vnoski_default'] = 'Изберете допустим брой вноски.';
        }
        foreach (['jet_purcent' => CreditJetConfigurationType::REGULAR_RATES, 'jet_purcent_card' => CreditJetConfigurationType::CARD_RATES] as $field => $rates) {
            if (!in_array($data[$field], $rates, true)) {
                $errors[$field] = 'Изберете допустим лихвен процент.';
            }
        }
        if (!is_string($data['jet_minprice']) || !preg_match('/\A[0-9]{1,14}(?:\.[0-9]{1,2})?\z/', $data['jet_minprice'])
            || (float) $data['jet_minprice'] < JetFinancialRules::MIN_PRINCIPAL) {
            $errors['jet_minprice'] = 'Въведете сума от поне 75 EUR с до два знака след десетичната точка.';
        }

        return $errors;
    }

    private function isPlainText(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 65535 && JetBankMessage::validText($value)
            && strip_tags($value) === $value;
    }
}
