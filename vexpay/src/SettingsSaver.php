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
use VexPay\PrestaShop\Port\Config;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Saves one shop's settings: checks the API key with VEX Pay, then registers (or updates) the
 * shop's webhook endpoint and keeps its secret. An invalid key is never saved.
 */
final class SettingsSaver
{
    /** The payment events the module follows. */
    public const EVENTS = ['payment.pending', 'payment.completed', 'payment.failed', 'payment.canceled', 'payment.reversed'];

    /** A session id that can't exist: reading it proves the key without side effects. */
    private const KEY_PROBE_SESSION = 'cs_vexpay_prestashop_key_check';

    /**
     * @param \Closure(string): Client $clientForKey builds a client for a key
     */
    public function __construct(private readonly Config $config, private readonly \Closure $clientForKey)
    {
    }

    /**
     * @param array{apiKey?: ?string, title?: ?string, currencies?: list<string>, minTotal?: mixed, maxTotal?: mixed} $input
     *                                                                                                                       An empty apiKey keeps the stored one
     *
     * @return array{ok: bool, errors: list<string>, notices: list<string>}
     */
    public function save(int $shopId, array $input, string $webhookUrl): array
    {
        $errors = [];
        $notices = [];

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 64) {
            $errors[] = Text::BAD_TITLE;
        }
        $currencies = array_values(array_intersect(Settings::SUPPORTED_CURRENCIES, array_map('strtoupper', $input['currencies'] ?? [])));
        if ($currencies === []) {
            $errors[] = Text::BAD_CURRENCIES;
        }
        $min = self::amount($input['minTotal'] ?? '');
        $max = self::amount($input['maxTotal'] ?? '');
        if ($min === null || $max === null || ($max > 0 && $min > $max)) {
            $errors[] = Text::BAD_LIMITS;
        }

        $newKey = trim((string) ($input['apiKey'] ?? ''));
        $storedKey = (string) $this->config->get(Settings::API_KEY, $shopId);
        $key = $newKey !== '' ? $newKey : $storedKey;

        if ($key !== '' && $errors === []) {
            $check = $this->checkKey($key);
            if ($check === 'invalid') {
                $errors[] = Text::INVALID_KEY;
            } elseif ($check === 'unknown') {
                $errors[] = Text::KEY_NOT_CHECKED;
            } elseif ($check === 'not_live') {
                $notices[] = Text::LIVE_NOT_ACTIVE;
            }
        }
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'notices' => []];
        }

        $this->config->set(Settings::TITLE, $title, $shopId);
        $this->config->set(Settings::CURRENCIES, implode(',', $currencies), $shopId);
        $this->config->set(Settings::MIN_TOTAL, (string) $min, $shopId);
        $this->config->set(Settings::MAX_TOTAL, (string) $max, $shopId);
        if ($key !== '') {
            $this->config->set(Settings::API_KEY, $key, $shopId);
            $notice = $this->registerWebhook($shopId, $key, $webhookUrl);
            if ($notice !== null) {
                $notices[] = $notice;
            }
        }

        return ['ok' => true, 'errors' => [], 'notices' => $notices];
    }

    /** valid | not_live | invalid | unknown */
    private function checkKey(string $key): string
    {
        try {
            ($this->clientForKey)($key)->getCheckoutSession(self::KEY_PROBE_SESSION);

            return 'valid';
        } catch (ApiError $e) {
            if ($e->status === 401) {
                return 'invalid';
            }
            if ($e->status === 403) {
                return $e->errorCode === 'live_mode_not_activated' ? 'not_live' : 'invalid';
            }
            if ($e->status === 0 || $e->status === 429 || $e->status >= 500) {
                return 'unknown';
            }

            // 404 (or another answer about the request itself): VEX Pay accepted the key.
            return 'valid';
        } catch (\InvalidArgumentException) {
            return 'invalid';
        }
    }

    /** Creates or updates the shop's endpoint; returns a notice for the merchant, or null. */
    private function registerWebhook(int $shopId, string $key, string $url): ?string
    {
        if (self::isLocalUrl($url)) {
            return Text::LOCAL_SHOP;
        }
        $client = ($this->clientForKey)($key);
        $keyHash = hash('sha256', $key);
        $id = (string) $this->config->get(Settings::WEBHOOK_ID, $shopId);
        $sameKey = hash_equals((string) $this->config->get(Settings::WEBHOOK_KEY_HASH, $shopId), $keyHash);
        $haveSecret = (string) $this->config->get(Settings::WEBHOOK_SECRET, $shopId) !== '';

        try {
            if ($id !== '' && $sameKey && $haveSecret) {
                try {
                    $client->updateWebhookEndpoint($id, ['url' => $url, 'events' => self::EVENTS, 'isActive' => true]);
                    $this->config->set(Settings::WEBHOOK_URL, $url, $shopId);

                    return null;
                } catch (ApiError $e) {
                    if ($e->status !== 404) {
                        throw $e;
                    }
                    // Deleted in the portal: register a new one below.
                }
            }
            $created = $client->createWebhookEndpoint(
                ['url' => $url, 'events' => self::EVENTS],
                'ps-webhook-' . $shopId . '-' . substr(hash('sha256', $keyHash . '|' . $url . '|' . $id), 0, 32),
            );
            $secret = is_string($created['secret'] ?? null) ? $created['secret'] : '';
            if (!is_string($created['id'] ?? null) || $secret === '') {
                return Text::WEBHOOK_NOT_REGISTERED;
            }
            $this->config->set(Settings::WEBHOOK_ID, $created['id'], $shopId);
            $this->config->set(Settings::WEBHOOK_SECRET, $secret, $shopId);
            $this->config->set(Settings::WEBHOOK_KEY_HASH, $keyHash, $shopId);
            $this->config->set(Settings::WEBHOOK_URL, $url, $shopId);

            return null;
        } catch (ApiError) {
            return Text::WEBHOOK_NOT_REGISTERED;
        }
    }

    /** A shop VEX Pay can't reach: localhost, private addresses, .local/.test/.localhost names, or no https. */
    public static function isLocalUrl(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || ($parts['scheme'] ?? '') !== 'https') {
            return true;
        }
        $host = trim($host, '[]');
        if ($host === 'localhost' || preg_match('/\.(localhost|local|test|internal|lan)$/', $host) === 1) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return !str_contains($host, '.');
    }

    private static function amount(mixed $value): ?float
    {
        $s = trim(str_replace(',', '.', (string) $value));
        if ($s === '') {
            return 0.0;
        }
        if (!is_numeric($s) || (float) $s < 0) {
            return null;
        }

        return round((float) $s, 2);
    }
}
