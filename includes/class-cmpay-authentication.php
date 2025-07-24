<?php
/**
 * CMPay Authentication Handler
 * 
 * Handles OAuth2 token management and authentication
 */
defined( 'ABSPATH' ) || exit;

class CMPay_Authentication {
    
    private $client_id;
    private $client_secret;
    private $auth_url;
    private $access_token;
    private $token_expiry_time;
    
    public function __construct( $client_id, $client_secret, $auth_url ) {
        $this->client_id = $client_id;
        $this->client_secret = $client_secret;
        $this->auth_url = $auth_url;
        
        // Initialize token from options
        $this->access_token = get_option( 'cmpay_access_token', '' );
        $this->token_expiry_time = get_option( 'cmpay_token_expiry_time', 0 );
    }
    
    /**
     * Get valid access token
     * 
     * @return string|false Access token or false on failure
     */
    public function get_access_token() {
        // Check if the token is still valid
        if ( ! empty( $this->access_token ) && time() < $this->token_expiry_time ) {
            return $this->access_token;
        }

        // Request a new token
        return $this->request_new_token();
    }
    
    /**
     * Request a new access token
     * 
     * @return string|false Access token or false on failure
     */
    private function request_new_token() {
        $response = wp_remote_post( $this->auth_url, array(
            'method'      => 'POST',
            'timeout'     => 45,
            'headers'     => array(
                'Content-Type' => 'application/x-www-form-urlencoded',
            ),
            'body'        => array(
                'grant_type'    => 'client_credentials',
                'client_id'     => $this->client_id,
                'client_secret' => $this->client_secret,
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            wc_add_notice( __( 'Payment error: Unable to retrieve access token.', 'cm-payments-for-woocommerce' ), 'error' );
            return false;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( isset( $body['access_token'] ) && isset( $body['expires_in'] ) ) {
            $this->access_token = $body['access_token'];
            $this->token_expiry_time = time() + $body['expires_in'];

            // Save the token and expiry time in the database
            update_option( 'cmpay_access_token', $this->access_token );
            update_option( 'cmpay_token_expiry_time', $this->token_expiry_time );

            return $this->access_token;
        } else {
            wc_add_notice( __( 'Payment error: Invalid token response.', 'cm-payments-for-woocommerce' ), 'error' );
            return false;
        }
    }
}
