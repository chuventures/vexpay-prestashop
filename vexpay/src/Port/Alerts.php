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

/** Something a person must look at (PrestaShop's log, Advanced Parameters > Logs, severity error). */
interface Alerts
{
    public function alert(string $message, int $orderId): void;
}
