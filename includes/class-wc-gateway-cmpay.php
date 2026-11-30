<?php
/**
 * cmpay Payment Gateway Class - Classic Checkout
 */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
    return; // Exit if WC_Payment_Gateway class does not exist
}

// Include modular components
require_once dirname( __FILE__ ) . '/class-cmpay-authentication.php';
require_once dirname( __FILE__ ) . '/class-cmpay-api.php';
require_once dirname( __FILE__ ) . '/class-cmpay-webhook-handler.php';
require_once dirname( __FILE__ ) . '/class-cmpay-form-fields.php';
require_once dirname( __FILE__ ) . '/class-cmpay-payment-processor.php';
require_once dirname( __FILE__ ) . '/class-cmpay-return-handler.php';
require_once dirname( __FILE__ ) . '/class-cmpay-payment-fields.php';
require_once dirname( __FILE__ ) . '/class-cmpay-verify-payment.php';
/**
 * WC_Gateway_CMPay Class.
 *
 * Provides a cmpay Payment Gateway for classic WooCommerce checkout.
 */
class WC_Gateway_CMPay extends WC_Payment_Gateway {
      // Modular components
    protected $authentication;
    protected $api;
    protected $webhook_handler;
    protected $form_fields_handler;
    protected $payment_processor;
    protected $return_handler;
    protected $payment_fields_handler;
    protected $payment_verifier;
    
    // Class properties
    protected $api_endpoint;
    protected $client_id;
    protected $client_secret;
    protected $auth_url;
    protected $webhook_urls;
    
    /**
     * Constructor for the gateway.
     */
    public function __construct() {
        $this->id                 = CMPAY_GATEWAY_PLUGIN_ID; // Unique ID for the gateway
        $this->icon = plugins_url( '../assets/images/cmcomlogo.png', __FILE__ );
        $this->has_fields         = true; // Changed to true since we now have custom fields
        $this->method_title       = __( 'CM Payments', 'cm-payments-for-woocommerce' );
        $this->method_description = __( 'Let your customers pay anywhere, anytime. Choose your payment methods and start accepting all payments on one platform.', 'cm-payments-for-woocommerce' );
        
        // Initialize form fields and settings
        $this->init_form_fields();
        $this->init_settings();
        
        // Define user set variables
        $this->title        = $this->get_option( 'title' );
        $this->description  = $this->get_option( 'description' );
        $this->enabled = 'yes';
        $this->client_id     = $this->get_option( 'client_id' );
        $this->client_secret = $this->get_option( 'client_secret' );
        
        // Set API endpoints
        $this->set_api_endpoints();
        
        // Initialize modular components
        $this->init_components();
        
        // Supports features
        $this->supports = array(
            'products',
        );
          // Hooks
        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        
        // Register webhook handlers
        add_action('woocommerce_api_wc_gateway_cmpay_finalstatus', array($this, 'handle_finalstatus_webhook'));
        add_action('woocommerce_api_wc_gateway_cmpay_statuschange', array($this, 'handle_statuschange_webhook'));        
        add_action('woocommerce_api_wc_gateway_cmpay_return', array($this, 'handle_return'));
        
        // Add admin order actions
        add_filter('woocommerce_order_actions', array($this, 'add_order_actions'), 10, 2);
        add_action('woocommerce_order_action_cmpay_verify_payment', array($this, 'process_verify_payment_action'));
        add_action('admin_notices', array($this, 'show_verify_result_notice'));
    }
    
    /**
     * Initialize modular components
     */
    private function init_components() {
        // Initialize authentication
        $this->authentication = new CMPay_Authentication( 
            $this->client_id, 
            $this->client_secret, 
            $this->auth_url 
        );
        
        // Initialize API handler
        $this->api = new CMPay_API( $this->api_endpoint, $this->authentication );
        
        // Initialize webhook handler
        $this->webhook_handler = new CMPay_Webhook_Handler();
        
        // Initialize form fields handler
        $this->form_fields_handler = new CMPay_Form_Fields( $this->id );
        
        // Get webhook URLs
        $this->webhook_urls = $this->form_fields_handler->get_webhook_urls();
        
        // Initialize payment processor
        $this->payment_processor = new CMPay_Payment_Processor( $this->api, $this->id );
          // Initialize return handler
        $this->return_handler = new CMPay_Return_Handler();
        
        // Initialize payment fields handler
        $this->payment_fields_handler = new CMPay_Payment_Fields( $this->id, $this->description );
        
        // Initialize payment verifier
        $this->payment_verifier = new CMPay_Verify_Payment( $this->api, $this->api_endpoint );
    }    /**
     * Handle final status webhook
     */
    public function handle_finalstatus_webhook() {
        $this->webhook_handler->log_webhook('Final Status Webhook');
        $this->webhook_handler->process_webhook('finalstatus');
        wc_add_notice(__('Webhook processed successfully.', 'cm-payments-for-woocommerce'), 'success');
    }

    /**
     * Handle status change webhook
     */
    public function handle_statuschange_webhook() {
        $this->webhook_handler->log_webhook('Status Change Webhook');
        $this->webhook_handler->process_webhook('statuschange');
        wc_add_notice(__('Status change webhook processed successfully.', 'cm-payments-for-woocommerce'), 'success');
    }
    
