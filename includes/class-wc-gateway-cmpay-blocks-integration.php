<?php
/**
 * cmpay Payment Gateway Blocks Integration
 */

namespace CMPayGateway; // Use a namespace to avoid conflicts

defined( 'ABSPATH' ) || exit;

// Ensure the base class exists
if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
    return;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * CMPay_Blocks_Integration Class.
 *
 * Registers the payment method for WooCommerce Blocks checkout.
 */
final class BlocksIntegration extends AbstractPaymentMethodType {

    /**
     * Payment method name/id, must match the classic gateway ID.
     *
     * @var string
     */
    protected $name = CMPAY_GATEWAY_PLUGIN_ID; // Use the constant defined in the main plugin file

    /**
     * Instance of the classic gateway.
     *
     * @var WC_Gateway_CMPay|null
     */
    private $gateway;

    /**
     * Initialize the integration.
     */
    public function initialize() {
        // Get the settings from the classic gateway.
        $this->settings = get_option( 'woocommerce_' . $this->name . '_settings', [] );

        // Get an instance of the classic gateway to access its properties easily
        // Ensure WC()->payment_gateways is available
        if ( function_exists('WC') && isset(WC()->payment_gateways) ) {
             $gateways = WC()->payment_gateways->payment_gateways();
             $this->gateway = $gateways[ $this->name ] ?? null; // Find the gateway instance by ID
        } else {
            $this->gateway = null;
        }
    }

    /**
     * Check if the payment method is active (enabled in settings).
     *
     * @return boolean True if active, false otherwise.
     */
    public function is_active() {
        // Use the 'enabled' status from the classic gateway instance if available
        return $this->gateway && $this->gateway->is_available();
    }

    /**
     * Returns an array of script handles needed for the payment method frontend.
     *
     * @return string[] Script handles.
     */
    public function get_payment_method_script_handles() {
        $script_handle     = 'wc-' . $this->name . '-blocks-integration'; // Unique script handle

        // Check if asset file exists (good practice if using @wordpress/scripts)
        if ( file_exists( $script_asset_path ) ) {
            $script_asset = require $script_asset_path;
            // **Simplified Dependencies:** Rely more on Blocks infrastructure
            $dependencies = $script_asset['dependencies'] ?? [ 'wc-blocks-registry', 'wp-element', 'wp-i18n' ];
            $version      = $script_asset['version'] ?? CMPAY_GATEWAY_VERSION;
        } else {
            // Fallback if asset file doesn't exist
            // **Simplified Dependencies:** Only list essentials needed for registration/basic React
            $dependencies = [
                'wc-blocks-registry', // Essential for registerPaymentMethod
                'wp-element',         // Essential for React components (Label, Content)
                'wp-i18n',            // For translations __()
                'wp-html-entities',   // For decodeEntities
                // Removed 'wp-blocks', 'wc-settings' as they are often implicitly loaded
            ];
            $version      = CMPAY_GATEWAY_VERSION;
        }

        // Register the script
        wp_register_script(
            $script_handle,
            $script_url,
            $dependencies,
            $version,
            true // Load in footer
        );

        // Add translations if needed
        if ( function_exists( 'wp_set_script_translations' ) ) {
            wp_set_script_translations(
                $script_handle,
                'cm-payments-for-woocommerce', // Text domain
                CMPAY_GATEWAY_PATH . 'languages' // Path to .mo files
            );
        }

        return [ $script_handle ]; // Return the handle
    }

    /**
     * Returns an array of key=>value pairs of data made available to the payment method script.
     * This data is passed to the frontend component.
     *
     * @return array Data for the frontend script.
     */
    public function get_payment_method_data() {
        if ( ! $this->gateway ) {
             return [
                'title'       => __( 'cmpay Payment (Error)', 'cm-payments-for-woocommerce' ),
                'description' => __( 'Gateway not configured correctly.', 'cm-payments-for-woocommerce' ),
                'supports'    => [],
                'iconUrl'     => null,
             ];
        }

        return [
            'title'       => $this->gateway->get_title(),
            'description' => $this->gateway->get_description(),
            'supports'    => array_filter( $this->gateway->supports, [ $this->gateway, 'supports' ] ),
            'iconUrl'     => $this->gateway->get_icon(),
        ];
    }
} // End class BlocksIntegration

