<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Db;
use DomainException;
use Language;
use OrderState;
use Validate;

final class JetOrderState
{
    private const NAME = 'Очаква одобрение за кредит';

    public static function install(): bool
    {
        $id = self::id();
        $state = new OrderState($id ?: null);
        foreach (Language::getLanguages(false) as $language) {
            $state->name[(int) $language['id_lang']] = self::NAME;
        }
        $state->module_name = 'creditjet';
        $state->color = '#4169E1';
        $state->unremovable = true;
        $state->hidden = false;
        foreach (['send_email', 'logable', 'paid', 'invoice', 'delivery', 'shipped', 'pdf_invoice', 'pdf_delivery'] as $flag) {
            $state->$flag = false;
        }

        return $id ? $state->update() : $state->add();
    }

    public static function requireUnpaid(): int
    {
        $id = self::id();
        $state = new OrderState($id ?: null);
        if (!Validate::isLoadedObject($state) || $state->module_name !== 'creditjet' || $state->deleted) {
            throw new DomainException('financing_order_state_unavailable');
        }
        foreach (['send_email', 'logable', 'paid', 'invoice', 'delivery', 'shipped', 'pdf_invoice', 'pdf_delivery'] as $flag) {
            if ($state->$flag) {
                throw new DomainException('financing_order_state_unavailable');
            }
        }

        return $id;
    }

    private static function id(): int
    {
        // Retain the module-owned state and all native references on uninstall.
        return (int) Db::getInstance()->getValue('SELECT `id_order_state` FROM `' . _DB_PREFIX_
            . "order_state` WHERE `module_name` = 'creditjet' AND `deleted` = 0 ORDER BY `id_order_state`", false);
    }
}
