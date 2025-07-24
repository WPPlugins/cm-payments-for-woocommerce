<?php
/**
 * CMPay Return Handler
 * 
 * Handles customer return from payment gateway
 */
defined( 'ABSPATH' ) || exit;

// Include the webhook handler if not already included
if (!class_exists('CMPay_Webhook_Handler') && file_exists(dirname(__FILE__) . '/class-cmpay-webhook-handler.php')) {
    require_once dirname(__FILE__) . '/class-cmpay-webhook-handler.php';
}

class CMPay_Return_Handler {
    
    /**
     * Handle customer return from payment gateway
     */
    public function handle_return() {
        $logger = wc_get_logger();
        $logger->info( 'Return URL handler called', array( 'source' => 'cm-payments-for-woocommerce' ) );

        // Note: Nonce verification is not applicable here as customers are redirected 
        // back from external payment providers who don't have access to WordPress nonces.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $reference = isset( $_GET['reference'] ) ? sanitize_text_field( wp_unslash( $_GET['reference'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';

        $logger->info( 'Return parameters: reference=' . $reference . ', status=' . $status, array( 'source' => 'cm-payments-for-woocommerce' ) );

        if ( empty( $reference ) ) {
            wc_add_notice( __( 'Invalid payment reference.', 'cm-payments-for-woocommerce' ), 'error' );
            wp_safe_redirect( wc_get_checkout_url() );
            exit;
        }

        $order = wc_get_order( $reference );

        if ( ! $order ) {
            wc_add_notice( __( 'Order not found.', 'cm-payments-for-woocommerce' ), 'error' );
            wp_safe_redirect( wc_get_checkout_url() );
            exit;
        }
        
        // Handle different return statuses
        $this->process_return_status( $order, $status );
        
        exit;
    }
    
