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
use VexPay\PrestaShop\Port\Payments;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Re-reads one order's checkout session (and payment) from VEX Pay and applies it like a webhook
 * would (design D4). Called by the cron URL, the buyer's return and the admin order view.
 */
final class Reconciler
{
    /** Open orders quiet this long are re-read by the cron URL. */
    public const QUIET_SECONDS = 600;

    public const BATCH = 50;

    /** The admin order view re-reads an order at most this often. */
    public const ADMIN_EVERY_SECONDS = 60;

    /**
     * @param \Closure(int): ?Client $clientForShop null when the shop has no key
     */
    public function __construct(
        private readonly Payments $payments,
        private readonly Applier $applier,
        private readonly \Closure $clientForShop,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed> the row after the check
     */
    public function reconcile(array $row, int $now): array
    {
        $sessionId = (string) ($row['session_id'] ?? '');
        $client = ($this->clientForShop)((int) $row['id_shop']);
        if ($sessionId === '' || $client === null) {
            return $row;
        }
        $id = (int) $row['id_vexpay_payment'];
        try {
            $session = $client->getCheckoutSession($sessionId);
            [$observation, $info, $sessionClosed] = self::observe($client, $session);
        } catch (ApiError) {
            $this->payments->update($id, ['last_checked_at' => $now]);

            return array_merge($row, ['last_checked_at' => $now]);
        }
        $touch = ['last_checked_at' => $now];
        if ($sessionClosed !== null) {
            $touch['session_closed'] = $sessionClosed ? 1 : 0;
        }
        $this->payments->update($id, $touch);
        $row = array_merge($row, $touch);
        if ($observation === null) {
            return $row;
        }

        try {
            return $this->applier->observe($row, $observation, $info, $now);
        } catch (OrderBusy) {
            return $row;
        }
    }

    /**
     * Re-reads unless the order was checked less than $minSeconds ago.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function reconcileIfStale(array $row, int $now, int $minSeconds): array
    {
        $last = (int) ($row['last_checked_at'] ?? 0);
        if ($last > 0 && $now - $last < $minSeconds) {
            return $row;
        }

        return $this->reconcile($row, $now);
    }

    /**
     * The cron URL: every open order of the shop quiet for 10 minutes, plus failed order updates due again.
     *
     * @return array{checked: int, retried: int}
     */
    public function sweep(int $shopId, int $now): array
    {
        $quiet = $this->payments->quiet($shopId, $now - self::QUIET_SECONDS, self::BATCH);
        $seen = [];
        foreach ($quiet as $row) {
            $seen[(int) $row['id_vexpay_payment']] = true;
            $after = $this->reconcile($row, $now);
            // Bump it so a quiet order isn't re-read on every call.
            if ((int) ($after['updated_at'] ?? 0) < $now) {
                $this->payments->update((int) $row['id_vexpay_payment'], ['updated_at' => $now]);
            }
        }
        $retried = 0;
        foreach ($this->payments->dueRetries($shopId, $now, Contract::MAX_SYNC_FAILURES, self::BATCH) as $row) {
            if (isset($seen[(int) $row['id_vexpay_payment']])) {
                continue;
            }
            $this->reconcile($row, $now);
            ++$retried;
        }

        return ['checked' => count($quiet), 'retried' => $retried];
    }

    /**
     * A checkout session (and its payment) as a contract observation.
     *
     * @param array<string, mixed> $session
     *
     * @return array{0: ?array<string, mixed>, 1: array<string, mixed>, 2: ?bool} observation (null: nothing to apply), info, session closed
     */
    public static function observe(Client $client, array $session): array
    {
        $status = (string) ($session['status'] ?? '');
        $paymentId = is_string($session['paymentId'] ?? null) && $session['paymentId'] !== '' ? $session['paymentId'] : null;
        $closed = match ($status) {
            'paid', 'expired', 'canceled' => true,
            'open', 'processing', 'failed' => false,
            default => null,
        };

        if (($status === 'paid' || $status === 'processing' || $status === 'failed') && $paymentId !== null) {
            $payment = $client->getPayment($paymentId);
            $info = [
                'paymentId' => is_string($payment['paymentId'] ?? null) ? $payment['paymentId'] : $paymentId,
                'method' => is_string($payment['method'] ?? null) ? $payment['method'] : null,
                'received' => self::received($payment),
            ];
            $paymentStatus = (string) ($payment['status'] ?? '');
            if ($paymentStatus === 'REVERSED') {
                return [['status' => 'REVERSED'], $info, $closed];
            }
            if ($status === 'paid' || $paymentStatus === 'COMPLETED') {
                $underpaid = ($payment['underpaid'] ?? null) === true || ($payment['failureCode'] ?? null) === 'UNDERPAID';

                return [$underpaid ? ['status' => 'COMPLETED', 'underpaid' => true] : ['status' => 'COMPLETED'], $info, $closed];
            }
            if ($status === 'failed' || $paymentStatus === 'FAILED' || $paymentStatus === 'CANCELED') {
                return [['status' => in_array($paymentStatus, ['FAILED', 'CANCELED'], true) ? $paymentStatus : 'FAILED', 'sessionClosed' => false], $info, $closed];
            }

            return [['status' => 'PENDING'], $info, $closed];
        }
        if ($status === 'expired' || $status === 'canceled') {
            return [['status' => 'EXPIRED', 'sessionClosed' => true], ['paymentId' => $paymentId], $closed];
        }

        return [null, ['paymentId' => $paymentId], $closed];
    }

    /** @param array<string, mixed> $payment */
    public static function received(array $payment): ?string
    {
        if (isset($payment['amount']) && (is_string($payment['amount']) || is_numeric($payment['amount']))) {
            $currency = is_string($payment['currency'] ?? null) ? ' ' . $payment['currency'] : (is_string($payment['method'] ?? null) ? ' ' . $payment['method'] : '');

            return $payment['amount'] . $currency;
        }
        if (isset($payment['vesAmount']) && is_numeric($payment['vesAmount']) && (float) $payment['vesAmount'] > 0) {
            return 'Bs ' . number_format((float) $payment['vesAmount'], 2, ',', '.');
        }
        if (isset($payment['usdAmount']) && is_numeric($payment['usdAmount'])) {
            return 'US$ ' . number_format((float) $payment['usdAmount'], 2, '.', ',');
        }

        return null;
    }
}
