<?php

/**
 * VEX Pay for PrestaShop
 *
 * @author    Chu Capital, C.A.
 * @copyright Chu Capital, C.A.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace VexPay\PrestaShop\PrestaShop;

use VexPay\PrestaShop\Port\Payments;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** The vexpay_payment table (design D3). */
final class DbPayments implements Payments
{
    /** How long a second submit of the same cart waits for the first one (order and session). */
    private const LOCK_SECONDS = 15;

    public const TABLE = 'vexpay_payment';

    private const COLUMNS = [
        'id_shop', 'id_cart', 'id_order', 'reference', 'session_id', 'checkout_url', 'session_closed', 'payment_id',
        'method', 'status', 'reported', 'closed', 'canceled', 'follow_up', 'sync_failures', 'next_sync_at', 'alerted',
        'last_checked_at', 'created_at', 'updated_at',
    ];

    public static function installSql(): string
    {
        return 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
            `id_vexpay_payment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_shop` INT UNSIGNED NOT NULL,
            `id_cart` INT UNSIGNED NOT NULL,
            `id_order` INT UNSIGNED NOT NULL DEFAULT 0,
            `reference` VARCHAR(64) NOT NULL,
            `session_id` VARCHAR(64) NULL,
            `checkout_url` VARCHAR(255) NULL,
            `session_closed` TINYINT(1) NULL,
            `payment_id` VARCHAR(64) NULL,
            `method` VARCHAR(32) NULL,
            `status` VARCHAR(16) NULL,
            `reported` VARCHAR(16) NOT NULL DEFAULT \'none\',
            `closed` TINYINT(1) NOT NULL DEFAULT 0,
            `canceled` TINYINT(1) NOT NULL DEFAULT 0,
            `follow_up` VARCHAR(32) NULL,
            `sync_failures` INT UNSIGNED NOT NULL DEFAULT 0,
            `next_sync_at` INT UNSIGNED NULL,
            `alerted` TINYINT(1) NOT NULL DEFAULT 0,
            `last_checked_at` INT UNSIGNED NULL,
            `created_at` INT UNSIGNED NOT NULL,
            `updated_at` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`id_vexpay_payment`),
            UNIQUE KEY `vexpay_cart` (`id_cart`),
            UNIQUE KEY `vexpay_reference` (`reference`),
            KEY `vexpay_order` (`id_order`),
            KEY `vexpay_open` (`id_shop`, `closed`, `updated_at`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';
    }

    public function findByCart(int $cartId): ?array
    {
        return $this->one('`id_cart` = ' . (int) $cartId);
    }

    public function findByOrder(int $orderId): ?array
    {
        return $orderId > 0 ? $this->one('`id_order` = ' . (int) $orderId) : null;
    }

    public function findByReference(string $reference): ?array
    {
        return $this->one('`reference` = \'' . pSQL($reference) . '\'');
    }

    public function lockCart(int $cartId): bool
    {
        return (int) \Db::getInstance()->getValue('SELECT GET_LOCK(\'' . pSQL(self::lockName($cartId)) . '\', ' . self::LOCK_SECONDS . ')') === 1;
    }

    public function unlockCart(int $cartId): void
    {
        \Db::getInstance()->getValue('SELECT RELEASE_LOCK(\'' . pSQL(self::lockName($cartId)) . '\')');
    }

    /** MySQL lock names are server-wide and at most 64 characters: name the database and prefix too. */
    private static function lockName(int $cartId): string
    {
        return 'vexpay_cart_' . substr(hash('sha256', _DB_NAME_ . '|' . _DB_PREFIX_), 0, 16) . '_' . $cartId;
    }

    public function insert(array $row): bool
    {
        $data = $this->clean($row);
        try {
            return (bool) \Db::getInstance()->insert(self::TABLE, $data, true, true, \Db::INSERT_IGNORE)
                && (int) \Db::getInstance()->Affected_Rows() === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    public function update(int $id, array $fields): void
    {
        if ($fields === []) {
            return;
        }
        \Db::getInstance()->update(self::TABLE, $this->clean($fields), '`id_vexpay_payment` = ' . (int) $id, 0, true);
    }

    public function quiet(int $shopId, int $before, int $limit): array
    {
        return $this->many('`id_shop` = ' . (int) $shopId . ' AND `closed` = 0 AND `session_id` IS NOT NULL AND `updated_at` < ' . (int) $before . ' ORDER BY `updated_at` ASC LIMIT ' . (int) $limit);
    }

    public function dueRetries(int $shopId, int $now, int $maxFailures, int $limit): array
    {
        return $this->many('`id_shop` = ' . (int) $shopId . ' AND `next_sync_at` IS NOT NULL AND `next_sync_at` <= ' . (int) $now . ' AND `sync_failures` < ' . (int) $maxFailures . ' ORDER BY `next_sync_at` ASC LIMIT ' . (int) $limit);
    }

    /** @return array<string, mixed>|null */
    private function one(string $where): ?array
    {
        $row = \Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE ' . $where);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return list<array<string, mixed>> */
    private function many(string $where): array
    {
        $rows = \Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE ' . $where);

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function clean(array $row): array
    {
        $out = [];
        foreach ($row as $column => $value) {
            if (!in_array($column, self::COLUMNS, true)) {
                continue;
            }
            if ($value === null) {
                $out[$column] = null;
            } elseif (is_bool($value) || is_int($value)) {
                $out[$column] = (int) $value;
            } else {
                $out[$column] = pSQL((string) $value);
            }
        }

        return $out;
    }
}
