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
    private $gateway = null;

    /**
     * Initialize the integration.
     */
    public function initialize() {
        // Get the settings from the classic gateway.
        $this->settings = get_option( 'woocommerce_' . $this->name . '_settings', [] );
    }

    /**
     * Get the classic gateway instance.
     *
     * Resolved lazily: the payment gateways are not loaded yet when this integration is
     * initialized during registration.
     *
     * @return WC_Gateway_CMPay|null
     */
    private function get_gateway() {
        if ( null === $this->gateway && function_exists( 'WC' ) && WC()->payment_gateways() ) {
            $gateways      = WC()->payment_gateways()->payment_gateways();
            $this->gateway = $gateways[ $this->name ] ?? null;
        }
        return $this->gateway;
    }

    /**
     * Check if the payment method is active (enabled in settings).
     *
     * @return boolean True if active, false otherwise.
     */
    public function is_active() {
        // Use the 'enabled' status from the classic gateway instance if available
        $gateway = $this->get_gateway();
        return $gateway && $gateway->is_available();
    }

    /**
     * Returns an array of script handles needed for the payment method frontend.
     *
     * @return string[] Script handles.
     */
    public function get_payment_method_script_handles() {
        $handle = 'wc-' . $this->name . '-blocks-integration';

        // Registering the script here (rather than enqueueing it separately) makes WooCommerce
        // Blocks load it as a dependency of the checkout block, so the payment method is
        // registered before the checkout first renders and `payment_method` is always sent.
        wp_register_script(
            $handle,
            CMPAY_GATEWAY_URL . 'assets/js/blocks-integration.js',
            [ 'wc-blocks-registry', 'wp-element' ],
            CMPAY_GATEWAY_VERSION,
            true
        );

        wp_add_inline_script(
            $handle,
            'window.cmpay_gateway_data = ' . wp_json_encode( [ 'pluginUrl' => untrailingslashit( CMPAY_GATEWAY_URL ) ] ) . ';',
            'before'
        );

        return [ $handle ];
    }

    /**
     * Returns an array of key=>value pairs of data made available to the payment method script.
     * This data is passed to the frontend component.
     *
     * @return array Data for the frontend script.
     */
    public function get_payment_method_data() {
        $gateway = $this->get_gateway();
        if ( ! $gateway ) {
             return [
                'title'       => __( 'cmpay Payment (Error)', 'cm-payments-for-woocommerce' ),
                'description' => __( 'Gateway not configured correctly.', 'cm-payments-for-woocommerce' ),
                'supports'    => [],
                'iconUrl'     => null,
             ];
        }

        return [
            'title'       => $gateway->get_title(),
            'description' => $gateway->get_description(),
            'supports'    => array_filter( $gateway->supports, [ $gateway, 'supports' ] ),
            'iconUrl'     => $gateway->get_icon(),
        ];
    }
} // End class BlocksIntegration

