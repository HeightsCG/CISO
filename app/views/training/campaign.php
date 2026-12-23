<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title"><?php echo htmlspecialchars($this->crumb_title, ENT_QUOTES, 'UTF-8'); ?></h1>
            <?php if ($this->campaign_description !== '') { ?>
            <p class="headline__desc"><?php echo htmlspecialchars($this->campaign_description, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php } ?>
        </div>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" id="do_month_add" aria-label="Add Month" title="Add Month"><i class="fa-regular fa-plus"></i></button>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu">
                    <li><button type="button" class="dropdown-item" id="do_rename_open"><i class="fa-regular fa-pen"></i> Edit Campaign</button></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><button type="button" class="dropdown-item dropdown-item--danger" id="do_campaign_delete_open"><i class="fa-regular fa-trash-can"></i> Delete Campaign</button></li>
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
                        <th scope="col">Phishing Email</th>
                    </tr>
                </thead>
                <tbody id="months_list"></tbody>
            </table>
            <p class="tiles__empty" id="months_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading months&hellip;</p>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="campaign_delete_modal" tabindex="-1" aria-labelledby="campaign_delete_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="campaign_delete_title">Delete Campaign</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Delete <strong><?php echo htmlspecialchars($this->crumb_title, ENT_QUOTES, 'UTF-8'); ?></strong> and its months? This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_campaign_delete" class="btn btn--destructive">Delete Campaign</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="rename_modal" tabindex="-1" aria-labelledby="rename_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="rename_modal_title">Edit Campaign</h2>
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
                    <button type="button" id="do_campaign_trash" class="btn btn--destructive btn--trash" aria-label="Delete campaign" title="Delete campaign"><i class="fa-regular fa-trash-can"></i></button>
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
                <h2 class="modal-title" id="pick_modal_title">Choose Phishing Email</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <select id="pick_template_id" aria-label="Phishing Email" class="selectpicker" data-style="form-control" data-width="100%" data-live-search="true" data-size="8" data-container="body"></select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto modal-footer__aux">
                    <button type="button" id="do_month_remove" class="btn btn--destructive btn--trash" aria-label="Remove month" title="Remove month"><i class="fa-regular fa-trash-can"></i></button>
                </span>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_pick_save" class="btn btn--primary">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var campaign_id = <?php echo (int) $this->campaign_id; ?>;
    var campaign_name = '';
    var campaign_description = '';
    var months = [];
    var templates = [];
    var picking = 0;
    var sorter = null;

    function find_month(id) {

        for (var i = 0; i < months.length; i++) {
            if (months[i].id === id) {
                return months[i];
            }
        }

        return null;
    }

    function render() {

        var html = '';

        for (var i = 0; i < months.length; i++) {

            var month = months[i];
            var label = '<span class="tmonths__grip" title="Drag to reorder"><i class="fa-regular fa-grip-dots-vertical" aria-hidden="true"></i></span>';

            if (month.template_id > 0) {
                html += '<tr class="rowlink" data-id="' + month.id + '">'
                    + '<td>' + label + '<a class="rowlink__a listpage__name tmonths__name" href="#" data-action="pick" data-id="' + month.id + '">Month ' + month.month_number + '</a></td>'
                    + '<td>' + esc(month.template_name) + '</td>'
                    + '</tr>';
            } else {
                html += '<tr class="rowlink" data-id="' + month.id + '">'
                    + '<td>' + label + '<a class="rowlink__a listpage__name tmonths__name" href="#" data-action="pick" data-id="' + month.id + '">Month ' + month.month_number + '</a></td>'
                    + '<td><span class="roster__none">Choose a phishing email</span></td>'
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
        var options = '<option value="0">None</option>';

        if (month === null) {
            return;
        }

        picking = id;
        $('#pick_modal_title').text('Month ' + month.month_number + ' Phishing Email');

        for (var i = 0; i < templates.length; i++) {
            options += '<option value="' + templates[i].id + '">' + esc(templates[i].template_name) + '</option>';
        }

        $('#pick_template_id').selectpicker('destroy');
        $('#pick_template_id').html(options);
        $('#pick_template_id').selectpicker();
        $('#pick_template_id').selectpicker('val', String(month.template_id));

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

    });

    $('#do_pick_save').click(function () {

        month_call('training_phish_campaigns_set_template', {
            campaign_id: campaign_id,
            month_id: picking,
            template_id: $('#pick_template_id').val()
        }, '#do_pick_save', function () {
            modal('pick_modal').hide();
        });
    });

    $('#do_month_remove').click(function () {
        month_call('training_phish_campaigns_remove_month', {
            campaign_id: campaign_id,
            month_id: picking
        }, '#do_month_remove', function () {
            modal('pick_modal').hide();
        });
    });

    $('#do_campaign_delete_open, #do_campaign_trash').click(function () {
        modal('campaign_delete_modal').show();
    });

    $('#do_campaign_delete').click(function () {

        set_loading('#do_campaign_delete', true);

        ApiDataSvc.apiCall('post', 'training_phish_campaigns_delete', {
            campaign_id: campaign_id
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                window.location.href = '/training/phishing';
                return;
            }

            set_loading('#do_campaign_delete', false);
            toastr.error(obj.message);
        });
    });

    $('#do_month_add').click(function () {
        month_call('training_phish_campaigns_add_month', {
            campaign_id: campaign_id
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

            month_call('training_phish_campaigns_reorder', {
                campaign_id: campaign_id,
                month_ids: JSON.stringify(order)
            }, '#do_month_add');
        }
    });

    $('#do_rename_open').click(function () {
        $('#rename_name').val(campaign_name).removeClass('is-invalid');
        $('#rename_description').val(campaign_description);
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

        ApiDataSvc.apiCall('post', 'training_phish_campaigns_save', {
            campaign_id: campaign_id,
            campaign_name: name,
            campaign_description: $('#rename_description').val().trim()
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

    ApiDataSvc.apiCall('post', 'training_phish_campaigns_load', {
        campaign_id: campaign_id
    }, function (data) {

        var obj = JSON.parse(data);

        if (obj.success) {
            campaign_name = obj.campaign.campaign_name;
            campaign_description = obj.campaign.campaign_description;
            templates = obj.templates;
            apply(obj);
        } else {
            $('#months_loading').text(obj.message);
            toastr.error(obj.message);
        }
    });

});
</script>
