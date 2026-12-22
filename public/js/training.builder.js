$(document).ready(function () {

    var root = $('#tp_builder');

    if (root.length === 0) {
        return;
    }

    var PROGRAM_ID = Number(root.data('program-id'));
    var KIND = String(root.data('kind'));
    var CAN_EDIT = String(root.data('can-edit')) === '1';
    var CAN_LAUNCH = String(root.data('can-launch')) === '1';

    var STATUS_TONE = {
        'Draft': 'status--info',
        'Scheduled': '',
        'Active': 'status--ok',
        'Paused': 'status--moderate',
        'Completed': 'status--ok',
        'Archived': 'status--info'
    };

    var MONTHS = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'May',
        'Jun',
        'Jul',
        'Aug',
        'Sep',
        'Oct',
        'Nov',
        'Dec'
    ];

    var S = {
        program: null,
        slots: [],
        tracks: [],
        assigned: [],
        gaps: null,
        launched: false,
        editable: false,
        types: [],
        topics: [],
        type_topics: [],
        standards: [],
        enrolled: 0
    };

    var lib = {
        mode: 'add',
        month: 0,
        kind: 'Module',
        slot_id: 0
    };

    var focus_after = null;
    var sortables = [];
    var editing_slot = 0;
    var editing_track = 0;
    var confirm_action = null;
    var write_month = 0;
    var settings_form = null;

    function num(v) {
        return Number(v) || 0;
    }

    function month_name(m) {
        return m === 0 ? 'Onboarding' : 'Month ' + m;
    }

    function calendar_label(m) {
        if (!S.program.start_date || m === 0) {
            return '';
        }
        var parts = String(S.program.start_date).split('-');
        var d = new Date(num(parts[0]), num(parts[1]) - 1 + (m - 1), 1);
        return MONTHS[d.getMonth()] + ' ' + d.getFullYear();
    }

    function nice_date(value) {
        if (!value) {
            return '';
        }
        var parts = String(value).split('-');
        return MONTHS[num(parts[1]) - 1] + ' ' + num(parts[2]) + ', ' + parts[0];
    }

    function months_list() {
        var out = [];
        if (num(S.program.onboarding_enabled) === 1) {
            out.push(0);
        }
        for (var m = 1; m <= num(S.program.length_months); m++) {
            out.push(m);
        }
        return out;
    }

    function locked(m) {
        return S.assigned.indexOf(m) !== -1;
    }

    function can_change(m) {
        return S.editable && !locked(m);
    }

    function slots_in(m) {
        return S.slots.filter(function (s) {
            return num(s.month_number) === m;
        });
    }

    function slot_by_id(id) {
        for (var i = 0; i < S.slots.length; i++) {
            if (num(S.slots[i].id) === id) {
                return S.slots[i];
            }
        }
        return null;
    }

    function slot_title(s) {
        if (s.slot_kind === 'Certificate') {
            return 'Certificate';
        }
        return s.module_title || 'No Module';
    }

    function api(action, payload, button, done) {
        if (button) {
            set_loading(button, true);
        }
        ApiDataSvc.apiCall('post', action, payload, function (data) {
            var obj = JSON.parse(data);
            if (button) {
                set_loading(button, false);
            }
            done(obj);
        });
    }

    function load() {
        api('training_program_load', {
            program_id: PROGRAM_ID
        }, null, function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            S.program = obj.program;
            S.slots = obj.slots;
            S.tracks = obj.tracks;
            S.assigned = obj.assigned_months.map(num);
            S.gaps = obj.gaps;
            S.launched = obj.launched;
            S.editable = obj.editable && CAN_EDIT;
            S.types = obj.types;
            S.topics = obj.topics;
            S.type_topics = obj.type_topics;
            S.standards = obj.standards;
            S.enrolled = num(obj.enrolled);
            render();
        });
    }

    function render() {
        render_head();
        render_months();
        render_gaps();
        render_tracks();
        restore_focus();
    }

    function fact(label, value) {
        return '<dt>' + esc(label) + '</dt><dd>' + value + '</dd>';
    }

    function render_head() {
        var p = S.program;
        var html = fact('Status', '<span class="status ' + (STATUS_TONE[p.program_status] || '') + '">' + esc(p.program_kind === 'Template' ? 'Template' : p.program_status) + '</span>');
        if (p.program_kind === 'Program') {
            html += fact('Client', esc(p.client_name));
            if (p.start_date) {
                html += fact('Starts', esc(nice_date(p.start_date)));
            }
        }
        if (p.type_name) {
            html += fact('Program Type', esc(p.type_name));
        }
        html += fact('Length', num(p.length_months) + (num(p.length_months) === 1 ? ' Month' : ' Months'));
        if (p.program_kind === 'Program') {
            html += fact('Learners', S.enrolled + ' Enrolled');
        }
        $('#tp_facts').html(html);
        $('#tp_title').text(p.title);
        $('#tp_launch_open').prop('hidden', !(p.program_kind === 'Program' && p.program_status === 'Draft'));
        $('.tp_status[data-action="pause"]').prop('hidden', p.program_status !== 'Scheduled' && p.program_status !== 'Active');
        $('.tp_status[data-action="resume"]').prop('hidden', p.program_status !== 'Paused');
        $('.tp_status[data-action="archive"]').prop('hidden', p.program_status === 'Archived');
        $('#tp_yearly_cert, #tp_yearly_assess').closest('li').prop('hidden', num(p.length_months) < 12 || !S.editable);
        $('#tp_details_open, #tp_length_open, #tp_fill_open').closest('li').prop('hidden', !S.editable);
        var filled = months_list().length - S.gaps.empty_months.length - (S.gaps.onboarding_empty ? 1 : 0);
        $('#tp_count').text(filled + ' of ' + months_list().length + ' Filled');
    }

    function badge(text, tone) {
        return '<span class="badge tslot__badge' + (tone ? ' tslot__badge--' + tone : '') + '">' + esc(text) + '</span>';
    }

    function slot_html(s, m, index, count) {
        var change = can_change(m);
        var id = num(s.id);
        var icon = s.slot_kind === 'Certificate' ? 'fa-award' : (s.slot_kind === 'Assessment' ? 'fa-clipboard-check' : 'fa-book-open');
        var html = '<li class="tslot" data-id="' + id + '">';
        if (change) {
            html += '<span class="tslot__handle" aria-hidden="true" title="Drag to Move"><i class="fa-regular fa-grip-dots-vertical"></i></span>';
        }
        html += '<span class="tslot__icon" aria-hidden="true"><i class="fa-regular ' + icon + '"></i></span>';
        html += '<div class="tslot__main"><span class="tslot__title">' + esc(slot_title(s)) + '</span><span class="tslot__tags">';
        if (s.slot_kind !== 'Module') {
            html += badge(s.slot_kind, '');
        }
        if (num(s.is_required) === 0) {
            html += badge('Optional', '');
        }
        html += badge(s.track_name ? s.track_name : 'Everyone', '');
        if (s.module_id && s.module_status !== 'Published') {
            html += badge('Draft, Publish Before Launch', 'warn');
        }
        if (s.module_id && s.client_program_id && num(s.client_program_id) === PROGRAM_ID) {
            html += badge(s.copied_from_module_id ? 'Customized' : 'Written for This Program', 'info');
        }
        html += '</span></div>';
        html += '<div class="tslot__actions">';
        if (change) {
            html += '<button type="button" class="btn btn--icon tp_up" aria-label="Move ' + esc(slot_title(s)) + ' Up" title="Move Up"><i class="fa-regular fa-arrow-up"></i></button>';
            html += '<button type="button" class="btn btn--icon tp_down" aria-label="Move ' + esc(slot_title(s)) + ' Down" title="Move Down"><i class="fa-regular fa-arrow-down"></i></button>';
        }
        if (s.module_id) {
            html += '<a class="btn btn--icon" href="/training/take/preview/module/' + num(s.module_id) + '/program/' + PROGRAM_ID + '" target="_blank" rel="noopener" aria-label="Preview ' + esc(slot_title(s)) + ' as a Learner" title="Preview as a Learner"><i class="fa-regular fa-eye"></i></a>';
        }
        var menu = '';
        if (change) {
            menu += '<li><button type="button" class="dropdown-item tp_move"><i class="fa-regular fa-calendar-arrow-up"></i> Move to Month</button></li>';
            menu += '<li><button type="button" class="dropdown-item tp_slot_settings"><i class="fa-regular fa-sliders"></i> Slot Settings</button></li>';
            if (s.slot_kind !== 'Certificate') {
                menu += '<li><button type="button" class="dropdown-item tp_swap"><i class="fa-regular fa-arrows-rotate"></i> Swap Module</button></li>';
            }
            if (s.module_id && num(s.client_program_id) !== PROGRAM_ID) {
                menu += '<li><button type="button" class="dropdown-item tp_customize"><i class="fa-regular fa-pen-ruler"></i> Customize</button></li>';
            }
        }
        if (s.module_id && num(s.client_program_id) === PROGRAM_ID) {
            menu += '<li><a class="dropdown-item" href="/training/module/id/' + num(s.module_id) + '"><i class="fa-regular fa-pen"></i> Edit Module</a></li>';
        }
        if (change) {
            menu += '<li><hr class="dropdown-divider"></li><li><button type="button" class="dropdown-item headline__danger tp_remove"><i class="fa-regular fa-trash"></i> Remove</button></li>';
        }
        if (menu !== '') {
            html += '<div class="dropdown"><button type="button" class="btn btn--icon tp_slot_menu" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More Actions for ' + esc(slot_title(s)) + '"><i class="fa-regular fa-ellipsis"></i></button><ul class="dropdown-menu dropdown-menu-end headline__menu">' + menu + '</ul></div>';
        }
        html += '</div></li>';
        return html;
    }

    function render_months() {
        var html = '';
        var empty = S.gaps.empty_months;
        months_list().forEach(function (m) {
            var list = slots_in(m);
            var lock = locked(m);
            var is_empty = list.length === 0;
            html += '<section class="tmonth' + (is_empty ? ' is-empty' : '') + (lock ? ' is-locked' : '') + '" id="tmonth_' + m + '" aria-labelledby="tmonth_title_' + m + '">';
            html += '<header class="tmonth__head"><h3 class="tmonth__title" id="tmonth_title_' + m + '">' + esc(month_name(m));
            var cal = calendar_label(m);
            if (cal !== '') {
                html += ' <span class="tmonth__date">' + esc(cal) + '</span>';
            }
            html += '</h3>';
            if (lock) {
                html += '<span class="tmonth__lock"><i class="fa-regular fa-lock" aria-hidden="true"></i> Assigned</span>';
            }
            if (can_change(m)) {
                html += '<div class="dropdown"><button type="button" class="btn btn--icon tp_month_add" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Add to ' + esc(month_name(m)) + '" title="Add"><i class="fa-regular fa-plus"></i></button><ul class="dropdown-menu dropdown-menu-end headline__menu">';
                html += '<li><button type="button" class="dropdown-item tp_add" data-month="' + m + '" data-kind="Module"><i class="fa-regular fa-book-open"></i> Add Module</button></li>';
                html += '<li><button type="button" class="dropdown-item tp_add" data-month="' + m + '" data-kind="Assessment"><i class="fa-regular fa-clipboard-check"></i> Add Assessment</button></li>';
                html += '<li><button type="button" class="dropdown-item tp_add_cert" data-month="' + m + '"><i class="fa-regular fa-award"></i> Add Certificate</button></li>';
                if (!S.launched) {
                    html += '<li><button type="button" class="dropdown-item tp_write" data-month="' + m + '"><i class="fa-regular fa-file-pen"></i> Write New Module</button></li>';
                }
                html += '</ul></div>';
            }
            html += '</header>';
            html += '<ul class="tmonth__slots" data-month="' + m + '">';
            list.forEach(function (s, i) {
                html += slot_html(s, m, i, list.length);
            });
            html += '</ul>';
            if (is_empty) {
                html += '<p class="tmonth__empty">' + (m === 0 ? 'Nothing for onboarding yet.' : 'Empty month.') + '</p>';
            }
            html += '</section>';
        });
        sortables.forEach(function (s) {
            s.destroy();
        });
        sortables = [];
        $('#tp_months').html(html);
        if (S.editable && typeof Sortable !== 'undefined') {
            $('#tp_months .tmonth__slots').each(function () {
                var m = num($(this).data('month'));
                if (locked(m)) {
                    return;
                }
                sortables.push(new Sortable(this, {
                    group: {
                        name: 'slots',
                        put: function (to) {
                            return !locked(num($(to.el).data('month')));
                        }
                    },
                    handle: '.tslot__handle',
                    animation: 150,
                    emptyInsertThreshold: 24,
                    onEnd: function (evt) {
                        if (evt.from === evt.to && evt.oldIndex === evt.newIndex) {
                            return;
                        }
                        var target = num($(evt.to).data('month'));
                        var ids = $(evt.to).children('.tslot').map(function () {
                            return num($(this).data('id'));
                        }).get();
                        save_order(target, ids, null);
                    }
                }));
            });
        }
    }

    function save_order(month, ids, focus) {
        focus_after = focus;
        api('training_program_slot_order', {
            program_id: PROGRAM_ID,
            month: month,
            slot_ids: JSON.stringify(ids)
        }, null, function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
            }
            load();
        });
    }

    function restore_focus() {
        if (!focus_after) {
            return;
        }
        var row = $('#tp_months .tslot[data-id="' + focus_after.slot + '"]');
        var target = row.find(focus_after.selector);
        if (target.length === 0) {
            target = row.find('.tp_up, .tp_down, .tp_slot_menu').first();
        }
        if (target.length > 0) {
            target.trigger('focus');
            row[0].scrollIntoView({
                block: 'nearest'
            });
        }
        focus_after = null;
    }

    function move_step(id, dir) {
        var s = slot_by_id(id);
        var m = num(s.month_number);
        var ids = slots_in(m).map(function (x) {
            return num(x.id);
        });
        var i = ids.indexOf(id);
        var selector = dir < 0 ? '.tp_up' : '.tp_down';
        if ((dir < 0 && i > 0) || (dir > 0 && i < ids.length - 1)) {
            ids.splice(i, 1);
            ids.splice(i + dir, 0, id);
            save_order(m, ids, {
                slot: id,
                selector: selector
            });
            return;
        }
        var list = months_list();
        var pos = list.indexOf(m) + dir;
        while (pos >= 0 && pos < list.length && locked(list[pos])) {
            pos += dir;
        }
        if (pos < 0 || pos >= list.length) {
            toastr.info(dir < 0 ? 'Already at the start of the program.' : 'Already at the end of the program.');
            return;
        }
        var target = list[pos];
        var tids = slots_in(target).map(function (x) {
            return num(x.id);
        });
        if (dir < 0) {
            tids.push(id);
        } else {
            tids.unshift(id);
        }
        save_order(target, tids, {
            slot: id,
            selector: selector
        });
    }

    function render_gaps() {
        var g = S.gaps;
        var html = '';
        if (g.onboarding_empty) {
            html += '<section class="tgap"><h3 class="tprog__subhead">Onboarding</h3><p class="tprog__note">Onboarding is on but has nothing in it.</p></section>';
        }
        if (g.empty_months.length > 0) {
            html += '<section class="tgap"><h3 class="tprog__subhead">Empty Months</h3><div class="tgap__chips">';
            g.empty_months.forEach(function (m) {
                html += '<button type="button" class="tgap__chip tp_goto" data-month="' + m + '">Month ' + m + '</button>';
            });
            html += '</div></section>';
        }
        if (g.repeated.length > 0) {
            html += '<section class="tgap"><h3 class="tprog__subhead">Repeated Modules</h3><ul class="tprog__list">';
            g.repeated.forEach(function (r) {
                html += '<li>' + esc(r.title) + ' <span class="tprog__muted">' + esc(r.months.map(month_name).join(', ')) + '</span></li>';
            });
            html += '</ul></section>';
        }
        if (g.topics_missing.length > 0) {
            html += '<section class="tgap"><h3 class="tprog__subhead">Topics Not Covered</h3><div class="tgap__chips">';
            g.topics_missing.forEach(function (t) {
                html += '<span class="badge badge--inactive">' + esc(t) + '</span>';
            });
            html += '</div></section>';
        }
        if (g.standards_missing.length > 0) {
            html += '<section class="tgap"><h3 class="tprog__subhead">Standards Not Covered</h3><ul class="tprog__list">';
            g.standards_missing.forEach(function (s) {
                html += '<li>' + esc(s) + '</li>';
            });
            html += '</ul></section>';
        }
        if (html === '') {
            html = '<p class="tiles__empty">No gaps. Every month has training and every topic and standard is covered.</p>';
        }
        $('#tp_gaps').html(html);
    }

    function render_tracks() {
        var html = '';
        S.tracks.forEach(function (t) {
            var match = [t.match_departments, t.match_job_titles].filter(Boolean).join(', ');
            html += '<li class="ttrack">';
            if (S.editable) {
                html += '<button type="button" class="ttrack__btn tp_track_edit" data-id="' + num(t.id) + '">';
            } else {
                html += '<div class="ttrack__btn">';
            }
            html += '<span class="ttrack__name">' + esc(t.track_name) + '</span><span class="ttrack__match">' + esc(match) + '</span>';
            html += S.editable ? '</button>' : '</div>';
            html += '</li>';
        });
        $('#tp_tracks').html(html);
        $('#tp_tracks_empty').prop('hidden', S.tracks.length > 0);
    }

    function track_options(selected) {
        var html = '<option value="0">Everyone</option>';
        S.tracks.forEach(function (t) {
            html += '<option value="' + num(t.id) + '"' + (num(t.id) === num(selected) ? ' selected' : '') + '>' + esc(t.track_name) + '</option>';
        });
        return html;
    }

    function fill_select(sel, all_label, values, labels) {
        var html = '<option value="">' + esc(all_label) + '</option>';
        values.forEach(function (v, i) {
            html += '<option value="' + esc(v) + '">' + esc(labels ? labels[i] : v) + '</option>';
        });
        $(sel).html(html);
    }

    function open_library(mode, opts) {
        lib.mode = mode;
        lib.month = opts.month || 0;
        lib.kind = opts.kind || 'Module';
        lib.slot_id = opts.slot_id || 0;
        var title = mode === 'swap' ? 'Swap Module' : (mode === 'yearly' ? 'Add Yearly Assessment' : (lib.kind === 'Assessment' ? 'Add Assessment to ' : 'Add Module to ') + month_name(lib.month));
        $('#tp_library_title').text(title);
        fill_select('#tp_lib_type', 'All Types', S.types.map(function (t) {
            return String(t.id);
        }), S.types.map(function (t) {
            return t.type_name;
        }));
        fill_select('#tp_lib_topic', 'All Topics', S.topics);
        fill_select('#tp_lib_standard', 'All Standards', S.standards);
        $('#tp_lib_level').val('');
        $('#tp_lib_search').val('');
        $('#tp_lib_track').html(track_options(0));
        $('#tp_lib_required').val('1');
        $('#tp_lib_slot_opts').prop('hidden', mode !== 'add');
        modal('tp_library_modal').show();
        search_library();
    }

    var lib_timer = null;

    function search_library() {
        $('#tp_lib_empty').prop('hidden', false).text('Loading modules\u2026');
        api('training_program_library', {
            program_id: PROGRAM_ID,
            slot_kind: lib.kind,
            search: $('#tp_lib_search').val().trim(),
            type_id: $('#tp_lib_type').val() || '',
            topic: $('#tp_lib_topic').val() || '',
            standard: $('#tp_lib_standard').val() || '',
            level: $('#tp_lib_level').val() || ''
        }, null, function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            var html = '';
            obj.modules.forEach(function (m) {
                html += '<tr><td><span class="roster__name">' + esc(m.title) + '</span><span class="tslot__tags">';
                if (m.module_status !== 'Published') {
                    html += badge('Draft', 'warn');
                }
                if (m.in_program) {
                    html += badge('Already in Program', 'info');
                }
                html += '</span></td><td>' + esc(m.module_level) + '</td><td>' + esc(m.topics.join(', ')) + '</td>';
                html += '<td class="actions"><button type="button" class="btn btn--secondary btn--sm tp_lib_choose" data-id="' + num(m.id) + '"' + (m.allowed ? '' : ' disabled title="Only published modules can be added to a launched program"') + '>' + (lib.mode === 'swap' ? 'Swap In' : 'Add') + '</button></td></tr>';
            });
            $('#tp_lib_list').html(html);
            $('#tp_lib_table').prop('hidden', obj.modules.length === 0);
            $('#tp_lib_empty').prop('hidden', obj.modules.length > 0).text(lib.kind === 'Assessment' ? 'No assessment modules match.' : 'No modules match.');
        });
    }

    $("#tp_lib_search").on("input", function () {
        clearTimeout(lib_timer);
        lib_timer = setTimeout(search_library, 250);
    });

    $("#tp_lib_type, #tp_lib_topic, #tp_lib_standard, #tp_lib_level").change(search_library);

    $("#tp_lib_list").on("click", ".tp_lib_choose", function () {
        var btn = this;
        var module_id = num($(btn).data('id'));
        if (lib.mode === 'swap') {
            api('training_program_slot_update', {
                slot_id: lib.slot_id,
                module_id: module_id
            }, btn, after_lib(lib.slot_id));
            return;
        }
        if (lib.mode === 'yearly') {
            api('training_program_yearly', {
                program_id: PROGRAM_ID,
                slot_kind: 'Assessment',
                module_id: module_id
            }, btn, after_lib(0));
            return;
        }
        api('training_program_slot_add', {
            program_id: PROGRAM_ID,
            month: lib.month,
            slot_kind: lib.kind,
            module_id: module_id,
            track_id: $('#tp_lib_track').val() || '0',
            is_required: $('#tp_lib_required').val()
        }, btn, after_lib(0));
    });

    function after_lib(slot_id) {
        return function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            modal('tp_library_modal').hide();
            focus_after = {
                slot: slot_id || num(obj.slot_id),
                selector: '.tp_slot_menu'
            };
            load();
        };
    }

    $("#tp_months").on("click", ".tp_add", function () {
        open_library('add', {
            month: num($(this).data('month')),
            kind: $(this).data('kind')
        });
    });

    $("#tp_months").on("click", ".tp_add_cert", function () {
        var m = num($(this).data('month'));
        api('training_program_slot_add', {
            program_id: PROGRAM_ID,
            month: m,
            slot_kind: 'Certificate'
        }, this, function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            focus_after = {
                slot: num(obj.slot_id),
                selector: '.tp_slot_menu'
            };
            load();
        });
    });

    $("#tp_months").on("click", ".tp_up", function () {
        move_step(num($(this).closest('.tslot').data('id')), -1);
    });

    $("#tp_months").on("click", ".tp_down", function () {
        move_step(num($(this).closest('.tslot').data('id')), 1);
    });

    $("#tp_months").on("click", ".tp_swap", function () {
        var s = slot_by_id(num($(this).closest('.tslot').data('id')));
        open_library('swap', {
            slot_id: num(s.id),
            kind: s.slot_kind,
            month: num(s.month_number)
        });
    });

    $("#tp_months").on("click", ".tp_customize", function () {
        var s = slot_by_id(num($(this).closest('.tslot').data('id')));
        ask('Customize Module', 'Make a copy of ' + slot_title(s) + ' for this program only? The library module and every other program stay as they are.', 'Customize', function (btn) {
            api('training_program_customize', {
                slot_id: num(s.id)
            }, btn, function (obj) {
                if (!obj.success) {
                    toastr.error(obj.message);
                    return;
                }
                modal('tp_confirm_modal').hide();
                toastr.success(obj.message);
                focus_after = {
                    slot: num(s.id),
                    selector: '.tp_slot_menu'
                };
                load();
            });
        });
    });

    $("#tp_months").on("click", ".tp_remove", function () {
        var s = slot_by_id(num($(this).closest('.tslot').data('id')));
        ask('Remove from ' + month_name(num(s.month_number)), 'Remove ' + slot_title(s) + ' from ' + month_name(num(s.month_number)) + '?', 'Remove', function (btn) {
            api('training_program_slot_remove', {
                slot_id: num(s.id)
            }, btn, function (obj) {
                if (!obj.success) {
                    toastr.error(obj.message);
                    return;
                }
                modal('tp_confirm_modal').hide();
                toastr.success(obj.message);
                load();
            });
        }, true);
    });

    $("#tp_months").on("click", ".tp_slot_settings", function () {
        var s = slot_by_id(num($(this).closest('.tslot').data('id')));
        editing_slot = num(s.id);
        $('#tp_slot_title').text(slot_title(s));
        $('#tp_slot_track').html(track_options(s.track_id));
        $('#tp_slot_required').val(String(num(s.is_required)));
        modal('tp_slot_modal').show();
    });

    $("#tp_slot_save").click(function () {
        api('training_program_slot_update', {
            slot_id: editing_slot,
            track_id: $('#tp_slot_track').val() || '0',
            is_required: $('#tp_slot_required').val()
        }, '#tp_slot_save', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            modal('tp_slot_modal').hide();
            toastr.success(obj.message);
            focus_after = {
                slot: editing_slot,
                selector: '.tp_slot_menu'
            };
            load();
        });
    });

    $("#tp_months").on("click", ".tp_move", function () {
        var s = slot_by_id(num($(this).closest('.tslot').data('id')));
        editing_slot = num(s.id);
        var html = '';
        months_list().forEach(function (m) {
            if (locked(m) || m === num(s.month_number)) {
                return;
            }
            html += '<option value="' + m + '">' + esc(month_name(m)) + (calendar_label(m) ? ' (' + esc(calendar_label(m)) + ')' : '') + '</option>';
        });
        $('#tp_move_title').text('Move ' + slot_title(s));
        $('#tp_move_month').html(html);
        modal('tp_move_modal').show();
    });

    $("#tp_move_save").click(function () {
        var target = num($('#tp_move_month').val());
        var ids = slots_in(target).map(function (x) {
            return num(x.id);
        });
        ids.push(editing_slot);
        modal('tp_move_modal').hide();
        save_order(target, ids, {
            slot: editing_slot,
            selector: '.tp_slot_menu'
        });
    });

    $("#tp_months").on("click", ".tp_write", function () {
        write_month = num($(this).data('month'));
        $('#tp_write_title').text('Write New Module for ' + month_name(write_month));
        $('#tp_write_name').val('').removeClass('is-invalid');
        $('#tp_write_kind').val('Module');
        $('#tp_write_topic').val('').removeClass('is-invalid');
        $('#tp_write_topics').html((S.type_topics.length > 0 ? S.type_topics : S.topics).map(function (t) {
            return '<option value="' + esc(t) + '"></option>';
        }).join(''));
        $('#tp_write_form').prop('hidden', false);
        $('#tp_write_done').prop('hidden', true);
        $('#tp_write_save').prop('hidden', false);
        $('#tp_write_edit').prop('hidden', true);
        $('#tp_write_cancel').text('Cancel');
        modal('tp_write_modal').show();
    });

    $('#tp_write_modal').on('shown.bs.modal', function () {
        $('#tp_write_name').trigger('focus');
    });

    $("#tp_write_save").click(function () {
        var name = $('#tp_write_name').val().trim();
        if (name === '') {
            $('#tp_write_name').addClass('is-invalid').trigger('focus');
            toastr.error('Enter a title.');
            return;
        }
        var topic = $('#tp_write_topic').val().trim().toLowerCase().replace(/\s+/g, ' ');
        if (topic === '') {
            $('#tp_write_topic').addClass('is-invalid').trigger('focus');
            toastr.error('Choose or type a topic.');
            return;
        }
        api('training_program_module_write', {
            program_id: PROGRAM_ID,
            month: write_month,
            slot_kind: $('#tp_write_kind').val(),
            title: name,
            topic: topic
        }, '#tp_write_save', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            $('#tp_write_form').prop('hidden', true);
            $('#tp_write_done').prop('hidden', false);
            $('#tp_write_save').prop('hidden', true);
            $('#tp_write_edit').attr('href', '/training/module/id/' + num(obj.module_id)).prop('hidden', false);
            $('#tp_write_cancel').text('Close');
            load();
        });
    });

    function ask(title, text, label, go, danger) {
        $('#tp_confirm_title').text(title);
        $('#tp_confirm_text').text(text);
        $('#tp_confirm_go').text(label).toggleClass('btn--destructive', !!danger).toggleClass('btn--primary', !danger);
        confirm_action = go;
        modal('tp_confirm_modal').show();
    }

    $("#tp_confirm_go").click(function () {
        if (confirm_action) {
            confirm_action('#tp_confirm_go');
        }
    });

    $("#tp_gaps").on("click", ".tp_goto", function () {
        var el = document.getElementById('tmonth_' + num($(this).data('month')));
        if (el) {
            el.scrollIntoView({
                block: 'start',
                behavior: 'smooth'
            });
            $(el).find('.tp_month_add').trigger('focus');
        }
    });

    $("#tp_details_open").click(function () {
        var p = S.program;
        $('#tp_det_title').val(p.title).removeClass('is-invalid');
        $('#tp_det_type').html(S.types.map(function (t) {
            return '<option value="' + num(t.id) + '">' + esc(t.type_name) + '</option>';
        }).join('')).val(String(num(p.program_type_id)));
        $('#tp_det_onboarding').val(String(num(p.onboarding_enabled)));
        var draft = p.program_kind === 'Program' && p.program_status === 'Draft';
        $('.tp_draft_only').prop('hidden', !draft);
        if (draft) {
            api('training_program_options', {}, null, function (obj) {
                if (!obj.success) {
                    return;
                }
                $('#tp_det_client').html(obj.clients.map(function (c) {
                    return '<option value="' + num(c.id) + '">' + esc(c.company_name) + '</option>';
                }).join('')).val(String(num(p.client_id)));
                $('#tp_det_start').val(p.start_date || '');
            });
        }
        modal('tp_details_modal').show();
    });

    $('#tp_details_modal').on('shown.bs.modal', function () {
        if (S.program.program_kind === 'Program' && S.program.program_status === 'Draft') {
            $('#tp_det_start').val(S.program.start_date || '');
        }
    });

    $("#tp_details_save").click(function () {
        var title = $('#tp_det_title').val().trim();
        if (title === '') {
            $('#tp_det_title').addClass('is-invalid').trigger('focus');
            toastr.error('Enter a title.');
            return;
        }
        api('training_program_save', {
            program_id: PROGRAM_ID,
            title: title,
            type_id: $('#tp_det_type').val(),
            onboarding_enabled: $('#tp_det_onboarding').val(),
            client_id: $('#tp_det_client').val() || String(num(S.program.client_id)),
            start_date: $('#tp_det_start').val() || ''
        }, '#tp_details_save', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            modal('tp_details_modal').hide();
            toastr.success(obj.message);
            load();
        });
    });

    $("#tp_length_open").click(function () {
        var high = S.assigned.length > 0 ? Math.max.apply(null, S.assigned) : 0;
        $('#tp_length_value').val(num(S.program.length_months)).attr('min', Math.max(1, high)).removeClass('is-invalid');
        $('#tp_length_floor').prop('hidden', high === 0).text('Month ' + high + ' has already been assigned, so the program cannot be shorter than ' + high + ' months.');
        $('#tp_length_removed').prop('hidden', true);
        $('#tp_length_confirm').prop('hidden', true);
        $('#tp_length_save').prop('hidden', false);
        modal('tp_length_modal').show();
    });

    $("#tp_length_value").on("input", function () {
        $('#tp_length_removed').prop('hidden', true);
        $('#tp_length_confirm').prop('hidden', true);
        $('#tp_length_save').prop('hidden', false);
    });

    function send_length(confirm, button) {
        var v = $('#tp_length_value').val().trim();
        if (!/^\d+$/.test(v) || num(v) < 1 || num(v) > 600) {
            $('#tp_length_value').addClass('is-invalid').trigger('focus');
            toastr.error('Enter a whole number of months from 1 to 600.');
            return;
        }
        $('#tp_length_value').removeClass('is-invalid');
        api('training_program_length', {
            program_id: PROGRAM_ID,
            length_months: v,
            confirm: confirm ? '1' : '0'
        }, button, function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            if (obj.needs_confirm) {
                var html = '';
                obj.removed_months.forEach(function (m) {
                    var items = obj.removed.filter(function (r) {
                        return r.month === m;
                    }).map(function (r) {
                        return r.title;
                    });
                    html += '<li><strong>' + esc(month_name(m)) + '</strong>' + (items.length > 0 ? ': ' + esc(items.join(', ')) : ', empty') + '</li>';
                });
                $('#tp_length_list').html(html);
                $('#tp_length_removed').prop('hidden', false);
                $('#tp_length_save').prop('hidden', true);
                $('#tp_length_confirm').prop('hidden', false).trigger('focus');
                return;
            }
            modal('tp_length_modal').hide();
            toastr.success(obj.message);
            load();
        });
    }

    $("#tp_length_save").click(function () {
        send_length(false, '#tp_length_save');
    });

    $("#tp_length_confirm").click(function () {
        send_length(true, '#tp_length_confirm');
    });

    $("#tp_fill_open").click(function () {
        api('training_program_fill_suggest', {
            program_id: PROGRAM_ID
        }, '#tp_fill_open', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            var html = '';
            obj.suggestions.forEach(function (s) {
                var id = 'tp_fill_' + s.month;
                html += '<div class="row tfill__row"><div class="col-md-3"><label class="tfill__label" for="' + id + '">' + esc(month_name(s.month)) + (calendar_label(s.month) ? ' <span class="tmonth__date">' + esc(calendar_label(s.month)) + '</span>' : '') + '</label></div><div class="col-md-9"><div class="form-group">';
                html += '<select class="form-select tp_fill_pick" id="' + id + '" data-month="' + s.month + '" data-style="form-control" data-container="body" data-live-search="true" data-size="8"><option value="0">Leave Empty</option>';
                obj.candidates.forEach(function (c) {
                    html += '<option value="' + num(c.id) + '"' + (num(c.id) === num(s.module_id) ? ' selected' : '') + '>' + esc(c.title + (c.module_status !== 'Published' ? ' (Draft)' : '')) + '</option>';
                });
                html += '</select></div></div></div>';
            });
            $('#tp_fill_rows').html(html);
            $('#tp_fill_empty').prop('hidden', obj.suggestions.length > 0);
            $('#tp_fill_apply').prop('disabled', obj.suggestions.length === 0);
            modal('tp_fill_modal').show();
        });
    });

    $("#tp_fill_apply").click(function () {
        var picks = [];
        var seen = {};
        var repeat = '';
        $('#tp_fill_rows .tp_fill_pick').each(function () {
            var id = num($(this).val());
            if (id === 0) {
                return;
            }
            if (seen[id]) {
                repeat = $(this).find('option:selected').text();
            }
            seen[id] = true;
            picks.push({
                month: num($(this).data('month')),
                module_id: id
            });
        });
        if (repeat !== '') {
            toastr.error(repeat + ' is chosen for more than one month.');
            return;
        }
        api('training_program_fill_apply', {
            program_id: PROGRAM_ID,
            picks: JSON.stringify(picks)
        }, '#tp_fill_apply', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            modal('tp_fill_modal').hide();
            toastr.success(obj.message);
            load();
        });
    });

    $("#tp_yearly_cert").click(function () {
        api('training_program_yearly', {
            program_id: PROGRAM_ID,
            slot_kind: 'Certificate'
        }, '#tp_yearly_cert', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            load();
        });
    });

    $("#tp_yearly_assess").click(function () {
        open_library('yearly', {
            kind: 'Assessment'
        });
    });

    function open_track(id) {
        editing_track = id;
        var t = S.tracks.filter(function (x) {
            return num(x.id) === id;
        })[0];
        $('#tp_track_title').text(t ? 'Edit Track' : 'Add Track');
        $('#tp_track_name').val(t ? t.track_name : '').removeClass('is-invalid');
        $('#tp_track_departments').val(t ? String(t.match_departments).split(/,\s*/).filter(Boolean).join('\n') : '');
        $('#tp_track_titles').val(t ? String(t.match_job_titles).split(/,\s*/).filter(Boolean).join('\n') : '');
        $('#tp_track_remove').prop('hidden', !t);
        modal('tp_track_modal').show();
    }

    $("#tp_track_add").click(function () {
        open_track(0);
    });

    $("#tp_tracks").on("click", ".tp_track_edit", function () {
        open_track(num($(this).data('id')));
    });

    $('#tp_track_modal').on('shown.bs.modal', function () {
        $('#tp_track_name').trigger('focus');
    });

    $("#tp_track_save").click(function () {
        var name = $('#tp_track_name').val().trim();
        if (name === '') {
            $('#tp_track_name').addClass('is-invalid').trigger('focus');
            toastr.error('Enter a track name.');
            return;
        }
        api('training_program_track_save', {
            program_id: PROGRAM_ID,
            track_id: editing_track,
            track_name: name,
            match_departments: $('#tp_track_departments').val(),
            match_job_titles: $('#tp_track_titles').val()
        }, '#tp_track_save', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            modal('tp_track_modal').hide();
            toastr.success(obj.message);
            load();
        });
    });

    $("#tp_track_remove").click(function () {
        api('training_program_track_remove', {
            program_id: PROGRAM_ID,
            track_id: editing_track
        }, '#tp_track_remove', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            modal('tp_track_modal').hide();
            toastr.success(obj.message);
            load();
        });
    });

    $("#tp_template_open").click(function () {
        $('#tp_template_name').val(S.program.title + (KIND === 'Template' ? ' Copy' : ' Template')).removeClass('is-invalid');
        modal('tp_template_modal').show();
    });

    $('#tp_template_modal').on('shown.bs.modal', function () {
        $('#tp_template_name').trigger('focus').trigger('select');
    });

    $("#tp_template_save").click(function () {
        var name = $('#tp_template_name').val().trim();
        if (name === '') {
            $('#tp_template_name').addClass('is-invalid').trigger('focus');
            toastr.error('Enter a title.');
            return;
        }
        api('training_template_create_from', {
            program_id: PROGRAM_ID,
            title: name
        }, '#tp_template_save', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            window.location.href = '/training/program/id/' + num(obj.program_id);
        });
    });

    $(".tp_status").click(function () {
        var action = $(this).data('action');
        var labels = {
            pause: {
                title: 'Pause Program',
                text: 'Pause this program? No new training is assigned while it is paused.',
                button: 'Pause Program'
            },
            resume: {
                title: 'Resume Program',
                text: 'Resume this program? Monthly training starts being assigned again.',
                button: 'Resume Program'
            },
            archive: {
                title: 'Archive',
                text: 'Archive ' + S.program.title + '? It can no longer be changed.',
                button: 'Archive'
            }
        };
        ask(labels[action].title, labels[action].text, labels[action].button, function (btn) {
            api('training_program_status', {
                program_id: PROGRAM_ID,
                status_action: action
            }, btn, function (obj) {
                if (!obj.success) {
                    toastr.error(obj.message);
                    return;
                }
                window.location.reload();
            });
        }, action === 'archive');
    });

    $("#tp_launch_open").click(function () {
        $('#tp_ready_loading').prop('hidden', false);
        $('#tp_ready_blockers, #tp_ready_warnings, #tp_ready_ok').prop('hidden', true);
        $('#tp_launch_confirm').prop('checked', false);
        $('#tp_launch_go').prop('disabled', true);
        modal('tp_launch_modal').show();
        api('training_program_readiness', {
            program_id: PROGRAM_ID
        }, null, function (obj) {
            $('#tp_ready_loading').prop('hidden', true);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            $('#tp_ready_blockers_list').html(obj.blockers.map(function (b) {
                return '<li>' + esc(b) + '</li>';
            }).join(''));
            $('#tp_ready_warnings_list').html(obj.warnings.map(function (w) {
                return '<li>' + esc(w) + '</li>';
            }).join(''));
            $('#tp_ready_blockers').prop('hidden', obj.blockers.length === 0);
            $('#tp_ready_warnings').prop('hidden', obj.warnings.length === 0);
            $('#tp_ready_ok').prop('hidden', !obj.ready);
            var future = S.program.start_date > obj.today;
            $('#tp_ready_text').text('Launching ' + (future ? 'schedules the program to start on ' + nice_date(S.program.start_date) : 'starts the program now') + '. Nothing is assigned or emailed at launch; monthly training goes out on the schedule.');
        });
    });

    $("#tp_launch_confirm").change(function () {
        $('#tp_launch_go').prop('disabled', !$(this).is(':checked'));
    });

    $("#tp_launch_go").click(function () {
        api('training_program_launch', {
            program_id: PROGRAM_ID,
            confirm: '1'
        }, '#tp_launch_go', function (obj) {
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            modal('tp_launch_modal').hide();
            load();
        });
    });

    if ($('#tp_settings_form').length > 0 && typeof TrainingSettingsForm !== 'undefined') {
        settings_form = TrainingSettingsForm.create({
            container: '#tp_settings_form',
            scope: KIND === 'Template' ? 'Template' : 'Program',
            program_id: PROGRAM_ID,
            prefix: 'tps',
            editable: CAN_EDIT,
            on_change: function (dirty) {
                $('#tp_settings_save').prop('disabled', !dirty);
                $('#tp_settings_status').text(dirty ? 'Unsaved changes' : 'All changes saved');
            }
        });
        settings_form.load();
    }

    $("#tp_settings_save").click(function () {
        settings_form.save('#tp_settings_save', function () {
            load();
        });
    });

    load();
});
