/**
 * Slotvane for WooCommerce — Backend JavaScript
 * Handles: slot sortable, add/remove slots, blocked dates, import/export, order meta box save
 */
(function ($) {
    'use strict';

    const vars = window.wpcdt_backend_vars || {};

    /* ──────────────────────────────────────────────
     * Sortable slots
     * ────────────────────────────────────────────── */
    function initSortable() {
        const $list = $('#wpcdt-slots-list');

        if (!$list.length) return;

        $list.sortable({
            handle: '.wpcdt-slot-handle',
            placeholder: 'wpcdt-slot-placeholder',
            tolerance: 'pointer',
            update: function () {
                reindexSlots();
            }
        });
    }

    /* ──────────────────────────────────────────────
     * Initialize selectWoo on category / shipping selects
     * ────────────────────────────────────────────── */
    function initCatSelect( $scope ) {
        const $container = $scope || $(document);
        $container.find('.wpcdt-cats-select, .wpcdt-ship-select').each(function () {
            if ( !$(this).hasClass('select2-hidden-accessible') ) {
                $(this).selectWoo({
                    allowClear: true,
                    placeholder: $(this).data('placeholder') || 'Select…',
                    width: '100%'
                });
            }
        });
    }

    function reindexSlots() {
        $('#wpcdt-slots-list .wpcdt-slot-item').each(function (idx) {
            $(this).attr('data-index', idx);
            // Reindex all input/select name attributes
            $(this).find('[name]').each(function () {
                const $el   = $(this);
                const name  = $el.attr('name');
                const newName = name.replace(/\[\d+\]/, '[' + idx + ']');
                $el.attr('name', newName);
            });
        });
    }

    /* ──────────────────────────────────────────────
     * Add new slot via AJAX
     * ────────────────────────────────────────────── */
    $(document).on('click', '#wpcdt-add-slot', function () {
        const $list = $('#wpcdt-slots-list');
        const idx   = $list.find('.wpcdt-slot-item').length;

        $.post(ajaxurl, {
            action: 'wpcdt_add_slot',
            nonce:  vars.nonce,
            idx:    idx
        }, function (res) {
            if (res.success) {
                const $newRow = $(res.data.html);
                $list.append($newRow);
                initSortable();
                // Initialize selectWoo on the freshly added slot row
                initCatSelect( $newRow );
            }
        });
    });

    /* ──────────────────────────────────────────────
     * Remove slot
     * ────────────────────────────────────────────── */
    $(document).on('click', '.wpcdt-slot-remove', function () {
        if (!confirm(wpcdt_backend_vars.i18n_confirm_remove || 'Remove this slot?')) return;
        $(this).closest('.wpcdt-slot-item').remove();
        reindexSlots();
    });

    /* ──────────────────────────────────────────────
     * Per-Category Lead Time: Add Rule
     * ────────────────────────────────────────────── */
    $(document).on('click', '#wpcdt-add-lead-time-rule', function () {
        const $list = $('#wpcdt-lead-time-rules-list');
        const idx   = $list.find('.wpcdt-lead-time-rule-item').length;

        $.post(ajaxurl, {
            action: 'wpcdt_add_lead_time_rule',
            nonce:  vars.nonce,
            idx:    idx
        }, function (res) {
            if (res.success) {
                const $newRow = $(res.data.html);
                $list.append($newRow);
                initCatSelect($newRow);
            }
        });
    });

    /* ──────────────────────────────────────────────
     * Per-Category Lead Time: Remove Rule
     * ────────────────────────────────────────────── */
    $(document).on('click', '.wpcdt-lead-time-rule-remove', function () {
        $(this).closest('.wpcdt-lead-time-rule-item').remove();
        // Reindex remaining rules so indices are contiguous
        $('#wpcdt-lead-time-rules-list .wpcdt-lead-time-rule-item').each(function (idx) {
            $(this).attr('data-index', idx);
            $(this).find('[name]').each(function () {
                const newName = $(this).attr('name').replace(/\[\d+\]/, '[' + idx + ']');
                $(this).attr('name', newName);
            });
        });
    });

    /* ──────────────────────────────────────────────
     * Live slot name preview in header
     * ────────────────────────────────────────────── */
    $(document).on('input', '.wpcdt-slot-name-input', function () {
        const $item = $(this).closest('.wpcdt-slot-item');
        const val   = $(this).val().trim();
        $item.find('.wpcdt-slot-name-preview').text(val || 'New Slot');
    });

    /* ──────────────────────────────────────────────
     * Toggle slot body on header click
     * ────────────────────────────────────────────── */
    $(document).on('click', '.wpcdt-slot-header', function (e) {
        // Don't collapse if clicking on interactive elements
        if ($(e.target).is('input, select, .wpcdt-slot-remove, .wpcdt-switch')) return;
        $(this).closest('.wpcdt-slot-item').find('.wpcdt-slot-body').slideToggle(150);
    });

    /* ──────────────────────────────────────────────
     * Working days toggle (Settings tab)
     * ────────────────────────────────────────────── */
    $(document).on('change', '.wpcdt-day-toggle input', function () {
        $(this).closest('.wpcdt-day-toggle').toggleClass('active', this.checked);
    });

    /* ──────────────────────────────────────────────
     * Slot per-day toggle (Slots tab)
     * ────────────────────────────────────────────── */
    $(document).on('change', '.wpcdt-slot-day-toggle input', function () {
        $(this).closest('.wpcdt-slot-day-toggle').toggleClass('active', this.checked);
    });

    /* ──────────────────────────────────────────────
     * Show/hide "Time Slot Required" row based on
     * whether "Enable Time Slots" is checked
     * ────────────────────────────────────────────── */
    $(document).on('change', 'input[name="wpcdt_settings[slots_enabled]"]', function () {
        var $row = $('#wpcdt-slot-required-row');
        if (this.checked) {
            $row.slideDown(150);
        } else {
            // Uncheck & hide when slots are disabled
            $('#wpcdt-slot-required-toggle').prop('checked', false);
            $row.slideUp(150);
        }
    });

    /* ──────────────────────────────────────────────
     * Add blocked date
     * ────────────────────────────────────────────── */
    $(document).on('click', '#wpcdt-add-blocked', function () {
        const $list = $('#wpcdt-blocked-list');
        const idx   = $list.find('.wpcdt-blocked-item').length;

        $.post(ajaxurl, {
            action: 'wpcdt_add_blocked_date',
            nonce:  vars.nonce,
            idx:    idx
        }, function (res) {
            if (res.success) {
                $list.append(res.data.html);
            }
        });
    });

    /* ──────────────────────────────────────────────
     * Remove blocked date
     * ────────────────────────────────────────────── */
    $(document).on('click', '.wpcdt-blocked-remove', function () {
        $(this).closest('.wpcdt-blocked-item').remove();
    });

    /* ──────────────────────────────────────────────
     * Export: copy to clipboard
     * ────────────────────────────────────────────── */
    $(document).on('click', '#wpcdt-copy-export', function () {
        const $ta = $('.wpcdt-export-area');
        $ta.select();
        document.execCommand('copy');
        $(this).text('Copied!');
        setTimeout(() => $(this).text('Copy to Clipboard'), 2000);
    });

    /* ──────────────────────────────────────────────
     * Import: send JSON to server
     * ────────────────────────────────────────────── */
    $(document).on('click', '#wpcdt-do-import', function () {
        const $btn    = $(this);
        const $status = $('.wpcdt-import-status');
        const json    = $('.wpcdt-import-area').val().trim();

        if (!json) {
            $status.removeClass('success').addClass('error').text('Please paste JSON first.');
            return;
        }

        $btn.prop('disabled', true).text('Importing...');
        $status.removeClass('success error').text('');

        $.post(ajaxurl, {
            action: 'wpcdt_import_settings',
            nonce:  $btn.data('nonce'),
            json:   json
        }, function (res) {
            if (res.success) {
                $status.removeClass('error').addClass('success').text(res.data.message);
            } else {
                $status.removeClass('success').addClass('error').text(res.data.message);
            }
            $btn.prop('disabled', false).text('Import & Save');
        });
    });

    /* ──────────────────────────────────────────────
     * Order meta box: save delivery date/slot
     * ────────────────────────────────────────────── */
    $(document).on('click', '.wpcdt-save-order-delivery', function () {
        const $btn     = $(this);
        const orderId  = $btn.data('order-id');
        const nonce    = $btn.data('nonce');
        const $box     = $btn.closest('.wpcdt-order-meta-box');
        const date     = $box.find('input[name="wpcdt_delivery_date"]').val();
        const slotId   = $box.find('select[name="wpcdt_delivery_slot"]').val() || '';

        $btn.prop('disabled', true).text('Saving...');

        $.post(ajaxurl, {
            action:   'wpcdt_save_order_delivery',
            nonce:    nonce,
            order_id: orderId,
            date:     date,
            slot_id:  slotId
        }, function (res) {
            if (res.success) {
                $btn.text('Saved!');
                setTimeout(() => $btn.prop('disabled', false).text('Save'), 2000);
            } else {
                alert(res.data.message || 'Error saving.');
                $btn.prop('disabled', false).text('Save');
            }
        });
    });

    /* ──────────────────────────────────────────────
     * Init on DOM ready
     * ────────────────────────────────────────────── */
    $(function () {
        initSortable();
        initCatSelect();
    });

})(jQuery);
