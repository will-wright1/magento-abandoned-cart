/**
 * Captures guest email input on the checkout page and saves it to the quote
 * so that abandoned cart emails can be sent even for guest sessions.
 */
define([
    'jquery',
    'mage/url',
    'mage/cookies'
], function ($, urlBuilder) {
    'use strict';

    var savedEmail;
    var enteredEmail;
    var requestPending = false;

    /**
     * POST the email address to the quote-save endpoint.
     */
    function captureEmail() {
        var email = enteredEmail;

        if (requestPending || !email || email === savedEmail) {
            return;
        }

        requestPending = true;

        $.ajax({
            url: urlBuilder.build('abandonedcart/cart/captureEmail'),
            type: 'POST',
            dataType: 'json',
            data: {
                email: email,
                form_key: $.mage.cookies.get('form_key')
            },
            global: false
        }).done(function (response) {
            if (response && response.success) {
                savedEmail = email;
            }
        }).always(function () {
            requestPending = false;
            if (enteredEmail !== email) {
                captureEmail();
            }
        });
    }

    return function () {
        /**
         * Bind to the email field on the checkout page.
         * Uses event delegation because KnockoutJS renders the field after DOM ready.
         */
        $(document)
            .off('blur.vanimalAbandonedCart change.vanimalAbandonedCart', '#customer-email')
            .on('blur.vanimalAbandonedCart change.vanimalAbandonedCart', '#customer-email', function () {
                var email = $.trim($(this).val());

                enteredEmail = email.indexOf('@') > 0 ? email : undefined;
                captureEmail();
            });
    };
});
