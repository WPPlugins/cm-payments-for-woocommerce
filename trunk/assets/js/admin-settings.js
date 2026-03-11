/**
 * CM Payments Gateway Admin Settings JavaScript
 */
(function($) {
    'use strict';
    
    $(document).ready(function() {
        // Add extra spacing between input fields and tooltips
        $('.form-table td').each(function() {
            var $input = $(this).find('input[type="text"], input[type="password"]');
            var $tooltip = $(this).find('.woocommerce-help-tip');
            
            if ($input.length && $tooltip.length) {
                // Add a spacer element
                $('<span class="tooltip-spacer" style="display:inline-block; width:20px;"></span>').insertAfter($input);
            }
        });
        
        // Reinitialize tooltips
        if (typeof $.fn.tipTip === 'function') {
            $('.woocommerce-help-tip').tipTip({
                'attribute': 'data-tip',
                'fadeIn': 50,
                'fadeOut': 50,
                'delay': 200
            });
        }
        
        // Toggle sections when using the advanced section
        $('.cmpay-section-title').on('click', function() {
            $(this).next('.cmpay-section-content').slideToggle();
            $(this).toggleClass('cmpay-section-open');
        });
        
        // Initial state: hide advanced sections
        $('.cmpay-section-content').hide();
    });
    
})(jQuery);
