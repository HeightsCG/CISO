var TrainingModuleEditor = (function () {

    var TYPE_NAMES = {
        lesson: 'Lesson',
        quiz: 'Quiz',
        signoff: 'Policy Sign-Off'
    };

    var EXERCISE_NAMES = {
        checklist: 'Checklist Exercise',
        sorting: 'Sorting Exercise',
        choose_response: 'Choose a Response Exercise',
        branching: 'Branching Scenario',
        written: 'Written Response',
        upload: 'File Upload'
    };

    var TYPE_ICONS = {
        lesson: 'fa-book-open',
        quiz: 'fa-circle-question',
        signoff: 'fa-signature',
        checklist: 'fa-list-check',
        sorting: 'fa-layer-group',
        choose_response: 'fa-hand-pointer',
        branching: 'fa-code-branch',
        written: 'fa-pen-line',
        upload: 'fa-upload'
    };

    var ROLE_NAMES = {
        monthly: 'Monthly',
        onboarding: 'Onboarding',
        assessment: 'Assessment',
        track: 'Track'
    };

    var UPLOAD_TYPES = [
        'pdf',
        'png',
        'jpg',
        'jpeg',
        'gif',
        'webp',
        'txt',
        'docx',
        'xlsx',
        'pptx',
        'csv'
    ];

    function clone(value) {
        return JSON.parse(JSON.stringify(value));
    }

    function item_name(item) {
        if (item.type === 'exercise') {
            return EXERCISE_NAMES[item.exercise_type] || 'Exercise';
        }
        return TYPE_NAMES[item.type] || 'Item';
    }

    function item_icon(item) {
        return TYPE_ICONS[item.type === 'exercise' ? item.exercise_type : item.type] || 'fa-square';
    }

    function new_choice(text, correct) {
        return {
            text: text,
            correct: correct
        };
    }

    function new_option(best) {
        return {
            text: '',
            best: best,
            feedback: ''
        };
    }

    function new_card(category) {
        return {
            text: '',
            category: category,
            explanation: ''
        };
    }

    function new_branch(next) {
        return {
            text: '',
            next: next,
            feedback: ''
        };
    }

    function new_ending(outcome) {
        return {
            text: '',
            end: true,
            outcome: outcome
        };
    }

    function new_item(type, exercise_type) {
        if (type === 'lesson') {
            return {
                type: 'lesson',
                title: '',
                required: true,
                body: ''
            };
        }
        if (type === 'signoff') {
            return {
                type: 'signoff',
                title: '',
                required: true,
                policy_text: ''
            };
        }
        if (type === 'quiz') {
            return {
                type: 'quiz',
                title: 'Knowledge Check',
                required: true,
                questions: [
                    new_question()
                ]
            };
        }
        var data = {};
        if (exercise_type === 'checklist') {
            data = {
                items: []
            };
        } else if (exercise_type === 'sorting') {
            data = {
                categories: [
                    'Safe',
                    'Suspicious'
                ],
                cards: [
                    new_card('Safe'),
                    new_card('Suspicious')
                ]
            };
        } else if (exercise_type === 'choose_response') {
            data = {
                scenario: '',
                options: [
                    new_option(true),
                    new_option(false)
                ]
            };
        } else if (exercise_type === 'branching') {
            data = {
                start: 'n1',
                nodes: {
                    n1: {
                        text: '',
                        choices: [
                            new_branch('n2'),
                            new_branch('n3')
                        ]
                    },
                    n2: new_ending('good'),
                    n3: new_ending('poor')
                }
            };
        } else if (exercise_type === 'written') {
            data = {
                prompt: '',
                guidance: '',
                min_words: 20
            };
        } else if (exercise_type === 'upload') {
            data = {
                prompt: '',
                accept: [
                    'pdf',
                    'png',
                    'jpg'
                ],
                max_mb: 5
            };
        }
        return {
            type: 'exercise',
            exercise_type: exercise_type,
            title: '',
            required: true,
            instructions: '',
            data: data
        };
    }

    function new_question() {
        return {
            prompt: '',
            choices: [
                new_choice('', true),
                new_choice('', false),
                new_choice('', false)
            ],
            explanation: '',
            lesson: 1
        };
    }

    function field(id, label, control, cols) {
        return '<div class="' + (cols || 'col-12') + '"><div class="form-group"><label for="' + id + '">' + esc(label) + '</label>' + control + '</div></div>';
    }

    function text_input(id, value, max) {
        return '<input type="text" class="form-control" id="' + id + '" maxlength="' + (max || 500) + '" value="' + esc(value || '') + '">';
    }

    function textarea(id, value, rows, max) {
        return '<textarea class="form-control" id="' + id + '" rows="' + (rows || 3) + '" maxlength="' + (max || 3000) + '">' + esc(value || '') + '</textarea>';
    }

    function number_input(id, value, min, max) {
        return '<input type="number" class="form-control" id="' + id + '" min="' + min + '" max="' + max + '" step="1" value="' + esc(String(value === undefined || value === null ? '' : value)) + '">';
    }

    function select(id, options, value) {
        var html = '<select class="form-select" id="' + id + '" data-style="form-control">';
        options.forEach(function (o) {
            html += '<option value="' + esc(String(o[0])) + '"' + (String(o[0]) === String(value) ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
        });
        return html + '</select>';
    }

    function small_button(cls, label, icon, data) {
        return '<button type="button" class="btn btn--icon ' + cls + '" aria-label="' + esc(label) + '" title="' + esc(label) + '"' + (data || '') + '><i class="fa-regular ' + icon + '"></i></button>';
    }

    function lines(value) {
        return String(value || '').split('\n').map(function (x) {
            return x.trim();
        }).filter(function (x) {
            return x !== '';
        });
    }

    function val(id) {
        return String($('#' + id).val() || '');
    }

    function int_val(id, fallback) {
        var n = parseInt(val(id), 10);
        return isNaN(n) ? fallback : n;
    }

    function format_date(value) {
        if (!value) {
            return '';
        }
        var d = new Date(String(value).replace(' ', 'T'));
        if (isNaN(d.getTime())) {
            return String(value);
        }
        return d.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric'
        });
    }

    function start(root_selector) {

        var root = $(root_selector);
        var module_id = Number(root.data('module-id'));
        var can_edit = root.data('can-edit') === 1 || root.data('can-edit') === '1';
        var state = {
            module: null,
            content: null,
            errors: [],
            program_types: [],
            standard_choices: [],
            policy_choices: []
        };
        var editing = {
            index: -1,
            draft: null
        };
        var sortable = null;

        function lesson_titles() {
            var out = [];
            (state.content.items || []).forEach(function (item) {
                if (item.type === 'lesson') {
                    out.push(item.title || ('Lesson ' + (out.length + 1)));
                }
            });
            return out;
        }

        function render_header() {
            var m = state.module;
            $('#tmod_title').text(state.content.title || m.title);
            $('#do_archive').prop('hidden', m.module_status === 'Archived');
            $('#do_unarchive').prop('hidden', m.module_status !== 'Archived');
            $('#do_publish_open').prop('disabled', m.module_status === 'Archived');
        }

        function meta_row(label, value) {
            if (value === '' || value === null || value === undefined) {
                return '';
            }
            return '<dt>' + esc(label) + '</dt><dd>' + esc(value) + '</dd>';
        }

        function status_row() {
            var m = state.module;
            var cls = m.module_status === 'Published' ? 'status--ok' : (m.module_status === 'Archived' ? 'status--info' : 'status--moderate');
            var text = m.module_status;
            if (m.module_status === 'Published' && m.published_version_number > 0) {
                text += ', Version ' + m.published_version_number;
            }
            var html = '<dt>Status</dt><dd><span class="status ' + cls + '">' + esc(text) + '</span>';
            if (m.has_unpublished_changes) {
                html += ' <span class="badge badge--inactive">Unpublished Changes</span>';
            }
            html += '</dd>';
            html += '<dt>Review</dt><dd><span class="status ' + (m.review_status === 'Reviewed' ? 'status--ok' : 'status--moderate') + '">' + esc(m.review_status) + '</span></dd>';
            return html;
        }

        function render_meta() {
            var c = state.content;
            var html = status_row();
            html += meta_row('Program Type', c.program_type || state.module.type_name);
            html += meta_row('Role', ROLE_NAMES[c.module_role] || c.module_role);
            html += meta_row('Level', c.level);
            html += meta_row('Estimated Minutes', c.estimated_minutes ? String(c.estimated_minutes) : '');
            html += meta_row('Topics', (c.topics || []).join(', '));
            html += meta_row('Standards', (c.standards || []).join(', '));
            html += meta_row('Summary', c.summary);
            html += meta_row('Goal', c.goal);
            html += '<dt>Key</dt><dd><code>' + esc(state.module.module_key) + '</code></dd>';
            $('#tmod_meta').html(html);
        }

        function render_merge(fields) {
            if (!fields || fields.length === 0) {
                $('#tmod_merge').html('<p class="tiles__empty">This module uses no merge fields.</p>');
                return;
            }
            var html = '<ul class="tmod__merge">';
            fields.forEach(function (f) {
                html += '<li><code>{{' + esc(f.field) + '}}</code> ';
                if (!f.known) {
                    html += '<span class="status status--critical">Unknown Field</span>';
                } else if (f.empty) {
                    html += '<span class="status status--high">Not Set in Settings</span>';
                } else {
                    html += '<span class="tmod__merge-value">' + esc(f.value) + '</span>';
                }
                html += '</li>';
            });
            $('#tmod_merge').html(html + '</ul>');
        }

        function render_versions(versions) {
            var rows = '';
            versions.forEach(function (v) {
                rows += '<tr class="rowlink"><td><a class="rowlink__a" href="/training/module_preview/id/' + module_id + '/version/' + Number(v.id) + '" target="_blank" rel="noopener">Version ' + Number(v.version_number) + '</a>'
                    + (v.change_note ? '<span class="roster__sub">' + esc(v.change_note) + '</span>' : '') + '</td>'
                    + '<td>' + esc(format_date(v.date_published)) + '</td>'
                    + '<td>' + esc(v.published_by_name || '') + '</td></tr>';
            });
            $('#tmod_versions tbody').html(rows);
            $('#tmod_versions').prop('hidden', versions.length === 0);
            $('#tmod_versions_empty').prop('hidden', versions.length > 0);
        }

        function render_problems() {
            var html = '';
            state.errors.slice(0, 50).forEach(function (e) {
                html += '<li>' + esc(e) + '</li>';
            });
            if (state.errors.length > 50) {
                html += '<li>' + esc('And ' + (state.errors.length - 50) + ' more.') + '</li>';
            }
            $('#tmod_problems').html(html).prop('hidden', state.errors.length === 0);
        }

        function render_items() {
            var items = state.content.items || [];
            var html = '';
            items.forEach(function (item, i) {
                html += '<li class="tmod__item" data-index="' + i + '">';
                if (can_edit) {
                    html += '<span class="tmod__handle" aria-hidden="true"><i class="fa-regular fa-grip-dots-vertical"></i></span>';
                }
                html += '<span class="tmod__num">' + (i + 1) + '</span>'
                    + '<i class="fa-regular ' + item_icon(item) + ' tmod__icon" aria-hidden="true"></i>'
                    + '<button type="button" class="tmod__open" data-index="' + i + '"><span class="tmod__item-title">' + esc(item.title || 'Untitled') + '</span><span class="roster__sub">' + esc(item_name(item)) + '</span></button>';
                if (can_edit) {
                    html += '<button type="button" class="badge tmod__req' + (item.required ? ' is-required' : '') + '" data-index="' + i + '" aria-pressed="' + (item.required ? 'true' : 'false') + '" title="Switch Required or Optional">' + (item.required ? 'Required' : 'Optional') + '</button>'
                        + '<span class="tmod__tools">'
                        + small_button('tmod__up', 'Move Up', 'fa-arrow-up', ' data-index="' + i + '"' + (i === 0 ? ' disabled' : ''))
                        + small_button('tmod__down', 'Move Down', 'fa-arrow-down', ' data-index="' + i + '"' + (i === items.length - 1 ? ' disabled' : ''))
                        + small_button('tmod__remove', 'Remove', 'fa-trash', ' data-index="' + i + '"')
                        + '</span>';
                } else {
                    html += '<span class="badge badge--inactive">' + (item.required ? 'Required' : 'Optional') + '</span>';
                }
                html += '</li>';
            });
            $('#tmod_items').html(html);
            $('#tmod_items_empty').text('No items yet.').prop('hidden', items.length > 0);

            if (can_edit && window.Sortable && !sortable) {
                sortable = new Sortable(document.getElementById('tmod_items'), {
                    handle: '.tmod__handle',
                    animation: 150,
                    onEnd: function (event) {
                        if (event.oldIndex === event.newIndex) {
                            return;
                        }
                        var moved = state.content.items.splice(event.oldIndex, 1)[0];
                        state.content.items.splice(event.newIndex, 0, moved);
                        save('Order saved');
                    }
                });
            }
        }

        function render_all(obj) {
            state.module = obj.module;
            state.content = obj.content;
            if (!Array.isArray(state.content.items)) {
                state.content.items = [];
            }
            state.errors = obj.errors || [];
            render_header();
            render_meta();
            render_merge(obj.merge_fields);
            render_problems();
            render_items();
        }

        function load() {
            ApiDataSvc.apiCall('post', 'training_module_load', {
                module_id: module_id
            }, function (data) {
                var obj = JSON.parse(data);
                if (!obj.success) {
                    toastr.error(obj.message);
                    return;
                }
                state.program_types = obj.program_types;
                state.standard_choices = obj.standard_choices || [];
                state.policy_choices = obj.policy_choices || [];
                render_versions(obj.versions);
                render_all(obj);
            });
        }

        function save(message, button, done) {
            if (button) {
                set_loading(button, true);
            }
            ApiDataSvc.apiCall('post', 'training_module_save', {
                module_id: module_id,
                content: JSON.stringify(state.content)
            }, function (data) {
                if (button) {
                    set_loading(button, false);
                }
                var obj = JSON.parse(data);
                if (!obj.success) {
                    set_loading('#do_tmod_confirm', false);
                    toastr.error(obj.message);
                    load();
                    return;
                }
                render_all(obj);
                toastr.success(message || obj.message);
                if (done) {
                    done();
                }
            });
        }

        function form_common(d) {
            var html = '<div class="row">';
            html += field('ie_title', 'Title', text_input('ie_title', d.title, 150), 'col-md-9');
            html += '<div class="col-md-3"><div class="form-group tmod__switch"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="ie_required"' + (d.required ? ' checked' : '') + '><label class="form-check-label" for="ie_required">Required</label></div></div></div>';
            return html + '</div>';
        }

        function form_html(d) {
            var html = form_common(d);
            var dd = d.data || {};
            if (d.type === 'lesson') {
                html += '<div class="row">' + field('ie_body', 'Lesson Text', textarea('ie_body', d.body, 14, 30000) + '<small class="form-text">Leave a blank line between paragraphs. Start a line with a hyphen and a space for a bullet.</small>') + '</div>';
            } else if (d.type === 'signoff') {
                var policy_options = [
                    [
                        '',
                        'No Policy Named'
                    ]
                ];
                state.policy_choices.forEach(function (p) {
                    policy_options.push([
                        p,
                        p
                    ]);
                });
                html += '<div class="row">' + field('ie_policy_name', 'Policy', select('ie_policy_name', policy_options, d.policy_name || '')) + '</div>';
                html += '<div class="row">' + field('ie_policy', 'Policy Statement', textarea('ie_policy', d.policy_text, 5, 5000)) + '</div>';
            } else if (d.type === 'quiz') {
                html += quiz_html(d);
            } else {
                html += '<div class="row">' + field('ie_instructions', 'Instructions', textarea('ie_instructions', d.instructions, 3, 3000)) + '</div>';
                if (d.exercise_type === 'checklist') {
                    html += '<div class="row">' + field('ie_check_items', 'Checklist Items', textarea('ie_check_items', (dd.items || []).join('\n'), 8, 10000) + '<small class="form-text">One item per line.</small>') + '</div>';
                } else if (d.exercise_type === 'sorting') {
                    html += sorting_html(dd);
                } else if (d.exercise_type === 'choose_response') {
                    html += choose_html(dd);
                } else if (d.exercise_type === 'branching') {
                    html += branching_html(dd);
                } else if (d.exercise_type === 'written') {
                    html += '<div class="row">' + field('ie_prompt', 'Prompt', textarea('ie_prompt', dd.prompt, 4, 3000))
                        + field('ie_guidance', 'Guidance', textarea('ie_guidance', dd.guidance, 3, 3000), 'col-md-9')
                        + field('ie_min_words', 'Minimum Words', number_input('ie_min_words', dd.min_words === undefined ? 0 : dd.min_words, 0, 1000), 'col-md-3') + '</div>';
                } else if (d.exercise_type === 'upload') {
                    var checks = '';
                    UPLOAD_TYPES.forEach(function (ext) {
                        checks += '<div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="ie_accept_' + ext + '"' + ((dd.accept || []).indexOf(ext) !== -1 ? ' checked' : '') + '><label class="form-check-label" for="ie_accept_' + ext + '">' + ext.toUpperCase() + '</label></div>';
                    });
                    html += '<div class="row">' + field('ie_prompt', 'Prompt', textarea('ie_prompt', dd.prompt, 4, 3000))
                        + '<div class="col-md-9"><div class="form-group"><span class="tmod__label">Accepted File Types</span><div class="tmod__checks">' + checks + '</div></div></div>'
                        + field('ie_max_mb', 'Largest File (MB)', number_input('ie_max_mb', dd.max_mb || 5, 1, 25), 'col-md-3') + '</div>';
                }
            }
            return html;
        }

        function sorting_html(dd) {
            var cats = dd.categories || [];
            var options = cats.map(function (c) {
                return [c, c];
            });
            var html = '<div class="row">' + field('ie_categories', 'Categories', textarea('ie_categories', cats.join('\n'), 3, 600) + '<small class="form-text">Two to six, one per line.</small>') + '</div>';
            html += '<h3 class="tmod__subhead">Cards</h3>';
            (dd.cards || []).forEach(function (card, i) {
                html += '<div class="tmod__block"><div class="row">'
                    + field('ie_card_text_' + i, 'Card ' + (i + 1), textarea('ie_card_text_' + i, card.text, 2, 500), 'col-md-6')
                    + field('ie_card_cat_' + i, 'Category', select('ie_card_cat_' + i, options, card.category), 'col-md-3')
                    + '<div class="col-md-3 tmod__block-tools">' + small_button('ie_remove', 'Remove Card', 'fa-trash', ' data-list="cards" data-index="' + i + '"') + '</div>'
                    + field('ie_card_expl_' + i, 'Explanation', text_input('ie_card_expl_' + i, card.explanation, 1000))
                    + '</div></div>';
            });
            html += '<button type="button" class="btn btn--secondary ie_add" data-list="cards"><i class="fa-regular fa-plus"></i> Add Card</button>';
            return html;
        }

        function choose_html(dd) {
            var opts = dd.options || [];
            var best = 0;
            opts.forEach(function (o, i) {
                if (o.best) {
                    best = i;
                }
            });
            var html = '<div class="row">' + field('ie_scenario', 'Scenario', textarea('ie_scenario', dd.scenario, 4, 3000)) + '</div>';
            html += '<h3 class="tmod__subhead">Options</h3>';
            opts.forEach(function (o, i) {
                html += '<div class="tmod__block"><div class="row">'
                    + field('ie_opt_text_' + i, 'Option ' + (i + 1), textarea('ie_opt_text_' + i, o.text, 2, 1000), 'col-md-10')
                    + '<div class="col-md-2 tmod__block-tools">' + small_button('ie_remove', 'Remove Option', 'fa-trash', ' data-list="options" data-index="' + i + '"') + '</div>'
                    + field('ie_opt_fb_' + i, 'Feedback', text_input('ie_opt_fb_' + i, o.feedback, 1000))
                    + '</div></div>';
            });
            html += '<div class="row">' + field('ie_best', 'Best Option', select('ie_best', opts.map(function (o, i) {
                return [i, 'Option ' + (i + 1)];
            }), best), 'col-md-4') + '</div>';
            html += '<button type="button" class="btn btn--secondary ie_add" data-list="options"><i class="fa-regular fa-plus"></i> Add Option</button>';
            return html;
        }

        function branching_html(dd) {
            var ids = Object.keys(dd.nodes || {});
            var id_options = ids.map(function (id) {
                return [id, 'Step ' + id];
            });
            var html = '<div class="row">' + field('ie_start', 'First Step', select('ie_start', id_options, dd.start), 'col-md-4') + '</div>';
            var kind_options = [
                [
                    'continue',
                    'Offers Choices'
                ],
                [
                    'good',
                    'Ends Well'
                ],
                [
                    'poor',
                    'Ends Poorly'
                ]
            ];
            ids.forEach(function (id, j) {
                var node = dd.nodes[id];
                var kind = node.end ? (node.outcome === 'good' ? 'good' : 'poor') : 'continue';
                html += '<div class="tmod__block"><div class="tmod__block-head"><h3 class="tmod__subhead">Step ' + esc(id) + '</h3>' + small_button('ie_node_remove', 'Remove Step', 'fa-trash', ' data-node="' + esc(id) + '"') + '</div><div class="row">'
                    + field('ie_node_text_' + j, 'Situation', textarea('ie_node_text_' + j, node.text, 3, 3000), 'col-md-8')
                    + field('ie_node_kind_' + j, 'This Step', select('ie_node_kind_' + j, kind_options, kind), 'col-md-4')
                    + '</div>';
                if (!node.end) {
                    (node.choices || []).forEach(function (c, k) {
                        html += '<div class="row tmod__choice">'
                            + field('ie_ch_text_' + j + '_' + k, 'Choice ' + (k + 1), text_input('ie_ch_text_' + j + '_' + k, c.text, 1000), 'col-md-5')
                            + field('ie_ch_next_' + j + '_' + k, 'Leads To', select('ie_ch_next_' + j + '_' + k, id_options, c.next), 'col-md-3')
                            + field('ie_ch_fb_' + j + '_' + k, 'Feedback', text_input('ie_ch_fb_' + j + '_' + k, c.feedback, 1000), 'col-md-3')
                            + '<div class="col-md-1 tmod__block-tools">' + small_button('ie_choice_remove', 'Remove Choice', 'fa-trash', ' data-node="' + esc(id) + '" data-index="' + k + '"') + '</div>'
                            + '</div>';
                    });
                    html += '<button type="button" class="btn btn--secondary ie_choice_add" data-node="' + esc(id) + '"><i class="fa-regular fa-plus"></i> Add Choice</button>';
                }
                html += '</div>';
            });
            html += '<button type="button" class="btn btn--secondary ie_node_add"><i class="fa-regular fa-plus"></i> Add Step</button>';
            return html;
        }

        function quiz_html(d) {
            var lessons = lesson_titles();
            var lesson_options = lessons.map(function (t, i) {
                return [i + 1, 'Lesson ' + (i + 1) + ': ' + t];
            });
            if (lesson_options.length === 0) {
                lesson_options = [
                    [
                        1,
                        'Add a Lesson First'
                    ]
                ];
            }
            var html = '';
            (d.questions || []).forEach(function (q, j) {
                var correct = 0;
                (q.choices || []).forEach(function (c, k) {
                    if (c.correct) {
                        correct = k;
                    }
                });
                html += '<div class="tmod__block"><div class="tmod__block-head"><h3 class="tmod__subhead">Question ' + (j + 1) + '</h3>' + small_button('ie_remove', 'Remove Question', 'fa-trash', ' data-list="questions" data-index="' + j + '"') + '</div><div class="row">'
                    + field('ie_q_prompt_' + j, 'Question', textarea('ie_q_prompt_' + j, q.prompt, 2, 1000))
                    + '</div>';
                (q.choices || []).forEach(function (c, k) {
                    html += '<div class="row tmod__choice">'
                        + field('ie_q_choice_' + j + '_' + k, 'Choice ' + (k + 1), text_input('ie_q_choice_' + j + '_' + k, c.text, 500), 'col-md-11')
                        + '<div class="col-md-1 tmod__block-tools">' + small_button('ie_qchoice_remove', 'Remove Choice', 'fa-trash', ' data-question="' + j + '" data-index="' + k + '"' + ((q.choices || []).length <= 3 ? ' disabled' : '')) + '</div>'
                        + '</div>';
                });
                html += '<div class="row">'
                    + field('ie_q_correct_' + j, 'Correct Choice', select('ie_q_correct_' + j, (q.choices || []).map(function (c, k) {
                        return [k, 'Choice ' + (k + 1)];
                    }), correct), 'col-md-4')
                    + field('ie_q_lesson_' + j, 'Taught In', select('ie_q_lesson_' + j, lesson_options, q.lesson), 'col-md-8')
                    + field('ie_q_expl_' + j, 'Explanation', textarea('ie_q_expl_' + j, q.explanation, 2, 2000))
                    + '</div>';
                if ((q.choices || []).length < 5) {
                    html += '<button type="button" class="btn btn--secondary ie_qchoice_add" data-question="' + j + '"><i class="fa-regular fa-plus"></i> Add Choice</button>';
                }
                html += '</div>';
            });
            html += '<button type="button" class="btn btn--secondary ie_add" data-list="questions"><i class="fa-regular fa-plus"></i> Add Question</button>';
            return html;
        }

        function read_form() {
            var d = editing.draft;
            d.title = val('ie_title').trim();
            d.required = $('#ie_required').is(':checked');
            if (d.type === 'lesson') {
                d.body = val('ie_body').replace(/\r\n/g, '\n').trim();
                return;
            }
            if (d.type === 'signoff') {
                d.policy_text = val('ie_policy').trim();
                var policy_name = val('ie_policy_name');
                if (policy_name) {
                    d.policy_name = policy_name;
                } else {
                    delete d.policy_name;
                }
                return;
            }
            if (d.type === 'quiz') {
                (d.questions || []).forEach(function (q, j) {
                    q.prompt = val('ie_q_prompt_' + j).trim();
                    var correct = int_val('ie_q_correct_' + j, 0);
                    (q.choices || []).forEach(function (c, k) {
                        c.text = val('ie_q_choice_' + j + '_' + k).trim();
                        c.correct = k === correct;
                    });
                    q.lesson = int_val('ie_q_lesson_' + j, 1);
                    q.explanation = val('ie_q_expl_' + j).trim();
                });
                return;
            }
            d.instructions = val('ie_instructions').trim();
            var dd = d.data;
            if (d.exercise_type === 'checklist') {
                dd.items = lines(val('ie_check_items'));
            } else if (d.exercise_type === 'sorting') {
                (dd.cards || []).forEach(function (card, i) {
                    card.text = val('ie_card_text_' + i).trim();
                    card.category = val('ie_card_cat_' + i);
                    card.explanation = val('ie_card_expl_' + i).trim();
                });
                dd.categories = lines(val('ie_categories')).slice(0, 6);
            } else if (d.exercise_type === 'choose_response') {
                dd.scenario = val('ie_scenario').trim();
                var best = int_val('ie_best', 0);
                (dd.options || []).forEach(function (o, i) {
                    o.text = val('ie_opt_text_' + i).trim();
                    o.feedback = val('ie_opt_fb_' + i).trim();
                    o.best = i === best;
                });
            } else if (d.exercise_type === 'branching') {
                dd.start = val('ie_start');
                Object.keys(dd.nodes).forEach(function (id, j) {
                    var node = dd.nodes[id];
                    node.text = val('ie_node_text_' + j).trim();
                    var kind = val('ie_node_kind_' + j);
                    if (!node.end) {
                        (node.choices || []).forEach(function (c, k) {
                            c.text = val('ie_ch_text_' + j + '_' + k).trim();
                            c.next = val('ie_ch_next_' + j + '_' + k);
                            c.feedback = val('ie_ch_fb_' + j + '_' + k).trim();
                        });
                    }
                    if (kind === 'continue') {
                        delete node.end;
                        delete node.outcome;
                        if (!Array.isArray(node.choices)) {
                            node.choices = [
                                new_branch(dd.start)
                            ];
                        }
                    } else {
                        node.end = true;
                        node.outcome = kind;
                        delete node.choices;
                    }
                });
            } else if (d.exercise_type === 'written') {
                dd.prompt = val('ie_prompt').trim();
                dd.guidance = val('ie_guidance').trim();
                dd.min_words = Math.max(0, Math.min(1000, int_val('ie_min_words', 0)));
            } else if (d.exercise_type === 'upload') {
                dd.prompt = val('ie_prompt').trim();
                dd.accept = UPLOAD_TYPES.filter(function (ext) {
                    return $('#ie_accept_' + ext).is(':checked');
                });
                dd.max_mb = Math.max(1, Math.min(25, int_val('ie_max_mb', 5)));
            }
        }

        function render_form() {
            $('#item_modal_body').html(form_html(editing.draft));
        }

        function open_item(index, draft) {
            editing.index = index;
            editing.draft = clone(draft);
            $('#item_modal_title').text((index < 0 ? 'Add ' : 'Edit ') + item_name(draft));
            $('#do_item_save').prop('hidden', !can_edit);
            render_form();
            if (!can_edit) {
                $('#item_modal_body').find('input, textarea, select, .btn').prop('disabled', true);
            }
            modal('item_modal').show();
        }

        function rerender(mutate) {
            read_form();
            mutate(editing.draft);
            render_form();
        }

        $("#item_modal_body").on("change", "#ie_categories", function () {
            rerender(function () {});
        });

        $("#item_modal_body").on("change", "[id^='ie_node_kind_']", function () {
            rerender(function () {});
        });

        $("#item_modal_body").on("click", ".ie_add", function () {
            var list = $(this).data('list');
            rerender(function (d) {
                if (list === 'cards') {
                    d.data.cards.push(new_card(d.data.categories[0] || ''));
                } else if (list === 'options') {
                    if (d.data.options.length < 6) {
                        d.data.options.push(new_option(false));
                    }
                } else if (list === 'questions') {
                    d.questions.push(new_question());
                }
            });
        });

        $("#item_modal_body").on("click", ".ie_remove", function () {
            var list = $(this).data('list');
            var index = Number($(this).data('index'));
            rerender(function (d) {
                if (list === 'questions') {
                    d.questions.splice(index, 1);
                } else {
                    d.data[list].splice(index, 1);
                    if (list === 'options' && d.data.options.length > 0 && !d.data.options.some(function (o) {
                        return o.best;
                    })) {
                        d.data.options[0].best = true;
                    }
                }
            });
        });

        $("#item_modal_body").on("click", ".ie_qchoice_add", function () {
            var j = Number($(this).data('question'));
            rerender(function (d) {
                if (d.questions[j].choices.length < 5) {
                    d.questions[j].choices.push(new_choice('', false));
                }
            });
        });

        $("#item_modal_body").on("click", ".ie_qchoice_remove", function () {
            var j = Number($(this).data('question'));
            var k = Number($(this).data('index'));
            rerender(function (d) {
                var q = d.questions[j];
                if (q.choices.length > 3) {
                    var was = q.choices[k].correct;
                    q.choices.splice(k, 1);
                    if (was) {
                        q.choices[0].correct = true;
                    }
                }
            });
        });

        $("#item_modal_body").on("click", ".ie_node_add", function () {
            rerender(function (d) {
                var n = 1;
                while (d.data.nodes['n' + n]) {
                    n++;
                }
                d.data.nodes['n' + n] = new_ending('good');
            });
        });

        $("#item_modal_body").on("click", ".ie_node_remove", function () {
            var id = String($(this).data('node'));
            rerender(function (d) {
                if (Object.keys(d.data.nodes).length <= 2) {
                    toastr.error('A scenario needs at least two steps.');
                    return;
                }
                delete d.data.nodes[id];
                var first = Object.keys(d.data.nodes)[0];
                if (d.data.start === id) {
                    d.data.start = first;
                }
                Object.keys(d.data.nodes).forEach(function (other) {
                    (d.data.nodes[other].choices || []).forEach(function (c) {
                        if (c.next === id) {
                            c.next = first;
                        }
                    });
                });
            });
        });

        $("#item_modal_body").on("click", ".ie_choice_add", function () {
            var id = String($(this).data('node'));
            rerender(function (d) {
                var node = d.data.nodes[id];
                if (node.choices.length < 6) {
                    node.choices.push(new_branch(d.data.start));
                }
            });
        });

        $("#item_modal_body").on("click", ".ie_choice_remove", function () {
            var id = String($(this).data('node'));
            var k = Number($(this).data('index'));
            rerender(function (d) {
                if (d.data.nodes[id].choices.length > 1) {
                    d.data.nodes[id].choices.splice(k, 1);
                }
            });
        });

        $("#do_item_save").click(function () {
            read_form();
            if (editing.draft.title === '') {
                $('#ie_title').addClass('is-invalid').focus();
                toastr.error('Enter a title.');
                return;
            }
            if (editing.index < 0) {
                state.content.items.push(editing.draft);
            } else {
                state.content.items[editing.index] = editing.draft;
            }
            save('Item saved', '#do_item_save', function () {
                modal('item_modal').hide();
            });
        });

        $("#tmod_add_menu").on("click", "[data-add]", function () {
            if (state.content.items.length >= 40) {
                toastr.error('A module may have at most 40 items.');
                return;
            }
            open_item(-1, new_item($(this).data('add'), $(this).data('exercise')));
        });

        $("#tmod_items").on("click", ".tmod__open", function () {
            var index = Number($(this).data('index'));
            open_item(index, state.content.items[index]);
        });

        $("#tmod_items").on("click", ".tmod__req", function () {
            var index = Number($(this).data('index'));
            state.content.items[index].required = !state.content.items[index].required;
            save(state.content.items[index].required ? 'Marked required' : 'Marked optional', this);
        });

        $("#tmod_items").on("click", ".tmod__up, .tmod__down", function () {
            var index = Number($(this).data('index'));
            var target = $(this).hasClass('tmod__up') ? index - 1 : index + 1;
            var items = state.content.items;
            if (target < 0 || target >= items.length) {
                return;
            }
            var moved = items.splice(index, 1)[0];
            items.splice(target, 0, moved);
            save('Order saved', this);
        });

        $("#tmod_items").on("click", ".tmod__remove", function () {
            var index = Number($(this).data('index'));
            ask('Remove Item', 'Remove "' + (state.content.items[index].title || 'this item') + '" from the draft? Published versions keep it.', 'Remove Item', function (done) {
                state.content.items.splice(index, 1);
                save('Item removed', null, done);
            });
        });

        function open_details() {
            var c = state.content;
            $('#d_title').val(c.title || '').removeClass('is-invalid');
            $('#d_minutes').val(c.estimated_minutes || 15);
            var types = '';
            state.program_types.forEach(function (t) {
                types += '<option value="' + esc(t.type_name) + '"' + (t.type_name === c.program_type ? ' selected' : '') + '>' + esc(t.type_name) + '</option>';
            });
            $('#d_type').html(types);
            $('#d_role').val(c.module_role || 'monthly');
            $('#d_level').val(c.level || 'Foundational');
            $('#d_topics').val((c.topics || []).join(', '));
            var checks = '';
            state.standard_choices.forEach(function (s, i) {
                checks += '<div class="form-check"><input class="form-check-input" type="checkbox" id="d_std_' + i + '"' + ((c.standards || []).indexOf(s) !== -1 ? ' checked' : '') + '><label class="form-check-label" for="d_std_' + i + '">' + esc(s) + '</label></div>';
            });
            $('#d_standards').html(checks === '' ? '<p class="tiles__empty">No standards are set up in Training settings.</p>' : checks);
            $('#d_summary').val(c.summary || '');
            $('#d_goal').val(c.goal || '');
            modal('details_modal').show();
        }

        $("#do_details_open, #do_details_open_icon").click(open_details);

        $("#do_details_save").click(function () {
            var title = $('#d_title').val().trim();
            if (title === '') {
                $('#d_title').addClass('is-invalid').focus();
                toastr.error('Enter a title.');
                return;
            }
            var topics = [];
            $('#d_topics').val().split(',').forEach(function (t) {
                t = t.trim().toLowerCase().replace(/\s+/g, ' ');
                if (t !== '' && topics.indexOf(t) === -1) {
                    topics.push(t);
                }
            });
            if (topics.length > 8) {
                $('#d_topics').addClass('is-invalid');
                toastr.error('Use at most 8 topics.');
                return;
            }
            var standards = state.standard_choices.filter(function (s, i) {
                return $('#d_std_' + i).is(':checked');
            });
            if (standards.length > 10) {
                toastr.error('Choose at most 10 standards.');
                return;
            }
            var c = state.content;
            c.title = title;
            c.estimated_minutes = Math.max(1, Math.min(240, parseInt($('#d_minutes').val(), 10) || 15));
            c.program_type = $('#d_type').val();
            c.module_role = $('#d_role').val();
            c.level = $('#d_level').val();
            c.topics = topics;
            c.standards = standards;
            c.summary = $('#d_summary').val().trim();
            c.goal = $('#d_goal').val().trim();
            save('Details saved', '#do_details_save', function () {
                modal('details_modal').hide();
            });
        });

        var pending_confirm = null;

        function ask(title, text, label, fn) {
            pending_confirm = fn;
            $('#tmod_confirm_title').text(title);
            $('#tmod_confirm_text').text(text);
            $('#do_tmod_confirm').text(label);
            modal('tmod_confirm_modal').show();
        }

        $("#do_tmod_confirm").click(function () {
            if (!pending_confirm) {
                return;
            }
            var fn = pending_confirm;
            set_loading('#do_tmod_confirm', true);
            fn(function () {
                set_loading('#do_tmod_confirm', false);
                pending_confirm = null;
                modal('tmod_confirm_modal').hide();
            });
        });

        function simple_action(action, button, after) {
            set_loading(button, true);
            ApiDataSvc.apiCall('post', action, {
                module_id: module_id
            }, function (data) {
                set_loading(button, false);
                var obj = JSON.parse(data);
                if (!obj.success) {
                    toastr.error(obj.message);
                    return;
                }
                after(obj);
            });
        }

        $("#do_copy").click(function () {
            simple_action('training_module_copy', '#do_copy', function (obj) {
                window.location.href = '/training/module/id/' + obj.module_id;
            });
        });

        $("#do_archive").click(function () {
            ask('Archive Module', 'Archive this module? It leaves the library list, and programs that already use it keep their published version.', 'Archive', function (done) {
                simple_action('training_module_archive', '#do_tmod_confirm', function (obj) {
                    toastr.success(obj.message);
                    done();
                    load();
                });
            });
        });

        $("#do_unarchive").click(function () {
            simple_action('training_module_unarchive', '#do_unarchive', function (obj) {
                toastr.success(obj.message);
                load();
            });
        });

        $("#do_publish_open").click(function () {
            var blocked = state.errors.length > 0;
            var errors = '';
            state.errors.forEach(function (e) {
                errors += '<li>' + esc(e) + '</li>';
            });
            $('#publish_errors').html(errors);
            $('#publish_blocked').prop('hidden', !blocked);
            $('#publish_ready').prop('hidden', blocked);
            $('#do_publish').prop('hidden', blocked);
            $('#publish_note').val('');
            $('#publish_reviewed').prop('checked', state.module.review_status === 'Reviewed');
            var next = state.module.published_version_number > 0 ? 'This publishes the current draft as a new version if it has changed since version ' + state.module.published_version_number + '. Programs already launched keep the version they started with.' : 'This publishes the current draft as version 1.';
            $('#publish_intro').text(next);
            modal('publish_modal').show();
        });

        $("#do_publish").click(function () {
            set_loading('#do_publish', true);
            ApiDataSvc.apiCall('post', 'training_module_publish', {
                module_id: module_id,
                change_note: $('#publish_note').val().trim(),
                mark_reviewed: $('#publish_reviewed').is(':checked') ? '1' : '0'
            }, function (data) {
                set_loading('#do_publish', false);
                var obj = JSON.parse(data);
                if (!obj.success) {
                    if (obj.errors) {
                        state.errors = obj.errors;
                        render_problems();
                        $('#do_publish_open').trigger('click');
                    }
                    toastr.error(obj.message);
                    return;
                }
                modal('publish_modal').hide();
                toastr.success(obj.message);
                load();
            });
        });

        load();
    }

    return {
        start: start
    };
})();
