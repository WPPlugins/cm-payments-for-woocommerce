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

        if ( ! $order || 'cmpay_gateway' !== $order->get_payment_method() ) {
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
            case 'expired':
            case 'failed':
                // These outcomes change the order, so they are only honoured for the customer who
                // placed it (order key) and only while the order is still awaiting payment.
                if ( ! $this->is_authorized_unpaid_return( $order ) ) {
                    $this->redirect_to_order_page( $order );
                    exit;
                }
                $method = 'handle_' . $status . '_return';
                $this->$method( $order );
                break;
                
            default:
                // Unknown status, redirect to order received page
                $this->redirect_to_order_page( $order );
                exit;
                break;
        }
    }
      /**
     * Check that a cancel/expire/fail return comes from the order's customer and the order is unpaid
     *
     * @param WC_Order $order Order object
     * @return bool
     */
    private function is_authorized_unpaid_return( $order ) {
        if ( ! $this->caller_owns_order( $order ) ) {
            wc_get_logger()->warning( 'Return rejected: missing or invalid order key for order ' . $order->get_id(), array( 'source' => 'cm-payments-for-woocommerce' ) );
            return false;
        }

        if ( ! $order->has_status( array( 'pending', 'on-hold' ) ) ) {
            wc_get_logger()->info( 'Return ignored: order ' . $order->get_id() . ' is in status ' . $order->get_status(), array( 'source' => 'cm-payments-for-woocommerce' ) );
            return false;
        }

        return true;
    }

    /**
     * Whether the caller proved they own the order: a valid order key, or the logged-in customer
     *
     * @param WC_Order $order Order object
     * @return bool
     */
    private function caller_owns_order( $order ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

        if ( '' !== $key && $order->key_is_valid( $key ) ) {
            return true;
        }

        $user_id = get_current_user_id();

        return $user_id > 0 && (int) $order->get_customer_id() === $user_id;
    }

    /**
     * Redirect to the order-received page, but only for the order's owner
     *
     * get_checkout_order_received_url() embeds the order key, which is the bearer secret for the
     * thank-you page. Redirecting anyone who merely knows an (sequential) order ID would hand that
     * key to an attacker, so everyone else is sent to the checkout instead.
     *
     * @param WC_Order $order Order object
     */
    private function redirect_to_order_page( $order ) {
        if ( $this->caller_owns_order( $order ) ) {
            wp_safe_redirect( $order->get_checkout_order_received_url() );
        } else {
            wp_safe_redirect( wc_get_checkout_url() );
        }
        exit;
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
            $this->redirect_to_order_page( $order );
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
                // verify_payment() has already marked the order as paid.
            } else {
                // The customer-supplied "status=success" is never trusted. Verification against the CM API
                // failed or the payment is not final yet, so do NOT complete the order here; the webhook
                // (or the admin "Verify CMPay Payment" action) will complete it once CM confirms payment.
                $logger->info( 'Payment verification failed for order ' . $order->get_id() . '; awaiting webhook confirmation', array( 'source' => 'cm-payments-for-woocommerce' ) );
                if ( $order->has_status( 'pending' ) ) {
                    $order->update_status( 'on-hold', __( 'Customer returned from CM Payments; awaiting payment confirmation.', 'cm-payments-for-woocommerce' ) );
                }
            }
        } else {
            // Fallback if the gateway or method is not available
            $logger->warning( 'Payment verification not available, falling back to basic status update', array( 'source' => 'cm-payments-for-woocommerce' ) );
            
            if ( $order->has_status( 'pending' ) ) {
                $order->update_status( 'on-hold', __( 'Customer returned from CM Payments; awaiting payment confirmation.', 'cm-payments-for-woocommerce' ) );
            }
        }
        
        $this->redirect_to_order_page( $order );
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
