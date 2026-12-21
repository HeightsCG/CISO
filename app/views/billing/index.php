<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Invoices</h1>
        </div>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" id="do_invoice_new" aria-label="New invoice" title="New invoice"><i class="fa-regular fa-plus"></i></button>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="invoice_search" class="input roster__search" placeholder="Search invoices" autocomplete="off" spellcheck="false" aria-label="Search invoices">
            <div class="roster__filters">
                <div class="roster__filter">
                    <select id="client_filter" class="form-control" data-live-search="true" data-size="10" aria-label="Client">
                        <option value="">All clients</option>
                    </select>
                </div>
                <div class="roster__filter">
                    <select id="status_filter" class="form-control" aria-label="Status">
                        <option value="">All statuses</option>
                        <option value="open">Open</option>
                        <option value="Draft">Draft</option>
                        <option value="Paid">Paid</option>
                        <option value="Overdue">Overdue</option>
                        <option value="Void">Void</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="panel__body panel__body--flush listpage__body listpage__body--empty">
            <table class="data listpage__table" id="invoices_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Invoice</th>
                        <th scope="col">Client</th>
                        <th scope="col">Status</th>
                        <th scope="col">Due</th>
                        <th scope="col" class="num">Total</th>
                    </tr>
                </thead>
                <tbody id="invoices_list"></tbody>
            </table>
            <p class="tiles__empty" id="invoices_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading invoices&hellip;</p>
            <div class="emptyset" id="invoices_empty" hidden>
                <span class="emptyset__icon"><i class="fa-regular fa-file-invoice-dollar" aria-hidden="true"></i></span>
                <p class="emptyset__title" id="invoices_empty_title"></p>
                <p class="emptyset__text" id="invoices_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="choose_client_modal" tabindex="-1" aria-labelledby="choose_client_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="choose_client_modal_title">Choose Client</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <select class="form-control" id="choose_client" data-live-search="true" data-size="8" title="Choose a client" aria-label="Client"></select>
                </div>
                <div class="form-check form-switch mt-3 mb-0" id="choose_time_row" hidden>
                    <input class="form-check-input" type="checkbox" role="switch" id="choose_with_time" checked>
                    <label class="form-check-label" for="choose_with_time" id="choose_time_label"></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_choose_client" class="btn btn--primary">Continue</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="invoice_modal" tabindex="-1" aria-labelledby="invoice_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="invoice_modal_title">New Invoice</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php require Main::app_path().'/app/views/partials/invoice_editor.php'; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_save" class="btn btn--primary">Save Invoice</button>
            </div>
        </div>
    </div>
</div>

