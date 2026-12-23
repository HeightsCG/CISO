<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
<div class="page page--assessment">
    <div class="panel module__desc">
        <div class="panel__head">
            <h1 class="panel__title module__name"><button type="button" class="headline__edit" id="do_name_edit" title="Edit module"><span id="module_headline"><?php echo htmlspecialchars($this->crumb_title, ENT_QUOTES, 'UTF-8'); ?></span></button></h1>
            <div class="headline__actions">
                <button type="button" class="btn btn--destructive btn--trash" id="do_module_delete_open" aria-label="Delete module" title="Delete module"><i class="fa-regular fa-trash-can"></i></button>
                <button type="button" class="btn btn--icon" id="do_module_edit" aria-label="Edit module" title="Edit module"><i class="fa-regular fa-pen"></i></button>
                <a class="btn btn--icon" href="/training/take/preview/<?php echo (int) $this->module_id; ?>" target="_blank" rel="noopener" aria-label="Preview" title="Preview"><i class="fa-regular fa-eye"></i></a>
                <button type="button" class="btn btn--secondary btn--pill" id="do_unpublish" hidden>Unpublish</button>
                <button type="button" class="btn btn--primary btn--pill" id="do_publish" hidden>Publish</button>
            </div>
        </div>
        <div class="panel__body module__desc-edit" id="module_desc_body" role="button" tabindex="0" title="Edit module"<?php echo $this->module_details === '' ? ' hidden' : ''; ?>>
            <p class="module__desc-text" id="module_desc"><?php echo htmlspecialchars($this->module_details, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </div>

    <div class="row g-4 module__layout">
        <div class="col-lg-8">
            <div class="panel record__panel">
                <div class="panel__head">
                    <h2 class="panel__title">Video</h2>
                    <span class="page__actions" id="video_menu" hidden>
                        <button type="button" class="btn btn--trash" id="do_video_remove_open" aria-label="Remove video" title="Remove video"><i class="fa-regular fa-trash-can"></i></button>
                        <button type="button" class="btn btn--icon" id="do_video_replace" aria-label="Replace video" title="Replace video"><i class="fa-regular fa-arrow-up-from-bracket"></i></button>
                    </span>
                </div>
                <div class="panel__body">
                    <div class="module__stage" id="video_stage">
                        <p class="tiles__empty" id="video_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading video&hellip;</p>
                        <div class="settings settings--single" id="video_empty" hidden>
                            <div class="dropzone" id="video_dropzone" tabindex="0" role="button" aria-label="Upload video">
                                <span class="dropzone__badge"><i class="fa-regular fa-film" aria-hidden="true"></i></span>
                                <p class="dropzone__lead">Drop a video here</p>
                                <p class="dropzone__meta">MP4, WebM or MOV, up to 500 MB</p>
                            </div>
                        </div>
                        <video class="module__player" id="video_player" controls preload="metadata" playsinline hidden></video>
                        <div class="module__upload" id="video_progress" hidden>
                            <div class="progress progress--lg" role="progressbar" aria-label="Upload progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="video_progressbar">
                                <span class="progress__bar" id="video_bar"></span>
                            </div>
                            <span class="progress__label" id="video_label">Uploading 0%</span>
                        </div>
                    </div>
                    <input type="file" id="video_file" accept="video/mp4,video/webm,video/quicktime" hidden>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="panel record__panel">
                <div class="panel__head">
                    <h2 class="panel__title">Questions</h2>
                    <button type="button" class="btn btn--icon" id="do_question_add" aria-label="Add question" title="Add question" hidden><i class="fa-regular fa-plus"></i></button>
                </div>
                <div class="panel__body panel__body--flush">
                    <table class="data listpage__table" id="questions_table" hidden>
                        <tbody id="questions_list"></tbody>
                    </table>
                    <p class="tiles__empty" id="questions_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading questions&hellip;</p>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="video_remove_modal" tabindex="-1" aria-labelledby="video_remove_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="video_remove_title">Remove Video</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Remove this video from the module? This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_video_remove" class="btn btn--destructive">Remove Video</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="module_delete_modal" tabindex="-1" aria-labelledby="module_delete_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="module_delete_title">Delete Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Delete <strong id="module_delete_name"></strong> with its video and questions? This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_module_delete" class="btn btn--destructive">Delete Module</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="rename_modal" tabindex="-1" aria-labelledby="rename_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="rename_modal_title">Edit Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="rename_title">Title</label>
                        <input type="text" class="form-control" id="rename_title" maxlength="150" autocomplete="off">
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="rename_details">Details</label>
                        <textarea class="form-control" id="rename_details" rows="12" maxlength="10000"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto modal-footer__aux">
                    <button type="button" id="do_module_trash" class="btn btn--destructive btn--trash" aria-label="Delete module" title="Delete module"><i class="fa-regular fa-trash-can"></i></button>
                </span>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_rename_save" class="btn btn--primary">Save</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="question_modal" tabindex="-1" aria-labelledby="question_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="question_modal_title">Question 1</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <textarea class="form-control" id="question_text" aria-labelledby="question_modal_title" rows="2" maxlength="1000"></textarea>
                    </div>
                    <div class="col-md-12 form-group">
                        <div class="module__choices" id="question_choices" role="group" aria-label="Answer choices"></div>
                        <button type="button" class="btn btn--secondary btn--sm mt-3" id="do_choice_add"><i class="fa-regular fa-plus"></i> Add Choice</button>
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="question_explanation">Explanation</label>
                        <textarea class="form-control" id="question_explanation" rows="3" maxlength="500"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto modal-footer__aux">
                    <button type="button" id="do_question_remove" class="btn btn--destructive btn--trash" aria-label="Remove question" title="Remove question"><i class="fa-regular fa-trash-can"></i></button>
                </span>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_question_save" class="btn btn--primary">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var module_id = <?php echo (int) $this->module_id; ?>;
    var module = null;
    var editing = 0;
    var edit_field = '#rename_title';
    var uploading = false;

    function set_module(data) {

        module = data;

        $('#module_headline').text(module.title);
        $('#module_desc').text(module.module_details);
        $('#module_desc_body').prop('hidden', module.module_details === '');
        $('#do_publish').prop('hidden', module.module_status === 'Published');
        $('#do_unpublish').prop('hidden', module.module_status !== 'Published');

        set_video(module.video);
        render_questions();
    }

    function set_video(video) {

        $('#video_loading, #video_progress').prop('hidden', true);
        $('#video_empty').prop('hidden', video !== null);
        $('#video_menu').prop('hidden', video === null);
        $('#video_player').prop('hidden', video === null);
        $('#video_stage').toggleClass('has-video', video !== null);

        if (video !== null) {
            if ($('#video_player').attr('src') !== video.url) {
                $('#video_player').attr('src', video.url);
            }
        } else {
            $('#video_player').removeAttr('src');
        }
    }

    function render_questions() {

        var html = '';

        for (var i = 0; i < module.questions.length; i++) {

            var question = module.questions[i];

            html += '<tr class="rowlink">'
                + '<td><a class="rowlink__a listpage__name" href="#" data-number="' + (i + 1) + '">Question ' + (i + 1) + '</a><span class="listpage__sub">' + esc(question.question_text) + '</span></td>'
                + '</tr>';
        }

        $('#questions_list').html(html);
        $('#questions_table').prop('hidden', module.questions.length === 0);
        $('#questions_empty').prop('hidden', module.questions.length > 0).text('No questions yet.');
        $('#do_question_add').prop('hidden', module.questions.length >= 2);
    }

    function save(title, details, questions, button, done) {

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'training_library_save', {
            module_id: module_id,
            title: title,
            module_details: details,
            questions: JSON.stringify(questions)
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading(button, false);

            if (obj.success) {
                set_module(obj.module);
                done();
                toastr.success(obj.message);
            } else {
                toastr.error(obj.message);
            }
        });
    }

    function current_questions() {

        var list = [];

        for (var i = 0; i < module.questions.length; i++) {
            list.push({
                question_text: module.questions[i].question_text,
                choices: module.questions[i].choices,
                correct_choice: module.questions[i].correct_choice,
                explanation: module.questions[i].explanation
            });
        }

        return list;
    }

    function choice_row(text, checked) {
        return '<div class="module__choice">'
            + '<span class="tmonths__grip" title="Drag to reorder"><i class="fa-regular fa-grip-dots-vertical" aria-hidden="true"></i></span>'
            + '<input class="form-check-input" type="radio" aria-label="Right answer" title="Right answer"' + (checked ? ' checked' : '') + '>'
            + '<input type="text" class="form-control" placeholder="Answer choice" aria-label="Answer choice" maxlength="500" autocomplete="off" value="' + esc(text) + '">'
            + '<button type="button" class="btn btn--tertiary btn--sm do_choice_remove" aria-label="Remove choice" title="Remove choice"><i class="fa-regular fa-xmark"></i></button>'
            + '</div>';
    }

    function refresh_choices() {

        var count = $('#question_choices .module__choice').length;

        $('#question_choices .do_choice_remove').prop('disabled', count <= 2);
        $('#do_choice_add').prop('disabled', count >= 6);
    }

    function open_question(number) {

        var question = number <= module.questions.length ? module.questions[number - 1] : null;
        var choices = question === null ? ['', ''] : question.choices;
        var html = '';

        editing = number;

        for (var i = 0; i < choices.length; i++) {
            html += choice_row(choices[i], question !== null && i === question.correct_choice);
        }

        $('#question_modal_title').text('Question ' + number);
        $('#do_question_remove').prop('hidden', question === null);
        $('#question_text').val(question === null ? '' : question.question_text);
        $('#question_explanation').val(question === null ? '' : question.explanation);
        $('#question_choices').html(html);
        $('#question_modal .is-invalid').removeClass('is-invalid');
        refresh_choices();

        modal('question_modal').show();
    }

    function invalid(target, message) {
        $(target).addClass('is-invalid').focus();
        toastr.error(message);
        return false;
    }

    new Sortable(document.getElementById('question_choices'), {
        handle: '.tmonths__grip',
        animation: 150,
        forceFallback: true,
        ghostClass: 'tmonths__ghost'
    });

    $('#question_modal').on('shown.bs.modal', function () {
        $('#question_text').focus();
    });

    $('#do_choice_add').click(function () {

        if ($('#question_choices .module__choice').length >= 6) {
            return;
        }

        $('#question_choices').append(choice_row('', false));
        refresh_choices();
        $('#question_choices .module__choice:last .form-control').focus();
    });

    $('#question_choices').on('click', '.do_choice_remove', function () {

        if ($('#question_choices .module__choice').length <= 2) {
            return;
        }

        $(this).closest('.module__choice').remove();
        refresh_choices();
    });

    $('#question_choices').on('change', '.form-check-input', function () {
        $('#question_choices .form-check-input').not(this).prop('checked', false);
        $('#question_choices .form-check-input').removeClass('is-invalid');
    });

    $('#question_modal').on('input', '.form-control', function () {
        $(this).removeClass('is-invalid');
    });

    $('#do_question_save').click(function () {

        var text = $('#question_text').val().trim();
        var explanation = $('#question_explanation').val().trim();
        var choices = [];
        var correct = -1;
        var seen = {};
        var rows = $('#question_choices .module__choice');

        $('#question_modal .is-invalid').removeClass('is-invalid');

        if (text === '') {
            return invalid('#question_text', 'Enter the question.');
        }

        for (var i = 0; i < rows.length; i++) {

            var field = rows.eq(i).find('.form-control');
            var value = field.val().trim();

            if (value === '') {
                return invalid(field, 'Fill in or remove the empty answer choice.');
            }

            if (seen[value.toLowerCase()]) {
                return invalid(field, 'Two answer choices are the same.');
            }

            seen[value.toLowerCase()] = true;
            choices.push(value);

            if (rows.eq(i).find('.form-check-input').prop('checked')) {
                correct = i;
            }
        }

        if (correct === -1) {
            $('#question_choices .form-check-input').addClass('is-invalid');
            toastr.error('Select the right answer.');
            return;
        }

        if (explanation === '') {
            return invalid('#question_explanation', 'Enter the explanation.');
        }

        var questions = current_questions();
        var question = {
            question_text: text,
            choices: choices,
            correct_choice: correct,
            explanation: explanation
        };

        if (editing <= questions.length) {
            questions[editing - 1] = question;
        } else {
            questions.push(question);
        }

        save(module.title, module.module_details, questions, '#do_question_save', function () {
            modal('question_modal').hide();
        });
    });

    $('#do_question_add').click(function () {
        open_question(module.questions.length + 1);
    });

    $('#questions_list').on('click', '[data-number]', function (e) {
        e.preventDefault();
        open_question(parseInt($(this).attr('data-number'), 10));
    });

    $('#do_question_remove').click(function () {

        var questions = current_questions();

        questions.splice(editing - 1, 1);

        save(module.title, module.module_details, questions, '#do_question_remove', function () {
            modal('question_modal').hide();
        });
    });

    function open_edit(field) {

        if (module === null) {
            return;
        }

        $('#rename_title').val(module.title).removeClass('is-invalid');
        $('#rename_details').val(module.module_details);
        edit_field = field;
        modal('rename_modal').show();
    }

    $('#do_module_edit, #do_name_edit').click(function () {
        open_edit('#rename_title');
    });

    $('#module_desc_body').click(function () {
        open_edit('#rename_details');
    });

    $('#module_desc_body').on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            open_edit('#rename_details');
        }
    });

    $('#rename_modal').on('shown.bs.modal', function () {
        $(edit_field).focus();
    });

    $('#do_rename_save').click(function () {

        var title = $('#rename_title').val().trim();

        if (title === '') {
            invalid('#rename_title', 'Enter a title.');
            return;
        }

        save(title, $('#rename_details').val().trim(), current_questions(), '#do_rename_save', function () {
            modal('rename_modal').hide();
        });
    });

    $('#do_module_delete_open, #do_module_trash').click(function () {
        $('#module_delete_name').text($('#module_headline').text());
        modal('module_delete_modal').show();
    });

    $('#do_module_delete').click(function () {

        set_loading('#do_module_delete', true);

        ApiDataSvc.apiCall('post', 'training_library_delete', {
            module_id: module_id
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                window.location.href = '/training/library';
                return;
            }

            set_loading('#do_module_delete', false);
            toastr.error(obj.message);
        });
    });

    $('#do_publish').click(function () {

        set_loading('#do_publish', true);

        ApiDataSvc.apiCall('post', 'training_library_publish', {
            module_id: module_id
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_publish', false);

            if (obj.success) {
                set_module(obj.module);
                toastr.success(obj.message);
            } else {
                toastr.error(obj.message);
            }
        });
    });

    $('#do_unpublish').click(function () {

        set_loading('#do_unpublish', true);

        ApiDataSvc.apiCall('post', 'training_library_unpublish', {
            module_id: module_id
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_unpublish', false);

            if (obj.success) {
                set_module(obj.module);
                toastr.success(obj.message);
            } else {
                toastr.error(obj.message);
            }
        });
    });

    function upload_video(file) {

        if (uploading) {
            return;
        }

        if (['video/mp4', 'video/webm', 'video/quicktime'].indexOf(file.type) === -1) {
            toastr.error('Upload an MP4, WebM or MOV video.');
            return;
        }

        if (file.size > 524288000) {
            toastr.error('The video must be 500 MB or smaller.');
            return;
        }

        var form_data = new FormData();

        form_data.append('video_file', file);
        form_data.append('module_id', module_id);
        form_data.append('csrf_token', $('meta[name="csrf-token"]').attr('content'));

        uploading = true;
        $('#video_empty, #video_player').prop('hidden', true);
        $('#video_menu').prop('hidden', true);
        $('#video_stage').removeClass('has-video');
        $('#video_bar').css('width', '0%');
        $('#video_progressbar').attr('aria-valuenow', 0);
        $('#video_label').text('Uploading 0%');
        $('#video_progress').prop('hidden', false);

        $.ajax({
            url: '/api/training_library_video_upload',
            type: 'POST',
            data: form_data,
            processData: false,
            contentType: false,
            xhr: function () {

                var xhr = $.ajaxSettings.xhr();

                xhr.upload.onprogress = function (event) {

                    if (!event.lengthComputable) {
                        return;
                    }

                    var percent = Math.min(100, Math.round(event.loaded / event.total * 100));

                    $('#video_bar').css('width', percent + '%');
                    $('#video_progressbar').attr('aria-valuenow', percent);
                    $('#video_label').text(percent === 100 ? 'Processing\u2026' : 'Uploading ' + percent + '%');
                };

                return xhr;
            },
            success: function (data) {

                var obj = JSON.parse(data);

                uploading = false;

                if (obj.success) {
                    set_module(obj.module);
                    toastr.success(obj.message);
                } else {
                    set_video(module.video);
                    toastr.error(obj.message);
                }
            },
            error: function () {
                uploading = false;
                set_video(module.video);
                toastr.error('The video could not be uploaded.');
            }
        });
    }

    function choose_video() {
        if (!uploading) {
            $('#video_file').val('').click();
        }
    }

    $('#video_dropzone, #do_video_replace').click(choose_video);

    $('#video_dropzone').on('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            choose_video();
        }
    });

    $('#video_file').on('change', function () {
        if (this.files && this.files.length > 0) {
            upload_video(this.files[0]);
        }
    });

    $('#video_dropzone').on('dragover', function (event) {
        event.preventDefault();
        $(this).addClass('is-dragging');
    });

    $('#video_dropzone').on('dragleave', function () {
        $(this).removeClass('is-dragging');
    });

    $('#video_dropzone').on('drop', function (event) {

        event.preventDefault();
        $(this).removeClass('is-dragging');

        var files = event.originalEvent.dataTransfer.files;

        if (files && files.length > 0) {
            upload_video(files[0]);
        }
    });

    $('#do_video_remove_open').click(function () {
        modal('video_remove_modal').show();
    });

    $('#do_video_remove').click(function () {

        set_loading('#do_video_remove', true);

        ApiDataSvc.apiCall('post', 'training_library_video_remove', {
            module_id: module_id
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_video_remove', false);

            if (obj.success) {
                modal('video_remove_modal').hide();
                set_module(obj.module);
                toastr.success(obj.message);
            } else {
                toastr.error(obj.message);
            }
        });
    });

    ApiDataSvc.apiCall('post', 'training_library_load', {
        module_id: module_id
    }, function (data) {

        var obj = JSON.parse(data);

        if (obj.success) {
            set_module(obj.module);
        } else {
            $('#video_loading').prop('hidden', true);
            $('#questions_empty').text('');
            toastr.error(obj.message);
        }
    });

});
</script>
