<div class="panel record__panel" id="client_training_panel">
    <div class="panel__head">
        <h2 class="panel__title">Training</h2>
        <span class="page__actions">
            <button type="button" class="btn btn--icon" id="do_training_assign_open" aria-label="Assign Program" title="Assign Program"><i class="fa-regular fa-plus"></i></button>
            <span class="dropdown">
                <button type="button" class="btn btn--icon" id="training_panel_menu" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More training actions" title="More"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button type="button" class="dropdown-item" id="do_training_people_open"><i class="fa-regular fa-users"></i> People</button></li>
                    <li><button type="button" class="dropdown-item" id="do_training_settings_open"><i class="fa-regular fa-gear"></i> Training Settings</button></li>
                </ul>
            </span>
        </span>
    </div>
    <div class="panel__body panel__body--flush tclient__scroll">
        <table class="data listpage__table" id="training_assignments_table" hidden>
            <thead>
                <tr>
                    <th scope="col">Program</th>
                    <th scope="col">Started</th>
                    <th scope="col">Current Month</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody id="training_assignments_list"></tbody>
        </table>
        <p class="tiles__empty" id="training_assignments_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading training&hellip;</p>
    </div>
</div>

<div class="modal fade" id="training_people_modal" tabindex="-1" aria-labelledby="training_people_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_people_title">People</h2>
                <span class="page__actions ms-auto">
                    <button type="button" class="btn btn--icon" id="do_training_person_open" aria-label="Add Person" title="Add Person"><i class="fa-regular fa-plus"></i></button>
                    <span class="dropdown">
                        <button type="button" class="btn btn--icon" id="training_people_menu" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More people actions" title="More"><i class="fa-regular fa-ellipsis"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><button type="button" class="dropdown-item" id="do_training_import_open"><i class="fa-regular fa-file-csv"></i> Import CSV</button></li>
                        </ul>
                    </span>
                </span>
                <button type="button" class="btn-close ms-3" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <table class="data listpage__table" id="training_people_table" hidden>
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Email</th>
                            <th scope="col">This Month</th>
                            <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody id="training_people_list"></tbody>
                </table>
                <p class="tiles__empty" id="training_people_empty" hidden></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="training_settings_modal" tabindex="-1" aria-labelledby="training_settings_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_settings_title">Training Settings</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <h3 class="tclient__group">Schedule</h3>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="training_send_day">Send Day</label>
                        <select id="training_send_day" class="selectpicker" data-style="form-control" data-width="100%" data-size="8" data-container="body"></select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="training_send_time">Send Time</label>
                        <select id="training_send_time" class="selectpicker" data-style="form-control" data-width="100%" data-size="8" data-container="body"></select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="training_due_window">Due Window (Days)</label>
                        <input type="text" class="form-control" id="training_due_window" inputmode="numeric" maxlength="3" autocomplete="off">
                    </div>
                    <div class="col-12 tclient__group-head">
                        <h3 class="tclient__group">Email</h3>
                        <span class="dropdown">
                            <button type="button" class="btn btn--secondary btn--sm dropdown-toggle" id="training_merge_btn" data-bs-toggle="dropdown" aria-expanded="false">Insert Field</button>
                            <ul class="dropdown-menu dropdown-menu-end" id="training_merge_menu"></ul>
                        </span>
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="training_email_subject">Email Subject</label>
                        <input type="text" class="form-control" id="training_email_subject" maxlength="200" autocomplete="off">
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="training_email_message">Email Message</label>
                        <textarea class="form-control form-control--notes" id="training_email_message"></textarea>
                    </div>
                    <div class="col-12">
                        <h3 class="tclient__group">Directory</h3>
                    </div>
                    <div class="col-12 tclient__directory">
                        <span id="training_directory_status"></span>
                        <span class="page__actions">
                            <button type="button" class="btn btn--secondary btn--sm" id="do_training_connect_microsoft" data-provider="Microsoft" hidden><i class="fa-brands fa-microsoft"></i> Connect Microsoft</button>
                            <button type="button" class="btn btn--secondary btn--sm" id="do_training_connect_google" data-provider="Google" hidden><i class="fa-brands fa-google"></i> Connect Google</button>
                            <button type="button" class="btn btn--secondary btn--sm" id="do_training_consent_copy" hidden><i class="fa-regular fa-link"></i> Copy Approval Link</button>
                            <button type="button" class="btn btn--secondary btn--sm" id="do_training_sync" hidden><i class="fa-regular fa-arrows-rotate"></i> Sync Now</button>
                            <button type="button" class="btn btn--destructive btn--sm" id="do_training_disconnect_open" hidden><i class="fa-regular fa-link-slash"></i> Disconnect</button>
                        </span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_training_settings_save" class="btn btn--primary">Save Settings</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="training_assign_modal" tabindex="-1" aria-labelledby="training_assign_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_assign_title">Assign Program</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="training_assign_program">Program</label>
                        <select id="training_assign_program" class="selectpicker" data-style="form-control" data-width="100%" data-live-search="true" data-size="8" data-container="body" title="Choose a program"></select>
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="training_assign_start">Start Month</label>
                        <select id="training_assign_start" class="selectpicker" data-style="form-control" data-width="100%" data-size="8" data-container="body" title="Choose a month"></select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_training_assign" class="btn btn--primary">Assign Program</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="training_person_add_modal" tabindex="-1" aria-labelledby="training_person_add_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_person_add_title">Add Person</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="training_person_name">Name</label>
                        <input type="text" class="form-control" id="training_person_name" maxlength="250" autocomplete="off">
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="training_person_email">Email</label>
                        <input type="email" class="form-control" id="training_person_email" maxlength="250" autocomplete="off" autocapitalize="none" spellcheck="false">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_training_person_add" class="btn btn--primary">Add Person</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="training_import_modal" tabindex="-1" aria-labelledby="training_import_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_import_title">Import CSV</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="training_import_file">CSV File</label>
                        <input type="file" class="form-control" id="training_import_file" accept=".csv,text/csv">
                    </div>
                </div>
                <p class="import__hint mt-3 mb-0">The first row names the columns: Email, plus Name or First Name and Last Name.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_training_import" class="btn btn--primary">Import</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="training_connect_modal" tabindex="-1" aria-labelledby="training_connect_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_connect_title">Connect Microsoft</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group" id="training_connect_tenant_group">
                        <label for="training_connect_tenant">Microsoft Domain</label>
                        <input type="text" class="form-control" id="training_connect_tenant" maxlength="250" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="contoso.com">
                    </div>
                    <div class="col-md-12 form-group" id="training_connect_admin_group">
                        <label for="training_connect_admin">Google Admin Email</label>
                        <input type="email" class="form-control" id="training_connect_admin" maxlength="250" autocomplete="off" autocapitalize="none" spellcheck="false">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_training_connect" class="btn btn--primary">Connect</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="training_confirm_modal" tabindex="-1" aria-labelledby="training_confirm_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_confirm_title"></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="training_confirm_text"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_training_confirm" class="btn btn--destructive"></button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="training_person_modal" tabindex="-1" aria-labelledby="training_person_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_person_title"></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="training_person_body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var tc_client_id = <?php echo (int) $this->client['id']; ?>;
    var tc = {
        assignments: [],
        people: [],
        programs: [],
        start_months: [],
        directory: null
    };
    var tc_provider = '';
    var tc_parent = null;
    var ts_target = 'training_email_message';
    var tc_confirm = null;
    var TC_EMAIL = /^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+$/;
    var TC_ASSIGNMENT_TONE = {
        'Active': 'status--ok',
        'Paused': 'status--moderate',
        'Completed': 'status--info'
    };
    var TC_MONTH_TONE = {
        'Done': 'status--ok',
        'Not Done': 'status--moderate'
    };

    function tc_menu(id, label, items) {

        var html = '<span class="dropdown tclient__menu">'
            + '<button type="button" class="btn btn--tertiary btn--sm" data-bs-toggle="dropdown" data-bs-popper-config=\'{"strategy":"fixed"}\' aria-expanded="false" aria-label="' + esc(label) + '" id="' + id + '"><i class="fa-regular fa-ellipsis"></i></button>'
            + '<ul class="dropdown-menu dropdown-menu-end">';

        for (var i = 0; i < items.length; i++) {

            if (items[i].danger && i > 0 && !items[i - 1].danger) {
                html += '<li><hr class="dropdown-divider"></li>';
            }

            html += '<li><button type="button" class="dropdown-item' + (items[i].danger ? ' dropdown-item--danger' : '') + '" data-action="' + items[i].action + '" data-id="' + items[i].id + '"><i class="fa-regular ' + items[i].icon + '"></i> ' + items[i].text + '</button></li>';
        }

        return html + '</ul></span>';
    }

    function tc_render_assignments() {

        var html = '';
        var list = tc.assignments;

        for (var i = 0; i < list.length; i++) {

            var a = list[i];
            var items = [];

            if (a.assignment_status === 'Active') {
                items.push({
                    action: 'pause',
                    id: a.id,
                    icon: 'fa-pause',
                    text: 'Pause'
                });
            }

            if (a.assignment_status === 'Paused') {
                items.push({
                    action: 'resume',
                    id: a.id,
                    icon: 'fa-play',
                    text: 'Resume'
                });
            }

            if (a.assignment_status !== 'Completed') {
                items.push({
                    action: 'end',
                    id: a.id,
                    icon: 'fa-stop',
                    text: 'End',
                    danger: true
                });
            }

            items.push({
                action: 'remove',
                id: a.id,
                icon: 'fa-trash-can',
                text: 'Remove Program',
                danger: true
            });

            html += '<tr>'
                + '<td><span class="listpage__name">' + esc(a.program_name) + '</span></td>'
                + '<td>' + esc(a.started) + '</td>'
                + '<td>' + (a.current_month > 0 ? 'Month ' + a.current_month + ' of ' + a.months : '') + '</td>'
                + '<td><span class="status ' + (TC_ASSIGNMENT_TONE[a.assignment_status] || '') + '">' + esc(a.assignment_status) + '</span></td>'
                + '<td class="actions">' + (items.length > 0 ? tc_menu('training_assignment_menu_' + a.id, 'Assignment actions', items) : '') + '</td>'
                + '</tr>';
        }

        $('#training_assignments_list').html(html);
        $('#training_assignments_table').prop('hidden', list.length === 0);
        $('#training_assignments_empty').prop('hidden', list.length > 0).text('No programs assigned to this client yet.');
    }

    function tc_render_people() {

        var html = '';
        var list = tc.people;

        for (var i = 0; i < list.length; i++) {

            var p = list[i];

            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="#" data-action="person" data-id="' + p.id + '">' + esc(p.person_name) + '</a></td>'
                + '<td>' + esc(p.email) + '</td>'
                + '<td>' + (p.this_month === '' ? '' : '<span class="status ' + (TC_MONTH_TONE[p.this_month] || '') + '">' + esc(p.this_month) + '</span>') + '</td>'
                + '<td class="actions">' + tc_menu('training_person_menu_' + p.id, 'Person actions', [
                    {
                        action: 'remove',
                        id: p.id,
                        icon: 'fa-trash-can',
                        text: 'Remove',
                        danger: true
                    }
                ]) + '</td>'
                + '</tr>';
        }

        $('#training_people_list').html(html);
        $('#training_people_table').prop('hidden', list.length === 0);
        $('#training_people_empty').prop('hidden', list.length > 0).text('No people for this client yet.');
    }

    function tc_render_directory() {

        var d = tc.directory;

        $('.tclient__directory .btn').prop('hidden', true);

        if (d === null) {
            return;
        }

        $('#training_directory_status').text(d.status_text);

        if (d.connected) {
            $('#do_training_sync').prop('hidden', false);
            $('#do_training_consent_copy').prop('hidden', d.consent_url === '');
            $('#do_training_disconnect_open').prop('hidden', !d.can_manage);
        } else if (d.can_manage) {
            $('#do_training_connect_microsoft, #do_training_connect_google').prop('hidden', false);
        }
    }

    function tc_child(id) {

        var open = null;

        if ($('#training_people_modal').hasClass('show')) {
            open = 'training_people_modal';
        } else if ($('#training_settings_modal').hasClass('show')) {
            open = 'training_settings_modal';
        }

        tc_parent = open;

        if (open === null) {
            modal(id).show();
            return;
        }

        $('#' + open).one('hidden.bs.modal', function () {
            modal(id).show();
        });
        modal(open).hide();
    }

    $('#training_person_add_modal, #training_import_modal, #training_connect_modal, #training_confirm_modal, #training_person_modal').on('hidden.bs.modal', function () {

        var back = tc_parent;

        tc_parent = null;

        if (back !== null) {
            modal(back).show();
        }
    });

    function tc_apply(obj) {

        if (obj.assignments !== undefined) {
            tc.assignments = obj.assignments;
            tc_render_assignments();
        }

        if (obj.people !== undefined) {
            tc.people = obj.people;
            tc_render_people();
        }

        if (obj.directory !== undefined) {
            tc.directory = obj.directory;
            tc_render_directory();
        }
    }

    function tc_call(action, values, button, done) {

        set_loading(button, true);

        values.client_id = tc_client_id;

        ApiDataSvc.apiCall('post', action, values, function (data) {

            var obj = JSON.parse(data);

            set_loading(button, false);

            if (obj.success) {
                tc_apply(obj);

                if (obj.message !== '') {
                    toastr.success(obj.message);
                }

                if (done) {
                    done(obj);
                }
            } else {
                toastr.error(obj.message);
            }
        });
    }

    function tc_find(list, id) {

        for (var i = 0; i < list.length; i++) {
            if (list[i].id === id) {
                return list[i];
            }
        }

        return null;
    }

    function tc_fill(id, options) {
        $('#' + id).html(options);
        $('#' + id).selectpicker('refresh');
        $('#' + id).selectpicker('val', '');
    }

    function tc_ask(title, text, label, run) {
        tc_confirm = run;
        $('#training_confirm_title').text(title);
        $('#training_confirm_text').text(text);
        $('#do_training_confirm').text(label);
        tc_child('training_confirm_modal');
    }

    $('#do_training_confirm').click(function () {
        if (tc_confirm !== null) {
            tc_confirm();
        }
    });

    $('#do_training_assign_open').click(function () {

        var programs = '';
        var months = '';

        for (var i = 0; i < tc.programs.length; i++) {
            programs += '<option value="' + tc.programs[i].id + '" data-subtext="' + tc.programs[i].months + (tc.programs[i].months === 1 ? ' month' : ' months') + '">' + esc(tc.programs[i].program_name) + '</option>';
        }

        for (var j = 0; j < tc.start_months.length; j++) {
            months += '<option value="' + esc(tc.start_months[j].value) + '">' + esc(tc.start_months[j].label) + '</option>';
        }

        tc_fill('training_assign_program', programs);
        tc_fill('training_assign_start', months);

        if (tc.start_months.length > 0) {
            $('#training_assign_start').selectpicker('val', tc.start_months[0].value);
        }

        modal('training_assign_modal').show();
    });

    $('#do_training_assign').click(function () {

        var program_id = $('#training_assign_program').val() || '';
        var start_month = $('#training_assign_start').val() || '';

        if (program_id === '') {
            toastr.error('Choose a program.');
            return;
        }

        if (start_month === '') {
            toastr.error('Choose a start month.');
            return;
        }

        tc_call('training_client_assign', {
            program_id: program_id,
            start_month: start_month
        }, '#do_training_assign', function () {
            modal('training_assign_modal').hide();
        });
    });

    $('#training_assignments_list').on('click', '[data-action]', function () {

        var id = parseInt($(this).attr('data-id'), 10);
        var change = $(this).attr('data-action');
        var assignment = tc_find(tc.assignments, id);

        if (assignment === null) {
            return;
        }

        if (change === 'remove') {
            tc_ask('Remove Program', 'Remove ' + assignment.program_name + ' from this client? Its training history for this program is deleted too. This cannot be undone.', 'Remove Program', function () {
                tc_call('training_client_assignment_change', {
                    assignment_id: id,
                    change: 'remove'
                }, '#do_training_confirm', function () {
                    modal('training_confirm_modal').hide();
                });
            });
            return;
        }

        if (change === 'end') {
            tc_ask('End Program', 'End ' + assignment.program_name + ' for this client? No more months are sent.', 'End Program', function () {
                tc_call('training_client_assignment_change', {
                    assignment_id: id,
                    change: 'end'
                }, '#do_training_confirm', function () {
                    modal('training_confirm_modal').hide();
                });
            });
            return;
        }

        tc_call('training_client_assignment_change', {
            assignment_id: id,
            change: change
        }, '#training_assignment_menu_' + id);
    });

    $('#do_training_person_open').click(function () {
        $('#training_person_name, #training_person_email').val('').removeClass('is-invalid');
        tc_child('training_person_add_modal');
    });

    $('#training_person_add_modal').on('shown.bs.modal', function () {
        $('#training_person_name').focus();
    });

    $('#training_person_email').on('keydown', function (e) {
        if (e.key === 'Enter') {
            $('#do_training_person_add').click();
        }
    });

    $('#do_training_person_add').click(function () {

        var name = $('#training_person_name').val().trim();
        var email = $('#training_person_email').val().trim().toLowerCase();

        $('#training_person_add_modal .form-control').removeClass('is-invalid');

        if (name === '') {
            $('#training_person_name').addClass('is-invalid').focus();
            toastr.error('Enter a name.');
            return;
        }

        if (!TC_EMAIL.test(email)) {
            $('#training_person_email').addClass('is-invalid').focus();
            toastr.error('Enter a valid email.');
            return;
        }

        tc_call('training_client_person_add', {
            person_name: name,
            email: email
        }, '#do_training_person_add', function () {
            modal('training_person_add_modal').hide();
        });
    });

    $('#training_people_list').on('click', '[data-action]', function (e) {

        var id = parseInt($(this).attr('data-id'), 10);
        var person = tc_find(tc.people, id);

        e.preventDefault();

        if (person === null) {
            return;
        }

        if ($(this).attr('data-action') === 'remove') {
            tc_ask('Remove Person', 'Remove ' + person.person_name + ' from training?', 'Remove Person', function () {
                tc_call('training_client_person_remove', {
                    person_id: id
                }, '#do_training_confirm', function () {
                    modal('training_confirm_modal').hide();
                });
            });
            return;
        }

        tc_open_person(person);
    });

    function tc_open_person(person) {

        $('#training_person_title').text(person.person_name);
        $('#training_person_body').html('<p class="tiles__empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading&hellip;</p>');
        tc_child('training_person_modal');

        ApiDataSvc.apiCall('post', 'training_client_person', {
            client_id: tc_client_id,
            person_id: person.id
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                tc_render_person(obj);
            } else {
                $('#training_person_body').html('<p class="tiles__empty">' + esc(obj.message) + '</p>');
                toastr.error(obj.message);
            }
        });
    }

    function tc_render_person(obj) {

        var html = '';

        for (var i = 0; i < obj.months.length; i++) {

            var m = obj.months[i];

            html += '<section class="tclient__month">'
                + '<div class="tclient__month-head">'
                + '<div><span class="listpage__name">' + esc(m.month) + '</span><span class="listpage__sub">' + esc(m.module_title) + ' &middot; ' + esc(m.program_name) + ', Month ' + m.month_number + '</span></div>'
                + (m.finished !== '' ? '<span class="status status--ok">Finished ' + esc(m.finished) + '</span>' : '<span class="status status--info">Not Finished</span>')
                + '</div>';

            if (m.answers.length > 0) {

                html += '<table class="data listpage__table"><thead><tr><th scope="col">Question</th><th scope="col">Answer</th><th scope="col">Result</th></tr></thead><tbody>';

                for (var j = 0; j < m.answers.length; j++) {
                    html += '<tr>'
                        + '<td>' + esc(m.answers[j].question_text) + '</td>'
                        + '<td>' + esc(m.answers[j].chosen_text) + '</td>'
                        + '<td><span class="status ' + (m.answers[j].is_correct ? 'status--ok' : 'status--critical') + '">' + (m.answers[j].is_correct ? 'Correct' : 'Incorrect') + '</span></td>'
                        + '</tr>';
                }

                html += '</tbody></table>';
            }

            html += '</section>';
        }

        if (html === '') {
            html = '<p class="tiles__empty">No training has been sent to this person yet.</p>';
        }

        $('#training_person_title').text(obj.person.person_name);
        $('#training_person_body').html(html);
    }

    $('#do_training_import_open').click(function () {
        $('#training_import_file').val('').removeClass('is-invalid');
        tc_child('training_import_modal');
    });

    $('#do_training_import').click(function () {

        var file = $('#training_import_file')[0].files[0];
        var form_data = new FormData();

        $('#training_import_file').removeClass('is-invalid');

        if (!file) {
            $('#training_import_file').addClass('is-invalid');
            toastr.error('Choose a CSV file.');
            return;
        }

        form_data.append('csv_file', file);
        form_data.append('client_id', tc_client_id);
        form_data.append('csrf_token', $('meta[name="csrf-token"]').attr('content'));

        set_loading('#do_training_import', true);

        $.ajax({
            url: '/api/training_client_import',
            type: 'POST',
            data: form_data,
            processData: false,
            contentType: false,
            success: function (data) {

                var obj = JSON.parse(data);

                set_loading('#do_training_import', false);

                if (obj.success) {
                    tc_apply(obj);
                    modal('training_import_modal').hide();
                    toastr.success(obj.message);

                    if (obj.skipped.length > 0) {
                        toastr.warning(esc(obj.skipped.join('\n')).replace(/\n/g, '<br>'));
                    }
                } else {
                    toastr.error(obj.message);
                }
            },
            error: function () {
                set_loading('#do_training_import', false);
                toastr.error('The file could not be imported.');
            }
        });
    });

    $('#do_training_connect_microsoft, #do_training_connect_google').click(function () {

        tc_provider = $(this).attr('data-provider');

        $('#training_connect_title').text('Connect ' + tc_provider);
        $('#training_connect_tenant_group').prop('hidden', tc_provider !== 'Microsoft');
        $('#training_connect_admin_group').prop('hidden', tc_provider !== 'Google');
        $('#training_connect_tenant, #training_connect_admin').val('').removeClass('is-invalid');
        tc_child('training_connect_modal');
    });

    $('#training_connect_modal').on('shown.bs.modal', function () {
        $(tc_provider === 'Microsoft' ? '#training_connect_tenant' : '#training_connect_admin').focus();
    });

    $('#do_training_connect').click(function () {

        var values = {
            provider: tc_provider
        };

        $('#training_connect_modal .form-control').removeClass('is-invalid');

        if (tc_provider === 'Microsoft') {

            values.tenant = $('#training_connect_tenant').val().trim().toLowerCase().replace(/^https?:\/\//, '').replace(/\/.*$/, '');

            if (values.tenant === '') {
                $('#training_connect_tenant').addClass('is-invalid').focus();
                toastr.error('Enter the client\'s Microsoft domain.');
                return;
            }
        } else {

            values.admin_email = $('#training_connect_admin').val().trim().toLowerCase();

            if (!TC_EMAIL.test(values.admin_email)) {
                $('#training_connect_admin').addClass('is-invalid').focus();
                toastr.error('Enter a valid email.');
                return;
            }
        }

        tc_call('training_client_directory_connect', values, '#do_training_connect', function () {
            modal('training_connect_modal').hide();
        });
    });

    $('#do_training_consent_copy').click(function () {

        var url = tc.directory === null ? '' : tc.directory.consent_url;

        if (url === '') {
            return;
        }

        navigator.clipboard.writeText(url).then(function () {
            toastr.success('Approval link copied. Send it to the client\'s Microsoft administrator.');
        }, function () {
            toastr.error('The link could not be copied.');
        });
    });

    $('#do_training_sync').click(function () {
        tc_call('training_client_directory_sync', {}, '#do_training_sync');
    });

    $('#do_training_disconnect_open').click(function () {
        tc_ask('Disconnect', 'Disconnect ' + tc.directory.provider + '? The people stay and are managed by hand.', 'Disconnect', function () {
            tc_call('training_client_directory_disconnect', {}, '#do_training_confirm', function () {
                modal('training_confirm_modal').hide();
            });
        });
    });

    $('#do_training_people_open').click(function () {
        modal('training_people_modal').show();
    });

    function ts_options(id, list, value, can_edit) {

        var html = '';

        for (var i = 0; i < list.length; i++) {
            html += '<option value="' + esc(list[i].value) + '">' + esc(list[i].label) + '</option>';
        }

        $('#' + id).selectpicker('destroy');
        $('#' + id).html(html).prop('disabled', !can_edit);
        $('#' + id).selectpicker();
        $('#' + id).selectpicker('val', value);
    }

    $('#training_due_window').on('input', function () {
        $(this).val($(this).val().replace(/[^0-9]/g, ''));
    });

    $('#training_email_subject, #training_email_message').on('focus', function () {
        ts_target = $(this).attr('id');
    });

    $('#training_merge_menu').on('click', '[data-insert]', function () {

        var field = document.getElementById(ts_target);
        var text = $(this).attr('data-insert');
        var start = field.selectionStart === null ? field.value.length : field.selectionStart;
        var end = field.selectionEnd === null ? field.value.length : field.selectionEnd;

        field.value = field.value.slice(0, start) + text + field.value.slice(end);
        field.focus();
        field.setSelectionRange(start + text.length, start + text.length);
    });

    $('#do_training_settings_open').click(function () {

        set_loading('#training_panel_menu', true);

        ApiDataSvc.apiCall('post', 'training_settings_load', {
            client_id: tc_client_id
        }, function (data) {

            var obj = JSON.parse(data);
            var menu = '';

            set_loading('#training_panel_menu', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            ts_options('training_send_day', obj.send_days, obj.settings.send_day, obj.can_edit);
            ts_options('training_send_time', obj.send_times, obj.settings.send_time, obj.can_edit);

            for (var i = 0; i < obj.merge_fields.length; i++) {
                menu += '<li><button type="button" class="dropdown-item" data-insert="' + esc(obj.merge_fields[i].insert) + '">' + esc(obj.merge_fields[i].label) + '</button></li>';
            }

            $('#training_merge_menu').html(menu);
            $('#training_due_window').val(obj.settings.due_window_days);
            $('#training_email_subject').val(obj.settings.email_subject);
            $('#training_email_message').val(obj.settings.email_message);
            $('#training_settings_modal .form-control').removeClass('is-invalid');
            $('#training_settings_modal').find('input, textarea').prop('disabled', !obj.can_edit);
            $('#training_merge_btn').prop('disabled', !obj.can_edit);
            $('#do_training_settings_save').prop('hidden', !obj.can_edit);
            tc_apply(obj);
            modal('training_settings_modal').show();
        });
    });

    $('#do_training_settings_save').click(function () {

        var values = {
            send_day: $('#training_send_day').val() || '',
            send_time: $('#training_send_time').val() || '',
            due_window_days: $('#training_due_window').val().trim(),
            email_subject: $('#training_email_subject').val().trim(),
            email_message: $('#training_email_message').val().trim()
        };

        $('#training_settings_modal .form-control').removeClass('is-invalid');

        if (values.due_window_days === '' || parseInt(values.due_window_days, 10) < 1) {
            $('#training_due_window').addClass('is-invalid').focus();
            toastr.error('Enter the number of days people have to finish.');
            return;
        }

        if (values.email_subject === '') {
            $('#training_email_subject').addClass('is-invalid').focus();
            toastr.error('Enter an email subject.');
            return;
        }

        if (values.email_message === '') {
            $('#training_email_message').addClass('is-invalid').focus();
            toastr.error('Enter an email message.');
            return;
        }

        tc_call('training_settings_save', values, '#do_training_settings_save', function () {
            modal('training_settings_modal').hide();
        });
    });

    function tc_load() {

        ApiDataSvc.apiCall('post', 'training_client_load', {
            client_id: tc_client_id
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                tc.programs = obj.programs;
                tc.start_months = obj.start_months;
                tc_apply(obj);
            } else {
                $('#training_assignments_empty').text(obj.message);
                toastr.error(obj.message);
            }
        });
    }

    tc_load();

});
</script>
