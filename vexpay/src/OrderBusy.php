<?php

/**
 * VEX Pay for PrestaShop
 *
 * @author    Chu Capital, C.A.
 * @copyright Chu Capital, C.A.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace VexPay\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Another request held the order's cart lock for too long. Nothing was changed: a webhook answers
 * 500 so VEX Pay retries it, and a check (return, admin view, cron) leaves the order for the next one.
 */
final class OrderBusy extends \RuntimeException
{
}
