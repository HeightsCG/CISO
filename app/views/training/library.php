<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Modules</h1>
        </div>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" data-bs-toggle="modal" data-bs-target="#module_add_modal" aria-label="New Module" title="New Module"><i class="fa-regular fa-plus"></i></button>
        </div>
    </header>

    <?php require Main::app_path().'/app/views/partials/training_submenu.php'; ?>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="module_search" class="input roster__search" placeholder="Search modules" autocomplete="off" spellcheck="false" aria-label="Search modules">
        </div>
        <div class="panel__body panel__body--flush listpage__body listpage__body--empty">
            <table class="data listpage__table" id="modules_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Title</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody id="modules_list"></tbody>
            </table>
            <p class="tiles__empty" id="modules_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading modules&hellip;</p>
            <div class="emptyset" id="modules_empty" hidden>
                <span class="emptyset__icon"><i class="fa-regular fa-film" aria-hidden="true"></i></span>
                <p class="emptyset__title" id="modules_empty_title"></p>
                <p class="emptyset__text" id="modules_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="module_add_modal" tabindex="-1" aria-labelledby="module_add_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="module_add_title">New Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="module_title">Title</label>
                    <input type="text" class="form-control" id="module_title" maxlength="150">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_module_create" class="btn btn--primary">Create Module</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var modules = [];

    function render() {

        var term = $('#module_search').val().trim().toLowerCase();
        var html = '';
        var shown = 0;

        for (var i = 0; i < modules.length; i++) {

            if (term !== '' && modules[i].title.toLowerCase().indexOf(term) === -1) {
                continue;
            }

            shown++;

            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="/training/module/id/' + modules[i].id + '">' + esc(modules[i].title) + '</a></td>'
                + '<td><span class="status ' + (modules[i].module_status === 'Published' ? 'status--ok' : 'status--info') + '">' + esc(modules[i].module_status) + '</span></td>'
                + '</tr>';
        }

        $('#modules_list').html(html);
        $('#modules_table').prop('hidden', shown === 0);
        $('#modules_loading').prop('hidden', true);
        $('#modules_empty').prop('hidden', shown > 0);
        $('#modules_empty_title').text(modules.length === 0 ? 'No Modules' : 'No Matches');
        $('#modules_empty_text').text(modules.length === 0 ? 'Modules you build appear here.' : 'No modules match your search.');
    }

    $('#module_search').on('input', render);

    $('#module_add_modal').on('shown.bs.modal', function () {
        $('#module_title').val('').removeClass('is-invalid').focus();
    });

    $('#module_title').on('keydown', function (e) {
        if (e.key === 'Enter') {
            $('#do_module_create').click();
        }
    });

    $('#do_module_create').click(function () {

        var name = $('#module_title').val().trim();

        $('#module_title').removeClass('is-invalid');

        if (name === '') {
            $('#module_title').addClass('is-invalid').focus();
            toastr.error('Enter a title.');
            return;
        }

        set_loading('#do_module_create', true);

        ApiDataSvc.apiCall('post', 'training_library_create', {
            title: name
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                window.location.href = '/training/module/id/' + obj.module_id;
            } else {
                set_loading('#do_module_create', false);
                toastr.error(obj.message);
            }
        });
    });

    ApiDataSvc.apiCall('post', 'training_library_list', {}, function (data) {

        var obj = JSON.parse(data);

        if (obj.success) {
            modules = obj.modules;
            render();
        } else {
            toastr.error(obj.message);
        }
    });

});
</script>
