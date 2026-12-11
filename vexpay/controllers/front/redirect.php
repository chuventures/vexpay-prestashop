<?php

/**
 * VEX Pay for PrestaShop
 *
 * @author    Chu Capital, C.A.
 * @copyright Chu Capital, C.A.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The buyer chose VEX Pay: create the order in "Esperando pago VEX Pay", create the checkout
 * session and send the buyer there (design D1). A repeat for the same cart reuses both.
 */
class VexpayRedirectModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        /** @var Vexpay $module */
        $module = $this->module;
        $cart = $this->context->cart;

        // "Pagar de nuevo" for an order already placed (the cart is gone by then).
        $orderId = (int) Tools::getValue('id_order');
        if ($orderId > 0) {
            $order = new Order($orderId);
            if (!Validate::isLoadedObject($order) || $order->module !== $module->name || !hash_equals((string) $order->secure_key, (string) Tools::getValue('key'))) {
                Tools::redirect('index.php?controller=history');
            }
            $cart = new Cart((int) $order->id_cart);
        } else {
            if (!Validate::isLoadedObject($cart) || !$cart->id_customer || !$cart->id_address_delivery || !$cart->id_address_invoice || !$module->active) {
                Tools::redirect('index.php?controller=order&step=1');
            }
            $authorized = false;
            foreach (Module::getPaymentModules() as $paymentModule) {
                if ($paymentModule['name'] === $module->name) {
                    $authorized = true;
                    break;
                }
            }
            $customer = new Customer((int) $cart->id_customer);
            if (!$authorized || !Validate::isLoadedObject($customer)) {
                Tools::redirect('index.php?controller=order&step=1');
            }
            $currency = new Currency((int) $cart->id_currency);
            $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
            if (!$module->services()->settings((int) $cart->id_shop)->isAvailableFor((string) $currency->iso_code, $total)) {
                Tools::redirect('index.php?controller=order&step=1');
            }
        }

        $currency = new Currency((int) $cart->id_currency);
        $link = $this->context->link;
        $result = $module->services()->checkout->start(
            [
                'cartId' => (int) $cart->id,
                'shopId' => (int) $cart->id_shop,
                'currency' => (string) $currency->iso_code,
                'total' => (float) $cart->getOrderTotal(true, Cart::BOTH),
            ],
            function ($orderId) use ($link, $module, $cart) {
                $order = new Order((int) $orderId);
                $url = $link->getModuleLink($module->name, 'return', ['id_order' => (int) $orderId, 'key' => $order->secure_key], true, null, (int) $cart->id_shop);

                return ['successUrl' => $url, 'cancelUrl' => $url];
            },
            time()
        );

        if (isset($result['redirect'])) {
            Tools::redirect($result['redirect']);
        }
        if (isset($result['confirmation'])) {
            $order = new Order((int) $result['confirmation']);
            Tools::redirect($link->getPageLink('order-confirmation', true, null, [
                'id_cart' => (int) $order->id_cart,
                'id_module' => (int) $module->id,
                'id_order' => (int) $order->id,
                'key' => $order->secure_key,
            ]));
        }
        $this->errors[] = $result['error'];
        $this->redirectWithNotifications($link->getPageLink('order', true));
    }
}
