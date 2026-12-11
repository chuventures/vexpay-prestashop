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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Merchant-facing text. Spanish with tú; never names a bank or payment processor and never
 * promises when money arrives.
 */
final class Text
{
    public const TOO_OLD_PRESTASHOP = 'VEX Pay requiere PrestaShop 8.1 o superior';
    public const TOO_OLD_PHP = 'VEX Pay requiere PHP 8.1 o superior';
    public const INVALID_KEY = 'La clave de VEX Pay no es válida';
    public const KEY_NOT_CHECKED = 'No pudimos comprobar la clave con VEX Pay. Intenta de nuevo en unos minutos.';
    public const LIVE_NOT_ACTIVE = 'Guardamos la clave, pero tu cuenta de VEX Pay aún no está activa para cobrar en modo real. Puedes cobrar cuando VEX Pay la active.';
    public const LOCAL_SHOP = 'Tu tienda está en una dirección local, así que VEX Pay no puede enviarle avisos. Los pedidos se actualizan cuando el comprador vuelve a la tienda o cuando abres el pedido.';
    public const WEBHOOK_NOT_REGISTERED = 'Guardamos la clave, pero no pudimos registrar los avisos de VEX Pay. Guarda de nuevo en unos minutos; mientras tanto los pedidos se actualizan con la URL de tareas programadas, cuando el comprador vuelve o cuando abres el pedido.';
    public const BAD_CURRENCIES = 'Elige al menos una moneda: USD o VES.';
    public const BAD_LIMITS = 'El mínimo y el máximo deben ser números positivos, y el mínimo no puede ser mayor que el máximo.';
    public const BAD_TITLE = 'El título debe tener entre 1 y 64 caracteres.';
    public const SAVED = 'Configuración guardada.';
    public const BUYER_CANNOT_START = 'No pudimos abrir la página de pago de VEX Pay. Intenta de nuevo en unos minutos.';
    public const PAYMENT_OPTION_INFO = 'Te llevamos a la página segura de VEX Pay para completar el pago con los métodos que la tienda tiene disponibles.';
    public const REFUND_ERROR = 'VEX Pay no pudo revertir el pago. La devolución quedó registrada en PrestaShop: devuélvele el dinero al comprador por tu cuenta o escribe a soporte de VEX Pay.';

    private const METHODS = [
        'C2P' => 'Débito inmediato',
        'DEBITO_INMEDIATO' => 'Débito inmediato',
        'PAGO_MOVIL' => 'Pago Móvil',
        'VPOS' => 'Tarjeta',
        'USDT' => 'USDT',
        'USDC' => 'USDC',
        'COP' => 'Pesos colombianos',
    ];

    public static function method(?string $method): string
    {
        if ($method === null || $method === '') {
            return 'sin indicar';
        }

        return self::METHODS[$method] ?? (preg_replace('/[^A-Za-z0-9_ -]/', '', $method) ?: 'sin indicar');
    }

    /** Only a short prefix and the end of a key or secret, never the whole value. */
    public static function mask(?string $secret): string
    {
        if ($secret === null || $secret === '') {
            return '';
        }
        if (strlen($secret) <= 12) {
            return str_repeat('•', 8);
        }

        return substr($secret, 0, 6) . str_repeat('•', 8) . substr($secret, -4);
    }

    private static function payment(?string $paymentId, ?string $method): string
    {
        $parts = [];
        if ($paymentId !== null && $paymentId !== '') {
            $parts[] = 'Id del pago en VEX Pay: ' . $paymentId . '.';
        }
        if ($method !== null && $method !== '') {
            $parts[] = 'Método: ' . self::method($method) . '.';
        }

        return $parts === [] ? '' : ' ' . implode(' ', $parts);
    }

    public static function report(string $report, ?string $paymentId, ?string $method): string
    {
        return match ($report) {
            'pending' => 'VEX Pay: el pago está en proceso.',
            'paid' => 'VEX Pay: pago confirmado.',
            'failed' => $paymentId === null
                ? 'VEX Pay: la página de pago venció sin un pago y el pedido se canceló.'
                : 'VEX Pay: el pago no se completó y el pedido se canceló.',
            'refunded' => 'VEX Pay: el pago fue revertido.',
            default => 'VEX Pay: el pago cambió.',
        } . self::payment($paymentId, $method);
    }

    public static function underpaid(?string $paymentId, ?string $method, ?string $received): string
    {
        return 'VEX Pay: el comprador pagó menos del total del pedido'
            . ($received !== null && $received !== '' ? ' (recibido: ' . $received . ')' : '')
            . '.' . self::payment($paymentId, $method)
            . ' No envíes el pedido hasta resolverlo con el comprador o con soporte de VEX Pay.';
    }

    public static function paidAfterCancel(?string $paymentId, ?string $method): string
    {
        return 'VEX Pay: el comprador pagó después de que el pedido se canceló.' . self::payment($paymentId, $method)
            . ' Reactiva el pedido o devuélvele el dinero al comprador.';
    }

    public static function syncStuck(string $orderReference): string
    {
        return 'VEX Pay: no pudimos actualizar el pedido ' . $orderReference . ' después de varios intentos. Revisa su estado a mano.';
    }

    public static function reversed(?string $reversalId): string
    {
        return 'VEX Pay: el pago fue revertido por la devolución completa del pedido.'
            . ($reversalId !== null && $reversalId !== '' ? ' Id de la reversión: ' . $reversalId . '.' : '');
    }

    public static function reversalRequested(): string
    {
        return 'VEX Pay: pedimos la reversión del pago por la devolución completa del pedido. VEX Pay la confirmará; si no se confirma, devuélvele el dinero al comprador por tu cuenta.';
    }

    public static function refundByHand(string $reason): string
    {
        return match ($reason) {
            'partial_refund' => 'VEX Pay: esta devolución es parcial y VEX Pay solo revierte pagos completos. Devuélvele el dinero al comprador por tu cuenta.',
            'manual_refund' => 'VEX Pay no puede revertir este método de pago. Devuélvele el dinero al comprador por tu cuenta.',
            'already_in_process' => 'VEX Pay: este pedido ya tiene una devolución pendiente. Devuélvele este monto al comprador por tu cuenta.',
            default => 'VEX Pay: este pedido no tiene un pago confirmado en VEX Pay, así que no se devolvió dinero. Si el comprador pagó, devuélvele el dinero por tu cuenta.',
        };
    }
}
