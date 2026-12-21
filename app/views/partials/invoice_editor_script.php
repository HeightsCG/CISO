<?php if ($this->invoice !== null) { ?>
<div class="modal fade" data-bs-backdrop="static" id="delete_modal" tabindex="-1" aria-labelledby="delete_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="delete_modal_title">Delete draft</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Delete this draft invoice? This cannot be undone.</p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_delete" class="btn btn--destructive">Delete draft</button>
            </div>
        </div>
    </div>
</div>
<?php } ?>

<div class="modal fade" data-bs-backdrop="static" id="delete_line_modal" tabindex="-1" aria-labelledby="delete_line_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="delete_line_modal_title">Remove line</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="delete_line_text">Remove this line from the invoice?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_delete_line" class="btn btn--destructive">Remove line</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
<script>
$(document).ready(function () {

    var invoice_id = <?php echo ($this->invoice === null ? 0 : (int) $this->invoice['id']); ?>;
    var invoice_in_modal = <?php echo (empty($this->invoice_in_modal) ? 'false' : 'true'); ?>;
    var selected_client = <?php echo (int) $this->client_id; ?>;
    var currency = "<?php echo htmlspecialchars(strtoupper($this->invoice === null ? ($this->company['default_currency'] ?? 'usd') : $this->invoice['currency']), ENT_QUOTES, 'UTF-8'); ?>";
    var invoice_total = 0;
    var next_idx = 0;
    var line_to_remove = null;

    function to_cents(raw) {
        var value = String(raw === undefined || raw === null ? '' : raw).replace(/[,\s$]/g, '');
        var parts = /^(-?)(\d{1,9})(?:\.(\d{1,2}))?$/.exec(value);
        if (parts === null) {
            return null;
        }
        var fraction = parts[3] === undefined ? '00' : (parts[3] + '0').slice(0, 2);
        var cents = parseInt(parts[2], 10) * 100 + parseInt(fraction, 10);
        return parts[1] === '-' ? -cents : cents;
    }

    function to_quantity(raw) {
        var value = String(raw === undefined || raw === null ? '' : raw).replace(/[,\s]/g, '');
        var parts = /^(\d{1,5})(?:\.(\d{1,3}))?$/.exec(value);
        if (parts === null) {
            return null;
        }
        var fraction = parts[2] === undefined ? '000' : (parts[2] + '00').slice(0, 3);
        var milli = parseInt(parts[1], 10) * 1000 + parseInt(fraction, 10);
        return milli > 0 ? milli : null;
    }

    function money(cents) {
        var sign = cents < 0 ? '-' : '';
        var whole = Math.floor(Math.abs(cents) / 100);
        var rest = String(Math.abs(cents) % 100);
        while (rest.length < 2) {
            rest = '0' + rest;
        }
        return sign + whole.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + rest;
    }

    function row_amount(row) {

        var quantity = to_quantity($(row).find('[data-field=quantity]').val());
        var unit = to_cents($(row).find('[data-field=unit_amount]').val());

        if (quantity === null || unit === null) {
            return null;
        }

        return Math.round(quantity * unit / 1000);
    }

    new Sortable(document.getElementById('line_rows'), {
        handle: '.lines__handle',
        animation: 150,
        forceFallback: true,
        ghostClass: 'lines__ghost',
        onEnd: function () {
            recalculate();
        }
    });

    function recalculate() {

        var rows = $('#line_rows tr').length;

        $('#lines_empty').prop('hidden', rows > 0);
        $('#lines_totals').prop('hidden', rows === 0);

        var total = 0;

        $('#line_rows tr').each(function (position) {

            var amount = row_amount(this);

            $(this).find('[data-cell=idx]').text(position + 1);
            $(this).find('[data-cell=amount]').text(money(amount === null ? 0 : amount));

            if (amount !== null) {
                total += amount;
            }
        });

        $('#lines_total').text(money(total));

        invoice_total = total;
    }

    function row_entries(row) {
        return $(row).attr('data-entries') || '';
    }

    function add_line(description, quantity, unit_amount, time_entry_ids) {
        var idx = next_idx;
        next_idx++;
        var html = '<tr data-idx="' + idx + '" data-entries="' + esc(time_entry_ids || '') + '">'
            + '<td class="idx lines__handle" title="Drag to reorder"><span class="lines__num" data-cell="idx"></span><i class="fa-regular fa-grip-dots-vertical lines__grip" aria-hidden="true"></i></td>'
            + '<td><input type="text" class="form-control form-control-lg" data-field="description" aria-label="Description" value="' + esc(description) + '"></td>'
            + '<td class="num"><input type="text" class="form-control form-control-lg" data-field="quantity" inputmode="decimal" aria-label="Quantity" value="' + esc(quantity) + '"></td>'
            + '<td class="num"><input type="text" class="form-control form-control-lg" data-field="unit_amount" inputmode="decimal" aria-label="Unit price" value="' + esc(unit_amount) + '"></td>'
            + '<td class="num lines__row-amount" data-cell="amount">0.00</td>'
            + '<td class="actions text-center"><button type="button" class="btn btn--tertiary btn--sm" data-action="remove_line" aria-label="Remove line"><i class="fa-regular fa-trash"></i></button></td>'
            + '</tr>';
        $('#line_rows').append(html);
        recalculate();
    }

    function iso_date(date) {
        return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
    }

    function due_from_terms() {

        var due = new Date();

        due.setDate(due.getDate() + parseInt($('#due_terms').val() || '30', 10));
        $('#due_date').val(iso_date(due));
        $('#due_date_text').text(due.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }));
    }

    function terms_from_due() {

        var due = $('#due_date').val();
        var matched = '30';

        $('#due_terms option').each(function () {
            var date = new Date();
            date.setDate(date.getDate() + parseInt(this.value, 10));

            if (iso_date(date) === due) {
                matched = this.value;
            }
        });

        $('#due_terms').selectpicker('val', matched);
        $('#due_date').removeClass('is-invalid');
    }

    $('#due_terms').change(due_from_terms);

    function numeric_only(field, decimals) {

        var value = field.value;
        var cleaned = value.replace(/[^0-9.]/g, '');
        var parts = cleaned.split('.');

        if (parts.length > 2) {
            cleaned = parts.shift() + '.' + parts.join('');
        }

        var dot = cleaned.indexOf('.');

        if (dot !== -1 && cleaned.length - dot - 1 > decimals) {
            cleaned = cleaned.slice(0, dot + decimals + 1);
        }

        if (cleaned === value) {
            return;
        }

        var caret = field.selectionStart - (value.length - cleaned.length);

        field.value = cleaned;
        field.setSelectionRange(caret < 0 ? 0 : caret, caret < 0 ? 0 : caret);
    }

    $('#line_rows').on('input', 'input', function () {

        var field = $(this).attr('data-field');

        if (field === 'quantity') {
            numeric_only(this, 3);
        } else if (field === 'unit_amount') {
            numeric_only(this, 2);
        }

        $(this).removeClass('is-invalid');
        recalculate();
    });

    $('#line_rows').on('click', '[data-action=remove_line]', function () {

        line_to_remove = $(this).closest('tr');

        var description = line_to_remove.find('[data-field=description]').val().trim();

        $('#delete_line_text').text(description === '' ? 'Remove this line from the invoice?' : 'Remove "' + description + '" from the invoice?');

        modal('delete_line_modal').show();
    });

    $('#do_delete_line').click(function () {

        if (line_to_remove !== null) {
            line_to_remove.remove();
            line_to_remove = null;
            recalculate();
        }

        modal('delete_line_modal').hide();
    });

    $('#add_line').click(function () {
        add_line('', '1', '0', '');
        $('#line_rows tr').last().find('[data-field=description]').focus();
    });

    $('#add_time').click(function () {

        set_loading('#add_time', true);

        ApiDataSvc.apiCall('post', 'unbilled_time', { client_id: $('#client_id').val() }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#add_time', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            if (obj.lines.length === 0) {
                toastr.info('No unbilled time for this client.');
                return;
            }

            $('#line_rows tr').filter(function () {
                return row_entries(this) !== '';
            }).remove();

            for (var i = 0; i < obj.lines.length; i++) {
                add_line(obj.lines[i].item_description, obj.lines[i].quantity, obj.lines[i].unit_amount, obj.lines[i].time_entry_ids);
            }

            recalculate();
            toastr.success(obj.hours + ' hours added');
        });
    });

    $('#invoice_modal').on('hidden.bs.modal', function () {
        if (invoice_id === 0) {
            $('#line_rows').empty();
            recalculate();
        }
    });

    function load_client_name() {

        if (selected_client === 0 || $('#bill_to_name').text().trim() !== '') {
            return;
        }

        ApiDataSvc.apiCall('post', 'load_clients', {}, function (data) {
            var obj = JSON.parse(data);
            for (var i = 0; i < obj.length; i++) {
                if (parseInt(obj[i].id, 10) === selected_client) {
                    $('#bill_to_name').text(obj[i].company_name);
                }
            }
        });
    }

    $('#do_save').click(function () {

        $('.form-control').removeClass('is-invalid');

        var errors = 0;

        if (!(parseInt($('#client_id').val(), 10) > 0)) {
            toastr.error('Choose a client before saving.');
            return;
        }

        var lines = [];

        $('#line_rows tr').each(function () {

            var description = $(this).find('[data-field=description]');
            var quantity = $(this).find('[data-field=quantity]');
            var unit = $(this).find('[data-field=unit_amount]');

            if (description.val().trim() === '') {
                description.addClass('is-invalid');
                errors++;
            }

            if (to_quantity(quantity.val()) === null) {
                quantity.addClass('is-invalid');
                errors++;
            }

            if (to_cents(unit.val()) === null) {
                unit.addClass('is-invalid');
                errors++;
            }

            lines.push({
                item_description: description.val().trim(),
                quantity: quantity.val().trim(),
                unit_amount: unit.val().trim(),
                time_entry_ids: String(row_entries(this))
            });
        });

        if (lines.length === 0) {
            toastr.error('Add at least one line before saving.');
            return;
        }

        if (errors > 0) {
            $('.form-control.is-invalid').first().focus();
            toastr.error('Please fix the errors before continuing.');
            return;
        }

        var values = {
            invoice_id: invoice_id,
            client_id: $('#client_id').val(),
            due_days: ($('#due_terms').val() || '30'),
            due_date: '',
            invoice_footer: $('#invoice_footer').val().trim(),
            lines_json: JSON.stringify(lines)
        };

        set_loading('#do_save', true);

        ApiDataSvc.apiCall('post', 'save_invoice', values, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_save', false);

            if (obj.success && invoice_in_modal) {
                window.location.reload();
                return;
            }

            if (obj.success) {
                window.location.href = '/billing/invoice/id/' + obj.invoice_id;
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#do_delete_open').click(function () {
        if (invoice_id > 0) {
            modal('delete_modal').show();
        }
    });

    $('#do_delete').click(function () {

        if (invoice_id === 0) {
            return;
        }

        set_loading('#do_delete', true);

        ApiDataSvc.apiCall('post', 'delete_invoice', { invoice_id: invoice_id }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_delete', false);

            if (obj.success) {
                window.location.href = '/billing';
            } else {
                modal('delete_modal').hide();
                toastr.error(obj.message);
            }
        });
    });

    load_client_name();

    <?php foreach ($this->items as $item) { ?>
    add_line(<?php echo json_encode(html_entity_decode((string) $item['item_description'], ENT_QUOTES, 'UTF-8'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>, "<?php echo Money::format_quantity($item['quantity_milli']); ?>", "<?php echo number_format($item['unit_amount_cents'] / 100, 2, '.', ''); ?>", "<?php echo htmlspecialchars((string) $item['time_entry_ids'], ENT_QUOTES, 'UTF-8'); ?>");
    <?php } ?>

    <?php if ($this->invoice !== null && $this->invoice['due_date'] !== null) { ?>
    $('#due_date').val(<?php echo json_encode((string) $this->invoice['due_date']); ?>);
    terms_from_due();
    <?php } elseif ($this->invoice !== null) { ?>
    $('#due_terms').val($('#due_terms option[value="<?php echo (int) $this->invoice['due_days']; ?>"]').length ? '<?php echo (int) $this->invoice['due_days']; ?>' : '30').selectpicker('render');
    <?php } ?>
    due_from_terms();

    recalculate();

});
</script>
