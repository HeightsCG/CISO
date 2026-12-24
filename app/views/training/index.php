<div class="page page--list">
    <h1 class="visually-hidden">Programs</h1>

    <header class="tabrow">
        <?php require Main::app_path().'/app/views/partials/training_submenu.php'; ?>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" data-bs-toggle="modal" data-bs-target="#program_add_modal" aria-label="New Program" title="New Program"><i class="fa-regular fa-plus"></i></button>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="program_search" class="input roster__search" placeholder="Search programs" autocomplete="off" spellcheck="false" aria-label="Search programs">
        </div>
        <div class="panel__body panel__body--flush listpage__body listpage__body--empty">
            <table class="data listpage__table" id="programs_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col" class="num">Months</th>
                        <th scope="col" class="num">Clients Assigned</th>
                    </tr>
                </thead>
                <tbody id="programs_list"></tbody>
            </table>
            <p class="tiles__empty" id="programs_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading programs&hellip;</p>
            <div class="emptyset" id="programs_empty" hidden>
                <span class="emptyset__icon"><i class="fa-regular fa-calendar-range" aria-hidden="true"></i></span>
                <p class="emptyset__title" id="programs_empty_title"></p>
                <p class="emptyset__text" id="programs_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="program_add_modal" tabindex="-1" aria-labelledby="program_add_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="program_add_title">New Program</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="program_name">Name</label>
                        <input type="text" class="form-control" id="program_name" maxlength="200">
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="program_description">Description</label>
                        <textarea class="form-control" id="program_description" rows="3" maxlength="1000"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_program_create" class="btn btn--primary">Create Program</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var MEMORY = page_memory('programs');
    var programs = [];

    function render() {

        var term = $('#program_search').val().trim().toLowerCase();
        var html = '';
        var shown = 0;

        for (var i = 0; i < programs.length; i++) {

            if (term !== '' && programs[i].program_name.toLowerCase().indexOf(term) === -1) {
                continue;
            }

            shown++;

            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="/training/program/id/' + programs[i].id + '">' + esc(programs[i].program_name) + '</a>' + (programs[i].program_description !== '' ? '<span class="listpage__sub">' + esc(programs[i].program_description) + '</span>' : '') + (programs[i].complete ? '' : '<span class="listpage__sub"><span class="rollup__dot is-partial"></span>' + (programs[i].months === 0 ? 'No months yet' : programs[i].unready_months.toLocaleString('en-US') + (programs[i].unready_months === 1 ? ' month needs a published module' : ' months need a published module')) + '</span>') + '</td>'
                + '<td class="num">' + programs[i].months.toLocaleString('en-US') + '</td>'
                + '<td class="num">' + programs[i].clients_assigned.toLocaleString('en-US') + '</td>'
                + '</tr>';
        }

        $('#programs_list').html(html);
        $('#programs_table').prop('hidden', shown === 0);
        $('#programs_loading').prop('hidden', true);
        $('#programs_empty').prop('hidden', shown > 0);
        $('#programs_empty_title').text(programs.length === 0 ? 'No Programs' : 'No Matches');
        $('#programs_empty_text').text(programs.length === 0 ? 'Programs you build appear here.' : 'No programs match your search.');
    }

    $('#program_search').val(MEMORY.get('search', '')).on('input', function () {
        MEMORY.set('search', $(this).val());
        render();
    });

    $('#program_add_modal').on('shown.bs.modal', function () {
        $('#program_description').val('');
        $('#program_name').val('').removeClass('is-invalid').focus();
    });

    $('#program_name').on('keydown', function (e) {
        if (e.key === 'Enter') {
            $('#do_program_create').click();
        }
    });

    $('#do_program_create').click(function () {

        var name = $('#program_name').val().trim();

        $('#program_name').removeClass('is-invalid');

        if (name === '') {
            $('#program_name').addClass('is-invalid').focus();
            toastr.error('Enter a name.');
            return;
        }

        set_loading('#do_program_create', true);

        ApiDataSvc.apiCall('post', 'training_programs_create', {
            program_name: name,
            program_description: $('#program_description').val().trim()
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                window.location.href = '/training/program/id/' + obj.program_id;
            } else {
                set_loading('#do_program_create', false);
                toastr.error(obj.message);
            }
        });
    });

    ApiDataSvc.apiCall('post', 'training_programs_list', {}, function (data) {

        var obj = JSON.parse(data);

        if (obj.success) {
            programs = obj.programs;
            render();
            MEMORY.scroll('.listpage__body');
        } else {
            toastr.error(obj.message);
        }
    });

});
</script>
