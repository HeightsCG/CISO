<div class="page page--list">
    <h1 class="visually-hidden">Clients</h1>

    <header class="tabrow">
        <?php require Main::app_path().'/app/views/partials/training_submenu.php'; ?>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="client_search" class="input roster__search" placeholder="Search clients" autocomplete="off" spellcheck="false" aria-label="Search clients">
        </div>
        <div class="panel__body panel__body--flush listpage__body listpage__body--empty">
            <div class="clirows" id="clients_list" hidden></div>
            <p class="tiles__empty" id="clients_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading clients&hellip;</p>
            <div class="emptyset" id="clients_empty" hidden>
                <span class="emptyset__icon"><i class="fa-regular fa-buildings" aria-hidden="true"></i></span>
                <p class="emptyset__title" id="clients_empty_title"></p>
                <p class="emptyset__text" id="clients_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="assign_modal" tabindex="-1" aria-labelledby="assign_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="assign_modal_title">Assign Program</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal__lead" id="assign_client_name"></p>
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="assign_program">Program</label>
                        <select class="form-control" id="assign_program"></select>
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="assign_start">Starting</label>
                        <select class="form-control" id="assign_start"></select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_assign" class="btn btn--primary">Assign Program</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="launch_modal" tabindex="-1" aria-labelledby="launch_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="launch_modal_title">Launch Campaign</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal__lead" id="launch_client_name"></p>
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="launch_template">Template</label>
                        <select class="form-control" id="launch_template"></select>
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="launch_name">Campaign Name</label>
                        <input type="text" class="form-control" id="launch_name" maxlength="200" placeholder="December password-reset test">
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="launch_when">Send</label>
                        <input type="datetime-local" class="form-control" id="launch_when">
                        <p class="form-hint">Leave blank to send at the next worker run.</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_launch" class="btn btn--primary">Launch Campaign</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var clients = [];
    var templates = [];
    var current = 0;

    function latestChip(latest) {
        if (!latest) {
            return '<span class="clirow__none">No campaigns yet</span>';
        }
        var cls = latest.entered > 0 ? 'pill--bad' : (latest.campaign_status === 'Done' ? 'pill--on' : 'pill--wait');
        return '<span class="pill ' + cls + '">' + esc(latest.campaign_status) + '</span>'
            + '<span class="clirow__fig">' + latest.entered + ' entered of ' + latest.delivered + '</span>';
    }

    function build() {

        var html = '';

        for (var i = 0; i < clients.length; i++) {

            var c = clients[i];
            var sub = c.people + (c.people === 1 ? ' person' : ' people')
                + ' · ' + (c.program_name === '' ? 'No program' : esc(c.program_name));

            html += '<div class="clirow" data-text="' + esc(c.company_name.toLowerCase()) + '">'
                + '<a class="clirow__main rowlink" href="/clients/detail/id/' + c.id + '">'
                + '<span class="clirow__name">' + esc(c.company_name) + '</span>'
                + '<span class="clirow__sub">' + sub + '</span></a>'
                + '<span class="clirow__latest">' + latestChip(c.latest) + '</span>'
                + '<span class="clirow__actions">'
                + '<button type="button" class="btn btn--secondary btn--sm" data-assign="' + c.id + '">Assign Program</button>'
                + '<button type="button" class="btn btn--primary btn--sm" data-launch="' + c.id + '">Launch Campaign</button>'
                + '</span></div>';
        }

        $('#clients_list').html(html);
    }

    function render() {

        var term = $('#client_search').val().trim().toLowerCase();
        var shown = 0;

        $('.clirow').each(function () {
            var match = term === '' || $(this).attr('data-text').indexOf(term) !== -1;
            $(this).prop('hidden', !match);
            if (match) {
                shown++;
            }
        });

        $('#clients_list').prop('hidden', shown === 0);
        $('#clients_loading').prop('hidden', true);
        $('#clients_empty').prop('hidden', shown > 0);
        $('#clients_empty_title').text(clients.length === 0 ? 'No Clients' : 'No Matches');
        $('#clients_empty_text').text(clients.length === 0 ? 'Clients you add appear here.' : 'No clients match.');
    }

    $('#client_search').on('input', render);

    function clientName(id) {
        for (var i = 0; i < clients.length; i++) {
            if (clients[i].id === id) {
                return clients[i].company_name;
            }
        }
        return '';
    }

    $('#clients_list').on('click', '[data-assign]', function () {

        current = Number($(this).attr('data-assign'));
        $('#assign_client_name').text(clientName(current));
        $('#assign_program').html('<option value="0">Loading&hellip;</option>');
        $('#assign_start').html('');

        ApiDataSvc.apiCall('post', 'training_client_load', {
            client_id: current
        }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            var opts = '';
            for (var i = 0; i < obj.programs.length; i++) {
                opts += '<option value="' + obj.programs[i].id + '">' + esc(obj.programs[i].program_name) + '</option>';
            }
            $('#assign_program').html(opts === '' ? '<option value="0">No programs built yet</option>' : opts);

            var starts = '';
            for (var j = 0; j < obj.start_months.length; j++) {
                starts += '<option value="' + esc(obj.start_months[j].value) + '">' + esc(obj.start_months[j].label) + '</option>';
            }
            $('#assign_start').html(starts);
        });

        new bootstrap.Modal('#assign_modal').show();
    });

    $('#do_assign').click(function () {

        var program = $('#assign_program').val();

        if (!program || program === '0') {
            toastr.error('Choose a program.');
            return;
        }

        set_loading('#do_assign', true);

        ApiDataSvc.apiCall('post', 'training_client_assign', {
            client_id: current,
            program_id: program,
            start_month: $('#assign_start').val()
        }, function (data) {

            var obj = JSON.parse(data);
            set_loading('#do_assign', false);

            if (obj.success) {
                bootstrap.Modal.getInstance('#assign_modal').hide();
                toastr.success(obj.message);
                load();
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#clients_list').on('click', '[data-launch]', function () {

        current = Number($(this).attr('data-launch'));
        $('#launch_client_name').text(clientName(current));
        $('#launch_name').val('');
        $('#launch_when').val('');

        var ready = templates.filter(function (t) {
            return t.template_status === 'Ready';
        });

        if (ready.length === 0) {
            toastr.error('Mark a template Ready on the Phishing tab first.');
            return;
        }

        var opts = '';
        for (var i = 0; i < ready.length; i++) {
            opts += '<option value="' + ready[i].id + '">' + esc(ready[i].template_name) + '</option>';
        }
        $('#launch_template').html(opts);

        new bootstrap.Modal('#launch_modal').show();
    });

    $('#do_launch').click(function () {

        var template = $('#launch_template').val();

        if (!template || template === '0') {
            toastr.error('Choose a template.');
            return;
        }

        set_loading('#do_launch', true);

        ApiDataSvc.apiCall('post', 'training_phish_campaign_create', {
            client_id: current,
            template_id: template,
            campaign_name: $('#launch_name').val().trim(),
            scheduled_at: $('#launch_when').val()
        }, function (data) {

            var obj = JSON.parse(data);
            set_loading('#do_launch', false);

            if (obj.success) {
                bootstrap.Modal.getInstance('#launch_modal').hide();
                toastr.success(obj.message);
                load();
            } else {
                toastr.error(obj.message);
            }
        });
    });

    function load() {
        ApiDataSvc.apiCall('post', 'training_clients_overview', {}, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                clients = obj.clients;
                build();
                render();
            } else {
                toastr.error(obj.message);
            }
        });
    }

    ApiDataSvc.apiCall('post', 'training_phish_templates_list', {}, function (data) {
        var obj = JSON.parse(data);
        if (obj.success) {
            templates = obj.templates;
        }
    });

    load();

});
</script>
