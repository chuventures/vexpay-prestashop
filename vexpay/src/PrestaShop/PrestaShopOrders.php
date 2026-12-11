<?php

/**
 * VEX Pay for PrestaShop
 *
 * @author    Chu Capital, C.A.
 * @copyright Chu Capital, C.A.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace VexPay\PrestaShop\PrestaShop;

use VexPay\PrestaShop\Port\Alerts;
use VexPay\PrestaShop\Port\Orders;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** PrestaShop orders, order states, private messages and the error log. */
final class PrestaShopOrders implements Orders, Alerts
{
    public function __construct(private readonly \PaymentModule $module, private readonly int $waitingStateId)
    {
    }

    public function orderIdForCart(int $cartId): ?int
    {
        $id = (int) \Order::getIdByCartId($cartId);

        return $id > 0 ? $id : null;
    }

    public function placeOrder(int $cartId, float $total): int
    {
        $cart = new \Cart($cartId);
        $customer = new \Customer((int) $cart->id_customer);
        $this->module->validateOrder(
            $cartId,
            $this->waitingStateId,
            $total,
            $this->module->displayName,
            null,
            [],
            (int) $cart->id_currency,
            false,
            $customer->secure_key,
        );

        return (int) $this->module->currentOrder;
    }

    public function orderReference(int $orderId): string
    {
        return (string) (new \Order($orderId))->reference;
    }

    public function setState(int $orderId, string $state, ?string $paymentId = null): void
    {
        $stateId = (int) \Configuration::get(match ($state) {
            Orders::PAID => 'PS_OS_PAYMENT',
            Orders::CANCELED => 'PS_OS_CANCELED',
            Orders::ERROR => 'PS_OS_ERROR',
            Orders::REFUNDED => 'PS_OS_REFUND',
            default => throw new \InvalidArgumentException('Unknown state ' . $state),
        });
        $order = new \Order($orderId);
        if (!\Validate::isLoadedObject($order) || $stateId <= 0) {
            throw new \RuntimeException('Order or state not found.');
        }
        if ((int) $order->getCurrentState() !== $stateId) {
            $history = new \OrderHistory();
            $history->id_order = $orderId;
            $history->changeIdOrderState($stateId, $order, true);
            // addWithemail() also answers false when only the email failed (no mail server, a mail
            // error: PrestaShop logs it); the state was saved once the history row has an id.
            if (!$history->addWithemail(true) && (int) $history->id <= 0) {
                throw new \RuntimeException('PrestaShop did not save the order state.');
            }
        }
        if ($state === Orders::PAID && $paymentId !== null && $paymentId !== '') {
            $order = new \Order($orderId);
            foreach ($order->getOrderPaymentCollection() as $payment) {
                if ((string) $payment->transaction_id === '') {
                    $payment->transaction_id = $paymentId;
                    $payment->update();
                }
            }
        }
    }

    public function addPrivateMessage(int $orderId, string $message): void
    {
        $order = new \Order($orderId);
        $customer = new \Customer((int) $order->id_customer);
        $threadId = (int) \CustomerThread::getIdCustomerThreadByEmailAndIdOrder($customer->email, $orderId);
        if ($threadId <= 0) {
            $thread = new \CustomerThread();
            $thread->id_contact = 0;
            $thread->id_customer = (int) $order->id_customer;
            $thread->id_shop = (int) $order->id_shop;
            $thread->id_order = $orderId;
            $thread->id_lang = (int) $order->id_lang;
            $thread->email = $customer->email;
            $thread->status = 'open';
            $thread->token = \Tools::passwdGen(12);
            $thread->add();
            $threadId = (int) $thread->id;
        }
        $msg = new \CustomerMessage();
        $msg->id_customer_thread = $threadId;
        $msg->id_employee = 0;
        $msg->message = $message;
        $msg->private = 1;
        $msg->add();
    }

    public function alert(string $message, int $orderId): void
    {
        \PrestaShopLogger::addLog($message, 3, null, 'Order', $orderId, true);
    }
}
