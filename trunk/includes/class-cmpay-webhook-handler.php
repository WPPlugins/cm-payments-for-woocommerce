<?php
/**
 * CMPay Webhook Handler
 * 
 * Handles webhook processing for payment status updates
 */
defined( 'ABSPATH' ) || exit;

class CMPay_Webhook_Handler {
    
    /**
     * Process webhook data
     * 
     * @param string $type Webhook type
     */
    public function process_webhook( $type ) {
        $logger = wc_get_logger();

        // Webhooks are called by external payment providers, so nonce verification is not applicable here.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        // Get the raw POST data
        $payload = file_get_contents('php://input');
        $logger->info( $type . ' webhook payload: ' . $payload, array('source' => 'cm-payments-for-woocommerce') );

        $data = json_decode( $payload, true );

        // Check if JSON decode failed
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            $logger->error( 'JSON decode error: ' . json_last_error_msg(), array('source' => 'cm-payments-for-woocommerce') );
            status_header( 400 );
            exit( 'Invalid JSON payload' );
        }

        // Get order ID from query parameter or payload
        // Webhooks are called by external payment providers, so nonce verification is not applicable here.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $order_id = isset( $_GET['order_id'] ) ? intval( sanitize_text_field( wp_unslash( $_GET['order_id'] ) ) ) : null;

        // If not in query parameter, try to get from reference in payload
        if ( ! $order_id && isset( $data['reference'] ) ) {
            $order_id = $data['reference'];
        }
        
        if ( ! $order_id ) {
            $logger->error( 'Order ID not found in webhook data', array('source' => 'cm-payments-for-woocommerce') );
            status_header( 400 );
            exit( 'Order ID not found' );
        }
        
        $order = wc_get_order( $order_id );
        
        if ( ! $order ) {
            $logger->error( 'Order not found: ' . $order_id, array('source' => 'cm-payments-for-woocommerce') );
            status_header( 404 );
            exit( 'Order not found' );
        }
        
        // Verify transaction status via API
        if ( isset( $data['reference'] ) ) {
            $transaction_status = $this->get_transaction_status( $data['reference'] );

            if ( $transaction_status ) {
                $this->update_order_status( $order, $transaction_status, $data, $type );
            } else {
                $logger->error( 'Failed to verify transaction status for order ' . $order_id, array('source' => 'cm-payments-for-woocommerce') );
                status_header( 500 );
                exit( 'Failed to verify transaction status' );
            }
        } else {
            $logger->error( 'Missing transaction reference in webhook data for order ' . $order_id, array('source' => 'cm-payments-for-woocommerce') );
            status_header( 400 );
            exit( 'Missing transaction reference' );
        }