<?php require Main::app_path().'/app/views/partials/invoice_editor_script.php'; ?>
<div class="modal fade" id="invoice_view_modal" tabindex="-1" aria-label="Invoice" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl invoice-view">
        <div class="modal-content">
            <button type="button" class="btn-close invoice-view__close" data-bs-dismiss="modal" aria-label="Close"></button>
            <iframe id="invoice_view_frame" class="invoice-view__frame" title="Invoice" src="about:blank"></iframe>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var invoices = [];
    var OPEN = ['Awaiting Payment', 'Overdue', 'Payment Processing', 'Payment Failed', 'Action Needed', 'Sending'];

    function invoice_tone(value) {
        if (value === 'Paid') {
            return 'badge--active';
        }
        if (value === 'Overdue' || value === 'Payment Failed') {
            return 'badge--critical';
        }
        if (value === 'Payment Processing' || value === 'Sending' || value === 'Action Needed') {
            return 'badge--admin';
        }
        if (value === 'Awaiting Payment') {
            return 'badge--onboarding';
        }
        if (value === 'Void' || value === 'Written Off') {
            return 'badge--inactive';
        }
        return 'badge--prospect';
    }

    function due_text(invoice) {
        if (invoice.due_date !== null) {
            return 'Due ' + esc(invoice.due_date_display);
        }
        if (invoice.due_days === null || invoice.due_days === undefined) {
            return '';
        }
        return parseInt(invoice.due_days, 10) === 0 ? 'Due on receipt' : 'Net ' + parseInt(invoice.due_days, 10);
    }

    function render() {

        var term = $('#invoice_search').val().trim().toLowerCase();
        var client = $('#client_filter').val();
        var status = $('#status_filter').val();
        var html = '';
        var shown = 0;

        for (var i = 0; i < invoices.length; i++) {

            var row = invoices[i];
            var label = row.invoice_status_display;
            var text = (String(row.invoice_number || '') + ' ' + row.client_name + ' ' + label).toLowerCase();

            if (term !== '' && text.indexOf(term) === -1) {
                continue;
            }

            if (client !== '' && String(row.client_id) !== client) {
                continue;
            }

            if (status === 'open' ? OPEN.indexOf(label) === -1 : (status !== '' && label !== status)) {
                continue;
            }

            shown++;

            html += '<tr class="rowlink" data-id="' + row.id + '" tabindex="0">'
                + '<td><span class="listpage__name">' + esc(row.invoice_number || 'Draft') + '</span><span class="listpage__sub">' + esc(row.date_created_display) + '</span></td>'
                + '<td>' + esc(row.client_name) + '</td>'
                + '<td><span class="badge ' + invoice_tone(label) + '">' + esc(label) + '</span></td>'
                + '<td>' + due_text(row) + '</td>'
                + '<td class="num">' + esc(row.total_display) + '</td>'
                + '</tr>';
        }

        $('#invoices_list').html(html);
        $('#invoices_table').prop('hidden', shown === 0);
        $('#invoices_loading').prop('hidden', true);
        $('#invoices_empty').prop('hidden', shown > 0);
        $('#invoices_empty_title').text(invoices.length === 0 ? 'No Invoices' : 'No Matches');
        $('#invoices_empty_text').text(invoices.length === 0 ? 'Invoices you raise for clients appear here.' : 'No invoices match these filters.');
    }

    function pick(selector, value) {
        if ($(selector).data('selectpicker')) {
            $(selector).selectpicker('val', value);
        } else {
            $(selector).val(value);
        }
    }

    function load_invoices() {
        ApiDataSvc.apiCall('post', 'load_invoices', {}, function (data) {
            invoices = JSON.parse(data);
            render();
        });
    }

    function load_client_options() {
        ApiDataSvc.apiCall('post', 'load_clients', {}, function (data) {

            var clients = JSON.parse(data);

            clients.sort(function (a, b) {
                return String(a.company_name).localeCompare(String(b.company_name));
            });

            for (var i = 0; i < clients.length; i++) {
                $('#client_filter').append($('<option>').attr('value', clients[i].id).text(clients[i].company_name));
                $('#choose_client').append($('<option>').attr('value', clients[i].id).text(clients[i].company_name));
            }
        });
    }

    $('#invoice_search').on('input', render);
    $('#client_filter, #status_filter').on('change', render);

    $('#invoices_list').on('keydown', 'tr', function (event) {
        if (event.key === 'Enter') {
            $(this).trigger('click');
        }
    });

    $('#invoices_list').on('click', 'tr', function () {
        $('#invoice_view_frame').attr('src', '/billing/invoice/id/' + $(this).attr('data-id'));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('invoice_view_modal')).show();
    });

    $('#invoice_view_modal').on('hidden.bs.modal', function () {
        $('#invoice_view_frame').attr('src', 'about:blank');
        load_invoices();
    });

    function open_invoice(client_id) {
        $('#client_id').val(client_id);
        $('#bill_to_name').text($('#client_filter option[value="' + client_id + '"]').text());
        bootstrap.Modal.getOrCreateInstance(document.getElementById('invoice_modal')).show();
    }

    $('#do_invoice_new').click(function () {

        if ($('#client_filter').val()) {
            open_invoice($('#client_filter').val());
            return;
        }

        pick('#choose_client', '');
        $('#choose_client').removeClass('is-invalid');
        $('#choose_time_row').prop('hidden', true);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('choose_client_modal')).show();
    });

    $('#choose_client').on('change', function () {

        var client_id = $(this).val();

        $(this).removeClass('is-invalid');
        $('#choose_time_row').prop('hidden', true);

        if (!client_id) {
            return;
        }

        ApiDataSvc.apiCall('post', 'unbilled_time', { client_id: client_id }, function (data) {

            var obj = JSON.parse(data);

            if ($('#choose_client').val() !== client_id || !obj.success || obj.lines.length === 0) {
                return;
            }

            $('#choose_time_label').text('Include Unbilled Time (' + obj.hours + (obj.hours === '1' ? ' hour)' : ' hours)'));
            $('#choose_with_time').prop('checked', true);
            $('#choose_time_row').prop('hidden', false);
        });
    });

    $('#do_choose_client').click(function () {

        var client_id = $('#choose_client').val();

        if (!client_id) {
            $('#choose_client').addClass('is-invalid');
            return;
        }

        var with_time = !$('#choose_time_row').prop('hidden') && $('#choose_with_time').prop('checked');

        $('#choose_client_modal').off('hidden.bs.modal.choose').one('hidden.bs.modal.choose', function () {
            open_invoice(client_id);
            if (with_time) {
                $('#add_time').click();
            }
        });

        bootstrap.Modal.getOrCreateInstance(document.getElementById('choose_client_modal')).hide();
    });

    load_client_options();
    load_invoices();
});
</script>
