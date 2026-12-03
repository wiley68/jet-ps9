<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Db;
use DomainException;
use Throwable;

final class JetAdminShopScope
{
    public const MESSAGE = 'Настройките и лихвените филтри са достъпни само при инсталация с един магазин.';

    public static function allows(int $contextShopId): bool
    {
        if ($contextShopId <= 0) {
            return false;
        }

        // Count disabled shops too, independent of the current user's shop access.
        try {
            $shops = Db::getInstance()->executeS(
                'SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'shop` WHERE `deleted` = 0 LIMIT 2',
                true,
                false
            );
        } catch (Throwable $error) {
            return false;
        }

        if (!is_array($shops) || count($shops) !== 1) {
            return false;
        }
        $shopId = $shops[0]['id_shop'] ?? null;

        return $shopId === $contextShopId || $shopId === (string) $contextShopId;
    }

    public static function requireFinancing(int $contextShopId): void
    {
        if (!self::allows($contextShopId)) {
            throw new DomainException('financing_unavailable');
        }
    }
}
