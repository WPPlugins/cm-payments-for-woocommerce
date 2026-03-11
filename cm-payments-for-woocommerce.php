<?php
/**
 * Plugin Name:       CM Payments for WooCommerce
 * Plugin URI:        https://www.cm.com/payments/
 * Description:       Adds a CM payment gateway for WooCommerce checkouts (Classic & Blocks).
 * Version:           1.0.1
 * Author:            CM.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cm-payments-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * WC requires at least: 5.0
 * WC tested up to:   8.8
 * Requires Plugins: woocommerce
 */
defined( 'ABSPATH' ) || exit; // Exit if accessed directly

// Define plugin constants
define( 'CMPAY_GATEWAY_VERSION', '1.0.1' );
define( 'CMPAY_GATEWAY_PLUGIN_ID', 'cmpay_gateway' );
define( 'CMPAY_GATEWAY_MAIN_FILE', __FILE__ );
define( 'CMPAY_GATEWAY_PATH', plugin_dir_path( CMPAY_GATEWAY_MAIN_FILE ) );
define( 'CMPAY_GATEWAY_URL', plugin_dir_url( CMPAY_GATEWAY_MAIN_FILE ) );

/**
 * Check if WooCommerce is active. If not, display an admin notice and exit.
 */
function cmpay_gateway_check_woocommerce_active() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', 'cmpay_gateway_woocommerce_inactive_notice' );
        return false; // Indicate WooCommerce is not active
    }
    return true; // Indicate WooCommerce is active
}

/**
 * Display an admin notice if WooCommerce is not active.
 */
function cmpay_gateway_woocommerce_inactive_notice() {
    ?>
    <div class="notice notice-error is-dismissible">
        <p><?php esc_html_e( 'CM Payments Gateway requires WooCommerce to be installed and active.', 'cm-payments-for-woocommerce' ); ?></p>
    </div>
    <?php
}

/**
 * Initialize the gateway and Blocks integration after plugins are loaded.
 */
function cmpay_gateway_init() {
    // Check if WooCommerce is active before proceeding
    if ( ! cmpay_gateway_check_woocommerce_active() ) {
        return;
    }

    // --- 1. Classic Gateway Integration ---
    if ( class_exists( 'WC_Payment_Gateway' ) ) {
        require_once __DIR__ . '/includes/class-wc-gateway-cmpay.php';
        
        /**
         * Add the Gateway to WooCommerce.
         *
         * @param array $methods Existing payment methods.
         * @return array Modified payment methods.
         */
        function add_cmpay_gateway_class( $methods ) {
            $methods[] = 'WC_Gateway_CMPay';
            return $methods;
        }
        add_filter( 'woocommerce_payment_gateways', 'add_cmpay_gateway_class' );
    }

}
add_action( 'plugins_loaded', 'cmpay_gateway_init' );

/**
 * Enqueue frontend styles and scripts for the CM Payments gateway.
 */
function cmpay_gateway_enqueue_frontend_assets() {
    // Only enqueue on checkout page
    if (!is_checkout()) {
        return;
    }
    
    // Enqueue frontend stylesheet
    wp_register_style(
        'cmpay-gateway-frontend-styles',
        CMPAY_GATEWAY_URL . 'assets/css/frontend-styles.css',
        array(),
        CMPAY_GATEWAY_VERSION
    );
    wp_enqueue_style('cmpay-gateway-frontend-styles');
    
    // Add any custom inline CSS if needed
    $custom_css = '';
    if (!empty($custom_css)) {
        wp_add_inline_style('cmpay-gateway-frontend-styles', $custom_css);
    }
    
    // Enqueue frontend script if it exists
    $frontend_js_path = CMPAY_GATEWAY_PATH . 'assets/js/frontend.js';
    if (file_exists($frontend_js_path)) {
        $asset_file = CMPAY_GATEWAY_PATH . 'assets/js/frontend.asset.php';
        $asset_data = file_exists($asset_file) 
            ? require($asset_file)
            : array(
                'dependencies' => array('jquery'),
                'version' => CMPAY_GATEWAY_VERSION,
            );
            
        wp_register_script(
            'cmpay-gateway-frontend',
            CMPAY_GATEWAY_URL . 'assets/js/frontend.js',
            $asset_data['dependencies'],
            $asset_data['version'],
            true
        );
        
        // Pass any data to script if needed
        $script_data = array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            // Add other data as needed
        );
        wp_localize_script('cmpay-gateway-frontend', 'cmpay_gateway_frontend_data', $script_data);
        
        wp_enqueue_script('cmpay-gateway-frontend');
    }
}
add_action('wp_enqueue_scripts', 'cmpay_gateway_enqueue_frontend_assets');

