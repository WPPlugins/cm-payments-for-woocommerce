<?php
/**
 * CMPay API Handler
 * 
 * Handles all API communication with CM Payments
 */
defined( 'ABSPATH' ) || exit;

class CMPay_API {
    
    private $api_endpoint;
    private $authentication;
    
    public function __construct( $api_endpoint, CMPay_Authentication $authentication ) {
        $this->api_endpoint = $api_endpoint;
        $this->authentication = $authentication;
    }
    
    /**
     * Test API connection
     * 
     * @return array|bool Connection result (true on success, error array on failure)
     */
    public function test_connection() {
        // Build the request URL for testing
        $url = $this->api_endpoint . '/ping';
        
        $args = array(
            'method'  => 'GET',
            'headers' => $this->authentication->get_auth_headers(),
            'timeout' => 30,
        );
        
        $response = wp_remote_request( $url, $args );
        
        // Check for WP_Error
        if ( is_wp_error( $response ) ) {
            return array(
                'success' => false,
                'message' => $response->get_error_message(),
            );
        }
        
        // Check response code
        $status_code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $body_decoded = json_decode( $body, true );
        
        if ( 200 === $status_code ) {
            return true;
        } else {
            $error_message = isset( $body_decoded['message'] ) ? $body_decoded['message'] : 'Unknown error occurred.';
            return array(
                'success' => false,
                'message' => $error_message,
                'code'    => $status_code
            );
        }
    }
    
    /**
     * Create a payment transaction
     * 
     * @param array $data Payment data
     * @return array|WP_Error Response or error
     */
    public function create_payment( $data ) {
        $access_token = $this->authentication->get_access_token();
        
        if ( ! $access_token ) {
            return new WP_Error( 'auth_failed', 'Unable to retrieve access token' );
        }
        
        $args = array(
            'method'  => 'POST',
            'timeout' => 45,
            'headers' => array(
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $access_token,
            ),
            'body'    => json_encode( $data ),
        );
        
        return wp_remote_post( $this->api_endpoint, $args );
    }
    
    /**
     * Make a generic API request
     * 
     * @param string $endpoint API endpoint
     * @param array $data Request data
     * @param string $method HTTP method
     * @return array|WP_Error Response or error
     */
    public function make_request( $endpoint, $data = array(), $method = 'POST' ) {
        $access_token = $this->authentication->get_access_token();
        
        if ( ! $access_token ) {
            return new WP_Error( 'auth_failed', 'Unable to retrieve access token' );
        }
        
        $args = array(
            'method'  => $method,
            'timeout' => 45,
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
            ),
        );
        
        $url = $endpoint;
        
        // For GET requests, add data as URL parameters
        if ( $method === 'GET' && ! empty( $data ) ) {
            $url = add_query_arg( $data, $endpoint );
            // Log the constructed URL for debugging
            $logger = wc_get_logger();
            $logger->info( 'GET URL with params: ' . $url, array( 'source' => 'cm-payments-for-woocommerce' ) );
        } 
        // For other methods, add JSON body
        else if ( ! empty( $data ) ) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = json_encode( $data );
        }
        
        return wp_remote_request( $url, $args );
    }
    
    /**
     * Process API response
     * 
     * @param array|WP_Error $response API response
     * @return array Processed response with success status and data
     */
    public function process_response( $response ) {
        $logger = wc_get_logger();
        
        if ( is_wp_error( $response ) ) {
            $error_message = $response->get_error_message();
            $logger->error( 'API Error: ' . $error_message, array( 'source' => 'cm-payments-for-woocommerce' ) );
            return array(
                'success' => false,
                'error' => $error_message,
                'data' => null
            );
        }
        
        $response_code = wp_remote_retrieve_response_code( $response );
        $response_message = wp_remote_retrieve_response_message( $response );
        $body_raw = wp_remote_retrieve_body( $response );
        $body = json_decode( $body_raw, true );
        
        // Log response details for debugging
        $logger->info( 'API Response Code: ' . $response_code, array( 'source' => 'cm-payments-for-woocommerce' ) );
        $logger->info( 'API Response Message: ' . $response_message, array( 'source' => 'cm-payments-for-woocommerce' ) );
        
        if ( $response_code < 200 || $response_code >= 300 ) {
            $error_message = isset( $body['message'] ) ? $body['message'] : 'Unknown error occurred';
            
            // Enhanced error logging with more details
            $logger->error( 'API Error (' . $response_code . '): ' . $error_message, array( 'source' => 'cm-payments-for-woocommerce' ) );
            if ( !empty( $body ) ) {
                $logger->error( 'API Error Response Body: ' . wp_json_encode( $body ), array( 'source' => 'cm-payments-for-woocommerce' ) );
            } else {
                $logger->error( 'API Error Raw Response: ' . $body_raw, array( 'source' => 'cm-payments-for-woocommerce' ) );
            }
            
            return array(
                'success' => false,
                'error' => $error_message,
                'response_code' => $response_code,
                'data' => $body
            );
        }
        
        return array(
            'success' => true,
            'error' => null,
            'response_code' => $response_code,
            'data' => $body
        );
    }
}
