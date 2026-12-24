<div class="page page--list">
    <h1 class="visually-hidden">Reports</h1>

    <header class="tabrow">
        <?php require Main::app_path().'/app/views/partials/training_submenu.php'; ?>
        <div class="headline__actions">
            <button type="button" class="btn btn--secondary btn--sm" id="rpt_reset">Reset</button>
            <button type="button" class="btn btn--secondary btn--sm" id="rpt_csv"><i class="fa-regular fa-file-csv" aria-hidden="true"></i> CSV</button>
            <button type="button" class="btn btn--secondary btn--sm" id="rpt_pdf"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i> PDF</button>
        </div>
    </header>

    <div class="panel rpt listpage">
        <div class="panel__head rpt__filters">
            <div class="rpt__fields" id="rpt_fields">
                <label class="rpt__f"><span>Client</span>
                    <select id="rpt_client" data-live-search="true"><option value="0">All Clients</option></select>
                </label>
                <label class="rpt__f"><span>Period</span>
                    <select id="rpt_preset">
                        <option value="last12">Last 12 months</option>
                        <option value="last6">Last 6 months</option>
                        <option value="last3">Last 3 months</option>
                        <option value="year">This year</option>
                        <option value="all">All time</option>
                        <option value="custom">Custom</option>
                    </select>
                </label>
                <label class="rpt__f" id="rpt_range" hidden><span>From</span>
                    <input type="month" id="rpt_from" class="input">
                </label>
                <label class="rpt__f" id="rpt_range_to" hidden><span>To</span>
                    <input type="month" id="rpt_to" class="input">
                </label>
                <label class="rpt__f"><span>Program</span>
                    <select id="rpt_program" data-live-search="true"><option value="0">All programs</option></select>
                </label>
                <label class="rpt__f"><span>Module</span>
                    <select id="rpt_module" data-live-search="true"><option value="0">All modules</option></select>
                </label>
                <label class="rpt__f"><span>Campaign</span>
                    <select id="rpt_campaign" data-live-search="true"><option value="0">All campaigns</option></select>
                </label>
                <label class="rpt__f"><span>Employee</span>
                    <select id="rpt_person" data-live-search="true"><option value="0">All employees</option></select>
                </label>
                <label class="rpt__f"><span>Completion</span>
                    <select id="rpt_completion">
                        <option value="any">Any</option>
                        <option value="Finished">Completed</option>
                        <option value="Not Finished">Not completed</option>
                    </select>
                </label>
                <label class="rpt__f"><span>Assessment</span>
                    <select id="rpt_assessment">
                        <option value="any">Any</option>
                        <option value="Passed">Passed</option>
                        <option value="Failed">Failed</option>
                    </select>
                </label>
            </div>
        </div>
        <div class="panel__body rpt__body listpage__body" id="rpt_body">
            <p class="tiles__empty" id="rpt_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading&hellip;</p>
        </div>
    </div>
</div>

