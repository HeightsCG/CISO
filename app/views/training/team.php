<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">My Team</h1>
            <p class="headline__sub" id="team_sub" hidden></p>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="team_search" class="input roster__search" placeholder="Search your team" autocomplete="off" spellcheck="false" aria-label="Search Your Team">
        </div>
        <div class="panel__body panel__body--flush listpage__body">
            <table class="data listpage__table results__table" id="team_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col" class="num">Current</th>
                        <th scope="col" class="num">Overdue</th>
                        <th scope="col" class="num">Completed</th>
                        <th scope="col">Last Activity</th>
                    </tr>
                </thead>
                <tbody id="team_list"></tbody>
            </table>
            <p class="tiles__empty" id="team_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading your team&hellip;</p>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var team = [];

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

    function render() {
        var term = $('#team_search').val().trim().toLowerCase();
        var html = '';
        var shown = 0;
        var overdue = 0;

        for (var i = 0; i < team.length; i++) {
            var p = team[i];
            overdue += p.overdue > 0 ? 1 : 0;
            var text = (p.name + ' ' + p.department + ' ' + p.job_title).toLowerCase();
            if (term !== '' && text.indexOf(term) === -1) {
                continue;
            }
            shown++;
            var sub = [p.job_title, p.department].filter(Boolean).join(', ');
            html += '<tr>'
                + '<td><span class="listpage__name">' + esc(p.name) + '</span>' + (sub !== '' ? '<span class="listpage__sub">' + esc(sub) + '</span>' : '') + '</td>'
                + '<td class="num">' + p.current + '</td>'
                + '<td class="num">' + (p.overdue > 0 ? '<span class="listpage__status"><span class="status status--critical"></span>' + p.overdue + '</span>' : '0') + '</td>'
                + '<td class="num">' + p.completed + '</td>'
                + '<td>' + esc(day(p.last_activity)) + '</td>'
                + '</tr>';
        }

        $('#team_list').html(html);
        $('#team_table').prop('hidden', shown === 0);
        $('#team_empty').prop('hidden', shown > 0).text(team.length === 0 ? 'Nobody reports to you yet.' : 'Nobody matches your search.');
        $('#team_sub').prop('hidden', team.length === 0).html(overdue > 0
            ? '<span class="status status--critical"></span>' + overdue + ' With Overdue Training'
            : '<span class="status status--ok"></span>Everyone Up to Date');
    }

    $('#team_search').on('input', render);

    ApiDataSvc.apiCall('post', 'learn_team_load', {}, function (data) {
        var obj = JSON.parse(data);
        if (!obj.success) {
            toastr.error(obj.message);
            $('#team_empty').text(obj.message);
            return;
        }
        team = obj.team;
        render();
    });

});
</script>
