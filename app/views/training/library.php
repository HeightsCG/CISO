<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Content Library</h1>
        </div>
        <div class="headline__actions">
            <?php if ($this->can_edit) { ?>
            <button type="button" class="btn btn--primary btn--add" id="do_module_add_open" aria-label="Add Module" title="Add Module"><i class="fa-regular fa-plus"></i></button>
            <?php } ?>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More Actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu">
                    <?php if ($this->can_edit) { ?>
                    <li><button type="button" class="dropdown-item" id="do_import_open"><i class="fa-regular fa-file-import"></i> Import</button></li>
                    <?php } ?>
                    <li><button type="button" class="dropdown-item" id="do_export_selection"><i class="fa-regular fa-file-export"></i> Export Selection</button></li>
                    <li><a class="dropdown-item" href="/training/library_sample"><i class="fa-regular fa-file-arrow-down"></i> Download Blank Sample</a></li>
                    <?php if ($this->can_load_starter) { ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><button type="button" class="dropdown-item" id="do_load_starter"><i class="fa-regular fa-box-open-full"></i> Load Starter Content</button></li>
                    <?php } ?>
                </ul>
            </div>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar tlib__head">
            <input type="search" id="library_search" class="input roster__search" placeholder="Search modules" autocomplete="off" spellcheck="false" aria-label="Search Modules">
        </div>
        <div class="panel__head tlib__head tlib__filterbar">
            <div class="tlib__filters">
                <div class="roster__filter">
                    <select id="filter_type" class="form-select" data-style="form-control" aria-label="Filter by Program Type">
                        <option value="">All Program Types</option>
                        <?php foreach ($this->program_types as $type) { ?>
                        <option value="<?php echo (int) $type['id']; ?>"><?php echo htmlspecialchars($type['type_name'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="roster__filter">
                    <select id="filter_topic" class="form-select" data-live-search="true" data-style="form-control" aria-label="Filter by Topic">
                        <option value="">All Topics</option>
                    </select>
                </div>
                <div class="roster__filter">
                    <select id="filter_level" class="form-select" data-style="form-control" aria-label="Filter by Level">
                        <option value="">All Levels</option>
                        <?php foreach ($this->levels as $level) { ?>
                        <option value="<?php echo htmlspecialchars($level, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($level, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="roster__filter">
                    <select id="filter_standard" class="form-select" data-live-search="true" data-style="form-control" aria-label="Filter by Standard">
                        <option value="">All Standards</option>
                    </select>
                </div>
                <div class="roster__filter">
                    <select id="filter_status" class="form-select" data-style="form-control" aria-label="Filter by Status">
                        <option value="">Draft and Published</option>
                        <option value="Draft">Draft</option>
                        <option value="Published">Published</option>
                        <option value="Archived">Archived</option>
                    </select>
                </div>
                <div class="roster__filter">
                    <select id="filter_review" class="form-select" data-style="form-control" aria-label="Filter by Review Status">
                        <option value="">Any Review Status</option>
                        <option value="Needs Review">Needs Review</option>
                        <option value="Reviewed">Reviewed</option>
                    </select>
                </div>
                <div class="roster__filter">
                    <select id="filter_role" class="form-select" data-style="form-control" aria-label="Filter by Role">
                        <option value="">All Roles</option>
                        <?php foreach ($this->roles as $value => $label) { ?>
                        <option value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php } ?>
                    </select>
                </div>
            </div>
        </div>
        <div class="panel__body panel__body--flush listpage__body">
            <table class="data listpage__table tlib__table" id="library_table" hidden>
                <thead>
                    <tr>
                        <th scope="col" class="tlib__check"><input type="checkbox" class="form-check-input" id="library_check_all" aria-label="Select All Shown Modules"></th>
                        <th scope="col">Module</th>
                        <th scope="col" class="tlib__hide-sm">Role</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="tlib__hide-sm">Review</th>
                    </tr>
                </thead>
                <tbody id="library_list"></tbody>
            </table>
            <p class="tiles__empty" id="library_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading modules&hellip;</p>
        </div>
    </div>
</div>

<?php if ($this->can_edit) { ?>
<div class="modal fade" data-bs-backdrop="static" id="module_add_modal" tabindex="-1" aria-labelledby="module_add_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="module_add_title">Add Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-12">
                        <div class="form-group">
                            <label for="add_title">Title</label>
                            <input type="text" class="form-control" id="add_title" maxlength="150">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="add_type">Program Type</label>
                            <select id="add_type" class="form-select" data-style="form-control">
                                <?php foreach ($this->program_types as $type) { ?>
                                <option value="<?php echo (int) $type['id']; ?>"><?php echo htmlspecialchars($type['type_name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="add_role">Role</label>
                            <select id="add_role" class="form-select" data-style="form-control">
                                <?php foreach ($this->roles as $value => $label) { ?>
                                <option value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="add_level">Level</label>
                            <select id="add_level" class="form-select" data-style="form-control">
                                <?php foreach ($this->levels as $level) { ?>
                                <option value="<?php echo htmlspecialchars($level, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($level, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label for="add_summary">Summary</label>
                            <textarea class="form-control" id="add_summary" rows="3" maxlength="1000"></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_module_create" class="btn btn--primary">Create Module</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="import_modal" tabindex="-1" aria-labelledby="import_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="import_title">Import Modules</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="import_step_choose">
                    <div class="row">
                        <div class="col-12">
                            <div class="form-group">
                                <label for="import_file">JSON File</label>
                                <input type="file" class="form-control" id="import_file" accept=".json,application/json">
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label for="import_text">Or Paste JSON</label>
                                <textarea class="form-control tlib__code" id="import_text" rows="8" spellcheck="false"></textarea>
                            </div>
                        </div>
                    </div>
                    <p class="tlib__hint"><a href="/training/library_sample">Download Blank Sample</a></p>
                </div>
                <div id="import_step_preview" hidden>
                    <p class="tlib__summary" id="import_summary" aria-live="polite"></p>
                    <ul class="tlib__errors" id="import_errors" hidden></ul>
                    <table class="data tlib__preview" id="import_table">
                        <thead>
                            <tr>
                                <th scope="col">Module</th>
                                <th scope="col">Key</th>
                                <th scope="col">Result</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" id="import_back" hidden>Back</button>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_import_check" class="btn btn--primary">Check File</button>
                <button type="button" id="do_import_confirm" class="btn btn--primary" hidden>Import</button>
            </div>
        </div>
    </div>
</div>
<?php } ?>

<script>
$(document).ready(function () {

    var modules = [];
    var selected = {};
    var loaded_options = false;
    var import_token = '';
    var timer = null;

    var ROLE_NAMES = <?php echo json_encode($this->roles, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    function status_html(m) {
        var cls = m.module_status === 'Published' ? 'ok' : (m.module_status === 'Archived' ? 'info' : 'moderate');
        var text = m.module_status;
        if (m.module_status === 'Published' && m.published_version_number > 0) {
            text += ' v' + m.published_version_number;
        }
        var html = '<span class="status status--' + cls + '">' + esc(text) + '</span>';
        if (m.has_unpublished_changes) {
            html += ' <span class="badge badge--inactive">Unpublished Changes</span>';
        }
        return html;
    }

    function render() {

        var html = '';

        for (var i = 0; i < modules.length; i++) {
            var m = modules[i];
            var sub = m.module_level ? m.type_name + ', ' + m.module_level : m.type_name;
            html += '<tr class="rowlink">'
                + '<td class="tlib__check"><input type="checkbox" class="form-check-input tlib__pick" data-id="' + m.id + '" aria-label="Select ' + esc(m.title) + '"' + (selected[m.id] ? ' checked' : '') + '></td>'
                + '<td><a class="rowlink__a listpage__name" href="/training/module/id/' + m.id + '">' + esc(m.title) + '</a><span class="listpage__sub">' + esc(sub) + '</span></td>'
                + '<td class="tlib__nowrap tlib__hide-sm">' + esc(ROLE_NAMES[m.module_role] || m.module_role) + '</td>'
                + '<td>' + status_html(m) + '</td>'
                + '<td class="tlib__nowrap tlib__hide-sm"><span class="status status--' + (m.review_status === 'Reviewed' ? 'ok' : 'moderate') + '">' + esc(m.review_status) + '</span></td>'
                + '</tr>';
        }

        $('#library_list').html(html);
        $('#library_table').prop('hidden', modules.length === 0);
        $('#library_empty').prop('hidden', modules.length > 0).text(is_filtered() ? 'No modules match your search.' : 'No modules yet.');
        $('#library_check_all').prop('checked', modules.length > 0 && modules.every(function (x) {
            return selected[x.id];
        }));
    }

    function is_filtered() {
        return $('#library_search').val().trim() !== ''
            || $('.tlib__filters select').toArray().some(function (el) {
                return $(el).val() !== '';
            });
    }

    function fill_options(id, values) {
        var el = $(id);
        var current = el.val();
        var first = el.find('option').first().prop('outerHTML');
        var html = first;
        values.forEach(function (v) {
            html += '<option value="' + esc(v) + '">' + esc(v) + '</option>';
        });
        el.html(html).val(current);
    }

    function load() {
        ApiDataSvc.apiCall('post', 'training_library_list', {
            text: $('#library_search').val().trim(),
            program_type_id: $('#filter_type').val(),
            topic: $('#filter_topic').val(),
            level: $('#filter_level').val(),
            standard: $('#filter_standard').val(),
            module_status: $('#filter_status').val(),
            review_status: $('#filter_review').val(),
            module_role: $('#filter_role').val()
        }, function (data) {
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            modules = obj.modules;
            if (!loaded_options) {
                loaded_options = true;
                fill_options('#filter_topic', obj.options.topics);
                fill_options('#filter_standard', obj.options.standards);
            }
            render();
        });
    }

    $("#library_search").on("input", function () {
        clearTimeout(timer);
        timer = setTimeout(load, 250);
    });

    $(".tlib__filters select").change(load);

    $("#library_list").on("click", ".tlib__pick", function (event) {
        event.stopPropagation();
        selected[$(this).data('id')] = this.checked;
        render();
    });

    $("#library_check_all").change(function () {
        var on = this.checked;
        modules.forEach(function (m) {
            selected[m.id] = on;
        });
        render();
    });

    $("#do_export_selection").click(function () {
        var ids = modules.filter(function (m) {
            return selected[m.id];
        }).map(function (m) {
            return m.id;
        });
        if (ids.length === 0) {
            ids = modules.map(function (m) {
                return m.id;
            });
        }
        if (ids.length === 0) {
            toastr.error('There are no modules to export.');
            return;
        }
        window.location.href = '/training/library_export/ids/' + ids.join('-');
    });

    $("#do_load_starter").click(function () {
        set_loading('#do_load_starter', true);
        ApiDataSvc.apiCall('post', 'training_library_load_starter', {}, function (data) {
            set_loading('#do_load_starter', false);
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            loaded_options = false;
            load();
        });
    });

    $("#do_module_add_open").click(function () {
        $('#add_title').val('').removeClass('is-invalid');
        $('#add_summary').val('');
        modal('module_add_modal').show();
    });

    $('#module_add_modal').on('shown.bs.modal', function () {
        $('#add_title').focus();
    });

    $("#do_module_create").click(function () {

        var title = $('#add_title').val().trim();

        if (title === '') {
            $('#add_title').addClass('is-invalid').focus();
            toastr.error('Enter a title.');
            return;
        }

        set_loading('#do_module_create', true);

        ApiDataSvc.apiCall('post', 'training_module_create', {
            title: title,
            program_type_id: $('#add_type').val(),
            module_role: $('#add_role').val(),
            level: $('#add_level').val(),
            summary: $('#add_summary').val().trim()
        }, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                window.location.href = '/training/module/id/' + obj.module_id;
                return;
            }
            set_loading('#do_module_create', false);
            toastr.error(obj.message);
        });
    });

    function import_reset() {
        import_token = '';
        $('#import_file').val('');
        $('#import_text').val('');
        $('#import_step_choose').prop('hidden', false);
        $('#import_step_preview').prop('hidden', true);
        $('#import_back').prop('hidden', true);
        $('#do_import_check').prop('hidden', false);
        $('#do_import_confirm').prop('hidden', true);
    }

    function show_preview(obj) {

        var p = obj.preview;
        var rows = '';
        var ACTIONS = {
            'New': 'New Module',
            'New Draft': 'New Draft of Existing Module',
            'Unchanged': 'Unchanged',
            'Blocked': 'Key Already Used'
        };

        p.modules.forEach(function (m) {
            var cls = m.errors.length > 0 ? 'critical' : (m.action === 'Unchanged' ? 'info' : 'ok');
            var text = m.errors.length > 0 ? 'Has Problems' : ACTIONS[m.action];
            if (m.errors.length === 0 && m.action === 'New Draft' && m.existing_status === 'Published') {
                text += ', Published Version Kept';
            }
            rows += '<tr><td>' + esc(m.title) + '</td><td><code>' + esc(m.key) + '</code></td><td><span class="status status--' + cls + '">' + esc(text) + '</span></td></tr>';
        });

        if (p.program) {
            rows += '<tr><td>' + esc(p.program.title) + '</td><td><code>' + esc(p.program.key) + '</code></td><td><span class="status status--' + (p.program.action === 'Exists' ? 'info' : 'ok') + '">' + esc(p.program.action === 'Exists' ? 'Template Exists, Left Unchanged' : 'New Template, ' + p.program.slot_count + ' Slots') + '</span></td></tr>';
        }

        var summary = obj.source + ': ' + p.counts['New'] + ' new, ' + p.counts['New Draft'] + ' new drafts, ' + p.counts['Unchanged'] + ' unchanged.';
        if (p.new_program_types.length > 0) {
            summary += ' New program types: ' + p.new_program_types.join(', ') + '.';
        }
        summary += ' Imported modules are drafts until an admin publishes them.';

        var errors = '';
        p.errors.slice(0, 200).forEach(function (e) {
            errors += '<li>' + esc(e) + '</li>';
        });
        if (p.errors.length > 200) {
            errors += '<li>' + esc('And ' + (p.errors.length - 200) + ' more.') + '</li>';
        }

        $('#import_summary').text(p.can_import ? summary : 'Fix these problems in the file, then check it again.');
        $('#import_errors').html(errors).prop('hidden', p.errors.length === 0);
        $('#import_table tbody').html(rows);
        $('#import_step_choose').prop('hidden', true);
        $('#import_step_preview').prop('hidden', false);
        $('#import_back').prop('hidden', false);
        $('#do_import_check').prop('hidden', true);
        $('#do_import_confirm').prop('hidden', !p.can_import);
        import_token = obj.token;
    }

    $("#do_import_open").click(function () {
        import_reset();
        modal('import_modal').show();
    });

    $("#import_back").click(import_reset);

    $("#do_import_check").click(function () {

        var file = $('#import_file')[0].files[0];
        var text = $('#import_text').val().trim();

        if (!file && text === '') {
            toastr.error('Choose a JSON file or paste JSON.');
            return;
        }

        if (file && file.size > 5242880) {
            toastr.error('The file must be 5 MB or smaller.');
            return;
        }

        set_loading('#do_import_check', true);

        var done = function (data) {
            set_loading('#do_import_check', false);
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            show_preview(obj);
        };

        if (file) {
            var form_data = new FormData();
            form_data.append('import_file', file);
            form_data.append('csrf_token', $('meta[name="csrf-token"]').attr('content'));
            $.ajax({
                url: '/api/training_import_preview',
                type: 'POST',
                data: form_data,
                processData: false,
                contentType: false,
                success: done,
                error: function () {
                    set_loading('#do_import_check', false);
                    toastr.error('The file could not be uploaded.');
                }
            });
            return;
        }

        ApiDataSvc.apiCall('post', 'training_import_preview', {
            json_text: text
        }, done);
    });

    $("#do_import_confirm").click(function () {

        set_loading('#do_import_confirm', true);

        ApiDataSvc.apiCall('post', 'training_import_confirm', {
            token: import_token
        }, function (data) {
            set_loading('#do_import_confirm', false);
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            modal('import_modal').hide();
            toastr.success(obj.message);
            if (obj.template_note) {
                toastr.info(obj.template_note);
            }
            loaded_options = false;
            load();
        });
    });

    load();
});
</script>
