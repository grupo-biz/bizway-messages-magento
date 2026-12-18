/**
 * The box that asks for WhatsApp messages. Magento draws it once for each payment method, so they share the answer.
 */
define([
    'ko',
    'uiComponent',
    'mage/storage',
    'Magento_Checkout/js/model/quote',
    'Magento_Checkout/js/model/url-builder',
    'Magento_Customer/js/model/customer'
], function (ko, Component, storage, quote, urlBuilder, customer) {
    'use strict';

    const config = window.checkoutConfig.bizwayMessages,
        agreed = ko.observable(!!config && config.agreed);
    let reverting = false;

    agreed.subscribe(function (value) {
        if (reverting) {
            return;
        }
        const url = customer.isLoggedIn()
            ? urlBuilder.createUrl('/bizway-messages/carts/mine/consent', {})
            : urlBuilder.createUrl('/bizway-messages/guest-carts/:cartId/consent', {cartId: quote.getQuoteId()});

        storage.put(url, JSON.stringify({agreed: value}), false).fail(function () {
            // Not saved: the box goes back, so it never shows an answer we do not have.
            reverting = true;
            agreed(!value);
            reverting = false;
        });
    });

    return Component.extend({
        defaults: {template: 'Bizway_Messages/consent'},
        isVisible: !!config,
        wording: config ? config.wording : '',
        agreed: agreed,

        /**
         * @param {Object} context
         * @return {String}
         */
        getId: function (context) {
            const method = context.$parents[1];

            return 'bizway-messages-consent-' + (method && method.getCode ? method.getCode() : 'all');
        }
    });
});
