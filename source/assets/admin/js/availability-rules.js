/* Canonical human-readable source corresponding to assets/admin/js/availability-rules.js */
(function () {
    'use strict';
    function updateEffectiveRangeRow(row) {
        var mode = row.querySelector('[data-wbam-effective-range-mode]');
        var hours = row.querySelector('[data-wbam-effective-range-hours]');
        if (!mode || !hours) return;
        var show = mode.value === 'hours';
        hours.hidden = !show;
        hours.querySelectorAll('input, select').forEach(function(input){
            input.disabled = !show;
        }
        );
    }
    function renumberEffectiveRanges() {
        document.querySelectorAll('[data-wbam-effective-range-row]').forEach(function(row, index){
            row.querySelectorAll('input, select').forEach(function(field){
                if (field.name) field.name = field.name.replace(/effective_ranges\[\d+\]/, 'effective_ranges[' + index + ']');
            }
            );
        }
        );
    }
    function bindEffectiveRangeRow(row) {
        var mode = row.querySelector('[data-wbam-effective-range-mode]');
        if (mode) mode.addEventListener('change', function(){
            updateEffectiveRangeRow(row);
        }
        );
        var remove = row.querySelector('[data-wbam-remove-effective-range]');
        if (remove) remove.addEventListener('click', function(){
            var rows = document.querySelectorAll('[data-wbam-effective-range-row]');
            if (rows.length <= 1) {
                row.querySelectorAll('input').forEach(function(input){
                    input.value = '';
                }
                );
                var startHour = row.querySelector('[data-wbam-range-start-hour]');
                var endHour = row.querySelector('[data-wbam-range-end-hour]');
                if (startHour) startHour.value = '08:00';
                if (endHour) endHour.value = '17:00';
                if (mode) mode.value = 'whole_day';
                updateEffectiveRangeRow(row);
                return;
            }
            row.remove();
            renumberEffectiveRanges();
        }
        );
        updateEffectiveRangeRow(row);
    }
    function addEffectiveRange() {
        var container = document.querySelector('[data-wbam-effective-ranges]');
        var first = container && container.querySelector('[data-wbam-effective-range-row]');
        if (!container || !first) return;
        var clone = first.cloneNode(true);
        clone.querySelectorAll('input').forEach(function(input){
            input.value = '';
        }
        );
        var startHour = clone.querySelector('[data-wbam-range-start-hour]');
        var endHour = clone.querySelector('[data-wbam-range-end-hour]');
        if (startHour) startHour.value = '08:00';
        if (endHour) endHour.value = '17:00';
        var mode = clone.querySelector('[data-wbam-effective-range-mode]');
        if (mode) mode.value = 'whole_day';
        container.appendChild(clone);
        renumberEffectiveRanges();
        bindEffectiveRangeRow(clone);
    }
    function updateReasonVisibility() {
        var effect = document.getElementById('_wbam_rule_effect');
        var row = document.querySelector('[data-wbam-rule-reason-row]');
        if (!effect || !row) return;
        var show = effect.value === 'unavailable';
        row.hidden = !show;
        var fields = row.querySelectorAll('select,input,textarea');
        fields.forEach(function(field){
            field.disabled = !show;
        }
        );
    }
    function updateRuleLocationItems() {
        var location = document.querySelector('[data-wbam-rule-location-select]');
        var items = document.querySelectorAll('[data-wbam-rule-item-checklist] [data-location-id]');
        if (!location) return;
        var value = location.value || '0';
        items.forEach(function(row){
            var show = value !== '0' && row.getAttribute('data-location-id') === value;
            row.hidden = !show;
            var checkbox = row.querySelector('input[type=checkbox]');
            if (checkbox) checkbox.disabled = !show;
        }
        );
    }
    function getRows() {
        return Array.prototype.slice.call(document.querySelectorAll('[data-wbam-day-row]'));
    }
    function updateRowState(row) {
        var enabled = row.querySelector('[data-wbam-day-enabled]');
        var inputs = row.querySelectorAll('[data-wbam-day-start], [data-wbam-day-end], [data-wbam-day-next]');
        var active = enabled && enabled.checked;
        row.classList.toggle('is-disabled', !active);
        inputs.forEach(function (input) {
            input.disabled = !active;
        }
        );
    }
    function updateAllRows() {
        getRows().forEach(updateRowState);
    }
    function enableWeekdays() {
        var weekdays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
        getRows().forEach(function (row) {
            var checkbox = row.querySelector('[data-wbam-day-enabled]');
            checkbox.checked = weekdays.indexOf(row.dataset.wbamDayRow) !== -1;
            updateRowState(row);
        }
        );
    }
    function enableAllDays() {
        getRows().forEach(function (row) {
            var checkbox = row.querySelector('[data-wbam-day-enabled]');
            checkbox.checked = true;
            updateRowState(row);
        }
        );
    }
    function copyMonday() {
        var monday = document.querySelector('[data-wbam-day-row="monday"]');
        if (!monday) {
            return;
        }
        var start = monday.querySelector('[data-wbam-day-start]').value;
        var end = monday.querySelector('[data-wbam-day-end]').value;
        var nextDay = monday.querySelector('[data-wbam-day-next]').checked;
        getRows().forEach(function (row) {
            var enabled = row.querySelector('[data-wbam-day-enabled]');
            if (!enabled || !enabled.checked) {
                return;
            }
            row.querySelector('[data-wbam-day-start]').value = start;
            row.querySelector('[data-wbam-day-end]').value = end;
            row.querySelector('[data-wbam-day-next]').checked = nextDay;
        }
        );
    }
    function syncCoreAvailabilityTime() {
        var mode = document.querySelector('[data-wbam-core-availability-mode]');
        var hours = document.querySelector('[data-wbam-core-availability-hours]');
        if (!mode || !hours) return;
        var show = mode.value === 'set_hours';
        hours.hidden = !show;
        hours.querySelectorAll('select').forEach(function (field) {
            field.disabled = !show;
        }
        );
    }
    function syncCoreAssignment() {
        var location = document.querySelector('[data-wbam-rule-location-select]');
        var item = document.querySelector('[data-wbam-rule-item-select]');
        if (!location || !item) return;
        var locationId = location.value;
        var current = item.value;
        var currentVisible = false;
        Array.prototype.forEach.call(item.options, function (option, index) {
            if (index === 0) return;
            var show = !!locationId && option.getAttribute('data-location-id') === locationId;
            option.hidden = !show;
            option.disabled = !show;
            if (show && option.value === current) currentVisible = true;
        }
        );
        if (!currentVisible) item.value = '0';
        item.disabled = !locationId;
    }
    function syncPriceHours() {
        var mode = document.querySelector('[data-wbam-price-hours-mode]');
        var fields = document.querySelector('[data-wbam-price-hours-fields]');
        if (!mode || !fields) return;
        var show = mode.value === 'hours';
        fields.hidden = !show;
        fields.querySelectorAll('select').forEach(function (field) {
            field.disabled = !show;
        }
        );
    }
    function syncPriceAssignment() {
        var location = document.querySelector('[data-wbam-price-location]');
        var item = document.querySelector('[data-wbam-price-item]');
        if (!location || !item) return;
        var locationId = location.value;
        var current = item.value;
        var visible = false;
        Array.prototype.forEach.call(item.options, function (option, index) {
            if (index === 0) return;
            var show = !!locationId && option.getAttribute('data-location-id') === locationId;
            option.hidden = !show;
            option.disabled = !show;
            if (show && option.value === current) visible = true;
        }
        );
        if (!visible) item.value = '0';
        item.disabled = !locationId;
    }
    document.addEventListener('DOMContentLoaded', function () {
        getRows().forEach(function (row) {
            var checkbox = row.querySelector('[data-wbam-day-enabled]');
            if (checkbox) {
                checkbox.addEventListener('change', function () {
                    updateRowState(row);
                }
                );
            }
        }
        );
        var weekdaysButton = document.querySelector('[data-wbam-enable-weekdays]');
        if (weekdaysButton) {
            weekdaysButton.addEventListener('click', enableWeekdays);
        }
        var allDaysButton = document.querySelector('[data-wbam-enable-all-days]');
        if (allDaysButton) {
            allDaysButton.addEventListener('click', enableAllDays);
        }
        var copyButton = document.querySelector('[data-wbam-copy-monday]');
        if (copyButton) {
            copyButton.addEventListener('click', copyMonday);
        }
        document.querySelectorAll('[data-wbam-effective-range-row]').forEach(bindEffectiveRangeRow);
        var effectSelect = document.getElementById('_wbam_rule_effect');
        if (effectSelect) effectSelect.addEventListener('change', updateReasonVisibility);
        updateReasonVisibility();
        var assignmentLocation = document.querySelector('[data-wbam-rule-location-select]');
        if (assignmentLocation) assignmentLocation.addEventListener('change', updateRuleLocationItems);
        updateRuleLocationItems();
        var addRange = document.querySelector('[data-wbam-add-effective-range]');
        if (addRange) addRange.addEventListener('click', addEffectiveRange);
        var coreMode = document.querySelector('[data-wbam-core-availability-mode]');
        if (coreMode) coreMode.addEventListener('change', syncCoreAvailabilityTime);
        var coreLocation = document.querySelector('[data-wbam-rule-location-select]');
        if (coreLocation) coreLocation.addEventListener('change', syncCoreAssignment);
        syncCoreAvailabilityTime();
        syncCoreAssignment();
        var priceMode = document.querySelector('[data-wbam-price-hours-mode]');
        if (priceMode) priceMode.addEventListener('change', syncPriceHours);
        var priceLocation = document.querySelector('[data-wbam-price-location]');
        if (priceLocation) priceLocation.addEventListener('change', syncPriceAssignment);
        syncPriceHours();
        syncPriceAssignment();
        updateAllRows();
    }
    );
}
());
