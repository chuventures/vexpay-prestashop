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

use VexPay\PrestaShop\Core\ApiError;
use VexPay\PrestaShop\Core\Client;
use VexPay\PrestaShop\Core\Contract;
use VexPay\PrestaShop\Port\Orders;
use VexPay\PrestaShop\Port\Payments;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The buyer chose VEX Pay (design D1): the order is created in the waiting state, then one
 * checkout session for its total. A repeat for the same cart reuses both.
 */
final class Checkout
{
    /**
     * @param \Closure(int): ?Client $clientForShop
     */
    public function __construct(
        private readonly Payments $payments,
        private readonly Orders $orders,
        private readonly \Closure $clientForShop,
    ) {
    }

    /**
     * @param array{cartId: int, shopId: int, currency: string, total: float} $cart
     * @param \Closure(int): array{successUrl: string, cancelUrl: string} $urls the return URLs for an order id
     *
     * @return array{redirect: string}|array{confirmation: int}|array{error: string}
     */
    public function start(array $cart, \Closure $urls, int $now): array
    {
        $cartId = $cart['cartId'];
        $known = $this->known($this->payments->findByCart($cartId));
        if ($known !== null) {
            return $known;
        }
        // Two submits of the same cart in flight at once (a double click) would both place an order:
        // the second waits here for the first, then finds its order and session.
        if (!$this->payments->lockCart($cartId)) {
            return ['error' => Text::BUYER_CANNOT_START];
        }
        try {
            return $this->known($this->payments->findByCart($cartId)) ?? $this->startLocked($cart, $urls, $now);
        } finally {
            $this->payments->unlockCart($cartId);
        }
    }

    /**
     * Where a cart that already has its order and session goes: the confirmation once closed, else the
     * same checkout. Null when it still needs an order or a session.
     *
     * @param array<string, mixed>|null $row
     *
     * @return array{redirect: string}|array{confirmation: int}|null
     */
    private function known(?array $row): ?array
    {
        if ($row === null || (int) $row['id_order'] <= 0) {
            return null;
        }
        if ((bool) $row['closed']) {
            return ['confirmation' => (int) $row['id_order']];
        }
        if (is_string($row['checkout_url'] ?? null) && $row['checkout_url'] !== '') {
            return ['redirect' => $row['checkout_url']];
        }

        return null;
    }

    /**
     * @param array{cartId: int, shopId: int, currency: string, total: float} $cart
     * @param \Closure(int): array{successUrl: string, cancelUrl: string} $urls
     *
     * @return array{redirect: string}|array{error: string}
     */
    private function startLocked(array $cart, \Closure $urls, int $now): array
    {
        $cartId = $cart['cartId'];
        $shopId = $cart['shopId'];
        $row = $this->payments->findByCart($cartId);

        $client = ($this->clientForShop)($shopId);
        if ($client === null) {
            return ['error' => Text::BUYER_CANNOT_START];
        }

        if ($row === null) {
            $orderId = $this->orders->orderIdForCart($cartId);
            if ($orderId === null) {
                try {
                    $orderId = $this->orders->placeOrder($cartId, $cart['total']);
                } catch (\Throwable) {
                    // A second click may have placed it a moment ago.
                    $orderId = $this->orders->orderIdForCart($cartId);
                }
            }
            if ($orderId === null || $orderId <= 0) {
                return ['error' => Text::BUYER_CANNOT_START];
            }
            $built = Contract::buildReference(WebhookHandler::PREFIX, $shopId . '_' . $this->orders->orderReference($orderId));
            if (!isset($built['reference'])) {
                return ['error' => Text::BUYER_CANNOT_START];
            }
            $inserted = $this->payments->insert([
                'id_shop' => $shopId,
                'id_cart' => $cartId,
                'id_order' => $orderId,
                'reference' => $built['reference'],
                'reported' => 'none',
                'closed' => 0,
                'canceled' => 0,
                'sync_failures' => 0,
                'alerted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $row = $this->payments->findByCart($cartId);
            if ($row === null) {
                return ['error' => Text::BUYER_CANNOT_START];
            }
            if (!$inserted && is_string($row['checkout_url'] ?? null) && $row['checkout_url'] !== '') {
                return ['redirect' => $row['checkout_url']];
            }
        }

        $orderId = (int) $row['id_order'];
        $reference = (string) $row['reference'];
        $amount = round($cart['total'], 2);
        $params = [
            strtoupper($cart['currency']) === 'VES' ? 'amountVes' : 'amountUsd' => $amount,
            'reference' => $reference,
            'description' => 'Pedido ' . $this->orders->orderReference($orderId),
            'metadata' => ['platform' => 'prestashop', 'shopId' => (string) $shopId, 'orderId' => (string) $orderId],
        ] + $urls($orderId);

        try {
            // Same reference, same body: VEX Pay replays the first session for a second click.
            $session = $client->createCheckoutSession($params, 'ps-session-' . $reference);
        } catch (ApiError) {
            return ['error' => Text::BUYER_CANNOT_START];
        }
        $url = is_string($session['url'] ?? null) ? $session['url'] : '';
        if ($url === '' || !is_string($session['id'] ?? null)) {
            return ['error' => Text::BUYER_CANNOT_START];
        }
        $this->payments->update((int) $row['id_vexpay_payment'], [
            'session_id' => $session['id'],
            'checkout_url' => $url,
            'session_closed' => 0,
            'updated_at' => $now,
        ]);

        return ['redirect' => $url];
    }
}
