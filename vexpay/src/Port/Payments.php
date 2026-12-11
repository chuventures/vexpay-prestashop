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

/**
 * The vexpay_payment table: one row per order. A row is an array keyed by column:
 * id_vexpay_payment, id_shop, id_cart, id_order, reference, session_id, checkout_url,
 * session_closed (?int), payment_id, method, status, reported, closed, canceled, follow_up,
 * sync_failures, next_sync_at, alerted, last_checked_at, created_at, updated_at (unix seconds).
 */
interface Payments
{
    /** @return array<string, mixed>|null */
    public function findByCart(int $cartId): ?array;

    /** @return array<string, mixed>|null */
    public function findByOrder(int $orderId): ?array;

    /** @return array<string, mixed>|null */
    public function findByReference(string $reference): ?array;

    /**
     * Holds a lock on the cart until unlockCart (or the end of the request), so two submits of the same
     * cart in flight at once (a double click) place one order. False when it can't be had within a few seconds.
     */
    public function lockCart(int $cartId): bool;

    public function unlockCart(int $cartId): void;

    /**
     * Inserts a row; false when a row for the same cart already exists.
     *
     * @param array<string, mixed> $row
     */
    public function insert(array $row): bool;

    /** @param array<string, mixed> $fields */
    public function update(int $id, array $fields): void;

    /**
     * Open rows of a shop with a checkout session, untouched since $before.
     *
     * @return list<array<string, mixed>>
     */
    public function quiet(int $shopId, int $before, int $limit): array;

    /**
     * Rows of a shop whose failed order update is due for another try.
     *
     * @return list<array<string, mixed>>
     */
    public function dueRetries(int $shopId, int $now, int $maxFailures, int $limit): array;
}
