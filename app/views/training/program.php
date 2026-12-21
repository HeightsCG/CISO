<div class="page page--list tprog" id="tp_builder" data-program-id="<?php echo (int) $this->program['id']; ?>" data-kind="<?php echo htmlspecialchars($this->program['program_kind'], ENT_QUOTES, 'UTF-8'); ?>" data-can-edit="<?php echo $this->can_edit ? '1' : '0'; ?>" data-can-launch="<?php echo $this->can_launch ? '1' : '0'; ?>">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title" id="tp_title"><?php echo htmlspecialchars($this->program['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
        </div>
        <div class="headline__actions">
            <?php if ($this->can_launch && $this->program['program_kind'] === 'Program') { ?>
            <button type="button" class="btn btn--primary btn--pill" id="tp_launch_open" hidden><i class="fa-regular fa-rocket-launch"></i> Launch</button>
            <?php } ?>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More Actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu" id="tp_menu">
                    <?php if ($this->can_edit) { ?>
                    <li><button type="button" class="dropdown-item" id="tp_details_open"><i class="fa-regular fa-pen"></i> Edit Details</button></li>
                    <li><button type="button" class="dropdown-item" id="tp_length_open"><i class="fa-regular fa-calendar-range"></i> Change Length</button></li>
                    <li><button type="button" class="dropdown-item" id="tp_fill_open"><i class="fa-regular fa-wand-magic-sparkles"></i> Fill Empty Months</button></li>
                    <li><button type="button" class="dropdown-item" id="tp_yearly_cert"><i class="fa-regular fa-award"></i> Add Yearly Certificate</button></li>
                    <li><button type="button" class="dropdown-item" id="tp_yearly_assess"><i class="fa-regular fa-clipboard-check"></i> Add Yearly Assessment</button></li>
                    <?php } ?>
                    <?php if (TrainingAccess::can('program.edit')) { ?>
                    <li><button type="button" class="dropdown-item" id="tp_template_open"><i class="fa-regular fa-copy"></i> Save as Template</button></li>
                    <?php } ?>
                    <?php if ($this->can_launch) { ?>
                    <?php if ($this->program['program_kind'] === 'Program') { ?>
                    <li><button type="button" class="dropdown-item tp_status" data-action="pause" hidden><i class="fa-regular fa-pause"></i> Pause Program</button></li>
                    <li><button type="button" class="dropdown-item tp_status" data-action="resume" hidden><i class="fa-regular fa-play"></i> Resume Program</button></li>
                    <?php } ?>
                    <li><button type="button" class="dropdown-item tp_status headline__danger" data-action="archive" hidden><i class="fa-regular fa-box-archive"></i> Archive</button></li>
                    <?php } ?>
                </ul>
            </div>
        </div>
    </header>

    <div class="tprog__body">
        <div class="panel listpage tprog__months">
            <div class="panel__head">
                <h2 class="panel__title">Months</h2>
                <span class="tprog__count" id="tp_count"></span>
            </div>
            <div class="panel__body listpage__body" id="tp_months">
                <p class="tiles__empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading program&hellip;</p>
            </div>
        </div>
        <div class="panel listpage tprog__side">
            <div class="panel__head">
                <nav class="subtabs" role="tablist">
                    <button class="subtabs__link active" id="tp_tab_gaps_btn" data-bs-toggle="pill" data-bs-target="#tp_tab_gaps" type="button" role="tab" aria-controls="tp_tab_gaps" aria-selected="true">Gaps</button>
                    <button class="subtabs__link" id="tp_tab_tracks_btn" data-bs-toggle="pill" data-bs-target="#tp_tab_tracks" type="button" role="tab" aria-controls="tp_tab_tracks" aria-selected="false">Tracks</button>
                    <button class="subtabs__link" id="tp_tab_settings_btn" data-bs-toggle="pill" data-bs-target="#tp_tab_settings" type="button" role="tab" aria-controls="tp_tab_settings" aria-selected="false">Settings</button>
                </nav>
            </div>
            <div class="panel__body listpage__body tab-content">
                <div class="tab-pane fade show active" id="tp_tab_gaps" role="tabpanel" aria-labelledby="tp_tab_gaps_btn">
                    <div id="tp_gaps"></div>
                </div>
                <div class="tab-pane fade" id="tp_tab_tracks" role="tabpanel" aria-labelledby="tp_tab_tracks_btn">
                    <div class="tprog__tabhead">
                        <p class="tprog__note">Slots can target a track. Everyone else skips them.</p>
                        <?php if ($this->can_edit) { ?>
                        <button type="button" class="btn btn--icon" id="tp_track_add" aria-label="Add Track" title="Add Track"><i class="fa-regular fa-plus"></i></button>
                        <?php } ?>
                    </div>
                    <ul class="tprog__tracks" id="tp_tracks"></ul>
                    <p class="tiles__empty" id="tp_tracks_empty" hidden>No tracks yet. Every slot is for everyone.</p>
                </div>
                <div class="tab-pane fade" id="tp_tab_settings" role="tabpanel" aria-labelledby="tp_tab_settings_btn">
                    <h3 class="tprog__subhead">Details</h3>
                    <dl class="datalist datalist--record tprog__facts" id="tp_facts"></dl>
                    <div id="tp_settings_form" class="tset">
                        <p class="tiles__empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading settings&hellip;</p>
                    </div>
                    <?php if ($this->can_edit) { ?>
                    <div class="tprog__savebar">
                        <span id="tp_settings_status" aria-live="polite">All changes saved</span>
                        <button type="button" class="btn btn--primary" id="tp_settings_save" disabled>Save Settings</button>
                    </div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_library_modal" tabindex="-1" aria-labelledby="tp_library_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_library_title">Add Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="tp_lib_search">Search</label>
                            <input type="search" class="form-control" id="tp_lib_search" autocomplete="off" spellcheck="false">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="tp_lib_type">Type</label>
                            <select class="form-select" id="tp_lib_type" data-style="form-control" data-container="body"></select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="tp_lib_topic">Topic</label>
                            <select class="form-select" id="tp_lib_topic" data-style="form-control" data-container="body" data-live-search="true"></select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="tp_lib_standard">Standard</label>
                            <select class="form-select" id="tp_lib_standard" data-style="form-control" data-container="body" data-live-search="true"></select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="tp_lib_level">Level</label>
                            <select class="form-select" id="tp_lib_level" data-style="form-control" data-container="body">
                                <option value="">All Levels</option>
                                <option value="Foundational">Foundational</option>
                                <option value="Intermediate">Intermediate</option>
                                <option value="Advanced">Advanced</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="row" id="tp_lib_slot_opts">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="tp_lib_track">For</label>
                            <select class="form-select" id="tp_lib_track" data-style="form-control" data-container="body"></select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="tp_lib_required">Completion</label>
                            <select class="form-select" id="tp_lib_required" data-style="form-control" data-container="body">
                                <option value="1">Required</option>
                                <option value="0">Optional</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="tprog__libwrap">
                    <table class="data" id="tp_lib_table" hidden>
                        <thead>
                            <tr>
                                <th scope="col">Module</th>
                                <th scope="col">Level</th>
                                <th scope="col">Topics</th>
                                <th scope="col" class="actions"><span class="visually-hidden">Choose</span></th>
                            </tr>
                        </thead>
                        <tbody id="tp_lib_list"></tbody>
                    </table>
                    <p class="tiles__empty" id="tp_lib_empty">Loading modules&hellip;</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_write_modal" tabindex="-1" aria-labelledby="tp_write_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_write_title">Write New Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="tp_write_form">
                    <div class="row">
                        <div class="col-12">
                            <div class="form-group">
                                <label for="tp_write_name">Module Title</label>
                                <input type="text" class="form-control" id="tp_write_name" maxlength="150">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="tp_write_kind">Kind</label>
                                <select class="form-select" id="tp_write_kind" data-style="form-control" data-container="body">
                                    <option value="Module">Module</option>
                                    <option value="Assessment">Assessment</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="tp_write_topic">Topic</label>
                                <input type="text" class="form-control" id="tp_write_topic" list="tp_write_topics" maxlength="60" autocomplete="off">
                                <datalist id="tp_write_topics"></datalist>
                            </div>
                        </div>
                    </div>
                    <p class="tprog__note">The module is created as a draft for this program only. Write and publish it in the module editor before launch.</p>
                </div>
                <div id="tp_write_done" hidden>
                    <p>The draft module is in place. Open it to write the content.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal" id="tp_write_cancel">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_write_save">Create Module</button>
                <a class="btn btn--primary" id="tp_write_edit" href="#" hidden>Open Module Editor</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_slot_modal" tabindex="-1" aria-labelledby="tp_slot_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_slot_title">Slot Settings</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_slot_track">For</label>
                            <select class="form-select" id="tp_slot_track" data-style="form-control" data-container="body"></select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_slot_required">Completion</label>
                            <select class="form-select" id="tp_slot_required" data-style="form-control" data-container="body">
                                <option value="1">Required</option>
                                <option value="0">Optional</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_slot_save">Save</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_move_modal" tabindex="-1" aria-labelledby="tp_move_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_move_title">Move to Month</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="tp_move_month">Month</label>
                    <select class="form-select" id="tp_move_month" data-style="form-control" data-container="body" data-live-search="true" data-size="8"></select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_move_save">Move</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_confirm_modal" tabindex="-1" aria-labelledby="tp_confirm_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_confirm_title">Confirm</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="tp_confirm_text"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_confirm_go">Confirm</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_details_modal" tabindex="-1" aria-labelledby="tp_details_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_details_title">Edit Details</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-12">
                        <div class="form-group">
                            <label for="tp_det_title">Title</label>
                            <input type="text" class="form-control" id="tp_det_title" maxlength="200">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_det_type">Program Type</label>
                            <select class="form-select" id="tp_det_type" data-style="form-control" data-container="body"></select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tp_det_onboarding">Onboarding</label>
                            <select class="form-select" id="tp_det_onboarding" data-style="form-control" data-container="body">
                                <option value="1">On</option>
                                <option value="0">Off</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6 tp_draft_only">
                        <div class="form-group">
                            <label for="tp_det_client">Client</label>
                            <select class="form-select" id="tp_det_client" data-style="form-control" data-container="body" data-live-search="true"></select>
                        </div>
                    </div>
                    <div class="col-md-6 tp_draft_only">
                        <div class="form-group">
                            <label for="tp_det_start">Start Date</label>
                            <input type="date" class="form-control" id="tp_det_start">
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_details_save">Save</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_length_modal" tabindex="-1" aria-labelledby="tp_length_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_length_title">Change Length</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="tp_length_value">Length</label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="tp_length_value" min="1" max="600" step="1" inputmode="numeric">
                        <span class="input-group-text">months</span>
                    </div>
                </div>
                <p class="tprog__note" id="tp_length_floor" hidden></p>
                <div id="tp_length_removed" hidden>
                    <p><strong>Shortening removes these months and everything in them:</strong></p>
                    <ul class="tprog__list" id="tp_length_list"></ul>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_length_save">Change Length</button>
                <button type="button" class="btn btn--destructive" id="tp_length_confirm" hidden>Remove and Shorten</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_fill_modal" tabindex="-1" aria-labelledby="tp_fill_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_fill_title">Fill Empty Months</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="tprog__note">Suggestions match the program type first, then topics and standards the program does not cover yet. Change any of them before adding.</p>
                <div id="tp_fill_rows"></div>
                <p class="tiles__empty" id="tp_fill_empty" hidden>There are no empty months to fill.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_fill_apply">Add Modules</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_track_modal" tabindex="-1" aria-labelledby="tp_track_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_track_title">Track</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-12">
                        <div class="form-group">
                            <label for="tp_track_name">Track Name</label>
                            <input type="text" class="form-control" id="tp_track_name" maxlength="120">
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label for="tp_track_departments">Match Departments</label>
                            <textarea class="form-control" id="tp_track_departments" rows="3" maxlength="1000"></textarea>
                            <small class="form-text">One per line.</small>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label for="tp_track_titles">Match Job Titles</label>
                            <textarea class="form-control" id="tp_track_titles" rows="3" maxlength="1000"></textarea>
                            <small class="form-text">One per line.</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--destructive me-auto" id="tp_track_remove" hidden>Remove</button>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_track_save">Save Track</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_template_modal" tabindex="-1" aria-labelledby="tp_template_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_template_title">Save as Template</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="tp_template_name">Template Title</label>
                    <input type="text" class="form-control" id="tp_template_name" maxlength="200">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_template_save">Save Template</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tp_launch_modal" tabindex="-1" aria-labelledby="tp_launch_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tp_launch_title">Launch Program</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="tiles__empty" id="tp_ready_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Checking readiness&hellip;</p>
                <div id="tp_ready_blockers" hidden>
                    <h3 class="tprog__subhead">Fix Before Launch</h3>
                    <ul class="tprog__list tprog__list--problems" id="tp_ready_blockers_list"></ul>
                </div>
                <div id="tp_ready_warnings" hidden>
                    <h3 class="tprog__subhead">Worth Checking</h3>
                    <ul class="tprog__list" id="tp_ready_warnings_list"></ul>
                </div>
                <div id="tp_ready_ok" hidden>
                    <p id="tp_ready_text"></p>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="tp_launch_confirm">
                        <label class="form-check-label" for="tp_launch_confirm">Ready to Launch</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="tp_launch_go" disabled>Launch Program</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
<script src="/js/training.settings.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/training.settings.js'); ?>"></script>
<script src="/js/training.builder.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/training.builder.js'); ?>"></script>
