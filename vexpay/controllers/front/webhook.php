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

/** VEX Pay's signed payment webhooks (POST /module/vexpay/webhook). */
class VexpayWebhookModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $ajax = true;
    public $auth = false;

    public function postProcess()
    {
        /** @var Vexpay $module */
        $module = $this->module;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->reply(405, ['error' => 'Method not allowed']);
        }
        $raw = (string) file_get_contents('php://input');
        $header = isset($_SERVER['HTTP_VEXPAY_SIGNATURE']) ? (string) $_SERVER['HTTP_VEXPAY_SIGNATURE'] : null;
        try {
            $result = $module->services()->webhooks->handle($raw, $header);
        } catch (Throwable $e) {
            // VEX Pay retries a failed delivery; nothing is lost.
            $this->reply(500, ['error' => 'Internal error']);
        }
        $this->reply((int) $result['http'], $result['body']);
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
