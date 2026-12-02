<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Form;

use Configuration;
use Db;
use DomainException;
use PrestaShop\Module\CreditJet\Model\JetAdminWriteLock;
use PrestaShop\Module\CreditJet\Model\JetBankMessage;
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

    public function getConfiguration(string $section): array
    {
        $values = [];
        foreach (CreditJetConfigurationType::FIELDS[$section] as $field) {
            $value = (string) $this->configuration->get(strtoupper($field));
            if ($section === 'management') {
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

    public function updateConfiguration(string $section, array $data): array
    {
        $errors = $this->errors($section, $data);
        if ($errors) {
            return $errors;
        }

        JetAdminWriteLock::run('configuration', function (Db $db) use ($section, $data): void {
            if (!$db->execute('START TRANSACTION', false)) {
                throw new RuntimeException('Could not start the configuration transaction.');
            }
            try {
                foreach (CreditJetConfigurationType::FIELDS[$section] as $field) {
                    $this->configuration->set(strtoupper($field), $data[$field]);
                }
                if (!$db->execute('COMMIT', false)) {
                    throw new RuntimeException('Configuration commit failed.');
                }
            } catch (Throwable $error) {
                $db->execute('ROLLBACK', false);
                // Redirect after rollback so the legacy in-memory configuration is discarded.
                throw new RuntimeException('Could not write the configuration.', 0, $error);
            }
        });

        return [];
    }

    private function errors(string $section, array $data): array
    {
        $fields = CreditJetConfigurationType::FIELDS[$section];
        if (array_diff($fields, array_keys($data)) || array_diff(array_keys($data), $fields)) {
            return ['' => 'Невалидни полета в настройките.'];
        }

        if ($section === 'management') {
            return array_map(
                static fn () => 'Изберете една от двете стойности.',
                array_filter($data, static fn ($value) => !in_array($value, ['0', '1'], true))
            );
        }
        if ($section === 'visual') {
            $errors = [];
            if (!is_string($data['jet_gap']) || !preg_match('/\A[0-9]{1,10}\z/', $data['jet_gap'])
                || (float) $data['jet_gap'] > 2147483647) {
                $errors['jet_gap'] = 'Въведете цяло неотрицателно число.';
            }
            if (!$this->isPlainText($data['jet_z1'])) {
                $errors['jet_z1'] = 'Въведете текст на един ред без HTML.';
            }
            return $errors;
        }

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
