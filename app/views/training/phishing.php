<div class="page page--list">
    <h1 class="visually-hidden">Phishing</h1>

    <header class="tabrow">
        <?php require Main::app_path().'/app/views/partials/training_submenu.php'; ?>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" id="open_template_add" aria-label="New Template" title="New Template"><i class="fa-regular fa-plus"></i></button>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <div class="segmented" id="phish_view" role="group" aria-label="Show">
                <button type="button" class="segmented__btn is-on" data-view="templates" aria-pressed="true">Templates</button>
                <button type="button" class="segmented__btn" data-view="campaigns" aria-pressed="false">Campaigns</button>
            </div>
            <input type="search" id="phish_search" class="input roster__search" placeholder="Search templates" autocomplete="off" spellcheck="false" aria-label="Search">
        </div>
        <div class="panel__body panel__body--flush listpage__body listpage__body--empty">
            <div class="plib" id="templates_list" hidden></div>
            <div class="prows" id="campaigns_list" hidden></div>
            <p class="tiles__empty" id="phish_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading&hellip;</p>
            <div class="emptyset" id="phish_empty" hidden>
                <span class="emptyset__icon"><i class="fa-regular fa-envelope-open-text" aria-hidden="true"></i></span>
                <p class="emptyset__title" id="phish_empty_title"></p>
                <p class="emptyset__text" id="phish_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="template_modal" tabindex="-1" aria-labelledby="template_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="template_modal_title">New Template</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="template_name">Template Name</label>
                        <input type="text" class="form-control" id="template_name" maxlength="150" placeholder="Password Reset Lure">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="template_sender_name">Sender Name</label>
                        <input type="text" class="form-control" id="template_sender_name" maxlength="150" placeholder="IT Service Desk">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="template_sender_email">Sender Email</label>
                        <input type="email" class="form-control" id="template_sender_email" maxlength="255" placeholder="it-desk@service-updates.com">
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="template_subject">Subject</label>
                        <input type="text" class="form-control" id="template_subject" maxlength="200" placeholder="Action required: reset your password">
                    </div>
                    <div class="col-md-12 form-group">
                        <div class="labelrow">
                            <label for="template_body">Email Body</label>
                            <button type="button" class="linkbtn" id="insert_link">Insert Lure Link</button>
                        </div>
                        <textarea class="form-control" id="template_body" rows="6" maxlength="20000" placeholder="Hi {{FIRST_NAME}}, your password expires today. Reset it here: %%PHISH_LINK%%"></textarea>
                        <p class="form-hint">Merge fields: {{FIRST_NAME}}, {{PERSON_NAME}}, {{CLIENT_NAME}}. The lure link replaces %%PHISH_LINK%%.</p>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="template_lure">What The Test Asks</label>
                        <select class="form-control" id="template_lure">
                            <option value="Link Click">Click a link</option>
                            <option value="Credential Capture">Enter a password</option>
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="template_module">Training After A Fail</label>
                        <select class="form-control" id="template_module">
                            <option value="0">None</option>
                        </select>
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="template_teachable">Teachable Page</label>
                        <textarea class="form-control" id="template_teachable" rows="4" maxlength="20000" placeholder="This was a simulated phishing test. The tell-tale signs were the mismatched sender address and the urgent tone."></textarea>
                    </div>
                    <div class="col-md-12 form-group">
                        <label class="method">
                            <input type="checkbox" id="template_ready">
                            <span>Ready to run in campaigns</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--destructive btn--trash me-auto" id="do_template_delete" title="Delete Template" aria-label="Delete Template" hidden><i class="fa-regular fa-trash-can"></i></button>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_template_save" class="btn btn--primary">Save Template</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="report_modal" tabindex="-1" aria-labelledby="report_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="report_modal_title">Campaign</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="prow__stats" id="report_stats"></div>
                <div class="ptable" id="report_table"></div>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var templates = [];
    var campaigns = [];
    var modules = [];
    var view = 'templates';
    var editing = 0;

    function lureLabel(kind) {
        return kind === 'Credential Capture' ? 'Password' : 'Link';
    }

    function buildTemplates() {

        var html = '';

        for (var i = 0; i < templates.length; i++) {

            var t = templates[i];
            html += '<button type="button" class="plib__item" data-template="' + t.id + '" data-text="' + esc((t.template_name + ' ' + t.email_subject + ' ' + t.sender_email).toLowerCase()) + '">'
                + '<span class="plib__top"><span class="plib__name">' + esc(t.template_name) + '</span>'
                + '<span class="pill ' + (t.template_status === 'Ready' ? 'pill--on' : 'pill--off') + '">' + esc(t.template_status) + '</span></span>'
                + '<span class="plib__from">' + esc(t.sender_name === '' ? t.sender_email : t.sender_name + ' <' + t.sender_email + '>') + '</span>'
                + '<span class="plib__subject">' + esc(t.email_subject) + '</span>'
                + '<span class="plib__meta"><span class="tag">' + lureLabel(t.lure_kind) + '</span>';

            if (t.remediation_title !== '') {
                html += '<span class="plib__rem"><i class="fa-regular fa-graduation-cap" aria-hidden="true"></i> ' + esc(t.remediation_title) + '</span>';
            }

            html += '</span></button>';
        }

        $('#templates_list').html(html);
    }

    function buildCampaigns() {

        var html = '';

        for (var i = 0; i < campaigns.length; i++) {

            var c = campaigns[i];
            html += '<button type="button" class="prow" data-campaign="' + c.id + '">'
                + '<span class="prow__main"><span class="prow__name">' + esc(c.campaign_name) + '</span>'
                + '<span class="prow__client">' + esc(c.client_name) + '</span></span>'
                + '<span class="prow__counts">'
                + '<span class="prow__count">' + c.delivered + '<small>sent</small></span>'
                + '<span class="prow__count">' + c.clicked + '<small>clicked</small></span>'
                + '<span class="prow__count prow__count--bad">' + c.entered + '<small>entered</small></span>'
                + '</span>'
                + '<span class="pill ' + statusClass(c.campaign_status) + '">' + esc(c.campaign_status) + '</span>'
                + '</button>';
        }

        $('#campaigns_list').html(html);
    }

    function statusClass(status) {
        if (status === 'Done') {
            return 'pill--on';
        }
        if (status === 'Canceled') {
            return 'pill--off';
        }
        return 'pill--wait';
    }

    function render() {

        var term = $('#phish_search').val().trim().toLowerCase();
        var shown = 0;

        if (view === 'templates') {
            $('.plib__item').each(function () {
                var match = term === '' || $(this).attr('data-text').indexOf(term) !== -1;
                $(this).prop('hidden', !match);
                if (match) {
                    shown++;
                }
            });
        } else {
            $('.prow').each(function () {
                var text = $(this).text().toLowerCase();
                var match = term === '' || text.indexOf(term) !== -1;
                $(this).prop('hidden', !match);
                if (match) {
                    shown++;
                }
            });
        }

        var total = view === 'templates' ? templates.length : campaigns.length;
        $('#templates_list').prop('hidden', view !== 'templates' || shown === 0);
        $('#campaigns_list').prop('hidden', view !== 'campaigns' || shown === 0);
        $('#phish_loading').prop('hidden', true);
        $('#phish_empty').prop('hidden', shown > 0);
        $('#phish_view [data-view="templates"]').text('Templates ' + templates.length);
        $('#phish_view [data-view="campaigns"]').text('Campaigns ' + campaigns.length);

        if (view === 'templates') {
            $('#phish_empty_title').text(total === 0 ? 'No Templates' : 'No Matches');
            $('#phish_empty_text').text(total === 0 ? 'Build a fake email, then run it against a client from the Clients tab.' : 'No templates match.');
        } else {
            $('#phish_empty_title').text(total === 0 ? 'No Campaigns' : 'No Matches');
            $('#phish_empty_text').text(total === 0 ? 'Launch a campaign for a client from the Clients tab.' : 'No campaigns match.');
        }
    }

    $('#phish_view').on('click', '.segmented__btn', function () {
        $('#phish_view .segmented__btn').removeClass('is-on').attr('aria-pressed', 'false');
        $(this).addClass('is-on').attr('aria-pressed', 'true');
        view = $(this).attr('data-view');
        $('#phish_search').attr('placeholder', view === 'templates' ? 'Search templates' : 'Search campaigns').val('');
        render();
    });

    $('#phish_search').on('input', render);

    function moduleOptions(selected) {
        var html = '<option value="0">None</option>';
        for (var i = 0; i < modules.length; i++) {
            html += '<option value="' + modules[i].id + '"' + (modules[i].id === selected ? ' selected' : '') + '>' + esc(modules[i].title) + '</option>';
        }
        $('#template_module').html(html);
    }

    function openTemplate(data) {
        editing = data ? data.id : 0;
        $('#template_modal_title').text(data ? 'Edit Template' : 'New Template');
        $('#do_template_save').text(data ? 'Save Template' : 'Create Template');
        $('#do_template_delete').prop('hidden', !data);
        $('#template_name').val(data ? data.template_name : '').removeClass('is-invalid');
        $('#template_sender_name').val(data ? data.sender_name : '');
        $('#template_sender_email').val(data ? data.sender_email : '').removeClass('is-invalid');
        $('#template_subject').val(data ? data.email_subject : '').removeClass('is-invalid');
        $('#template_body').val(data ? data.email_body : '').removeClass('is-invalid');
        $('#template_lure').val(data ? data.lure_kind : 'Link Click');
        $('#template_teachable').val(data ? data.teachable_html : '').removeClass('is-invalid');
        $('#template_ready').prop('checked', data ? data.template_status === 'Ready' : false);
        moduleOptions(data ? data.remediation_module_id : 0);
        new bootstrap.Modal('#template_modal').show();
    }

    $('#open_template_add').click(function () {
        openTemplate(null);
    });

    $('#templates_list').on('click', '.plib__item', function () {

        var id = Number($(this).attr('data-template'));

        ApiDataSvc.apiCall('post', 'training_phish_template_load', {
            template_id: id
        }, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                openTemplate(obj.template);
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#insert_link').click(function () {
        var box = $('#template_body')[0];
        var at = box.selectionStart;
        var value = box.value;
        box.value = value.slice(0, at) + '%%PHISH_LINK%%' + value.slice(box.selectionEnd);
        box.focus();
        box.selectionStart = box.selectionEnd = at + 14;
    });

    $('#template_modal').on('shown.bs.modal', function () {
        $('#template_name').focus();
    });

    $('#do_template_save').click(function () {

        var name = $('#template_name').val().trim();
        var email = $('#template_sender_email').val().trim();
        var subject = $('#template_subject').val().trim();
        var body = $('#template_body').val().trim();
        var teachable = $('#template_teachable').val().trim();

        $('#template_name, #template_sender_email, #template_subject, #template_body, #template_teachable').removeClass('is-invalid');

        if (name === '') {
            $('#template_name').addClass('is-invalid').focus();
            toastr.error('Enter a template name.');
            return;
        }

        if (email === '') {
            $('#template_sender_email').addClass('is-invalid').focus();
            toastr.error('Enter the sender email address.');
            return;
        }

        if (subject === '') {
            $('#template_subject').addClass('is-invalid').focus();
            toastr.error('Enter the subject.');
            return;
        }

        if (body === '') {
            $('#template_body').addClass('is-invalid').focus();
            toastr.error('Write the email body.');
            return;
        }

        if (teachable === '') {
            $('#template_teachable').addClass('is-invalid').focus();
            toastr.error('Write the teachable page.');
            return;
        }

        set_loading('#do_template_save', true);

        ApiDataSvc.apiCall('post', 'training_phish_template_save', {
            template_id: editing,
            template_name: name,
            sender_name: $('#template_sender_name').val().trim(),
            sender_email: email,
            email_subject: subject,
            email_body: body,
            lure_kind: $('#template_lure').val(),
            teachable_html: teachable,
            remediation_module_id: $('#template_module').val(),
            template_status: $('#template_ready').is(':checked') ? 'Ready' : 'Draft'
        }, function (data) {

            var obj = JSON.parse(data);
            set_loading('#do_template_save', false);

            if (obj.success) {
                bootstrap.Modal.getInstance('#template_modal').hide();
                toastr.success(obj.message);
                loadTemplates();
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#do_template_delete').click(function () {

        set_loading('#do_template_delete', true);

        ApiDataSvc.apiCall('post', 'training_phish_template_delete', {
            template_id: editing
        }, function (data) {

            var obj = JSON.parse(data);
            set_loading('#do_template_delete', false);

            if (obj.success) {
                bootstrap.Modal.getInstance('#template_modal').hide();
                toastr.success(obj.message);
                loadTemplates();
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#campaigns_list').on('click', '.prow', function () {

        var id = Number($(this).attr('data-campaign'));

        ApiDataSvc.apiCall('post', 'training_phish_campaign_load', {
            campaign_id: id
        }, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                showReport(obj);
            } else {
                toastr.error(obj.message);
            }
        });
    });

    function stamp(value) {
        return value === '' ? '' : '<i class="fa-solid fa-check" aria-hidden="true"></i>';
    }

    function showReport(obj) {

        var c = obj.campaign;
        var r = obj.rollup;
        $('#report_modal_title').text(c.campaign_name);

        $('#report_stats').html(
            '<span class="prow__count">' + r.delivered + '<small>sent</small></span>'
            + '<span class="prow__count">' + r.opened + '<small>opened</small></span>'
            + '<span class="prow__count">' + r.clicked + '<small>clicked</small></span>'
            + '<span class="prow__count prow__count--bad">' + r.entered + '<small>entered</small></span>'
        );

        var rows = '<div class="ptable__head"><span>Person</span><span>Opened</span><span>Clicked</span><span>Entered</span><span>Taught</span></div>';

        for (var i = 0; i < obj.targets.length; i++) {
            var t = obj.targets[i];
            rows += '<div class="ptable__row"><span class="ptable__who">' + esc(t.person_name === '' ? t.email : t.person_name) + '</span>'
                + '<span>' + stamp(t.opened_at) + '</span>'
                + '<span>' + stamp(t.clicked_at) + '</span>'
                + '<span class="' + (t.credential_at === '' ? '' : 'ptable__bad') + '">' + stamp(t.credential_at) + '</span>'
                + '<span>' + stamp(t.teachable_at) + '</span></div>';
        }

        if (obj.targets.length === 0) {
            rows += '<div class="ptable__row ptable__row--empty">No one has been sent this test yet.</div>';
        }

        $('#report_table').html(rows);
        new bootstrap.Modal('#report_modal').show();
    }

    function loadTemplates() {
        ApiDataSvc.apiCall('post', 'training_phish_templates_list', {}, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                templates = obj.templates;
                modules = obj.modules;
                buildTemplates();
                render();
            } else {
                toastr.error(obj.message);
            }
        });
    }

    ApiDataSvc.apiCall('post', 'training_phish_campaign_list', {}, function (data) {
        var obj = JSON.parse(data);
        if (obj.success) {
            campaigns = obj.campaigns;
            buildCampaigns();
            render();
        }
    });

    loadTemplates();

});
</script>
