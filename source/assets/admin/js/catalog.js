/* Canonical human-readable source corresponding to assets/admin/js/catalog.js */
(function () {
    'use strict';
    function slugify(value) {
        return String(value || '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    }
    function getNextIndex(table, rowSelector) {
        var max = -1;
        table.querySelectorAll(rowSelector).forEach(function (row) {
            max = Math.max(max, parseInt(row.dataset.index || '-1', 10));
        }
        );
        return max + 1;
    }
    function bindAutoKey(row, nameSelector, keySelector) {
        var name = row.querySelector(nameSelector);
        var key = row.querySelector(keySelector);
        if (!name || !key) {
            return;
        }
        if (key.value && key.value !== slugify(name.value)) {
            key.dataset.manual = '1';
        }
        key.addEventListener('input', function () {
            key.dataset.manual = '1';
        }
        );
        name.addEventListener('input', function () {
            if (!key.dataset.manual) {
                key.value = slugify(name.value);
            }
        }
        );
    }
    function collectSegments() {
        var segments = [];
        document.querySelectorAll('[data-wbam-segment-row]').forEach(function (row) {
            var key = row.querySelector('[data-wbam-segment-key]');
            var name = row.querySelector('[data-wbam-segment-name]');
            var segmentKey = slugify(key ? key.value : '');
            if (key && key.value !== segmentKey && segmentKey) {
                key.value = segmentKey;
            }
            if (segmentKey) {
                segments.push({
                    key: segmentKey,
                    name: name && name.value ? name.value : segmentKey
                }
                );
            }
        }
        );
        return segments;
    }
    function syncOptionSegments() {
        var segments = collectSegments();
        document.querySelectorAll('[data-wbam-option-row]').forEach(function (row) {
            var index = row.dataset.index;
            var container = row.querySelector('[data-wbam-option-segments]');
            if (!container) {
                return;
            }
            var checked = [];
            container.querySelectorAll('input:checked').forEach(function (input) {
                checked.push(input.value);
            }
            );
            container.innerHTML = '';
            segments.forEach(function (segment) {
                var label = document.createElement('label');
                var input = document.createElement('input');
                input.type = 'checkbox';
                input.name = 'wbam_options[' + index + '][segments][]';
                input.value = segment.key;
                input.checked = checked.indexOf(segment.key) !== -1;
                label.appendChild(input);
                label.appendChild(document.createTextNode(' ' + segment.name));
                container.appendChild(label);
            }
            );
        }
        );
    }
    function createSegmentRow(index) {
        var row = document.createElement('tr');
        row.dataset.wbamSegmentRow = '';
        row.dataset.index = String(index);
        row.innerHTML =
        '<td><input class="regular-text" data-wbam-segment-name type="text" name="wbam_segments[' + index + '][name]" placeholder="Quarter Court 1"></td>' +
        '<td><input class="regular-text code" data-wbam-segment-key type="text" name="wbam_segments[' + index + '][key]" placeholder="quarter-1"></td>' +
        '<td><button type="button" class="button-link-delete" data-wbam-remove-row>Remove</button></td>';
        bindAutoKey(row, '[data-wbam-segment-name]', '[data-wbam-segment-key]');
        row.querySelectorAll('input').forEach(function (input) {
            input.addEventListener('input', syncOptionSegments);
        }
        );
        return row;
    }
    function resourceOptionItemsHtml(index) {
        var rows = (window.WBAMCatalogData && Array.isArray(window.WBAMCatalogData.resourceOptionItems)) ? window.WBAMCatalogData.resourceOptionItems : [];
        if (!rows.length) {
            return '<span class="description">Assign this Resource to a Bookable Item first.</span>';
        }
        return rows.map(function(item){
            return '<label><input type="checkbox" name="wbam_options['+index+'][item_ids][]" value="'+String(item.id)+'"> '+String(item.name)+'</label>';
        }
        ).join('');
    }
    function createOptionRow(index) {
        var row = document.createElement('tr');
        row.setAttribute('data-wbam-option-row', '');
        row.setAttribute('data-index', String(index));
        row.innerHTML =
        '<td><input class="regular-text" data-wbam-option-name type="text" name="wbam_options[' + index + '][name]" placeholder="Option name"></td>' +
        '<td><input class="regular-text code" data-wbam-option-key type="text" name="wbam_options[' + index + '][key]" placeholder="option-key"></td>' +
        '<td><div class="wbam-segment-checklist">'+resourceOptionItemsHtml(index)+'</div></td>' +
        '<td>' +
        '<select name="wbam_options[' + index + '][price_source]" data-wbam-option-price-source>' +
        '<option value="inherit">Inherit Item price</option>' +
        '<option value="override">Override price</option>' +
        '</select>' +
        '<div class="wbam-option-price-fields" hidden>' +
        '<select name="wbam_options[' + index + '][price_mode]"><option value="per_hour">Per hour</option><option value="fixed">Fixed / booking</option></select>' +
        '<input type="number" min="0" step="0.01" name="wbam_options[' + index + '][price_amount]" value="0" placeholder="0.00">' +
        '</div>' +
        '</td>' +
        '<td><div class="wbam-segment-checklist" data-wbam-option-segments></div></td>' +
        '<td><button type="button" class="button-link-delete" data-wbam-remove-row>Remove</button></td>';
        bindAutoKey(row, '[data-wbam-option-name]', '[data-wbam-option-key]');
        return row;
    }
    function toggleOptionPriceRow(row) {
        if (!row) {
            return;
        }
        var source = row.querySelector('[data-wbam-option-price-source]');
        var fields = row.querySelector('.wbam-option-price-fields');
        if (source && fields) {
            fields.hidden = source.value !== 'override';
        }
    }
    function bindOptionPricing(root) {
        (root || document).querySelectorAll('[data-wbam-option-row]').forEach(function (row) {
            var source = row.querySelector('[data-wbam-option-price-source]');
            if (source && source.dataset.wbamPriceBound !== '1') {
                source.dataset.wbamPriceBound = '1';
                source.addEventListener('change', function () {
                    toggleOptionPriceRow(row);
                }
                );
            }
            toggleOptionPriceRow(row);
        }
        );
    }
    function filterAssignmentChoices() {
        var location = document.querySelector('#_wbam_location_id');
        if (!location) {
            return;
        }
        var selected = String(location.value || '');
        document.querySelectorAll('[data-wbam-assignment-checklist][data-post-type="wbam_resource"] [data-wbam-assignment-location], [data-wbam-resource-setup] [data-wbam-assignment-checklist][data-post-type="wbam_item"] [data-wbam-assignment-location]').forEach(function(label){
            var match = !selected || String(label.getAttribute('data-wbam-assignment-location') || '') === selected;
            label.hidden = !match;
            if (!match) {
                var cb=label.querySelector('input[type="checkbox"]');
                if (cb) cb.checked=false;
            }
        }
        );
    }
    function bindCatalogEditLinks() {
        document.querySelectorAll('[data-wbam-catalog-edit]').forEach(function (link) {
            if (link.dataset.wbamEditBound === '1') {
                return;
            }
            link.dataset.wbamEditBound = '1';
            link.addEventListener('click', function (event) {
                event.preventDefault();
                window.location.assign(link.href);
            }
            );
        }
        );
    }
    function bindRepeaters() {
        var segmentsTable = document.querySelector('[data-wbam-segments-table]');
        var optionsTable = document.querySelector('[data-wbam-options-table]');
        document.querySelectorAll('[data-wbam-segment-row]').forEach(function (row) {
            bindAutoKey(row, '[data-wbam-segment-name]', '[data-wbam-segment-key]');
            row.querySelectorAll('input').forEach(function (input) {
                input.addEventListener('input', syncOptionSegments);
            }
            );
        }
        );
        document.querySelectorAll('[data-wbam-option-row]').forEach(function (row) {
            bindAutoKey(row, '[data-wbam-option-name]', '[data-wbam-option-key]');
        }
        );
        bindOptionPricing(document);
        var addSegment = document.querySelector('[data-wbam-add-segment]');
        if (addSegment && segmentsTable) {
            addSegment.addEventListener('click', function () {
                var index = getNextIndex(segmentsTable, '[data-wbam-segment-row]');
                segmentsTable.querySelector('tbody').appendChild(createSegmentRow(index));
                syncOptionSegments();
            }
            );
        }
        var addOption = document.querySelector('[data-wbam-add-option]');
        if (addOption && optionsTable) {
            addOption.addEventListener('click', function () {
                var index = getNextIndex(optionsTable, '[data-wbam-option-row]');
                var row = createOptionRow(index);
                optionsTable.querySelector('tbody').appendChild(row);
                syncOptionSegments();
                bindOptionPricing(row);
            }
            );
        }
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-wbam-remove-row]');
            if (!button) {
                return;
            }
            var row = button.closest('tr');
            if (row) {
                row.remove();
                syncOptionSegments();
            }
        }
        );
    }
    function toggleResourceFields() {
        var select = document.querySelector('[data-wbam-resource-mode]');
        if (!select) {
            return;
        }
        var mode = select.value;
        document.querySelectorAll('[data-wbam-mode-help]').forEach(function (node) {
            node.hidden = node.dataset.wbamModeHelp !== mode;
        }
        );
        document.querySelectorAll('.wbam-resource-quantity-row').forEach(function (node) {
            node.hidden = mode !== 'quantity';
        }
        );
        document.querySelectorAll('.wbam-divisible-only').forEach(function (node) {
            node.hidden = mode !== 'divisible';
        }
        );
        document.querySelectorAll('.wbam-non-divisible-message').forEach(function (node) {
            node.hidden = mode === 'divisible';
        }
        );
    }
    function toggleServiceFields() {
        var scope = document.querySelector('[data-wbam-inventory-scope]');
        if (scope) {
            document.querySelectorAll('.wbam-service-location-row').forEach(function (node) {
                node.hidden = scope.value !== 'location';
            }
            );
        }
        var mode = document.querySelector('[data-wbam-inventory-mode]');
        if (mode) {
            document.querySelectorAll('.wbam-service-total-row').forEach(function (node) {
                node.hidden = mode.value === 'unlimited';
            }
            );
        }
    }
    function bindCatalogSlug() {
        var name = document.getElementById('catalog_name');
        var slug = document.getElementById('catalog_slug');
        if (!name || !slug) {
            return;
        }
        // Existing slugs stay manual. A blank slug follows the name until edited.
        if (slug.value) {
            slug.dataset.manual = '1';
        }
        slug.addEventListener('input', function () {
            slug.dataset.manual = '1';
            slug.value = slugify(slug.value);
        }
        );
        name.addEventListener('input', function () {
            if (!slug.dataset.manual) {
                slug.value = slugify(name.value);
            }
        }
        );
    }
    function adminTimeControlHtml(name, value, kind) {
        value = String(value || '08:00');
        var parts = value.split(':');
        var hour = String(parts[0] || '08').padStart(2, '0');
        var minute = Number(parts[1] || 0) >= 30 ? '30' : '00';
        var hours = '';
        for (var h = 0;
        h < 24;
        h++) {
            var hv = String(h).padStart(2, '0');
            hours += '<option value="' + hv + '"' + (hv === hour ? ' selected' : '') + '>' + hv + '</option>';
        }
        return '<span class="wbam-admin-time" data-wbam-admin-time data-kind="' + kind + '">' +
        '<input type="hidden" name="' + name + '" value="' + hour + ':' + minute + '" data-wbam-time-value>' +
        '<select data-wbam-time-hour aria-label="Hour">' + hours + '</select>' +
        '<span class="wbam-time-separator">:</span>' +
        '<select data-wbam-time-minute aria-label="Minute">' +
        '<option value="00"' + (minute === '00' ? ' selected' : '') + '>00</option>' +
        '<option value="30"' + (minute === '30' ? ' selected' : '') + '>30</option>' +
        '</select>' +
        '<span class="wbam-time-minute-fixed" data-wbam-time-minute-fixed hidden>00</span>' +
        '</span>';
    }
    function catalogScheduleTemplate(day, index) {
        return '' +
        '<div class="wbam-catalog-period" data-wbam-catalog-period>' +
        adminTimeControlHtml('wbam_catalog_schedule[' + day + '][periods][' + index + '][start]', '08:00', 'start') +
        '<span>–</span>' +
        adminTimeControlHtml('wbam_catalog_schedule[' + day + '][periods][' + index + '][end]', '17:00', 'end') +
        '<label class="wbam-catalog-next-day">' +
        '<input type="checkbox" name="wbam_catalog_schedule[' + day + '][periods][' + index + '][next_day]" value="1"> Next day' +
        '</label>' +
        '<button type="button" class="button-link-delete" data-wbam-remove-catalog-period>Remove</button>' +
        '</div>';
    }
    function syncAdminTimeControl(control) {
        if (!control) return;
        var hour = control.querySelector('[data-wbam-time-hour]');
        var minute = control.querySelector('[data-wbam-time-minute]');
        var hidden = control.querySelector('[data-wbam-time-value]');
        if (!hour || !minute || !hidden) return;
        hidden.value = String(hour.value || '00').padStart(2, '0') + ':' + String(minute.value || '00').padStart(2, '0');
    }
    function syncSlotStep(card) {
        if (!card) return;
        var step = card.querySelector('[data-wbam-slot-step]');
        var stepValue = step ? Number(step.value || 60) : 60;
        card.querySelectorAll('[data-wbam-admin-time]').forEach(function (control) {
            var minute = control.querySelector('[data-wbam-time-minute]');
            var fixed = control.querySelector('[data-wbam-time-minute-fixed]');
            if (!minute) return;
            var option30 = minute.querySelector('option[value="30"]');
            if (stepValue >= 60) {
                minute.value = '00';
                minute.hidden = true;
                if (fixed) fixed.hidden = false;
                if (option30) option30.hidden = true;
            }  else {
                minute.hidden = false;
                if (fixed) fixed.hidden = true;
                if (option30) option30.hidden = false;
            }
            syncAdminTimeControl(control);
        }
        );
    }
    function bindAdminTimeControls(card) {
        if (!card) return;
        card.querySelectorAll('[data-wbam-admin-time]').forEach(function (control) {
            if (control.dataset.wbamTimeBound === '1') return;
            control.dataset.wbamTimeBound = '1';
            control.addEventListener('change', function () {
                syncAdminTimeControl(control);
            }
            );
            syncAdminTimeControl(control);
        }
        );
        syncSlotStep(card);
    }
    function toggleCatalogAvailability() {
        var card = document.querySelector('[data-wbam-catalog-availability]');
        if (!card) {
            return;
        }
        var schedule = card.querySelector('[data-wbam-catalog-schedule]');
        var locationToggle = card.querySelector('[data-wbam-catalog-availability-toggle]');
        var mode = card.querySelector('[data-wbam-catalog-availability-mode]');
        if (!schedule) {
            return;
        }
        if (mode) {
            schedule.hidden = mode.value !== 'override';
        }  else {
            schedule.hidden = false;
        }
    }
    function bindCatalogAvailability() {
        var card = document.querySelector('[data-wbam-catalog-availability]');
        if (!card) {
            return;
        }
        var locationToggle = card.querySelector('[data-wbam-catalog-availability-toggle]');
        var mode = card.querySelector('[data-wbam-catalog-availability-mode]');
        if (locationToggle) {
            locationToggle.addEventListener('change', toggleCatalogAvailability);
        }
        if (mode) {
            mode.addEventListener('change', function () {
                toggleCatalogAvailability();
                bindAdminTimeControls(card);
            }
            );
        }
        var slotStep = card.querySelector('[data-wbam-slot-step]');
        if (slotStep) {
            slotStep.addEventListener('change', function () {
                syncSlotStep(card);
            }
            );
        }
        card.addEventListener('click', function (event) {
            var add = event.target.closest('[data-wbam-add-catalog-period]');
            if (add) {
                event.preventDefault();
                var day = add.getAttribute('data-wbam-add-catalog-period');
                var container = card.querySelector('[data-wbam-catalog-periods="' + day + '"]');
                if (!container) {
                    return;
                }
                var index = container.querySelectorAll('[data-wbam-catalog-period]').length;
                container.insertAdjacentHTML('beforeend', catalogScheduleTemplate(day, index));
                bindAdminTimeControls(card);
                return;
            }
            var remove = event.target.closest('[data-wbam-remove-catalog-period]');
            if (remove) {
                event.preventDefault();
                var period = remove.closest('[data-wbam-catalog-period]');
                var container = period ? period.parentElement : null;
                if (period) {
                    period.remove();
                }
                if (container && !container.querySelector('[data-wbam-catalog-period]')) {
                    var dayRow = container.closest('[data-wbam-catalog-day]');
                    var day = dayRow ? dayRow.getAttribute('data-wbam-catalog-day') : '';
                    if (day) {
                        container.insertAdjacentHTML('beforeend', catalogScheduleTemplate(day, 0));
                        bindAdminTimeControls(card);
                    }
                }
            }
        }
        );
        toggleCatalogAvailability();
        bindAdminTimeControls(card);
    }
    document.addEventListener('DOMContentLoaded', function () {
        bindCatalogSlug();
        bindRepeaters();
        bindCatalogEditLinks();
        filterAssignmentChoices();
        var wbamLocationSelect = document.querySelector('#_wbam_location_id');
        if (wbamLocationSelect) {
            wbamLocationSelect.addEventListener('change', filterAssignmentChoices);
        }
        bindCatalogAvailability();
        toggleResourceFields();
        toggleServiceFields();
        var resourceMode = document.querySelector('[data-wbam-resource-mode]');
        if (resourceMode) {
            resourceMode.addEventListener('change', toggleResourceFields);
        }
        var inventoryScope = document.querySelector('[data-wbam-inventory-scope]');
        if (inventoryScope) {
            inventoryScope.addEventListener('change', toggleServiceFields);
        }
        var inventoryMode = document.querySelector('[data-wbam-inventory-mode]');
        if (inventoryMode) {
            inventoryMode.addEventListener('change', toggleServiceFields);
        }
    }
    );
}
());
// WBAM Core Service/Add-on: assignment plus per-Bookable-Item Core stock.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-wbam-service-target]').forEach(function (wrap) {
        var type = wrap.querySelector('[data-wbam-assignment-type]');
        var locationTarget = wrap.querySelector('[data-wbam-location-target]');
        var itemTarget = wrap.querySelector('[data-wbam-item-target]');
        var locationSelect = wrap.querySelector('[data-wbam-location-select]');
        var itemSelect = wrap.querySelector('[data-wbam-item-select]');
        var row = wrap.closest('.wbam-service-assignment-row');
        var locationGroups = row ? row.querySelectorAll('[data-wbam-location-items]') : [];
        var directWrap = row ? row.querySelector('[data-wbam-direct-item]') : null;
        var directRows = row ? row.querySelectorAll('[data-wbam-direct-item-row]') : [];
        if (!type || !locationTarget || !itemTarget) return;
        function syncTarget() {
            var byItem = type.value === 'item';
            locationTarget.hidden = byItem;
            itemTarget.hidden = !byItem;
            if (locationSelect) locationSelect.disabled = byItem;
            if (itemSelect) itemSelect.disabled = !byItem;
            locationGroups.forEach(function (group) {
                group.hidden = byItem || !locationSelect || String(group.getAttribute('data-wbam-location-items')) !== String(locationSelect.value || '');
            }
            );
            if (directWrap) directWrap.hidden = !byItem;
            directRows.forEach(function (directRow) {
                directRow.hidden = !byItem || !itemSelect || String(directRow.getAttribute('data-wbam-direct-item-row')) !== String(itemSelect.value || '');
            }
            );
        }
        type.addEventListener('change', syncTarget);
        if (locationSelect) locationSelect.addEventListener('change', syncTarget);
        if (itemSelect) itemSelect.addEventListener('change', syncTarget);
        syncTarget();
    }
    );
}
);
/* WBAM Core dev147: validate duration multiple rule before Catalog save. */
(function () {
    'use strict';
    var form = document.querySelector('.wbam-catalog-form input[name="catalog_tab"][value="items"]');
    form = form ? form.closest('form') : null;
    if (!form) {
        return;
    }
    var min = form.querySelector('input[name="_wbam_item_min_duration_hours"]');
    var max = form.querySelector('input[name="_wbam_item_max_duration_hours"]');
    var follow = form.querySelector('input[name="_wbam_item_increment_by_duration"]');
    if (!min || !max || !follow) {
        return;
    }
    function clearValidity() {
        max.setCustomValidity('');
    }
    function validate() {
        clearValidity();
        if (!follow.checked) {
            return true;
        }
        var minHours = Math.max(1, parseInt(min.value || '1', 10) || 1);
        var maxHours = Math.max(0, parseInt(max.value || '0', 10) || 0);
        if (maxHours > 0 && (maxHours % minHours) !== 0) {
            max.setCustomValidity('Maximum hours must be 0 or a multiple of the minimum duration (' + minHours + ').');
            max.reportValidity();
            return false;
        }
        return true;
    }
    [min, max, follow].forEach(function (el) {
        el.addEventListener('input', clearValidity);
        el.addEventListener('change', clearValidity);
    }
    );
    form.addEventListener('submit', function (event) {
        if (!validate()) {
            event.preventDefault();
            max.focus();
        }
    }
    );
}
());
