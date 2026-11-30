=== CM Payments for WooCommerce ===
Contributors: cmmarketplace
Tags: woocommerce payments, cm payments, cm.com
Requires at least: 5.6
Requires PHP: 7.2
WC requires at least: 5.0
WC tested up to: 11.3
Tested up to: 7.1
Stable tag: 1.0.4
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A seamless payment gateway integration for WooCommerce, supporting both Classic and Block-based checkout experiences.

== Description ==
CM Payments for WooCommerce adds a CM payment gateway for WooCommerce checkouts, supporting both Classic and Block-based checkout experiences. This plugin allows you to easily integrate CM Payments into your WooCommerce store, providing a seamless payment experience for your customers.

== Features ==
* Easy integration with WooCommerce for both Classic and Block checkouts.
* Secure payment processing through CM Payments.
* Customizable payment settings.
* Supports multiple languages.
* Supports both test and production modes

== Installation ==

### Automatic Installation
1. Log in to your WordPress dashboard
2. Navigate to **Plugins > Add New**
3. Search for "CM Payments for WooCommerce"
4. Click "Install Now" and then "Activate"

### Manual Installation
1. Download the plugin ZIP file
2. Log in to your WordPress dashboard
3. Navigate to **Plugins > Add New > Upload Plugin**
4. Upload the ZIP file and click "Install Now"
5. Activate the plugin

### Configuration
1. Go to **WooCommerce > Settings > Payments**
2. Find "CM Payments" in the list and click "Set up"
3. Enter your API credentials
4. Configure with either **test** or **production** API credentials
5. Save changes


== Frequently Asked Questions ==
= Is this plugin free? =
Yes, CM Payments for WooCommerce is completely free to use.
= Do I need to have WooCommerce installed? =
Yes, this plugin requires WooCommerce to be installed and activated.
= How do I test the payment gateway? =
You can enable test mode in the plugin settings to test transactions without processing real payments.

== Changelog ==

= 1.0.4 =
* Fix: completing an already-paid order (replayed webhook, repeated return or admin Verify) no longer adds duplicate notes
* Fix: the admin "Verify CMPay Payment" result is now shown as an admin notice

= 1.0.3 =
* Fix: "No payment method provided" error on the WooCommerce Blocks checkout
* Tested with WordPress 7.1 and WooCommerce 11.3

= 1.0.2 =
Bug fixes and enhancements

= 1.0.1 =
Limit description to 35 chars to match with CM Payments gateway limit

= 1.0.0 =
* Primary verification now does not rely upon webhooks

== Upgrade Notice ==
= 1.0.0 =
Initial release. Please update to the latest version for new features and improvements.

== Support ==
If you encounter any issues or have questions, please visit the [support forum](https://wordpress.org/support/plugin/cm-payments-for-woocommerce/) or contact us at [marketplace.dev@cm.com](mailto:marketplace.dev@cm.com).

== License ==
This plugin is licensed under the GPL v2 or later. See the [LICENSE](https://www.gnu.org/licenses/gpl-2.0.html) file for more details.