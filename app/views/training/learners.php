<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Learners</h1>
        </div>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" id="do_learner_add" aria-label="New Learner" title="New Learner"><i class="fa-regular fa-plus"></i></button>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More Actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu">
                    <li><button type="button" class="dropdown-item" id="do_csv_open"><i class="fa-regular fa-file-import"></i> Import CSV</button></li>
                    <li><button type="button" class="dropdown-item" id="do_enroll_open"><i class="fa-regular fa-user-plus"></i> Enroll in Program</button></li>
                </ul>
            </div>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="learner_search" class="input roster__search" placeholder="Search learners" autocomplete="off" spellcheck="false" aria-label="Search Learners">
            <div class="roster__filters">
                <div class="roster__filter learners__client">
                    <label for="learner_client" class="visually-hidden">Client</label>
                    <select id="learner_client" class="form-control" data-style="form-control" data-live-search="true">
                        <?php foreach ($this->clients as $client) { ?>
                        <option value="<?php echo (int) $client['id']; ?>"<?php echo $client['id'] === $this->client_id ? ' selected' : ''; ?>><?php echo htmlspecialchars($client['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="roster__filter">
                    <label for="learner_status" class="visually-hidden">Status</label>
                    <select id="learner_status" class="form-control" data-style="form-control">
                        <option value="">All Statuses</option>
                        <option value="Active" selected>Active</option>
                        <option value="Paused">Paused</option>
                        <option value="Removed">Removed</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="panel__body panel__body--flush listpage__body">
            <table class="data listpage__table" id="learners_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Department</th>
                        <th scope="col">Manager</th>
                        <th scope="col" class="num">Programs</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody id="learners_list"></tbody>
            </table>
            <p class="tiles__empty" id="learners_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading learners&hellip;</p>
        </div>
    </div>
</div>

<?php require Main::app_path().'/app/views/training/learner_modal.php'; ?>

<div class="modal fade" data-bs-backdrop="static" id="csv_modal" tabindex="-1" aria-labelledby="csv_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="csv_modal_title">Import Learners</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="csv_file">CSV File</label>
                            <input type="file" class="form-control" id="csv_file" accept=".csv" aria-describedby="csv_hint">
                            <p class="panel__note" id="csv_hint">Columns: first_name, last_name, email, department, job_title, manager_email, is_manager. A learner already in this client is updated, never added twice.</p>
                        </div>
                    </div>
                </div>
                <p class="panel__note" id="csv_counts" hidden></p>
                <div class="learners__preview" id="csv_preview" hidden>
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col" class="num">Row</th>
                                <th scope="col">Name</th>
                                <th scope="col">Email</th>
                                <th scope="col">Department</th>
                                <th scope="col">Manager</th>
                                <th scope="col">Result</th>
                            </tr>
                        </thead>
                        <tbody id="csv_rows"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_csv_preview" class="btn btn--secondary">Preview</button>
                <button type="button" id="do_csv_apply" class="btn btn--primary" disabled>Import Learners</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="enroll_modal" tabindex="-1" aria-labelledby="enroll_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="enroll_modal_title">Enroll in Program</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="enroll_program">Program</label>
                            <select class="form-control" data-style="form-control" id="enroll_program"></select>
                        </div>
                    </div>
                </div>
                <fieldset>
                    <legend class="panel__title">Learners</legend>
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="enroll_all">
                        <label class="form-check-label" for="enroll_all">Select All Active Learners</label>
                    </div>
                    <div class="learners__picklist" id="enroll_list"></div>
                </fieldset>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_enroll" class="btn btn--primary">Enroll Learners</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var learners = [];
    var programs = [];
    var managers = [];
    var preview_rows = [];

    function client_id() {
        return parseInt($('#learner_client').val(), 10) || 0;
    }

    function status_dot(status) {
        var cls = status === 'Active' ? 'status--ok' : (status === 'Paused' ? 'status--moderate' : 'status--critical');
        return '<span class="status ' + cls + '">' + esc(status) + '</span>';
    }

    function render() {

        var term = $('#learner_search').val().trim().toLowerCase();
        var wanted = $('#learner_status').val();
        var html = '';
        var shown = 0;

        for (var i = 0; i < learners.length; i++) {

            var l = learners[i];
            var text = (l.name + ' ' + l.email + ' ' + l.department + ' ' + l.job_title).toLowerCase();

            if (wanted !== '' && l.status !== wanted) {
                continue;
            }

            if (term !== '' && text.indexOf(term) === -1) {
                continue;
            }

            shown++;

            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="/training/learner/id/' + l.id + '">' + esc(l.name) + '</a>'
                + '<span class="listpage__sub">' + esc(l.email) + '</span></td>'
                + '<td>' + esc(l.department) + (l.job_title ? '<span class="listpage__sub">' + esc(l.job_title) + '</span>' : '') + '</td>'
                + '<td>' + esc(l.manager_name) + (l.is_manager ? ' <span class="badge badge--inactive">Manager</span>' : '') + '</td>'
                + '<td class="num">' + l.program_count + '</td>'
                + '<td>' + status_dot(l.status) + '</td>'
                + '</tr>';
        }

        $('#learners_list').html(html);
        $('#learners_table').prop('hidden', shown === 0);
        $('#learners_empty').prop('hidden', shown > 0).text(learners.length === 0
            ? 'No learners yet.'
            : 'No learners match your search.');
    }

    function load() {

        $('#learners_table').prop('hidden', true);
        $('#learners_empty').prop('hidden', false).text('Loading learners\u2026');

        ApiDataSvc.apiCall('post', 'training_learners_list', {
            client_id: client_id()
        }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            learners = obj.learners;
            programs = obj.programs;
            managers = obj.managers;
            render();
        });
    }

    $("#learner_search").on("input", render);
    $("#learner_status").change(render);
    $("#learner_client").change(load);

    learner_form.saved = load;

    $('#do_learner_add').click(function () {
        learner_form_open(null, client_id(), managers);
    });

    $('#do_csv_open').click(function () {
        $('#csv_file').val('');
        $('#csv_preview, #csv_counts').prop('hidden', true);
        $('#do_csv_apply').prop('disabled', true);
        preview_rows = [];
        modal('csv_modal').show();
    });

    $("#csv_file").change(function () {
        $('#csv_preview, #csv_counts').prop('hidden', true);
        $('#do_csv_apply').prop('disabled', true);
    });

    $('#do_csv_preview').click(function () {

        var input = document.getElementById('csv_file');

        if (!input.files || input.files.length === 0) {
            $('#csv_file').addClass('is-invalid').focus();
            toastr.error('Choose a CSV file.');
            return;
        }

        $('#csv_file').removeClass('is-invalid');

        var body = new FormData();
        body.append('client_id', client_id());
        body.append('csv_file', input.files[0]);

        var csrf = document.querySelector('meta[name="csrf-token"]');

        if (csrf) {
            body.append('csrf_token', csrf.getAttribute('content'));
        }

        set_loading('#do_csv_preview', true);

        $.ajax({
            url: ApiDataSvc.baseUrl + 'training_learners_csv_preview',
            type: 'POST',
            data: body,
            processData: false,
            contentType: false
        }).always(function (data) {

            set_loading('#do_csv_preview', false);

            var obj;

            try {
                obj = JSON.parse(typeof data === 'string' ? data : (data && data.responseText) || '');
            } catch (e) {
                toastr.error('The file could not be read. Please try again.');
                return;
            }

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            preview_rows = obj.rows;

            var html = '';

            for (var i = 0; i < obj.rows.length; i++) {

                var r = obj.rows[i];
                var result = '';

                if (r.errors.length > 0) {
                    result = '<span class="status status--critical">Skipped</span><ul class="learners__errors">';
                    for (var e = 0; e < r.errors.length; e++) {
                        result += '<li>' + esc(r.errors[e]) + '</li>';
                    }
                    result += '</ul>';
                } else {
                    result = '<span class="status ' + (r.action === 'Add' ? 'status--ok' : 'status--info') + '">' + (r.action === 'Add' ? 'Will Add' : 'Will Update') + '</span>';
                }

                html += '<tr>'
                    + '<td class="num">' + parseInt(r.line, 10) + '</td>'
                    + '<td>' + esc(r.first_name + ' ' + r.last_name) + '</td>'
                    + '<td>' + esc(r.email) + '</td>'
                    + '<td>' + esc(r.department) + '</td>'
                    + '<td>' + esc(r.manager_email) + '</td>'
                    + '<td>' + result + '</td>'
                    + '</tr>';
            }

            $('#csv_rows').html(html);
            $('#csv_preview').prop('hidden', false);
            $('#csv_counts').prop('hidden', false).text(obj.counts.Add + ' to add, ' + obj.counts.Update + ' to update, ' + obj.counts.Skip + ' skipped. Nothing is saved until you import.');
            $('#do_csv_apply').prop('disabled', (obj.counts.Add + obj.counts.Update) === 0);
        });
    });

    $('#do_csv_apply').click(function () {

        set_loading('#do_csv_apply', true);

        ApiDataSvc.apiCall('post', 'training_learners_csv_apply', {
            client_id: client_id(),
            rows: JSON.stringify(preview_rows)
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_csv_apply', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            modal('csv_modal').hide();
            toastr.success(obj.message);

            if (obj.invites && obj.invites.length > 0) {
                learner_invites_show(obj.invites);
            }

            load();
        });
    });

    $('#do_enroll_open').click(function () {

        if (programs.length === 0) {
            toastr.error('This client has no program to enroll in yet.');
            return;
        }

        var options = '';

        for (var i = 0; i < programs.length; i++) {
            options += '<option value="' + parseInt(programs[i].id, 10) + '">' + esc(programs[i].title) + ' (' + esc(programs[i].program_status) + ')</option>';
        }

        $('#enroll_program').html(options);

        if ($.fn.selectpicker) {
            $('#enroll_program').selectpicker('refresh');
        }

        var list = '';

        for (var j = 0; j < learners.length; j++) {
            if (learners[j].status !== 'Active') {
                continue;
            }
            list += '<div class="form-check"><input type="checkbox" class="form-check-input enroll_pick" id="enroll_' + learners[j].id + '" value="' + learners[j].id + '">'
                + '<label class="form-check-label" for="enroll_' + learners[j].id + '">' + esc(learners[j].name) + ' <span class="listpage__sub">' + esc(learners[j].email) + '</span></label></div>';
        }

        $('#enroll_list').html(list === '' ? '<p class="roster__none">No active learners in this client.</p>' : list);
        $('#enroll_all').prop('checked', false);
        modal('enroll_modal').show();
    });

    $("#enroll_all").change(function () {
        $('.enroll_pick').prop('checked', $(this).is(':checked'));
    });

    $('#do_enroll').click(function () {

        var ids = [];

        $('.enroll_pick:checked').each(function () {
            ids.push(parseInt($(this).val(), 10));
        });

        if (ids.length === 0) {
            toastr.error('Choose at least one learner.');
            return;
        }

        set_loading('#do_enroll', true);

        ApiDataSvc.apiCall('post', 'training_learners_enroll', {
            program_id: $('#enroll_program').val(),
            learner_ids: JSON.stringify(ids)
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_enroll', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            modal('enroll_modal').hide();
            toastr.success(obj.message);
            load();
        });
    });

    load();
});
</script>
