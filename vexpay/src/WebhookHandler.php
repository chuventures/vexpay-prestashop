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

use VexPay\PrestaShop\Core\Webhook;
use VexPay\PrestaShop\Port\Config;
use VexPay\PrestaShop\Port\Payments;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * VEX Pay's signed payment.* webhooks, in the contract's order: bad JSON 400, not ours or unknown
 * 200 with no effect, bad signature 401, then the decision applied to the order. The secret is
 * the one of the shop the order belongs to, so two shops with two tenants stay apart.
 */
final class WebhookHandler
{
    public const PREFIX = 'ps_';

    /**
     * @param list<string> $prefixes the references this module answers for
     * @param \Closure(): int $clock
     */
    public function __construct(
        private readonly Payments $payments,
        private readonly Config $config,
        private readonly Applier $applier,
        private readonly array $prefixes = [self::PREFIX],
        private readonly ?\Closure $clock = null,
    ) {
    }

    /** @return array<string, mixed> http, outcome, body (+ reference, observation, decision when applied) */
    public function handle(string $rawBody, ?string $signatureHeader): array
    {
        $now = $this->clock !== null ? ($this->clock)() : time();
        $row = null;
        $lockedCart = null;
        // Two webhooks for one order (payment.pending and payment.completed) can arrive at once: the
        // decision is made on the row re-read under the order's cart lock, so the later one can't
        // overwrite the earlier one's result with an older status.
        $lookup = function (string $reference) use (&$row, &$lockedCart): ?array {
            $row = $this->payments->findByReference($reference);
            if ($row === null) {
                return null;
            }
            if ($lockedCart === null) {
                if (!$this->payments->lockCart((int) $row['id_cart'])) {
                    throw new OrderBusy('The order is busy; VEX Pay retries the webhook.');
                }
                $lockedCart = (int) $row['id_cart'];
                $row = $this->payments->findByReference($reference) ?? $row;
            }
            $attempt = [
                'secret' => (new Settings($this->config, (int) $row['id_shop']))->webhookSecret(),
                'stored' => Applier::stored($row),
            ];
            if (isset($row['session_closed'])) {
                $attempt['sessionClosed'] = (bool) $row['session_closed'];
            }

            return $attempt;
        };
        try {
            $result = Webhook::decide($rawBody, $signatureHeader, $lookup, ['prefixes' => $this->prefixes, 'now' => $now]);
            if ($result['outcome'] !== 'applied' || $row === null) {
                return $result;
            }

            $data = json_decode($rawBody, true)['data'] ?? [];
            $info = [
                'paymentId' => is_string($data['paymentId'] ?? null) ? $data['paymentId'] : null,
                'method' => is_string($data['method'] ?? null) ? $data['method'] : null,
                'received' => is_array($data) ? Reconciler::received($data) : null,
            ];
            $this->applier->apply($row, $result['decision'], $info, $now);
        } finally {
            if ($lockedCart !== null) {
                $this->payments->unlockCart($lockedCart);
            }
        }

        return $result;
    }
}
