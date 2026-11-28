/* Canonical human-readable source corresponding to assets/admin/js/bookings.js */
(function () {
    'use strict';
    window.wbamDispatchStatusEmails=function(bookingId,eventName){
        if(!window.WBAMBookings||!WBAMBookings.ajaxUrl||!WBAMBookings.emailDispatchNonce||!bookingId||!eventName)return;
        var f=new FormData();
        f.append('action','wbam_dispatch_email_event');
        f.append('nonce',WBAMBookings.emailDispatchNonce);
        f.append('booking_id',String(bookingId));
        f.append('event',String(eventName));
        fetch(WBAMBookings.ajaxUrl,{
            method:'POST',credentials:'same-origin',body:f
        }
        ).catch(function(){
        }
        );
    }
    ;
    var previewTimer = null;
    var previewController = null;
    function parseRules(row) {
        try {
            return JSON.parse(row.dataset.rules || '{}');
        }  catch (error) {
            return {
            }
            ;
        }
    }
    function firstSelectable(rule) {
        var minimum = Math.max(0, parseInt(rule.min || 0, 10));
        var step = Math.max(1, parseInt(rule.step || 1, 10));
        return minimum > 0 ? minimum : step;
    }
    function syncQuantityState(row, setDefault) {
        var checkbox = row.querySelector('[data-wbam-service-use]');
        var quantity = row.querySelector('[data-wbam-service-quantity]');
        if (!checkbox || !quantity) return;
        if (!checkbox.checked || checkbox.disabled || row.hidden) {
            quantity.value = '';
            quantity.disabled = true;
            return;
        }
        quantity.disabled = false;
        if (setDefault && !String(quantity.value || '').trim()) {
            var item = document.getElementById('item_id');
            var rule = currentRule(row, item ? item.value : '');
            quantity.value = Math.max(firstSelectable(rule), parseInt(rule.default || 0, 10) || firstSelectable(rule));
        }
    }
    function ruleText(rule) {
        var maximum = parseInt(rule.max || 0, 10) > 0
        ? 'Max ' + parseInt(rule.max, 10)
        : 'No set maximum';
        return 'Min ' + parseInt(rule.min || 0, 10) +
        ' · ' + maximum +
        ' · Step ' + Math.max(1, parseInt(rule.step || 1, 10));
    }
    function formatText(template, values) {
        var output = String(template || '');
        values.forEach(function (value, index) {
            output = output.replace('%' + (index + 1) + '$d', value).replace('%d', value);
        }
        );
        return output;
    }
    function currentRule(row, itemId) {
        var rules = parseRules(row);
        return rules.items && rules.items[itemId] ? rules.items[itemId] : (rules.global || {
        }
        );
    }
    function setQuantityRule(row, rule) {
        var quantity = row.querySelector('[data-wbam-service-quantity]');
        if (!quantity) {
            return;
        }
        var ruleMax = Math.max(0, parseInt(rule.max || 0, 10));
        quantity.min = firstSelectable(rule);
        quantity.step = Math.max(1, parseInt(rule.step || 1, 10));
        quantity.dataset.ruleMax = ruleMax;
        if (ruleMax > 0) {
            quantity.max = ruleMax;
        }  else {
            quantity.removeAttribute('max');
        }
    }
    function showQuantityMessage(row, message) {
        var element = row.querySelector('[data-wbam-service-quantity-message]');
        if (!element) {
            return;
        }
        element.textContent = message || '';
        element.hidden = !message;
    }
    function clampQuantity(row, showMessage) {
        var quantity = row.querySelector('[data-wbam-service-quantity]');
        if (!quantity || !quantity.hasAttribute('max')) {
            return;
        }
        var maximum = parseInt(quantity.max, 10);
        var value = parseInt(quantity.value || 0, 10);
        if (!isNaN(maximum) && !isNaN(value) && value > maximum) {
            quantity.value = maximum;
            if (showMessage) {
                showQuantityMessage(row, (window.WBAMBookings && WBAMBookings.texts.quantityReduced) || 'Quantity reduced to the remaining maximum.');
            }
        }
    }
    function resetInventory(row, message) {
        var remaining = row.querySelector('[data-wbam-service-remaining]');
        var note = row.querySelector('[data-wbam-service-remaining-note]');
        var checkbox = row.querySelector('[data-wbam-service-use]');
        var quantity = row.querySelector('[data-wbam-service-quantity]');
        var item = document.getElementById('item_id');
        var rule = currentRule(row, item ? item.value : '');
        setQuantityRule(row, rule);
        if (remaining) {
            remaining.textContent = '—';
        }
        if (note) {
            note.textContent = message || 'Select date and time';
        }
        if (checkbox && !row.hidden) {
            checkbox.disabled = false;
        }
        if (quantity && !row.hidden) {
            syncQuantityState(row, false);
        }
        showQuantityMessage(row, '');
    }
    function updateServices() {
        var item = document.getElementById('item_id');
        var table = document.querySelector('[data-wbam-service-table]');
        var empty = document.querySelector('[data-wbam-no-services]');
        if (!item || !table) {
            return;
        }
        var itemId = item.value;
        var visible = 0;
        table.querySelectorAll('[data-wbam-service-row]').forEach(function (row) {
            var ids = String(row.dataset.itemIds || '').split(',').filter(Boolean);
            var assigned = itemId && ids.indexOf(itemId) !== -1;
            var checkbox = row.querySelector('[data-wbam-service-use]');
            var quantity = row.querySelector('[data-wbam-service-quantity]');
            var text = row.querySelector('[data-wbam-service-rule-text]');
            var rule = currentRule(row, itemId);
            row.hidden = !assigned;
            if (!assigned) {
                if (checkbox) {
                    checkbox.checked = false;
                    checkbox.disabled = true;
                }
                if (quantity) {
                    quantity.disabled = true;
                }
                return;
            }
            visible++;
            if (checkbox) {
                checkbox.disabled = false;
            }
            if (quantity) {
                setQuantityRule(row, rule);
                syncQuantityState(row, false);
            }
            if (text) {
                text.textContent = ruleText(rule);
            }
        }
        );
        if (empty) {
            empty.hidden = Boolean(itemId && visible);
            empty.textContent = !itemId
            ? 'Select a Bookable Item to see its assigned Services and Add-ons.'
            : 'No Services or Add-ons are assigned to this Bookable Item.';
        }
        scheduleInventoryRefresh();
    }
    function inventoryReady() {
        var item = document.getElementById('item_id');
        var date = document.getElementById('booking_date');
        var time = document.getElementById('booking_start_time');
        var duration = document.getElementById('booking_duration');
        return item && item.value && date && date.value && time && time.value && duration && parseInt(duration.value || 0, 10) > 0;
    }
    function scheduleInventoryRefresh() {
        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(refreshInventory, 220);
    }
    function refreshInventory() {
        var table = document.querySelector('[data-wbam-service-table]');
        if (!table) {
            return;
        }
        var rows = Array.prototype.slice.call(table.querySelectorAll('[data-wbam-service-row]')).filter(function (row) {
            return !row.hidden;
        }
        );
        if (!inventoryReady() || !rows.length || !window.WBAMBookings) {
            rows.forEach(function (row) {
                resetInventory(row, 'Select date and time');
            }
            );
            return;
        }
        if (previewController && typeof previewController.abort === 'function') {
            previewController.abort();
        }
        previewController = typeof AbortController !== 'undefined' ? new AbortController() : null;
        rows.forEach(function (row) {
            var remaining = row.querySelector('[data-wbam-service-remaining]');
            var note = row.querySelector('[data-wbam-service-remaining-note]');
            if (remaining) {
                remaining.textContent = WBAMBookings.texts.checking || 'Checking…';
            }
            if (note) {
                note.textContent = '';
            }
        }
        );
        var data = new FormData();
        data.append('action', 'wbam_service_inventory_preview');
        data.append('nonce', WBAMBookings.nonce);
        ['booking_id', 'location_id', 'item_id', 'booking_date', 'booking_start_time', 'booking_duration', 'booking_status'].forEach(function (id) {
            var field = document.getElementById(id) || document.querySelector('[name="' + id + '"]');
            data.append(id, field ? field.value : '');
        }
        );
        rows.forEach(function (row) {
            data.append('service_ids[]', row.dataset.serviceId || '');
        }
        );
        fetch(WBAMBookings.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data,
            signal: previewController ? previewController.signal : undefined
        }
        )
        .then(function (response) {
            return response.json();
        }
        )
        .then(function (response) {
            if (!response || !response.success || !response.data) {
                throw new Error('preview_failed');
            }
            applyInventory(response.data.inventory || []);
        }
        )
        .catch(function (error) {
            if (error && error.name === 'AbortError') {
                return;
            }
            rows.forEach(function (row) {
                resetInventory(row, WBAMBookings.texts.previewFailed || 'Remaining inventory could not be loaded.');
            }
            );
        }
        );
    }
    function applyInventory(lines) {
        var byService = {
        }
        ;
        lines.forEach(function (line) {
            byService[String(line.service_id)] = line;
        }
        );
        document.querySelectorAll('[data-wbam-service-row]').forEach(function (row) {
            if (row.hidden) {
                return;
            }
            var line = byService[String(row.dataset.serviceId || '')];
            if (!line) {
                resetInventory(row, WBAMBookings.texts.unavailable || 'Unavailable');
                return;
            }
            var remaining = row.querySelector('[data-wbam-service-remaining]');
            var note = row.querySelector('[data-wbam-service-remaining-note]');
            var checkbox = row.querySelector('[data-wbam-service-use]');
            var quantity = row.querySelector('[data-wbam-service-quantity]');
            var unlimited = line.remaining_quantity === null;
            var allowed = line.allowed_maximum === null ? null : parseInt(line.allowed_maximum, 10);
            if (remaining) {
                remaining.textContent = unlimited
                ? (WBAMBookings.texts.unlimited || 'Unlimited')
                : String(parseInt(line.remaining_quantity || 0, 10));
            }
            if (note) {
                note.textContent = unlimited
                ? ''
                : formatText(WBAMBookings.texts.reservedOf || '%1$d reserved of %2$d', [parseInt(line.reserved_quantity || 0, 10), parseInt(line.capacity || 0, 10)]);
            }
            if (quantity) {
                if (allowed === null) {
                    var ruleMax = parseInt(quantity.dataset.ruleMax || 0, 10);
                    if (ruleMax > 0) {
                        quantity.max = ruleMax;
                    }  else {
                        quantity.removeAttribute('max');
                    }
                }  else {
                    quantity.max = Math.max(0, allowed);
                }
            }
            if (!line.selectable || allowed === 0) {
                if (checkbox) {
                    checkbox.checked = false;
                    checkbox.disabled = true;
                }
                if (quantity) {
                    quantity.disabled = true;
                    quantity.value = '';
                }
                showQuantityMessage(row, WBAMBookings.texts.soldOut || 'No inventory remains for this period.');
                return;
            }
            if (checkbox) {
                checkbox.disabled = false;
            }
            if (quantity) {
                syncQuantityState(row, false);
                if (!quantity.disabled) clampQuantity(row, true);
            }
            if (allowed !== null) {
                showQuantityMessage(row, formatText(WBAMBookings.texts.bookingMaximum || 'Maximum allowed for this booking: %d', [allowed]));
            }  else {
                showQuantityMessage(row, '');
            }
        }
        );
    }
    document.addEventListener('DOMContentLoaded', function () {
        var option = document.querySelector('[data-wbam-booking-option]');
        var resource = document.getElementById('resource_id');
        var item = document.getElementById('item_id');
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
        ['location_id', 'booking_date', 'booking_start_time', 'booking_duration', 'booking_status'].forEach(function (id) {
            var field = document.getElementById(id);
            if (field) {
                field.addEventListener('change', scheduleInventoryRefresh);
                field.addEventListener('input', scheduleInventoryRefresh);
            }
        }
        );
        document.querySelectorAll('[data-wbam-service-use]').forEach(function (checkbox) {
            checkbox.addEventListener('change', function () {
                var row = checkbox.closest('[data-wbam-service-row]');
                if (row) syncQuantityState(row, checkbox.checked);
            }
            );
        }
        );
        document.querySelectorAll('[data-wbam-service-quantity]').forEach(function (quantity) {
            quantity.addEventListener('input', function () {
                clampQuantity(quantity.closest('[data-wbam-service-row]'), true);
            }
            );
        }
        );
        updateServices();
    }
    );
}
());
/* Core dev70: live Create/Edit booking price summary. */
(function () {
    'use strict';
    var timer = 0;
    var controller = null;
    function field(id) {
        return document.getElementById(id) || document.querySelector('[name="' + id + '"]');
    }
    function money(currency, value) {
        var n = Number(value || 0);
        return String(currency || 'PHP') + ' ' + n.toLocaleString(undefined, {
            minimumFractionDigits:2, maximumFractionDigits:2
        }
        );
    }
    function selectedServices() {
        var out = [];
        document.querySelectorAll('[data-wbam-service-row]').forEach(function (row) {
            if (row.hidden) return;
            var use = row.querySelector('[data-wbam-service-use]');
            var qty = row.querySelector('[data-wbam-service-quantity]');
            if (!use || !use.checked) return;
            out.push({
                service_id: row.dataset.serviceId || '', quantity: qty ? (qty.value || '0') : '0'
            }
            );
        }
        );
        return out;
    }
    function render(data) {
        var total = document.querySelector('[data-wbam-live-total]');
        var card = document.querySelector('[data-wbam-live-price-card]');
        if (!total || !card) return;
        var ready = !!data.ready;
        card.hidden = !ready;
        if (!ready) return;
        var currency = data.currency || 'PHP';
        total.textContent = money(currency, data.grand_total);
        var breakdown = document.querySelector('[data-wbam-live-price-breakdown]');
        var serviceLines = data.service_lines || [];
        card.classList.toggle('wbam-live-price-card--has-addons', serviceLines.length > 0);
        if (breakdown) {
            breakdown.textContent = '';
            if (serviceLines.length > 0) {
                function addLine(label, amount) {
                    var el = document.createElement('div');
                    el.className = 'wbam-live-price-line';
                    var name = document.createElement('span');
                    name.className = 'wbam-live-price-line-name';
                    name.textContent = label;
                    var value = document.createElement('span');
                    value.className = 'wbam-live-price-line-value';
                    value.textContent = '— ' + amount;
                    el.appendChild(name);
                    el.appendChild(value);
                    breakdown.appendChild(el);
                }
                addLine('Base', money(currency, data.base_total));
                serviceLines.forEach(function (line) {
                    addLine(String(line.name || 'Add-on') + ' × ' + String(line.quantity || 0), money(currency, line.line_total));
                }
                );
            }
        }
    }
    function request() {
        if (!window.WBAMBookings || !WBAMBookings.priceNonce || !document.querySelector('[data-wbam-live-total]')) return;
        var item = field('item_id'), duration = field('booking_duration');
        if (!item || !item.value || !duration || !duration.value) {
            render({
                currency:'PHP', base_total:0, service_total:0, grand_total:0, service_lines:[], ready:false
            }
            );
            return;
        }
        if (controller && typeof controller.abort === 'function') controller.abort();
        controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var data = new FormData();
        data.append('action', 'wbam_admin_price_preview');
        data.append('nonce', WBAMBookings.priceNonce);
        ['item_id','location_id','resource_id','resource_option','booking_date','booking_start_time','booking_duration','resource_quantity'].forEach(function (id) {
            var el = field(id);
            data.append(id, el ? el.value : '');
        }
        );
        selectedServices().forEach(function (line, i) {
            data.append('services[' + i + '][service_id]', line.service_id);
            data.append('services[' + i + '][quantity]', line.quantity);
        }
        );
        fetch(WBAMBookings.ajaxUrl, {
            method:'POST', credentials:'same-origin', body:data, signal:controller ? controller.signal : undefined
        }
        )
        .then(function (r) {
            return r.json();
        }
        )
        .then(function (r) {
            if (r && r.success && r.data) render(r.data);
        }
        )
        .catch(function (e) {
            if (!e || e.name !== 'AbortError') {
            }
        }
        );
    }
    function schedule() {
        window.clearTimeout(timer);
        timer = window.setTimeout(request, 80);
    }
    document.addEventListener('DOMContentLoaded', function () {
        if (!document.querySelector('[data-wbam-live-total]')) return;
        ['item_id','booking_duration','booking_start_time','booking_date'].forEach(function (id) {
            var el = field(id);
            if (el) {
                el.addEventListener('change', schedule);
                el.addEventListener('input', schedule);
            }
        }
        );
        document.addEventListener('change', function (event) {
            if (event.target && (event.target.matches('[data-wbam-service-use]') || event.target.matches('[data-wbam-service-quantity]'))) schedule();
        }
        );
        document.addEventListener('input', function (event) {
            if (event.target && event.target.matches('[data-wbam-service-quantity]')) schedule();
        }
        );
        schedule();
    }
    );
}
());
/* Core dev19: Amelia-style Booking View modal. */
(function () {
    'use strict';
    function esc(value) {
        return String(value == null || value === '' ? '—' : value).replace(/[&<>"']/g, function (char) {
            return {
                '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'
            }
            [char];
        }
        );
    }
    function field(label, value, wide) {
        return '<div class="wbam-booking-view-field' + (wide ? ' is-wide' : '') + '"><span>' + esc(label) + '</span><strong>' + esc(value) + '</strong></div>';
    }
    function totalField(value) {
        return '<div class="wbam-booking-view-field wbam-booking-view-total"><span>Total</span><strong>' + esc(value) + '</strong></div>';
    }
    function emailField(data) {
        var html = '<div class="wbam-booking-view-field"><span>Email</span><strong>' + esc(data.email) + '</strong>';
        if (data.booked_by_admin) html += '<small class="wbam-booked-by-admin">Booked by Admin</small>';
        html += '</div>';
        return html;
    }
    function optionalField(label, value, wide) {
        var text = String(value == null ? '' : value).trim();
        if (!text || text === '—') return '';
        return field(label, text, wide);
    }
    function servicesField(data) {
        var lines = Array.isArray(data.service_lines) ? data.service_lines : [];
        if (!lines.length) {
            var fallback = String(data.services == null ? '' : data.services).trim();
            if (!fallback || fallback === '—') return '';
            return field('Services & Add-ons', fallback, true);
        }
        var html = '<div class="wbam-booking-view-field is-wide wbam-booking-view-services"><span>Services & Add-ons</span><div class="wbam-booking-view-services__list">';
        lines.forEach(function (line) {
            html += '<strong>' + esc(line) + '</strong>';
        }
        );
        html += '</div></div>';
        return html;
    }
    function statusField(data) {
        if (data.status_locked) {
            return '<div class="wbam-booking-view-field wbam-booking-status-editor is-locked"><span>Status</span><strong>' + esc(data.status || 'Completed') + '</strong><small>Completed bookings are historical and cannot be changed.</small></div>';
        }
        var options = data.status_options || {
        }
        ;
        var html = '<div class="wbam-booking-view-field wbam-booking-status-editor"><span>Status</span><div class="wbam-booking-status-editor__row"><div class="wbam-select-wrap"><select data-wbam-view-status>';
        Object.keys(options).forEach(function (key) {
            var disabled = key === 'revised_waiting_payment' ? ' disabled' : '';
            html += '<option value="' + esc(key) + '"' + (key === data.status_key ? ' selected' : '') + disabled + '>' + esc(options[key]) + '</option>';
        }
        );
        html += '</select></div><button type="button" class="button button-primary wbam-quick-status-confirm" data-wbam-confirm-cancel hidden>Confirm Cancellation</button></div><small data-wbam-status-message></small></div>';
        return html;
    }
    function paymentField(data) {
        var html = '<div class="wbam-booking-view-field is-wide wbam-booking-payment-card wbam-payment-state-' + esc(data.status_key || 'booking_received') + '"><span>Payment</span><strong data-wbam-payment-summary>' + esc(data.payment) + '</strong>';
        if (data.can_record_payment) {
            var methods = data.payment_methods || {
                manual:'Manual'
            }
            ;
            var methodOptions = '';
            Object.keys(methods).forEach(function(key){
                methodOptions += '<option value="' + esc(key) + '">' + esc(methods[key]) + '</option>';
            }
            );
            html += '<div class="wbam-offline-payment-form" data-wbam-offline-payment-form hidden>' +
            '<label><span>Amount</span><div class="wbam-payment-amount-row"><input type="number" min="0.01" step="0.01" value="" placeholder="0.00" data-wbam-payment-amount><em>' + esc(data.payment_currency || 'PHP') + '</em></div></label>' +
            '<label><span>Method</span><div class="wbam-select-wrap"><select data-wbam-payment-method>' + methodOptions + '</select></div></label>' +
            '<label><span>Payment reference</span><input type="text" data-wbam-payment-reference></label>' +
            '<label class="is-wide"><span>Note</span><textarea rows="2" data-wbam-payment-note></textarea></label>' +
            '<div class="wbam-offline-payment-actions is-wide"><button type="button" class="button button-primary" data-wbam-save-payment>Record Payment</button><small data-wbam-payment-message></small></div></div>';
        }
        html += '</div>';
        return html;
    }
    function updateQuickActionUI(modal) {
        if (!modal) return;
        var data = modal._wbamBookingData || {
        }
        ;
        var select = modal.querySelector('[data-wbam-view-status]');
        var cancel = modal.querySelector('[data-wbam-confirm-cancel]');
        var paymentForm = modal.querySelector('[data-wbam-offline-payment-form]');
        var paymentButton = modal.querySelector('[data-wbam-save-payment]');
        if (!select) return;
        var target = select.value;
        if (cancel) cancel.hidden = target !== 'cancelled' || data.status_key === 'cancelled';
        if (paymentForm) {
            var showPayment = (target === 'partial_payment' || target === 'paid') && data.can_record_payment;
            paymentForm.hidden = !showPayment;
            if (showPayment) {
                var amount = paymentForm.querySelector('[data-wbam-payment-amount]');
                if (amount) {
                    if (target === 'paid') amount.value = Number(data.payment_balance_value || 0).toFixed(2);
                    else if (!amount.dataset.wbamTouched) amount.value = '';
                }
                if (paymentButton) paymentButton.textContent = 'Record Payment';
            }
        }
    }
    function updatePaymentStatusBadge(modal, data) {
        if (!modal) return;
        var badge = modal.querySelector('[data-wbam-payment-status-badge]');
        if (!badge) return;
        data = data || modal._wbamBookingData || {
        }
        ;
        var key = String(data.status_key || '');
        var label = String(data.status || '');
        if (!label) {
            badge.hidden = true;
            return;
        }
        badge.textContent = label;
        badge.className = 'wbam-booking-payment-status-badge wbam-payment-state-' + key;
        badge.hidden = false;
    }
    function modalBodyHtml(data) {
        return '<div class="wbam-booking-view-grid">' +
        field('Customer', data.customer) + emailField(data) +
        optionalField('Phone', data.phone) + statusField(data) +
        paymentField(data) +
        field('Location', data.location) + field('Bookable Item', data.item) +
        field('Date & Time', data.period) + field('Duration', data.duration) +
        servicesField(data) + field('Base', data.base) + totalField(data.total) +
        optionalField('Address', data.address, true) + optionalField('Booking Notes', data.notes, true) +
        '</div>';
    }
    function syncRow(modal, updated) {
        var row = modal && modal._wbamBookingRow;
        if (!row) return;
        row.setAttribute('data-booking', JSON.stringify(updated));
        var badge = row.querySelector('.wbam-booking-status');
        if (badge) {
            badge.textContent = updated.status;
            badge.className = 'wbam-booking-status wbam-booking-status-' + updated.status_key;
        }
    }
    function openModal(trigger) {
        var row = trigger.closest('[data-wbam-booking-row]');
        var modal = document.querySelector('[data-wbam-booking-modal]');
        if (!row || !modal) return;
        var data;
        try {
            data = JSON.parse(row.getAttribute('data-booking') || '{}');
        }  catch (e) {
            return;
        }
        var title = modal.querySelector('[data-wbam-view-reference]');
        var body = modal.querySelector('[data-wbam-booking-modal-body]');
        modal._wbamBookingData = data;
        modal._wbamBookingRow = row;
        if (title) title.textContent = data.reference || 'Booking';
        if (body) body.innerHTML = modalBodyHtml(data);
        updatePaymentStatusBadge(modal, data);
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('wbam-modal-open');
        updateQuickActionUI(modal);
        var close = modal.querySelector('.wbam-booking-view-modal__close');
        if (close) close.focus();
    }
    function closeModal(modal) {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('wbam-modal-open');
    }
    document.addEventListener('click', function (event) {
        var view = event.target.closest('[data-wbam-booking-view]');
        if (view) {
            if (window.WBAMBookings && WBAMBookings.viewModalEnabled === false) {
                var row = view.closest('[data-wbam-booking-row]');
                var data = {
                }
                ;
                try {
                    data = JSON.parse((row && row.getAttribute('data-booking')) || '{}');
                }  catch (e) {
                }
                if (data.edit_url) {
                    window.location.href = data.edit_url;
                }
                return;
            }
            event.preventDefault();
            openModal(view);
            return;
        }
        var statusSelect = event.target.closest('[data-wbam-view-status]');
        if (statusSelect) {
            updateQuickActionUI(statusSelect.closest('[data-wbam-booking-modal]'));
            return;
        }
        var confirmCancel = event.target.closest('[data-wbam-confirm-cancel]');
        if (confirmCancel) {
            event.preventDefault();
            var modal = confirmCancel.closest('[data-wbam-booking-modal]');
            var message = modal && modal.querySelector('[data-wbam-status-message]');
            var data = modal && modal._wbamBookingData;
            if (!modal || !data || !window.WBAMBookings) return;
            confirmCancel.disabled = true;
            if (message) message.textContent = 'Cancelling…';
            var form = new FormData();
            form.append('action','wbam_quick_booking_status');
            form.append('nonce',WBAMBookings.statusNonce);
            form.append('booking_id',String(data.id||0));
            form.append('booking_status','cancelled');
            fetch(WBAMBookings.ajaxUrl,{
                method:'POST',credentials:'same-origin',body:form
            }
            ).then(function(r){
                return r.json();
            }
            ).then(function(res){
                if(!res||!res.success||!res.data||!res.data.booking) throw new Error((res&&res.data&&res.data.message)||'Booking could not be cancelled.');
                var updated=res.data.booking;
                modal._wbamBookingData=updated;
                syncRow(modal, updated);
                var body=modal.querySelector('[data-wbam-booking-modal-body]');
                if(body) body.innerHTML=modalBodyHtml(updated);
                updatePaymentStatusBadge(modal, updated);
                updateQuickActionUI(modal);
                document.dispatchEvent(new CustomEvent('wbam:booking-status-updated'));
                window.wbamDispatchStatusEmails(updated.id||data.id||0,updated.status_key||'cancelled');
            }
            ).catch(function(err){
                if(message){
                    message.textContent=err.message||'Booking could not be cancelled.';
                    message.classList.add('is-error');
                }
            }
            ).finally(function(){
                confirmCancel.disabled=false;
            }
            );
            return;
        }
        var savePayment = event.target.closest('[data-wbam-save-payment]');
        if (savePayment) {
            event.preventDefault();
            var modal = savePayment.closest('[data-wbam-booking-modal]');
            var data = modal && modal._wbamBookingData;
            var paymentForm = savePayment.closest('[data-wbam-offline-payment-form]');
            var message = paymentForm && paymentForm.querySelector('[data-wbam-payment-message]');
            if (!modal || !data || !paymentForm || !window.WBAMBookings) return;
            var amount = paymentForm.querySelector('[data-wbam-payment-amount]');
            var method = paymentForm.querySelector('[data-wbam-payment-method]');
            var reference = paymentForm.querySelector('[data-wbam-payment-reference]');
            var note = paymentForm.querySelector('[data-wbam-payment-note]');
            savePayment.disabled = true;
            if (message) {
                message.textContent = 'Recording…';
                message.className = '';
            }
            var form = new FormData();
            form.append('action','wbam_quick_record_payment');
            form.append('nonce',WBAMBookings.paymentNonce);
            form.append('booking_id',String(data.id||0));
            form.append('payment_amount', amount ? amount.value : '0');
            form.append('payment_method', method ? method.value : 'manual');
            form.append('payment_reference', reference ? reference.value : '');
            form.append('payment_note', note ? note.value : '');
            fetch(WBAMBookings.ajaxUrl,{
                method:'POST',credentials:'same-origin',body:form
            }
            ).then(function(r){
                return r.json();
            }
            ).then(function(res){
                if(!res||!res.success||!res.data||!res.data.booking) throw new Error((res&&res.data&&res.data.message)||'Payment could not be recorded.');
                var updated=res.data.booking;
                modal._wbamBookingData=updated;
                syncRow(modal, updated);
                var body=modal.querySelector('[data-wbam-booking-modal-body]');
                if(body) body.innerHTML=modalBodyHtml(updated);
                updatePaymentStatusBadge(modal, updated);
                updateQuickActionUI(modal);
                document.dispatchEvent(new CustomEvent('wbam:booking-status-updated'));
                window.wbamDispatchStatusEmails(updated.id||data.id||0,updated.status_key||'paid');
            }
            ).catch(function(err){
                if(message){
                    message.textContent=err.message||'Payment could not be recorded.';
                    message.classList.add('is-error');
                }
            }
            ).finally(function(){
                savePayment.disabled=false;
            }
            );
            return;
        }
        var close = event.target.closest('[data-wbam-booking-close]');
        if (close) {
            var modal = close.closest('[data-wbam-booking-modal]');
            if (modal) closeModal(modal);
        }
    }
    );
    document.addEventListener('change', function (event) {
        var select = event.target.closest && event.target.closest('[data-wbam-view-status]');
        if (select) updateQuickActionUI(select.closest('[data-wbam-booking-modal]'));
    }
    );
    document.addEventListener('input', function (event) {
        if (event.target.matches && event.target.matches('[data-wbam-payment-amount]')) event.target.dataset.wbamTouched = '1';
    }
    );
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        var modal = document.querySelector('[data-wbam-booking-modal]:not([hidden])');
        if (modal) closeModal(modal);
    }
    );
}
)();
/* WBAM Core dev20: admin Date -> available Duration -> available Time picker. */
(function(){
    'use strict';
    function byId(id){
        return document.getElementById(id);
    }
    function opt(select,value,label){
        var o=document.createElement('option');
        o.value=String(value);
        o.textContent=label;
        select.appendChild(o);
    }
    function reset(select,label){
        if(!select)return;
        select.innerHTML='';
        opt(select,'',label);
        select.value='';
        select.disabled=true;
    }
    function payload(mode){
        var f=new FormData();
        f.append('action','wbam_admin_schedule_options');
        f.append('nonce',WBAMBookings.scheduleNonce);
        f.append('mode',mode);
        ['booking_id','location_id','item_id','resource_id','resource_option','booking_date','booking_duration','resource_quantity'].forEach(function(id){
            var el=byId(id)||document.querySelector('[name="'+id+'"]');
            f.append(id,el?el.value:'');
        }
        );
        return f;
    }
    function request(mode){
        return fetch(WBAMBookings.ajaxUrl,{
            method:'POST',credentials:'same-origin',body:payload(mode)
        }
        ).then(function(r){
            return r.json();
        }
        ).then(function(res){
            if(!res||!res.success)throw new Error((res&&res.data&&res.data.message)||'Availability could not be loaded.');
            return res.data||{
            }
            ;
        }
        );
    }
    function init(){
        if(!window.WBAMBookings||!WBAMBookings.scheduleNonce)return;
        var date=byId('booking_date'),dur=byId('booking_duration'),time=byId('booking_start_time'),item=byId('item_id'),loc=byId('location_id'),resource=byId('resource_id'),option=byId('resource_option'),qty=byId('resource_quantity'),help=document.querySelector('[data-wbam-schedule-help]'),spinner=document.querySelector('[data-wbam-schedule-spinner]');
        if(!date||!dur||!time)return;
        var initialDuration=dur.getAttribute('data-current')||dur.value||'', initialTime=time.getAttribute('data-current')||time.value||'', loading=0;
        function busy(on){
            loading+=on?1:-1;
            loading=Math.max(0,loading);
            if(spinner)spinner.classList.toggle('is-active',loading>0);
        }
        function admin24(value){
            var m=String(value||'').match(/^(\d{1,2}):(\d{2})\s*([ap]m)?$/i);
            if(!m)return String(value||'');
            var h=parseInt(m[1],10),min=m[2],ap=(m[3]||'').toLowerCase();
            if(ap){
                if(ap==='pm'&&h<12)h+=12;
                if(ap==='am'&&h===12)h=0;
            }
            return String(h).padStart(2,'0')+':'+min;
        }
        function admin24Range(slot){
            if(slot&&slot.start&&slot.end)return String(slot.start)+' – '+String(slot.end);
            var label=String((slot&&(slot.range_label||slot.label))||'');
            var parts=label.split(/\s*[–-]\s*/);
            if(parts.length===2)return admin24(parts[0])+' – '+admin24(parts[1]);
            return label;
        }
        function loadTimes(preferred){
            var value=dur.value;
            if(!date.value||!item||!item.value||!value){
                reset(time,'Select available time');
                if(help)help.textContent='Select a date and duration to load available time blocks.';
                return Promise.resolve();
            }
            reset(time,'Loading available times…');
            busy(true);
            return request('times').then(function(data){
                reset(time,'Select available time');
                (data.slots||[]).forEach(function(slot){
                    opt(time,slot.value,admin24Range(slot)||slot.value);
                }
                );
                time.disabled=!(data.slots||[]).length;
                if(preferred&&Array.prototype.some.call(time.options,function(o){
                    return o.value===preferred;
                }
                ))time.value=preferred;
                if(help)help.textContent=(data.slots||[]).length?'Only complete available time blocks are shown.':'No available time remains for this date and duration.';
            }
            ).catch(function(){
                reset(time,'No available time');
                if(help)help.textContent='Available times could not be loaded.';
            }
            ).finally(function(){
                busy(false);
            }
            );
        }
        function loadDurations(preferredDuration,preferredTime){
            if(!date.value||!item||!item.value){
                reset(dur,'Select available duration');
                reset(time,'Select available time');
                return Promise.resolve();
            }
            reset(dur,'Loading available durations…');
            reset(time,'Select available time');
            busy(true);
            return request('durations').then(function(data){
                reset(dur,'Select available duration');
                (data.durations||[]).forEach(function(d){
                    opt(dur,d.value,d.label);
                }
                );
                dur.disabled=!(data.durations||[]).length;
                if(preferredDuration&&Array.prototype.some.call(dur.options,function(o){
                    return o.value===String(preferredDuration);
                }
                ))dur.value=String(preferredDuration);
                if(help)help.textContent=(data.durations||[]).length?'Choose an available duration, then WBAM will load the available time blocks.':'No duration has a complete available time block on this date.';
                if(dur.value)return loadTimes(preferredTime||'');
            }
            ).catch(function(){
                reset(dur,'No available duration');
                if(help)help.textContent='Available durations could not be loaded.';
            }
            ).finally(function(){
                busy(false);
            }
            );
        }
        function resetScheduleAndLoad(){
            initialDuration='';
            initialTime='';
            loadDurations('','');
        }
        date.addEventListener('change',function(){
            loadDurations('','');
        }
        );
        dur.addEventListener('change',function(){
            loadTimes('');
        }
        );
        [item,loc,resource,option,qty].forEach(function(el){
            if(el)el.addEventListener('change',function(){
                if(date.value)resetScheduleAndLoad();
            }
            );
        }
        );
        if(date.value&&item&&item.value){
            loadDurations(initialDuration,initialTime);
        } else{
            reset(dur,'Select available duration');
            reset(time,'Select available time');
        }
    }
    document.addEventListener('DOMContentLoaded',init);
}
)();
/* WBAM Core dev37: AJAX filters, created-date filtering, sorting, and reusable date ranges. */
(function () {
    'use strict';
    function initFloatingTooltips() {
        var tip = document.createElement('div');
        tip.className = 'wbam-floating-tooltip';
        tip.setAttribute('role', 'tooltip');
        document.body.appendChild(tip);
        var active = null;
        function position(trigger) {
            if (!trigger || !tip.classList.contains('is-visible')) return;
            var rect = trigger.getBoundingClientRect();
            var margin = 10;
            var viewportPadding = 8;
            var tipRect = tip.getBoundingClientRect();
            var left = rect.left + (rect.width / 2) - (tipRect.width / 2);
            left = Math.max(viewportPadding, Math.min(left, window.innerWidth - tipRect.width - viewportPadding));
            var top = rect.top - tipRect.height - margin;
            var below = top < viewportPadding;
            if (below) top = rect.bottom + margin;
            var arrowLeft = (rect.left + rect.width / 2) - left;
            arrowLeft = Math.max(12, Math.min(arrowLeft, tipRect.width - 12));
            tip.style.left = Math.round(left) + 'px';
            tip.style.top = Math.round(top) + 'px';
            tip.style.setProperty('--wbam-tooltip-arrow-left', Math.round(arrowLeft) + 'px');
            tip.classList.toggle('is-below', below);
        }
        function show(trigger) {
            var text = trigger && trigger.getAttribute('data-tooltip');
            if (!text) return;
            active = trigger;
            tip.textContent = text;
            tip.classList.add('is-visible');
            position(trigger);
        }
        function hide(trigger) {
            if (trigger && active && trigger !== active) return;
            active = null;
            tip.classList.remove('is-visible', 'is-below');
        }
        document.addEventListener('mouseover', function (e) {
            var trigger = e.target.closest('.wbam-instant-tooltip[data-tooltip]');
            if (trigger) show(trigger);
        }
        );
        document.addEventListener('mouseout', function (e) {
            var trigger = e.target.closest('.wbam-instant-tooltip[data-tooltip]');
            if (trigger && (!e.relatedTarget || !trigger.contains(e.relatedTarget))) hide(trigger);
        }
        );
        document.addEventListener('focusin', function (e) {
            var trigger = e.target.closest('.wbam-instant-tooltip[data-tooltip]');
            if (trigger) show(trigger);
        }
        );
        document.addEventListener('focusout', function (e) {
            var trigger = e.target.closest('.wbam-instant-tooltip[data-tooltip]');
            if (trigger) hide(trigger);
        }
        );
        window.addEventListener('scroll', function () {
            if (active) position(active);
        }
        , true);
        window.addEventListener('resize', function () {
            if (active) position(active);
        }
        );
    }
    function initBookingFilters() {
        var form = document.querySelector('[data-wbam-booking-filters]');
        var tbody = document.querySelector('[data-wbam-booking-rows]');
        if (!form || !tbody || !window.WBAMBookings || !WBAMBookings.filterNonce) return;
        var tabs = document.querySelector('[data-wbam-status-tabs]');
        var statusInput = form.querySelector('[data-wbam-status-input]');
        var sortInput = form.querySelector('[data-wbam-sort-input]');
        var orderInput = form.querySelector('[data-wbam-order-input]');
        var pageInput = form.querySelector('[data-wbam-page-input]');
        var perPage = document.querySelector('[data-wbam-per-page]');
        var pagination = document.querySelector('[data-wbam-pagination]');
        var search = form.querySelector('[name="booking_search"]');
        var spinner = form.querySelector('[data-wbam-filter-spinner]');
        var clear = form.querySelector('[data-wbam-clear-filters]');
        var debounce = null;
        var controller = null;
        function isoDate(date) {
            return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
        }
        function parseIso(value) {
            var m = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
            return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
        }
        function prettyDate(value) {
            var d = parseIso(value);
            if (!d) return '';
            return d.toLocaleDateString(undefined, {
                day:'numeric', month:'long', year:'numeric'
            }
            );
        }
        function setBusy(on) {
            if (spinner) spinner.classList.toggle('is-active', !!on);
            form.classList.toggle('is-loading', !!on);
        }
        function formPayload() {
            var data = new FormData(form);
            data.append('action', 'wbam_filter_bookings');
            data.append('nonce', WBAMBookings.filterNonce);
            return data;
        }
        function syncUrl() {
            if (!window.history || !window.history.replaceState) return;
            var params = new URLSearchParams();
            params.set('page', 'wbam-bookings');
            params.set('tab', 'all');
            new FormData(form).forEach(function(value,key){
                if (key !== 'page' && key !== 'tab' && String(value) !== '' && String(value) !== '0') params.set(key,String(value));
            }
            );
            window.history.replaceState({
            }
            , '', window.location.pathname + '?' + params.toString());
        }
        function updateCounts(counts) {
            if (!tabs || !counts) return;
            tabs.querySelectorAll('[data-wbam-status-count]').forEach(function(el){
                var key=el.getAttribute('data-wbam-status-count');
                if (!Object.prototype.hasOwnProperty.call(counts,key)) return;
                var count=Number(counts[key] || 0);
                el.textContent=String(count);
                var tab=el.closest('.wbam-booking-status-tab');
                if (tab && key !== 'all') tab.hidden = count <= 0;
            }
            );
        }
        function updateSortIcons() {
            document.querySelectorAll('[data-wbam-sort]').forEach(function(btn){
                var icon=btn.querySelector('.dashicons');
                if(!icon) return;
                icon.className='dashicons ';
                if(btn.getAttribute('data-wbam-sort')===sortInput.value){
                    icon.className += orderInput.value==='ASC' ? 'dashicons-arrow-up-alt2' : 'dashicons-arrow-down-alt2';
                    btn.classList.add('is-active');
                } else{
                    icon.className += 'dashicons-sort';
                    btn.classList.remove('is-active');
                }
            }
            );
        }
        function refresh() {
            if (controller && controller.abort) controller.abort();
            controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            setBusy(true);
            fetch(WBAMBookings.ajaxUrl, {
                method:'POST', credentials:'same-origin', body:formPayload(), signal:controller ? controller.signal : undefined
            }
            )
            .then(function(r){
                return r.json();
            }
            )
            .then(function(res){
                if(!res || !res.success || !res.data) throw new Error('filter_failed');
                tbody.innerHTML=res.data.rows || '';
                if(pagination && typeof res.data.pagination==='string') pagination.innerHTML=res.data.pagination;
                if(pageInput && res.data.page) pageInput.value=String(res.data.page);
                updateCounts(res.data.counts || {
                }
                );
                updateSortIcons();
                syncUrl();
            }
            )
            .catch(function(err){
                if(err && err.name==='AbortError') return;
            }
            )
            .finally(function(){
                setBusy(false);
            }
            );
        }
        function resetPage(){
            if(pageInput) pageInput.value='1';
        }
        function scheduleRefresh(){
            resetPage();
            window.clearTimeout(debounce);
            debounce=window.setTimeout(refresh,280);
        }
        if (tabs) tabs.addEventListener('click', function(e){
            var button=e.target.closest('[data-status]');
            if(!button) return;
            tabs.querySelectorAll('[data-status]').forEach(function(tab){
                tab.classList.remove('is-active');
            }
            );
            button.classList.add('is-active');
            statusInput.value=button.getAttribute('data-status') || '';
            resetPage();
            if(statusInput.value==='upcoming'){
                sortInput.value='booking_date';
                orderInput.value='ASC';
            }  else if(!statusInput.value){
                sortInput.value='created';
                orderInput.value='DESC';
            }
            updateSortIcons();
            refresh();
        }
        );
        form.querySelectorAll('select').forEach(function(select){
            select.addEventListener('change', function(){
                resetPage();
                refresh();
            }
            );
        }
        );
        if(perPage) perPage.addEventListener('change', function(){
            resetPage();
            var hidden=form.querySelector('[name=booking_per_page]');
            if(!hidden){
                hidden=document.createElement('input');
                hidden.type='hidden';
                hidden.name='booking_per_page';
                form.appendChild(hidden);
            }
            hidden.value=perPage.value;
            refresh();
        }
        );
        if(pagination) pagination.addEventListener('click', function(e){
            var b=e.target.closest('[data-wbam-page]');
            if(!b||b.disabled)return;
            if(pageInput)pageInput.value=b.getAttribute('data-wbam-page')||'1';
            refresh();
        }
        );
        if(search) search.addEventListener('input', scheduleRefresh);
        form.addEventListener('submit', function(e){
            e.preventDefault();
            refresh();
        }
        );
        document.querySelector('.wbam-bookings-table thead').addEventListener('click', function(e){
            var btn=e.target.closest('[data-wbam-sort]');
            if(!btn) return;
            var key=btn.getAttribute('data-wbam-sort');
            if(sortInput.value===key) orderInput.value=orderInput.value==='ASC' ? 'DESC' : 'ASC';
            else {
                sortInput.value=key;
                orderInput.value = key==='created' ? 'DESC' : 'ASC';
            }
            resetPage();
            updateSortIcons();
            refresh();
        }
        );
        function bindRange(range) {
            var trigger=range.querySelector('[data-wbam-range-trigger]');
            var popover=range.querySelector('[data-wbam-range-popover]');
            var label=range.querySelector('[data-wbam-range-label]');
            var from=range.querySelector('[data-wbam-range-from]');
            var to=range.querySelector('[data-wbam-range-to]');
            var emptyLabel=range.getAttribute('data-range-empty-label') || 'All dates';
            var draftStart='';
            var viewMonth=null;
            function updateLabel(){
                if(from.value && to.value){
                    label.textContent = from.value===to.value ? prettyDate(from.value) : prettyDate(from.value)+' - '+prettyDate(to.value);
                } else if(from.value) label.textContent=prettyDate(from.value);
                else label.textContent=emptyLabel;
            }
            function inRange(value,a,b){
                return a&&b&&value>=a&&value<=b;
            }
            function render(){
                var base=viewMonth || parseIso(from.value) || new Date();
                base=new Date(base.getFullYear(),base.getMonth(),1);
                viewMonth=base;
                var year=base.getFullYear(),month=base.getMonth(),first=(base.getDay()+6)%7,days=new Date(year,month+1,0).getDate(),prevDays=new Date(year,month,0).getDate();
                var a=draftStart || from.value,b=draftStart ? '' : to.value;
                var html='<div class="wbam-range-calendar"><div class="wbam-range-calendar__head"><button type="button" data-range-prev aria-label="Previous month">‹</button><strong>'+base.toLocaleDateString(undefined,{
                    month:'long',year:'numeric'
                }
                )+'</strong><button type="button" data-range-next aria-label="Next month">›</button></div><div class="wbam-range-calendar__week"><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span><span>Sun</span></div><div class="wbam-range-calendar__days">';
                for(var cell=0;
                cell<42;
                cell++){
                    var day=cell-first+1,d,out=false;
                    if(day<1){
                        d=new Date(year,month-1,prevDays+day);
                        out=true;
                    } else if(day>days){
                        d=new Date(year,month+1,day-days);
                        out=true;
                    } else d=new Date(year,month,day);
                    var value=isoDate(d),cls='wbam-range-day';
                    if(out)cls+=' is-outside';
                    if(value===a)cls+=' is-start';
                    if(value===b)cls+=' is-end';
                    if(inRange(value,a,b))cls+=' is-range';
                    html+='<button type="button" class="'+cls+'" data-range-date="'+value+'">'+d.getDate()+'</button>';
                }
                html+='</div><div class="wbam-range-calendar__footer"><button type="button" class="button-link" data-range-clear>Clear dates</button><span>Select start and end date</span></div></div>';
                popover.innerHTML=html;
            }
            trigger.addEventListener('click',function(e){
                e.preventDefault();
                e.stopPropagation();
                var opening=popover.hidden;
                popover.hidden=!opening;
                if(opening){
                    draftStart='';
                    viewMonth=parseIso(from.value)||new Date();
                    render();
                }
            }
            );
            popover.addEventListener('click',function(e){
                e.stopPropagation();
                var prev=e.target.closest('[data-range-prev]'),next=e.target.closest('[data-range-next]'),day=e.target.closest('[data-range-date]'),clr=e.target.closest('[data-range-clear]');
                if(prev){
                    viewMonth=new Date(viewMonth.getFullYear(),viewMonth.getMonth()-1,1);
                    render();
                    return;
                }
                if(next){
                    viewMonth=new Date(viewMonth.getFullYear(),viewMonth.getMonth()+1,1);
                    render();
                    return;
                }
                if(clr){
                    from.value='';
                    to.value='';
                    draftStart='';
                    updateLabel();
                    popover.hidden=true;
                    refresh();
                    return;
                }
                if(day){
                    var value=day.getAttribute('data-range-date');
                    if(!draftStart){
                        // First click is draft-only: highlight the start date, but do not
                        // change the active filter or run AJAX until an end date is chosen.
                        draftStart=value;
                        render();
                    } else{
                        var a=draftStart,b=value;
                        if(b<a){
                            var t=a;
                            a=b;
                            b=t;
                        }
                        from.value=a;
                        to.value=b;
                        draftStart='';
                        updateLabel();
                        popover.hidden=true;
                        refresh();
                    }
                }
            }
            );
            document.addEventListener('click',function(e){
                if(!range.contains(e.target))popover.hidden=true;
            }
            );
            updateLabel();
            return function(){
                from.value='';
                to.value='';
                draftStart='';
                updateLabel();
            }
            ;
        }
        var rangeResetters=[];
        form.querySelectorAll('[data-wbam-date-range]').forEach(function(range){
            rangeResetters.push(bindRange(range));
        }
        );
        if(clear) clear.addEventListener('click',function(){
            form.reset();
            statusInput.value='upcoming';
            sortInput.value='booking_date';
            orderInput.value='ASC';
            rangeResetters.forEach(function(reset){
                reset();
            }
            );
            if(tabs) tabs.querySelectorAll('[data-status]').forEach(function(tab){
                tab.classList.toggle('is-active',tab.getAttribute('data-status')==='upcoming');
            }
            );
            updateSortIcons();
            refresh();
        }
        );
        updateSortIcons();
        document.addEventListener('wbam:booking-status-updated',refresh);
    }
    document.addEventListener('DOMContentLoaded',function(){
        initFloatingTooltips();
        initBookingFilters();
    }
    );
}
)();
/* WBAM Core dev47: Booking Calendar month/week/day views. */
(function(){
    'use strict';
    function pad(n){
        return String(n).padStart(2,'0');
    }
    function dayStart(d){
        return new Date(d.getFullYear(),d.getMonth(),d.getDate());
    }
    function addDays(d,n){
        var x=new Date(d);
        x.setDate(x.getDate()+n);
        return x;
    }
    function monday(d){
        var x=dayStart(d),w=x.getDay();
        return addDays(x,w===0?-6:1-w);
    }
    function sameDay(a,b){
        return a.getFullYear()===b.getFullYear()&&a.getMonth()===b.getMonth()&&a.getDate()===b.getDate();
    }
    function esc(v){
        return String(v==null?'':v).replace(/[&<>"']/g,function(c){
            return {
                '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'
            }
            [c];
        }
        );
    }
    function time(d){
        return d.toLocaleTimeString([], {
            hour:'numeric',minute:'2-digit'
        }
        ).replace(' ','');
    }
    function init(root){
        var events=[];
        try{
            events=JSON.parse(root.getAttribute('data-events')||'[]');
        } catch(e){
        }
        events=events.map(function(e){
            e.startDate=new Date(Number(e.start));
            e.endDate=new Date(Number(e.end));
            return e;
        }
        );
        var state={
            view:'month',date:dayStart(new Date()),location:'0',item:'0',status:'default'
        }
        ;
        var canvas=root.querySelector('[data-cal-canvas]'),title=root.querySelector('[data-cal-title]');
        function filtered(){
            return events.filter(function(e){
                if(state.location!=='0'&&String(e.locationId)!==state.location)return false;
                if(state.item!=='0'&&String(e.itemId)!==state.item)return false;
                if(state.status==='default'&&e.status==='cancelled')return false;
                if(state.status!=='default'&&state.status!=='all'&&e.status!==state.status)return false;
                return true;
            }
            );
        }
        function eventHtml(e,compact){
            var json=esc(JSON.stringify(e.view||{
            }
            ));
            return '<div class="wbam-cal-event wbam-cal-status-'+esc(e.status)+'" data-wbam-booking-row data-booking="'+json+'"><button type="button" data-wbam-booking-view><strong>'+esc(e.reference)+'</strong><span>'+esc(time(e.startDate))+(compact?'':' · '+esc(e.item))+'</span></button></div>';
        }
        function titleText(){
            if(state.view==='month')return state.date.toLocaleDateString(undefined,{
                month:'long',year:'numeric'
            }
            );
            if(state.view==='week'){
                var s=monday(state.date),e=addDays(s,6);
                return s.toLocaleDateString(undefined,{
                    month:'short',day:'numeric'
                }
                )+' – '+e.toLocaleDateString(undefined,{
                    month:'short',day:'numeric',year:'numeric'
                }
                );
            }
            return state.date.toLocaleDateString(undefined,{
                weekday:'long',month:'long',day:'numeric',year:'numeric'
            }
            );
        }
        function monthView(list){
            var y=state.date.getFullYear(),m=state.date.getMonth(),first=new Date(y,m,1),offset=(first.getDay()+6)%7,start=addDays(first,-offset);
            var html='<div class="wbam-cal-month"><div class="wbam-cal-weekhead">'+['Mon','Tue','Wed','Thu','Fri','Sat','Sun'].map(function(x){
                return '<span>'+x+'</span>';
            }
            ).join('')+'</div><div class="wbam-cal-monthgrid">';
            for(var i=0;
            i<42;
            i++){
                var d=addDays(start,i),outside=d.getMonth()!==m,today=sameDay(d,new Date());
                var dayEvents=list.filter(function(e){
                    return sameDay(e.startDate,d);
                }
                );
                html+='<div class="wbam-cal-day'+(outside?' is-outside':'')+(today?' is-today':'')+'"><div class="wbam-cal-daynum">'+d.getDate()+'</div><div class="wbam-cal-dayevents">';
                dayEvents.forEach(function(e,idx){
                    html+='<div class="wbam-cal-event-wrap'+(idx>=4?' is-overflow':'')+'">'+eventHtml(e,true)+'</div>';
                }
                );
                if(dayEvents.length>4)html+='<button type="button" class="wbam-cal-more" data-cal-more aria-expanded="false">+'+(dayEvents.length-4)+' more</button>';
                html+='</div></div>';
            }
            return html+'</div></div>';
        }
        function weekView(list){
            var start=monday(state.date);
            var days=[];
            for(var i=0;
            i<7;
            i++)days.push(addDays(start,i));
            var html='<div class="wbam-cal-week"><div class="wbam-cal-week-cols">';
            days.forEach(function(d){
                var dayEvents=list.filter(function(e){
                    return sameDay(e.startDate,d);
                }
                ).sort(function(a,b){
                    return a.start-b.start;
                }
                );
                html+='<div class="wbam-cal-week-day'+(sameDay(d,new Date())?' is-today':'')+'"><div class="wbam-cal-week-date"><strong>'+d.toLocaleDateString(undefined,{
                    weekday:'short'
                }
                )+'</strong><span>'+d.getDate()+'</span></div><div class="wbam-cal-week-events">';
                dayEvents.forEach(function(e){
                    html+=eventHtml(e,false);
                }
                );
                if(!dayEvents.length)html+='<span class="wbam-cal-none">No bookings</span>';
                html+='</div></div>';
            }
            );
            return html+'</div></div>';
        }
        function dayView(list){
            var dayEvents=list.filter(function(e){
                return sameDay(e.startDate,state.date);
            }
            ).sort(function(a,b){
                return a.start-b.start;
            }
            );
            var html='<div class="wbam-cal-dayview">';
            if(!dayEvents.length)return html+'<div class="wbam-cal-empty">No bookings for this day.</div></div>';
            dayEvents.forEach(function(e){
                html+='<div class="wbam-cal-dayrow"><div class="wbam-cal-daytime">'+esc(time(e.startDate))+'<small>'+esc(time(e.endDate))+'</small></div>'+eventHtml(e,false)+'<span class="wbam-cal-daymeta">'+esc(e.location)+' · '+esc(e.statusLabel)+'</span></div>';
            }
            );
            return html+'</div>';
        }
        function render(){
            var list=filtered();
            title.textContent=titleText();
            canvas.innerHTML=state.view==='month'?monthView(list):(state.view==='week'?weekView(list):dayView(list));
            root.querySelectorAll('[data-cal-view]').forEach(function(b){
                b.classList.toggle('is-active',b.getAttribute('data-cal-view')===state.view);
            }
            );
        }
        root.addEventListener('click',function(ev){
            var more=ev.target.closest('[data-cal-more]');
            if(more){
                var day=more.closest('.wbam-cal-day'),expanded=more.getAttribute('aria-expanded')==='true';
                if(day){
                    day.querySelectorAll('.wbam-cal-event-wrap.is-overflow').forEach(function(w){
                        w.classList.toggle('is-visible',!expanded);
                    }
                    );
                    more.setAttribute('aria-expanded',expanded?'false':'true');
                    more.textContent=expanded?('+'+day.querySelectorAll('.wbam-cal-event-wrap.is-overflow').length+' more'):'Show less';
                }
                return;
            }
            var v=ev.target.closest('[data-cal-view]');
            if(v){
                state.view=v.getAttribute('data-cal-view');
                render();
                return;
            }
            if(ev.target.closest('[data-cal-prev]')){
                state.date=state.view==='month'?new Date(state.date.getFullYear(),state.date.getMonth()-1,1):addDays(state.date,state.view==='week'?-7:-1);
                render();
                return;
            }
            if(ev.target.closest('[data-cal-next]')){
                state.date=state.view==='month'?new Date(state.date.getFullYear(),state.date.getMonth()+1,1):addDays(state.date,state.view==='week'?7:1);
                render();
                return;
            }
            if(ev.target.closest('[data-cal-today]')){
                state.date=dayStart(new Date());
                render();
            }
        }
        );
        [['[data-cal-location]','location'],['[data-cal-item]','item'],['[data-cal-status]','status']].forEach(function(pair){
            var el=root.querySelector(pair[0]);
            if(el)el.addEventListener('change',function(){
                state[pair[1]]=el.value;
                render();
            }
            );
        }
        );
        document.addEventListener('wbam:booking-status-updated',function(){
            var open=document.querySelector('[data-wbam-booking-modal]');
            if(open&&open._wbamBookingRow){
                try{
                    var upd=JSON.parse(open._wbamBookingRow.getAttribute('data-booking')||'{}');
                    var id=Number(upd.id||0);
                    events.forEach(function(e){
                        if(Number(e.id)===id){
                            e.status=upd.status_key;
                            e.statusLabel=upd.status;
                            e.view=upd;
                        }
                    }
                    );
                    render();
                } catch(e){
                }
            }
        }
        );
        render();
    }
    document.addEventListener('DOMContentLoaded',function(){
        document.querySelectorAll('[data-wbam-admin-calendar]').forEach(init);
    }
    );
}
)();
/* WBAM Core dev59: Existing Customer / New Customer picker for Create Booking. */
(function(){
    'use strict';
    function initCustomerPicker(){
        var source=document.querySelector('[data-wbam-customer-source]');
        if(!source||!window.WBAMBookings)return;
        var form=source.closest('form');
        var row=document.querySelector('[data-wbam-existing-customer-row]');
        var lookup=document.querySelector('[data-wbam-customer-lookup]');
        var search=document.querySelector('[data-wbam-customer-search]');
        var results=document.querySelector('[data-wbam-customer-results]');
        var name=document.getElementById('customer_name');
        var email=document.getElementById('customer_email');
        var phone=document.getElementById('customer_phone');
        var customerId=document.getElementById('customer_id');
        var timer=null,controller=null,selected=false,initialized=false;
        if(!form||!row||!lookup||!search||!results||!name||!email||!phone)return;
        function close(){
            results.hidden=true;
            results.innerHTML='';
        }
        function setMode(){
            var existing=source.value==='existing';
            row.hidden=!existing;
            form.classList.toggle('is-existing-customer',existing);
            name.readOnly=existing;
            email.readOnly=existing;
            phone.readOnly=existing;
            if(existing){
                name.classList.add('wbam-readonly-field');
                email.classList.add('wbam-readonly-field');
                phone.classList.add('wbam-readonly-field');
                search.focus();
            }
            else{
                name.classList.remove('wbam-readonly-field');
                email.classList.remove('wbam-readonly-field');
                phone.classList.remove('wbam-readonly-field');
                selected=false;
                if(customerId)customerId.value='';
                search.value='';
                close();
                if(initialized)name.focus();
            }
        }
        function render(customers){
            if(!customers.length){
                results.innerHTML='<div class="wbam-customer-results__empty">'+((WBAMBookings.texts&&WBAMBookings.texts.customerEmpty)||'No matching customers found.')+'</div>';
                results.hidden=false;
                return;
            }
            results.innerHTML=customers.map(function(c,i){
                var meta=[c.email||'',c.phone||''].filter(Boolean).join(' · ');
                return '<button type="button" class="wbam-customer-result" data-wbam-customer-index="'+i+'"><strong>'+escapeHtml(c.name||c.email||'Customer')+'</strong><span>'+escapeHtml(meta)+'</span></button>';
            }
            ).join('');
            results.hidden=false;
            results._wbamCustomers=customers;
        }
        function escapeHtml(v){
            return String(v||'').replace(/[&<>"']/g,function(ch){
                return {
                    '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'
                }
                [ch];
            }
            );
        }
        function runSearch(){
            var q=search.value.trim();
            selected=false;
            if(q.length<2){
                close();
                return;
            }
            if(controller&&controller.abort)controller.abort();
            controller=typeof AbortController!=='undefined'?new AbortController():null;
            var data=new FormData();
            data.append('action','wbam_search_existing_customers');
            data.append('nonce',WBAMBookings.customerNonce||'');
            data.append('query',q);
            fetch(WBAMBookings.ajaxUrl,{
                method:'POST',credentials:'same-origin',body:data,signal:controller?controller.signal:undefined
            }
            )
            .then(function(r){
                return r.json();
            }
            ).then(function(r){
                if(!r||!r.success)throw new Error('lookup_failed');
                render((r.data&&r.data.customers)||[]);
            }
            )
            .catch(function(e){
                if(e&&e.name==='AbortError')return;
                close();
            }
            );
        }
        source.addEventListener('change',function(){
            var existing=source.value==='existing';
            if(existing){
                name.value='';
                email.value='';
                phone.value='';
                if(customerId)customerId.value='';
                selected=false;
                search.value='';
            }
            setMode();
        }
        );
        search.addEventListener('input',function(){
            clearTimeout(timer);
            timer=setTimeout(runSearch,180);
        }
        );
        search.addEventListener('keydown',function(e){
            if(e.key==='Escape')close();
        }
        );
        results.addEventListener('click',function(e){
            var b=e.target.closest('[data-wbam-customer-index]');
            if(!b)return;
            var list=results._wbamCustomers||[];
            var c=list[parseInt(b.getAttribute('data-wbam-customer-index'),10)];
            if(!c)return;
            name.value=c.name||'';
            email.value=c.email||'';
            phone.value=c.phone||'';
            if(customerId)customerId.value=c.id||'';
            search.value=c.label||((c.name||'')+' — '+(c.email||''));
            selected=true;
            close();
        }
        );
        document.addEventListener('click',function(e){
            if(!lookup.contains(e.target))close();
        }
        );
        form.addEventListener('submit',function(e){
            if(source.value==='existing'&&!selected&&!name.value.trim()){
                e.preventDefault();
                search.focus();
                return false;
            }
        }
        );
        setMode();
        initialized=true;
    }
    document.addEventListener('DOMContentLoaded',initCustomerPicker);
}
)();
/* WBAM Core dev74: require customer identity before configuring a new booking period. */
(function(){
    'use strict';
    function initBookingPeriodGate(){
        var form=document.querySelector('.wbam-booking-form');
        var card=document.querySelector('[data-wbam-booking-period-card]');
        var name=document.getElementById('customer_name');
        var email=document.getElementById('customer_email');
        if(!form||!card||!name||!email||!document.querySelector('[data-wbam-customer-source]'))return;
        function validEmail(value){
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value||'').trim());
        }
        function sync(){
            var unlocked=String(name.value||'').trim().length>0&&validEmail(email.value);
            card.classList.toggle('wbam-booking-period-locked',!unlocked);
            card.setAttribute('aria-disabled',unlocked?'false':'true');
            if('inert' in card)card.inert=!unlocked;
        }
        ['input','change','blur'].forEach(function(evt){
            name.addEventListener(evt,sync);
            email.addEventListener(evt,sync);
        }
        );
        document.addEventListener('click',function(e){
            if(e.target.closest('[data-wbam-customer-index]'))setTimeout(sync,0);
        }
        );
        var source=document.querySelector('[data-wbam-customer-source]');
        if(source)source.addEventListener('change',function(){
            setTimeout(sync,0);
        }
        );
        sync();
    }
    document.addEventListener('DOMContentLoaded',initBookingPeriodGate);
}
)();
/* WBAM Core dev61: Edit Booking payment status is ledger-driven. */
(function(){
    'use strict';
    function initEditPayment(){
        var status=document.querySelector('[data-wbam-edit-status]');
        var card=document.querySelector('[data-wbam-edit-payment-card]');
        if(!status||!card||!window.WBAMBookings)return;
        var fields=card.querySelector('[data-wbam-edit-payment-fields]');
        var saveBooking=document.querySelector('[data-wbam-edit-save-booking]');
        var recordButton=card.querySelector('[data-wbam-edit-record-payment]');
        var message=card.querySelector('[data-wbam-edit-payment-message]');
        var amount=card.querySelector('[data-wbam-edit-payment-amount]');
        var method=card.querySelector('[data-wbam-edit-payment-method]');
        var reference=card.querySelector('[data-wbam-edit-payment-reference]');
        var note=card.querySelector('[data-wbam-edit-payment-note]');
        var ledger=String(card.getAttribute('data-payment-status')||'unpaid');
        var balance=Number(card.getAttribute('data-payment-balance')||0);
        function sync(){
            var target=String(status.value||'');
            var needsPayment=(target==='paid'&&ledger!=='paid')||(target==='partial_payment'&&ledger!=='partial');
            var showCard=needsPayment||ledger!=='unpaid'||card.querySelector('.wbam-payment-history');
            card.hidden=!showCard;
            if(fields)fields.hidden=!needsPayment;
            if(amount&&needsPayment&&target==='paid'&&!amount.dataset.wbamTouched)amount.value=balance.toFixed(2);
            if(saveBooking){
                saveBooking.disabled=needsPayment;
                saveBooking.title=needsPayment?'Use Record Payment to create the selected payment status.':'';
            }
            if(message)message.textContent=needsPayment?'Record the payment below to update this booking status.':'';
        }
        status.addEventListener('change',sync);
        if(amount)amount.addEventListener('input',function(){
            amount.dataset.wbamTouched='1';
        }
        );
        if(recordButton){
            recordButton.addEventListener('click',function(){
                var target=String(status.value||'');
                var value=Number(amount?amount.value:0);
                if(!(value>0)){
                    if(message)message.textContent='Enter a payment amount greater than zero.';
                    if(amount)amount.focus();
                    return;
                }
                recordButton.disabled=true;
                if(message)message.textContent='Recording payment…';
                var data=new FormData();
                data.append('action','wbam_quick_record_payment');
                data.append('nonce',WBAMBookings.paymentNonce||'');
                data.append('booking_id',card.getAttribute('data-booking-id')||'0');
                data.append('payment_amount',String(value));
                data.append('payment_method',method?method.value:'manual');
                data.append('payment_reference',reference?reference.value:'');
                data.append('payment_note',note?note.value:'');
                fetch(WBAMBookings.ajaxUrl,{
                    method:'POST',credentials:'same-origin',body:data
                }
                )
                .then(function(r){
                    return r.json();
                }
                )
                .then(function(r){
                    if(!r||!r.success)throw new Error((r&&r.data&&r.data.message)||'Payment could not be recorded.');
                    var b=r.data&&r.data.booking?r.data.booking:null;
                    if(b){
                        window.wbamDispatchStatusEmails(b.id||card.getAttribute('data-booking-id')||0,b.status_key||'paid');
                    }
                    window.location.reload();
                }
                )
                .catch(function(e){
                    recordButton.disabled=false;
                    if(message)message.textContent=e&&e.message?e.message:'Payment could not be recorded.';
                }
                );
            }
            );
        }
        sync();
    }
    document.addEventListener('DOMContentLoaded',initEditPayment);
}
)();
