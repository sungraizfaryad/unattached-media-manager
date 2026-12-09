/**
 * Mark as Safe / Unmark as Safe in the Where Used panel.
 *
 * The panel itself is server-rendered through attachment_fields_to_edit, so it shows in every
 * media modal and on the attachment edit screen. This only wires up its buttons.
 */
(function($) {
    'use strict';

    if (typeof unmamMediaModal === 'undefined') {
        return;
    }

    var s = unmamMediaModal.strings;

    $(document).on('click', '.mui-usage-panel .mui-mark-safe, .mui-usage-panel .mui-unmark-safe', function(e) {
        e.preventDefault();

        var $button = $(this);
        var $panel = $button.closest('.mui-usage-panel');
        var id = parseInt($button.data('attachment-id'), 10);
        var marking = $button.hasClass('mui-mark-safe');

        if (!id || $button.prop('disabled')) {
            return;
        }

        $panel.find('.mui-usage-error').remove();
        $button.prop('disabled', true);

        $.post(unmamMediaModal.ajaxUrl, {
            action: marking ? 'unmam_mark_safe' : 'unmam_unmark_safe',
            nonce: unmamMediaModal.nonce,
            attachment_id: id
        }).done(function(response) {
            if (!response || !response.success) {
                fail(response && response.data);
                return;
            }

            $button.toggleClass('mui-mark-safe', !marking)
                .toggleClass('mui-unmark-safe', marking)
                .text(marking ? s.unmarkSafe : s.markSafe);

            $panel.find('.mui-safe-badge').remove();
            if (marking) {
                $('<span class="mui-safe-badge"></span>').text(s.markedSafe).appendTo($panel.find('.mui-usage-summary'));
            }

            // The modal caches each attachment's panel markup, so reopening it would show the
            // old state. Refetch the model if the modal has loaded it.
            if (window.wp && wp.media && wp.media.model && wp.media.model.Attachment) {
                var model = wp.media.model.Attachment.get(id);
                if (model.get('compat')) {
                    model.fetch();
                }
            }
        }).fail(function() {
            fail();
        }).always(function() {
            $button.prop('disabled', false);
        });

        function fail(message) {
            var text = (typeof message === 'string' && message) ? message : s.error;
            $('<p class="mui-usage-error"></p>').text(text).appendTo($panel.find('.mui-usage-actions'));
        }
    });
})(jQuery);
