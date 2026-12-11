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

use VexPay\PrestaShop\Core\Client;
use VexPay\PrestaShop\Port\Alerts;
use VexPay\PrestaShop\Port\Config;
use VexPay\PrestaShop\Port\Orders;
use VexPay\PrestaShop\Port\Payments;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Wires the module's services over the four ports. */
final class Services
{
    public const CLIENT_NAME = 'vexpay-prestashop';

    public readonly Applier $applier;
    public readonly Reconciler $reconciler;
    public readonly WebhookHandler $webhooks;
    public readonly Checkout $checkout;
    public readonly Refunds $refunds;
    public readonly SettingsSaver $settingsSaver;

    /**
     * @param string $moduleVersion sent in VexPay-Client
     * @param string $platformVersion PrestaShop's version, sent in VexPay-Client
     * @param (callable(string, string, array<string, string>, ?string): array{status: int, headers: array<string, string>, body: string})|null $transport tests only
     */
    public function __construct(
        public readonly Config $config,
        public readonly Payments $payments,
        public readonly Orders $orders,
        public readonly Alerts $alerts,
        public readonly string $moduleVersion,
        public readonly string $platformVersion,
        private readonly ?\Closure $transport = null,
        private readonly string $baseUrl = Client::DEFAULT_BASE_URL,
        ?\Closure $clock = null,
    ) {
        $forShop = fn (int $shopId): ?Client => $this->clientForShop($shopId);
        $this->applier = new Applier($payments, $orders, $alerts);
        $this->reconciler = new Reconciler($payments, $this->applier, $forShop);
        $this->webhooks = new WebhookHandler($payments, $config, $this->applier, [WebhookHandler::PREFIX], $clock);
        $this->checkout = new Checkout($payments, $orders, $forShop);
        $this->refunds = new Refunds($payments, $orders, $alerts, $forShop);
        $this->settingsSaver = new SettingsSaver($config, fn (string $key): Client => $this->clientForKey($key));
    }

    /**
     * Where the module calls VEX Pay. Always the public API for merchants; a developer can point a
     * test store at a local VEX Pay by defining VEXPAY_API_URL in PrestaShop's
     * config/defines_custom.inc.php (docker/e2e.sh does).
     */
    public static function apiBaseUrl(): string
    {
        $url = defined('VEXPAY_API_URL') ? trim((string) constant('VEXPAY_API_URL')) : '';

        return $url !== '' ? rtrim($url, '/') : Client::DEFAULT_BASE_URL;
    }

    public function settings(int $shopId): Settings
    {
        return new Settings($this->config, $shopId);
    }

    public function clientForKey(string $key): Client
    {
        return new Client(
            $key,
            self::CLIENT_NAME,
            $this->moduleVersion,
            ['name' => 'prestashop', 'version' => self::headerVersion($this->platformVersion)],
            $this->baseUrl,
            $this->transport,
        );
    }

    public function clientForShop(int $shopId): ?Client
    {
        $key = $this->settings($shopId)->apiKey();

        return $key === null ? null : $this->clientForKey($key);
    }

    /** PrestaShop's version as the header allows it (digits, letters, dots, + and -, up to 32). */
    public static function headerVersion(string $version): string
    {
        $clean = substr((string) preg_replace('/[^0-9A-Za-z.+-]/', '', $version), 0, 32);

        return $clean === '' ? '0' : $clean;
    }
}
