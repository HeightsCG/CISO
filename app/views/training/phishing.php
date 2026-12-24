<div class="page page--list">
    <h1 class="visually-hidden">Phishing</h1>

    <header class="tabrow">
        <?php require Main::app_path().'/app/views/partials/training_submenu.php'; ?>
        <div class="headline__actions">
            <button type="button" class="btn btn--icon" id="do_phish_settings_open" aria-label="Phishing Settings" title="Phishing Settings"><i class="fa-regular fa-gear"></i></button>
            <button type="button" class="btn btn--primary btn--add" id="open_add" aria-label="New Campaign" title="New Campaign"><i class="fa-regular fa-plus"></i></button>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <div class="segmented" id="phish_view" role="group" aria-label="Show">
                <button type="button" class="segmented__btn is-on" data-view="campaigns" aria-pressed="true">Campaigns</button>
                <button type="button" class="segmented__btn" data-view="templates" aria-pressed="false">Phishing Emails</button>
            </div>
            <input type="search" id="phish_search" class="input roster__search" placeholder="Search campaigns" autocomplete="off" spellcheck="false" aria-label="Search">
            <div class="roster__filters" id="phish_filters" hidden>
                <div class="segmented" id="phish_status_filter" role="group" aria-label="Filter by status">
                    <button type="button" class="segmented__btn is-on" data-show="" aria-pressed="true"></button>
                    <button type="button" class="segmented__btn" data-show="Published" aria-pressed="false"></button>
                    <button type="button" class="segmented__btn" data-show="Draft" aria-pressed="false"></button>
                </div>
            </div>
        </div>
        <div class="panel__body panel__body--flush listpage__body listpage__body--empty">
            <table class="data listpage__table" id="templates_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">From</th>
                        <th scope="col">Subject</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody id="templates_list"></tbody>
            </table>
            <table class="data listpage__table" id="campaigns_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col" class="num">Months</th>
                        <th scope="col" class="num">Clients Assigned</th>
                    </tr>
                </thead>
                <tbody id="campaigns_list"></tbody>
            </table>
            <p class="tiles__empty" id="phish_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading&hellip;</p>
            <div class="emptyset" id="phish_empty" hidden>
                <span class="emptyset__icon"><i class="fa-regular fa-envelope-open-text" aria-hidden="true"></i></span>
                <p class="emptyset__title" id="phish_empty_title"></p>
                <p class="emptyset__text" id="phish_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="phish_settings_modal" tabindex="-1" aria-labelledby="phish_settings_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="phish_settings_title">Phishing Settings</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pform">
                <div class="pfield">
                    <label for="phish_module_id">Training After a Failed Test</label>
                    <select class="pselect" id="phish_module_id" data-native></select>
                </div>
                <div class="pfield">
                    <label for="phish_message">Message After a Failed Test</label>
                    <textarea class="ptext" id="phish_message" rows="6" maxlength="2000"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_phish_settings_save" class="btn btn--primary" disabled>Save Settings</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="template_modal" tabindex="-1" aria-labelledby="template_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable pcompose-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="template_modal_title">New Phishing Email</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pmail">
                <div class="pmail__compose" id="template_rte">
                    <div class="pmail__bar" role="toolbar" aria-label="Formatting">
                        <button type="button" class="rte__btn" data-cmd="bold" title="Bold" aria-label="Bold"><i class="fa-solid fa-bold"></i></button>
                        <button type="button" class="rte__btn" data-cmd="italic" title="Italic" aria-label="Italic"><i class="fa-solid fa-italic"></i></button>
                        <button type="button" class="rte__btn" data-cmd="underline" title="Underline" aria-label="Underline"><i class="fa-solid fa-underline"></i></button>
                        <span class="rte__sep" aria-hidden="true"></span>
                        <button type="button" class="rte__btn" data-cmd="formatBlock" data-value="h2" title="Heading" aria-label="Heading"><i class="fa-solid fa-heading"></i></button>
                        <button type="button" class="rte__btn" data-cmd="insertUnorderedList" title="Bulleted list" aria-label="Bulleted list"><i class="fa-solid fa-list-ul"></i></button>
                        <span class="rte__sep" aria-hidden="true"></span>
                        <span class="rte__fields">
                            <button type="button" class="rte__btn" id="insert_field_btn" aria-haspopup="true" aria-expanded="false" title="Insert a recipient field"><i class="fa-solid fa-user"></i> Field</button>
                            <span class="rte__fieldmenu" id="field_menu" hidden>
                                <button type="button" class="rte__fielditem" data-token="{{FIRST_NAME}}">First name</button>
                                <button type="button" class="rte__fielditem" data-token="{{PERSON_NAME}}">Full name</button>
                                <button type="button" class="rte__fielditem" data-token="{{EMAIL}}">Email</button>
                                <button type="button" class="rte__fielditem" data-token="{{CLIENT_NAME}}">Client name</button>
                                <button type="button" class="rte__fielditem" data-token="{{FIRM_NAME}}">Your firm</button>
                            </span>
                        </span>
                        <button type="button" class="rte__btn rte__btn--wide" id="insert_link" title="Insert the phishing link" aria-label="Insert the phishing link"><i class="fa-solid fa-link"></i> Phishing Link</button>
                        <button type="button" class="rte__btn rte__code" id="template_source_toggle" title="Edit HTML source" aria-label="Edit HTML source">&lt;/&gt;</button>
                    </div>
                    <div class="rte__area pmail__area" id="template_body_rte" contenteditable="true" spellcheck="true" aria-label="Email body" data-placeholder="Write the message your staff will receive, the way the real sender would. Add the phishing link where you want them to click, and drop in a Field to greet them by name."></div>
                    <textarea class="rte__source pmail__source" id="template_body" maxlength="20000" spellcheck="false" hidden></textarea>
                </div>
                <aside class="pmail__setup">
                    <div class="pfield">
                        <label for="template_name">Template Name</label>
                        <input type="text" class="pinput" id="template_name" maxlength="150" autocomplete="off" data-1p-ignore="true" data-lpignore="true" placeholder="Parcel delivery notice">
                    </div>
                    <div class="pfield">
                        <label for="template_sender_name">From Name</label>
                        <input type="text" class="pinput" id="template_sender_name" maxlength="150" autocomplete="off" data-1p-ignore="true" data-lpignore="true" placeholder="IT Service Desk">
                    </div>
                    <div class="pfield">
                        <label for="template_sender_email">From Email</label>
                        <input type="text" class="pinput" id="template_sender_email" maxlength="200" autocomplete="off" data-1p-ignore="true" data-lpignore="true" placeholder="it-desk@service-updates.com">
                    </div>
                    <div class="pfield">
                        <label for="template_subject">Subject</label>
                        <input type="text" class="pinput" id="template_subject" maxlength="200" autocomplete="off" data-1p-ignore="true" data-lpignore="true" placeholder="Action required: reset your password">
                    </div>
                </aside>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--destructive btn--trash me-auto" id="do_template_delete" title="Delete Phishing Email" aria-label="Delete Phishing Email" hidden><i class="fa-regular fa-trash-can"></i></button>
                <button type="button" class="btn btn--secondary" id="do_template_publish" hidden>Publish</button>
                <button type="button" class="btn btn--secondary" id="do_template_preview">Preview</button>
                <button type="button" class="btn btn--secondary" id="do_template_send_test">Send Test to Me</button>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_template_save" class="btn btn--primary">Save Email</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="campaign_modal" tabindex="-1" aria-labelledby="campaign_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="campaign_modal_title">New Campaign</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pform">
                <div class="pfield">
                    <label for="campaign_name">Campaign name</label>
                    <input type="text" class="pinput" id="campaign_name" maxlength="200" autocomplete="off" data-1p-ignore="true" data-lpignore="true" placeholder="2026 quarterly phishing tests">
                </div>
                <div class="pfield">
                    <label for="campaign_description">Notes</label>
                    <textarea class="ptext" id="campaign_description" maxlength="1000" placeholder="Who this runs against and what you want to learn"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_campaign_create" class="btn btn--primary">Create Campaign</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var MEMORY = page_memory('phishing');
    var templates = [];
    var campaigns = [];
    var view = 'campaigns';
    var editing = 0;
    var editing_status = 'Draft';

    function buildTemplates() {

        var html = '';

        for (var i = 0; i < templates.length; i++) {

            var t = templates[i];
            var from = t.sender_name === '' ? t.sender_email : t.sender_name + ' <' + t.sender_email + '>';
            var published = t.template_status === 'Published';
            html += '<tr class="rowlink" data-template="' + t.id + '" data-status="' + esc(t.template_status) + '">'
                + '<td><span class="listpage__name">' + esc(t.template_name) + '</span>'
                + '</td>'
                + '<td>' + esc(from) + '</td>'
                + '<td>' + esc(t.email_subject) + '</td>'
                + '<td><span class="status ' + (published ? 'status--ok' : 'status--info') + '">' + (published ? 'Published' : 'Draft') + '</span></td>'
                + '</tr>';
        }

        $('#templates_list').html(html);
    }

    function buildCampaigns() {

        var html = '';

        for (var i = 0; i < campaigns.length; i++) {
            var c = campaigns[i];
            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="/training/campaign/id/' + c.id + '">' + esc(c.campaign_name) + '</a>'
                + (c.campaign_description === '' ? '' : '<span class="listpage__sub">' + esc(c.campaign_description) + '</span>') + '</td>'
                + '<td class="num">' + c.months + '</td>'
                + '<td class="num">' + c.clients_assigned + '</td>'
                + '</tr>';
        }

        $('#campaigns_list').html(html);
    }

    function render() {

        var term = $('#phish_search').val().trim().toLowerCase();
        var shown = 0;

        if (view === 'templates') {
            var status = $('#phish_status_filter .is-on').attr('data-show');
            var published = $('#templates_list tr[data-status="Published"]').length;
            $('#phish_status_filter [data-show=""]').text('All ' + templates.length);
            $('#phish_status_filter [data-show="Published"]').text('Published ' + published);
            $('#phish_status_filter [data-show="Draft"]').text('Draft ' + (templates.length - published));
            $('#templates_list tr').each(function () {
                var text = $(this).text().toLowerCase();
                var match = (term === '' || text.indexOf(term) !== -1)
                    && (status === '' || $(this).attr('data-status') === status);
                $(this).prop('hidden', !match);
                if (match) {
                    shown++;
                }
            });
        } else {
            $('#campaigns_list tr').each(function () {
                var text = $(this).text().toLowerCase();
                var match = term === '' || text.indexOf(term) !== -1;
                $(this).prop('hidden', !match);
                if (match) {
                    shown++;
                }
            });
        }

        var total = view === 'templates' ? templates.length : campaigns.length;
        $('#templates_table').prop('hidden', view !== 'templates' || shown === 0);
        $('#campaigns_table').prop('hidden', view !== 'campaigns' || shown === 0);
        $('#phish_loading').prop('hidden', true);
        $('#phish_empty').prop('hidden', shown > 0);
        if (view === 'templates') {
            $('#phish_empty_title').text(total === 0 ? 'No Phishing Emails' : 'No Matches');
            $('#phish_empty_text').text(total === 0 ? 'Phishing emails you write appear here.' : 'No phishing emails match your search.');
        } else {
            $('#phish_empty_title').text(total === 0 ? 'No Campaigns' : 'No Matches');
            $('#phish_empty_text').text(total === 0 ? 'Campaigns you build appear here.' : 'No campaigns match your search.');
        }
    }

    function show_view(name) {
        view = name;
        $('#phish_view .segmented__btn').each(function () {
            var on = $(this).attr('data-view') === view;
            $(this).toggleClass('is-on', on).attr('aria-pressed', String(on));
        });
        $('#phish_search').attr('placeholder', view === 'templates' ? 'Search phishing emails' : 'Search campaigns');
        $('#phish_filters').prop('hidden', view !== 'templates');
        $('#open_add').attr({
            'aria-label': view === 'templates' ? 'New Phishing Email' : 'New Campaign',
            'title': view === 'templates' ? 'New Phishing Email' : 'New Campaign'
        });
    }

    $('#phish_view').on('click', '.segmented__btn', function () {
        show_view($(this).attr('data-view'));
        $('#phish_search').val('');
        show_status('');
        MEMORY.set('view', view);
        MEMORY.set('search', '');
        MEMORY.set('status', '');
        MEMORY.set('scroll', 0);
        render();
        MEMORY.scroll('.listpage__body');
    });

    function show_status(status) {
        $('#phish_status_filter .segmented__btn').each(function () {
            var on = $(this).attr('data-show') === status;
            $(this).toggleClass('is-on', on).attr('aria-pressed', String(on));
        });
    }

    $('#phish_status_filter').on('click', '.segmented__btn', function () {
        show_status($(this).attr('data-show'));
        MEMORY.set('status', $(this).attr('data-show'));
        render();
    });

    show_status(MEMORY.get('status', ''));

    $('#phish_search').val(MEMORY.get('search', '')).on('input', function () {
        MEMORY.set('search', $(this).val());
        render();
    });

    function set_publish_button(status) {
        var published = status === 'Published';
        $('#do_template_publish').prop('hidden', editing === 0).text(published ? 'Unpublish' : 'Publish').attr('data-next', published ? 'Draft' : 'Published');
    }

    function openTemplate(data) {
        editing = data ? data.id : 0;
        editing_status = data ? data.template_status : 'Draft';
        $('#template_modal_title').text(data ? 'Edit Phishing Email' : 'New Phishing Email');
        $('#do_template_save').text(data ? 'Save Email' : 'Create Email');
        $('#do_template_delete').prop('hidden', !data);
        set_publish_button(editing_status);
        $('#template_name').val(data ? data.template_name : '').removeClass('is-invalid');
        $('#template_sender_name').val(data ? data.sender_name : '');
        $('#template_sender_email').val(data ? data.sender_email : '').removeClass('is-invalid');
        $('#template_subject').val(data ? data.email_subject : '').removeClass('is-invalid');
        rte_set(data ? data.email_body : '');
        new bootstrap.Modal('#template_modal').show();
    }

    $('#open_add').click(function () {
        if (view === 'templates') {
            openTemplate(null);
        } else {
            modal('campaign_modal').show();
        }
    });

    $('#campaign_modal').on('shown.bs.modal', function () {
        $('#campaign_description').val('');
        $('#campaign_name').val('').removeClass('is-invalid').focus();
    });

    $('#do_campaign_create').click(function () {

        var name = $('#campaign_name').val().trim();

        $('#campaign_name').removeClass('is-invalid');

        if (name === '') {
            $('#campaign_name').addClass('is-invalid').focus();
            toastr.error('Enter a name.');
            return;
        }

        set_loading('#do_campaign_create', true);

        ApiDataSvc.apiCall('post', 'training_phish_campaigns_create', {
            campaign_name: name,
            campaign_description: $('#campaign_description').val().trim()
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                window.location.href = '/training/campaign/id/' + obj.campaign_id;
            } else {
                set_loading('#do_campaign_create', false);
                toastr.error(obj.message);
            }
        });
    });

    $('#templates_list').on('click', '.rowlink', function () {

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

    var rte_area = document.getElementById('template_body_rte');
    var rte_source = false;

    function rte_sync() {
        if (!rte_source) {
            $('#template_body').val(rte_area.innerHTML);
        }
    }

    function rte_set(html) {
        rte_source = false;
        $('#template_rte').removeClass('rte--source');
        $('#template_source_toggle').removeClass('is-active');
        rte_area.innerHTML = html || '';
        $('#template_body').val(html || '').removeClass('is-invalid');
        $(rte_area).toggleClass('rte__area--empty', (html || '') === '');
        $('#template_rte').removeClass('pmail__compose--invalid');
    }

    function rte_exec(command, value) {
        rte_area.focus();
        if (command === 'formatBlock' && value && value.charAt(0) !== '<') {
            value = '<' + value + '>';
        }
        document.execCommand(command, false, value || null);
        rte_sync();
        $(rte_area).removeClass('rte__area--empty');
    }

    $(rte_area).on('input blur', function () {
        rte_sync();
        $(this).toggleClass('rte__area--empty', this.innerHTML === '' || this.innerHTML === '<br>');

        if (this.innerHTML !== '' && this.innerHTML !== '<br>') {
            $('#template_rte').removeClass('pmail__compose--invalid');
        }
    });

    $('#template_rte .rte__btn[data-cmd]').on('mousedown', function (e) {
        e.preventDefault();
        rte_exec($(this).data('cmd'), $(this).data('value'));
    });

    function selected_anchor() {
        var sel = window.getSelection ? window.getSelection() : null;
        var node = sel && sel.rangeCount ? sel.anchorNode : null;
        while (node && node !== rte_area) {
            if (node.nodeType === 1 && node.nodeName === 'A') {
                return node;
            }
            node = node.parentNode;
        }
        return null;
    }

    $('#insert_link').on('mousedown', function (e) {
        e.preventDefault();
        if (rte_source) {
            var box = $('#template_body')[0];
            var at = box.selectionStart;
            box.value = box.value.slice(0, at) + '%%PHISH_LINK%%' + box.value.slice(box.selectionEnd);
            box.focus();
            box.selectionStart = box.selectionEnd = at + 14;
            return;
        }
        rte_area.focus();
        var anchor = selected_anchor();
        if (anchor) {
            anchor.setAttribute('href', '%%PHISH_LINK%%');
            rte_sync();
            toastr.success('That link is now the phishing link.');
            return;
        }
        var text = (window.getSelection && String(window.getSelection())) || '';
        rte_exec('insertHTML', '<a href="%%PHISH_LINK%%">' + esc(text === '' ? 'Click here' : text) + '</a>&nbsp;');
    });

    $('#insert_field_btn').on('mousedown', function (e) {
        e.preventDefault();
        var open = $('#field_menu').prop('hidden');
        $('#field_menu').prop('hidden', !open);
        $(this).attr('aria-expanded', open ? 'true' : 'false');
    });

    $('.rte__fielditem').on('mousedown', function (e) {
        e.preventDefault();
        var token = $(this).data('token');
        $('#field_menu').prop('hidden', true);
        $('#insert_field_btn').attr('aria-expanded', 'false');

        if (rte_source) {
            var box = $('#template_body')[0];
            var at = box.selectionStart;
            box.value = box.value.slice(0, at) + token + box.value.slice(box.selectionEnd);
            box.focus();
            box.selectionStart = box.selectionEnd = at + token.length;
            return;
        }

        rte_area.focus();
        rte_exec('insertText', token);
    });

    $(document).on('mousedown', function (e) {
        if (!$(e.target).closest('.rte__fields').length) {
            $('#field_menu').prop('hidden', true);
            $('#insert_field_btn').attr('aria-expanded', 'false');
        }
    });

    $('#template_source_toggle').click(function () {
        rte_source = !rte_source;
        $('#template_rte').toggleClass('rte--source', rte_source);
        $(this).toggleClass('is-active', rte_source);
        if (rte_source) {
            $('#template_body').val(rte_area.innerHTML).prop('hidden', false).focus();
            $(rte_area).prop('hidden', true);
        } else {
            rte_area.innerHTML = $('#template_body').val();
            $(rte_area).prop('hidden', false);
            $('#template_body').prop('hidden', true);
            $(rte_area).toggleClass('rte__area--empty', rte_area.innerHTML === '');
        }
    });

    $('#template_modal').on('shown.bs.modal', function () {
        $('#template_name').focus();
    });

    function preview_fill(text) {
        var sample = {
            FIRST_NAME: 'Jordan',
            PERSON_NAME: 'Jordan Blake',
            EMAIL: 'jordan.blake@example.com',
            CLIENT_NAME: 'Northwind Trading',
            FIRM_NAME: 'your firm'
        };
        return text.replace(/\{\{([A-Z_]+)\}\}/g, function (m, key) {
            return sample.hasOwnProperty(key) ? sample[key] : m;
        });
    }

    $('#do_template_preview').click(function () {

        rte_sync();

        var senderName = $('#template_sender_name').val().trim();
        var senderEmail = $('#template_sender_email').val().trim();
        var subject = $('#template_subject').val().trim();
        var body = preview_fill($('#template_body').val());

        var taught = '<h2 style="margin:0 0 10px;font-size:22px;">You failed a phishing test</h2><p>That email was a test, and you clicked the link. No account was affected. A real one could have given a criminal access to your account.</p>';
        var lureNote = 'In a real campaign this link is tracked and leads here.';

        var doc = '<!doctype html><html><head><meta charset="utf-8"><title>Phishing email preview</title>'
            + '<style>'
            + 'body{margin:0;background:#f1f3f5;font-family:Arial,Helvetica,sans-serif;color:#1f2933;}'
            + '.pv-note{background:#1f2933;color:#fff;font-size:13px;padding:8px 16px;text-align:center;}'
            + '.pv-head{background:#fff;border-bottom:1px solid #e3e3e3;padding:16px 24px;}'
            + '.pv-from{font-weight:bold;font-size:15px;}'
            + '.pv-addr{color:#667;font-size:13px;}'
            + '.pv-subj{font-size:19px;font-weight:bold;margin-top:10px;}'
            + '.pv-body{padding:24px;}'
            + '.pv-taught{display:none;max-width:620px;margin:48px auto;background:#fff;border:1px solid #e3e3e3;border-radius:12px;padding:32px;line-height:1.55;}'
            + '.pv-banner{display:inline-block;background:#fde68a;color:#7a5900;font-weight:bold;font-size:13px;padding:4px 12px;border-radius:999px;margin-bottom:16px;}'
            + '.pv-hint{color:#889;font-size:12px;margin-top:20px;}'
            + '</style></head><body>'
            + '<div class="pv-note">Preview with sample data &mdash; nothing was sent.</div>'
            + '<div id="pvmail">'
            + '<div class="pv-head"><div class="pv-from">' + esc(senderName === '' ? 'Sender name' : senderName) + '</div>'
            + '<div class="pv-addr">' + esc(senderEmail === '' ? 'sender@example.com' : senderEmail) + '</div>'
            + '<div class="pv-subj">' + esc(subject === '' ? 'No subject' : subject) + '</div></div>'
            + '<div class="pv-body">' + body + '</div></div>'
            + '<div id="pvtaught" class="pv-taught"><span class="pv-banner">Simulated phishing test</span>'
            + taught + '<div class="pv-hint">' + esc(lureNote) + '</div></div>'
            + '<script>var ls=document.querySelectorAll("#pvmail a");for(var i=0;i<ls.length;i++){ls[i].addEventListener("click",function(e){e.preventDefault();document.getElementById("pvmail").style.display="none";document.getElementById("pvtaught").style.display="block";window.scrollTo(0,0);});}<\/script>'
            + '</body></html>';

        var win = window.open('', '_blank');

        if (!win) {
            toastr.error('Allow pop-ups to preview the email.');
            return;
        }

        win.document.open();
        win.document.write(doc);
        win.document.close();
    });

    $('#do_template_send_test').click(function () {

        rte_sync();

        var subject = $('#template_subject').val().trim();
        var body = $('#template_body').val().trim();
        var bodyText = $('<div>').html(body).text().trim();

        if (subject === '' || (bodyText === '' && body.indexOf('<img') === -1)) {
            toastr.error('Add a subject and a body before sending a test.');
            return;
        }

        set_loading('#do_template_send_test', true);

        ApiDataSvc.apiCall('post', 'training_phish_send_test', {
            email_subject: subject,
            email_body: body,
            sender_name: $('#template_sender_name').val().trim(),
            sender_email: $('#template_sender_email').val().trim()
        }, function (data) {

            var obj = JSON.parse(data);
            set_loading('#do_template_send_test', false);

            if (obj.success) {
                toastr.success(obj.message);
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#do_template_save').click(function () {

        rte_sync();

        var name = $('#template_name').val().trim();
        var email = $('#template_sender_email').val().trim();
        var subject = $('#template_subject').val().trim();
        var body = $('#template_body').val().trim();
        var bodyText = $('<div>').html(body).text().trim();

        $('#template_name, #template_sender_email, #template_subject, #template_body').removeClass('is-invalid');

        if (name === '') {
            $('#template_name').addClass('is-invalid').focus();
            toastr.error('Enter a name.');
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

        if (bodyText === '' && body.indexOf('<img') === -1) {
            $('#template_rte').addClass('pmail__compose--invalid');
            $('#template_body_rte').focus();
            toastr.error('Write the email body.');
            return;
        }

        $('#template_rte').removeClass('pmail__compose--invalid');

        set_loading('#do_template_save', true);

        ApiDataSvc.apiCall('post', 'training_phish_template_save', {
            template_id: editing,
            template_name: name,
            sender_name: $('#template_sender_name').val().trim(),
            sender_email: email,
            email_subject: subject,
            email_body: body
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

    $('#do_template_publish').click(function () {

        var next = $(this).attr('data-next');

        set_loading('#do_template_publish', true);

        ApiDataSvc.apiCall('post', 'training_phish_template_publish', {
            template_id: editing,
            status: next
        }, function (data) {

            var obj = JSON.parse(data);
            set_loading('#do_template_publish', false);

            if (obj.success) {
                editing_status = obj.template_status;
                set_publish_button(editing_status);
                toastr.success(obj.message);
                loadTemplates();
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#do_phish_settings_open').click(function () {

        set_loading('#do_phish_settings_open', true);

        ApiDataSvc.apiCall('post', 'training_phish_settings_load', {}, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_phish_settings_open', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            var html = obj.module_id === 0 ? '<option value="0">Choose a training</option>' : '';

            for (var i = 0; i < obj.modules.length; i++) {
                html += '<option value="' + obj.modules[i].id + '">' + esc(obj.modules[i].title) + '</option>';
            }

            $('#phish_module_id').html(html).val(String(obj.module_id)).removeClass('is-invalid');
            $('#phish_message').val(obj.message_text).removeClass('is-invalid');
            $('#do_phish_settings_save').prop('disabled', true);
            modal('phish_settings_modal').show();
        });
    });

    $('#phish_module_id, #phish_message').on('input change', function () {
        $(this).removeClass('is-invalid');
        $('#do_phish_settings_save').prop('disabled', false);
    });

    $('#do_phish_settings_save').click(function () {

        var message = $('#phish_message').val().trim();

        if (Number($('#phish_module_id').val()) === 0) {
            $('#phish_module_id').addClass('is-invalid').focus();
            toastr.error('Choose the training.');
            return;
        }

        if (message === '') {
            $('#phish_message').addClass('is-invalid').focus();
            toastr.error('Enter the message.');
            return;
        }

        set_loading('#do_phish_settings_save', true);

        ApiDataSvc.apiCall('post', 'training_phish_settings_save', {
            module_id: $('#phish_module_id').val(),
            message_text: message
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_phish_settings_save', false);

            if (obj.success) {
                modal('phish_settings_modal').hide();
                toastr.success(obj.message);
            } else {
                toastr.error(obj.message);
            }
        });
    });

    function loaded(name) {
        if (name === view) {
            render();
            MEMORY.scroll('.listpage__body');
        }
    }

    function loadTemplates() {
        ApiDataSvc.apiCall('post', 'training_phish_templates_list', {}, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                templates = obj.templates;
                buildTemplates();
                loaded('templates');
            } else {
                toastr.error(obj.message);
            }
        });
    }

    function loadCampaigns() {
        ApiDataSvc.apiCall('post', 'training_phish_campaigns_list', {}, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                campaigns = obj.campaigns;
                buildCampaigns();
                loaded('campaigns');
            } else {
                toastr.error(obj.message);
            }
        });
    }

    show_view(MEMORY.get('view', 'campaigns'));
    loadCampaigns();
    loadTemplates();

});
</script>
