/* Canonical human-readable source corresponding to assets/admin/js/blocked-dates.js */
(function () {
    'use strict';
    function toggleTimeFields() {
        var mode = document.querySelector('[data-wbam-block-mode]');
        if (!mode) {
            return;
        }
        document.querySelectorAll('.wbam-block-time-row').forEach(function (row) {
            row.hidden = mode.value !== 'partial_day';
        }
        );
    }
    function copyStartToEnd() {
        var start = document.getElementById('_wbam_block_start_date');
        var end = document.getElementById('_wbam_block_end_date');
        if (!start || !end) {
            return;
        }
        start.addEventListener('change', function () {
            if (!end.value) {
                end.value = start.value;
            }
            end.min = start.value;
        }
        );
        if (start.value) {
            end.min = start.value;
        }
    }
    document.addEventListener('DOMContentLoaded', function () {
        toggleTimeFields();
        copyStartToEnd();
        var mode = document.querySelector('[data-wbam-block-mode]');
        if (mode) {
            mode.addEventListener('change', toggleTimeFields);
        }
    }
    );
}
());
