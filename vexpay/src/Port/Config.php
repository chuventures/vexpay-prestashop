<?php

/**
 * VEX Pay for PrestaShop
 *
 * @author    Chu Capital, C.A.
 * @copyright Chu Capital, C.A.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace VexPay\PrestaShop\Port;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Settings stored per shop (PrestaShop's Configuration in the module). */
interface Config
{
    public function get(string $key, int $shopId): ?string;

    public function set(string $key, ?string $value, int $shopId): void;
}