/**
 * Enqueue admin styles and scripts for the CM Payments gateway.
 */
function cmpay_gateway_enqueue_admin_assets($hook) {
    // Only load on specific admin pages if needed
    if ('woocommerce_page_wc-settings' !== $hook && strpos($hook, 'woocommerce') === false) {
        return;
    }
    
    // Since we're just checking which admin page we're on and not processing
    // form submissions, we can add a nonce verification bypass comment
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (!isset($_GET['tab']) || !isset($_GET['section'])) {
        return;
    }
    
    // Properly sanitize and unslash the GET parameters
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $section = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : '';
    
    if ($tab !== 'checkout' || $section !== CMPAY_GATEWAY_PLUGIN_ID) {
        return;
    }
    
    // Admin settings specific styles
    wp_register_style(
        'cmpay-gateway-admin-settings',
        CMPAY_GATEWAY_URL . 'assets/css/admin-settings.css',
        array(),
        CMPAY_GATEWAY_VERSION
    );
    wp_enqueue_style('cmpay-gateway-admin-settings');
    
    // Enqueue admin script if it exists
    $admin_js_path = CMPAY_GATEWAY_PATH . 'assets/js/admin.js';
    if (file_exists($admin_js_path)) {
        wp_register_script(
            'cmpay-gateway-admin',
            CMPAY_GATEWAY_URL . 'assets/js/admin.js',
            array('jquery'),
            CMPAY_GATEWAY_VERSION,
            true
        );
        
        // Pass any data to script if needed
        $admin_data = array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cmpay_gateway_admin_nonce'),
            // Add other data as needed
        );
        wp_localize_script('cmpay-gateway-admin', 'cmpay_gateway_admin_data', $admin_data);
        
        wp_enqueue_script('cmpay-gateway-admin');
    }
    
    // Enqueue admin settings script
    wp_register_script(
        'cmpay-gateway-admin-settings',
        CMPAY_GATEWAY_URL . 'assets/js/admin-settings.js',
        array('jquery', 'jquery-tiptip'),
        CMPAY_GATEWAY_VERSION,
        true
    );
    
    wp_enqueue_script('cmpay-gateway-admin-settings');
}
add_action('admin_enqueue_scripts', 'cmpay_gateway_enqueue_admin_assets');

/**
 * Enqueue blocks integration script
 */
function cmpay_gateway_enqueue_blocks_script() {
    // Only enqueue on checkout page
    if (!is_checkout()) {
        return;
    }
    
    // Check if WooCommerce Blocks is active
    if (!class_exists('Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry')) {
        return;
    }
    
    $script_path = CMPAY_GATEWAY_URL . 'assets/js/blocks-integration.js';
    $script_asset_path = CMPAY_GATEWAY_PATH . 'assets/js/blocks-integration.asset.php';
    
    $script_asset = file_exists($script_asset_path)
        ? require($script_asset_path)
        : array(
            'dependencies' => array('wc-blocks-registry', 'wp-element', 'wp-components', 'wc-settings'),
            'version' => CMPAY_GATEWAY_VERSION,
        );
    
    wp_register_script(
        'cmpay-gateway-blocks',
        $script_path,
        $script_asset['dependencies'],
        $script_asset['version'],
        true
    );
    
    // Add defer attribute to script tag
    add_filter('script_loader_tag', 'cmpay_add_defer_attribute', 10, 2);
    
    // Add payment gateway data for the JS script
    $gateway_settings = get_option('woocommerce_' . CMPAY_GATEWAY_PLUGIN_ID . '_settings', array());
    wp_localize_script(
        'cmpay-gateway-blocks',
        'cmpay_gateway_data',
        array(
            'title' => !empty($gateway_settings['title']) ? $gateway_settings['title'] : __('CM Payments', 'cm-payments-for-woocommerce'),
            'description' => !empty($gateway_settings['description']) ? $gateway_settings['description'] : __('Pay via cmpay.', 'cm-payments-for-woocommerce'),
            'supports' => array('products'),
        )
    );
    
    wp_enqueue_script('cmpay-gateway-blocks');
}
add_action('wp_enqueue_scripts', 'cmpay_gateway_enqueue_blocks_script');

