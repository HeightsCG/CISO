<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Programs</h1>
        </div>
        <div class="headline__actions">
            <?php if ($this->can_edit) { ?>
            <button type="button" class="btn btn--primary btn--add" data-bs-toggle="modal" data-bs-target="#tp_new_modal" aria-label="New Program" title="New Program"><i class="fa-regular fa-plus"></i></button>
            <?php } ?>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More Actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu">
                    <li><a class="dropdown-item" href="/training/templates"><i class="fa-regular fa-copy"></i> Templates</a></li>
                    <li><a class="dropdown-item" href="/training/library"><i class="fa-regular fa-books"></i> Library</a></li>
                    <li><a class="dropdown-item" href="/training/learners"><i class="fa-regular fa-users"></i> Learners</a></li>
                    <li><a class="dropdown-item" href="/training/results"><i class="fa-regular fa-chart-simple"></i> Results</a></li>
                    <li><a class="dropdown-item" href="/training/directory"><i class="fa-regular fa-arrows-rotate"></i> Directory Sync</a></li>
                    <li><a class="dropdown-item" href="/training/emails"><i class="fa-regular fa-envelope"></i> Email Log</a></li>
                </ul>
            </div>
        </div>
    </header>

    <div class="alert alert--warn tsched-attention" id="tsched_attention" role="status" hidden>
        <span class="alert__count" id="tsched_attention_count"></span>
        <p class="alert__title">Needs Attention</p>
        <ul class="alert__tasks" id="tsched_attention_list"></ul>
    </div>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="tp_search" class="input roster__search" placeholder="Search programs" autocomplete="off" spellcheck="false" aria-label="Search Programs">
            <div class="roster__filters">
                <div class="roster__filter">
                    <select id="tp_client_filter" class="form-select" data-live-search="true" data-style="form-control" aria-label="Filter by Client">
                        <option value="">All Clients</option>
                    </select>
                </div>
                <div class="roster__filter">
                    <select id="tp_status_filter" class="form-select" data-style="form-control" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="Draft">Draft</option>
                        <option value="Scheduled">Scheduled</option>
                        <option value="Active">Active</option>
                        <option value="Paused">Paused</option>
                        <option value="Completed">Completed</option>
                        <option value="Archived">Archived</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="panel__body panel__body--flush listpage__body">
            <table class="data listpage__table" id="tp_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Program</th>
                        <th scope="col">Client</th>
                        <th scope="col">Status</th>
                        <th scope="col">Starts</th>
                        <th scope="col" class="num">Months</th>
                        <th scope="col" class="num">Learners</th>
                    </tr>
                </thead>
                <tbody id="tp_list"></tbody>
            </table>
            <p class="tiles__empty" id="tp_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading programs&hellip;</p>
        </div>
    </div>
</div>

<?php if ($this->can_edit) { ?>
<?php require Main::app_path().'/app/views/training/program_new_modal.php'; ?>
<?php } ?>

<script>
$(document).ready(function () {

    var programs = [];
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var TONE = {
        'Draft': 'status--info',
        'Scheduled': '',
        'Active': 'status--ok',
        'Paused': 'status--moderate',
        'Completed': 'status--ok',
        'Archived': 'status--info'
    };

    function nice_date(value) {
        if (!value) {
            return '';
        }
        var parts = String(value).split('-');
        return MONTHS[Number(parts[1]) - 1] + ' ' + Number(parts[2]) + ', ' + parts[0];
    }

    function render() {
        var term = $('#tp_search').val().trim().toLowerCase();
        var client = $('#tp_client_filter').val();
        var status = $('#tp_status_filter').val();
        var html = '';
        var shown = 0;

        programs.forEach(function (p) {
            if (client !== '' && client !== null && String(p.client_id) !== client) {
                return;
            }
            if (status !== '' && status !== null && p.program_status !== status) {
                return;
            }
            if (term !== '' && (p.title + ' ' + p.client_name).toLowerCase().indexOf(term) === -1) {
                return;
            }
            shown++;
            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="/training/program/id/' + Number(p.id) + '">' + esc(p.title) + '</a></td>'
                + '<td>' + esc(p.client_name) + '</td>'
                + '<td><span class="status ' + (TONE[p.program_status] || '') + '">' + esc(p.program_status) + '</span></td>'
                + '<td>' + esc(nice_date(p.start_date)) + '</td>'
                + '<td class="num">' + Number(p.length_months) + '</td>'
                + '<td class="num">' + Number(p.enrolled_count) + '</td>'
                + '</tr>';
        });

        $('#tp_list').html(html);
        $('#tp_table').prop('hidden', shown === 0);
        $('#tp_empty').prop('hidden', shown > 0).text(programs.length === 0 ? 'No programs yet.' : 'No programs match.');
    }

    $('#tp_search').on('input', render);
    $('#tp_client_filter, #tp_status_filter').on('change', render);

    ApiDataSvc.apiCall('post', 'training_program_list', {
        kind: 'Program'
    }, function (data) {
        var obj = JSON.parse(data);
        if (!obj.success) {
            toastr.error(obj.message);
            return;
        }
        programs = obj.programs;
        var html = '<option value="">All Clients</option>';
        obj.clients.forEach(function (c) {
            html += '<option value="' + Number(c.id) + '">' + esc(c.company_name) + '</option>';
        });
        $('#tp_client_filter').html(html);
        render();
    });
});
</script>

<script>
$(document).ready(function () {

    function attention_load() {
        ApiDataSvc.apiCall('post', 'training_schedule_attention', {}, function (data) {
            var obj = JSON.parse(data);
            if (!obj.success) {
                return;
            }
            var html = '';
            obj.items.forEach(function (item) {
                html += '<li>'
                    + '<a class="tsched-attention__program" href="/training/program/id/' + Number(item.program_id) + '">' + esc(item.program_title) + '</a>'
                    + '<span class="tsched-attention__why">' + esc(item.client_name) + '. ' + esc(item.message) + '</span>';
                if (item.renewal_program_id) {
                    html += '<a class="tsched-attention__program" href="/training/program/id/' + Number(item.renewal_program_id) + '">Review Renewal</a>';
                }
                if (item.can_start) {
                    html += '<button type="button" class="btn btn--secondary btn--sm tsched-attention__start" data-id="' + Number(item.program_id) + '">Start Renewal</button>';
                }
                html += '</li>';
            });
            $('#tsched_attention_list').html(html);
            $('#tsched_attention_count').text(obj.items.length);
            $('#tsched_attention').prop('hidden', obj.items.length === 0);
        });
    }

    $('#tsched_attention_list').on('click', '.tsched-attention__start', function () {
        var button = $(this);

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'training_schedule_renewal_start', {
            program_id: button.data('id')
        }, function (data) {
            set_loading(button, false);
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            attention_load();
        });
    });

    attention_load();
});
</script>
