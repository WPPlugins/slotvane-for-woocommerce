/**
 * Slotvane for WooCommerce — Countdown Timer
 * Shows "Order within HH:MM:SS for delivery on [date]"
 */
(function () {
    'use strict';

    const cv = window.wpcdt_countdown_vars || {};

    function init() {
        const $banner = document.querySelector('.wpcdt-countdown-banner');

        if (!$banner) return;

        tick($banner);
        setInterval(function () { tick($banner); }, 1000);
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function tick($banner) {
        const now      = new Date();
        const cutoff   = new Date();
        // Use configured cutoff time or default to midnight (00:00)
        const parts    = (cv.cutoff_time || '00:00').split(':');
        const cutoffH  = parseInt(parts[0], 10) || 0;
        const cutoffM  = parseInt(parts[1], 10) || 0;

        cutoff.setHours(cutoffH, cutoffM, 0, 0);

        let remaining;

        if (now < cutoff) {
            remaining = cutoff - now;
        } else {
            // Past cutoff — countdown to next day's cutoff
            cutoff.setDate(cutoff.getDate() + 1);
            remaining = cutoff - now;
        }

        const hours   = String(Math.floor(remaining / 3600000)).padStart(2, '0');
        const minutes = String(Math.floor((remaining % 3600000) / 60000)).padStart(2, '0');
        const seconds = String(Math.floor((remaining % 60000) / 1000)).padStart(2, '0');
        const timeStr = hours + ':' + minutes + ':' + seconds;

        const safeTemplate = escHtml(cv.text || 'Order within [TIME] for delivery on [DATE]');
        const text = safeTemplate
            .replace('[TIME]', '<span class="wpcdt-countdown-time">' + escHtml(timeStr) + '</span>')
            .replace('[DATE]', escHtml(cv.next_date || ''));

        $banner.innerHTML = '⏱ ' + text;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
