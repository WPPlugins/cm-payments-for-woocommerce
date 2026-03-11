<?php
/**
 * CMPay Payment Verification
 * 
 * Verifies payment status from CMPay API
 */
defined( 'ABSPATH' ) || exit;

class CMPay_Verify_Payment {
    
    /**
     * API instance
     *
     * @var CMPay_API
     */
    private $api;
    
    /**
     * API endpoint for payment verification
     *
     * @var string
     */
    private $api_endpoint;
    
    /**
     * Logger instance
     *
     * @var WC_Logger
     */
    private $logger;
    
    /**
     * Constructor
     *
     * @param CMPay_API $api API instance
     * @param string $api_endpoint Base API endpoint
     */
    public function __construct( $api, $api_endpoint ) {
        $this->api = $api;
        $this->api_endpoint = $api_endpoint;
        $this->logger = wc_get_logger();
    }
    
    /**
     * Verify payment status
     *
     * @param string $payment_id Payment ID to verify
     * @param WC_Order $order Associated order
     * @return bool True if payment verification was successful
     */
    public function verify_payment( $payment_id, $order ) {
        $this->logger->info( 'Verifying payment: ' . $payment_id, array( 'source' => 'cm-payments-for-woocommerce' ) );
        
        if ( empty( $payment_id ) ) {
            $this->logger->error( 'Payment verification failed: Empty payment ID', array( 'source' => 'cm-payments-for-woocommerce' ) );
            return false;
        }        // Build the API endpoint for checking the specific payment - remove '/payments/' segment
        $verification_endpoint = $this->api_endpoint . '/' . $payment_id;

        // Log the API endpoint being called
        $this->logger->info( 'API Route: ' . $verification_endpoint, array( 'source' => 'cm-payments-for-woocommerce' ) );
        $this->logger->info( 'API Method: GET (no payload)', array( 'source' => 'cm-payments-for-woocommerce' ) );
        
        // Make the API request - ensure we explicitly pass an empty array for GET params
        $response = $this->api->make_request( $verification_endpoint, array(), 'GET' );
        
        // Process the response
        $result = $this->api->process_response( $response );
          if ( ! $result['success'] ) {
            $this->logger->error( 'Payment verification failed: ' . $result['error'], array( 'source' => 'cm-payments-for-woocommerce' ) );
            $this->logger->info( 'Attempted API URL: ' . $verification_endpoint, array( 'source' => 'cm-payments-for-woocommerce' ) );
            $this->logger->info( 'Reference used: ' . $order->get_id(), array( 'source' => 'cm-payments-for-woocommerce' ) );
            return false;
        }
        
        // Log the successful API response
        $this->logger->info( 
            'Payment verification response: ' . wp_json_encode( $result['data'] ), 
            array( 'source' => 'cm-payments-for-woocommerce' ) 
        );
        
        // Check if we have a successful HTTP status code (200)
        if ( $result['response_code'] === 200 ) {
            // Verify the payment data
            $payment_data = $result['data'];
            
            // Validate payment amount matches order amount
            if ( ! $this->validate_payment_amount( $payment_data, $order ) ) {
                $this->logger->error( 
                    'Payment amount validation failed for order ' . $order->get_id(), 
                    array( 'source' => 'cm-payments-for-woocommerce' ) 
                );
                return false;
            }
            
            // Check if the payment status is SUCCESS
            if ( isset( $payment_data['status'] ) && $payment_data['status'] === 'SUCCESS' ) {
                // Update order status to processing after successful verification
                $this->update_order_status( $order, $payment_data );
                return true;
            } else {
                $this->logger->info( 
                    'Payment not successful. Status: ' . ( isset( $payment_data['status'] ) ? $payment_data['status'] : 'unknown' ), 
                    array( 'source' => 'cm-payments-for-woocommerce' ) 
                );
            }
        }
        
        return false;
    }
    
    /**
     * Validate payment amount against order amount
     *
     * @param array $payment_data Payment data from API
     * @param WC_Order $order Order object
     * @return bool True if amounts match
     */
    private function validate_payment_amount( $payment_data, $order ) {
        if ( ! isset( $payment_data['amount'] ) ) {
            return false;
        }
        
        // Get the payment amount from API (already in cents)
        $payment_amount = (int) $payment_data['amount'];
        
        // Convert order amount to cents
        $order_amount = (int) ( $order->get_total() * 100 );
        
        // Log both amounts for debugging
        $this->logger->info( 'Payment amount validation: API amount = ' . $payment_amount . ', Order amount = ' . $order_amount, array( 'source' => 'cm-payments-for-woocommerce' ) );
        
        // Allow a small difference (1 cent) to account for rounding issues
        $difference = abs($payment_amount - $order_amount);
        if ($difference <= 1) {
            return true;
        }
        
        return $payment_amount === $order_amount;
    }
    
    /**
     * Update order status based on payment verification
     *
     * @param WC_Order $order Order object
     * @param array $payment_data Payment data from API
     */
    private function update_order_status( $order, $payment_data ) {
        $this->logger->info( 'Updating order ' . $order->get_id() . ' status to completed', array( 'source' => 'cm-payments-for-woocommerce' ) );
        
        // Only update if the order is not already completed
        if ( ! $order->has_status( 'completed' ) ) {
            // Add payment ID as transaction ID
            if ( isset( $payment_data['id'] ) ) {
                $order->set_transaction_id( $payment_data['id'] );
            }
            
            // Add note with payment details
            // translators: %s: payment ID
            $note = sprintf( 
                /* translators: %s: payment ID */
                __( 'Payment verified and completed via CMPay. Payment ID: %s', 'cm-payments-for-woocommerce' ),
                isset( $payment_data['id'] ) ? $payment_data['id'] : 'unknown'
            );
            
            $order->add_order_note( $note );
            $order->payment_complete(); // This sets the order to processing status
            $order->save();
        }
    }
}
