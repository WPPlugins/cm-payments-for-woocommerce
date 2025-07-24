/**
 * External dependencies
 */
const { registerPaymentMethod } = window.wc.wcBlocksRegistry;
const { createElement, Fragment } = window.wp.element;

/**
 * CM Payments Content Component
 */
const CMPaymentsContent = () => {
    return createElement(
        Fragment,
        null,
        createElement(
            'div',
            { 
                className: 'cm-payments-content-container', 
                style: { margin: '20px 0' } 
            }
            // Empty content - removing "Select here" text
        )
    );
};

// Get the plugin URL from a global variable if available
// This assumes you've localized your script with this data
const pluginUrl = window.cmpay_gateway_data?.pluginUrl || '';

/**
 * Register the payment method with a label and content
 */
const paymentMethodConfig = {
    name: "cmpay_gateway",
    label: createElement(
        'div',
        {
            style: {
                display: 'flex',
                alignItems: 'center',
            }
        },
        // Payment method name
        createElement(
            'span',
            {
                style: {
                    marginRight: '8px'
                }
            },
            'Pay with CM Payments'
        ),
        // CM logo right next to the text using absolute path
        createElement(
            'img',
            {
                // Try multiple path options to ensure it works
                src: pluginUrl ? 
                    `${pluginUrl}/assets/images/cmcomlogo.png` : 
                    '/wp-content/plugins/cm-payments-for-woocommerce/assets/images/cmcomlogo.png',
                alt: 'CM Payments',
                style: {
                    height: '24px',
                    width: 'auto'
                }
            }
        )
    ),
    content: createElement(CMPaymentsContent),
    edit: createElement(CMPaymentsContent),
    canMakePayment: () => true,
    ariaLabel: 'Pay with CM Payments',
    supports: {
        features: ['products'],
    },
    paymentMethodId: 'cmpay_gateway',
    
    // Add these important callbacks
    billing_data_callback: (billingData) => {
        // Return true to indicate we have all the data we need
        return true;
    },
    
    // This is crucial for the payment method to work when it's the only option
    onSubmit: (data, event) => {
        // This function is called when the customer clicks "Place Order"
        // Return a promise that resolves when payment processing is complete
        return new Promise((resolve, reject) => {
            // In a real implementation, you might do some validation here
            // For now, just resolve immediately to indicate success
            resolve();
        });
    },
    
    // This helps ensure the payment method is ready when selected
    isActive: () => {
        return true;
    }
};

registerPaymentMethod(paymentMethodConfig);