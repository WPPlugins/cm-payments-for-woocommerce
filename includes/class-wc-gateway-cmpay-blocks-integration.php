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
        // The checkout script (assets/js/blocks-integration.js) is registered and enqueued by
        // cmpay_gateway_enqueue_blocks_script() in the main plugin file, so there is nothing to
        // register here.
        return [];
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

