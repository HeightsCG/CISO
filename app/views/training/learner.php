<div class="page">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title"><?php echo htmlspecialchars(trim($this->learner['first_name'].' '.$this->learner['last_name']), ENT_QUOTES, 'UTF-8'); ?></h1>
            <p class="headline__sub"><span class="status <?php echo $this->learner['learner_status'] === 'Active' ? 'status--ok' : ($this->learner['learner_status'] === 'Paused' ? 'status--moderate' : 'status--critical'); ?>"></span><?php echo htmlspecialchars($this->learner['learner_status'], ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo htmlspecialchars($this->client_name, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div class="headline__actions">
            <?php if ($this->learner['learner_status'] === 'Active') { ?>
            <button type="button" class="btn btn--primary btn--pill" id="do_enroll_open"><i class="fa-regular fa-user-plus"></i> Enroll</button>
            <?php } ?>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu">
                    <li><button type="button" class="dropdown-item" id="do_edit_open"><i class="fa-regular fa-pen"></i> Edit Details</button></li>
                    <?php if ($this->can_invite) { ?>
                    <li><button type="button" class="dropdown-item" id="<?php echo $this->invite_needs_reason ? 'do_invite_open' : 'do_invite'; ?>"><i class="fa-regular fa-envelope"></i> Send New Invite</button></li>
                    <?php } ?>
                    <?php if ($this->learner['learner_status'] === 'Active') { ?>
                    <li><button type="button" class="dropdown-item do_status" data-status="Paused"><i class="fa-regular fa-pause"></i> Pause Learner</button></li>
                    <?php } else { ?>
                    <li><button type="button" class="dropdown-item do_status" data-status="Active"><i class="fa-regular fa-play"></i> Resume Learner</button></li>
                    <?php } ?>
                    <?php if ($this->learner['learner_status'] !== 'Removed') { ?>
                    <li><button type="button" class="dropdown-item" id="do_remove_open"><i class="fa-regular fa-user-minus"></i> Remove Learner</button></li>
                    <?php } ?>
                </ul>
            </div>
        </div>
    </header>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="panel record__panel">
                <div class="panel__head">
                    <h2 class="panel__title">Programs</h2>
                </div>
                <div class="panel__body panel__body--flush learners__panelbody">
                    <?php if (count($this->enrollments) === 0) { ?>
                    <p class="tiles__empty">Not enrolled in any program.</p>
                    <?php } else { ?>
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col">Program</th>
                                <th scope="col">Track</th>
                                <th scope="col">Enrolled</th>
                                <th scope="col" class="num">Cycle</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->enrollments as $row) { ?>
                            <tr class="rowlink">
                                <td><a class="rowlink__a listpage__name" href="/training/program/id/<?php echo (int) $row['program_id']; ?>"><?php echo htmlspecialchars($row['program_title'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                                <td><?php echo htmlspecialchars((string) $row['track_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo date('M j, Y', strtotime($row['enrolled_on'])); ?></td>
                                <td class="num"><?php echo (int) $row['cycle_number']; ?></td>
                                <td><span class="status <?php echo $row['enrollment_status'] === 'Active' ? 'status--ok' : ($row['enrollment_status'] === 'Completed' ? 'status--info' : 'status--moderate'); ?>"></span><?php echo htmlspecialchars($row['enrollment_status'], ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                    <?php } ?>
                </div>
            </div>
            <div class="panel record__panel">
                <div class="panel__head">
                    <h2 class="panel__title">Assignments</h2>
                    <span class="panel__count"><?php echo count($this->assignments); ?></span>
                </div>
                <div class="panel__body panel__body--flush learners__panelbody">
                    <?php if (count($this->assignments) === 0) { ?>
                    <p class="tiles__empty">No training assigned yet.</p>
                    <?php } else { ?>
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col">Training</th>
                                <th scope="col">Month</th>
                                <th scope="col">Due</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="num">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->assignments as $row) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['module_title'] !== '' ? $row['module_title'] : $row['assignment_kind'], ENT_QUOTES, 'UTF-8'); ?><span class="listpage__sub"><?php echo htmlspecialchars($row['program_title'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td><?php echo htmlspecialchars($row['calendar_month'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo date('M j, Y', strtotime($row['due_at'])); ?></td>
                                <td><?php if ($row['assignment_status'] === 'Completed') { ?><span class="status status--ok"></span>Completed<?php } elseif ($row['assignment_status'] === 'Cancelled') { ?><span class="status status--info"></span>Cancelled<?php } elseif ($row['due_at'] < $this->now) { ?><span class="status status--critical"></span>Overdue<?php } else { ?><span class="status status--moderate"></span><?php echo htmlspecialchars($row['assignment_status'], ENT_QUOTES, 'UTF-8'); ?><?php } ?></td>
                                <td class="num"><?php if ($row['best_score'] !== null) { echo htmlspecialchars(rtrim(rtrim((string) $row['best_score'], '0'), '.'), ENT_QUOTES, 'UTF-8').'%'; } ?></td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                    <?php } ?>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="panel record__panel">
                <div class="panel__head">
                    <h2 class="panel__title">Details</h2>
                    <button type="button" class="btn btn--icon" id="do_edit_icon" aria-label="Edit details" title="Edit details"><i class="fa-regular fa-pen"></i></button>
                </div>
                <div class="panel__body">
                    <dl class="datalist datalist--record">
                        <dt>Email Address</dt>
                        <dd><?php echo htmlspecialchars($this->learner['email'], ENT_QUOTES, 'UTF-8'); ?></dd>
                        <?php if ($this->learner['department'] !== '') { ?>
                        <dt>Department</dt>
                        <dd><?php echo htmlspecialchars($this->learner['department'], ENT_QUOTES, 'UTF-8'); ?></dd>
                        <?php } ?>
                        <?php if ($this->learner['job_title'] !== '') { ?>
                        <dt>Job Title</dt>
                        <dd><?php echo htmlspecialchars($this->learner['job_title'], ENT_QUOTES, 'UTF-8'); ?></dd>
                        <?php } ?>
                        <?php if (!empty($this->learner['manager_name'])) { ?>
                        <dt>Manager</dt>
                        <dd><?php echo htmlspecialchars($this->learner['manager_name'], ENT_QUOTES, 'UTF-8'); ?></dd>
                        <?php } ?>
                        <?php if ((int) $this->learner['is_manager'] === 1) { ?>
                        <dt>Manages Others</dt>
                        <dd>Yes</dd>
                        <?php } ?>
                        <dt>Sign-In</dt>
                        <dd><?php if ((int) $this->learner['user_id'] === 0) { ?>No sign-in yet<?php } elseif ((int) $this->learner['account_role_id'] === TrainingAccess::LEARNER_ROLE_ID) { ?>Learner account<?php echo (int) $this->learner['account_reset_pw'] === 1 ? ', password not set yet' : ''; ?><?php } elseif ($this->learner['account_type'] === 'portal') { ?>Client portal account<?php } else { ?>Firm staff account<?php } ?></dd>
                        <dt>Added By</dt>
                        <dd><?php echo htmlspecialchars($this->learner['learner_source'], ENT_QUOTES, 'UTF-8'); ?></dd>
                        <?php if ($this->learner['learner_status'] === 'Removed' && !empty($this->learner['removed_at'])) { ?>
                        <dt>Removed</dt>
                        <dd><?php echo date('M j, Y', strtotime($this->learner['removed_at'])); ?><?php echo $this->learner['removed_reason'] !== '' ? ': '.htmlspecialchars($this->learner['removed_reason'], ENT_QUOTES, 'UTF-8') : ''; ?></dd>
                        <?php } ?>
                    </dl>
                </div>
            </div>
            <div class="panel record__panel">
                <div class="panel__head">
                    <h2 class="panel__title">History</h2>
                </div>
                <div class="panel__body learners__panelbody">
                    <?php if (count($this->history) === 0) { ?>
                    <p class="roster__none">No changes recorded yet.</p>
                    <?php } ?>
                    <ul class="datalist datalist--stacked">
                        <?php foreach ($this->history as $entry) { ?>
                        <li><?php echo htmlspecialchars($entry['history_action'], ENT_QUOTES, 'UTF-8'); ?> <span class="listpage__sub"><?php echo date('M j, Y g:i a', strtotime($entry['date_created'])); ?><?php echo !empty($entry['changed_by_name']) ? ' by '.htmlspecialchars($entry['changed_by_name'], ENT_QUOTES, 'UTF-8') : ''; ?></span></li>
                        <?php } ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require Main::app_path().'/app/views/training/learner_modal.php'; ?>

<div class="modal fade" data-bs-backdrop="static" id="remove_modal" tabindex="-1" aria-labelledby="remove_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="remove_modal_title">Remove Learner</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Their training records are kept. They stop getting training emails and lose access to My Training.</p>
                <div class="form-group">
                    <label for="remove_reason">Reason</label>
                    <input type="text" class="form-control" id="remove_reason" maxlength="500">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_remove" class="btn btn--destructive">Remove Learner</button>
            </div>
        </div>
    </div>
</div>

<?php if ($this->can_invite && $this->invite_needs_reason) { ?>
<div class="modal fade" data-bs-backdrop="static" id="invite_modal" tabindex="-1" aria-labelledby="invite_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="invite_modal_title">Send New Invite</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>This learner already set a password. A new invite lets whoever opens it choose a new one.</p>
                <div class="form-group">
                    <label for="invite_reason">Reason</label>
                    <input type="text" class="form-control" id="invite_reason" maxlength="1000">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_invite" class="btn btn--primary">Send Invite</button>
            </div>
        </div>
    </div>
</div>
<?php } ?>

<div class="modal fade" data-bs-backdrop="static" id="enroll_modal" tabindex="-1" aria-labelledby="enroll_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="enroll_modal_title">Enroll in Program</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if (count($this->programs) === 0) { ?>
                <p>This client has no program to enroll in yet.</p>
                <?php } else { ?>
                <div class="form-group">
                    <label for="enroll_program">Program</label>
                    <select class="form-control" data-style="form-control" id="enroll_program">
                        <?php foreach ($this->programs as $program) { ?>
                        <option value="<?php echo (int) $program['id']; ?>"><?php echo htmlspecialchars($program['title'].' ('.$program['program_status'].')', ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <?php } ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <?php if (count($this->programs) > 0) { ?>
                <button type="button" id="do_enroll" class="btn btn--primary">Enroll</button>
                <?php } ?>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var learner = <?php echo json_encode(array(
        'id' => (int) $this->learner['id'],
        'first_name' => $this->learner['first_name'],
        'last_name' => $this->learner['last_name'],
        'email' => $this->learner['email'],
        'department' => $this->learner['department'],
        'job_title' => $this->learner['job_title'],
        'manager_learner_id' => (int) $this->learner['manager_learner_id'],
        'is_manager' => (int) $this->learner['is_manager']
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var managers = <?php echo json_encode($this->managers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var client_id = <?php echo (int) $this->learner['client_id']; ?>;

    learner_form.saved = function () {
        window.location.reload();
    };

    $('#do_edit_open, #do_edit_icon').click(function () {
        learner_form_open(learner, client_id, managers);
    });

    function set_status(status, reason, button) {

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'training_learners_status', {
            learner_id: learner.id,
            learner_status: status,
            reason: reason
        }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                set_loading(button, false);
                toastr.error(obj.message);
                return;
            }

            window.location.reload();
        });
    }

    $('.do_status').click(function () {
        set_status($(this).data('status'), '', this);
    });

    $('#do_remove_open').click(function () {
        $('#remove_reason').val('');
        modal('remove_modal').show();
    });

    $('#do_remove').click(function () {
        set_status('Removed', $('#remove_reason').val().trim(), '#do_remove');
    });

    $('#do_invite_open').click(function () {
        $('#invite_reason').val('').removeClass('is-invalid');
        modal('invite_modal').show();
    });

    $('#do_invite').click(function () {

        var reason = $('#invite_reason').length ? $('#invite_reason').val().trim() : '';

        if ($('#invite_reason').length && reason === '') {
            $('#invite_reason').addClass('is-invalid');
            toastr.error('Enter the reason for a new invite.');
            return;
        }

        set_loading('#do_invite', true);

        ApiDataSvc.apiCall('post', 'training_schedule_invite', {
            learner_id: learner.id,
            reason: reason
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_invite', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            if ($('#invite_modal').length) {
                modal('invite_modal').hide();
            }

            if (obj.invite_url) {
                learner_invites_show([{
                    email: learner.email,
                    url: obj.invite_url
                }]);
            } else {
                toastr.success(obj.invite_note || obj.message);
            }
        });
    });

    $('#do_enroll_open').click(function () {
        modal('enroll_modal').show();
    });

    $('#do_enroll').click(function () {

        set_loading('#do_enroll', true);

        ApiDataSvc.apiCall('post', 'training_learners_enroll', {
            program_id: $('#enroll_program').val(),
            learner_ids: JSON.stringify([learner.id])
        }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                set_loading('#do_enroll', false);
                toastr.error(obj.message);
                return;
            }

            toastr.success(obj.message);
            window.location.reload();
        });
    });
});
</script>
