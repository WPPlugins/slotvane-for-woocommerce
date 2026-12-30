/**
 * Slotvane for WooCommerce — Frontend Calendar & Slot Picker
 */
(function () {
    'use strict';

    const vars = window.wpcdt_vars || {};

    // State
    let selectedDate = null;
    let selectedSlotId = null;
    let currentYear;
    let currentMonth;
    let slotsLoading = false;
    let slotsRequestId = 0;
    let currentHasSlots = true;
    let lastShippingKey = null;

    // DOM refs (set after render)
    let $wrapper;
    let $slotsWrapper;
    let $slotsGrid;
    let $summary;
    let $errorNotice;

    /* ──────────────────────────────────────────────────────────
     * Init
     * ────────────────────────────────────────────────────────── */
    function init() {
        $wrapper = document.getElementById('wpcdt-picker');

        if (!$wrapper) return;

        $slotsWrapper = $wrapper.querySelector('.wpcdt-slots-wrapper');
        $slotsGrid    = $wrapper.querySelector('.wpcdt-slots-grid');
        $summary      = $wrapper.querySelector('.wpcdt-selection-summary');
        $errorNotice  = $wrapper.querySelector('.wpcdt-error-notice');

        // Start calendar on the month of the earliest available date
        const firstAvailable = (vars.available_dates || [])[0];

        if (firstAvailable) {
            const parts = firstAvailable.split('-');
            currentYear  = parseInt(parts[0], 10);
            currentMonth = parseInt(parts[1], 10) - 1; // JS months are 0-indexed
        } else {
            const today  = new Date();
            currentYear  = today.getFullYear();
            currentMonth = today.getMonth();
        }

        renderCalendar();

        // Nav buttons & clicks
        $wrapper.addEventListener('click', handleClick);
        $wrapper.addEventListener('change', handleChange);

        // Checkout fragment refresh — re-render calendar with updated lead time dates
        document.body.addEventListener('updated_checkout', onCheckoutUpdated);

        // Reload slots when the shipping zone / method changed (slots can be restricted by them).
        // WooCommerce triggers updated_checkout through jQuery, so bind with jQuery.
        const $initialFrag = document.querySelector('span.wpcdt-dates-fragment');
        lastShippingKey = $initialFrag ? ($initialFrag.dataset.shippingKey || '') : null;

        if (typeof jQuery !== 'undefined') {
            jQuery(document.body).on('updated_checkout', onShippingChanged);
        }
    }

    function onCheckoutUpdated() {
        const $frag = document.querySelector('span.wpcdt-dates-fragment');

        if ($frag && $frag.dataset.dates) {
            try {
                const newDates = JSON.parse($frag.dataset.dates);

                if (Array.isArray(newDates)) {
                    vars.available_dates = newDates;

                    // If previously selected date is no longer available, clear selection
                    if (selectedDate && !newDates.includes(selectedDate)) {
                        selectedDate   = null;
                        selectedSlotId = null;
                    }

                    renderCalendar();
                }
            } catch (e) { /* ignore parse errors */ }
        } else if (selectedDate) {
            highlightSelectedDay();
        }
    }

    function onShippingChanged() {
        const $frag = document.querySelector('span.wpcdt-dates-fragment');

        if (!$frag || typeof $frag.dataset.shippingKey === 'undefined') return;

        const shippingKey = $frag.dataset.shippingKey;
        const changed     = (lastShippingKey !== null && shippingKey !== lastShippingKey);

        lastShippingKey = shippingKey;

        if (changed && selectedDate && vars.slots_enabled) {
            // The server already discards a slot that is not allowed for the new shipping option
            if (selectedSlotId && $frag.dataset.slotId !== selectedSlotId) {
                selectedSlotId = null;
            }

            loadSlots(selectedDate, true);
        }
    }

    /* ──────────────────────────────────────────────────────────
     * Change handler for dropdown slot picker
     * ────────────────────────────────────────────────────────── */
    function handleChange(e) {
        if (e.target && e.target.classList.contains('wpcdt-slot-select')) {
            selectSlot(e.target.value);
        }
    }

    /* ──────────────────────────────────────────────────────────
     * Render calendar for currentYear / currentMonth
     * ────────────────────────────────────────────────────────── */
    function renderCalendar() {
        const $cal = $wrapper.querySelector('.wpcdt-calendar');

        if (!$cal) return;

        const monthStr  = vars.months[currentMonth];
        const firstDay  = new Date(currentYear, currentMonth, 1).getDay();
        const daysInMo  = new Date(currentYear, currentMonth + 1, 0).getDate();
        const fdOfWeek  = parseInt(vars.first_day || 1, 10);

        // Update month/year label
        $cal.querySelector('.wpcdt-cal-month-year').textContent = monthStr + ' ' + currentYear;

        // Build days grid
        const $days = $cal.querySelector('.wpcdt-cal-days');
        $days.innerHTML = '';

        // Day headers
        const $hdrs = $cal.querySelector('.wpcdt-cal-weekdays');
        if ($hdrs) {
            $hdrs.innerHTML = '';
            for (let i = 0; i < 7; i++) {
                const dayIdx = (fdOfWeek + i) % 7;
                const el     = document.createElement('div');
                el.className = 'wpcdt-cal-weekday';
                el.textContent = (vars.days_short || ['Su','Mo','Tu','We','Th','Fr','Sa'])[dayIdx];
                $hdrs.appendChild(el);
            }
        }

        // Leading empty cells
        let offset = (firstDay - fdOfWeek + 7) % 7;
        for (let i = 0; i < offset; i++) {
            const el = document.createElement('div');
            el.className = 'wpcdt-cal-day empty';
            $days.appendChild(el);
        }

        const todayStr = formatDate(new Date());

        for (let d = 1; d <= daysInMo; d++) {
            const date    = new Date(currentYear, currentMonth, d);
            const dateStr = formatDate(date);
            const avail   = (vars.available_dates || []).includes(dateStr);
            const isToday = dateStr === todayStr;

            const el = document.createElement('div');
            el.className = 'wpcdt-cal-day' +
                (avail ? ' available' : ' unavailable') +
                (dateStr === selectedDate ? ' selected' : '') +
                (isToday ? ' today' : '');
            el.dataset.date = dateStr;
            el.textContent  = d;
            $days.appendChild(el);
        }
    }

    /* ──────────────────────────────────────────────────────────
     * Click handler (delegated)
     * ────────────────────────────────────────────────────────── */
    function handleClick(e) {
        const $el = e.target;

        // Prev/next month
        if ($el.closest('.wpcdt-cal-prev')) {
            currentMonth--;
            if (currentMonth < 0) { currentMonth = 11; currentYear--; }
            renderCalendar();
            return;
        }

        if ($el.closest('.wpcdt-cal-next')) {
            currentMonth++;
            if (currentMonth > 11) { currentMonth = 0; currentYear++; }
            renderCalendar();
            return;
        }

        // Day cell click
        const $day = $el.closest('.wpcdt-cal-day.available');
        if ($day) {
            const date = $day.dataset.date;
            selectDate(date);
            return;
        }

        // Slot button click (for grid style)
        const $slotBtn = $el.closest('.wpcdt-slot-btn:not(.wpcdt-slot-full)');
        if ($slotBtn) {
            selectSlot($slotBtn.dataset.slotId);
            return;
        }
    }

    /* ──────────────────────────────────────────────────────────
     * Select a date
     * ────────────────────────────────────────────────────────── */
    function selectDate(date) {
        selectedDate    = date;
        selectedSlotId  = null;
        currentHasSlots = true;

        highlightSelectedDay();
        updateSummary();

        // Persist in session
        ajaxSetSelection(date, '');

        if (vars.slots_enabled) {
            loadSlots(date);
        }
    }

    function highlightSelectedDay() {
        $wrapper.querySelectorAll('.wpcdt-cal-day').forEach(function (el) {
            el.classList.toggle('selected', el.dataset.date === selectedDate);
        });
    }

    /* ──────────────────────────────────────────────────────────
     * Load slots for selected date
     * ────────────────────────────────────────────────────────── */
    function loadSlots(date, force) {
        if (!$slotsWrapper || (slotsLoading && !force)) return;

        slotsLoading = true;
        const requestId = ++slotsRequestId;
        $slotsWrapper.style.display = 'block';
        $slotsGrid.innerHTML = '<div class="wpcdt-slots-loading"><div class="wpcdt-spinner"></div>' + escHtml(vars.i18n.loading || 'Loading...') + '</div>';

        fetch(vars.wc_ajax_url.replace('%%endpoint%%', 'wpcdt_get_slots'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ nonce: vars.nonce, date: date })
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            // Ignore responses of outdated requests (e.g. shipping method changed meanwhile)
            if (requestId !== slotsRequestId) return;

            slotsLoading = false;

            if (!res.success || !res.data.slots) {
                renderSlots([]);
                return;
            }

            // Drop the selected slot if it is no longer offered (e.g. restricted by shipping zone / method)
            const slotRemoved = selectedSlotId && !res.data.slots.some(function (s) { return s.id === selectedSlotId; });

            if (slotRemoved) {
                selectedSlotId = null;
            }

            renderSlots(res.data.slots);

            if (slotRemoved) {
                updateSummary();
                ajaxSetSelection(selectedDate, '');
            }
        })
        .catch(function () {
            if (requestId !== slotsRequestId) return;

            slotsLoading = false;
            renderSlots([]);
        });
    }

    /* ──────────────────────────────────────────────────────────
     * Render slot buttons or dropdown
     * ────────────────────────────────────────────────────────── */
    function renderSlots(slots) {
        $slotsGrid.innerHTML = '';
        currentHasSlots = (slots && slots.length > 0);

        if (!currentHasSlots) {
            $slotsGrid.innerHTML = '<p class="wpcdt-no-slots-message">' + escHtml(vars.i18n.no_slots || 'No slots available for this date.') + '</p>';
            updateSummary();
            return;
        }

        if (vars.slot_style === 'dropdown') {
            const select = document.createElement('select');
            select.className = 'wpcdt-slot-select';

            const defaultOpt = document.createElement('option');
            defaultOpt.value = '';
            defaultOpt.textContent = vars.i18n.select_slot || 'Please select a time slot.';
            select.appendChild(defaultOpt);

            slots.forEach(function (slot) {
                const opt = document.createElement('option');
                opt.value = slot.id;

                let label = slot.name;
                if (slot.time_from || slot.time_to) {
                    const timeStr = [slot.time_from, slot.time_to].filter(Boolean).join(' – ');
                    label += ' (' + timeStr + ')';
                }
                if (slot.fee > 0) {
                    const feeStr = (slot.fee_type === 'percent')
                        ? ('+' + slot.fee + '%')
                        : ('+' + formatCurrency(slot.fee));
                    label += ' [' + feeStr + ']';
                }
                if (slot.is_full) {
                    label += ' - ' + (vars.i18n.slot_full || 'Full');
                    opt.disabled = true;
                }

                opt.textContent = label;
                if (slot.id === selectedSlotId) {
                    opt.selected = true;
                }
                select.appendChild(opt);
            });

            $slotsGrid.appendChild(select);
        } else {
            slots.forEach(function (slot) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'wpcdt-slot-btn' + (slot.is_full ? ' wpcdt-slot-full' : '') + (slot.id === selectedSlotId ? ' selected' : '');
                btn.dataset.slotId = slot.id;

                let timeStr = '';
                if (slot.time_from || slot.time_to) {
                    timeStr = [slot.time_from, slot.time_to].filter(Boolean).join(' – ');
                }

                let feeStr = '';
                if (slot.fee > 0) {
                    feeStr = (slot.fee_type === 'percent')
                        ? ('+' + slot.fee + '%')
                        : ('+' + formatCurrency(slot.fee));
                }

                btn.innerHTML =
                    (feeStr ? '<span class="wpcdt-slot-fee">' + escHtml(feeStr) + '</span>' : '') +
                    '<span class="wpcdt-slot-name">' + escHtml(slot.name) + '</span>' +
                    (timeStr ? '<span class="wpcdt-slot-time">' + escHtml(timeStr) + '</span>' : '') +
                    (slot.is_full ? '<span class="wpcdt-slot-full-badge">' + escHtml(vars.i18n.slot_full || 'Full') + '</span>' : '');

                $slotsGrid.appendChild(btn);
            });
        }
    }

    /* ──────────────────────────────────────────────────────────
     * Select a slot
     * ────────────────────────────────────────────────────────── */
    function selectSlot(slotId) {
        selectedSlotId = slotId;

        if (vars.slot_style === 'dropdown') {
            const $select = $slotsGrid.querySelector('.wpcdt-slot-select');
            if ($select) {
                $select.value = slotId;
            }
        } else {
            $slotsGrid.querySelectorAll('.wpcdt-slot-btn').forEach(function (btn) {
                btn.classList.toggle('selected', btn.dataset.slotId === slotId);
            });
        }

        updateSummary();

        // Save to session first; update_checkout fires inside ajaxSetSelection's .then()
        ajaxSetSelection(selectedDate, slotId);
    }

    /* ──────────────────────────────────────────────────────────
     * Summary display
     * ────────────────────────────────────────────────────────── */
    function updateSummary() {
        if (!$summary) return;

        if (selectedDate) {
            let slotText = '';
            if (selectedSlotId && $slotsGrid) {
                if (vars.slot_style === 'dropdown') {
                    const $select = $slotsGrid.querySelector('.wpcdt-slot-select');
                    if ($select) {
                        Array.prototype.some.call($select.options, function (opt) {
                            if (opt.value === selectedSlotId) {
                                slotText = opt.textContent;
                                return true;
                            }
                            return false;
                        });
                    }
                } else {
                    $slotsGrid.querySelectorAll('.wpcdt-slot-btn').forEach(function (btn) {
                        if (btn.dataset.slotId === selectedSlotId) {
                            const name = (btn.querySelector('.wpcdt-slot-name') || {}).textContent || '';
                            const time = (btn.querySelector('.wpcdt-slot-time') || {}).textContent || '';
                            slotText = [name, time].filter(Boolean).join(' ');
                        }
                    });
                }
            }

            let slotHtml = '';
            if (slotText) {
                slotHtml = '<span>' + escHtml(vars.i18n.slot_label || 'Slot') + ': ' + escHtml(slotText) + '</span>';
            } else if (vars.slots_enabled && vars.slot_required) {
                if (!currentHasSlots) {
                    slotHtml = '<span class="wpcdt-slot-required-notice">* ' + escHtml(vars.i18n.no_slots_notice || 'No time slots available for this date. Please select another date.') + '</span>';
                } else {
                    slotHtml = '<span class="wpcdt-slot-required-notice">* ' + escHtml(vars.i18n.slot_required_notice || 'Selecting a time slot is required.') + '</span>';
                }
            }

            $summary.innerHTML =
                '<strong>✓ ' + escHtml(vars.i18n.date_label || 'Delivery Date') + ': ' + escHtml(selectedDate) + '</strong>' + slotHtml;
            $summary.classList.add('visible');
        } else {
            $summary.classList.remove('visible');
        }
    }

    /* ──────────────────────────────────────────────────────────
     * Persist selection in WC session via AJAX, then trigger fee recalculation.
     * update_checkout is called INSIDE .then() to avoid a race condition
     * where WC reads the old slot from session before PHP has saved the new one.
     * ────────────────────────────────────────────────────────── */
    function ajaxSetSelection(date, slotId) {
        fetch(vars.wc_ajax_url.replace('%%endpoint%%', 'wpcdt_set_selection'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ nonce: vars.nonce, date: date, slot_id: slotId })
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (res && res.success === false) {
                if (res.data && res.data.slot_full && selectedDate) {
                    selectedSlotId = null;
                    updateSummary();
                    loadSlots(selectedDate, true);
                }
                if ($errorNotice && res.data && res.data.message) {
                    $errorNotice.textContent = res.data.message;
                    $errorNotice.classList.add('visible');
                }
            } else if ($errorNotice) {
                $errorNotice.textContent = '';
                $errorNotice.classList.remove('visible');
            }

            // Session saved — now safe to ask WC to recalculate fees
            if (typeof jQuery !== 'undefined') {
                jQuery(document.body).trigger('update_checkout');
            }
        })
        .catch(function () {
            if (typeof jQuery !== 'undefined') {
                jQuery(document.body).trigger('update_checkout');
            }
        });
    }

    /* ──────────────────────────────────────────────────────────
     * Utilities
     * ────────────────────────────────────────────────────────── */
    function formatDate(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatCurrency(amount) {
        return (typeof woocommerce_params !== 'undefined' && woocommerce_params.currency_symbol)
            ? woocommerce_params.currency_symbol + Number(amount).toFixed(2)
            : Number(amount).toFixed(2);
    }

    /* ──────────────────────────────────────────────────────────
     * Boot
     * ────────────────────────────────────────────────────────── */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
