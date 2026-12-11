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
 * The cron URL (/module/vexpay/cron?token=…): re-reads up to 50 of this shop's orders that are
 * still waiting and quiet for 10 minutes. A wrong token gets 403.
 */
class VexpayCronModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $ajax = true;
    public $auth = false;

    public function postProcess()
    {
        /** @var Vexpay $module */
        $module = $this->module;
        $shopId = (int) $this->context->shop->id;
        $services = $module->services();
        $token = Tools::getValue('token');
        if (!$services->settings($shopId)->cronTokenMatches(is_string($token) ? $token : null)) {
            $this->reply(403, ['error' => 'Forbidden']);
        }
        $result = $services->reconciler->sweep($shopId, time());
        $this->reply(200, $result);
    }

    private function reply($status, array $body)
    {
        http_response_code($status);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode($body);
        exit;
    }
}
