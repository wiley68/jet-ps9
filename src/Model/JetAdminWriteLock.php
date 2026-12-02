<?php

declare(strict_types=1);

namespace PrestaShop\Module\CreditJet\Model;

use Db;
use RuntimeException;

final class JetAdminWriteLock
{
    public static function run(string $resource, callable $write): mixed
    {
        $db = Db::getInstance();
        $lock = hash('sha256', _DB_NAME_ . ':' . _DB_PREFIX_ . ':creditjet-admin:' . $resource);
        if ((int) $db->getValue("SELECT GET_LOCK('$lock', 3)", false) !== 1) {
            throw new RuntimeException('An administrative update is already in progress.');
        }

        try {
            return $write($db);
        } finally {
            $db->getValue("SELECT RELEASE_LOCK('$lock')", false);
        }
    }
}
