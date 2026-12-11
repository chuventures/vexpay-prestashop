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

use VexPay\PrestaShop\Core\Contract;
use VexPay\PrestaShop\Port\Alerts;
use VexPay\PrestaShop\Port\Orders;
use VexPay\PrestaShop\Port\Payments;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Applies one contract decision to a PrestaShop order: the order state, a private message and,
 * when PrestaShop refuses the change, the contract's retry and single alert. The webhook, the
 * cron URL, the buyer's return and the admin order view all end here.
 */
final class Applier
{
    private bool $applying = false;

    public function __construct(
        private readonly Payments $payments,
        private readonly Orders $orders,
        private readonly Alerts $alerts,
    ) {
    }

    /** True while the module itself changes an order state (so its own cancel isn't read as the merchant's). */
    public function isApplying(): bool
    {
        return $this->applying;
    }

    /**
     * The contract's stored attempt for a row.
     *
     * @param array<string, mixed> $row
     *
     * @return array{status: ?string, reported: string, closed: bool, canceled: bool, followUp: ?string}
     */
    public static function stored(array $row): array
    {
        $status = $row['status'] ?? null;

        return [
            'status' => is_string($status) && $status !== '' ? $status : null,
            'reported' => is_string($row['reported'] ?? null) && $row['reported'] !== '' ? $row['reported'] : 'none',
            'closed' => (bool) ($row['closed'] ?? false),
            'canceled' => (bool) ($row['canceled'] ?? false),
            'followUp' => is_string($row['follow_up'] ?? null) && $row['follow_up'] !== '' ? $row['follow_up'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $observation
     * @param array<string, mixed> $info paymentId, method, received (amount text for underpaid)
     *
     * @return array<string, mixed> the row as saved
     */
    public function observe(array $row, array $observation, array $info, int $now): array
    {
        // Decided on the row re-read under the order's cart lock, like the webhook (see WebhookHandler).
        $cartId = (int) $row['id_cart'];
        if (!$this->payments->lockCart($cartId)) {
            throw new OrderBusy('The order is busy; the next check tries again.');
        }
        try {
            $fresh = $this->payments->findByCart($cartId) ?? $row;

            return $this->apply($fresh, Contract::decideUpdate(self::stored($fresh), $observation), $info, $now);
        } finally {
            $this->payments->unlockCart($cartId);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $decision
     * @param array<string, mixed> $info
     *
     * @return array<string, mixed>
     */
    public function apply(array $row, array $decision, array $info, int $now): array
    {
        $id = (int) $row['id_vexpay_payment'];
        $orderId = (int) $row['id_order'];
        $fields = ['updated_at' => $now];
        $paymentId = is_string($info['paymentId'] ?? null) && $info['paymentId'] !== '' ? $info['paymentId'] : ($row['payment_id'] ?? null);
        $method = is_string($info['method'] ?? null) && $info['method'] !== '' ? $info['method'] : ($row['method'] ?? null);
        if ($paymentId !== ($row['payment_id'] ?? null)) {
            $fields['payment_id'] = $paymentId;
        }
        if ($method !== ($row['method'] ?? null)) {
            $fields['method'] = $method;
        }

        if ($decision['apply'] !== true) {
            $this->payments->update($id, $fields);

            return array_merge($row, $fields);
        }

        $stored = self::stored($row);
        $reportOk = true;
        $this->applying = true;
        try {
            $report = $decision['report'] ?? null;
            if ($report !== null) {
                $state = match ($report) {
                    'paid' => Orders::PAID,
                    'failed' => Orders::CANCELED,
                    'refunded' => Orders::REFUNDED,
                    default => null,
                };
                try {
                    if ($state !== null) {
                        $this->orders->setState($orderId, $state, $paymentId);
                    }
                    $this->orders->addPrivateMessage($orderId, Text::report($report, $paymentId, $method));
                } catch (\Throwable) {
                    $reportOk = false;
                }
            }

            $followUp = $decision['followUp'] ?? null;
            if ($followUp !== null && $followUp !== $stored['followUp']) {
                if ($followUp === 'underpaid') {
                    try {
                        $this->orders->setState($orderId, Orders::ERROR, $paymentId);
                    } catch (\Throwable) {
                        // The message and the alert below still tell the merchant.
                    }
                    $text = Text::underpaid($paymentId, $method, is_string($info['received'] ?? null) ? $info['received'] : null);
                } else {
                    $text = Text::paidAfterCancel($paymentId, $method);
                }
                $this->message($orderId, $text);
                $this->alerts->alert($text, $orderId);
            }
        } finally {
            $this->applying = false;
        }

        $next = Contract::nextState($stored, $decision, $reportOk);
        $fields += [
            'status' => $next['status'],
            'reported' => $next['reported'],
            'closed' => $next['closed'] ? 1 : 0,
            'canceled' => $next['canceled'] ? 1 : 0,
            'follow_up' => $next['followUp'],
        ];
        if ($decision['report'] !== null) {
            if ($reportOk) {
                $fields['sync_failures'] = 0;
                $fields['next_sync_at'] = null;
            } else {
                $failures = (int) ($row['sync_failures'] ?? 0) + 1;
                $retry = Contract::decideRetry($failures, (bool) ($row['alerted'] ?? false));
                $fields['sync_failures'] = $failures;
                $fields['next_sync_at'] = $retry['retryInMs'] === null ? null : $now + intdiv($retry['retryInMs'], 1000);
                if ($retry['alert']) {
                    $this->alerts->alert(Text::syncStuck((string) ($row['reference'] ?? $orderId)), $orderId);
                    $fields['alerted'] = 1;
                }
            }
        }
        $this->payments->update($id, $fields);

        return array_merge($row, $fields);
    }

    private function message(int $orderId, string $text): void
    {
        try {
            $this->orders->addPrivateMessage($orderId, $text);
        } catch (\Throwable) {
            // Best effort: the alert carries the same text.
        }
    }
}
