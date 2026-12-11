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
use VexPay\PrestaShop\Port\Alerts;
use VexPay\PrestaShop\Port\Orders;
use VexPay\PrestaShop\Port\Payments;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A credit slip was added (design D5). The contract decides: a whole-order refund of a method
 * VEX Pay can reverse is reversed there; anything else stays a PrestaShop refund with a private
 * message that the money goes back by hand, and an alert. The slip itself can't be undone from
 * the hook, so a refused reversal becomes an admin error, a message and an alert.
 */
final class Refunds
{
    /**
     * @param \Closure(int): ?Client $clientForShop
     */
    public function __construct(
        private readonly Payments $payments,
        private readonly Orders $orders,
        private readonly Alerts $alerts,
        private readonly \Closure $clientForShop,
    ) {
    }

    /**
     * @return array{action: string, error?: string}|null null when the order isn't a VEX Pay order
     */
    public function onSlip(int $orderId, float $slipAmount, float $orderTotal, int $now): ?array
    {
        $row = $this->payments->findByOrder($orderId);
        if ($row === null) {
            return null;
        }
        $decision = Contract::decideRefund([
            'reported' => (string) ($row['reported'] ?? 'none'),
            'method' => is_string($row['method'] ?? null) && $row['method'] !== '' ? $row['method'] : null,
            'amount' => round($slipAmount, 2),
            'total' => round($orderTotal, 2),
        ]);
        $id = (int) $row['id_vexpay_payment'];

        if ($decision['action'] === 'reverse') {
            $client = ($this->clientForShop)((int) $row['id_shop']);
            $paymentId = (string) ($row['payment_id'] ?? '');
            try {
                if ($client === null || $paymentId === '') {
                    throw ApiError::connection('No client or payment id.');
                }
                $key = 'ps-refund-' . $row['reference'];
                $result = $row['method'] === 'COP'
                    ? $client->refundCopPayment($paymentId, $key)
                    : $client->reversePayment($paymentId, $key);
            } catch (ApiError) {
                $this->message($orderId, Text::REFUND_ERROR);
                $this->alerts->alert(Text::REFUND_ERROR, $orderId);

                return ['action' => 'reverse', 'error' => Text::REFUND_ERROR];
            }
            $confirmed = ($result['status'] ?? null) === 'REVERSED';
            $after = Contract::afterReversal($confirmed);
            $fields = ['reported' => $after['report'], 'updated_at' => $now];
            if ($confirmed) {
                $fields['status'] = 'REVERSED';
            }
            $this->payments->update($id, $fields);
            $reversalId = null;
            foreach (['reversalRef', 'reversalTxId', 'refundId', 'id'] as $k) {
                if (is_string($result[$k] ?? null) && $result[$k] !== '') {
                    $reversalId = $result[$k];
                    break;
                }
            }
            $this->message($orderId, $confirmed ? Text::reversed($reversalId) : Text::reversalRequested());

            return ['action' => 'reverse'];
        }

        if ($decision['action'] === 'follow_up') {
            $this->payments->update($id, ['reported' => $decision['report'], 'updated_at' => $now]);
            $text = Text::refundByHand((string) $decision['reason']);
            $this->message($orderId, $text);
            if ($decision['alert'] === true) {
                $this->alerts->alert($text, $orderId);
            }

            return ['action' => 'follow_up'];
        }

        $text = Text::refundByHand($decision['action'] === 'already_in_process' ? 'already_in_process' : 'not_paid');
        $this->message($orderId, $text);
        $this->alerts->alert($text, $orderId);

        return ['action' => (string) $decision['action']];
    }

    /** The merchant canceled a VEX Pay order: remember it, so a later payment is flagged, not accepted. */
    public function onCanceled(int $orderId, int $now): void
    {
        $row = $this->payments->findByOrder($orderId);
        $stored = $row === null ? null : ['canceled' => (bool) $row['canceled']];
        if (Contract::decideCancel($stored)['effect'] === 'cancel' && $row !== null) {
            $this->payments->update((int) $row['id_vexpay_payment'], ['canceled' => 1, 'updated_at' => $now]);
        }
    }

    private function message(int $orderId, string $text): void
    {
        try {
            $this->orders->addPrivateMessage($orderId, $text);
        } catch (\Throwable) {
            // The alert or the admin error still carries it.
        }
    }
}
