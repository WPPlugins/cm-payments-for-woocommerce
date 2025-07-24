/**
 * CM Payments Gateway Admin JavaScript
 */
(function($) {
    'use strict';
    
    // CM Payments gateway admin handler
    const CMPayAdmin = {
        /**
         * Initialize the scripts
         */
        init: function() {
            $(document).ready(this.onDocumentReady);
            
            // Add event listeners
            $('#woocommerce_cmpay_gateway_test_mode').on('change', this.toggleTestModeFields);
            $('#woocommerce_cmpay_gateway_debug').on('change', this.toggleDebugFields);
            $('.cmpay-api-test-connection').on('click', this.testApiConnection);
        },
        
        /**
         * On document ready
         */
        onDocumentReady: function() {
            CMPayAdmin.toggleTestModeFields();
            CMPayAdmin.toggleDebugFields();
        },
        
        /**
         * Toggle test mode fields visibility based on checkbox state
         */
        toggleTestModeFields: function() {
            const isTestMode = $('#woocommerce_cmpay_gateway_test_mode').is(':checked');
            const testFields = $('.cmpay-test-field').closest('tr');
            const liveFields = $('.cmpay-live-field').closest('tr');
            
            if (isTestMode) {
                testFields.show();
                liveFields.hide();
            } else {
                testFields.hide();
                liveFields.show();
            }
        },
        
        /**
         * Toggle debug fields visibility based on checkbox state
         */
        toggleDebugFields: function() {
            const isDebugEnabled = $('#woocommerce_cmpay_gateway_debug').is(':checked');
            const debugFields = $('.cmpay-debug-field').closest('tr');
            
            if (isDebugEnabled) {
                debugFields.show();
            } else {
                debugFields.hide();
            }
        },
        
        /**
         * Test API connection
         * @param {Event} e - Click event
         */
        testApiConnection: function(e) {
            e.preventDefault();
            
            const $button = $(this);
            const originalText = $button.text();
            
            $button.text('Testing...').prop('disabled', true);
            
            // Get API credentials based on test mode
            const isTestMode = $('#woocommerce_cmpay_gateway_test_mode').is(':checked');
            const apiKey = isTestMode 
                ? $('#woocommerce_cmpay_gateway_test_api_key').val() 
                : $('#woocommerce_cmpay_gateway_live_api_key').val();
                
            // Send AJAX request to test connection
            $.ajax({
                url: cmpay_gateway_admin_data.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'cmpay_test_api_connection',
                    api_key: apiKey,
                    test_mode: isTestMode ? 1 : 0,
                    security: cmpay_gateway_admin_data.nonce
                },
                success: function(response) {
                    if (response.success) {
                        alert('Connection successful! API is properly configured.');
                    } else {
                        alert('Connection failed: ' + response.data.message);
                    }
                },
                error: function() {
                    alert('Connection test failed. Please check your server logs.');
                },
                complete: function() {
                    $button.text(originalText).prop('disabled', false);
                }
            });
        }
    };
    
    // Initialize
    CMPayAdmin.init();
    
})(jQuery);
