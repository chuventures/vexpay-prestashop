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

// This file must still parse on old PHP and PrestaShop, so that install() can refuse with a
// clear message there: no PHP 8 syntax here. Everything else lives in src/ (PHP 8.1).
require_once __DIR__ . '/autoload.php';

class Vexpay extends PaymentModule
{
    public const MIN_PRESTASHOP = '8.1.0';
    public const MIN_PHP = '8.1.0';
    public const WAITING_STATE = 'VEXPAY_OS_WAITING';
    public const HOOKS = [
        'paymentOptions',
        'displayPaymentReturn',
        'actionOrderSlipAdd',
        'actionOrderStatusPostUpdate',
        'displayAdminOrder',
        'displayAdminOrderSide',
    ];

    /** @var VexPay\PrestaShop\Services|null */
    private $services;

    public function __construct()
    {
        $this->name = 'vexpay';
        $this->tab = 'payments_gateways';
        $this->version = '0.1.2';
        $this->author = 'Chu Capital, C.A.';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.1.0', 'max' => '9.99.99'];
        $this->bootstrap = true;
        $this->controllers = ['redirect', 'return', 'webhook', 'cron'];
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = 'VEX Pay';
        $this->description = $this->l('Cobra con VEX Pay: tu comprador paga en la página segura de VEX Pay y el pedido se actualiza solo.');
        $this->confirmUninstall = $this->l('Los pedidos y pagos anteriores se conservan. ¿Desinstalar VEX Pay?');
    }

    public function install()
    {
        if (version_compare(_PS_VERSION_, self::MIN_PRESTASHOP, '<')) {
            $this->_errors[] = 'VEX Pay requiere PrestaShop 8.1 o superior';

            return false;
        }
        if (version_compare(PHP_VERSION, self::MIN_PHP, '<')) {
            $this->_errors[] = 'VEX Pay requiere PHP 8.1 o superior';

            return false;
        }
        if (!extension_loaded('curl')) {
            $this->_errors[] = 'VEX Pay requiere la extensión cURL de PHP';

            return false;
        }

        return parent::install()
            && $this->registerHook(self::HOOKS)
            && Db::getInstance()->execute(VexPay\PrestaShop\PrestaShop\DbPayments::installSql())
            && $this->installWaitingState();
    }

