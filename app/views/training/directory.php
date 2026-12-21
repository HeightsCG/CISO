<div class="page page--list directory">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Directory Sync</h1>
        </div>
        <?php if ($this->can_manage) { ?>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" id="do_conn_add" aria-label="Add Connection" title="Add Connection"><i class="fa-regular fa-plus"></i></button>
        </div>
        <?php } ?>
    </header>

    <div class="panel directory__panel">
        <div class="panel__head">
            <h2 class="panel__title">Connections</h2>
        </div>
        <div class="panel__body panel__body--flush directory__scroll directory__scroll--connections">
            <table class="data listpage__table" id="conn_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Client</th>
                        <th scope="col">Status</th>
                        <th scope="col">Last Sync</th>
                        <th scope="col" class="num">Learners</th>
                        <?php if ($this->can_manage) { ?>
                        <th scope="col" class="directory__actions-head"><span class="visually-hidden">Actions</span></th>
                        <?php } ?>
                    </tr>
                </thead>
                <tbody id="conn_list"></tbody>
            </table>
            <p class="tiles__empty" id="conn_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading connections&hellip;</p>
        </div>
    </div>

    <div class="panel directory__panel" id="held_panel" hidden>
        <div class="panel__head">
            <h2 class="panel__title">Removals Waiting for Approval</h2>
        </div>
        <div class="panel__body panel__body--flush directory__scroll directory__scroll--held">
            <table class="data listpage__table">
                <thead>
                    <tr>
                        <th scope="col">Learner</th>
                        <th scope="col">Client</th>
                        <th scope="col">Reason</th>
                        <?php if ($this->can_manage) { ?>
                        <th scope="col" class="directory__actions-head"><span class="visually-hidden">Decision</span></th>
                        <?php } ?>
                    </tr>
                </thead>
                <tbody id="held_list"></tbody>
            </table>
        </div>
    </div>

    <div class="panel directory__panel directory__panel--grow">
        <div class="panel__head">
            <h2 class="panel__title">Recent Changes</h2>
        </div>
        <div class="panel__body panel__body--flush directory__scroll">
            <table class="data listpage__table" id="change_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Learner</th>
                        <th scope="col">Change</th>
                        <th scope="col">Details</th>
                        <th scope="col">When</th>
                    </tr>
                </thead>
                <tbody id="change_list"></tbody>
            </table>
            <p class="tiles__empty" id="change_empty" hidden>No directory changes yet.</p>
        </div>
    </div>
</div>