/**
 * Add settings link on plugin page.
 *
 * @param array $links Existing links.
 * @return array Modified links.
 */
function cmpay_gateway_plugin_settings_link( $links ) {
    $settings_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . CMPAY_GATEWAY_PLUGIN_ID );
    $settings_link = '<a href="' . esc_url( $settings_url ) . '">' . __( 'Settings', 'cm-payments-for-woocommerce' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( CMPAY_GATEWAY_MAIN_FILE ), 'cmpay_gateway_plugin_settings_link' );

/**
 * Runs on plugin activation.
 */
function cmpay_gateway_activate() {
    // Check if WooCommerce is active first
    if ( ! cmpay_gateway_check_woocommerce_active() ) {
        // Deactivate the plugin if WooCommerce is not active
        deactivate_plugins( plugin_basename( CMPAY_GATEWAY_MAIN_FILE ) );
        wp_die(
            esc_html__( 'CM Payments Gateway requires WooCommerce to be installed and active. The plugin has been deactivated.', 'cm-payments-for-woocommerce' ),
            esc_html__( 'Plugin Activation Error', 'cm-payments-for-woocommerce' ),
            array( 'back_link' => true )
        );
    }
    
    // Set default options if they don't exist
    $options = get_option( 'woocommerce_' . CMPAY_GATEWAY_PLUGIN_ID . '_settings', null );
    if ( is_null( $options ) ) {
        $default_options = array(
            'enabled'     => 'yes',
            'title'       => __( 'CM Payments', 'cm-payments-for-woocommerce' ),
            'description' => __( 'Pay via CM Payments', 'cm-payments-for-woocommerce' ),
        );
        update_option( 'woocommerce_' . CMPAY_GATEWAY_PLUGIN_ID . '_settings', $default_options );
    }
    
    // Create necessary directories if they don't exist
    $assets_dir = CMPAY_GATEWAY_PATH . 'assets';
    $js_dir = $assets_dir . '/js';
    $css_dir = $assets_dir . '/css';
    
    if (!file_exists($assets_dir)) {
        wp_mkdir_p($assets_dir);
    }
    
    if (!file_exists($js_dir)) {
        wp_mkdir_p($js_dir);
    }
    
    if (!file_exists($css_dir)) {
        wp_mkdir_p($css_dir);
    }
}
register_activation_hook( CMPAY_GATEWAY_MAIN_FILE, 'cmpay_gateway_activate' );


/**
 * Runs on plugin deactivation.
 */
function cmpay_gateway_deactivate() {
    // Optional: Add any cleanup logic here, like removing scheduled actions.
}
register_deactivation_hook( CMPAY_GATEWAY_MAIN_FILE, 'cmpay_gateway_deactivate' );

/**
 * Declare compatibility with WooCommerce features.
 */
function cmpay_gateway_declare_compatibilities() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CMPAY_GATEWAY_MAIN_FILE, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CMPAY_GATEWAY_MAIN_FILE, true );
    }
}
add_action( 'before_woocommerce_init', 'cmpay_gateway_declare_compatibilities' );

/**
 * Get WooCommerce Blocks version for debugging
 */
function cmpay_gateway_get_wc_blocks_version() {
    if (class_exists('\Automattic\WooCommerce\Blocks\Package')) {
        return \Automattic\WooCommerce\Blocks\Package::get_version();
    }
    return '0.0.0';
}

// Register the Blocks integration
function cmpay_gateway_register_blocks_integration() {
    if (!class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
        return;
    }
    
    require_once CMPAY_GATEWAY_PATH . 'includes/class-wc-gateway-cmpay-blocks-integration.php';
    add_action(
        'woocommerce_blocks_payment_method_type_registration',
        function($registry) {
            $registry->register(new CMPayGateway\BlocksIntegration());
        }
    );
}
add_action('init', 'cmpay_gateway_register_blocks_integration');

/**
 * Adds defer attribute to specified scripts
 *
 * @param string $tag    The script tag.
 * @param string $handle The script handle.
 * @return string Modified script tag.
 */
function cmpay_add_defer_attribute($tag, $handle) {
    // Add defer to our blocks script
    if ('cmpay-gateway-blocks' === $handle) {
        return str_replace(' src', ' defer src', $tag);
    }
    return $tag;
}
?>