    /**
     * Handle customer return from payment gateway
     */
    public function handle_return() {
        $this->return_handler->handle_return();
    }    /**
     * Initialize Gateway Settings Form Fields.
     */
    public function init_form_fields() {
        // Temporarily create form fields handler to get form fields
        $temp_form_fields_handler = new CMPay_Form_Fields( $this->id );
        $this->form_fields = $temp_form_fields_handler->get_form_fields();
    }    /**
     * Set API endpoints based on deployment mode
     */
    public function set_api_endpoints() {
        $deployment_mode = $this->get_option('deployment_mode', 'test');
        
        // Create temporary form fields handler if not initialized yet
        if (!$this->form_fields_handler) {
            $temp_form_fields_handler = new CMPay_Form_Fields( $this->id );
            $endpoints = $temp_form_fields_handler->get_api_endpoints($deployment_mode);
        } else {
            $endpoints = $this->form_fields_handler->get_api_endpoints($deployment_mode);
        }
        
        $this->auth_url = $endpoints['auth_url'];
        $this->api_endpoint = $endpoints['api_endpoint'];
    }

    /**
     * Process admin options
     */
    public function process_admin_options() {
        $result = parent::process_admin_options();
        
        // Update API endpoints after saving options
        $this->set_api_endpoints();
        
        // Reinitialize components with new settings
        $this->client_id = $this->get_option( 'client_id' );
        $this->client_secret = $this->get_option( 'client_secret' );
        $this->init_components();
        
        return $result;
    }

    /**
     * Admin options display
     */
    public function admin_options() {
        $this->form_fields_handler->render_admin_options();
        ?>
        <!-- Form Fields -->
        <table class="form-table">
            <?php $this->generate_settings_html(); ?>
        </table>
        <?php
    }

    /**
     * Output payment fields on the checkout
     */
    public function payment_fields() {
        $this->payment_fields_handler->render_payment_fields();
    }
    
    /**
     * Validate payment fields on the checkout page
     */
    public function validate_fields() {
        return $this->payment_fields_handler->validate_fields();
    }    /**
     * Process the payment and return the result.
     *
     * @param int $order_id Order ID.
     * @return array Result array containing redirect URL and result status.
     */
    public function process_payment($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) {
            wc_add_notice(__('Payment error: Invalid order.', 'cm-payments-for-woocommerce'), 'error');
            return array(
                'result'   => 'failure',
                'redirect' => '',
            );
        }

        // Use the payment processor to handle the payment
        return $this->payment_processor->process_payment($order, $this->webhook_urls);
    }
    
    /**
     * Verify a payment status
     * 
     * @param string $payment_id Payment ID to verify
     * @param WC_Order $order Order object
     * @return bool True if payment verification was successful
     */
    public function verify_payment( $payment_id, $order ) {
        return $this->payment_verifier->verify_payment( $payment_id, $order );
    }
  
    
    /**
     * Add action to manually verify payment from admin
     * 
     * @param array $actions Existing order actions
     * @param WC_Order $order Order object
     * @return array Modified order actions
     */
    public function add_order_actions( $actions, $order ) {
        // Only add action if the order was placed using this gateway
        if ( $order->get_payment_method() !== $this->id ) {
            return $actions;
        }
        
        // Only add for orders that are not already completed
        if ( $order->has_status( 'completed' ) ) {
            return $actions;
        }
        
        $actions['cmpay_verify_payment'] = __( 'Verify CMPay Payment', 'cm-payments-for-woocommerce' );
        
        return $actions;
    }
    
    /**
     * Handle manual payment verification
     * 
     * @param WC_Order $order Order object
     */
    public function process_verify_payment_action( $order ) {
        $logger = wc_get_logger();
        $logger->info( 'Manual payment verification initiated for order ' . $order->get_id(), array( 'source' => 'cm-payments-for-woocommerce' ) );
          $transaction_id = $order->get_transaction_id();
          if ( empty( $transaction_id ) ) {
            // If no transaction ID, we can't verify the payment
            $result = false;
            $order->add_order_note( __( 'Manual payment verification failed: No transaction ID found.', 'cm-payments-for-woocommerce' ) );
        } else {
            // Verify using the transaction ID
            $result = $this->verify_payment( $transaction_id, $order );
        }
        
        if ( $result ) {
            // The verify_payment method will have already updated the order status
            $order->add_order_note( __( 'Payment verified manually by admin.', 'cm-payments-for-woocommerce' ) );
            $this->queue_verify_result_notice( __( 'Payment verified successfully.', 'cm-payments-for-woocommerce' ), 'success' );
        } else {
            $order->add_order_note( __( 'Manual payment verification failed.', 'cm-payments-for-woocommerce' ) );
            $this->queue_verify_result_notice( __( 'Payment verification failed. The payment may not be completed or there may be a discrepancy.', 'cm-payments-for-woocommerce' ), 'error' );
        }
    }

    /**
     * Remember the result of a manual verification for the next admin page load.
     * (wc_add_notice() only renders on the storefront, so admins would see nothing.)
     *
     * @param string $message Notice text.
     * @param string $type    'success' or 'error'.
     */
    private function queue_verify_result_notice( $message, $type ) {
        set_transient(
            'cmpay_verify_notice_' . get_current_user_id(),
            array( 'message' => $message, 'type' => $type ),
            MINUTE_IN_SECONDS
        );
    }

    /**
     * Display (once) the result of the last manual verification.
     */
    public function show_verify_result_notice() {
        $key    = 'cmpay_verify_notice_' . get_current_user_id();
        $notice = get_transient( $key );
        if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
            return;
        }
        delete_transient( $key );

        $class = ( 'success' === $notice['type'] ) ? 'notice-success' : 'notice-error';
        printf(
            '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
            esc_attr( $class ),
            esc_html( $notice['message'] )
        );
    }
} // End class WC_Gateway_CMPay
