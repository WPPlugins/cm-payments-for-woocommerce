<?php
/**
 * CMPay Payment Fields
 * 
 * Handles payment fields rendering on checkout
 */
defined( 'ABSPATH' ) || exit;

class CMPay_Payment_Fields {
    
    private $gateway_id;
    private $description;
    
    public function __construct( $gateway_id, $description = '' ) {
        $this->gateway_id = $gateway_id;
        $this->description = $description;
    }
    
    /**
     * Output payment fields on the checkout
     */
    public function render_payment_fields() {
        // Output any description or custom message
        if ( $this->description ) {
            // First apply formatting functions
            $formatted_description = wpautop( wptexturize( $this->description ) );
            // Then escape the formatted output
            echo wp_kses_post( $formatted_description );
        }
        
        $this->render_payment_message();
        $this->render_hidden_fields();
    }
    
    /**
     * Render payment message
     */
    private function render_payment_message() {
        ?>
        <div class="gateway-message">
            <?php esc_html_e( 'You will be redirected to the secure payment gateway to complete your purchase.', 'cm-payments-for-woocommerce' ); ?>
        </div>
        <?php
    }
    
    /**
     * Render hidden form fields
     */
    private function render_hidden_fields() {
        ?>
        <input type="hidden" id="<?php echo esc_attr( $this->gateway_id ); ?>_redirect" name="<?php echo esc_attr( $this->gateway_id ); ?>_redirect" value="1" />
        
        <div class="clear"></div>
        <?php
    }
    
    /**
     * Validate payment fields on the checkout page
     * 
     * @return bool Always true for redirect gateways
     */
    public function validate_fields() {
        // No validation needed for redirect button
        return true;
    }
}
