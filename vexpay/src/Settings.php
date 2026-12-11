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

use VexPay\PrestaShop\Port\Config;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** One shop's VEX Pay settings. */
final class Settings
{
    public const API_KEY = 'VEXPAY_API_KEY';
    public const TITLE = 'VEXPAY_TITLE';
    public const CURRENCIES = 'VEXPAY_CURRENCIES';
    public const MIN_TOTAL = 'VEXPAY_MIN_TOTAL';
    public const MAX_TOTAL = 'VEXPAY_MAX_TOTAL';
    public const WEBHOOK_ID = 'VEXPAY_WEBHOOK_ID';
    public const WEBHOOK_SECRET = 'VEXPAY_WEBHOOK_SECRET';
    public const WEBHOOK_KEY_HASH = 'VEXPAY_WEBHOOK_KEY_HASH';
    public const WEBHOOK_URL = 'VEXPAY_WEBHOOK_URL';
    public const CRON_TOKEN = 'VEXPAY_CRON_TOKEN';

    /** Every key the module stores per shop (removed on uninstall). */
    public const ALL_KEYS = [
        self::API_KEY, self::TITLE, self::CURRENCIES, self::MIN_TOTAL, self::MAX_TOTAL,
        self::WEBHOOK_ID, self::WEBHOOK_SECRET, self::WEBHOOK_KEY_HASH, self::WEBHOOK_URL, self::CRON_TOKEN,
    ];

    /** The only currencies VEX Pay's checkout sessions take. */
    public const SUPPORTED_CURRENCIES = ['USD', 'VES'];

    public const DEFAULT_TITLE = 'VEX Pay';

    public function __construct(private readonly Config $config, public readonly int $shopId)
    {
    }

    public function apiKey(): ?string
    {
        $key = $this->config->get(self::API_KEY, $this->shopId);

        return $key === null || $key === '' ? null : $key;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey() !== null && $this->currencies() !== [];
    }

    public function title(): string
    {
        $title = trim((string) $this->config->get(self::TITLE, $this->shopId));

        return $title === '' ? self::DEFAULT_TITLE : $title;
    }

    /** @return list<string> */
    public function currencies(): array
    {
        $raw = $this->config->get(self::CURRENCIES, $this->shopId);
        if ($raw === null) {
            return self::SUPPORTED_CURRENCIES;
        }

        return array_values(array_intersect(self::SUPPORTED_CURRENCIES, explode(',', $raw)));
    }

    public function minTotal(): float
    {
        return max(0.0, (float) $this->config->get(self::MIN_TOTAL, $this->shopId));
    }

    /** 0 means no maximum. */
    public function maxTotal(): float
    {
        return max(0.0, (float) $this->config->get(self::MAX_TOTAL, $this->shopId));
    }

    public function webhookSecret(): ?string
    {
        $secret = $this->config->get(self::WEBHOOK_SECRET, $this->shopId);

        return $secret === null || $secret === '' ? null : $secret;
    }

    /** The secret of the cron URL, created on first use. */
    public function cronToken(): string
    {
        $token = (string) $this->config->get(self::CRON_TOKEN, $this->shopId);
        if (strlen($token) < 32) {
            $token = bin2hex(random_bytes(24));
            $this->config->set(self::CRON_TOKEN, $token, $this->shopId);
        }

        return $token;
    }

    /** Constant-time check of the token given to the cron URL. */
    public function cronTokenMatches(?string $given): bool
    {
        $expected = (string) $this->config->get(self::CRON_TOKEN, $this->shopId);

        return $given !== null && strlen($expected) >= 32 && hash_equals($expected, $given);
    }

    /** Whether the payment option may show for this cart. */
    public function isAvailableFor(string $currencyIso, float $total): bool
    {
        if (!$this->isConfigured() || $total <= 0) {
            return false;
        }
        if (!in_array(strtoupper($currencyIso), $this->currencies(), true)) {
            return false;
        }
        if ($total + 0.000001 < $this->minTotal()) {
            return false;
        }
        $max = $this->maxTotal();

        return $max <= 0 || $total <= $max + 0.000001;
    }
}