<?php if ($this->can_manage) { ?>
<div class="modal fade" data-bs-backdrop="static" id="add_modal" tabindex="-1" aria-labelledby="add_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="add_modal_title">Add Connection</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if (!$this->crypto_ready) { ?>
                <p class="panel__note">Directory connections need the training encryption key in app.ini.</p>
                <?php } ?>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="add_client">Client</label>
                            <select class="form-control" data-style="form-control" id="add_client" data-live-search="true">
                                <?php foreach ($this->clients as $client) { ?>
                                <option value="<?php echo (int) $client['id']; ?>"><?php echo htmlspecialchars($client['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="add_provider">Directory</label>
                            <select class="form-control" data-style="form-control" id="add_provider">
                                <option value="Microsoft"<?php echo $this->ms_ready ? '' : ' disabled'; ?>>Microsoft 365<?php echo $this->ms_ready ? '' : ' (Not Configured)'; ?></option>
                                <option value="Google"<?php echo $this->google_ready ? '' : ' disabled'; ?>>Google Workspace<?php echo $this->google_ready ? '' : ' (Not Configured)'; ?></option>
                            </select>
                            <?php if (!$this->ms_ready) { ?>
                            <p class="panel__note">Microsoft is not configured.</p>
                            <?php } ?>
                            <?php if (!$this->google_ready) { ?>
                            <p class="panel__note">Google is not configured.</p>
                            <?php } ?>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="add_tenant" id="add_tenant_label">Tenant ID or Domain</label>
                            <input type="text" class="form-control" id="add_tenant" maxlength="253" autocomplete="off" spellcheck="false" placeholder="contoso.onmicrosoft.com">
                        </div>
                    </div>
                    <div class="col-md-6" id="add_admin_wrap" hidden>
                        <div class="form-group">
                            <label for="add_admin_email">Client Admin Email</label>
                            <input type="email" class="form-control" id="add_admin_email" maxlength="255" autocomplete="off" spellcheck="false">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="add_program">New Learners Join</label>
                            <select class="form-control" data-style="form-control" id="add_program">
                                <option value="0">No Program</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_conn_create" class="btn btn--primary"<?php echo ($this->crypto_ready && ($this->ms_ready || $this->google_ready)) ? '' : ' disabled'; ?>>Add Connection</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="conn_modal" tabindex="-1" aria-labelledby="conn_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="conn_modal_title">Connection Settings</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <fieldset class="directory__section" id="cm_ms_approval" hidden>
                    <legend class="panel__title">Client Approval</legend>
                    <div class="row">
                        <div class="col-md-12">
                            <div class="form-group">
                                <label for="cm_consent_url">Admin Consent Link</label>
                                <div class="directory__copy">
                                    <input type="text" class="form-control" id="cm_consent_url" readonly>
                                    <button type="button" class="btn btn--secondary" id="do_copy_consent">Copy Link</button>
                                </div>
                                <p class="panel__note" id="cm_ms_permissions"></p>
                            </div>
                        </div>
                    </div>
                </fieldset>
                <fieldset class="directory__section" id="cm_google_approval" hidden>
                    <legend class="panel__title">Client Approval</legend>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="cm_google_client">Client ID</label>
                                <div class="directory__copy">
                                    <input type="text" class="form-control" id="cm_google_client" readonly>
                                    <button type="button" class="btn btn--secondary" id="do_copy_client">Copy</button>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="cm_google_scopes">OAuth Scopes</label>
                                <div class="directory__copy">
                                    <input type="text" class="form-control" id="cm_google_scopes" readonly>
                                    <button type="button" class="btn btn--secondary" id="do_copy_scopes">Copy</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="panel__note">The client super admin adds these under Security, Access and Data Control, API Controls, Manage Domain Wide Delegation.</p>
                </fieldset>
                <fieldset class="directory__section">
                    <legend class="panel__title">Connection</legend>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="cm_tenant" id="cm_tenant_label">Tenant ID or Domain</label>
                                <input type="text" class="form-control" id="cm_tenant" maxlength="253" autocomplete="off" spellcheck="false">
                            </div>
                        </div>
                        <div class="col-md-6" id="cm_admin_wrap" hidden>
                            <div class="form-group">
                                <label for="cm_admin_email">Client Admin Email</label>
                                <input type="email" class="form-control" id="cm_admin_email" maxlength="255" autocomplete="off" spellcheck="false" placeholder="Saved. Enter a new one to change it.">
                            </div>
                        </div>
                    </div>
                </fieldset>
                <fieldset class="directory__section">
                    <legend class="panel__title">Who Is Included</legend>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="cm_mode">Include</label>
                                <select class="form-control" data-style="form-control" id="cm_mode">
                                    <option value="Everyone">Everyone</option>
                                    <option value="Groups">Selected Groups</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-8" id="cm_groups_wrap" hidden>
                            <div class="form-group">
                                <label for="cm_groups">Groups</label>
                                <div class="directory__copy">
                                    <select class="form-control" data-style="form-control" id="cm_groups" multiple data-live-search="true" data-selected-text-format="count > 2" title="Choose Groups"></select>
                                    <button type="button" class="btn btn--secondary" id="do_load_groups">Load Groups</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <div class="form-group">
                                <label for="cm_program">New Learners Join</label>
                                <select class="form-control" data-style="form-control" id="cm_program">
                                    <option value="0">No Program</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </fieldset>
                <fieldset class="directory__section">
                    <legend class="panel__title">Exclusions</legend>
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="cm_exclude_service">
                        <label class="form-check-label" for="cm_exclude_service">Exclude Service Accounts and Shared Mailboxes</label>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <div class="form-group">
                                <label for="cm_exclusions">Excluded Directory IDs and Email Patterns</label>
                                <textarea class="form-control" id="cm_exclusions" rows="4" spellcheck="false" aria-describedby="cm_exclusions_hint"></textarea>
                                <p class="panel__note" id="cm_exclusions_hint">One per line, for example a user ID, frontdesk@example.com or *@contractor.example.com. Disabled and guest accounts are always left out.</p>
                            </div>
                        </div>
                    </div>
                </fieldset>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--destructive me-auto" id="do_disconnect">Disconnect</button>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_conn_save" class="btn btn--primary">Save Settings</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="dir_confirm_modal" tabindex="-1" aria-labelledby="dir_confirm_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="dir_confirm_title">Disconnect Directory?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="dir_confirm_text"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--destructive" id="do_disconnect_confirm">Disconnect</button>
            </div>
        </div>
    </div>
</div>
<?php } ?>

<script>
$(document).ready(function () {

    var data = {
        connections: [],
        held: [],
        changes: [],
        can_manage: false,
        google_client_id: '',
        google_scopes: [],
        ms_permissions: []
    };
    var current = null;

    function find_connection(id) {
        for (var i = 0; i < data.connections.length; i++) {
            if (data.connections[i].id === id) {
                return data.connections[i];
            }
        }
        return null;
    }

    function status_dot(status) {
        var map = {
            'Connected': 'status--ok',
            'Pending Approval': 'status--moderate',
            'Error': 'status--critical',
            'Disconnected': 'status--info'
        };
        return '<span class="listpage__status"><span class="status ' + (map[status] || 'status--info') + '"></span>' + esc(status) + '</span>';
    }

    function change_dot(status) {
        var map = {
            'Applied': 'status--ok',
            'Approved': 'status--ok',
            'Held': 'status--moderate',
            'Rejected': 'status--info',
            'Failed': 'status--critical'
        };
        return '<span class="status ' + (map[status] || 'status--info') + '"></span>';
    }

    function provider_label(provider) {
        return provider === 'Microsoft' ? 'Microsoft 365' : 'Google Workspace';
    }

    function render_connections() {

        var html = '';

        for (var i = 0; i < data.connections.length; i++) {

            var c = data.connections[i];
            var live = c.status !== 'Disconnected';
            var sub = provider_label(c.provider) + ', ' + c.tenant_ref;

            html += '<tr>'
                + '<td><span class="listpage__name">' + esc(c.client_name) + '</span><span class="listpage__sub">' + esc(sub) + '</span></td>'
                + '<td>' + status_dot(c.status)
                + (c.not_ready ? '<span class="listpage__sub directory__error">' + esc(c.not_ready) + '</span>' : '')
                + (c.last_error ? '<span class="listpage__sub directory__error">' + esc(c.last_error) + '</span>' : '') + '</td>'
                + '<td>' + (c.last_sync_at ? esc(c.last_sync_label) + '<span class="listpage__sub">' + esc(c.last_sync_status) + '</span>' : '') + '</td>'
                + '<td class="num">' + parseInt(c.learner_count, 10) + '</td>';

            if (data.can_manage) {
                html += '<td class="directory__actions">';
                if (live) {
                    html += '<button type="button" class="btn btn--secondary btn--sm do_sync" data-id="' + c.id + '">Sync Now</button>'
                        + '<button type="button" class="btn btn--secondary btn--sm do_check" data-id="' + c.id + '">Check Connection</button>'
                        + '<button type="button" class="btn btn--secondary btn--sm do_settings" data-id="' + c.id + '">Settings</button>';
                }
                html += '</td>';
            }

            html += '</tr>';
        }

        $('#conn_list').html(html);
        $('#conn_table').prop('hidden', data.connections.length === 0);
        $('#conn_empty').prop('hidden', data.connections.length > 0).text('No directory connections yet.');
    }

    function render_held() {

        var html = '';

        for (var i = 0; i < data.held.length; i++) {

            var h = data.held[i];
            var c = find_connection(h.connection_id);

            html += '<tr>'
                + '<td><span class="listpage__name">' + esc(h.name) + '</span><span class="listpage__sub">' + esc(h.email) + '</span></td>'
                + '<td>' + esc(c ? c.client_name : '') + '</td>'
                + '<td>' + esc(h.reason) + '<span class="listpage__sub">' + esc(h.date_label) + '</span></td>';

            if (data.can_manage) {
                html += '<td class="directory__actions">'
                    + '<button type="button" class="btn btn--secondary btn--sm do_decide" data-id="' + h.id + '" data-decision="Approve">Approve</button>'
                    + '<button type="button" class="btn btn--secondary btn--sm do_decide" data-id="' + h.id + '" data-decision="Reject">Reject</button>'
                    + '</td>';
            }

            html += '</tr>';
        }

        $('#held_list').html(html);
        $('#held_panel').prop('hidden', data.held.length === 0);
    }

    function render_changes() {

        var html = '';

        for (var i = 0; i < data.changes.length; i++) {

            var ch = data.changes[i];
            var who = ch.name ? esc(ch.name) : esc(ch.client_name);
            var name = ch.learner_id > 0
                ? '<a class="listpage__name directory__learner" href="/training/learner/id/' + ch.learner_id + '">' + who + '</a>'
                : '<span class="listpage__name">' + who + '</span>';

            html += '<tr>'
                + '<td>' + name + '<span class="listpage__sub">' + esc(ch.client_name) + '</span></td>'
                + '<td><span class="listpage__status">' + change_dot(ch.status) + esc(ch.type) + ', ' + esc(ch.status) + '</span>'
                + (ch.decided_by ? '<span class="listpage__sub">' + esc(ch.decided_by) + '</span>' : '') + '</td>'
                + '<td>' + esc(ch.summary) + '</td>'
                + '<td class="directory__when">' + esc(ch.date_label) + '</td>'
                + '</tr>';
        }

        $('#change_list').html(html);
        $('#change_table').prop('hidden', data.changes.length === 0);
        $('#change_empty').prop('hidden', data.changes.length > 0);
    }

    function load() {

        ApiDataSvc.apiCall('post', 'training_directory_list', {}, function (raw) {

            var obj = JSON.parse(raw);

            if (!obj.success) {
                toastr.error(obj.message);
                $('#conn_empty').text(obj.message);
                return;
            }

            data = obj;
            render_connections();
            render_held();
            render_changes();
        });
    }

    function fill_programs(select, client_id, selected, done) {

        ApiDataSvc.apiCall('post', 'training_directory_programs', {
            client_id: client_id
        }, function (raw) {

            var obj = JSON.parse(raw);
            var html = '<option value="0">No Program</option>';

            if (obj.success) {
                for (var i = 0; i < obj.programs.length; i++) {
                    var p = obj.programs[i];
                    html += '<option value="' + parseInt(p.id, 10) + '"' + (p.id === selected ? ' selected' : '') + '>' + esc(p.title) + ' (' + esc(p.status) + ')</option>';
                }
            }

            $(select).html(html);

            if ($.fn.selectpicker) {
                $(select).selectpicker('refresh');
            }

            if (done) {
                done();
            }
        });
    }

    function provider_fields(prefix, provider) {
        var google = provider === 'Google';
        $('#' + prefix + '_admin_wrap').prop('hidden', !google);
        $('#' + prefix + '_tenant_label').text(google ? 'Workspace Domain' : 'Tenant ID or Domain');
        $('#' + prefix + '_tenant').attr('placeholder', google ? 'example.com' : 'contoso.onmicrosoft.com');
    }

    function fill_groups(groups, chosen) {

        var ids = {};
        var html = '';

        for (var i = 0; i < chosen.length; i++) {
            ids[chosen[i].id] = true;
        }

        var seen = {};

        for (var j = 0; j < groups.length; j++) {
            seen[groups[j].id] = true;
            html += '<option value="' + esc(groups[j].id) + '"' + (ids[groups[j].id] ? ' selected' : '') + '>' + esc(groups[j].name) + '</option>';
        }

        for (var k = 0; k < chosen.length; k++) {
            if (!seen[chosen[k].id]) {
                html += '<option value="' + esc(chosen[k].id) + '" selected>' + esc(chosen[k].name) + '</option>';
            }
        }

        $('#cm_groups').html(html);

        if ($.fn.selectpicker) {
            $('#cm_groups').selectpicker('refresh');
        }
    }

    function copy_value(input) {
        var value = $(input).val();
        if (navigator.clipboard) {
            navigator.clipboard.writeText(value).then(function () {
                toastr.success('Copied.');
            });
        } else {
            $(input).trigger('select');
        }
    }

    function call(button, action, params, after) {

        set_loading(button, true);

        ApiDataSvc.apiCall('post', action, params, function (raw) {

            var obj = JSON.parse(raw);

            set_loading(button, false);

            if (!obj.success) {
                toastr.error(obj.message);
                load();
                return;
            }

            if (obj.message) {
                toastr.success(obj.message);
            }

            if (after) {
                after(obj);
            }

            load();
        });
    }

    function open_settings(id) {

        current = find_connection(id);

        if (!current) {
            return;
        }

        var ms = current.provider === 'Microsoft';

        $('#conn_modal_title').text(current.client_name + ', ' + provider_label(current.provider));
        $('#cm_ms_approval').prop('hidden', !ms || !current.consent_url);
        $('#cm_consent_url').val(current.consent_url || '');
        $('#cm_ms_permissions').text('The client administrator opens this link and approves read access: ' + data.ms_permissions.join(', ') + ' (application). Then choose Check Connection.');
        $('#cm_google_approval').prop('hidden', ms || !data.google_client_id);
        $('#cm_google_client').val(data.google_client_id);
        $('#cm_google_scopes').val(data.google_scopes.join(','));
        provider_fields('cm', current.provider);
        $('#cm_tenant').val(current.tenant_ref).removeClass('is-invalid');
        $('#cm_admin_email').val('').removeClass('is-invalid').attr('placeholder', current.has_admin_email ? 'Saved. Enter a new one to change it.' : '');
        $('#cm_mode').val(current.include_mode);
        $('#cm_groups_wrap').prop('hidden', current.include_mode !== 'Groups');
        fill_groups([], current.groups);
        $('#cm_exclude_service').prop('checked', current.exclude_service);
        $('#cm_exclusions').val(current.exclusions || '');

        if ($.fn.selectpicker) {
            $('#cm_mode').selectpicker('refresh');
        }

        fill_programs('#cm_program', current.client_id, current.program_id, function () {
            modal('conn_modal').show();
        });
    }

    $('#conn_list').on('click', '.do_sync', function () {
        call(this, 'training_directory_sync', {
            connection_id: $(this).data('id')
        });
    });

    $('#conn_list').on('click', '.do_check', function () {
        call(this, 'training_directory_check', {
            connection_id: $(this).data('id')
        });
    });

    $('#conn_list').on('click', '.do_settings', function () {
        open_settings(parseInt($(this).data('id'), 10));
    });

    $('#held_list').on('click', '.do_decide', function () {
        call(this, 'training_directory_decide', {
            change_id: $(this).data('id'),
            decision: $(this).data('decision')
        });
    });

    $('#do_conn_add').click(function () {
        var first = $('#add_provider option:not(:disabled)').first().val() || 'Microsoft';
        $('#add_provider').val(first);
        $('#add_tenant, #add_admin_email').val('').removeClass('is-invalid');
        provider_fields('add', first);
        if ($.fn.selectpicker) {
            $('#add_provider').selectpicker('refresh');
        }
        fill_programs('#add_program', parseInt($('#add_client').val(), 10) || 0, 0, function () {
            modal('add_modal').show();
        });
    });

    $('#add_provider').on('change', function () {
        provider_fields('add', $(this).val());
    });

    $('#add_client').on('change', function () {
        fill_programs('#add_program', parseInt($(this).val(), 10) || 0, 0);
    });

    $('#do_conn_create').click(function () {

        var tenant = $('#add_tenant').val().trim();

        if (tenant === '') {
            $('#add_tenant').addClass('is-invalid').focus();
            toastr.error($('#add_provider').val() === 'Google' ? 'Enter the Workspace domain.' : 'Enter the tenant ID or domain.');
            return;
        }

        $('#add_tenant').removeClass('is-invalid');

        call('#do_conn_create', 'training_directory_create', {
            client_id: $('#add_client').val(),
            provider: $('#add_provider').val(),
            tenant_ref: tenant,
            admin_email: $('#add_admin_email').val().trim(),
            program_id: $('#add_program').val()
        }, function (obj) {
            modal('add_modal').hide();
            ApiDataSvc.apiCall('post', 'training_directory_list', {}, function (raw) {
                var list = JSON.parse(raw);
                if (list.success) {
                    data = list;
                    render_connections();
                    render_held();
                    render_changes();
                    open_settings(obj.connection_id);
                }
            });
        });
    });

    $('#cm_mode').on('change', function () {
        $('#cm_groups_wrap').prop('hidden', $(this).val() !== 'Groups');
    });

    $('#do_load_groups').click(function () {

        if (!current) {
            return;
        }

        set_loading('#do_load_groups', true);

        ApiDataSvc.apiCall('post', 'training_directory_groups', {
            connection_id: current.id
        }, function (raw) {

            var obj = JSON.parse(raw);

            set_loading('#do_load_groups', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            var chosen = [];

            $('#cm_groups option:selected').each(function () {
                chosen.push({
                    id: $(this).val(),
                    name: $(this).text()
                });
            });

            fill_groups(obj.groups, chosen);

            if (obj.groups.length === 0) {
                toastr.info('The directory has no groups.');
            }
        });
    });

    $('#do_copy_consent').click(function () {
        copy_value('#cm_consent_url');
    });

    $('#do_copy_client').click(function () {
        copy_value('#cm_google_client');
    });

    $('#do_copy_scopes').click(function () {
        copy_value('#cm_google_scopes');
    });

    $('#do_conn_save').click(function () {

        if (!current) {
            return;
        }

        var groups = [];

        $('#cm_groups option:selected').each(function () {
            groups.push({
                id: $(this).val(),
                name: $(this).text()
            });
        });

        if ($('#cm_mode').val() === 'Groups' && groups.length === 0) {
            toastr.error('Choose at least one group, or include everyone.');
            return;
        }

        call('#do_conn_save', 'training_directory_save', {
            connection_id: current.id,
            tenant_ref: $('#cm_tenant').val().trim(),
            admin_email: $('#cm_admin_email').val().trim(),
            include_mode: $('#cm_mode').val(),
            groups: JSON.stringify(groups),
            program_id: $('#cm_program').val(),
            exclude_service: $('#cm_exclude_service').is(':checked') ? '1' : '0',
            exclusions: $('#cm_exclusions').val()
        }, function () {
            modal('conn_modal').hide();
        });
    });

    $('#do_disconnect').click(function () {

        if (!current) {
            return;
        }

        $('#dir_confirm_text').text('Sync stops for ' + current.client_name + '. Learners and their records are kept.');
        modal('dir_confirm_modal').show();
    });

    $('#do_disconnect_confirm').click(function () {

        if (!current) {
            return;
        }

        call('#do_disconnect_confirm', 'training_directory_disconnect', {
            connection_id: current.id
        }, function () {
            modal('dir_confirm_modal').hide();
            modal('conn_modal').hide();
        });
    });

    var consent_notice = <?php echo json_encode($this->consent_notice, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    if (consent_notice[0] === 'success') {
        toastr.success(consent_notice[1]);
    } else if (consent_notice[0] === 'error') {
        toastr.error(consent_notice[1]);
    }

    if (consent_notice[0] !== '') {
        history.replaceState(null, '', '/training/directory');
    }

    load();
});
</script>
