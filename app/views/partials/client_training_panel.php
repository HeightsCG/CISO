<div class="panel record__panel" id="client_training_panel">
    <div class="panel__head">
        <h2 class="panel__title">Training</h2>
        <span class="page__actions">
            <button type="button" class="btn btn--icon" id="do_training_assign_open" aria-label="Assign Program" title="Assign Program"><i class="fa-regular fa-plus"></i></button>
            <span class="dropdown">
                <button type="button" class="btn btn--icon" id="training_panel_menu" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="More training actions" title="More"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button type="button" class="dropdown-item" id="do_training_people_open"><i class="fa-regular fa-users"></i> People</button></li>
                    <li><button type="button" class="dropdown-item" id="do_training_settings_open"><i class="fa-regular fa-gear"></i> Training Settings</button></li>
                    <li><a class="dropdown-item" href="/training/reports#client=<?php echo (int) $this->client['id']; ?>"><i class="fa-regular fa-chart-column"></i> Reports</a></li>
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
                    <th scope="col">Status</th>
                    <th scope="col">Current Month</th>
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
                        <button type="button" class="btn btn--icon" id="training_people_menu" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="More people actions" title="More"><i class="fa-regular fa-ellipsis"></i></button>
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
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content tset">
            <div class="modal-header">
                <h2 class="modal-title" id="training_settings_title">Training Settings</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-5 tset__column">
                        <section class="tset__card">
                            <h3 class="tset__title">Schedule</h3>
                            <div class="row g-3">
                                <div class="col-md-6 form-group">
                                    <label for="training_send_day">Send Day</label>
                                    <select id="training_send_day" class="selectpicker" data-style="form-control" data-width="100%" data-size="8" data-container="body"></select>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label for="training_send_time">Send Time</label>
                                    <select id="training_send_time" class="selectpicker" data-style="form-control" data-width="100%" data-size="8" data-container="body"></select>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label for="training_due_window">Days to Finish</label>
                                    <input type="text" class="form-control" id="training_due_window" inputmode="numeric" maxlength="3" autocomplete="off">
                                </div>
                                <div class="col-md-6 form-group">
                                    <label for="training_pass_score">Passing Score</label>
                                    <div class="input-suffix">
                                        <input type="text" class="form-control" id="training_pass_score" inputmode="numeric" maxlength="3" autocomplete="off">
                                        <span class="input-suffix__unit" aria-hidden="true">%</span>
                                    </div>
                                </div>
                            </div>
                        </section>
                        <section class="tset__card tset__card--fill">
                            <h3 class="tset__title">Directory</h3>
                            <div class="tset__source" data-provider="Microsoft">
                                <span class="tset__logo" aria-hidden="true"><i class="fa-brands fa-microsoft"></i></span>
                                <span class="tset__name">Microsoft 365<span class="tset__account"></span></span>
                                <button type="button" class="btn btn--secondary btn--sm" id="do_training_connect_microsoft" data-provider="Microsoft" aria-label="Connect Microsoft">Connect</button>
                            </div>
                            <div class="tset__source" data-provider="Google">
                                <span class="tset__logo" aria-hidden="true"><i class="fa-brands fa-google"></i></span>
                                <span class="tset__name">Google Workspace<span class="tset__account"></span></span>
                                <button type="button" class="btn btn--secondary btn--sm" id="do_training_connect_google" data-provider="Google" aria-label="Connect Google">Connect</button>
                            </div>
                            <p class="tset__error" id="training_directory_error" role="status" hidden></p>
                            <div class="tset__foot" id="training_directory_actions" hidden>
                                <span id="training_directory_synced"></span>
                                <span class="page__actions">
                                    <button type="button" class="btn btn--secondary btn--sm" id="do_training_sync">Sync Now</button>
                                    <button type="button" class="btn btn--destructive btn--sm" id="do_training_disconnect_open">Disconnect</button>
                                </span>
                            </div>
                        </section>
                    </div>
                    <div class="col-lg-7 tset__column">
                        <section class="tset__card tset__card--fill">
                            <h3 class="tset__title">Email</h3>
                            <div class="form-group">
                                <label for="training_email_subject">Subject</label>
                                <input type="text" class="form-control" id="training_email_subject" maxlength="200" autocomplete="off">
                            </div>
                            <div class="form-group tset__message">
                                <label for="training_email_message">Message</label>
                                <textarea class="form-control" id="training_email_message"></textarea>
                            </div>
                            <div class="tset__fields" id="training_merge_menu" role="group" aria-label="Insert a field"></div>
                        </section>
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
                        <select id="training_assign_program" class="selectpicker" data-style="form-control" data-width="100%" data-live-search="true" data-size="8" data-container="body"></select>
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="training_assign_start">Start Month</label>
                        <select id="training_assign_start" class="selectpicker" data-style="form-control" data-width="100%" data-size="8" data-container="body"></select>
                    </div>
                    <div class="col-md-12 form-group" id="training_assign_status_field">
                        <label for="training_assign_status">Status</label>
                        <select id="training_assign_status" class="selectpicker" data-style="form-control" data-width="100%" data-container="body">
                            <option value="0">Active</option>
                            <option value="1">Paused</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto modal-footer__aux">
                    <button type="button" id="do_training_assignment_remove" class="btn btn--destructive btn--trash" aria-label="Remove program" title="Remove program"><i class="fa-regular fa-trash-can"></i></button>
                </span>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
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
                <span class="me-auto modal-footer__aux">
                    <button type="button" id="do_training_person_remove" class="btn btn--destructive btn--trash" aria-label="Remove person" title="Remove person"><i class="fa-regular fa-trash-can"></i></button>
                </span>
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
        this_month: '',
        directory: null
    };
    var tc_channel = new BroadcastChannel('training_directory');
    var tc_parent = null;
    var tc_assignment = null;
    var tc_person_id = 0;
    var ts_target = 'training_email_message';
    var tc_confirm = null;
    var TC_EMAIL = /^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+$/;
    var TC_ASSIGNMENT_TONE = {
        'Active': 'is-ok',
        'Paused': 'is-partial',
        'Completed': 'is-none'
    };
    var TC_MONTH_TONE = {
        'Done': 'status--ok',
        'Not Done': 'status--moderate'
    };

    function tc_render_assignments() {

        var html = '';
        var list = tc.assignments;

        for (var i = 0; i < list.length; i++) {

            var a = list[i];

            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="#" data-assignment="' + a.id + '">' + esc(a.program_name) + '</a></td>'
                + '<td>' + esc(a.started) + '</td>'
                + '<td><span class="listpage__status"><span class="rollup__dot ' + (TC_ASSIGNMENT_TONE[a.assignment_status] || 'is-none') + '"></span>' + esc(a.assignment_status) + '</span></td>'
                + '<td>' + (a.current_month > 0 ? 'Month ' + a.current_month + ' of ' + a.months : '') + '</td>'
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
                + '</tr>';
        }

        $('#training_people_list').html(html);
        $('#training_people_table').prop('hidden', list.length === 0);
        $('#training_people_empty').prop('hidden', list.length > 0).text('No people for this client yet.');
    }

    function tc_render_directory() {

        var d = tc.directory;

        if (d === null) {
            return;
        }

        $('.tset__source').each(function () {

            var provider = $(this).attr('data-provider');
            var mine = d.connected && d.provider === provider;

            $(this).prop('hidden', d.connected && !mine);
            $(this).find('.tset__account').text(mine ? d.account : '');
            $(this).find('.btn').prop('hidden', !d.can_manage || (mine && d.error === '')).text(mine ? 'Sign In Again' : 'Connect');
        });

        $('#training_directory_error').text(d.error).prop('hidden', d.error === '');
        $('#training_directory_actions').prop('hidden', !d.connected);
        $('#training_directory_synced').text(d.synced === '' ? '' : 'Synced ' + d.synced);
        $('#do_training_disconnect_open').prop('hidden', !d.can_manage);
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

    $('#training_person_add_modal, #training_import_modal, #training_confirm_modal, #training_person_modal').on('hidden.bs.modal', function () {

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

    function tc_fill(id, options, value) {
        $('#' + id).selectpicker('destroy');
        $('#' + id).html(options);
        $('#' + id).selectpicker();
        $('#' + id).selectpicker('val', String(value));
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

    function tc_open_assign(assignment) {

        var programs = '';
        var months = '';
        var known = false;
        var ended = assignment !== null && assignment.assignment_status === 'Completed';

        if (tc.programs.length === 0) {
            toastr.error('Build a program on the Programs tab first.');
            return;
        }

        tc_assignment = assignment;

        for (var i = 0; i < tc.programs.length; i++) {
            programs += '<option value="' + tc.programs[i].id + '" data-subtext="' + tc.programs[i].months + (tc.programs[i].months === 1 ? ' month' : ' months') + '">' + esc(tc.programs[i].program_name) + '</option>';
        }

        for (var j = 0; j < tc.start_months.length; j++) {
            known = known || (assignment !== null && tc.start_months[j].value === assignment.start_month);
            months += '<option value="' + esc(tc.start_months[j].value) + '">' + esc(tc.start_months[j].label) + '</option>';
        }

        if (assignment !== null && !known) {
            months = '<option value="' + esc(assignment.start_month) + '">' + esc(assignment.started) + '</option>' + months;
        }

        $('#training_assign_program, #training_assign_start').prop('disabled', ended);
        tc_fill('training_assign_program', programs, assignment === null ? tc.programs[0].id : assignment.program_id);
        tc_fill('training_assign_start', months, assignment === null ? tc.this_month : assignment.start_month);
        tc_fill('training_assign_status', $('#training_assign_status').html(), assignment !== null && assignment.assignment_status === 'Paused' ? 1 : 0);
        $('#training_assign_status_field').prop('hidden', assignment === null || ended);
        $('#training_assign_title').text(assignment === null ? 'Assign Program' : (ended ? 'Completed Program' : 'Edit Program'));
        $('#do_training_assign').text(assignment === null ? 'Assign Program' : 'Save').prop('hidden', ended);
        $('#do_training_assignment_remove').prop('hidden', assignment === null);

        modal('training_assign_modal').show();
    }

    function tc_save_plan(program_id, button) {
        tc_call('training_client_plan_save', {
            training: JSON.stringify([
                {
                    id: tc_assignment === null ? 0 : tc_assignment.id,
                    choice: Number(program_id),
                    start_month: $('#training_assign_start').val(),
                    paused: Number($('#training_assign_status').val())
                }
            ])
        }, button, function () {
            modal('training_assign_modal').hide();
        });
    }

    $('#do_training_assign_open').click(function () {
        tc_open_assign(null);
    });

    $('#do_training_assign').click(function () {
        tc_save_plan($('#training_assign_program').val(), '#do_training_assign');
    });

    $('#training_assignments_list').on('click', '[data-assignment]', function (e) {
        e.preventDefault();
        tc_open_assign(tc_find(tc.assignments, parseInt($(this).attr('data-assignment'), 10)));
    });

    $('#do_training_assignment_remove').click(function () {

        var assignment = tc_assignment;

        if (assignment.assignment_status !== 'Completed') {
            tc_save_plan(0, '#do_training_assignment_remove');
            return;
        }

        $('#training_assign_modal').one('hidden.bs.modal', function () {
            tc_ask('Remove Program', 'Remove ' + assignment.program_name + ' from this client? Its training history for this program is deleted too. This cannot be undone.', 'Remove Program', function () {
                tc_call('training_client_assignment_remove', {
                    assignment_id: assignment.id
                }, '#do_training_confirm', function () {
                    modal('training_confirm_modal').hide();
                });
            });
        });
        modal('training_assign_modal').hide();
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

        tc_open_person(person);
    });

    $('#do_training_person_remove').click(function () {
        tc_call('training_client_person_remove', {
            person_id: tc_person_id
        }, '#do_training_person_remove', function () {
            modal('training_person_modal').hide();
        });
    });

    function tc_open_person(person) {

        tc_person_id = person.id;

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

            var score = '';
            if (m.question_count > 0) {
                var pct = Math.round(m.correct_count / m.question_count * 100);
                var tone = m.assessment_result === 'Failed' ? 'status--critical' : (m.assessment_result === 'Passed' ? 'status--ok' : 'status--info');
                score = ' <span class="status ' + tone + '">' + pct + '% &middot; ' + m.correct_count + '/' + m.question_count + (m.assessment_result !== '' ? ' &middot; ' + esc(m.assessment_result) : '') + '</span>';
            }

            html += '<section class="tclient__month">'
                + '<div class="tclient__month-head">'
                + '<div><span class="listpage__name">' + esc(m.month) + '</span><span class="listpage__sub">' + esc(m.module_title) + (m.program_name !== '' ? ' &middot; ' + esc(m.program_name) + (m.month_number > 0 ? ', Month ' + m.month_number : '') : '') + '</span></div>'
                + (m.finished !== '' ? '<span class="status status--ok">Finished ' + esc(m.finished) + '</span>' : '<span class="status status--info">Not Finished</span>')
                + score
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

        var button = '#' + $(this).attr('id');
        var left = Math.max(0, window.screenX + (window.outerWidth - 520) / 2);
        var top = Math.max(0, window.screenY + (window.outerHeight - 680) / 2);
        var sign_in = window.open('', 'training_directory', 'width=520,height=680,left=' + left + ',top=' + top);

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'training_client_directory_connect', {
            client_id: tc_client_id,
            provider: $(this).attr('data-provider')
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading(button, false);

            if (!obj.success) {

                if (sign_in) {
                    sign_in.close();
                }

                toastr.error(obj.message);
                return;
            }

            if (sign_in) {
                sign_in.location.href = obj.sign_in_url;
                sign_in.focus();
            } else {
                window.location.href = obj.sign_in_url;
            }
        });
    });

    tc_channel.onmessage = function (event) {

        if (event.data.client_id !== tc_client_id) {
            return;
        }

        if (event.data.ok) {
            toastr.success(event.data.message);
        } else {
            toastr.error(event.data.message);
        }

        tc_load();
    };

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
                menu += '<button type="button" class="tset__field" data-insert="' + esc(obj.merge_fields[i].insert) + '"><i class="fa-regular fa-plus" aria-hidden="true"></i> ' + esc(obj.merge_fields[i].label) + '</button>';
            }

            $('#training_merge_menu').html(menu);
            $('#training_due_window').val(obj.settings.due_window_days);
            $('#training_pass_score').val(obj.settings.pass_score);
            $('#training_email_subject').val(obj.settings.email_subject);
            $('#training_email_message').val(obj.settings.email_message);
            $('#training_settings_modal .form-control').removeClass('is-invalid');
            $('#training_settings_modal').find('input, textarea').prop('disabled', !obj.can_edit);
            $('#training_merge_menu').prop('hidden', !obj.can_edit);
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
            pass_score: $('#training_pass_score').val().trim(),
            email_subject: $('#training_email_subject').val().trim(),
            email_message: $('#training_email_message').val().trim()
        };

        $('#training_settings_modal .form-control').removeClass('is-invalid');

        if (values.due_window_days === '' || parseInt(values.due_window_days, 10) < 1) {
            $('#training_due_window').addClass('is-invalid').focus();
            toastr.error('Enter the number of days people have to finish.');
            return;
        }

        if (values.pass_score === '' || parseInt(values.pass_score, 10) < 0 || parseInt(values.pass_score, 10) > 100) {
            $('#training_pass_score').addClass('is-invalid').focus();
            toastr.error('Passing score must be between 0 and 100.');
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
                tc.this_month = obj.this_month;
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
