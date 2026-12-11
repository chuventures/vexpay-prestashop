# VEX Pay for PrestaShop

VEX Pay payment module for PrestaShop 8.1 to 9.x (PHP 8.1 or later, with the cURL extension).

[VEX Pay](https://vexpay.app) lets businesses in Venezuela get paid in bolívares and USDT. The module adds one payment option, **VEX Pay**, at checkout: the buyer pays on VEX Pay's hosted checkout, and the PrestaShop order follows the payment on its own (paid, canceled, or flagged for review).

> Beta. Try it with a VEX Pay test API key before taking live payments.

## Requirements

- PrestaShop 8.1 to 9.x, PHP 8.1 or later with cURL
- A store currency of USD or VES
- A VEX Pay account and an API key (create one at https://vexpay.app)

## Install

1. Download `vexpay-<version>.zip` from the [latest release](https://github.com/chuventures/vexpay-prestashop/releases/latest). Don't unzip it.
2. In the back office: **Modules > Module Manager > Upload a module**, and choose the zip.
3. Click **Configure** on VEX Pay, paste your API key and save.

Full guide: https://docs.vexpay.app/prestashop

## Support

Questions and bug reports: open an issue here, or write to hi@vexpay.app.

This repository is a read-only mirror of the module's source (the `vexpay/` folder is the module); releases are published from VEX Pay's main repository with a `vX.Y.Z` tag and the installable zip attached.

## License

MIT. See [LICENSE](LICENSE).
