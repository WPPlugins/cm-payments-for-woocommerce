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
     * The webhook is unauthenticated (anyone can POST to it), so NOTHING in the
     * request decides what is verified or completed. The request only tells us
     * which order to re-check; the payment that is looked up at the CM API is the
     * one stored server-side on that order at payment creation, and the order is
     * only ever marked paid by CMPay_Verify_Payment after the API confirms it.
     * 
     * @param string $type Webhook type
     */
    public function process_webhook( $type ) {
        $logger = wc_get_logger();

        // Get the raw POST data
        $payload = file_get_contents('php://input');
        $logger->info( $type . ' webhook payload: ' . $payload, array('source' => 'cm-payments-for-woocommerce') );

        $data = json_decode( $payload, true );

        // Check if JSON decode failed
        if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $data ) ) {
            $logger->error( 'JSON decode error: ' . json_last_error_msg(), array('source' => 'cm-payments-for-woocommerce') );
            status_header( 400 );
            exit( 'Invalid JSON payload' );
        }

        // The order ID comes from the URL we registered with CM when the payment was created.
        // It is NOT taken from the payload. Webhooks are called by external payment providers,
        // so nonce verification is not applicable here.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;

        if ( ! $order_id ) {
            $logger->error( 'Order ID not found in webhook URL', array('source' => 'cm-payments-for-woocommerce') );
            status_header( 400 );
            exit( 'Order ID not found' );
        }

        $order = wc_get_order( $order_id );

        if ( ! $order || 'cmpay_gateway' !== $order->get_payment_method() ) {
            $logger->error( 'Order not found or not a CM Payments order: ' . $order_id, array('source' => 'cm-payments-for-woocommerce') );
            status_header( 404 );
            exit( 'Order not found' );
        }

        // Trusted payment ID: recorded server-side from the CM API response when the payment was created.
        $payment_id = (string) $order->get_transaction_id();

        if ( '' === $payment_id ) {
            $logger->error( 'No stored transaction ID for order ' . $order_id . '; cannot verify webhook', array('source' => 'cm-payments-for-woocommerce') );
            status_header( 409 );
            exit( 'No transaction recorded for order' );
        }

        // Pull the real status from the CM API for the stored payment.
        $transaction_status = $this->get_transaction_status( $payment_id );

        if ( ! $transaction_status ) {
            $logger->error( 'Failed to verify transaction status for order ' . $order_id, array('source' => 'cm-payments-for-woocommerce') );
            status_header( 500 );
            exit( 'Failed to verify transaction status' );
        }

        $this->update_order_status( $order, $transaction_status, $data, $type );

        // Acknowledge the webhook
        status_header( 200 );
        exit( 'Webhook processed' );
    }
    
    /**
     * Fetch the latest transaction status from the payment provider's API
     * 
     * @param string $reference Payment ID as stored on the order (never request-supplied)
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
        
        $api_url = $endpoints['api_endpoint'] . '/' . rawurlencode( $reference );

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
    }

    /**
     * Update order status based on payment status
     *
     * An order is only marked as paid through CMPay_Verify_Payment::verify_payment(), which
     * checks the stored payment ID, reference, amount and status against the CM API. If that
     * verification fails the order is NOT completed.
     * 
     * @param WC_Order $order Order object
     * @param string $status Payment status (as reported by the CM API for the stored payment)
     * @param array $data Webhook data (informational only, never trusted)
     * @param string $type Webhook type
     */
    public function update_order_status( $order, $status, $data, $type ) {
        $logger = wc_get_logger();
        $status = strtoupper( (string) $status );
        $logger->info( 'Processing payment status: ' . $status . ' for order ' . $order->get_id(), array('source' => 'cm-payments-for-woocommerce') );

        switch ( $status ) {
            case 'PAID':
            case 'SUCCESS':
            case 'COMPLETED':
                // Never touch an order that is already paid or finalised.
                if ( ! $order->has_status( array( 'pending', 'on-hold', 'failed', 'cancelled' ) ) ) {
                    $logger->info( 'Ignoring success status for order ' . $order->get_id() . ' in status ' . $order->get_status(), array('source' => 'cm-payments-for-woocommerce') );
                    break;
                }

                $payment_gateways = WC()->payment_gateways()->payment_gateways();
                $gateway = isset( $payment_gateways['cmpay_gateway'] ) ? $payment_gateways['cmpay_gateway'] : null;
                $payment_id = $order->get_transaction_id();

                // verify_payment() is the only place that completes the order.
                if ( $gateway && method_exists( $gateway, 'verify_payment' ) && $gateway->verify_payment( $payment_id, $order ) ) {
                    $logger->info( 'Payment ' . $payment_id . ' verified successfully', array( 'source' => 'cm-payments-for-woocommerce' ) );
                    /* translators: %s: payment type */
                    $order->add_order_note( sprintf( __( 'Payment verified via %s webhook.', 'cm-payments-for-woocommerce' ), $type ) );
                } else {
                    $logger->warning( 'Payment ' . $payment_id . ' verification failed; order not completed', array( 'source' => 'cm-payments-for-woocommerce' ) );
                    /* translators: %s: payment type */
                    $order->add_order_note( sprintf( __( 'Payment reported as successful but verification failed via %s webhook. The order was NOT marked as paid.', 'cm-payments-for-woocommerce' ), $type ) );
                    if ( $order->has_status( 'pending' ) ) {
                        $order->update_status( 'on-hold', __( 'Payment reported as successful but verification failed.', 'cm-payments-for-woocommerce' ) );
                    }
                }
                break;

            case 'FAILED':
            case 'CANCELLED':
            case 'EXPIRED':
                // Only orders still awaiting payment may be failed/cancelled.
                if ( ! $order->has_status( array( 'pending', 'on-hold' ) ) ) {
                    $logger->info( 'Ignoring ' . $status . ' status for order ' . $order->get_id() . ' in status ' . $order->get_status(), array('source' => 'cm-payments-for-woocommerce') );
                    break;
                }

                if ( 'FAILED' === $status ) {
                    $order->update_status( 'failed', __( 'Payment failed.', 'cm-payments-for-woocommerce' ) );
                } elseif ( 'CANCELLED' === $status ) {
                    $order->update_status( 'cancelled', __( 'Payment cancelled.', 'cm-payments-for-woocommerce' ) );
                } else {
                    $order->update_status( 'cancelled', __( 'Payment expired.', 'cm-payments-for-woocommerce' ) );
                }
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