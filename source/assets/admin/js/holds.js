/* Canonical human-readable source corresponding to assets/admin/js/holds.js */
(function () {
    'use strict';
    function updateServices() {
        var item = document.getElementById('hold_item_id');
        var table = document.querySelector('[data-wbam-hold-services]');
        if (!item || !table) {
            return;
        }
        var itemId = item.value;
        table.querySelectorAll('[data-wbam-hold-service-row]').forEach(function (row) {
            var itemIds = String(row.dataset.itemIds || '').split(',').filter(Boolean);
            var visible = Boolean(itemId && itemIds.indexOf(itemId) !== -1);
            row.hidden = !visible;
            if (!visible) {
                var checkbox = row.querySelector('input[type="checkbox"]');
                if (checkbox) {
                    checkbox.checked = false;
                }
            }
        }
        );
    }
    document.addEventListener('DOMContentLoaded', function () {
        var option = document.querySelector('[data-wbam-hold-option]');
        var resource = document.getElementById('hold_resource_id');
        var item = document.getElementById('hold_item_id');
        if (option && resource) {
            option.addEventListener('change', function () {
                var selected = option.options[option.selectedIndex];
                if (selected && selected.dataset.resourceId) {
                    resource.value = selected.dataset.resourceId;
                }
            }
            );
            resource.addEventListener('change', function () {
                var selected = option.options[option.selectedIndex];
                if (selected && selected.dataset.resourceId && selected.dataset.resourceId !== resource.value) {
                    option.value = '';
                }
            }
            );
        }
        if (item) {
            item.addEventListener('change', updateServices);
        }
        updateServices();
    }
    );
}
());
