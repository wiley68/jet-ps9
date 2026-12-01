<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Db;

final class JetNativeConfirmation
{
    private const MARKER = '{jet_native_order_operation}';
    private static array $operations = [];

    public static function create(int $shop, int $cart, string $reference, callable $createOrder): mixed
    {
        $marker = bin2hex(random_bytes(24));
        self::$operations[$marker] = [$shop, $cart, $reference];
        try {
            return $createOrder([self::MARKER => $marker]);
        } finally {
            unset(self::$operations[$marker]);
        }
    }

    public static function allow(array $mail): bool
    {
        $marker = $mail['templateVars'][self::MARKER] ?? null;

        if (($mail['template'] ?? null) !== 'order_conf' || !is_string($marker) || !isset(self::$operations[$marker])) {
            return true;
        }
        [$shop, $cart, $reference] = self::$operations[$marker];
        $id = (int) ($mail['templateVars']['{id_order}'] ?? 0);
        if ($shop !== (int) ($mail['idShop'] ?? 0) || $id <= 0) {
            return true;
        }

        return !(bool) Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = '
            . $id . ' AND `id_cart` = ' . $cart . ' AND `id_shop` = ' . $shop
            . " AND `reference` = '" . pSQL($reference) . "' AND `module` = 'creditjet'", false);
    }
}