    public function uninstall()
    {
        // The order state and the vexpay_payment table stay: past orders point to them.
        foreach (VexPay\PrestaShop\Settings::ALL_KEYS as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    private function installWaitingState()
    {
        $id = (int) Configuration::getGlobalValue(self::WAITING_STATE);
        if ($id > 0 && Validate::isLoadedObject(new OrderState($id))) {
            return true;
        }
        $state = new OrderState();
        $state->name = [];
        foreach (Language::getLanguages(false) as $language) {
            $state->name[(int) $language['id_lang']] = 'Esperando pago VEX Pay';
        }
        $state->module_name = $this->name;
        $state->color = '#6C5CEB';
        $state->send_email = false;
        $state->logable = false;
        $state->paid = false;
        $state->invoice = false;
        $state->hidden = false;
        $state->delivery = false;
        $state->shipped = false;
        $state->unremovable = true;
        if (!$state->add()) {
            return false;
        }

        return Configuration::updateGlobalValue(self::WAITING_STATE, (int) $state->id);
    }

    /** @return VexPay\PrestaShop\Services */
    public function services()
    {
        if ($this->services === null) {
            $orders = new VexPay\PrestaShop\PrestaShop\PrestaShopOrders($this, (int) Configuration::getGlobalValue(self::WAITING_STATE));
            $this->services = new VexPay\PrestaShop\Services(
                new VexPay\PrestaShop\PrestaShop\ConfigurationConfig(),
                new VexPay\PrestaShop\PrestaShop\DbPayments(),
                $orders,
                $orders,
                $this->version,
                _PS_VERSION_,
                null,
                VexPay\PrestaShop\Services::apiBaseUrl()
            );
        }

        return $this->services;
    }

    public function shopId()
    {
        return (int) $this->context->shop->id;
    }

    public function webhookUrl($shopId)
    {
        return $this->context->link->getModuleLink($this->name, 'webhook', [], true, null, (int) $shopId);
    }

    public function cronUrl($shopId)
    {
        $token = $this->services()->settings((int) $shopId)->cronToken();

        return $this->context->link->getModuleLink($this->name, 'cron', ['token' => $token], true, null, (int) $shopId);
    }

    public function hookPaymentOptions($params)
    {
        if (!$this->active || empty($params['cart'])) {
            return [];
        }
        $cart = $params['cart'];
        $currency = new Currency((int) $cart->id_currency);
        $settings = $this->services()->settings((int) $cart->id_shop);
        if (!$settings->isAvailableFor((string) $currency->iso_code, (float) $cart->getOrderTotal(true, Cart::BOTH))) {
            return [];
        }
        $option = new PrestaShop\PrestaShop\Core\Payment\PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($settings->title())
            ->setAction($this->context->link->getModuleLink($this->name, 'redirect', [], true))
            ->setAdditionalInformation('<p>' . htmlspecialchars(VexPay\PrestaShop\Text::PAYMENT_OPTION_INFO, ENT_QUOTES, 'UTF-8') . '</p>');

        return [$option];
    }

    public function hookDisplayPaymentReturn($params)
    {
        if (!$this->active || empty($params['order']) || $params['order']->module !== $this->name) {
            return '';
        }
        $order = $params['order'];
        $paid = (int) $order->getCurrentState() === (int) Configuration::get('PS_OS_PAYMENT');
        $this->context->smarty->assign([
            'vexpay_paid' => $paid,
            'vexpay_reference' => $order->reference,
        ]);

        return $this->fetch('module:vexpay/views/templates/hook/payment_return.tpl');
    }

    public function hookActionOrderSlipAdd($params)
    {
        if (empty($params['order']) || $params['order']->module !== $this->name) {
            return;
        }
        $order = $params['order'];
        $slips = OrderSlip::getOrdersSlip((int) $order->id_customer, (int) $order->id);
        $amount = 0.0;
        if (!empty($slips)) {
            $slip = $slips[0];
            foreach ($slips as $candidate) {
                if ((int) $candidate['id_order_slip'] > (int) $slip['id_order_slip']) {
                    $slip = $candidate;
                }
            }
            $amount = (float) $slip['total_products_tax_incl'] + (float) $slip['total_shipping_tax_incl'];
        }
        $result = $this->services()->refunds->onSlip((int) $order->id, $amount, (float) $order->total_paid_tax_incl, time());
        if ($result !== null && isset($result['error'])) {
            $this->flashError($result['error']);
        }
    }

    public function hookActionOrderStatusPostUpdate($params)
    {
        if (empty($params['newOrderStatus']) || empty($params['id_order'])) {
            return;
        }
        if ((int) $params['newOrderStatus']->id !== (int) Configuration::get('PS_OS_CANCELED')) {
            return;
        }
        $services = $this->services();
        if ($services->applier->isApplying()) {
            return;
        }
        $services->refunds->onCanceled((int) $params['id_order'], time());
    }

    public function hookDisplayAdminOrder($params)
    {
        $this->recheckForAdmin(isset($params['id_order']) ? (int) $params['id_order'] : 0);

        return '';
    }

    public function hookDisplayAdminOrderSide($params)
    {
        $orderId = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        $row = $this->recheckForAdmin($orderId);
        if ($row === null) {
            return '';
        }
        $this->context->smarty->assign([
            'vexpay_payment_id' => (string) $row['payment_id'],
            'vexpay_method' => VexPay\PrestaShop\Text::method($row['method']),
            'vexpay_status' => (string) $row['status'],
            'vexpay_reference' => (string) $row['reference'],
        ]);

        return $this->fetch('module:vexpay/views/templates/hook/admin_order.tpl');
    }

    private function recheckForAdmin($orderId)
    {
        if ($orderId <= 0) {
            return null;
        }
        $services = $this->services();
        $row = $services->payments->findByOrder($orderId);
        if ($row === null) {
            return null;
        }
        try {
            return $services->reconciler->reconcileIfStale($row, time(), VexPay\PrestaShop\Reconciler::ADMIN_EVERY_SECONDS);
        } catch (Throwable $e) {
            return $row;
        }
    }

    private function flashError($message)
    {
        if (isset($this->context->controller) && property_exists($this->context->controller, 'errors')) {
            $this->context->controller->errors[] = $message;
        }
        try {
            $container = PrestaShop\PrestaShop\Adapter\SymfonyContainer::getInstance();
            if ($container !== null && $container->has('request_stack')) {
                $request = $container->get('request_stack')->getCurrentRequest();
                if ($request !== null && $request->hasSession()) {
                    $request->getSession()->getFlashBag()->add('error', $message);
                }
            }
        } catch (Throwable $e) {
            // The private message and the log entry still carry it.
        }
    }

    public function getContent()
    {
        if (Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_SHOP) {
            return $this->displayWarning($this->l('Elige una tienda en el selector de tiendas para configurar VEX Pay: cada tienda tiene su propia clave.'));
        }
        $shopId = $this->shopId();
        $output = '';
        if (Tools::isSubmit('submitVexpay')) {
            $result = $this->services()->settingsSaver->save($shopId, [
                'apiKey' => (string) Tools::getValue('VEXPAY_API_KEY'),
                'title' => (string) Tools::getValue('VEXPAY_TITLE'),
                'currencies' => array_values(array_filter([
                    Tools::getValue('VEXPAY_CURRENCIES_USD') ? 'USD' : null,
                    Tools::getValue('VEXPAY_CURRENCIES_VES') ? 'VES' : null,
                ])),
                'minTotal' => (string) Tools::getValue('VEXPAY_MIN_TOTAL'),
                'maxTotal' => (string) Tools::getValue('VEXPAY_MAX_TOTAL'),
            ], $this->webhookUrl($shopId));
            foreach ($result['errors'] as $error) {
                $output .= $this->displayError($error);
            }
            if ($result['ok']) {
                $output .= $this->displayConfirmation(VexPay\PrestaShop\Text::SAVED);
            }
            foreach ($result['notices'] as $notice) {
                $output .= $this->displayWarning($notice);
            }
        }

        return $output . $this->renderForm($shopId);
    }

    private function renderForm($shopId)
    {
        $form = new VexPay\PrestaShop\SettingsForm($this->services()->settings($shopId), $this->services()->config);
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->table = $this->table;
        $helper->identifier = $this->identifier;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitVexpay';
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->tpl_vars = ['fields_value' => $form->values()];

        return $helper->generateForm([$form->definition($this->webhookUrl($shopId), $this->cronUrl($shopId))]);
    }
}
