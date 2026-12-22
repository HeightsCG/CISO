<div class="tab-pane fade" id="tab_training" role="tabpanel" aria-labelledby="tab_training_btn">
    <section class="card">
        <header class="card__head">
            <h2 class="card__title">Training</h2>
        </header>
        <div class="card__body">
            <div id="training_settings_form" class="tset">
                <p class="tiles__empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading training settings&hellip;</p>
            </div>
        </div>
    </section>
    <section class="card">
        <header class="card__head tset__head">
            <h2 class="card__title">Program Types</h2>
            <button type="button" class="btn btn--primary btn--add" id="training_type_add" aria-label="Add Program Type"><i class="fa-regular fa-plus"></i></button>
        </header>
        <div class="card__body card__body--flush">
            <table class="data" id="training_types_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Description</th>
                        <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
            <p class="tiles__empty" id="training_types_empty" hidden>No program types yet.</p>
        </div>
    </section>
    <div class="savebar" id="training_savebar">
        <span class="savebar__status" id="training_status" aria-live="polite">All changes saved</span>
        <span class="savebar__actions">
            <button type="button" id="do_training_save" class="btn btn--primary" disabled>Save Changes</button>
        </span>
    </div>
</div>

<div class="modal fade" id="training_type_modal" data-bs-backdrop="static" tabindex="-1" aria-labelledby="training_type_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="training_type_modal_title">Program Type</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-12">
                        <div class="form-group">
                            <label for="training_type_name">Name</label>
                            <input type="text" class="form-control" id="training_type_name" maxlength="120">
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label for="training_type_description">Description</label>
                            <textarea class="form-control" id="training_type_description" rows="3" maxlength="500"></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--destructive me-auto" id="training_type_remove" hidden>Remove</button>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="training_type_save">Save</button>
            </div>
        </div>
    </div>
</div>

<script src="/js/training.settings.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/training.settings.js'); ?>"></script>
<script>
$(document).ready(function () {

    var types = [];
    var editing_type = 0;

    var form = TrainingSettingsForm.create({
        container: '#training_settings_form',
        scope: 'Firm',
        prefix: 'tsf',
        editable: true,
        on_change: function (dirty) {
            $('#do_training_save').prop('disabled', !dirty);
            $('#training_savebar').toggleClass('is-dirty', dirty).removeClass('is-saved');
            $('#training_status').text(dirty ? 'Unsaved changes' : 'All changes saved');
        }
    });

    function render_types() {
        var rows = '';
        types.forEach(function (t) {
            rows += '<tr class="rowlink" data-id="' + t.id + '"><td>' + esc(t.type_name) + '</td><td>' + esc(t.type_description) + '</td><td class="actions"><span class="rowlink__go"><i class="fa-regular fa-chevron-right" aria-hidden="true"></i></span></td></tr>';
        });
        $('#training_types_table tbody').html(rows);
        $('#training_types_table').prop('hidden', types.length === 0);
        $('#training_types_empty').prop('hidden', types.length > 0);
    }

    function open_type(id) {
        editing_type = id;
        var t = types.filter(function (x) {
            return Number(x.id) === id;
        })[0];
        $('#training_type_modal_title').text(t ? 'Edit Program Type' : 'Add Program Type');
        $('#training_type_name').val(t ? t.type_name : '').removeClass('is-invalid');
        $('#training_type_description').val(t ? t.type_description : '');
        $('#training_type_remove').prop('hidden', !t);
        modal('training_type_modal').show();
    }

    function reload() {
        form.load(function (obj) {
            types = obj.program_types;
            render_types();
        });
    }

    $('#training_types_table').on('click', 'tr.rowlink', function () {
        open_type(Number($(this).data('id')));
    });

    $('#training_type_add').on('click', function () {
        open_type(0);
    });

    $('#training_type_save').on('click', function () {
        var name = $('#training_type_name').val().trim();
        if (name === '') {
            $('#training_type_name').addClass('is-invalid');
            toastr.error('Enter a name.');
            return;
        }
        set_loading('#training_type_save', true);
        ApiDataSvc.apiCall('post', 'training_type_save', {
            type_id: editing_type,
            type_name: name,
            type_description: $('#training_type_description').val().trim()
        }, function (data) {
            var obj = JSON.parse(data);
            set_loading('#training_type_save', false);
            if (obj.success) {
                modal('training_type_modal').hide();
                toastr.success(obj.message);
                reload();
                return;
            }
            toastr.error(obj.message);
        });
    });

    $('#training_type_remove').on('click', function () {
        set_loading('#training_type_remove', true);
        ApiDataSvc.apiCall('post', 'training_type_remove', {
            type_id: editing_type
        }, function (data) {
            var obj = JSON.parse(data);
            set_loading('#training_type_remove', false);
            if (obj.success) {
                modal('training_type_modal').hide();
                toastr.success(obj.message);
                reload();
                return;
            }
            toastr.error(obj.message);
        });
    });

    $('#do_training_save').on('click', function () {
        form.save('#do_training_save', function () {
            $('#training_savebar').addClass('is-saved');
        });
    });

    reload();
});
</script>
