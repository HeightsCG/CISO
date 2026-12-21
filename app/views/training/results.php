<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Results</h1>
        </div>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--pill" id="do_export_open"><i class="fa-regular fa-file-export" aria-hidden="true"></i> Export</button>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar results__toolbar">
            <div class="roster__filters results__filters">
                <div class="roster__filter results__client">
                    <label for="results_client" class="visually-hidden">Client</label>
                    <select id="results_client" class="form-control" data-style="form-control" data-live-search="true" aria-label="Client">
                        <?php foreach ($this->clients as $client) { ?>
                        <option value="<?php echo (int) $client['id']; ?>"<?php echo $client['id'] === $this->client_id ? ' selected' : ''; ?>><?php echo htmlspecialchars($client['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="roster__filter results__program">
                    <label for="results_program" class="visually-hidden">Program</label>
                    <select id="results_program" class="form-control" data-style="form-control" aria-label="Program">
                        <option value="0">All Programs</option>
                    </select>
                </div>
                <div class="roster__filter results__date">
                    <label for="results_from" class="visually-hidden">From</label>
                    <input type="date" id="results_from" class="form-control" value="<?php echo htmlspecialchars($this->date_from, ENT_QUOTES, 'UTF-8'); ?>" placeholder="From" aria-label="From">
                </div>
                <div class="roster__filter results__date">
                    <label for="results_to" class="visually-hidden">To</label>
                    <input type="date" id="results_to" class="form-control" value="<?php echo htmlspecialchars($this->date_to, ENT_QUOTES, 'UTF-8'); ?>" placeholder="To" aria-label="To">
                </div>
            </div>
        </div>
        <div class="panel__head results__tabs">
            <nav class="subtabs" role="tablist" aria-label="Results">
                <button class="subtabs__link active" id="tab_overview_btn" data-bs-toggle="pill" data-bs-target="#tab_overview" type="button" role="tab" aria-controls="tab_overview" aria-selected="true">Overview</button>
                <button class="subtabs__link" id="tab_learners_btn" data-bs-toggle="pill" data-bs-target="#tab_learners" type="button" role="tab" aria-controls="tab_learners" aria-selected="false">Learners<span class="subtabs__count" id="count_learners"></span></button>
                <button class="subtabs__link" id="tab_missed_btn" data-bs-toggle="pill" data-bs-target="#tab_missed" type="button" role="tab" aria-controls="tab_missed" aria-selected="false">Most Missed Questions<span class="subtabs__count" id="count_missed"></span></button>
                <button class="subtabs__link" id="tab_certs_btn" data-bs-toggle="pill" data-bs-target="#tab_certs" type="button" role="tab" aria-controls="tab_certs" aria-selected="false">Certificates<span class="subtabs__count" id="count_certs"></span></button>
            </nav>
        </div>
        <div class="panel__body panel__body--flush listpage__body tab-content">
            <div class="tab-pane results__pane active" id="tab_overview" role="tabpanel" aria-labelledby="tab_overview_btn">
                <div id="overview_list"></div>
                <p class="tiles__empty" id="overview_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading results&hellip;</p>
            </div>
            <div class="tab-pane results__pane" id="tab_learners" role="tabpanel" aria-labelledby="tab_learners_btn">
                <table class="data listpage__table results__table" id="learners_table" hidden>
                    <thead>
                        <tr>
                            <th scope="col">Learner</th>
                            <th scope="col" class="num">Assigned</th>
                            <th scope="col" class="num">Completed</th>
                            <th scope="col" class="num">Overdue</th>
                            <th scope="col" class="num">Average Score</th>
                            <th scope="col">Last Activity</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody id="learners_list"></tbody>
                </table>
                <p class="tiles__empty" id="learners_empty"></p>
            </div>
            <div class="tab-pane results__pane" id="tab_missed" role="tabpanel" aria-labelledby="tab_missed_btn">
                <table class="data listpage__table results__table" id="missed_table" hidden>
                    <thead>
                        <tr>
                            <th scope="col">Question</th>
                            <th scope="col" class="num">Answered</th>
                            <th scope="col" class="num">Wrong Rate</th>
                            <th scope="col">Most Chosen Wrong Answer</th>
                        </tr>
                    </thead>
                    <tbody id="missed_list"></tbody>
                </table>
                <p class="tiles__empty" id="missed_empty"></p>
            </div>
            <div class="tab-pane results__pane" id="tab_certs" role="tabpanel" aria-labelledby="tab_certs_btn">
                <table class="data listpage__table results__table" id="certs_table" hidden>
                    <thead>
                        <tr>
                            <th scope="col">Learner</th>
                            <th scope="col">Certificate</th>
                            <th scope="col">Number</th>
                            <th scope="col">Issued</th>
                        </tr>
                    </thead>
                    <tbody id="certs_list"></tbody>
                </table>
                <p class="tiles__empty" id="certs_empty"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="learner_modal" tabindex="-1" aria-labelledby="learner_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="learner_modal_title">Learner Records</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <nav class="subtabs subtabs--page" role="tablist" aria-label="Learner Records">
                    <button class="subtabs__link active" id="rec_assign_btn" data-bs-toggle="pill" data-bs-target="#rec_assign" type="button" role="tab" aria-controls="rec_assign" aria-selected="true">Assignments</button>
                    <button class="subtabs__link" id="rec_compl_btn" data-bs-toggle="pill" data-bs-target="#rec_compl" type="button" role="tab" aria-controls="rec_compl" aria-selected="false">Completions</button>
                    <button class="subtabs__link" id="rec_quiz_btn" data-bs-toggle="pill" data-bs-target="#rec_quiz" type="button" role="tab" aria-controls="rec_quiz" aria-selected="false">Quiz Attempts</button>
                    <button class="subtabs__link" id="rec_sign_btn" data-bs-toggle="pill" data-bs-target="#rec_sign" type="button" role="tab" aria-controls="rec_sign" aria-selected="false">Sign-Offs</button>
                    <button class="subtabs__link" id="rec_cert_btn" data-bs-toggle="pill" data-bs-target="#rec_cert" type="button" role="tab" aria-controls="rec_cert" aria-selected="false">Certificates</button>
                </nav>
                <div class="tab-content results__records">
                    <div class="tab-pane active" id="rec_assign" role="tabpanel" aria-labelledby="rec_assign_btn"></div>
                    <div class="tab-pane" id="rec_compl" role="tabpanel" aria-labelledby="rec_compl_btn"></div>
                    <div class="tab-pane" id="rec_quiz" role="tabpanel" aria-labelledby="rec_quiz_btn"></div>
                    <div class="tab-pane" id="rec_sign" role="tabpanel" aria-labelledby="rec_sign_btn"></div>
                    <div class="tab-pane" id="rec_cert" role="tabpanel" aria-labelledby="rec_cert_btn"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn--secondary do_learner_export" data-format="csv"><i class="fa-regular fa-file-csv" aria-hidden="true"></i> Export CSV</button>
                <button type="button" class="btn btn--primary do_learner_export" data-format="xlsx"><i class="fa-regular fa-file-excel" aria-hidden="true"></i> Export Excel</button>
            </div>
        </div>
    </div>
</div>

<?php if ($this->can_correct) { ?>
<div class="modal fade" data-bs-backdrop="static" id="correct_modal" tabindex="-1" aria-labelledby="correct_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="correct_modal_title">Correct Record</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="panel__note" id="correct_summary"></p>
                <div class="row">
                    <div class="col-md-12" id="correct_action_col">
                        <div class="form-group">
                            <label for="correct_action">Correction</label>
                            <select id="correct_action" class="form-control" data-style="form-control"></select>
                        </div>
                    </div>
                    <div class="col-md-12" id="correct_score_col" hidden>
                        <div class="form-group">
                            <label for="correct_score">Corrected Score</label>
                            <input type="number" id="correct_score" class="form-control" min="0" max="100" step="1" inputmode="numeric">
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="correct_reason">Reason</label>
                            <textarea id="correct_reason" class="form-control" rows="3" maxlength="1000"></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="do_correct">Save Correction</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="allow_modal" tabindex="-1" aria-labelledby="allow_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="allow_modal_title">Allow Another Attempt</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="panel__note" id="allow_summary"></p>
                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="allow_reason">Reason</label>
                            <textarea id="allow_reason" class="form-control" rows="3" maxlength="1000"></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="do_allow">Allow Attempt</button>
            </div>
        </div>
    </div>
</div>
<?php } ?>

<div class="modal fade" data-bs-backdrop="static" id="export_modal" tabindex="-1" aria-labelledby="export_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="export_modal_title">Export Records</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="export_learner">Learners</label>
                            <select id="export_learner" class="form-control" data-style="form-control" data-live-search="true"></select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="export_from">From</label>
                            <input type="date" id="export_from" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="export_to">To</label>
                            <input type="date" id="export_to" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="export_format">Format</label>
                            <select id="export_format" class="form-control" data-style="form-control">
                                <option value="xlsx">Excel Workbook</option>
                                <option value="csv">CSV Files (Zip)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="do_export">Download Export</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var can_correct = <?php echo $this->can_correct ? 'true' : 'false'; ?>;
    var results = null;
    var learner = null;
    var records = null;
    var correcting = null;

    function client_id() {
        return parseInt($('#results_client').val(), 10) || 0;
    }

    function day(value) {
        if (!value) {
            return '';
        }
        var d = new Date(String(value).replace(' ', 'T'));
        return isNaN(d.getTime()) ? '' : d.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric'
        });
    }

    function pct(value) {
        return value === null || value === undefined ? '' : esc(String(value)) + '%';
    }

    function status_cell(status) {
        var map = {
            'Completed': 'status--ok',
            'Up to Date': 'status--ok',
            'Signed': 'status--ok',
            'Passed': 'status--ok',
            'Not Passed': 'status--high',
            'Overdue': 'status--critical',
            'Voided': 'status--high',
            'Cancelled': 'status--info',
            'Nothing Assigned': 'status--info'
        };
        return '<span class="listpage__status"><span class="status ' + (map[status] || 'status--moderate') + '"></span>' + esc(status) + '</span>';
    }

    function range_ok(from, to) {
        return /^\d{4}-\d{2}-\d{2}$/.test(from) && /^\d{4}-\d{2}-\d{2}$/.test(to) && from <= to;
    }

    function export_url(scope, id, from, to, format) {
        return '/training/export/' + scope + '/' + parseInt(id, 10) + '/from/' + from + '/to/' + to + '/format/' + format;
    }

    function render_overview() {
        var html = '';
        for (var i = 0; i < results.programs.length; i++) {
            var p = results.programs[i];
            html += '<section class="results__program">'
                + '<h2 class="results__program-title">' + esc(p.title) + '</h2>'
                + '<dl class="kpi results__kpi">'
                + '<div class="kpi__cell"><dt class="kpi__label">Learners</dt><dd class="kpi__value">' + p.learners + '</dd></div>'
                + '<div class="kpi__cell"><dt class="kpi__label">Completion Rate</dt><dd class="kpi__value">' + p.rate + '%</dd><dd class="kpi__sub">' + p.completed + ' of ' + p.assigned + ' Completed</dd></div>'
                + '<div class="kpi__cell"><dt class="kpi__label">Overdue</dt><dd class="kpi__value' + (p.overdue > 0 ? ' is-gap' : '') + '">' + p.overdue + '</dd></div>'
                + (p.average_score === null ? '' : '<div class="kpi__cell"><dt class="kpi__label">Average Score</dt><dd class="kpi__value">' + pct(p.average_score) + '</dd></div>')
                + '</dl>';
            if (p.months.length > 0) {
                html += '<table class="data results__months"><thead><tr>'
                    + '<th scope="col">Month</th><th scope="col" class="num">Assigned</th><th scope="col" class="num">Completed</th><th scope="col">Completion</th>'
                    + '</tr></thead><tbody>';
                for (var m = 0; m < p.months.length; m++) {
                    var row = p.months[m];
                    html += '<tr><td>' + esc(row.month) + '</td><td class="num">' + row.assigned + '</td><td class="num">' + row.completed + '</td>'
                        + '<td><span class="results__bar" role="img" aria-label="' + row.rate + '% completed"><span class="results__bar-fill" style="width:' + row.rate + '%"></span></span><span class="results__bar-label">' + row.rate + '%</span></td></tr>';
                }
                html += '</tbody></table>';
            } else {
                html += '<p class="tiles__empty">Nothing assigned in this date range.</p>';
            }
            html += '</section>';
        }
        $('#overview_list').html(html);
        $('#overview_empty').prop('hidden', results.programs.length > 0).text('No programs for this client.');
    }

    function render_learners() {
        var html = '';
        for (var i = 0; i < results.learners.length; i++) {
            var l = results.learners[i];
            html += '<tr class="rowlink">'
                + '<td><button type="button" class="rowlink__a listpage__name results__rowbtn do_learner" data-id="' + l.id + '">' + esc(l.name) + '</button><span class="listpage__sub">' + esc(l.email) + '</span></td>'
                + '<td class="num">' + l.assigned + '</td>'
                + '<td class="num">' + l.completed + '</td>'
                + '<td class="num">' + l.overdue + '</td>'
                + '<td class="num">' + pct(l.average_score) + '</td>'
                + '<td>' + esc(day(l.last_activity)) + '</td>'
                + '<td>' + status_cell(l.status) + '</td>'
                + '</tr>';
        }
        $('#learners_list').html(html);
        $('#learners_table').prop('hidden', results.learners.length === 0);
        $('#learners_empty').prop('hidden', results.learners.length > 0).text('No learners for this client.');
        $('#count_learners').text(results.learners.length > 0 ? results.learners.length : '');
    }

    function render_missed() {
        var html = '';
        for (var i = 0; i < results.missed.length; i++) {
            var q = results.missed[i];
            html += '<tr>'
                + '<td><span class="listpage__name">' + esc(q.prompt) + '</span><span class="listpage__sub">' + esc(q.module_title) + ', Version ' + q.version_number + '</span></td>'
                + '<td class="num">' + q.answered + '</td>'
                + '<td class="num">' + q.wrong_rate + '%</td>'
                + '<td>' + esc(q.top_wrong_text) + '<span class="listpage__sub">Chosen ' + q.top_wrong_count + ' ' + (q.top_wrong_count === 1 ? 'time' : 'times') + (q.correct_text !== '' ? '. Correct: ' + esc(q.correct_text) : '') + '</span></td>'
                + '</tr>';
        }
        $('#missed_list').html(html);
        $('#missed_table').prop('hidden', results.missed.length === 0);
        $('#missed_empty').prop('hidden', results.missed.length > 0).text('No missed questions in this date range.');
        $('#count_missed').text(results.missed.length > 0 ? results.missed.length : '');
    }

    function render_certs() {
        var html = '';
        for (var i = 0; i < results.certificates.length; i++) {
            var c = results.certificates[i];
            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="/training/certificate/id/' + parseInt(c.id, 10) + '" target="_blank" rel="noopener">' + esc(c.learner_name) + '</a></td>'
                + '<td>' + esc(c.certificate_title) + (c.period_label ? '<span class="listpage__sub">' + esc(c.period_label) + '</span>' : '') + '</td>'
                + '<td>' + esc(c.certificate_number) + '</td>'
                + '<td>' + esc(day(c.issued_at)) + '</td>'
                + '</tr>';
        }
        $('#certs_list').html(html);
        $('#certs_table').prop('hidden', results.certificates.length === 0);
        $('#certs_empty').prop('hidden', results.certificates.length > 0).text('No certificates issued in this date range.');
        $('#count_certs').text(results.certificates.length > 0 ? results.certificates.length : '');
    }

    function load(keep_program) {
        var from = $('#results_from').val();
        var to = $('#results_to').val();
        if (!range_ok(from, to)) {
            toastr.error('Choose a valid date range.');
            return;
        }
        $('#overview_list').html('');
        $('#overview_empty').prop('hidden', false).html('<i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading results&hellip;');
        ApiDataSvc.apiCall('post', 'training_results_load', {
            client_id: client_id(),
            program_id: keep_program ? (parseInt($('#results_program').val(), 10) || 0) : 0,
            from: from,
            to: to
        }, function (data) {
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                $('#overview_empty').text(obj.message);
                return;
            }
            results = obj;
            if (!keep_program) {
                var options = '<option value="0">All Programs</option>';
                for (var i = 0; i < obj.program_choices.length; i++) {
                    options += '<option value="' + obj.program_choices[i].id + '">' + esc(obj.program_choices[i].title) + '</option>';
                }
                $('#results_program').html(options);
                if ($('#results_program').data('selectpicker')) {
                    $('#results_program').selectpicker('refresh');
                }
            }
            render_overview();
            render_learners();
            render_missed();
            render_certs();
        });
    }

    $('#results_client').on('change', function () {
        load(false);
    });

    $('#results_program, #results_from, #results_to').on('change', function () {
        load(true);
    });

    function table(head, body) {
        return '<div class="table-wrap"><table class="data"><thead><tr>' + head + '</tr></thead><tbody>' + body + '</tbody></table></div>';
    }

    function correct_button(type, id) {
        return can_correct ? '<button type="button" class="btn btn--secondary btn--sm do_correct_open" data-type="' + type + '" data-id="' + parseInt(id, 10) + '">Correct</button>' : '';
    }

    function allow_button(q) {
        return can_correct && q.can_allow ? '<button type="button" class="btn btn--secondary btn--sm do_allow_open" data-id="' + parseInt(q.id, 10) + '">Allow Another Attempt</button> ' : '';
    }

    function corrections_note(list) {
        if (!list || list.length === 0) {
            return '';
        }
        var last = list[list.length - 1];
        return '<span class="listpage__sub">Corrected ' + esc(day(last.date_created)) + ': ' + esc(last.reason) + '</span>';
    }

    function render_records() {
        var r = records;
        var body = '';
        for (var i = 0; i < r.assignments.length; i++) {
            var a = r.assignments[i];
            body += '<tr><td>' + esc(a.module_title !== '' ? a.module_title : a.assignment_kind) + '<span class="listpage__sub">' + esc(a.program_title) + (a.version_number ? ', Version ' + parseInt(a.version_number, 10) : '') + '</span></td>'
                + '<td>' + esc(a.calendar_month) + '</td><td>' + esc(day(a.due_at)) + '</td><td>' + esc(day(a.completed_at)) + '</td><td>' + status_cell(a.display_status) + '</td></tr>';
        }
        $('#rec_assign').html(r.assignments.length === 0 ? '<p class="tiles__empty">No assignments.</p>' : table('<th scope="col">Training</th><th scope="col">Month</th><th scope="col">Due</th><th scope="col">Completed</th><th scope="col">Status</th>', body));

        body = '';
        for (i = 0; i < r.completions.length; i++) {
            var c = r.completions[i];
            body += '<tr><td>' + esc(c.training) + corrections_note(c.corrections) + '</td><td>' + esc(day(c.date_created)) + '</td><td class="num">' + pct(c.score === null ? null : parseFloat(c.score)) + '</td><td>' + status_cell(c.state) + '</td><td class="num">' + correct_button('completion', c.id) + '</td></tr>';
        }
        $('#rec_compl').html(r.completions.length === 0 ? '<p class="tiles__empty">No completions.</p>' : table('<th scope="col">Training</th><th scope="col">Date</th><th scope="col" class="num">Score</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th>', body));

        body = '';
        for (i = 0; i < r.attempts.length; i++) {
            var q = r.attempts[i];
            var extra = parseInt(q.extra_attempts, 10) || 0;
            body += '<tr><td>' + esc(q.training) + '<span class="listpage__sub">Attempt ' + parseInt(q.attempt_number, 10) + (q.can_allow && extra > 0 ? ', ' + extra + ' extra ' + (extra === 1 ? 'attempt' : 'attempts') + ' allowed' : '') + '</span>' + corrections_note(q.corrections) + '</td><td>' + esc(day(q.date_created)) + '</td><td class="num">' + pct(parseFloat(q.effective_score)) + '</td><td>' + status_cell(parseInt(q.effective_passed, 10) === 1 ? 'Passed' : 'Not Passed') + '</td><td class="num">' + allow_button(q) + correct_button('quiz', q.id) + '</td></tr>';
        }
        $('#rec_quiz').html(r.attempts.length === 0 ? '<p class="tiles__empty">No quiz attempts.</p>' : table('<th scope="col">Training</th><th scope="col">Date</th><th scope="col" class="num">Score</th><th scope="col">Result</th><th scope="col"><span class="visually-hidden">Actions</span></th>', body));

        body = '';
        for (i = 0; i < r.signoffs.length; i++) {
            var s = r.signoffs[i];
            body += '<tr><td>' + esc(s.training) + corrections_note(s.corrections) + '</td><td>' + esc(s.signed_name) + '<span class="listpage__sub">' + esc(s.ip_address) + '</span></td><td>' + esc(day(s.date_created)) + '</td><td>' + status_cell(s.state) + '</td><td class="num">' + correct_button('signoff', s.id) + '</td></tr>';
        }
        $('#rec_sign').html(r.signoffs.length === 0 ? '<p class="tiles__empty">No sign-offs.</p>' : table('<th scope="col">Training</th><th scope="col">Signed Name</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th>', body));

        body = '';
        for (i = 0; i < r.certificates.length; i++) {
            var ce = r.certificates[i];
            body += '<tr class="rowlink"><td><a class="rowlink__a listpage__name" href="/training/certificate/id/' + parseInt(ce.id, 10) + '" target="_blank" rel="noopener">' + esc(ce.certificate_title) + '</a>' + (ce.period_label ? '<span class="listpage__sub">' + esc(ce.period_label) + '</span>' : '') + '</td><td>' + esc(ce.certificate_number) + '</td><td>' + esc(day(ce.issued_at)) + '</td></tr>';
        }
        $('#rec_cert').html(r.certificates.length === 0 ? '<p class="tiles__empty">No certificates.</p>' : table('<th scope="col">Certificate</th><th scope="col">Number</th><th scope="col">Issued</th>', body));
    }

    function open_learner(id, show, button) {
        if (button) {
            set_loading(button, true);
        }
        ApiDataSvc.apiCall('post', 'training_results_learner', {
            learner_id: id
        }, function (data) {
            if (button) {
                set_loading(button, false);
            }
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            learner = obj.learner;
            records = obj.records;
            $('#learner_modal_title').text(learner.name);
            render_records();
            if (show) {
                modal('learner_modal').show();
            }
        });
    }

    $(document).on('click', '.do_learner', function () {
        open_learner(parseInt($(this).data('id'), 10), true, this);
    });

    $('.do_learner_export').on('click', function () {
        var from = $('#results_from').val();
        var to = $('#results_to').val();
        if (!learner || !range_ok(from, to)) {
            toastr.error('Choose a valid date range.');
            return;
        }
        var button = this;
        set_loading(button, true);
        window.location.href = export_url('learner', learner.id, from, to, $(button).data('format'));
        window.setTimeout(function () {
            set_loading(button, false);
        }, 1500);
    });

    function find_record(type, id) {
        var list = type === 'completion' ? records.completions : (type === 'quiz' ? records.attempts : records.signoffs);
        for (var i = 0; i < list.length; i++) {
            if (parseInt(list[i].id, 10) === id) {
                return list[i];
            }
        }
        return null;
    }

    $(document).on('click', '.do_correct_open', function () {
        var type = $(this).data('type');
        var id = parseInt($(this).data('id'), 10);
        var row = find_record(type, id);
        if (!row) {
            return;
        }
        correcting = {
            type: type,
            id: id
        };
        var options = '';
        var summary = '';
        if (type === 'quiz') {
            summary = row.training + ', attempt ' + row.attempt_number + '. Current score ' + parseFloat(row.effective_score) + '%.';
            options = '<option value="Score">Set Corrected Score</option>';
        } else if (type === 'completion') {
            summary = row.training + ', completed ' + day(row.date_created) + '. Now ' + row.state + '.';
            options = row.state === 'Voided' ? '<option value="Reinstate">Reinstate Completion</option>' : '<option value="Void">Void Completion</option>';
        } else {
            summary = row.training + ', signed by ' + row.signed_name + ' on ' + day(row.date_created) + '. Now ' + row.state + '.';
            options = row.state === 'Voided' ? '<option value="Reinstate">Reinstate Sign-Off</option>' : '<option value="Void">Void Sign-Off</option>';
        }
        $('#correct_summary').text(summary + ' The original record is kept; this adds a correction.');
        $('#correct_action').html(options);
        if ($('#correct_action').data('selectpicker')) {
            $('#correct_action').selectpicker('refresh');
        }
        $('#correct_score_col').prop('hidden', type !== 'quiz');
        $('#correct_score').val(type === 'quiz' ? Math.round(parseFloat(row.effective_score)) : '').removeClass('is-invalid');
        $('#correct_reason').val('').removeClass('is-invalid');
        modal('correct_modal').show();
    });

    $('#do_correct').on('click', function () {
        var reason = $('#correct_reason').val().trim();
        var score = String($('#correct_score').val()).trim();
        $('#correct_reason').toggleClass('is-invalid', reason === '');
        if (reason === '') {
            toastr.error('Enter the reason for this correction.');
            return;
        }
        if (correcting.type === 'quiz') {
            var n = parseInt(score, 10);
            var bad = !/^\d{1,3}$/.test(score) || n > 100;
            $('#correct_score').toggleClass('is-invalid', bad);
            if (bad) {
                toastr.error('Enter a score from 0 to 100.');
                return;
            }
        }
        set_loading('#do_correct', true);
        ApiDataSvc.apiCall('post', 'training_results_correct', {
            record_type: correcting.type,
            record_id: correcting.id,
            correction: $('#correct_action').val(),
            score: score,
            reason: reason
        }, function (data) {
            set_loading('#do_correct', false);
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            modal('correct_modal').hide();
            open_learner(learner.id, false);
            load(true);
        });
    });

    var allowing = null;

    $(document).on('click', '.do_allow_open', function () {
        var row = find_record('quiz', parseInt($(this).data('id'), 10));
        if (!row) {
            return;
        }
        allowing = row;
        $('#allow_summary').text(row.training + ', ' + row.attempt_number + (parseInt(row.attempt_number, 10) === 1 ? ' attempt' : ' attempts') + ' so far. The learner gets one more attempt at this quiz. Every attempt is kept.');
        $('#allow_reason').val('').removeClass('is-invalid');
        modal('allow_modal').show();
    });

    $('#do_allow').on('click', function () {
        var reason = $('#allow_reason').val().trim();
        $('#allow_reason').toggleClass('is-invalid', reason === '');
        if (reason === '') {
            toastr.error('Enter the reason for allowing another attempt.');
            return;
        }
        if (!allowing) {
            return;
        }
        set_loading('#do_allow', true);
        ApiDataSvc.apiCall('post', 'training_results_allow_attempt', {
            assignment_id: allowing.assignment_id,
            item_index: allowing.item_index,
            reason: reason
        }, function (data) {
            set_loading('#do_allow', false);
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            modal('allow_modal').hide();
            open_learner(learner.id, false);
        });
    });

    $('#do_export_open').on('click', function () {
        var options = '<option value="0">Everyone in ' + esc($('#results_client option:selected').text()) + '</option>';
        if (results) {
            for (var i = 0; i < results.learners.length; i++) {
                options += '<option value="' + results.learners[i].id + '">' + esc(results.learners[i].name) + '</option>';
            }
        }
        $('#export_learner').html(options);
        if ($('#export_learner').data('selectpicker')) {
            $('#export_learner').selectpicker('refresh');
        }
        $('#export_from').val($('#results_from').val());
        $('#export_to').val($('#results_to').val());
        modal('export_modal').show();
    });

    $('#do_export').on('click', function () {
        var from = $('#export_from').val();
        var to = $('#export_to').val();
        if (!range_ok(from, to)) {
            toastr.error('Choose a valid date range.');
            return;
        }
        var who = parseInt($('#export_learner').val(), 10) || 0;
        set_loading('#do_export', true);
        window.location.href = who > 0
            ? export_url('learner', who, from, to, $('#export_format').val())
            : export_url('client', client_id(), from, to, $('#export_format').val());
        window.setTimeout(function () {
            set_loading('#do_export', false);
            modal('export_modal').hide();
        }, 1500);
    });

    load(false);

});
</script>
