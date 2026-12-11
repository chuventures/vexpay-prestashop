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

/** The PrestaShop orders the module touches. */
interface Orders
{
    public const PAID = 'paid';
    public const CANCELED = 'canceled';
    public const ERROR = 'error';
    public const REFUNDED = 'refunded';

    public function orderIdForCart(int $cartId): ?int;

    /** Creates the order in the module's waiting state (PaymentModule::validateOrder); returns its id. */
    public function placeOrder(int $cartId, float $total): int;

    public function orderReference(int $orderId): string;

    /** Moves the order to one of the states above. Throws when PrestaShop refuses. */
    public function setState(int $orderId, string $state, ?string $paymentId = null): void;

    /** A private order message, seen only in the back office. */
    public function addPrivateMessage(int $orderId, string $message): void;
}
