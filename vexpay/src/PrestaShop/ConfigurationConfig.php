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

use VexPay\PrestaShop\Port\Config;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Per-shop values in PrestaShop's Configuration table. */
final class ConfigurationConfig implements Config
{
    public function get(string $key, int $shopId): ?string
    {
        $shop = new \Shop($shopId);
        $value = \Configuration::get($key, null, (int) $shop->id_shop_group, $shopId);

        return $value === false || $value === null ? null : (string) $value;
    }

    public function set(string $key, ?string $value, int $shopId): void
    {
        $shop = new \Shop($shopId);
        \Configuration::updateValue($key, (string) $value, false, (int) $shop->id_shop_group, $shopId);
    }
}
