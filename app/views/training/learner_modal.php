<div class="modal fade" data-bs-backdrop="static" id="learner_modal" tabindex="-1" aria-labelledby="learner_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="learner_modal_title">New Learner</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="lm_first_name">First Name</label>
                            <input type="text" class="form-control" id="lm_first_name" maxlength="120" autocomplete="off">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="lm_last_name">Last Name</label>
                            <input type="text" class="form-control" id="lm_last_name" maxlength="120" autocomplete="off">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="lm_email">Email Address</label>
                            <input type="email" class="form-control" id="lm_email" maxlength="255" autocomplete="off" spellcheck="false">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="lm_department">Department</label>
                            <input type="text" class="form-control" id="lm_department" maxlength="200" autocomplete="off">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="lm_job_title">Job Title</label>
                            <input type="text" class="form-control" id="lm_job_title" maxlength="200" autocomplete="off">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="lm_manager">Manager</label>
                            <select class="form-control" data-style="form-control" id="lm_manager" data-live-search="true">
                                <option value="0">No Manager</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="lm_is_manager">Manages Others</label>
                            <select class="form-control" data-style="form-control" id="lm_is_manager">
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_learner_save" class="btn btn--primary">Save Learner</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="invite_modal" tabindex="-1" aria-labelledby="invite_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="invite_modal_title">Invite Link</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="invite_text">A sign-in was created. No email was sent. Share this link so the learner can set a password. It works for 7 days.</p>
                <div id="invite_links"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--primary" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>

<script>
var learner_form = {
    learner_id: 0,
    client_id: 0,
    saved: null
};

function learner_invites_show(links) {
    var html = '';
    for (var i = 0; i < links.length; i++) {
        html += '<div class="form-group"><label for="invite_' + i + '">' + esc(links[i].email) + '</label>'
            + '<div class="input-group"><input type="text" class="form-control learners__invite" id="invite_' + i + '" readonly value="' + esc(links[i].url) + '">'
            + '<button type="button" class="btn btn--secondary do_invite_copy" data-target="invite_' + i + '">Copy</button></div></div>';
    }
    $('#invite_links').html(html);
    modal('invite_modal').show();
}

function learner_form_open(learner, client_id, managers) {
    learner_form.learner_id = learner ? parseInt(learner.id, 10) : 0;
    learner_form.client_id = client_id;
    $('#learner_modal_title').text(learner ? 'Edit Learner' : 'New Learner');
    $('#lm_first_name').val(learner ? learner.first_name : '');
    $('#lm_last_name').val(learner ? learner.last_name : '');
    $('#lm_email').val(learner ? learner.email : '');
    $('#lm_department').val(learner ? learner.department : '');
    $('#lm_job_title').val(learner ? learner.job_title : '');
    var options = '<option value="0">No Manager</option>';
    for (var i = 0; i < managers.length; i++) {
        if (learner && parseInt(managers[i].id, 10) === learner_form.learner_id) {
            continue;
        }
        options += '<option value="' + parseInt(managers[i].id, 10) + '">' + esc(managers[i].first_name + ' ' + managers[i].last_name) + '</option>';
    }
    $('#lm_manager').html(options).val(learner && learner.manager_learner_id ? String(parseInt(learner.manager_learner_id, 10)) : '0');
    $('#lm_is_manager').val(learner && parseInt(learner.is_manager, 10) === 1 ? '1' : '0');
    if ($.fn.selectpicker) {
        $('#lm_manager, #lm_is_manager').selectpicker('refresh');
    }
    $('#learner_modal .is-invalid').removeClass('is-invalid');
    modal('learner_modal').show();
}

$(document).ready(function () {

    $('#learner_modal').on('shown.bs.modal', function () {
        $('#lm_first_name').focus();
    });

    $(document).on("click", ".do_invite_copy", function () {
        var input = document.getElementById($(this).data('target'));
        input.select();
        if (navigator.clipboard) {
            navigator.clipboard.writeText(input.value);
        }
        toastr.success('Link copied');
    });

    $('#do_learner_save').click(function () {

        var checks = [
            ['#lm_first_name', 'Enter the first name.'],
            ['#lm_last_name', 'Enter the last name.'],
            ['#lm_email', 'Enter the email address.']
        ];

        $('#learner_modal .is-invalid').removeClass('is-invalid');

        for (var i = 0; i < checks.length; i++) {
            if ($(checks[i][0]).val().trim() === '') {
                $(checks[i][0]).addClass('is-invalid').focus();
                toastr.error(checks[i][1]);
                return;
            }
        }

        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test($('#lm_email').val().trim())) {
            $('#lm_email').addClass('is-invalid').focus();
            toastr.error('Enter a valid email address.');
            return;
        }

        set_loading('#do_learner_save', true);

        ApiDataSvc.apiCall('post', 'training_learners_save', {
            learner_id: learner_form.learner_id,
            client_id: learner_form.client_id,
            first_name: $('#lm_first_name').val().trim(),
            last_name: $('#lm_last_name').val().trim(),
            email: $('#lm_email').val().trim(),
            department: $('#lm_department').val().trim(),
            job_title: $('#lm_job_title').val().trim(),
            manager_learner_id: $('#lm_manager').val(),
            is_manager: $('#lm_is_manager').val()
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_learner_save', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            modal('learner_modal').hide();
            toastr.success(obj.message);

            if (obj.invite_url) {
                learner_invites_show([{
                    email: $('#lm_email').val().trim(),
                    url: obj.invite_url
                }]);
            } else if (obj.invite_note) {
                toastr.info(obj.invite_note);
            }

            if (typeof learner_form.saved === 'function') {
                learner_form.saved(obj);
            }
        });
    });
});
</script>
