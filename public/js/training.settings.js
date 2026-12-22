var TrainingSettingsForm = (function () {

    var TIMES = [];

    for (var h = 0; h < 24; h++) {
        for (var m = 0; m < 60; m += 30) {
            TIMES.push((h < 10 ? '0' : '') + h + ':' + (m === 0 ? '00' : '30'));
        }
    }

    function field_id(prefix, key) {
        return prefix + '_' + key;
    }

    function control_html(prefix, s, disabled) {
        var id = field_id(prefix, s.key);
        var dis = disabled ? ' disabled' : '';
        var html = '';

        if (s.type === 'int') {
            html += '<div class="input-group">';
            html += '<input type="number" class="form-control" id="' + id + '" min="' + s.min + '" max="' + s.max + '" step="1" value="' + esc(String(s.value)) + '"' + dis + '>';
            if (s.suffix) {
                html += '<span class="input-group-text">' + esc(s.suffix) + '</span>';
            }
            html += '</div>';
        } else if (s.type === 'text') {
            html += '<input type="text" class="form-control" id="' + id + '" maxlength="' + s.max + '" value="' + esc(String(s.value)) + '"' + dis + '>';
        } else if (s.type === 'longtext') {
            html += '<textarea class="form-control" id="' + id + '" rows="7" maxlength="' + s.max + '"' + dis + '>' + esc(String(s.value)) + '</textarea>';
        } else if (s.type === 'list') {
            html += '<textarea class="form-control" id="' + id + '" rows="5"' + dis + '>' + esc((s.value || []).join('\n')) + '</textarea>';
            html += '<small class="form-text">One per line.</small>';
        } else if (s.type === 'choice') {
            html += '<select class="form-select" id="' + id + '" data-style="form-control"' + dis + '>';
            for (var i = 0; i < s.choices.length; i++) {
                html += '<option value="' + esc(s.choices[i]) + '"' + (s.choices[i] === s.value ? ' selected' : '') + '>' + esc(s.choices[i]) + '</option>';
            }
            html += '</select>';
        } else if (s.type === 'time') {
            html += '<select class="form-select" id="' + id + '" data-style="form-control"' + dis + '>';
            for (var t = 0; t < TIMES.length; t++) {
                html += '<option value="' + TIMES[t] + '"' + (TIMES[t] === s.value ? ' selected' : '') + '>' + TIMES[t] + '</option>';
            }
            html += '</select>';
        }

        return html;
    }

    function read_value(prefix, s) {
        var el = $('#' + field_id(prefix, s.key));
        var v = el.val();

        if (s.type === 'list') {
            return String(v || '').split('\n').map(function (x) {
                return x.trim();
            }).filter(function (x) {
                return x !== '';
            });
        }

        return v;
    }

    function create(options) {
        var state = {
            settings: [],
            snapshot: '',
            scope: options.scope,
            program_id: options.program_id || 0,
            prefix: options.prefix || 'ts',
            container: $(options.container),
            on_change: options.on_change || function () {}
        };

        var GROUPS = [
            {
                title: 'Scoring and Deadlines',
                keys: ['passing_score', 'retake_limit', 'due_window_days']
            },
            {
                title: 'Contacts',
                keys: ['reporting_contact', 'emergency_contact']
            },
            {
                title: 'Monthly Email',
                keys: ['send_day', 'send_time', 'email_subject', 'email_message']
            },
            {
                title: 'When a Program Ends',
                keys: ['when_program_ends', 'renewal_notice_days', 'renewal_without_review']
            },
            {
                title: 'Records and Directory Sync',
                keys: ['record_retention_months', 'removal_review_limit']
            },
            {
                title: 'Standards and Policies',
                keys: ['standards', 'policies']
            }
        ];

        function by_key(key) {
            for (var i = 0; i < state.settings.length; i++) {
                if (state.settings[i].key === key) {
                    return state.settings[i];
                }
            }
            return null;
        }

        function render() {
            var html = '';
            var inherit = state.scope !== 'Firm';
            var parent_label = state.scope === 'Program' ? 'Template or Firm' : 'Firm';

            GROUPS.forEach(function (g) {
                html += '<section class="tset__group"><h3 class="tset__title">' + esc(g.title) + '</h3><div class="row">';
                g.keys.forEach(function (key) {
                    var s = by_key(key);
                    if (!s) {
                        return;
                    }
                    var wide = (s.type === 'longtext' || s.type === 'list' || key === 'email_subject');
                    var locked = inherit && !s.overridden;
                    html += '<div class="' + (wide ? 'col-12' : 'col-md-4') + '"><div class="form-group">';
                    html += '<label for="' + field_id(state.prefix, key) + '">' + esc(s.label) + '</label>';
                    html += control_html(state.prefix, s, locked || !options.editable);
                    if (inherit) {
                        html += '<div class="form-check tset__inherit"><input class="form-check-input" type="checkbox" id="' + field_id(state.prefix, key) + '_own" data-key="' + esc(key) + '"' + (s.overridden ? ' checked' : '') + (options.editable ? '' : ' disabled') + '>';
                        html += '<label class="form-check-label" for="' + field_id(state.prefix, key) + '_own">Override ' + esc(parent_label) + ' Value</label></div>';
                    }
                    html += '</div></div>';
                });
                html += '</div></section>';
            });

            state.container.html(html);
            state.snapshot = JSON.stringify(collect());

            state.container.find('input, textarea, select').on('input change', function () {
                state.on_change(is_dirty());
            });

            state.container.find('.tset__inherit input').on('change', function () {
                var key = $(this).data('key');
                var s = by_key(key);
                var own = $(this).is(':checked');
                s.overridden = own;
                var ctl = $('#' + field_id(state.prefix, key));
                ctl.prop('disabled', !own);
                if (ctl.is('select') && ctl.parent().hasClass('bootstrap-select')) {
                    ctl.selectpicker('refresh');
                }
                state.on_change(is_dirty());
            });
        }

        function collect() {
            var values = {};
            var cleared = [];
            state.settings.forEach(function (s) {
                if (state.scope !== 'Firm' && !s.overridden) {
                    cleared.push(s.key);
                    return;
                }
                values[s.key] = read_value(state.prefix, s);
            });
            return {
                values: values,
                cleared: cleared
            };
        }

        function is_dirty() {
            return JSON.stringify(collect()) !== state.snapshot;
        }

        function load(done) {
            ApiDataSvc.apiCall('post', 'training_settings_load', {
                scope: state.scope,
                program_id: state.program_id
            }, function (data) {
                var obj = JSON.parse(data);
                if (!obj.success) {
                    toastr.error(obj.message);
                    return;
                }
                state.settings = obj.settings;
                render();
                if (done) {
                    done(obj);
                }
            });
        }

        function save(button, done) {
            var payload = collect();
            set_loading(button, true);
            state.container.find('.is-invalid').removeClass('is-invalid');
            ApiDataSvc.apiCall('post', 'training_settings_save', {
                scope: state.scope,
                program_id: state.program_id,
                values: JSON.stringify(payload.values),
                cleared: JSON.stringify(payload.cleared)
            }, function (data) {
                var obj = JSON.parse(data);
                set_loading(button, false);
                if (obj.success) {
                    toastr.success(obj.message);
                    load(function () {
                        state.on_change(false);
                        if (done) {
                            done();
                        }
                    });
                    return;
                }
                if (obj.errors) {
                    Object.keys(obj.errors).forEach(function (k) {
                        $('#' + field_id(state.prefix, k)).addClass('is-invalid');
                    });
                }
                toastr.error(obj.message);
            });
        }

        return {
            load: load,
            save: save,
            is_dirty: is_dirty
        };
    }

    return {
        create: create
    };

})();
