<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Time</h1>
        </div>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" id="row_add_open" aria-label="Add row" title="Add row"><i class="fa-regular fa-plus"></i></button>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head timesheet__toolbar">
            <button type="button" class="btn btn--icon" id="week_prev" aria-label="Previous week" title="Previous week"><i class="fa-regular fa-chevron-left"></i></button>
            <button type="button" class="btn btn--tertiary timesheet__week" id="week_this" aria-label="Choose a week">&nbsp;</button>
            <button type="button" class="btn btn--icon" id="week_next" aria-label="Next week" title="Next week"><i class="fa-regular fa-chevron-right"></i></button>
        </div>
        <div class="panel__body panel__body--flush listpage__body timesheet__body">
            <table class="data listpage__table timesheet" id="timesheet_table" hidden>
                <thead>
                    <tr id="timesheet_head"></tr>
                </thead>
                <tbody id="timesheet_rows"></tbody>
                <tfoot id="timesheet_tfoot">
                    <tr id="timesheet_foot"></tr>
                </tfoot>
            </table>
            <p class="tiles__empty" id="timesheet_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading time&hellip;</p>
            <div class="timesheet__empty" id="timesheet_empty" hidden>
                <span class="timesheet__empty-icon"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
                <p class="timesheet__empty-title">No Time Logged</p>
                <p class="timesheet__empty-text" id="timesheet_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="row_modal" tabindex="-1" aria-labelledby="row_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="row_modal_title">Add Row</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-4">
                    <div class="col-md-12 form-group">
                        <label for="row_client">Client</label>
                        <select id="row_client" class="selectpicker" data-style="form-control" data-width="100%" data-live-search="true" data-size="8" data-container="body" title="Choose a client"></select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-12 form-group">
                        <label for="row_assessment">Assessment</label>
                        <select id="row_assessment" class="form-control" data-live-search="true" data-size="8" disabled></select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="row_add" class="btn btn--primary">Add Row</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="notes_modal" tabindex="-1" aria-labelledby="notes_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="notes_modal_title">Notes</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="notes_context"></p>
                <div class="form-group">
                    <label for="notes_text">What was the time spent on?</label>
                    <textarea class="form-control" id="notes_text" rows="4" maxlength="500"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="notes_save" class="btn btn--primary">Save Notes</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="remove_modal" tabindex="-1" aria-labelledby="remove_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="remove_modal_title">Remove Row</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Remove <strong id="remove_name"></strong> from this week? Its <strong id="remove_hours"></strong> hours are deleted.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="remove_row" class="btn btn--destructive">Remove Row</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var sheet = null;
    var rows = [];
    var week_start = '';
    var notes_target = null;
    var clients_filled = false;
    var remove_target = null;

    function to_minutes(raw) {
        var value = String(raw).toLowerCase().replace(/\s/g, '');
        var match;
        if (value === '') {
            return 0;
        }
        match = value.match(/^(\d{1,2}):([0-5]?\d)$/);
        if (match) {
            return parseInt(match[1], 10) * 60 + parseInt(match[2], 10);
        }
        match = value.match(/^(\d+(?:\.\d+)?)m(?:in|ins|inute|inutes)?$/);
        if (match) {
            return Math.round(parseFloat(match[1]));
        }
        match = value.match(/^(\d+(?:\.\d*)?|\.\d+)(?:h|hr|hrs|hour|hours)?$/);
        if (match) {
            return Math.round(parseFloat(match[1]) * 60);
        }
        return null;
    }

    function hours(minutes) {
        return minutes > 0 ? (minutes / 60).toFixed(2) : '';
    }

    function row_key(row) {
        return row.client_id + '-' + row.assessment_id;
    }

    function find_row(key) {
        for (var i = 0; i < rows.length; i++) {
            if (row_key(rows[i]) === key) {
                return rows[i];
            }
        }
        return null;
    }

    function row_minutes(row) {
        var total = 0;
        for (var date in row.cells) {
            total += row.cells[date].minutes;
        }
        return total;
    }

    function row_billed(row) {
        for (var date in row.cells) {
            if (row.cells[date].billed) {
                return true;
            }
        }
        return false;
    }

    function drop_row(row) {
        rows = rows.filter(function (item) {
            return item !== row;
        });
        render();
    }

    function cell(row, date) {
        return row.cells[date] || { minutes: 0, notes: '', billed: 0, invoice_number: '' };
    }

    function render() {

        var days = sheet.days;
        var head = '<th scope="col">Client</th>';
        var body = '';
        var foot = '<td>Total</td>';
        var day_totals = [];
        var week = 0;

        for (var d = 0; d < days.length; d++) {
            head += '<th scope="col" class="timesheet__day' + (days[d].date === sheet.today ? ' is-today' : '') + '">' + esc(days[d].weekday) + ' <span class="timesheet__date">' + esc(days[d].day) + '</span></th>';
            day_totals.push(0);
        }
        head += '<th scope="col" class="timesheet__sum">Total</th>';
        head += '<th scope="col" class="timesheet__action"><span class="visually-hidden">Remove</span></th>';

        for (var r = 0; r < rows.length; r++) {

            var row = rows[r];
            var total = 0;

            body += '<tr data-row="' + esc(row_key(row)) + '">'
                + '<td><span class="listpage__name">' + esc(row.client_name) + '</span>'
                + (row.assessment_name !== '' ? '<span class="listpage__sub">' + esc(row.assessment_name) + '</span>' : '')
                + '</td>';

            for (var c = 0; c < days.length; c++) {
                var entry = cell(row, days[c].date);
                total += entry.minutes;
                day_totals[c] += entry.minutes;
                body += '<td class="timesheet__slot' + (entry.billed ? ' is-billed' : '') + (entry.notes !== '' ? ' has-notes' : '') + '">'
                    + '<input type="text" class="form-control timesheet__cell" inputmode="decimal" autocomplete="off" data-date="' + days[c].date + '" value="' + hours(entry.minutes) + '"'
                    + ' aria-label="' + esc(row.client_name + ', ' + days[c].weekday + ' ' + days[c].day) + '"'
                    + (entry.billed ? ' readonly title="' + esc('Invoiced' + (entry.invoice_number !== '' ? ' on ' + entry.invoice_number : '')) + '"' : '') + '>'
                    + (entry.billed
                        ? '<i class="fa-regular fa-file-invoice-dollar timesheet__mark" aria-hidden="true"></i>'
                        : '<button type="button" class="timesheet__notes" tabindex="-1" data-date="' + days[c].date + '" aria-label="Notes" title="Notes"><i class="fa-regular fa-ellipsis"></i></button>')
                    + '</td>';
            }

            week += total;
            body += '<td class="timesheet__total">' + hours(total) + '</td>'
                + '<td class="timesheet__action">'
                + (row_billed(row) ? '' : '<button type="button" class="timesheet__remove" tabindex="-1" aria-label="Remove row" title="Remove row"><i class="fa-regular fa-trash"></i></button>')
                + '</td></tr>';
        }

        for (var t = 0; t < day_totals.length; t++) {
            foot += '<td class="timesheet__total">' + hours(day_totals[t]) + '</td>';
        }
        foot += '<td class="timesheet__total">' + hours(week) + '</td>';
        foot += '<td class="timesheet__action"></td>';

        $('#timesheet_head').html(head);
        $('#timesheet_rows').html(body);
        $('#timesheet_foot').html(foot);

        $('#timesheet_loading').prop('hidden', true);
        $('#timesheet_table').prop('hidden', false);
        $('#timesheet_tfoot').prop('hidden', rows.length === 0);
        $('#timesheet_empty').prop('hidden', rows.length > 0);
        $('#timesheet_empty_text').text('Nothing recorded for ' + sheet.week_label + '.');
        $('#week_this').text(sheet.week_label).toggleClass('is-current', sheet.week_start === sheet.this_week);
    }

    function totals() {

        var day_totals = [];
        var week = 0;

        for (var d = 0; d < sheet.days.length; d++) {
            day_totals.push(0);
        }

        $('#timesheet_rows tr').each(function () {

            var row = find_row($(this).data('row'));
            var total = 0;

            for (var c = 0; c < sheet.days.length; c++) {
                var minutes = cell(row, sheet.days[c].date).minutes;
                total += minutes;
                day_totals[c] += minutes;
            }

            week += total;
            $(this).find('td.timesheet__total').text(hours(total));
        });

        $('#timesheet_foot td.timesheet__total').each(function (index) {
            $(this).text(index < day_totals.length ? hours(day_totals[index]) : hours(week));
        });
    }

    function load(start) {

        $('#week_prev, #week_next').prop('disabled', true);

        ApiDataSvc.apiCall('post', 'load_timesheet', { week_start: start }, function (data) {

            sheet = JSON.parse(data);
            sheet.today = '<?php echo date('Y-m-d'); ?>';
            week_start = sheet.week_start;
            rows = sheet.rows;

            for (var i = 0; i < rows.length; i++) {
                if (Array.isArray(rows[i].cells)) {
                    rows[i].cells = {};
                }
            }

            fill_clients();
            render();
            week_picker.setDate(week_start, false);
            $('#week_prev, #week_next').prop('disabled', false);
        });
    }

    function shift(days) {
        var date = new Date(week_start + 'T12:00:00');
        date.setDate(date.getDate() + days);
        load(date.toISOString().slice(0, 10));
    }

    function save(row, date, minutes, notes, done) {

        var input = $('#timesheet_rows tr[data-row="' + row_key(row) + '"] input[data-date="' + date + '"]');
        var slot = input.closest('td');

        slot.addClass('is-saving');

        ApiDataSvc.apiCall('post', 'save_time_cell', {
            client_id: row.client_id,
            assessment_id: row.assessment_id,
            entry_date: date,
            hours: hours(minutes),
            notes: notes
        }, function (data) {

            var obj = JSON.parse(data);

            slot.removeClass('is-saving');

            if (obj.success) {
                if (obj.minutes > 0) {
                    row.cells[date] = { minutes: obj.minutes, notes: notes, billed: 0, invoice_number: '' };
                } else {
                    delete row.cells[date];
                }
                slot.toggleClass('has-notes', obj.minutes > 0 && notes !== '');
                if (!input.is(':focus')) {
                    input.val(hours(obj.minutes));
                }
                totals();
                if (done) {
                    done(true);
                }
            } else {
                toastr.error(obj.message);
                input.addClass('is-invalid');
                if (done) {
                    done(false);
                }
            }
        });
    }

    $('#timesheet_rows').on('focus', '.timesheet__cell', function () {
        $(this).select();
    });

    $('#timesheet_rows').on('keydown', '.timesheet__cell', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            $(this).blur();
        }
    });

    $('#timesheet_rows').on('input', '.timesheet__cell', function () {
        $(this).removeClass('is-invalid');
    });

    $('#timesheet_rows').on('blur', '.timesheet__cell', function () {

        var input = $(this);

        if (input.prop('readonly')) {
            return;
        }

        var row = find_row(input.closest('tr').data('row'));
        var date = input.data('date');
        var existing = cell(row, date);
        var minutes = to_minutes(input.val());

        if (minutes === null) {
            input.addClass('is-invalid');
            toastr.error('Enter hours as 1.5, 1:30 or 90m');
            return;
        }

        input.val(hours(minutes));

        if (minutes === existing.minutes) {
            return;
        }

        save(row, date, minutes, existing.notes, null);
    });

    $('#timesheet_rows').on('mousedown', '.timesheet__notes', function (event) {
        event.preventDefault();
    });

    $('#timesheet_rows').on('click', '.timesheet__notes', function () {

        var row = find_row($(this).closest('tr').data('row'));
        var date = $(this).data('date');
        var entry = cell(row, date);
        var input = $(this).siblings('.timesheet__cell');
        var minutes = to_minutes(input.val());

        if (minutes === null || minutes === 0) {
            input.addClass('is-invalid').focus();
            toastr.error('Enter the hours before adding notes');
            return;
        }

        notes_target = { row: row, date: date, minutes: minutes };
        $('#notes_context').text(row.client_name + (row.assessment_name !== '' ? ' · ' + row.assessment_name : '') + ' · ' + input.attr('aria-label').split(', ').pop() + ' · ' + hours(minutes) + ' hours');
        $('#notes_text').val(entry.notes);
        $('#notes_modal').modal('show');
    });

    $('#notes_modal').on('shown.bs.modal', function () {
        $('#notes_text').focus();
    });

    $('#notes_save').click(function () {

        if (notes_target === null) {
            return;
        }

        set_loading('#notes_save', true);

        save(notes_target.row, notes_target.date, notes_target.minutes, $('#notes_text').val().trim(), function (ok) {
            set_loading('#notes_save', false);
            if (ok) {
                notes_target = null;
                $('#notes_modal').modal('hide');
            }
        });
    });

    function fill_clients() {

        if (clients_filled) {
            return;
        }

        clients_filled = true;

        var html = '';

        for (var i = 0; i < sheet.clients.length; i++) {
            html += '<option value="' + sheet.clients[i].id + '">' + esc(sheet.clients[i].name) + '</option>';
        }

        $('#row_client').html(html).selectpicker('refresh');
    }

    function client_full(client_id) {
        if (find_row(client_id + '-0') === null) {
            return false;
        }
        for (var i = 0; i < sheet.assessments.length; i++) {
            if (sheet.assessments[i].client_id === client_id && find_row(client_id + '-' + sheet.assessments[i].id) === null) {
                return false;
            }
        }
        return true;
    }

    function fill_assessments() {

        var client_id = parseInt($('#row_client').val(), 10) || 0;
        var html = '<option value="0"' + (find_row(client_id + '-0') !== null ? ' disabled' : '') + '>None</option>';

        for (var i = 0; i < sheet.assessments.length; i++) {
            if (sheet.assessments[i].client_id === client_id) {
                html += '<option value="' + sheet.assessments[i].id + '"' + (find_row(client_id + '-' + sheet.assessments[i].id) !== null ? ' disabled' : '') + '>' + esc(sheet.assessments[i].name) + '</option>';
            }
        }

        $('#row_assessment').html(html).prop('disabled', client_id === 0);
        $('#row_assessment').val($('#row_assessment option').not('[disabled]').first().val());
    }

    function mark_full_clients() {
        $('#row_client option').each(function () {
            $(this).prop('disabled', client_full(parseInt($(this).val(), 10) || 0));
        });
    }

    $('#row_client').on('changed.bs.select', fill_assessments);

    $('#row_add_open').click(function () {

        if (sheet === null) {
            return;
        }

        if (sheet.clients.length === 0) {
            toastr.error('Add a client before logging time');
            return;
        }

        mark_full_clients();
        $('#row_client').selectpicker('val', '');
        fill_assessments();
        $('#row_modal').modal('show');
    });

    $('#row_add').click(function () {

        var client_id = parseInt($('#row_client').val(), 10) || 0;
        var assessment_id = parseInt($('#row_assessment').val(), 10) || 0;

        if (client_id === 0) {
            $('#row_client').closest('.bootstrap-select').find('.form-control').addClass('is-invalid');
            toastr.error('Choose a client');
            return;
        }

        $('#row_client').closest('.bootstrap-select').find('.form-control').removeClass('is-invalid');

        var key = client_id + '-' + assessment_id;

        if (find_row(key) !== null) {
            toastr.error('That line is already on this week');
            return;
        }

        {
            rows.push({
                client_id: client_id,
                client_name: $('#row_client option:selected').text(),
                assessment_id: assessment_id,
                assessment_name: assessment_id > 0 ? $('#row_assessment option:selected').text() : '',
                cells: {}
            });
            render();
        }

        $('#row_modal').modal('hide');

        setTimeout(function () {
            $('#timesheet_rows tr[data-row="' + key + '"] .timesheet__cell').not('[readonly]').first().focus();
        }, 200);
    });

    $('#timesheet_rows').on('mousedown', '.timesheet__remove', function (event) {
        event.preventDefault();
    });

    $('#timesheet_rows').on('click', '.timesheet__remove', function () {

        var row = find_row($(this).closest('tr').data('row'));

        if (row_minutes(row) === 0) {
            drop_row(row);
            return;
        }

        remove_target = row;
        $('#remove_name').text(row.client_name + (row.assessment_name !== '' ? ' · ' + row.assessment_name : ''));
        $('#remove_hours').text(hours(row_minutes(row)));
        $('#remove_modal').modal('show');
    });

    $('#remove_row').click(function () {

        if (remove_target === null) {
            return;
        }

        set_loading('#remove_row', true);

        ApiDataSvc.apiCall('post', 'delete_time_row', {
            client_id: remove_target.client_id,
            assessment_id: remove_target.assessment_id,
            week_start: week_start
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#remove_row', false);

            if (obj.success) {
                drop_row(remove_target);
                remove_target = null;
                $('#remove_modal').modal('hide');
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#week_prev').click(function () {
        shift(-7);
    });

    $('#week_next').click(function () {
        shift(7);
    });

    var week_picker = flatpickr('#week_this', {
        dateFormat: 'Y-m-d',
        disableMobile: true,
        locale: {
            firstDayOfWeek: 0
        },
        onChange: function (selected, date_text) {
            if (date_text !== '' && date_text !== week_start) {
                load(date_text);
            }
        }
    });

    load('');

});
</script>
