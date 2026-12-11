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

/**
 * The configuration page (a HelperForm definition and its values). The API key field is always
 * empty: the stored key shows only masked, and an empty field keeps it.
 */
final class SettingsForm
{
    public function __construct(private readonly Settings $settings, private readonly Config $config)
    {
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $currencies = $this->settings->currencies();

        return [
            'VEXPAY_API_KEY' => '',
            'VEXPAY_TITLE' => $this->settings->title(),
            'VEXPAY_CURRENCIES_USD' => in_array('USD', $currencies, true),
            'VEXPAY_CURRENCIES_VES' => in_array('VES', $currencies, true),
            'VEXPAY_MIN_TOTAL' => $this->settings->minTotal() > 0 ? (string) $this->settings->minTotal() : '',
            'VEXPAY_MAX_TOTAL' => $this->settings->maxTotal() > 0 ? (string) $this->settings->maxTotal() : '',
        ];
    }

    /** @return array<string, mixed> */
    public function definition(string $webhookUrl, string $cronUrl): array
    {
        $key = $this->settings->apiKey();
        $webhookId = (string) $this->config->get(Settings::WEBHOOK_ID, $this->settings->shopId);
        $registeredUrl = (string) $this->config->get(Settings::WEBHOOK_URL, $this->settings->shopId);
        $webhook = $webhookId !== '' && $registeredUrl === $webhookUrl
            ? 'Avisos de VEX Pay registrados para ' . $webhookUrl . '.'
            : 'Los avisos de VEX Pay se registran al guardar una clave válida (no en una tienda local).';

        return [
            'form' => [
                'legend' => ['title' => 'VEX Pay', 'icon' => 'icon-cogs'],
                'input' => [
                    [
                        'type' => 'password',
                        'name' => 'VEXPAY_API_KEY',
                        'label' => 'Clave de API de VEX Pay',
                        'desc' => ($key === null
                            ? 'Pega la clave de prueba o la clave real de tu negocio en VEX Pay.'
                            : 'Clave guardada: ' . Text::mask($key) . '. Déjalo vacío para mantenerla.'),
                        'autocomplete' => false,
                    ],
                    [
                        'type' => 'text',
                        'name' => 'VEXPAY_TITLE',
                        'label' => 'Título en el pago',
                        'required' => true,
                        'maxlength' => 64,
                    ],
                    [
                        'type' => 'checkbox',
                        'name' => 'VEXPAY_CURRENCIES',
                        'label' => 'Monedas',
                        'desc' => 'VEX Pay se ofrece solo en carritos en estas monedas.',
                        'values' => [
                            'query' => [['id' => 'USD', 'name' => 'Dólares (USD)'], ['id' => 'VES', 'name' => 'Bolívares (VES)']],
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                    ['type' => 'text', 'name' => 'VEXPAY_MIN_TOTAL', 'label' => 'Total mínimo', 'desc' => 'Vacío: sin mínimo.', 'class' => 'fixed-width-md'],
                    ['type' => 'text', 'name' => 'VEXPAY_MAX_TOTAL', 'label' => 'Total máximo', 'desc' => 'Vacío: sin máximo.', 'class' => 'fixed-width-md'],
                    [
                        'type' => 'html',
                        'name' => 'vexpay_urls',
                        'label' => 'Avisos y revisión',
                        'html_content' => '<p>' . htmlspecialchars($webhook, ENT_QUOTES, 'UTF-8') . '</p>'
                            . '<p>URL de tareas programadas (llámala cada 10 minutos desde el cron de tu hosting; revisa los pedidos que siguen esperando pago):</p>'
                            . '<p><code>' . htmlspecialchars($cronUrl, ENT_QUOTES, 'UTF-8') . '</code></p>'
                            . '<p>Sin cron, cada pedido se revisa igual cuando el comprador vuelve a la tienda o cuando abres el pedido.</p>',
                    ],
                ],
                'submit' => ['title' => 'Guardar'],
            ],
        ];
    }
}