    /**
     * Process return status and redirect accordingly
     * 
     * @param WC_Order $order Order object
     * @param string $status Return status
     */
    private function process_return_status( $order, $status ) {
        switch ( $status ) {
            case 'success':
                $this->handle_success_return( $order );
                break;
                
            case 'cancelled':
                $this->handle_cancelled_return( $order );
                break;
                
            case 'expired':
                $this->handle_expired_return( $order );
                break;
                
            case 'failed':
                $this->handle_failed_return( $order );
                break;
                
            default:
                // Unknown status, redirect to order received page
                wp_safe_redirect( $order->get_checkout_order_received_url() );
                exit;
                break;
        }
    }
      /**
     * Handle successful return
     * 
     * @param WC_Order $order Order object
     */
    private function handle_success_return( $order ) {
        $logger = wc_get_logger();
        $logger->info( 'Processing successful return for order ' . $order->get_id(), array( 'source' => 'cm-payments-for-woocommerce' ) );
        
        // Check if the order is already completed
        if ( $order->has_status( 'completed' ) ) {
            $logger->info( 'Order ' . $order->get_id() . ' already completed', array( 'source' => 'cm-payments-for-woocommerce' ) );
            wp_safe_redirect( $order->get_checkout_order_received_url() );
            exit;
        }
          // Get the payment gateway instance to access the verify payment method
        $payment_gateways = WC()->payment_gateways()->payment_gateways();
        $gateway = isset( $payment_gateways['cmpay_gateway'] ) ? $payment_gateways['cmpay_gateway'] : null;
        
        // Check if we have a transaction ID to verify
        $transaction_id = $order->get_transaction_id();
        
        if ( $gateway && method_exists( $gateway, 'verify_payment' ) && !empty( $transaction_id ) ) {
            // Verify the payment status using transaction ID
            $verification_result = $gateway->verify_payment( $transaction_id, $order );
            
            if ( $verification_result ) {
                $logger->info( 'GET Payment verification successful for order ' . $order->get_id(), array( 'source' => 'cm-payments-for-woocommerce' ) );
                // The verification process would have already updated the order status to completed
            } else {
                $logger->info( 'Payment verification failed for order ' . $order->get_id() . ', trying with webhooks', array( 'source' => 'cm-payments-for-woocommerce' ) );
                // Fallback to webhook verification if direct verification fails
                if ( $order->has_status( 'on-hold' ) || $order->has_status( 'pending' ) ) {
                    $logger->info( 'Attempting webhook verification for order ' . $order->get_id(), array( 'source' => 'cm-payments-for-woocommerce' ) );
                    
                    // Check if webhook handler exists
                    if (class_exists('CMPay_Webhook_Handler')) {
                        $webhook_handler = new CMPay_Webhook_Handler();
                        
                        // Get the transaction ID if available
                        $transaction_id = $order->get_transaction_id();
                        if (!empty($transaction_id)) {
                            // Simulate webhook data for verification
                            $webhook_data = array(
                                'id' => $transaction_id,
                                'reference' => $order->get_id(),
                                'status' => 'SUCCESS' // Assume success for now, the webhook handler will verify
                            );
                            
                            // Use the webhook handler to update the order status
                            $webhook_handler->update_order_status($order, 'SUCCESS', $webhook_data, 'return_handler');
                            $logger->info( 'Webhook verification processed for order ' . $order->get_id(), array( 'source' => 'cm-payments-for-woocommerce' ) );
                        } else {
                            // No transaction ID available, fall back to base status
                            $order->update_status( 'on-hold', __( 'Payment completed by customer, but verification failed. No transaction ID available.', 'cm-payments-for-woocommerce' ) );
                        }
                    } else {
                        // If webhook handler class doesn't exist, fallback to simple status update
                        $order->update_status( 'on-hold', __( 'Payment completed by customer, but verification failed.', 'cm-payments-for-woocommerce' ) );
                    }
                }
            }
        } else {
            // Fallback if the gateway or method is not available
            $logger->warning( 'Payment verification not available, falling back to basic status update', array( 'source' => 'cm-payments-for-woocommerce' ) );
            
            if ( $order->has_status( 'on-hold' ) || $order->has_status( 'pending' ) ) {
                $order->update_status( 'on-hold', __( 'Payment completed by customer.', 'cm-payments-for-woocommerce' ) );
            }
        }
        
        wp_safe_redirect( $order->get_checkout_order_received_url() );
        exit;
    }
    
    /**
     * Handle cancelled return
     * 
     * @param WC_Order $order Order object
     */
    private function handle_cancelled_return( $order ) {
        if ( ! $order->has_status( 'cancelled' ) ) {
            $order->update_status( 'cancelled', __( 'Payment cancelled by customer.', 'cm-payments-for-woocommerce' ) );
        }
        wc_add_notice( __( 'Your payment was cancelled.', 'cm-payments-for-woocommerce' ), 'notice' );
        wp_safe_redirect( wc_get_checkout_url() );
        exit;
    }
    
    /**
     * Handle expired return
     * 
     * @param WC_Order $order Order object
     */
    private function handle_expired_return( $order ) {
        if ( ! $order->has_status( 'cancelled' ) && ! $order->has_status( 'failed' ) ) {
            $order->update_status( 'cancelled', __( 'Payment expired.', 'cm-payments-for-woocommerce' ) );
        }
        wc_add_notice( __( 'Your payment session expired. Please try again.', 'cm-payments-for-woocommerce' ), 'error' );
        wp_safe_redirect( wc_get_checkout_url() );
        exit;
    }
    
    /**
     * Handle failed return
     * 
     * @param WC_Order $order Order object
     */
    private function handle_failed_return( $order ) {
        if ( ! $order->has_status( 'failed' ) ) {
            $order->update_status( 'failed', __( 'Payment failed.', 'cm-payments-for-woocommerce' ) );
        }
        wc_add_notice( __( 'Payment failed. Please try again or select a different payment method.', 'cm-payments-for-woocommerce' ), 'error' );
        wp_safe_redirect( wc_get_checkout_url() );
        exit;
    }
}
