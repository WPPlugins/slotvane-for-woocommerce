/**
 * Slotvane for WooCommerce — Customer Reschedule Script
 * Reuses calendar rendering logic, handles AJAX confirm for My Account rescheduling.
 */
(function () {
    'use strict';

    const vars = window.wpcdt_reschedule_vars || {};

    // State
    let selectedDate = null;
    let selectedSlotId = null;
    let currentYear;
    let currentMonth;

    // DOM refs
    let $wrapper;
    let $slotsWrapper;
    let $slotsGrid;
    let $summary;
    let $confirmRow;
    let $confirmBtn;
    let $resultMsg;
    let $spinner;

    /* ──────────────────────────────────────────────────────────
     * Init
     * ────────────────────────────────────────────────────────── */
    function init() {
        $wrapper = document.getElementById('wpcdt-picker');
        if (!$wrapper) return;

        $slotsWrapper = $wrapper.querySelector('.wpcdt-slots-wrapper');
        $slotsGrid    = $wrapper.querySelector('.wpcdt-slots-grid');
        $summary      = $wrapper.querySelector('.wpcdt-selection-summary');
        $confirmRow   = $wrapper.querySelector('.wpcdt-reschedule-confirm-row');
        $confirmBtn   = $wrapper.querySelector('.wpcdt-confirm-reschedule');
        $resultMsg    = $wrapper.querySelector('.wpcdt-reschedule-result');
        $spinner      = $wrapper.querySelector('.wpcdt-reschedule-spinner');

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
        $wrapper.addEventListener('click', handleClick);
    }

    /* ──────────────────────────────────────────────────────────
     * Calendar rendering (shared logic)
     * ────────────────────────────────────────────────────────── */
    function renderCalendar() {
        const $cal = $wrapper.querySelector('.wpcdt-calendar');
        if (!$cal) return;

        const monthStr = vars.months[currentMonth];
        const firstDay = new Date(currentYear, currentMonth, 1).getDay();
        const daysInMo = new Date(currentYear, currentMonth + 1, 0).getDate();
        const fdOfWeek = parseInt(vars.first_day || 1, 10);

        $cal.querySelector('.wpcdt-cal-month-year').textContent = monthStr + ' ' + currentYear;

        // Day headers
        const $hdrs = $cal.querySelector('.wpcdt-cal-weekdays');
        if ($hdrs) {
            $hdrs.innerHTML = '';
            for (let i = 0; i < 7; i++) {
                const dayIdx = (fdOfWeek + i) % 7;
                const el = document.createElement('div');
                el.className = 'wpcdt-cal-weekday';
                el.textContent = (vars.days_short || ['Su','Mo','Tu','We','Th','Fr','Sa'])[dayIdx];
                $hdrs.appendChild(el);
            }
        }

        // Days grid
        const $days = $cal.querySelector('.wpcdt-cal-days');
        $days.innerHTML = '';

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
     * Event handling
     * ────────────────────────────────────────────────────────── */
    function handleClick(e) {
        const $el = e.target;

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

        const $day = $el.closest('.wpcdt-cal-day.available');
        if ($day) {
            selectDate($day.dataset.date);
            return;
        }

        const $slotBtn = $el.closest('.wpcdt-slot-btn:not(.wpcdt-slot-full)');
        if ($slotBtn) {
            selectSlot($slotBtn.dataset.slotId);
            return;
        }

        // Confirm button
        if ($el.closest('.wpcdt-confirm-reschedule')) {
            confirmReschedule();
            return;
        }
    }

    /* ──────────────────────────────────────────────────────────
     * Date & slot selection
     * ────────────────────────────────────────────────────────── */
    function selectDate(date) {
        selectedDate   = date;
        selectedSlotId = null;

        $wrapper.querySelectorAll('.wpcdt-cal-day').forEach(function (el) {
            el.classList.toggle('selected', el.dataset.date === date);
        });

        updateSummary();
        hideConfirmRow();

        if (vars.slots_enabled) {
            loadSlots(date);
        } else {
            showConfirmRow();
        }
    }

    function selectSlot(slotId) {
        selectedSlotId = slotId;

        $slotsGrid.querySelectorAll('.wpcdt-slot-btn').forEach(function (btn) {
            btn.classList.toggle('selected', btn.dataset.slotId === slotId);
        });

        updateSummary();
        showConfirmRow();
    }

    /* ──────────────────────────────────────────────────────────
     * Load slots via AJAX
     * ────────────────────────────────────────────────────────── */
    function loadSlots(date) {
        if (!$slotsWrapper) return;

        $slotsWrapper.style.display = 'block';
        $slotsGrid.innerHTML = '<div class="wpcdt-slots-loading"><div class="wpcdt-spinner"></div>' + escHtml(vars.i18n.loading || 'Loading...') + '</div>';

        const body = new URLSearchParams({
            action:   'wpcdt_reschedule_get_slots',
            nonce:    vars.nonce,
            date:     date,
            order_id: $wrapper.dataset.orderId || ''
        });

        fetch(vars.ajax_url, {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    body
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (!res.success) {
                $slotsGrid.innerHTML = '';
                return;
            }
            renderSlots(res.data.slots);
        })
        .catch(function () {
            $slotsGrid.innerHTML = '';
        });
    }

    function renderSlots(slots) {
        $slotsGrid.innerHTML = '';

        if (!slots.length) {
            $slotsGrid.innerHTML = '<p class="wpcdt-no-slots-message">' + escHtml(vars.i18n.no_slots || 'No slots available.') + '</p>';
            showConfirmRow();
            return;
        }

        slots.forEach(function (slot) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'wpcdt-slot-btn' + (slot.is_full ? ' wpcdt-slot-full' : '');
            btn.dataset.slotId = slot.id;

            const timeStr = [slot.time_from, slot.time_to].filter(Boolean).join(' – ');

            btn.innerHTML =
                '<span class="wpcdt-slot-name">' + escHtml(slot.name) + '</span>' +
                (timeStr ? '<span class="wpcdt-slot-time">' + escHtml(timeStr) + '</span>' : '') +
                (slot.is_full ? '<span class="wpcdt-slot-full-badge">' + escHtml(vars.i18n.slot_full || 'Full') + '</span>' : '');

            $slotsGrid.appendChild(btn);
        });
    }

    /* ──────────────────────────────────────────────────────────
     * Summary & confirm row visibility
     * ────────────────────────────────────────────────────────── */
    function updateSummary() {
        if (!$summary || !selectedDate) return;

        let html = '<strong>📅 ' + escHtml(selectedDate) + '</strong>';

        if (selectedSlotId) {
            let slotName = selectedSlotId;
            if ($slotsGrid) {
                $slotsGrid.querySelectorAll('.wpcdt-slot-btn').forEach(function (btn) {
                    if (btn.dataset.slotId === selectedSlotId) {
                        const $nameEl = btn.querySelector('.wpcdt-slot-name');
                        if ($nameEl && $nameEl.textContent) {
                            slotName = $nameEl.textContent;
                        }
                    }
                });
            }
            html += '<span> &mdash; ' + escHtml(slotName) + '</span>';
        }

        $summary.innerHTML = html;
        $summary.classList.add('visible');
    }

    function showConfirmRow() {
        if ($confirmRow) $confirmRow.style.display = 'block';
    }

    function hideConfirmRow() {
        if ($confirmRow) $confirmRow.style.display = 'none';
    }

    /* ──────────────────────────────────────────────────────────
     * Confirm reschedule via AJAX
     * ────────────────────────────────────────────────────────── */
    function confirmReschedule() {
        if (!selectedDate) {
            alert(vars.i18n.select_date || 'Please select a date.');
            return;
        }

        if (vars.slots_enabled && !selectedSlotId) {
            // Slots are enabled — require slot selection
            const activeSlots = $slotsGrid ? $slotsGrid.querySelectorAll('.wpcdt-slot-btn:not(.wpcdt-slot-full)') : [];
            if (activeSlots.length > 0) {
                alert(vars.i18n.select_slot || 'Please select a time slot.');
                return;
            }
        }

        if (!confirm(vars.i18n.confirm || 'Confirm this new delivery date?')) return;

        const orderId = $wrapper.dataset.orderId;

        setLoading(true);

        const body = new URLSearchParams({
            action:   'wpcdt_customer_reschedule',
            nonce:    vars.nonce,
            order_id: orderId,
            date:     selectedDate,
            slot_id:  selectedSlotId || ''
        });

        fetch(vars.ajax_url, {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    body
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            setLoading(false);

            if (res.success) {
                showResult(res.data.message, 'success');
                hideConfirmRow();

                // Redirect to orders after short delay
                if (res.data.redirect_url) {
                    setTimeout(function () {
                        window.location.href = res.data.redirect_url;
                    }, 2500);
                }
            } else {
                showResult(res.data.message || 'An error occurred.', 'error');
            }
        })
        .catch(function () {
            setLoading(false);
            showResult('Network error. Please try again.', 'error');
        });
    }

    function setLoading(state) {
        if ($confirmBtn) $confirmBtn.disabled = state;
        if ($confirmBtn) $confirmBtn.textContent = state ? (vars.i18n.saving || 'Saving...') : (vars.i18n.confirm || 'Confirm');
        if ($spinner) $spinner.style.display = state ? 'inline-block' : 'none';
    }

    function showResult(message, type) {
        if (!$resultMsg) return;
        $resultMsg.className = 'wpcdt-reschedule-result wpcdt-result-' + type;
        $resultMsg.textContent = message;
        $resultMsg.style.display = 'block';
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

    /* ── Boot ── */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