<div class="modal fade" id="rpt_person_modal" tabindex="-1" aria-labelledby="rpt_person_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="rpt_person_title"></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="rpt_person_body"></div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var TONE_POSITIVE = '#075985';
    var TONE_GOOD = '#067647';
    var TONE_WARN = '#A15C07';
    var TONE_RISK = '#B42318';

    var RPT = {
        options: null,
        filters: blank_filters()
    };

    var MEMORY = page_memory('reports');
    var request = 0;

    function blank_filters() {
        return {
            client_id: 0,
            program_id: 0,
            module_id: 0,
            campaign_id: 0,
            person_id: 0,
            month_from: '',
            month_to: '',
            completion: '',
            assessment: ''
        };
    }

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    function month_key(date) {
        return date.getFullYear() + '-' + pad(date.getMonth() + 1);
    }

    function shift_month(key, back) {
        var parts = key.split('-');
        var d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1 - back, 1);
        return month_key(d);
    }

    function preset_range(preset) {
        var now = month_key(new Date());

        if (preset === 'all') {
            return { from: '', to: '' };
        }

        if (preset === 'year') {
            return { from: now.slice(0, 4) + '-01', to: now };
        }

        if (preset === 'last3') {
            return { from: shift_month(now, 2), to: now };
        }

        if (preset === 'last6') {
            return { from: shift_month(now, 5), to: now };
        }

        return { from: shift_month(now, 11), to: now };
    }

    function fill_select(id, items, allLabel, clientScope) {
        var select = $('#' + id);
        var current = select.val();
        var html = '<option value="0">' + allLabel + '</option>';

        $.each(items, function (i, item) {
            if (clientScope && RPT.filters.client_id > 0 && item.client_id && item.client_id !== RPT.filters.client_id) {
                return;
            }
            html += '<option value="' + item.id + '">' + esc(item.name) + '</option>';
        });

        select.html(html);
        select.val(current && select.find('option[value="' + current + '"]').length > 0 ? current : '0');
    }

    function load_options() {
        ApiDataSvc.apiCall('post', 'training_report_options', {}, function (data) {
            var obj = JSON.parse(data);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            RPT.options = obj.options;
            fill_select('rpt_client', obj.options.clients, 'All Clients', false);
            fill_select('rpt_program', obj.options.programs, 'All programs', false);
            fill_select('rpt_module', obj.options.modules, 'All modules', false);
            fill_select('rpt_campaign', obj.options.campaigns, 'All campaigns', false);
            fill_select('rpt_person', obj.options.people, 'All employees', true);
            apply_preset('last12');
            restore_state();
            load();
        });
    }

    function restore_state() {
        var link = /client=(\d+)/.exec(window.location.hash);
        var saved = MEMORY.get('filters', null);

        if (link) {
            history.replaceState(null, '', window.location.pathname);
            MEMORY.set('scroll', 0);
            saved = {
                client: link[1],
                preset: saved === null ? 'last12' : saved.preset,
                from: saved === null ? '' : saved.from,
                to: saved === null ? '' : saved.to
            };
        }

        if (saved === null) {
            return;
        }

        choose_client(saved.client);
        choose('rpt_program', saved.program);
        choose('rpt_module', saved.module);
        choose('rpt_campaign', saved.campaign);
        choose('rpt_person', saved.person);
        choose('rpt_completion', saved.completion);
        choose('rpt_assessment', saved.assessment);

        if (saved.preset === 'custom') {
            $('#rpt_from').val(saved.from);
            $('#rpt_to').val(saved.to);
        }

        apply_preset(saved.preset);
    }

    function remember_state() {
        MEMORY.set('filters', {
            client: $('#rpt_client').val(),
            preset: $('#rpt_preset').val(),
            from: $('#rpt_from').val(),
            to: $('#rpt_to').val(),
            program: $('#rpt_program').val(),
            module: $('#rpt_module').val(),
            campaign: $('#rpt_campaign').val(),
            person: $('#rpt_person').val(),
            completion: $('#rpt_completion').val(),
            assessment: $('#rpt_assessment').val()
        });
    }

    function choose(id, value) {
        if (value && $('#' + id + ' option').filter(function () { return this.value === value; }).length > 0) {
            $('#' + id).val(value);
        }
    }

    function choose_client(value) {
        choose('rpt_client', value);
        RPT.filters.client_id = parseInt($('#rpt_client').val(), 10) || 0;
        fill_select('rpt_person', RPT.options.people, 'All employees', true);
    }

    function apply_preset(preset) {
        $('#rpt_preset').val(preset);
        var custom = preset === 'custom';
        $('#rpt_range, #rpt_range_to').prop('hidden', !custom);

        if (!custom) {
            var range = preset_range(preset);
            RPT.filters.month_from = range.from;
            RPT.filters.month_to = range.to;
            $('#rpt_from').val(range.from);
            $('#rpt_to').val(range.to);
        }
    }

    function collect_filters() {
        RPT.filters.client_id = parseInt($('#rpt_client').val(), 10) || 0;
        RPT.filters.program_id = parseInt($('#rpt_program').val(), 10) || 0;
        RPT.filters.module_id = parseInt($('#rpt_module').val(), 10) || 0;
        RPT.filters.campaign_id = parseInt($('#rpt_campaign').val(), 10) || 0;
        RPT.filters.person_id = parseInt($('#rpt_person').val(), 10) || 0;
        RPT.filters.completion = $('#rpt_completion').val();
        RPT.filters.assessment = $('#rpt_assessment').val();

        if ($('#rpt_preset').val() === 'custom') {
            RPT.filters.month_from = /^\d{4}-\d{2}$/.test($('#rpt_from').val()) ? $('#rpt_from').val() : '';
            RPT.filters.month_to = /^\d{4}-\d{2}$/.test($('#rpt_to').val()) ? $('#rpt_to').val() : '';
        }
    }

    function load() {
        collect_filters();
        remember_state();
        $('#rpt_tip').remove();
        $('#rpt_body').html('<p class="tiles__empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading&hellip;</p>');

        var mine = ++request;
        var single = RPT.filters.client_id > 0;

        ApiDataSvc.apiCall('post', single ? 'training_report_client' : 'training_report_summary', {
            filters: JSON.stringify(RPT.filters)
        }, function (data) {

            var obj = JSON.parse(data);

            if (mine !== request) {
                return;
            }

            if (!obj.success) {
                $('#rpt_body').html('<p class="tiles__empty">' + esc(obj.message) + '</p>');
                return;
            }

            if (single) {
                render_client(obj);
            } else {
                render_summary(obj);
            }

            MEMORY.scroll('#rpt_body');
        });
    }

    function reload() {
        MEMORY.set('scroll', 0);
        load();
    }

    function show_rate(rate) {
        return rate === null ? 'No activity' : rate + '%';
    }

    function no_result(sent, finished) {
        if (sent === 0) {
            return 'No activity';
        }
        return finished === 0 ? 'Not taken' : 'Not recorded';
    }

    function show_result(rate, sent, finished) {
        return rate === null ? no_result(sent, finished) : rate + '%';
    }

    function result_cell(rate, sent, finished) {
        return rate === null ? '<span class="rpt__muted">' + no_result(sent, finished) + '</span>' : rate + '%';
    }

    function tile(label, value, detail, alert) {
        var none = value === 'No activity' || value === 'Not taken' || value === 'Not recorded';
        return '<div class="tstats__item">'
            + '<span class="tstats__label">' + esc(label) + '</span>'
            + '<span class="tstats__value' + (none ? ' tstats__value--muted' : '') + (alert ? ' is-alert' : '') + '">' + esc(value) + '</span>'
            + (none || detail === '' ? '' : '<span class="tstats__detail">' + esc(detail) + '</span>')
            + '</div>';
    }

    function stat_grid(m) {
        return '<section class="rpt__tiles">'
            + tile('Employees', m.people.toLocaleString('en-US'), '', false)
            + tile('Training Completed', show_rate(m.completion_rate), m.finished + ' of ' + m.sent, false)
            + tile('Assessment Pass Rate', show_result(m.pass_rate, m.sent, m.finished), m.passed + ' of ' + m.assessed, false)
            + tile('Average Score', show_result(m.avg_score, m.sent, m.finished), '', false)
            + tile('Overdue', m.overdue_people.toLocaleString('en-US'), '', m.overdue_people > 0)
            + tile('Phishing Click Rate', show_rate(m.phish_click_rate), m.phish_clicked + ' of ' + m.phish_delivered, false)
            + '</section>';
    }

    function render_summary(data) {
        var html = stat_grid(data.firm);
        var rows = '';

        $.each(data.clients, function (i, c) {
            rows += '<tr class="rowlink" data-client="' + c.client_id + '">'
                + '<td><span class="listpage__name">' + esc(c.client_name) + '</span></td>'
                + '<td class="num">' + c.people + '</td>'
                + '<td class="num">' + rate_cell(c.completion_rate) + '</td>'
                + '<td class="num">' + result_cell(c.pass_rate, c.sent, c.finished) + '</td>'
                + '<td class="num">' + result_cell(c.avg_score, c.sent, c.finished) + '</td>'
                + '<td class="num">' + (c.overdue_people > 0 ? '<span class="status status--moderate">' + c.overdue_people + '</span>' : '0') + '</td>'
                + '<td class="num">' + rate_cell(c.phish_click_rate) + '</td>'
                + '</tr>';
        });

        if (rows === '') {
            html += '<div class="emptyset"><span class="emptyset__icon"><i class="fa-regular fa-chart-column" aria-hidden="true"></i></span>'
                + '<p class="emptyset__title">No Clients</p>'
                + '<p class="emptyset__text">Clients you add appear here.</p></div>';
        } else {
            html += '<table class="data listpage__table rpt__table"><thead><tr>'
                + '<th scope="col">Client</th><th scope="col" class="num">People</th><th scope="col" class="num">Completion</th>'
                + '<th scope="col" class="num">Pass rate</th><th scope="col" class="num">Avg score</th>'
                + '<th scope="col" class="num">Overdue</th><th scope="col" class="num">Phishing clicks</th>'
                + '</tr></thead><tbody>' + rows + '</tbody></table>';
        }

        $('#rpt_body').html(html);
    }

    function rate_cell(rate) {
        return rate === null ? '<span class="rpt__muted">No activity</span>' : rate + '%';
    }

    function render_client(data) {
        var charts = data.employees.length > 0;
        $('#rpt_body').html(stat_grid(data.stats) + (charts ? '<div class="rpt__charts" id="rpt_charts"></div>' : '') + employee_table(data.employees));
        if (charts) {
            draw_charts(data.trend);
        }
    }

    function employee_table(rows) {
        if (rows.length === 0) {
            return '<div class="emptyset"><span class="emptyset__icon"><i class="fa-regular fa-users" aria-hidden="true"></i></span>'
                + '<p class="emptyset__title">No Matches</p>'
                + '<p class="emptyset__text">No employees match these filters.</p></div>';
        }

        var body = '';

        $.each(rows, function (i, e) {
            body += '<tr class="rowlink" data-person="' + e.person_id + '" data-client="' + e.client_id + '">'
                + '<td><span class="listpage__name">' + esc(e.person_name) + '</span></td>'
                + '<td class="num">' + e.finished + ' / ' + e.assigned + '</td>'
                + '<td class="num">' + rate_cell(e.completion_rate) + '</td>'
                + '<td class="num">' + (e.avg_score === null ? '' : e.avg_score + '%') + '</td>'
                + '<td class="num">' + assess_cell(e) + '</td>'
                + '<td class="num">' + (e.overdue > 0 ? '<span class="status status--moderate">' + e.overdue + '</span>' : '0') + '</td>'
                + '<td>' + esc(e.last_finished) + '</td>'
                + '<td class="num">' + (e.phish_delivered === 0 ? '<span class="rpt__muted">No activity</span>' : e.phish_clicked + ' / ' + e.phish_delivered) + '</td>'
                + '</tr>';
        });

        return '<table class="data listpage__table rpt__table"><thead><tr>'
            + '<th scope="col">Employee</th><th scope="col" class="num">Completed</th><th scope="col" class="num">Completion</th>'
            + '<th scope="col" class="num">Avg score</th><th scope="col" class="num">Assessment</th>'
            + '<th scope="col" class="num">Overdue</th><th scope="col">Last completed</th><th scope="col" class="num">Phishing clicks</th>'
            + '</tr></thead><tbody>' + body + '</tbody></table>';
    }

    function assess_cell(e) {
        if (e.assessed === 0) {
            return result_cell(null, e.assigned, e.finished);
        }
        var failed = e.assessed - e.passed;
        if (failed === 0) {
            return '<span class="status status--ok">' + e.passed + ' passed</span>';
        }
        if (e.passed === 0) {
            return '<span class="status status--critical">' + failed + ' failed</span>';
        }
        return '<span class="status status--ok">' + e.passed + ' passed</span> <span class="status status--critical">' + failed + ' failed</span>';
    }

    function draw_charts(trend) {
        var charts = [
            { key: 'completion_rate', title: 'Training Completed', color: TONE_POSITIVE, pct: true },
            { key: 'pass_rate', title: 'Assessment Pass Rate', color: TONE_GOOD, pct: true, result: true },
            { key: 'avg_score', title: 'Average Score', color: TONE_POSITIVE, pct: true, result: true },
            { key: 'phish_click_rate', title: 'Phishing Click Rate', color: TONE_RISK, pct: true },
            { key: 'overdue_people', title: 'Overdue', color: TONE_WARN, pct: false }
        ];
        var host = $('#rpt_charts');
        host.empty();

        $.each(charts, function (i, c) {
            host.append(month_chart(trend, c));
        });
    }

    function month_chart(trend, cfg) {
        var every = Math.ceil(trend.length / 12);
        var top = cfg.pct ? 100 : 1;
        var latest = null;
        var sent = 0;
        var finished = 0;
        var bars = '';
        var i;

        for (i = 0; i < trend.length; i++) {
            sent += trend[i].sent;
            finished += trend[i].finished;
            if (trend[i][cfg.key] !== null) {
                latest = trend[i];
                top = Math.max(top, trend[i][cfg.key]);
            }
        }

        for (i = 0; i < trend.length; i++) {

            var value = trend[i][cfg.key];
            var text = value === null ? (cfg.result ? no_result(trend[i].sent, trend[i].finished) : 'No activity') : value + (cfg.pct ? '%' : '');
            var parts = trend[i].label.split(' ');
            var named = (trend.length - 1 - i) % every === 0;

            bars += '<button type="button" class="rpt__col" data-month="' + trend[i].month + '" data-label="' + esc(trend[i].label) + '" data-value="' + text + '" aria-label="' + esc(trend[i].label + ', ' + text) + '">'
                + '<span class="rpt__plot">' + (value === null ? '' : '<span class="rpt__bar" style="height:' + (value / top * 100).toFixed(1) + '%;background:' + cfg.color + '"></span>') + '</span>'
                + '<span class="rpt__month">' + (named ? esc(parts[0]) + (i === 0 || parts[0] === 'Jan' || every > 1 ? '<br>' + esc(parts[1]) : '') : '') + '</span>'
                + '</button>';
        }

        return '<section class="rpt__chart">'
            + '<div class="rpt__chart-head"><h2 class="rpt__chart-title">' + esc(cfg.title) + '</h2>'
            + (latest === null
                ? '<span class="rpt__muted">' + (cfg.result ? no_result(sent, finished) : 'No activity') + '</span>'
                : '<span class="rpt__chart-now">' + latest[cfg.key] + (cfg.pct ? '%' : '') + ' <small>' + esc(latest.label) + '</small></span>')
            + '</div><div class="rpt__cols">' + bars + '</div></section>';
    }

    function run_export(kind) {
        collect_filters();
        var button = '#rpt_' + kind;
        var filename = '';
        var tab = kind === 'pdf' ? window.open('', '_blank') : null;

        if (kind === 'pdf' && !tab) {
            toastr.error('Allow pop-ups to open the PDF.');
            return;
        }

        set_loading(button, true);

        fetch('/api/training_report_export_' + kind, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            },
            body: 'filters=' + encodeURIComponent(JSON.stringify(RPT.filters)) + '&csrf_token=' + encodeURIComponent($('meta[name="csrf-token"]').attr('content'))
        }).then(function (response) {
            if (!response.ok || (response.headers.get('Content-Type') || '').indexOf(kind) === -1) {
                throw new Error('export failed');
            }
            var name = /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') || '');
            filename = name ? name[1] : 'training-report.' + kind;
            return response.blob();
        }).then(function (blob) {
            var url = URL.createObjectURL(blob);
            if (kind === 'pdf') {
                if (tab) {
                    tab.location.href = url;
                }
            } else {
                var a = document.createElement('a');
                a.href = url;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(function () {
                    URL.revokeObjectURL(url);
                }, 30000);
            }
            set_loading(button, false);
        }).catch(function () {
            if (tab) {
                tab.close();
            }
            set_loading(button, false);
            toastr.error('The report could not be exported.');
        });
    }

    $('#rpt_preset').on('change', function () {
        apply_preset($(this).val());
        reload();
    });

    $('#rpt_client').on('change', function () {
        choose_client($(this).val());
        reload();
    });

    $('#rpt_program, #rpt_module, #rpt_campaign, #rpt_person, #rpt_completion, #rpt_assessment, #rpt_from, #rpt_to').on('change', reload);

    $('#rpt_reset').on('click', function () {
        $('#rpt_program, #rpt_module, #rpt_campaign, #rpt_person').val('0');
        $('#rpt_completion, #rpt_assessment').val('any');
        choose_client('0');
        apply_preset('last12');
        reload();
    });

    $('#rpt_csv').on('click', function () {
        run_export('csv');
    });

    $('#rpt_pdf').on('click', function () {
        run_export('pdf');
    });

    $('#rpt_body').on('click', '.rowlink[data-client]:not([data-person])', function () {
        choose_client($(this).attr('data-client'));
        reload();
    });

    $('#rpt_body').on('click', '.rpt__col', function () {
        var month = $(this).attr('data-month');
        $('#rpt_from, #rpt_to').val(month);
        apply_preset('custom');
        reload();
    });

    $('#rpt_body').on('mouseenter focusin', '.rpt__col', function () {
        var box = this.getBoundingClientRect();
        $('#rpt_tip').remove();
        $('<div id="rpt_tip" class="rpt__tip"></div>')
            .html('<strong>' + esc($(this).attr('data-value')) + '</strong><span>' + esc($(this).attr('data-label')) + '</span>')
            .css({
                left: box.left + box.width / 2 + 'px',
                top: box.top - 44 + 'px'
            })
            .appendTo('body');
    });

    $('#rpt_body').on('mouseleave focusout', '.rpt__col', function () {
        $('#rpt_tip').remove();
    });

    $('#rpt_body').on('scroll', function () {
        $('#rpt_tip').remove();
    });

    $('#rpt_body').on('click', '.rowlink[data-person]', function () {
        open_person(parseInt($(this).attr('data-person'), 10), parseInt($(this).attr('data-client'), 10), $(this).find('.listpage__name').text());
    });

    function open_person(person_id, client_id, name) {
        $('#rpt_person_title').text(name);
        $('#rpt_person_body').html('<p class="tiles__empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading&hellip;</p>');
        modal('rpt_person_modal').show();

        ApiDataSvc.apiCall('post', 'training_report_person', { client_id: client_id, person_id: person_id, filters: JSON.stringify(RPT.filters) }, function (data) {
            var obj = JSON.parse(data);
            if (!obj.success) {
                $('#rpt_person_body').html('<p class="tiles__empty">' + esc(obj.message) + '</p>');
                return;
            }
            render_person(obj);
        });
    }

    function render_person(obj) {
        var html = '';

        $.each(obj.months, function (i, m) {
            var badge = m.finished !== '' ? '<span class="status status--ok">Completed ' + esc(m.finished) + '</span>' : '<span class="status status--info">Not completed</span>';
            var score = '';
            if (m.question_count > 0) {
                var pct = Math.round(m.correct_count / m.question_count * 100);
                var tone = m.assessment_result === 'Failed' ? 'status--critical' : (m.assessment_result === 'Passed' ? 'status--ok' : 'status--info');
                score = ' <span class="status ' + tone + '">' + pct + '% · ' + m.correct_count + '/' + m.question_count + (m.assessment_result ? ' · ' + esc(m.assessment_result) : '') + '</span>';
            }
            html += '<section class="tclient__month"><div class="tclient__month-head">'
                + '<div><span class="listpage__name">' + esc(m.month) + '</span><span class="listpage__sub">' + esc(m.module_title)
                + (m.program_name !== '' ? ' &middot; ' + esc(m.program_name) + (m.month_number > 0 ? ', Month ' + m.month_number : '') : '') + '</span></div>'
                + badge + score + '</div>';

            if (m.answers.length > 0) {
                html += '<table class="data listpage__table"><thead><tr><th scope="col">Question</th><th scope="col">Answer</th><th scope="col">Result</th></tr></thead><tbody>';
                $.each(m.answers, function (j, a) {
                    html += '<tr><td>' + esc(a.question_text) + '</td><td>' + esc(a.chosen_text) + '</td>'
                        + '<td><span class="status ' + (a.is_correct ? 'status--ok' : 'status--critical') + '">' + (a.is_correct ? 'Correct' : 'Incorrect') + '</span></td></tr>';
                });
                html += '</tbody></table>';
            }

            html += '</section>';
        });

        if (html === '') {
            html = '<p class="tiles__empty">No training matches these filters.</p>';
        }

        $('#rpt_person_body').html(html);
    }

    load_options();
});
</script>
