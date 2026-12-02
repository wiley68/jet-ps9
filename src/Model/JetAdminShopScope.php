<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Db;

final class JetAdminShopScope
{
    public const MESSAGE = 'Настройките и лихвените филтри са достъпни само при инсталация с един магазин.';

    public static function allows(int $contextShopId): bool
    {
        // Shop::getShops() can hide shops that the current employee cannot access.
        $shops = Db::getInstance()->executeS(
            'SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'shop` WHERE `deleted` = 0 LIMIT 2',
            true,
            false
        );

        return $contextShopId > 0 && is_array($shops) && count($shops) === 1
            && (int) $shops[0]['id_shop'] === $contextShopId;
    }
}
