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
 * The buyer comes back from VEX Pay. The order is re-read from VEX Pay once; nothing in the URL
 * can mark it paid. Then PrestaShop's order confirmation page shows its current state.
 */
class VexpayReturnModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        /** @var Vexpay $module */
        $module = $this->module;
        $order = new Order((int) Tools::getValue('id_order'));
        if (!Validate::isLoadedObject($order) || $order->module !== $module->name || !hash_equals((string) $order->secure_key, (string) Tools::getValue('key'))) {
            Tools::redirect('index.php');
        }
        $services = $module->services();
        $row = $services->payments->findByOrder((int) $order->id);
        if ($row !== null) {
            try {
                $services->reconciler->reconcile($row, time());
            } catch (Throwable $e) {
                // The confirmation page still shows the current state; the cron URL tries again.
            }
        }
        Tools::redirect($this->context->link->getPageLink('order-confirmation', true, null, [
            'id_cart' => (int) $order->id_cart,
            'id_module' => (int) $module->id,
            'id_order' => (int) $order->id,
            'key' => $order->secure_key,
        ]));
    }
}
