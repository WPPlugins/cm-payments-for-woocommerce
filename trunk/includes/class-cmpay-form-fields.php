<?php
/**
 * CMPay Form Fields Handler
 * 
 * Handles admin form fields and settings configuration
 */
defined( 'ABSPATH' ) || exit;

class CMPay_Form_Fields {
    
    private $gateway_id;
    
    public function __construct( $gateway_id ) {
        $this->gateway_id = $gateway_id;
    }
    
    /**
     * Get form fields configuration
     * 
     * @return array Form fields array
     */    
    public function get_form_fields() {
        return array(
            'deployment_mode' => array(
                'title'       => __( 'Payments Mode', 'cm-payments-for-woocommerce' ),
                'type'        => 'select',
                'description' => __( 'Select whether to use Test API or Production API.', 'cm-payments-for-woocommerce' ),
                'default'     => 'test',
                'options'     => array(
                    'test'        => __( 'Test API', 'cm-payments-for-woocommerce' ),
                    'production'  => __( 'Production API', 'cm-payments-for-woocommerce' )
                ),
                'desc_tip'    => false,
            ),
            'client_id' => array(
                'title'       => __( 'Client ID', 'cm-payments-for-woocommerce' ),
                'type'        => 'text',
                'description' => __( 'Enter your OAuth2 Client ID.', 'cm-payments-for-woocommerce' ),
                'default'     => '',
                'desc_tip'    => false,
            ),
            'client_secret' => array(
                'title'       => __( 'Client Secret', 'cm-payments-for-woocommerce' ),
                'type'        => 'password',
                'description' => __( 'Enter your OAuth2 Client Secret.', 'cm-payments-for-woocommerce' ),
                'default'     => '',
                'desc_tip'    => false,
            ),
        );
    }
    
    /**
     * Get API endpoints based on deployment mode
     * 
     * @param string $deployment_mode Deployment mode (test|production)
     * @return array Array containing auth_url and api_endpoint
     */
    public function get_api_endpoints( $deployment_mode = 'test' ) {
        if ( $deployment_mode === 'production' ) {
            // Production endpoints
            return array(
                'auth_url' => 'https://api2.pay.cm.com/api/v1/authorization/oauth2/token',
                'api_endpoint' => 'https://api2.pay.cm.com/api/v1/paymentmethods/checkout/v1/transactions'
            );
        } else {
            // Test endpoints
            return array(
                'auth_url' => 'https://gateway.acceptance.cmpayments.nl/api/v1/authorization/oauth2/token',
                'api_endpoint' => 'https://gateway.acceptance.cmpayments.nl/api/v1/paymentmethods/checkout/v1/transactions'
            );
        }
    }
    
    /**
     * Get webhook URLs
     * 
     * @return array Webhook URLs
     */
    public function get_webhook_urls() {
        return array(
            'webhook_finalstatus_url' => WC()->api_request_url( 'wc_gateway_cmpay_finalstatus' ),
            'webhook_status_change_url' => WC()->api_request_url( 'wc_gateway_cmpay_statuschange' )
        );
    }
    
    /**
     * Get default return URLs
     * 
     * @return array Return URLs
     */
    public function get_return_urls() {
        return array(
            'success_url' => home_url( '/' ),
            'cancelled_url' => home_url( '/' ),
            'expired_url' => home_url( '/' ),
            'failed_url' => home_url( '/' )
        );
    }
    
    /**
     * Render admin options HTML
     */
    public function render_admin_options() {
        $logo_url = plugins_url( 'assets/images/cmcomlogo.png', dirname( __FILE__ ) );
        ?>
        <!-- Centered Logo -->
        <div class="cm-payments-logo-container">
            <div class="cm-payments-logo" style="background-image: url('<?php echo esc_url( $logo_url ); ?>');" role="img" aria-label="<?php esc_attr_e( 'CM Payments Logo', 'cm-payments-for-woocommerce' ); ?>"></div>
        </div>
        
        <!-- Title and Description -->
        <div class="cm-payments-title">
            <h2><?php esc_html_e( 'CM Payments', 'cm-payments-for-woocommerce' ); ?></h2>
            <p><?php esc_html_e( 'Let your customers pay anywhere, anytime. Choose your payment methods and start accepting all payments on one platform.', 'cm-payments-for-woocommerce' ); ?></p>
        </div>
        <?php
    }
    

}
