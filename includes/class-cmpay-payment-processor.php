<?php
/**
 * CMPay Payment Processor
 * 
 * Handles payment processing logic
 */
defined( 'ABSPATH' ) || exit;

class CMPay_Payment_Processor {
    
    private $api;
    private $gateway_id;
    
    public function __construct( CMPay_API $api, $gateway_id ) {
        $this->api = $api;
        $this->gateway_id = $gateway_id;
    }
    
    /**
     * Process payment for an order
     * 
     * @param WC_Order $order Order object
     * @param array $webhook_urls Webhook URLs
     * @return array Payment result
     */
    public function process_payment( $order, $webhook_urls ) {
        // Prepare API data
        $api_data = $this->prepare_payment_data( $order, $webhook_urls );
        
        // Make API request
        $response = $this->api->create_payment( $api_data );
        $result = $this->api->process_response( $response );
        
        if ( ! $result['success'] ) {
            $this->handle_payment_error( $order, $result );
            return array(
                'result'   => 'failure',
                'redirect' => '',
            );
        }
        
        // Extract redirect URL
        $redirect_url = $this->get_redirect_url( $result['data'] );
        
        if ( ! $redirect_url ) {
            $error_message = __( 'Missing redirect URL in payment gateway response.', 'cm-payments-for-woocommerce' );
            $this->handle_payment_error( $order, array( 'error' => $error_message ) );
            return array(
                'result'   => 'failure',
                'redirect' => '',
            );
        }
        
        // Handle successful payment initiation
        $this->handle_payment_success( $order, $result['data'], $api_data );
        
        return array(
            'result'   => 'success',
            'redirect' => $redirect_url,
        );
    }
    
    /**
     * Prepare payment data for API request
     * 
     * @param WC_Order $order Order object
     * @param array $webhook_urls Webhook URLs
     * @return array Payment data
     */
    private function prepare_payment_data( $order, $webhook_urls ) {
        // Check if this is a blocks checkout request
        $is_blocks_checkout = $this->is_blocks_checkout();
        
        // Determine language - use 'nl' if explicitly specified, otherwise 'en'
        $gateway = WC()->payment_gateways()->get_available_payment_gateways()[$this->gateway_id] ?? null;
        $explicit_language = $gateway ? $gateway->get_option('payment_language', '') : '';
        $language = ($explicit_language === 'nl') ? 'nl' : 'en';
        
        return array(
            'reference' => (string) $order->get_id(),
            'amount' => (int) ( $order->get_total() * 100 ),
            'merchantOrderReference' => (string) $order->get_order_number(),
            // translators: %1$s: order number, %2$s: site name
            'description' => sprintf( 
                /* translators: %1$s: order number, %2$s: site name */
                __( 'Order #%1$s at %2$s', 'cm-payments-for-woocommerce' ), 
                $order->get_order_number(), 
                get_bloginfo( 'name' ) 
            ),
            'expiresAt' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '+1 day' ) ),
            'language' => $language,
            'webhooks' => $this->prepare_webhooks( $order, $webhook_urls ),
            'returnUrls' => $this->prepare_return_urls( $order )
        );
    }
    
    /**
     * Prepare webhooks configuration
     * 
     * @param WC_Order $order Order object
     * @param array $webhook_urls Webhook URLs
     * @return array Webhooks configuration
     */
    private function prepare_webhooks( $order, $webhook_urls ) {
        return array(
            array(
                'url' => add_query_arg( array( 'order_id' => $order->get_id() ), $webhook_urls['webhook_finalstatus_url'] ),
                'events' => array( 'FINALSTATUS' )
            ),
            array(
                'url' => add_query_arg( array( 'order_id' => $order->get_id() ), $webhook_urls['webhook_status_change_url'] ),
                'events' => array( 'STATUS_CHANGE' )
            )
        );
    }
    
    /**
     * Prepare return URLs
     * 
     * @param WC_Order $order Order object
     * @return array Return URLs
     */
    private function prepare_return_urls( $order ) {
        return array(
            'success' => add_query_arg(
                array( 'reference' => $order->get_id(), 'status' => 'success' ),
                WC()->api_request_url( 'wc_gateway_cmpay_return' )
            ),
            'cancelled' => add_query_arg(
                array( 'reference' => $order->get_id(), 'status' => 'cancelled' ),
                WC()->api_request_url( 'wc_gateway_cmpay_return' )
            ),
            'expired' => add_query_arg(
                array( 'reference' => $order->get_id(), 'status' => 'expired' ),
                WC()->api_request_url( 'wc_gateway_cmpay_return' )
            ),
            'failed' => add_query_arg(
                array( 'reference' => $order->get_id(), 'status' => 'failed' ),
                WC()->api_request_url( 'wc_gateway_cmpay_return' )
            ),
        );
    }
    
    /**
     * Check if this is a blocks checkout request
     * 
     * @return bool True if blocks checkout
     */
    private function is_blocks_checkout() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( isset( $_POST['payment_method_data'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $raw_data = wp_unslash( $_POST['payment_method_data'] );
            
            // Validate that it's a string and not empty
            if ( ! is_string( $raw_data ) || empty( $raw_data ) ) {
                return false;
            }
            
            $payment_data = wp_json_decode( $raw_data, true );
            return is_array( $payment_data ) && ! empty( $payment_data );
        }
        return false;
    }
    
    /**
     * Extract redirect URL from API response
     * 
     * @param array $response_data API response data
     * @return string|null Redirect URL or null
     */
    private function get_redirect_url( $response_data ) {
        return $response_data['action']['redirect']['url'] ?? $response_data['redirectUrl'] ?? null;
    }
    
    /**
     * Handle payment error
     * 
     * @param WC_Order $order Order object
     * @param array $result Error result
     */
    private function handle_payment_error( $order, $result ) {
        $error_message = $result['error'] ?? __( 'Unknown error occurred during payment processing.', 'cm-payments-for-woocommerce' );
        
        /* translators: %s: error message */
        $order->add_order_note( sprintf( __( 'Payment error: %s', 'cm-payments-for-woocommerce' ), $error_message ) );
        
        /* translators: %s: error message */
        wc_add_notice( sprintf( __( 'Payment error: %s', 'cm-payments-for-woocommerce' ), $error_message ), 'error' );
        
        if ( isset( $result['response_code'] ) ) {
            /* translators: %s: response code */
            wc_add_notice( sprintf( __( 'Response code: %s', 'cm-payments-for-woocommerce' ), $result['response_code'] ), 'error' );
        }
    }
    
    /**
     * Handle successful payment initiation
     * 
     * @param WC_Order $order Order object
     * @param array $response_data API response data
     * @param array $api_data API request data
     */
    private function handle_payment_success( $order, $response_data, $api_data ) {
        /* translators: %s: checkout type */
        $order->add_order_note( sprintf( __( 'Payment initiated', 'cm-payments-for-woocommerce' )) );
        
        // Payment initiated successfully
        $order->update_status( 'on-hold', __( 'Payment initiated. Awaiting gateway confirmation.', 'cm-payments-for-woocommerce' ) );
        
        /* translators: %s: transaction reference */
        $order->add_order_note( sprintf( __( 'Payment initiated. Transaction reference: %s', 'cm-payments-for-woocommerce' ), $api_data['reference'] ) );
        
        // Store transaction ID from response
        if ( isset( $response_data['id'] ) ) {
            $order->update_meta_data( '_transaction_id', $response_data['id'] );
        }
        
        $order->save();
        
        // Empty cart
        WC()->cart->empty_cart();
    }
}
