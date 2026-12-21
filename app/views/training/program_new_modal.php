<div class="modal fade" data-bs-backdrop="static" id="tp_new_modal" tabindex="-1" aria-labelledby="tp_new_title" aria-hidden="true" data-kind="<?php echo $this->new_kind === 'Template' ? 'Template' : 'Program'; ?>">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_new_title"><?php echo $this->new_kind === 'Template' ? 'New Template' : 'New Program'; ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_new_mode">Start From</label>
                            <select class="form-select" id="tp_new_mode" data-style="form-control" data-container="body">
                                <option value="blank">Blank</option>
                                <option value="template">Template</option>
                                <?php if ($this->new_kind !== 'Template') { ?>
                                <option value="program">Another Program</option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6" id="tp_new_source_group" hidden>
                        <div class="form-group">
                            <label for="tp_new_source" id="tp_new_source_label">Template</label>
                            <select class="form-select" id="tp_new_source" data-style="form-control" data-container="body" data-live-search="true" data-size="8"></select>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label for="tp_new_name">Title</label>
                            <input type="text" class="form-control" id="tp_new_name" maxlength="200">
                        </div>
                    </div>
                    <?php if ($this->new_kind !== 'Template') { ?>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_new_client">Client</label>
                            <select class="form-select" id="tp_new_client" data-style="form-control" data-container="body" data-live-search="true" data-size="8"></select>
                        </div>
                    </div>
                    <?php } ?>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_new_type">Program Type</label>
                            <select class="form-select" id="tp_new_type" data-style="form-control" data-container="body"></select>
                        </div>
                    </div>
                    <?php if ($this->new_kind !== 'Template') { ?>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_new_start">Start Date</label>
                            <input type="date" class="form-control" id="tp_new_start">
                        </div>
                    </div>
                    <?php } ?>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_new_length">Length</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="tp_new_length" min="1" max="600" step="1" value="12" inputmode="numeric">
                                <span class="input-group-text">months</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_new_create"><?php echo $this->new_kind === 'Template' ? 'Create Template' : 'Create Program'; ?></button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var KIND = $('#tp_new_modal').data('kind');
    var OPTIONS = null;

    function fill_source() {
        var mode = $('#tp_new_mode').val();
        var list = mode === 'template' ? OPTIONS.templates : (mode === 'program' ? OPTIONS.programs : []);
        $('#tp_new_source_group').prop('hidden', mode === 'blank');
        $('#tp_new_source_label').text(mode === 'program' ? 'Program' : 'Template');
        $('#tp_new_source').html(list.map(function (p) {
            return '<option value="' + Number(p.id) + '" data-length="' + Number(p.length_months) + '">' + esc(p.title + (p.client_name ? ', ' + p.client_name : '')) + '</option>';
        }).join(''));
        pick_source();
    }

    function pick_source() {
        var opt = $('#tp_new_source option:selected');
        if (opt.length > 0) {
            $('#tp_new_length').val(Number(opt.data('length')));
        }
    }

    $('#tp_new_mode').on('change', fill_source);
    $('#tp_new_source').on('change', pick_source);

    $('#tp_new_modal').on('show.bs.modal', function () {
        $('#tp_new_modal .is-invalid').removeClass('is-invalid');
        $('#tp_new_name').val('');
        $('#tp_new_length').val(12);
        $('#tp_new_mode').val('blank');
        ApiDataSvc.apiCall('post', 'training_program_options', {}, function (data) {
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            OPTIONS = obj;
            $('#tp_new_client').html(obj.clients.map(function (c) {
                return '<option value="' + Number(c.id) + '">' + esc(c.company_name) + '</option>';
            }).join(''));
            $('#tp_new_type').html(obj.types.map(function (t) {
                return '<option value="' + Number(t.id) + '">' + esc(t.type_name) + '</option>';
            }).join(''));
            $('#tp_new_start').val(obj.today);
            fill_source();
        });
    });

    $('#tp_new_modal').on('shown.bs.modal', function () {
        $('#tp_new_name').trigger('focus');
    });

    $('#tp_new_create').on('click', function () {
        var title = $('#tp_new_name').val().trim();
        var length = $('#tp_new_length').val().trim();
        var mode = $('#tp_new_mode').val();
        $('#tp_new_modal .is-invalid').removeClass('is-invalid');
        if (title === '') {
            $('#tp_new_name').addClass('is-invalid').trigger('focus');
            toastr.error('Enter a title.');
            return;
        }
        if (!/^\d+$/.test(length) || Number(length) < 1 || Number(length) > 600) {
            $('#tp_new_length').addClass('is-invalid').trigger('focus');
            toastr.error('Enter a whole number of months from 1 to 600.');
            return;
        }
        if (mode !== 'blank' && !$('#tp_new_source').val()) {
            toastr.error(mode === 'program' ? 'There is no program to copy yet.' : 'There is no template yet.');
            return;
        }
        if (KIND === 'Program' && !$('#tp_new_start').val()) {
            $('#tp_new_start').addClass('is-invalid');
            toastr.error('Choose a start date.');
            return;
        }
        set_loading('#tp_new_create', true);
        ApiDataSvc.apiCall('post', 'training_program_create', {
            kind: KIND,
            mode: mode,
            source_id: $('#tp_new_source').val() || '0',
            title: title,
            client_id: $('#tp_new_client').val() || '0',
            type_id: $('#tp_new_type').val() || '0',
            start_date: $('#tp_new_start').val() || '',
            length_months: length
        }, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                window.location.href = '/training/program/id/' + Number(obj.program_id);
                return;
            }
            set_loading('#tp_new_create', false);
            toastr.error(obj.message);
        });
    });
});
</script>