        // Acknowledge the webhook
        status_header( 200 );
        exit( 'Webhook processed' );
    }
    
    /**
     * Fetch the latest transaction status from the payment provider's API
     * 
     * @param string $reference Transaction reference
     * @return string|null Transaction status or null if the API call fails
     */
    private function get_transaction_status( $reference ) {
        $logger = wc_get_logger();        // Get the gateway instance to access settings
        $gateway = WC()->payment_gateways()->get_available_payment_gateways()['cmpay_gateway'] ?? null;
        $deployment_mode = $gateway ? $gateway->get_option('deployment_mode', 'test') : 'test';
        $client_id = $gateway ? $gateway->get_option('client_id') : '';
        $client_secret = $gateway ? $gateway->get_option('client_secret') : '';
          // Get the appropriate API endpoint based on deployment mode
        $form_fields_handler = new CMPay_Form_Fields( 'cmpay_gateway' );
        $endpoints = $form_fields_handler->get_api_endpoints( $deployment_mode );
        
        // Initialize authentication to get access token
        $authentication = new CMPay_Authentication( $client_id, $client_secret, $endpoints['auth_url'] );
        $access_token = $authentication->get_access_token();
        
        if ( ! $access_token ) {
            $logger->error( 'Failed to obtain access token for transaction status check', array('source' => 'cm-payments-for-woocommerce') );
            return null;
        }
        
        $api_url = $endpoints['api_endpoint'] . '/' . $reference;

        $response = wp_remote_get( $api_url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            $logger->error( 'API request failed: ' . $response->get_error_message(), array('source' => 'cm-payments-for-woocommerce') );
            return null;
        }

        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( json_last_error() !== JSON_ERROR_NONE || ! isset( $data['status'] ) ) {
            $logger->error( 'Invalid API response: ' . $body, array('source' => 'cm-payments-for-woocommerce') );
            return null;
        }

        return $data['status'];
    }    /**
     * Update order status based on payment status
     * 
     * @param WC_Order $order Order object
     * @param string $status Payment status
     * @param array $data Webhook data
     * @param string $type Webhook type
     */
    public function update_order_status( $order, $status, $data, $type ) {
        $logger = wc_get_logger();
        $logger->info( 'Processing payment status: ' . $status . ' for order ' . $order->get_id(), array('source' => 'cm-payments-for-woocommerce') );
        
        switch ( $status ) {
            case 'PAID':
            case 'SUCCESS':
            case 'COMPLETED':
                // Get the payment gateway instance
                $payment_gateways = WC()->payment_gateways()->payment_gateways();
                $gateway = isset( $payment_gateways['cmpay_gateway'] ) ? $payment_gateways['cmpay_gateway'] : null;
                
                // If we have a payment ID, verify the payment
                if ( isset( $data['id'] ) && $gateway && method_exists( $gateway, 'verify_payment' ) ) {
                    $payment_id = $data['id'];
                    
                    $logger->info( 'Verifying payment ' . $payment_id . ' for order ' . $order->get_id(), array('source' => 'cm-payments-for-woocommerce') );
                    
                    // The verify_payment method will update the order status if successful
                    $verified = $gateway->verify_payment( $payment_id, $order );
                    
                    if ( $verified ) {
                        $logger->info( 'Payment ' . $payment_id . ' verified successfully', array('source' => 'cm-payments-for-woocommerce') );
                        /* translators: %s: payment type */
                        $order->add_order_note( sprintf( __( 'Payment verified via %s webhook.', 'cm-payments-for-woocommerce' ), $type ) );
                        // update order status to processing
                        $order->payment_complete(); // This sets the order to processing status
                        $order->save(); // Save the order to persist changes
                    } else {
                        $logger->warning( 'Payment ' . $payment_id . ' verification failed', array('source' => 'cm-payments-for-woocommerce') );
                        /* translators: %s: payment type */
                        $order->add_order_note( sprintf( __( 'Payment reported as successful but verification failed via %s webhook.', 'cm-payments-for-woocommerce' ), $type ) );
                        
                        // Fallback to standard processing
                        $transaction_id = isset( $data['id'] ) ? $data['id'] : '';
                        $order->payment_complete( $transaction_id );
                        $order->update_status( 'on-hold', __( 'Payment reported as successful but verification failed.', 'cm-payments-for-woocommerce' ) );
                    }
                } else {
                    // Fallback to standard processing if verification isn't possible
                    $transaction_id = isset( $data['id'] ) ? $data['id'] : '';
                    $order->payment_complete( $transaction_id );
                    /* translators: %s: payment type */
                    $order->add_order_note( sprintf( __( 'Payment completed via %s webhook.', 'cm-payments-for-woocommerce' ), $type ) );
                    $order->save(); // Save the order to persist changes                    
                }
                break;
                
            case 'FAILED':
                $order->update_status( 'failed', __( 'Payment failed.', 'cm-payments-for-woocommerce' ) );
                break;
                
            case 'CANCELLED':
                $order->update_status( 'cancelled', __( 'Payment cancelled.', 'cm-payments-for-woocommerce' ) );
                break;
                
            case 'EXPIRED':
                $order->update_status( 'cancelled', __( 'Payment expired.', 'cm-payments-for-woocommerce' ) );
                break;
                
            case 'OPEN':
            case 'PENDING':
                // Payment is still pending, no status change needed
                /* translators: %s: payment type */
                $order->add_order_note( sprintf( __( 'Payment still pending according to %s webhook.', 'cm-payments-for-woocommerce' ), $type ) );
                break;
                
            default:
                /* translators: %1$s: payment type, %2$s: status */
                $order->add_order_note( sprintf( __( '%1$s webhook received with status: %2$s', 'cm-payments-for-woocommerce' ), $type, $status ) );
                break;
        }
    }
    
    /**
     * Log webhook request details
     * 
     * @param string $webhook_type Webhook type
     */
    public function log_webhook( $webhook_type ) {
        $logger = wc_get_logger();
        $logger->info( $webhook_type . ' received at ' . gmdate('Y-m-d H:i:s'), array('source' => 'cm-payments-for-woocommerce') );
        // Log request method and headers
        $request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'UNKNOWN';
        $logger->info( 'REQUEST METHOD: ' . $request_method, array('source' => 'cm-payments-for-woocommerce') );

        // Log headers if function exists
        if ( function_exists( 'getallheaders' ) ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
            $logger->info( 'REQUEST HEADERS: ' . wp_json_encode( getallheaders() ), array('source' => 'cm-payments-for-woocommerce') );
        }
        // Log query parameters (sanitized)
        $query_params = array();
        // Webhooks are called by external payment providers, so nonce verification is not applicable here.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! empty( $_GET ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            foreach ( $_GET as $key => $value ) {
                $query_params[ sanitize_key( $key ) ] = sanitize_text_field( wp_unslash( $value ) );
            }
        }
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
        $logger->info( 'QUERY PARAMS: ' . wp_json_encode( $query_params ), array('source' => 'cm-payments-for-woocommerce') );
    }
}