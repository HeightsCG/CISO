<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Templates</h1>
        </div>
        <div class="headline__actions">
            <?php if ($this->can_edit) { ?>
            <button type="button" class="btn btn--primary btn--add" data-bs-toggle="modal" data-bs-target="#tp_new_modal" aria-label="New Template" title="New Template"><i class="fa-regular fa-plus"></i></button>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More Actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu">
                    <li><button type="button" class="dropdown-item" id="tp_samples"><i class="fa-regular fa-box-open"></i> Add Sample Templates</button></li>
                </ul>
            </div>
            <?php } ?>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="tt_search" class="input roster__search" placeholder="Search templates" autocomplete="off" spellcheck="false" aria-label="Search Templates">
        </div>
        <div class="panel__body panel__body--flush listpage__body">
            <table class="data listpage__table" id="tt_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Template</th>
                        <th scope="col">Program Type</th>
                        <th scope="col" class="num">Months</th>
                        <th scope="col" class="num">Slots</th>
                    </tr>
                </thead>
                <tbody id="tt_list"></tbody>
            </table>
            <p class="tiles__empty" id="tt_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading templates&hellip;</p>
        </div>
    </div>
</div>

<?php if ($this->can_edit) { ?>
<?php require Main::app_path().'/app/views/training/program_new_modal.php'; ?>
<?php } ?>

<script>
$(document).ready(function () {

    var templates = [];

    function render() {
        var term = $('#tt_search').val().trim().toLowerCase();
        var html = '';
        var shown = 0;

        templates.forEach(function (t) {
            if (term !== '' && (t.title + ' ' + (t.type_name || '')).toLowerCase().indexOf(term) === -1) {
                return;
            }
            shown++;
            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="/training/program/id/' + Number(t.id) + '">' + esc(t.title) + '</a>' + (t.program_status === 'Archived' ? ' <span class="badge badge--inactive">Archived</span>' : '') + '</td>'
                + '<td>' + esc(t.type_name || '') + '</td>'
                + '<td class="num">' + Number(t.length_months) + '</td>'
                + '<td class="num">' + Number(t.slot_count) + '</td>'
                + '</tr>';
        });

        $('#tt_list').html(html);
        $('#tt_table').prop('hidden', shown === 0);
        $('#tt_empty').prop('hidden', shown > 0).text(templates.length === 0 ? 'No templates yet.' : 'No templates match.');
    }

    function load() {
        ApiDataSvc.apiCall('post', 'training_program_list', {
            kind: 'Template'
        }, function (data) {
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            templates = obj.programs;
            render();
        });
    }

    $("#tt_search").on("input", render);

    $("#tp_samples").click(function () {
        set_loading('#tp_samples', true);
        ApiDataSvc.apiCall('post', 'training_template_samples', {}, function (data) {
            var obj = JSON.parse(data);
            set_loading('#tp_samples', false);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            load();
        });
    });

    load();
});
</script>
