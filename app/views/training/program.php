<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title"><?php echo htmlspecialchars($this->crumb_title, ENT_QUOTES, 'UTF-8'); ?></h1>
            <?php if ($this->program_description !== '') { ?>
            <p class="headline__desc"><?php echo htmlspecialchars($this->program_description, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php } ?>
        </div>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" id="do_month_add" aria-label="Add Month" title="Add Month"><i class="fa-regular fa-plus"></i></button>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu">
                    <li><button type="button" class="dropdown-item" id="do_rename_open"><i class="fa-regular fa-pen"></i> Edit Program</button></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><button type="button" class="dropdown-item dropdown-item--danger" id="do_program_delete_open"><i class="fa-regular fa-trash-can"></i> Delete Program</button></li>
                </ul>
            </div>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__body panel__body--flush listpage__body">
            <table class="data listpage__table" id="months_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Month</th>
                        <th scope="col">Module</th>
                        <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody id="months_list"></tbody>
            </table>
            <p class="tiles__empty" id="months_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading months&hellip;</p>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="program_delete_modal" tabindex="-1" aria-labelledby="program_delete_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="program_delete_title">Delete Program</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Delete <strong><?php echo htmlspecialchars($this->crumb_title, ENT_QUOTES, 'UTF-8'); ?></strong> and its months? This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_program_delete" class="btn btn--destructive">Delete Program</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="rename_modal" tabindex="-1" aria-labelledby="rename_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="rename_modal_title">Edit Program</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="rename_name">Name</label>
                        <input type="text" class="form-control" id="rename_name" maxlength="200">
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="rename_description">Description</label>
                        <textarea class="form-control" id="rename_description" rows="3" maxlength="1000"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto modal-footer__aux">
                    <button type="button" id="do_program_trash" class="btn btn--destructive btn--trash" aria-label="Delete program" title="Delete program"><i class="fa-regular fa-trash-can"></i></button>
                </span>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_rename_save" class="btn btn--primary">Save</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="pick_modal" tabindex="-1" aria-labelledby="pick_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="pick_modal_title">Choose Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="pick_module_id">Module</label>
                        <select id="pick_module_id" class="selectpicker" data-style="form-control" data-width="100%" data-live-search="true" data-size="8" data-container="body" title="Choose a module"></select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_pick_save" class="btn btn--primary">Save</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="month_remove_modal" tabindex="-1" aria-labelledby="month_remove_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="month_remove_title">Remove Month</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="month_remove_text"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_month_remove" class="btn btn--destructive">Remove Month</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var program_id = <?php echo (int) $this->program_id; ?>;
    var program_name = '';
    var program_description = '';
    var months = [];
    var modules = [];
    var picking = 0;
    var removing = 0;
    var sorter = null;

    function find_month(id) {

        for (var i = 0; i < months.length; i++) {
            if (months[i].id === id) {
                return months[i];
            }
        }

        return null;
    }

    function month_menu(month) {

        var html = '<span class="dropdown tmonths__menu">'
            + '<button type="button" class="btn btn--tertiary btn--sm" data-bs-toggle="dropdown" data-bs-popper-config=\'{"strategy":"fixed"}\' aria-expanded="false" aria-label="Month ' + month.month_number + ' actions" id="month_menu_' + month.id + '"><i class="fa-regular fa-ellipsis"></i></button>'
            + '<ul class="dropdown-menu dropdown-menu-end">';

        if (month.module_id > 0) {
            html += '<li><button type="button" class="dropdown-item" data-action="unset" data-id="' + month.id + '"><i class="fa-regular fa-xmark"></i> Remove Module</button></li>'
                + '<li><hr class="dropdown-divider"></li>';
        }

        html += '<li><button type="button" class="dropdown-item dropdown-item--danger" data-action="remove" data-id="' + month.id + '"><i class="fa-regular fa-trash-can"></i> Remove Month</button></li>'
            + '</ul></span>';

        return html;
    }

    function render() {

        var html = '';

        for (var i = 0; i < months.length; i++) {

            var month = months[i];
            var label = '<span class="tmonths__grip" title="Drag to reorder"><i class="fa-regular fa-grip-dots-vertical" aria-hidden="true"></i></span>';

            if (month.module_id > 0) {
                html += '<tr class="rowlink" data-id="' + month.id + '">'
                    + '<td>' + label + '<a class="rowlink__a listpage__name tmonths__name" href="#" data-action="pick" data-id="' + month.id + '">Month ' + month.month_number + '</a></td>'
                    + '<td>' + esc(month.module_title) + '</td>'
                    + '<td class="actions">' + month_menu(month) + '</td>'
                    + '</tr>';
            } else {
                html += '<tr class="rowlink" data-id="' + month.id + '">'
                    + '<td>' + label + '<a class="rowlink__a listpage__name tmonths__name" href="#" data-action="pick" data-id="' + month.id + '">Month ' + month.month_number + '</a></td>'
                    + '<td><span class="roster__none">Choose a module</span></td>'
                    + '<td class="actions">' + month_menu(month) + '</td>'
                    + '</tr>';
            }
        }

        $('#months_list').html(html);
        $('#months_table').prop('hidden', false);
        $('#months_loading').prop('hidden', months.length > 0).text('No months yet.');

        if (sorter !== null) {
            sorter.option('disabled', false);
        }
    }

    function apply(obj) {
        months = obj.months;
        render();
    }

    function month_call(action, values, button, done) {

        set_loading(button, true);

        if (sorter !== null) {
            sorter.option('disabled', true);
        }

        ApiDataSvc.apiCall('post', action, values, function (data) {

            var obj = JSON.parse(data);

            set_loading(button, false);

            if (obj.success) {
                apply(obj);

                if (obj.message !== '') {
                    toastr.success(obj.message);
                }

                if (done) {
                    done();
                }
            } else {
                render();
                toastr.error(obj.message);
            }
        });
    }

    function open_pick(id) {

        var month = find_month(id);
        var options = '';

        if (month === null) {
            return;
        }

        picking = id;

        for (var i = 0; i < modules.length; i++) {
            options += '<option value="' + modules[i].id + '"' + (modules[i].module_status === 'Draft' ? ' data-subtext="Draft"' : '') + '>' + esc(modules[i].title) + '</option>';
        }

                $('#pick_module_id').html(options);
        $('#pick_module_id').selectpicker('refresh');
        $('#pick_module_id').selectpicker('val', month.module_id > 0 ? String(month.module_id) : '');

        modal('pick_modal').show();
    }

    $('#months_list').on('click', '[data-action]', function (e) {

        var id = parseInt($(this).attr('data-id'), 10);
        var action = $(this).attr('data-action');
        var month = find_month(id);

        e.preventDefault();

        if (month === null) {
            return;
        }

        if (action === 'pick') {
            open_pick(id);
            return;
        }

        if (action === 'unset') {
            month_call('training_programs_remove_module', {
                program_id: program_id,
                month_id: id
            }, '#month_menu_' + id);
            return;
        }

        if (action === 'remove') {
            removing = id;
            $('#month_remove_text').text('Remove Month ' + month.month_number + ' from this program? The months after it move up.');
            modal('month_remove_modal').show();
        }
    });

    $('#do_pick_save').click(function () {

        var module_id = $('#pick_module_id').val() || '';

        if (module_id === '') {
            toastr.error('Choose a module.');
            return;
        }

        month_call('training_programs_set_module', {
            program_id: program_id,
            month_id: picking,
            module_id: module_id
        }, '#do_pick_save', function () {
            modal('pick_modal').hide();
        });
    });

    $('#do_month_remove').click(function () {
        month_call('training_programs_remove_month', {
            program_id: program_id,
            month_id: removing
        }, '#do_month_remove', function () {
            modal('month_remove_modal').hide();
        });
    });

    $('#do_program_delete_open, #do_program_trash').click(function () {
        modal('program_delete_modal').show();
    });

    $('#do_program_delete').click(function () {

        set_loading('#do_program_delete', true);

        ApiDataSvc.apiCall('post', 'training_programs_delete', {
            program_id: program_id
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                window.location.href = '/training';
                return;
            }

            set_loading('#do_program_delete', false);
            toastr.error(obj.message);
        });
    });

    $('#do_month_add').click(function () {
        month_call('training_programs_add_month', {
            program_id: program_id
        }, '#do_month_add', function () {
            var body = $('#months_table').closest('.listpage__body');
            body.scrollTop(body.prop('scrollHeight'));
        });
    });

    sorter = new Sortable(document.getElementById('months_list'), {
        handle: '.tmonths__grip',
        animation: 150,
        forceFallback: true,
        ghostClass: 'tmonths__ghost',
        onEnd: function (event) {

            var order = [];

            if (event.oldIndex === event.newIndex) {
                return;
            }

            $('#months_list tr').each(function () {
                order.push(parseInt($(this).attr('data-id'), 10));
            });

            $(event.item).find('.tmonths__grip i').attr('class', 'fa-regular fa-spinner-third fa-spin');

            month_call('training_programs_reorder', {
                program_id: program_id,
                month_ids: JSON.stringify(order)
            }, '#do_month_add');
        }
    });

    $('#do_rename_open').click(function () {
        $('#rename_name').val(program_name).removeClass('is-invalid');
        $('#rename_description').val(program_description);
        modal('rename_modal').show();
    });

    $('#rename_modal').on('shown.bs.modal', function () {
        $('#rename_name').focus().select();
    });

    $('#rename_name').on('keydown', function (e) {
        if (e.key === 'Enter') {
            $('#do_rename_save').click();
        }
    });

    $('#do_rename_save').click(function () {

        var name = $('#rename_name').val().trim();

        $('#rename_name').removeClass('is-invalid');

        if (name === '') {
            $('#rename_name').addClass('is-invalid').focus();
            toastr.error('Enter a name.');
            return;
        }

        set_loading('#do_rename_save', true);

        ApiDataSvc.apiCall('post', 'training_programs_save', {
            program_id: program_id,
            program_name: name,
            program_description: $('#rename_description').val().trim()
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                window.location.reload();
                return;
            }

            set_loading('#do_rename_save', false);
            toastr.error(obj.message);
        });
    });

    ApiDataSvc.apiCall('post', 'training_programs_load', {
        program_id: program_id
    }, function (data) {

        var obj = JSON.parse(data);

        if (obj.success) {
            program_name = obj.program.program_name;
            program_description = obj.program.program_description;
            modules = obj.modules;
            apply(obj);
        } else {
            $('#months_loading').text(obj.message);
            toastr.error(obj.message);
        }
    });

});
</script>
