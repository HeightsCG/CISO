<div class="page page--list">
    <h1 class="visually-hidden">Clients</h1>

    <header class="tabrow">
        <?php require Main::app_path().'/app/views/partials/training_submenu.php'; ?>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="client_search" class="input roster__search" placeholder="Search clients" autocomplete="off" spellcheck="false" aria-label="Search clients">
        </div>
        <div class="panel__body panel__body--flush listpage__body listpage__body--empty">
            <table class="data listpage__table" id="clients_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Client</th>
                        <th scope="col">Training</th>
                        <th scope="col">Phishing</th>
                        <th scope="col" class="num">People</th>
                    </tr>
                </thead>
                <tbody id="clients_list"></tbody>
            </table>
            <p class="tiles__empty" id="clients_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading clients&hellip;</p>
            <div class="emptyset" id="clients_empty" hidden>
                <span class="emptyset__icon"><i class="fa-regular fa-buildings" aria-hidden="true"></i></span>
                <p class="emptyset__title" id="clients_empty_title"></p>
                <p class="emptyset__text" id="clients_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="client_modal" tabindex="-1" aria-labelledby="client_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="client_modal_title"></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="tiles__empty" id="client_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading&hellip;</p>
                <div class="row g-4" id="client_plan" hidden>
                    <section class="col-md-6" id="client_training" aria-label="Training"></section>
                    <section class="col-md-6" id="client_phishing" aria-label="Phishing"></section>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_client_save" class="btn btn--primary">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var MEMORY = page_memory('clients');
    var clients = [];
    var current = 0;
    var detail = null;
    var phishing = null;
    var saved = '';

    function find(list, id) {
        for (var i = 0; i < list.length; i++) {
            if (list[i].id === id) {
                return list[i];
            }
        }
        return null;
    }

    function build() {

        var html = '';

        for (var i = 0; i < clients.length; i++) {

            var c = clients[i];

            html += '<tr class="rowlink" data-text="' + esc(c.company_name.toLowerCase()) + '">'
                + '<td><a class="rowlink__a listpage__name" href="#" data-client="' + c.id + '">' + esc(c.company_name) + '</a></td>'
                + '<td>' + c.programs.map(esc).join('<br>') + '</td>'
                + '<td>' + c.campaigns.map(esc).join('<br>') + '</td>'
                + '<td class="num">' + c.people + '</td>'
                + '</tr>';
        }

        $('#clients_list').html(html);
    }

    function render() {

        var term = $('#client_search').val().trim().toLowerCase();
        var shown = 0;

        $('#clients_list tr').each(function () {
            var match = term === '' || $(this).attr('data-text').indexOf(term) !== -1;
            $(this).prop('hidden', !match);
            if (match) {
                shown++;
            }
        });

        $('#clients_table').prop('hidden', shown === 0);
        $('#clients_loading').prop('hidden', true);
        $('#clients_empty').prop('hidden', shown > 0);
        $('#clients_empty_title').text(clients.length === 0 ? 'No Clients' : 'No Matches');
        $('#clients_empty_text').text(clients.length === 0 ? 'Clients you add appear here.' : 'No clients match.');
    }

    function option(value, label, selected) {
        return '<option value="' + esc(String(value)) + '"' + (String(value) === String(selected) ? ' selected' : '') + '>' + esc(label) + '</option>';
    }

    function setting(name, label, id, options) {
        return '<select class="form-control" id="' + id + '" data-field="' + name + '" aria-label="' + label + '">' + options + '</select>';
    }

    function ordinal(day) {

        var ends = {
            1: 'st',
            2: 'nd',
            3: 'rd'
        };

        return day + (day > 10 && day < 14 ? 'th' : (ends[day % 10] || 'th'));
    }

    function planRow(kind, a, index) {

        var phish = kind === 'phishing';
        var list = phish ? phishing.campaigns : detail.programs;
        var chosen = phish ? a.campaign_id : a.program_id;
        var id = kind + '_' + index + '_';
        var choices = '';
        var starts = '';
        var days = '';
        var known = false;
        var i;

        for (i = 0; i < list.length; i++) {

            if (list[i].complete === false && list[i].id !== chosen) {
                continue;
            }

            choices += option(list[i].id, phish ? list[i].campaign_name : list[i].program_name, chosen);
        }

        for (i = 0; i < detail.start_months.length; i++) {
            known = known || detail.start_months[i].value === a.start_month;
            starts += option(detail.start_months[i].value, detail.start_months[i].label, a.start_month);
        }

        if (!known) {
            starts = option(a.start_month, a.started, a.start_month) + starts;
        }

        for (i = 1; i <= 28; i++) {
            days += option(i, ordinal(i), a.send_day);
        }

        return '<div class="cplan" data-kind="' + kind + '" data-id="' + a.id + '">'
            + '<div class="cplan__head">'
            + '<h3 class="cplan__title">' + (phish ? 'Phishing' : 'Training') + '</h3>'
            + '<span class="form-check form-switch cplan__switch"><input type="checkbox" class="form-check-input" role="switch" id="' + id + 'on" aria-label="' + (phish ? 'Phishing on' : 'Training on') + '"' + (a.assignment_status === 'Active' ? ' checked' : '') + '></span>'
            + '</div>'
            + '<div class="cplan__fields">'
            + '<select class="form-control cplan__choice" id="' + id + 'choice" data-field="choice" aria-label="' + (phish ? 'Phishing campaign' : 'Training program') + '">' + choices + '</select>'
            + '<div class="cplan__when">'
            + setting('start_month', 'Start month', id + 'start', starts)
            + (phish ? setting('send_day', 'Send day', id + 'day', days) : '')
            + '</div>'
            + '</div>'
            + '</div>';
    }

    function planRows(kind, assignments) {

        var html = '';
        var index = 0;

        for (var i = 0; i < assignments.length; i++) {
            if (assignments[i].assignment_status !== 'Completed') {
                html += planRow(kind, assignments[i], index);
                index++;
            }
        }

        if (index === 0) {
            html = planRow(kind, {
                id: 0,
                program_id: 0,
                campaign_id: 0,
                start_month: detail.this_month,
                send_day: 15,
                assignment_status: 'Off'
            }, 0);
        }

        $('#client_' + kind).html(html);
    }

    function showPlan() {
        $(this).find('.cplan__fields').prop('hidden', !$(this).find('.cplan__switch input').is(':checked'));
    }

    function renderPlan() {

        if (detail === null || phishing === null) {
            return;
        }

        planRows('training', detail.assignments);
        planRows('phishing', phishing.assignments);
        $('.cplan').each(showPlan);
        $('#client_loading').prop('hidden', true);
        $('#client_plan').prop('hidden', false);
        saved = collect('training') + collect('phishing');
    }

    function loadPart(action, done) {

        var id = current;

        ApiDataSvc.apiCall('post', action, {
            client_id: id
        }, function (data) {

            var obj = JSON.parse(data);

            if (id !== current) {
                return;
            }

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            done(obj);
            renderPlan();
        });
    }

    $('#client_search').val(MEMORY.get('search', '')).on('input', function () {
        MEMORY.set('search', $(this).val());
        render();
    });

    $('#clients_list').on('click', '[data-client]', function (e) {

        e.preventDefault();

        current = Number($(this).attr('data-client'));
        detail = null;
        phishing = null;
        $('#client_modal_title').text(find(clients, current).company_name);
        $('#client_loading').prop('hidden', false);
        $('#client_plan').prop('hidden', true);
        $('#do_client_save').prop('disabled', true);
        modal('client_modal').show();

        loadPart('training_client_load', function (obj) {
            detail = obj;
        });

        loadPart('training_phish_client_load', function (obj) {
            phishing = obj;
        });
    });

    $('#client_plan').on('change', '.cplan__switch input', function () {

        var box = $(this).closest('.cplan');

        if ($(this).is(':checked') && box.find('[data-field=choice] option').length === 0) {
            $(this).prop('checked', false);
            toastr.error(box.attr('data-kind') === 'phishing' ? 'Build a campaign on the Phishing tab first.' : 'Build a program on the Programs tab first.');
            return;
        }

        box.each(showPlan);
    });

    $('#client_plan').on('change', 'select, input', function () {
        $('#do_client_save').prop('disabled', collect('training') + collect('phishing') === saved);
    });

    function collect(kind) {

        var rows = [];

        $('#client_' + kind + ' .cplan').each(function () {

            var row = {
                id: Number($(this).attr('data-id')),
                off: !$(this).find('.cplan__switch input').is(':checked')
            };

            $(this).find('[data-field]').each(function () {
                var name = $(this).attr('data-field');
                row[name] = name === 'start_month' ? $(this).val() : Number($(this).val());
            });

            rows.push(row);
        });

        return JSON.stringify(rows);
    }

    $('#do_client_save').click(function () {

        set_loading('#do_client_save', true);

        ApiDataSvc.apiCall('post', 'training_client_plan_save', {
            client_id: current,
            training: collect('training'),
            phishing: collect('phishing')
        }, function (data) {

            var obj = JSON.parse(data);
            set_loading('#do_client_save', false);

            if (obj.success) {
                modal('client_modal').hide();
                toastr.success($('#client_modal_title').text() + ' saved.');
                load();
            } else {
                toastr.error(obj.message);
            }
        });
    });

    function load() {
        ApiDataSvc.apiCall('post', 'training_clients_overview', {}, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                clients = obj.clients;
                build();
                render();
                MEMORY.scroll('.listpage__body');
            } else {
                toastr.error(obj.message);
            }
        });
    }

    load();

});
</script>
