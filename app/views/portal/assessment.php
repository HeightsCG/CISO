<div class="page page--assessment">

    <div class="assess__tabsbar">
        <nav class="subtabs" role="tablist" aria-label="Assessment">
            <?php if ((int) $this->assessment['client_view_dashboard'] === 1) { ?>
            <button class="subtabs__link active" id="tab_dashboard_btn" data-bs-toggle="pill" data-bs-target="#tab_dashboard" type="button" role="tab" aria-controls="tab_dashboard" aria-selected="true">Dashboard</button>
            <?php } ?>
            <?php if ((int) $this->assessment['client_view_controls'] === 1) { ?>
            <button class="subtabs__link<?php echo (int) $this->assessment['client_view_dashboard'] === 1 ? '' : ' active'; ?>" id="tab_controls_btn" data-bs-toggle="pill" data-bs-target="#tab_controls" type="button" role="tab" aria-controls="tab_controls" aria-selected="<?php echo (int) $this->assessment['client_view_dashboard'] === 1 ? 'false' : 'true'; ?>">Controls</button>
            <?php } ?>
            <?php if ((int) $this->assessment['client_view_vault'] === 1) { ?>
            <button class="subtabs__link<?php echo (int) $this->assessment['client_view_dashboard'] + (int) $this->assessment['client_view_controls'] === 0 ? ' active' : ''; ?>" id="tab_vault_btn" data-bs-toggle="pill" data-bs-target="#tab_vault" type="button" role="tab" aria-controls="tab_vault" aria-selected="<?php echo (int) $this->assessment['client_view_dashboard'] + (int) $this->assessment['client_view_controls'] === 0 ? 'true' : 'false'; ?>">Evidence Vault</button>
            <?php } ?>
        </nav>
        <?php if ((int) $this->assessment['client_view_poam'] === 1) { ?>
        <div class="assess__tabsbar-actions">
            <button type="button" class="btn btn--secondary btn--pill" id="do_poam_open"><i class="fa-regular fa-list-check"></i> POA&amp;M</button>
        </div>
        <?php } ?>
    </div>

    <div class="tab-content assess__panes">
        <?php if ((int) $this->assessment['client_view_dashboard'] === 1) { ?>
        <div class="tab-pane show active" id="tab_dashboard" role="tabpanel" aria-labelledby="tab_dashboard_btn">
            <div class="panel record__panel">
                <dl class="kpi adash__kpi" id="adash_kpis"></dl>
            </div>
            <div class="row gx-4 adash__grid">
                <div class="col-lg-7 adash__col">
                    <div class="panel record__panel adash__panel">
                        <div class="panel__head">
                            <h2 class="panel__title">Results by Category</h2>
                        </div>
                        <div class="panel__body adash__scroll">
                            <ul class="adash__families" id="adash_families"></ul>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5 adash__col adash__side">
                    <div class="panel record__panel adash__panel">
                        <div class="panel__head">
                            <h2 class="panel__title">Weakest Categories</h2>
                        </div>
                        <div class="panel__body adash__scroll">
                            <ul class="adash__rows" id="adash_weakest"></ul>
                            <h3 class="adash__section">POA&amp;M by Remediation Priority</h3>
                            <ul class="adash__rows" id="adash_poam"></ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php } ?>
        <?php if ((int) $this->assessment['client_view_controls'] === 1) { ?>
        <div class="tab-pane<?php echo (int) $this->assessment['client_view_dashboard'] === 1 ? '' : ' show active'; ?>" id="tab_controls" role="tabpanel" aria-labelledby="tab_controls_btn">
            <div class="assess__progress assess__progress--wide" id="score_row" hidden>
                <span class="assess__progress-count" id="rollup_label"></span>
                <div class="assess__bar" id="rollup_bar"></div>
                <span class="assess__progress-outcome" id="score_outcome"></span>
            </div>
            <div class="panel record__panel workbench">
                <div class="panel__head roster__toolbar">
                    <input type="search" id="item_search" class="input roster__search" placeholder="Search by identifier or title..." autocomplete="off" spellcheck="false">
                    <div class="roster__filters">
                        <div class="roster__filter">
                            <select id="family_filter" class="form-select">
                                <option value="">All families</option>
                            </select>
                        </div>
                        <div class="roster__filter">
                            <select id="result_filter" class="form-select">
                                <option value="">All results</option>
                                <option value="Not Assessed">Not Assessed</option>
                                <option value="Implemented">Implemented</option>
                                <option value="Partially Implemented">Partially</option>
                                <option value="Not Implemented">Not Implemented</option>
                                <option value="Not Applicable">Not Applicable</option>
                            </select>
                        </div>
                        <div class="roster__filter">
                            <select id="evidence_filter" class="form-select">
                                <option value="">All evidence</option>
                                <option value="yes">Has evidence</option>
                                <option value="no">No evidence</option>
                            </select>
                        </div>
                    </div>
                    <button type="button" class="btn btn--icon workbench__expand" id="do_fullscreen" aria-label="Full screen" title="Full screen" aria-pressed="false"><i class="fa-regular fa-expand"></i></button>
                </div>
                <div class="workbench__body">
                    <div class="workbench__list">
                        <table class="data controls__table" id="items_table">
                            <thead>
                                <tr>
                                    <th scope="col">Identifier</th>
                                    <th scope="col">Control</th>
                                    <th scope="col">Result</th>
                                    <th scope="col" title="Evidence" aria-label="Evidence"><i class="fa-regular fa-paperclip" aria-hidden="true"></i></th>
                                </tr>
                            </thead>
                            <tbody id="items_body"></tbody>
                        </table>
                        <p class="controls__empty" id="items_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading items&hellip;</p>
                    </div>

                    <section class="workbench__detail" id="detail" aria-label="Control detail">
                        <p class="workbench__empty" id="detail_empty">Select a control to see it.</p>

                        <div class="workbench__form" id="detail_form" hidden>
                            <div class="workbench__scroll">
                                <div class="assess__control-head workbench__head">
                                    <div class="objectives__head workbench__eyebrow">
                                        <p class="assess__eyebrow"><span class="assess__id" id="item_identifier"></span> <span class="assess__sep" aria-hidden="true">&middot;</span> <span class="assess__family" id="item_family"></span></p>
                                        <button type="button" class="objectives__evidence" id="do_evidence_open" aria-label="Evidence for this control" title="Evidence for this control"><i class="fa-regular fa-paperclip" aria-hidden="true"></i><span class="objectives__evidence-count" id="evidence_count"></span></button>
                                    </div>
                                    <h3 class="assess__title" id="item_title"></h3>
                                    <div class="workbench__links">
                                        <div class="dropdown workbench__guidance" id="item_guidance_wrap">
                                            <button type="button" class="workbench__guidance-toggle" id="item_guidance_toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"><i class="fa-regular fa-circle-info"></i> Assessment guidance</button>
                                            <div class="dropdown-menu workbench__guidance-menu">
                                                <p class="assess__text workbench__requirement" id="item_description"></p>
                                                <ul class="workbench__guidance-list" id="item_guidance"></ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="workbench__section">
                                    <?php if ((int) $this->assessment['client_edit_results'] === 1) { ?>
                                    <div class="row mb-4" id="applicability_row">
                                        <div class="col-md-4 form-group">
                                            <label for="item_applicability">Applicability</label>
                                            <select class="form-control" id="item_applicability">
                                                <option value="Applicable">Applicable</option>
                                                <option value="Excluded">Excluded</option>
                                            </select>
                                        </div>
                                        <div class="col-md-8 form-group" id="justification_group">
                                            <label for="item_justification">Justification for exclusion <abbr title="required">*</abbr></label>
                                            <textarea class="form-control" id="item_justification" rows="2"></textarea>
                                        </div>
                                    </div>
                                    <?php } else { ?>
                                    <div class="form-group mb-4" id="applicability_view">
                                        <label>Excluded</label>
                                        <p class="assess__text" id="item_justification_view"></p>
                                    </div>
                                    <?php } ?>

                                    <div class="form-group mb-4" id="objectives_group">
                                        <ul class="objectives" id="item_objectives"></ul>
                                    </div>

                                    <?php if ((int) $this->assessment['client_edit_results'] === 1) { ?>
                                    <div class="form-group mb-4" id="result_group">
                                        <div class="segmented segmented--wrap" id="item_result" role="group" aria-label="Result">
                                            <button type="button" class="segmented__btn" data-value="Not Assessed" aria-pressed="false">Not Assessed</button>
                                            <button type="button" class="segmented__btn" data-value="Implemented" aria-pressed="false">Implemented</button>
                                            <button type="button" class="segmented__btn" data-value="Partially Implemented" aria-pressed="false">Partially</button>
                                            <button type="button" class="segmented__btn" data-value="Not Implemented" aria-pressed="false">Not Implemented</button>
                                            <button type="button" class="segmented__btn" data-value="Not Applicable" aria-pressed="false">Not Applicable</button>
                                        </div>
                                    </div>

                                    <div class="form-check mb-4" id="partial_row">
                                        <input class="form-check-input" type="checkbox" id="item_partial_credit">
                                        <label class="form-check-label" for="item_partial_credit" id="partial_label">Partially effective</label>
                                    </div>
                                    <?php } else { ?>
                                    <div class="form-group mb-4" id="result_view">
                                        <label>Result</label>
                                        <p class="assess__text" id="item_result_view"></p>
                                    </div>
                                    <?php } ?>
                                </div>

                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>
        <?php } ?>
        <?php if ((int) $this->assessment['client_view_vault'] === 1) { ?>
        <div class="tab-pane assess__vault<?php echo (int) $this->assessment['client_view_dashboard'] + (int) $this->assessment['client_view_controls'] === 0 ? ' show active' : ''; ?>" id="tab_vault" role="tabpanel" aria-labelledby="tab_vault_btn">
            <div class="vault">
                <aside class="vault__tree">
                    <div class="panel__head">
                        <h2 class="panel__title">Folders</h2>
                    </div>
                    <ul class="vault__list" id="folder_tree"></ul>
                </aside>

                <section class="vault__files">
                    <div class="vault__toolbar">
                        <input type="search" id="evidence_search" class="input vault__search" placeholder="Search title or file name..." autocomplete="off" spellcheck="false">
                        <select id="type_filter" class="form-select vault__filter" data-width="170px">
                            <option value="">All types</option>
                            <option value="document">Documents</option>
                            <option value="image">Images</option>
                            <option value="archive">Archives</option>
                            <option value="other">Other</option>
                        </select>
                        <?php if ((int) $this->assessment['client_manage_evidence'] === 1) { ?>
                        <button type="button" class="btn btn--primary" id="do_upload_open"><i class="fa-regular fa-arrow-up-from-bracket"></i> Upload</button>
                        <input type="file" id="evidence_file" multiple hidden>
                        <?php } ?>
                    </div>
                    <table class="data data--light" id="evidence_table">
                        <thead>
                            <tr>
                                <th scope="col">Name</th>
                                <th scope="col" class="vault__col-size">Size</th>
                                <th scope="col" class="vault__col-date">Uploaded</th>
                                <th scope="col" class="vault__col-links">Controls</th>
                                <th scope="col"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody id="evidence_body"></tbody>
                    </table>
                    <p class="vault__empty" id="evidence_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading evidence&hellip;</p>
                </section>
            </div>
        </div>
        <?php } ?>
    </div>
</div>

<div class="modal fade" id="item_evidence_modal" tabindex="-1" aria-labelledby="item_evidence_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="item_evidence_modal_title">Evidence</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <ul class="evidence__list" id="item_evidence"></ul>
            </div>
            <?php if ((int) $this->assessment['client_manage_evidence'] === 1) { ?>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" id="do_attach_open"><i class="fa-regular fa-link"></i> Attach from Vault</button>
                <button type="button" class="btn btn--primary" id="do_item_upload_open"><i class="fa-regular fa-arrow-up-from-bracket"></i> Upload New</button>
                <input type="file" id="item_upload_file" multiple hidden>
            </div>
            <?php } ?>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="delete_modal" tabindex="-1" aria-labelledby="delete_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="delete_modal_title">Delete Evidence</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="delete_id" value="0">
                <p>Delete <strong id="delete_title"></strong>? This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_delete" class="btn btn--destructive">Delete Evidence</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="portal_attach_modal" tabindex="-1" aria-labelledby="portal_attach_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="portal_attach_modal_title">Attach Evidence</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="pick__label">Files in <?php echo htmlspecialchars($this->client['company_name'], ENT_QUOTES, 'UTF-8'); ?>&rsquo;s evidence vault <span class="pick__count" id="pick_count"></span></p>
                <div class="vault vault--pick">
                    <aside class="vault__tree">
                        <div class="panel__head">
                            <h2 class="panel__title">Folders</h2>
                        </div>
                        <ul class="vault__list" id="pick_tree"></ul>
                    </aside>

                    <section class="vault__files">
                        <div class="vault__toolbar">
                            <input type="search" id="pick_search" class="input vault__search" placeholder="Search title or file name..." autocomplete="off" spellcheck="false">
                        </div>
                        <div class="pick__scroll">
                            <table class="data data--light" id="pick_table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="pick__sort is-sortable" data-sort="evidence_title">Name</th>
                                        <th scope="col" class="vault__col-size pick__sort is-sortable" data-sort="file_size">Size</th>
                                        <th scope="col" class="vault__col-date pick__sort is-sortable" data-sort="date_created">Uploaded</th>
                                        <th scope="col" class="vault__col-links pick__sort is-sortable" data-sort="link_count">Controls</th>
                                        <th scope="col" class="pick__col-attach"><span class="visually-hidden">Attach</span></th>
                                    </tr>
                                </thead>
                                <tbody id="pick_list"></tbody>
                            </table>
                            <p class="vault__empty" id="pick_empty" hidden></p>
                        </div>
                    </section>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="poam_modal" tabindex="-1" aria-labelledby="poam_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="poam_modal_title">POA&amp;M Register</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="poam__toolbar">
                    <input type="search" id="poam_search" class="input poam__search" placeholder="Search by ID, control, weakness or owner..." autocomplete="off" spellcheck="false">
                    <div class="poam__filter">
                        <select id="poam_status_filter" class="form-select" data-style="form-control" aria-label="Status">
                            <option value="">All statuses</option>
                            <option value="Open">Open</option>
                            <option value="In Progress">In Progress</option>
                            <option value="Ready for Validation">Ready for Validation</option>
                            <option value="Closed">Closed</option>
                        </select>
                    </div>
                </div>
                <div class="poam__scroll">
                    <table class="data poam__table" id="poam_table" hidden>
                        <thead>
                            <tr>
                                <th scope="col" class="poam__col-id">ID</th>
                                <th scope="col" class="poam__col-control">Control</th>
                                <th scope="col">Weakness</th>
                                <th scope="col" class="poam__col-owner">Responsible Owner</th>
                                <th scope="col" class="poam__col-date">Scheduled</th>
                                <th scope="col" class="poam__col-status">Status</th>
                            </tr>
                        </thead>
                        <tbody id="poam_list"></tbody>
                    </table>
                    <p class="poam__empty" id="poam_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading items&hellip;</p>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="poam_item_modal" tabindex="-1" aria-labelledby="poam_item_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="poam_item_modal_title">POA&amp;M Item</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="poam__head">
                    <p class="assess__eyebrow"><span class="assess__id" id="poam_item_control"></span></p>
                    <h3 class="assess__title" id="poam_item_title"></h3>
                    <p class="poam__meta">
                        <span id="poam_item_status"></span>
                        <span class="poam__meta-item" id="poam_item_priority"></span>
                    </p>
                </div>

                <div class="poam__section" id="poam_item_fields">
                    <div class="row">
                        <div class="col-md-6 form-group mb-3">
                            <label>Weakness</label>
                            <p class="assess__text" id="poam_weakness"></p>
                        </div>
                        <div class="col-md-6 form-group mb-3">
                            <label>Corrective Action</label>
                            <p class="assess__text" id="poam_action"></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 form-group mb-3">
                            <label for="poam_owner">Responsible Owner</label>
                            <input type="text" class="form-control" id="poam_owner" maxlength="200">
                        </div>
                        <div class="col-md-6 form-group mb-3">
                            <label for="poam_status">Status</label>
                            <select class="form-control" id="poam_status" data-style="form-control">
                                <option value="Open">Open</option>
                                <option value="In Progress">In Progress</option>
                                <option value="Ready for Validation">Ready for Validation</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12 form-group mb-3">
                            <label for="poam_resources">Resources Required</label>
                            <textarea class="form-control poam__text" id="poam_resources" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12 form-group">
                            <label for="poam_comments">Comments</label>
                            <textarea class="form-control poam__text" id="poam_comments" rows="3"></textarea>
                        </div>
                    </div>
                </div>

                <div class="poam__section">
                    <div class="poam__section-head">
                        <h3 class="record__group-title">Milestones</h3>
                        <button type="button" class="btn btn--secondary btn--sm" id="do_poam_milestone_add"><i class="fa-regular fa-plus"></i> Add Milestone</button>
                    </div>
                    <table class="data data--light poam__milestones" id="poam_milestones_table" hidden>
                        <thead>
                            <tr>
                                <th scope="col">Milestone</th>
                                <th scope="col" class="poam__ms-date">Due</th>
                                <th scope="col" class="poam__ms-date">Completed</th>
                                <th scope="col" class="poam__ms-status">Status</th>
                                <th scope="col" class="poam__ms-actions"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody id="poam_milestones"></tbody>
                    </table>
                    <p class="poam__none" id="poam_milestones_empty">No milestones.</p>
                </div>

                <div class="poam__section">
                    <div class="poam__section-head">
                        <h3 class="record__group-title">Evidence</h3>
                        <span class="poam__ev-actions" id="poam_ev_actions">
                            <button type="button" class="btn btn--secondary btn--sm" id="do_poam_ev_attach_open"><i class="fa-regular fa-link"></i> Attach from Vault</button>
                            <button type="button" class="btn btn--primary btn--sm" id="do_poam_ev_upload_open"><i class="fa-regular fa-arrow-up-from-bracket"></i> Upload New</button>
                            <input type="file" id="poam_ev_upload_file" multiple hidden>
                        </span>
                    </div>
                    <ul class="evidence__list poam__evidence" id="poam_ev_list" hidden></ul>
                    <p class="poam__none" id="poam_ev_empty">No evidence linked.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" id="poam_item_dismiss" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="do_poam_save">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var assessment_id = <?php echo (int) $this->assessment['id']; ?>;
    var access = <?php echo json_encode(array(
        'client_view_dashboard' => (int) $this->assessment['client_view_dashboard'] === 1,
        'client_view_controls' => (int) $this->assessment['client_view_controls'] === 1,
        'client_view_vault' => (int) $this->assessment['client_view_vault'] === 1,
        'client_view_poam' => (int) $this->assessment['client_view_poam'] === 1,
        'client_edit_results' => (int) $this->assessment['client_edit_results'] === 1,
        'client_manage_evidence' => (int) $this->assessment['client_manage_evidence'] === 1,
        'client_edit_poam' => (int) $this->assessment['client_edit_poam'] === 1
    )); ?>;
    var terms = <?php echo json_encode($this->terminology, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var partial_labels = <?php echo json_encode((object) $this->features['partial_labels'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var controls = [];
    var objectives_of = {};
    var current_item = null;
    var evidence_target = null;
    var score = null;
    var dash_poam = {
        open: 0,
        overdue: 0
    };

    var RESULTS = ['Not Assessed', 'Implemented', 'Partially Implemented', 'Not Implemented', 'Not Applicable'];
    var OBJECTIVE_CHOICES = [
        {
            value: 'Implemented',
            label: 'Met',
            icon: 'fa-check'
        },
        {
            value: 'Partially Implemented',
            label: 'Partial',
            icon: 'fa-circle-half-stroke'
        },
        {
            value: 'Not Implemented',
            label: 'Not Met',
            icon: 'fa-xmark'
        },
        {
            value: 'Not Applicable',
            label: 'N/A',
            icon: 'fa-ban'
        }
    ];
    var RESULT_CLASS = {
        'Not Assessed': 'badge--inactive',
        'Implemented': 'badge--active',
        'Partially Implemented': 'badge--onboarding',
        'Not Implemented': 'badge--critical',
        'Not Applicable': 'badge--prospect'
    };
    var DASH_PARTS = [
        ['Implemented', 'is-ok'],
        ['Partially Implemented', 'is-partial'],
        ['Not Implemented', 'is-gap'],
        ['Not Applicable', 'is-na'],
        ['Not Assessed', 'is-none']
    ];

    function term(key, fallback) {
        return terms && terms[key] ? terms[key] : fallback;
    }

    function flags_of(item) {

        if (!item.control_flags) {
            return {};
        }

        try {
            return JSON.parse(item.control_flags);
        } catch (e) {
            return {};
        }
    }

    function result_label(value) {
        return value === 'Partially Implemented' ? 'Partially' : value;
    }

    function list_badge(control) {

        var list = (objectives_of[control.control_identifier] || []).filter(function (objective) {
            return objective.item_result !== 'Not Applicable';
        });

        if (control.item_result !== 'Partially Implemented' || list.length === 0) {
            return result_badge(control.item_result);
        }

        var met = list.filter(function (objective) {
            return objective.item_result === 'Implemented';
        }).length;

        return '<span class="badge ' + RESULT_CLASS['Partially Implemented'] + '" title="' + met + ' of ' + list.length + ' met">' + Math.round(met / list.length * 100) + '%</span>';
    }

    function result_badge(value) {
        return '<span class="badge ' + (RESULT_CLASS[value] || 'badge--inactive') + '">' + esc(result_label(value)) + '</span>';
    }

    function size_label(bytes) {

        var n = parseInt(bytes, 10) || 0;

        if (n < 1024) {
            return n + ' B';
        }

        if (n < 1048576) {
            return Math.round(n / 1024) + ' KB';
        }

        return (n / 1048576).toFixed(1) + ' MB';
    }

    function evidence_total(control) {
        return (objectives_of[control.control_identifier] || []).reduce(function (sum, objective) {
            return sum + parseInt(objective.evidence_count, 10);
        }, parseInt(control.evidence_count, 10));
    }

    function counts_toward_scope(control) {
        return control.applicability !== 'Excluded';
    }

    function result_from_objectives(results) {

        var unanswered = results.filter(function (result) {
            return result === 'Not Assessed';
        }).length;

        if (results.length === 0 || unanswered === results.length) {
            return 'Not Assessed';
        }

        if (unanswered > 0) {
            return 'Partially Implemented';
        }

        var applicable = results.filter(function (result) {
            return result !== 'Not Applicable';
        });

        if (applicable.length === 0) {
            return 'Not Applicable';
        }

        var met = applicable.filter(function (result) {
            return result === 'Implemented';
        }).length;
        var not_met = applicable.filter(function (result) {
            return result === 'Not Implemented';
        }).length;

        if (met === applicable.length) {
            return 'Implemented';
        }

        return not_met === applicable.length ? 'Not Implemented' : 'Partially Implemented';
    }

    function outcome_text(outcome) {

        if (!outcome) {
            return '';
        }

        if (outcome.status === 'pass' || outcome.status === 'conditional') {
            return 'Supports ' + outcome.label;
        }

        if (outcome.status === 'provisional_pass' || outcome.status === 'provisional_conditional') {
            return 'On track for ' + outcome.label;
        }

        return outcome.status === 'not_eligible' ? '' : outcome.label;
    }

    function dash_kpi(label, value, sub, tone) {
        return '<div class="kpi__cell">'
            + '<dt class="kpi__label">' + label + '</dt>'
            + '<dd class="kpi__value' + (tone === '' ? '' : ' ' + tone) + '">' + value + '</dd>'
            + '<dd class="kpi__sub">' + sub + '</dd>'
            + '</div>';
    }

    function dash_row(label, value, sub) {
        return '<li class="adash__row">'
            + '<span class="adash__row-label">' + label + (sub ? '<span class="adash__row-sub">' + sub + '</span>' : '') + '</span>'
            + '<span class="adash__row-value">' + value + '</span>'
            + '</li>';
    }

    function render_dashboard() {

        if (!access.client_view_dashboard || !score) {
            return;
        }

        var counts = score.counts;
        var in_scope = parseInt(score.in_scope, 10) || 0;
        var assessed = in_scope - (counts['Not Assessed'] || 0);
        var gaps = (counts['Not Implemented'] || 0) + (counts['Partially Implemented'] || 0);
        var scoped = 0;
        var evidenced = 0;

        for (var i = 0; i < controls.length; i++) {

            if (!counts_toward_scope(controls[i])) {
                continue;
            }

            scoped++;

            if (evidence_total(controls[i]) > 0) {
                evidenced++;
            }
        }

        var score_value = score.percentage === null ? '0%' : Math.round(score.percentage) + '%';
        var score_lines = [];

        if (score.percentage === null) {
            score_lines.push('Not scored yet');
        }

        if (score.percentage !== null && !score.complete) {
            score_lines.push('Provisional | ' + assessed + ' of ' + in_scope + ' assessed');
        }

        var formal = [];

        if (score.points) {
            formal.push('Points ' + score.points.score + ' of ' + score.points.maximum);
        }

        if (formal.length > 0) {
            score_lines.push(formal.join(' · '));
        }

        $('#adash_kpis').html(
            dash_kpi(
                'Progress',
                (in_scope > 0 ? Math.round(assessed / in_scope * 100) : 0) + '%',
                assessed + ' of ' + in_scope + ' assessed',
                ''
            )
            + dash_kpi(
                'Score',
                score_value,
                score_lines.join('<br>'),
                ''
            )
            + dash_kpi(
                'Gaps',
                gaps,
                gaps > 0 ? (counts['Not Implemented'] || 0) + ' not implemented, ' + (counts['Partially Implemented'] || 0) + ' partial' : 'None',
                gaps > 0 ? 'is-gap' : ''
            )
            + dash_kpi(
                'Evidence',
                (scoped > 0 ? Math.round(evidenced / scoped * 100) : 0) + '%',
                evidenced + ' of ' + scoped + ' with evidence',
                ''
            )
            + dash_kpi(
                'Open POA&amp;M',
                dash_poam.open,
                dash_poam.overdue > 0 ? '<span class="kpi__alert"><i class="fa-regular fa-clock"></i> ' + dash_poam.overdue + ' overdue</span>' : 'none overdue',
                ''
            )
        );

        var families = score.families.slice();
        var html = '';

        for (var f = 0; f < families.length; f++) {

            var fam = families[f];
            var total = 0;
            var bar = '';

            for (var k = 0; k < DASH_PARTS.length; k++) {
                total += fam.counts[DASH_PARTS[k][0]] || 0;
            }

            for (var b = 0; b < DASH_PARTS.length; b++) {

                var n = fam.counts[DASH_PARTS[b][0]] || 0;

                if (n > 0) {
                    bar += '<span class="dash__bar-part ' + DASH_PARTS[b][1] + '" style="width:' + (n / total * 100) + '%" title="' + n + ' ' + result_label(DASH_PARTS[b][0]) + '"></span>';
                }
            }

            html += '<li class="adash__family">'
                + '<span class="adash__family-name" title="' + esc(fam.name) + '">' + esc(fam.name) + '</span>'
                + '<span class="dash__bar adash__family-bar">' + bar + '</span>'
                + '<span class="adash__family-pct">' + (fam.percentage === null ? '0%' : Math.round(fam.percentage) + '%') + '</span>'
                + '</li>';
        }

        $('#adash_families').html(html);

        var weakest = families.filter(function (fam) {
            return (fam.counts['Not Implemented'] || 0) + (fam.counts['Partially Implemented'] || 0) > 0;
        }).sort(function (a, b) {

            var gaps_a = (a.counts['Not Implemented'] || 0) + (a.counts['Partially Implemented'] || 0);
            var gaps_b = (b.counts['Not Implemented'] || 0) + (b.counts['Partially Implemented'] || 0);

            return (a.percentage || 0) - (b.percentage || 0) || gaps_b - gaps_a;
        }).slice(0, 5);

        html = '';

        for (var w = 0; w < weakest.length; w++) {

            var open = (weakest[w].counts['Not Implemented'] || 0) + (weakest[w].counts['Partially Implemented'] || 0);

            html += dash_row(esc(weakest[w].name), Math.round(weakest[w].percentage) + '%', open + (open === 1 ? ' gap' : ' gaps'));
        }

        $('#adash_weakest').html(html === '' ? '<li class="adash__empty">No gaps recorded.</li>' : html);
    }

    function load_score() {

        if (!access.client_view_dashboard) {
            return;
        }

        ApiDataSvc.apiCall('post', 'portal_assessment_score', { assessment_id: assessment_id }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                return;
            }

            score = obj.score;
            render_dashboard();
            render_outcome();
        });
    }

    function load_dashboard_poam() {

        if (!access.client_view_dashboard) {
            return;
        }

        ApiDataSvc.apiCall('post', 'portal_poam_list', { assessment_id: assessment_id }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                return;
            }

            var by = {};
            var html = '';

            dash_poam.open = 0;
            dash_poam.overdue = 0;

            for (var i = 0; i < obj.items.length; i++) {

                var item = obj.items[i];
                var level = item.priority || '';
                var closed = item.poam_status === 'Closed';

                if (!by[level]) {
                    by[level] = {
                        open: 0,
                        closed: 0
                    };
                }

                by[level][closed ? 'closed' : 'open']++;

                if (!closed) {
                    dash_poam.open++;
                }

                if (!closed && item.overdue) {
                    dash_poam.overdue++;
                }
            }

            ['High', 'Medium', 'Low'].forEach(function (level) {

                if (!by[level]) {
                    return;
                }

                html += dash_row(level, by[level].open + ' open', by[level].closed + ' closed');
            });

            $('#adash_poam').html(html === '' ? '<li class="adash__empty">No POA&amp;M items recorded yet.</li>' : html);
            render_dashboard();
        });
    }

    $('#tab_dashboard_btn').on('shown.bs.tab', function () {
        load_score();
        load_dashboard_poam();
    });

    function render_outcome() {

        if (!score) {
            return;
        }

        $('#score_outcome').text(outcome_text(score.outcome))
            .attr('title', score.outcome && score.outcome.reasons.length ? score.outcome.reasons.join('\n') : '')
            .toggleClass('is-ok', !!score.outcome && score.outcome.status !== 'not_eligible');
    }

    function rollup() {

        var counts = {};
        var evidenced = 0;
        var total = 0;

        for (var i = 0; i < RESULTS.length; i++) {
            counts[RESULTS[i]] = 0;
        }

        for (var j = 0; j < controls.length; j++) {

            if (!counts_toward_scope(controls[j])) {
                continue;
            }

            total++;
            counts[controls[j].item_result] = (counts[controls[j].item_result] || 0) + 1;

            if (evidence_total(controls[j]) > 0) {
                evidenced++;
            }
        }

        var assessed = total - counts['Not Assessed'];

        for (var k = 0; k < RESULTS.length; k++) {
            $('#result_filter option[value="' + RESULTS[k] + '"]').text(result_label(RESULTS[k]) + ' (' + counts[RESULTS[k]] + ')');
        }

        $('#evidence_filter option[value="yes"]').text('Has evidence (' + evidenced + ')');
        $('#evidence_filter option[value="no"]').text('No evidence (' + (total - evidenced) + ')');

        var segments = '';
        var BAR = [
            ['Implemented', 'is-ok'],
            ['Partially Implemented', 'is-partial'],
            ['Not Implemented', 'is-gap'],
            ['Not Applicable', 'is-na']
        ];

        for (var b = 0; b < BAR.length; b++) {
            if (counts[BAR[b][0]] > 0) {
                segments += '<span class="assess__bar-part ' + BAR[b][1] + '" style="width:' + (counts[BAR[b][0]] / total * 100) + '%" title="' + counts[BAR[b][0]] + ' ' + result_label(BAR[b][0]) + '"></span>';
            }
        }

        $('#rollup_bar').html(segments);
        $('#rollup_label').text((total > 0 ? Math.round(assessed / total * 100) : 0) + '%');
        $('#score_row').prop('hidden', false);
    }

    function objective_summary(control) {

        var list = objectives_of[control.control_identifier] || [];
        var answered = 0;

        for (var i = 0; i < list.length; i++) {
            if (list[i].item_result !== 'Not Assessed') {
                answered++;
            }
        }

        if (list.length === 0) {
            return '';
        }

        return '<span class="controls__sub">' + answered + ' of ' + list.length + ' ' + esc(term('objectives', 'objectives')) + ' answered</span>';
    }

    function render() {

        var html = '';
        var current = null;
        var families = [];

        for (var i = 0; i < controls.length; i++) {

            var it = controls[i];
            var family = it.family === '' ? 'Ungrouped' : it.family;

            if (family !== current) {
                current = family;
                families.push(family);
                html += '<tr class="controls__family" data-family="' + esc(family) + '"><td colspan="4">' + esc(family) + '</td></tr>';
            }

            html += '<tr class="item__row' + (current_item && parseInt(current_item.id, 10) === parseInt(it.id, 10) ? ' is-selected' : '') + '" data-id="' + it.id + '" data-family="' + esc(family) + '"'
                + ' data-result="' + esc(it.item_result) + '"'
                + ' data-evidence="' + (evidence_total(it) > 0 ? 'yes' : 'no') + '" tabindex="0">'
                + '<td class="controls__id">' + esc(it.control_identifier) + '</td>'
                + '<td><span class="controls__title">' + esc(it.control_title) + '</span>' + objective_summary(it) + '</td>'
                + '<td>' + list_badge(it) + '</td>'
                + '<td class="item__evidence">' + (evidence_total(it) > 0
                    ? '<span class="badge badge--active">' + evidence_total(it) + '</span>'
                    : '') + '</td>'
                + '</tr>';
        }

        $('#items_body').html(html);

        var chosen = $('#family_filter').val();
        var options = '<option value="">All ' + esc(term('families', 'families')) + '</option>';

        for (var f = 0; f < families.length; f++) {
            options += '<option value="' + esc(families[f]) + '">' + esc(families[f]) + '</option>';
        }

        $('#family_filter').html(options).val(chosen);

        if ($('#family_filter').val() === null) {
            $('#family_filter').val('');
        }

        rollup();
    }

    function filter() {

        var text_term = $('#item_search').val().trim().toLowerCase();
        var family = $('#family_filter').val();
        var result = $('#result_filter').val();
        var evidence = $('#evidence_filter').val();
        var visible = 0;

        $('#items_body .controls__family').each(function () {

            var matched = 0;

            $(this).nextUntil('.controls__family', '.item__row').each(function () {

                var row = $(this);
                var text = row.find('.controls__id').text().toLowerCase()
                    + ' ' + row.find('.controls__title').text().toLowerCase();
                var hit = (text_term === '' || text.indexOf(text_term) !== -1)
                    && (family === '' || row.attr('data-family') === family)
                    && (result === '' || row.attr('data-result') === result)
                    && (evidence === '' || row.attr('data-evidence') === evidence);

                row.toggle(hit);

                if (hit) {
                    matched++;
                }
            });

            $(this).toggle(matched > 0);
            visible += matched;
        });

        $('#items_table').toggle(visible > 0);
        $('#items_empty').toggle(visible === 0);

        if (visible === 0) {
            $('#items_empty').text(controls.length === 0
                ? 'This assessment has no items.'
                : 'No items match the current filters');
        }
    }

    function split(list) {

        controls = [];
        objectives_of = {};

        for (var i = 0; i < list.length; i++) {

            if (list[i].control_kind === 'objective') {

                if (!objectives_of[list[i].parent_identifier]) {
                    objectives_of[list[i].parent_identifier] = [];
                }

                objectives_of[list[i].parent_identifier].push(list[i]);
            } else {
                controls.push(list[i]);
            }
        }
    }

    function load(keep_open) {

        ApiDataSvc.apiCall('post', 'portal_items', { assessment_id: assessment_id }, function (data) {

            var scroll = $('#detail, .workbench__list, #items_body, .workbench__form').map(function () {
                return {
                    node: this,
                    top: this.scrollTop
                };
            }).get();

            split(JSON.parse(data));

            if (keep_open && current_item) {
                for (var j = 0; j < controls.length; j++) {
                    if (parseInt(controls[j].id, 10) === parseInt(current_item.id, 10)) {
                        current_item = controls[j];
                        break;
                    }
                }
            }

            render_dashboard();

            if (!access.client_view_controls) {
                return;
            }

            render();
            filter();

            if (keep_open) {
                for (var k = 0; k < scroll.length; k++) {
                    scroll[k].node.scrollTop = scroll[k].top;
                }
            }

            if (!current_item) {

                var first = $('#items_body .item__row').filter(function () {
                    return this.style.display !== 'none';
                }).first();

                if (first.length > 0) {
                    open_item(first.attr('data-id'));
                }
            }
        });
    }

    function set_fullscreen(on) {
        $('.workbench').toggleClass('is-fullscreen', on);
        $('body').toggleClass('has-fullscreen', on);
        $('#do_fullscreen').attr({
            'aria-pressed': on ? 'true' : 'false',
            'aria-label': on ? 'Exit full screen' : 'Full screen',
            'title': on ? 'Exit full screen' : 'Full screen'
        }).html('<i class="fa-regular ' + (on ? 'fa-compress' : 'fa-expand') + '"></i>');
    }

    $('#do_fullscreen').click(function () {
        set_fullscreen(!$('.workbench').hasClass('is-fullscreen'));
    });

    $(document).on('keydown', function (e) {
        if (e.key === 'Escape' && $('.workbench').hasClass('is-fullscreen') && $('.modal.show').length === 0) {
            set_fullscreen(false);
        }
    });

    $('#item_search').on('input', filter);
    $('#family_filter, #result_filter, #evidence_filter').on('change', filter);

    function sentence(text) {

        var trimmed = String(text || '').trim();

        return trimmed.charAt(0).toUpperCase() + trimmed.slice(1);
    }

    function render_objectives(list) {

        var html = '';

        for (var i = 0; i < list.length; i++) {

            var choice = '';

            if (access.client_edit_results) {

                var buttons = '';

                for (var c = 0; c < OBJECTIVE_CHOICES.length; c++) {

                    var on = list[i].item_result === OBJECTIVE_CHOICES[c].value;

                    buttons += '<button type="button" class="segmented__btn' + (on ? ' is-on' : '') + '" data-value="' + OBJECTIVE_CHOICES[c].value + '" aria-pressed="' + (on ? 'true' : 'false') + '"><i class="fa-regular ' + OBJECTIVE_CHOICES[c].icon + '"></i> ' + OBJECTIVE_CHOICES[c].label + '</button>';
                }

                choice = '<div class="segmented segmented--sm objectives__choice" role="group" aria-label="Result for ' + esc(list[i].control_identifier) + '">' + buttons + '</div>';
            } else {
                choice = '<div class="objectives__choice">' + result_badge(list[i].item_result) + '</div>';
            }

            var short_id = list[i].control_identifier.indexOf(list[i].parent_identifier) === 0
                ? list[i].control_identifier.slice(list[i].parent_identifier.length).replace(/^[-.]/, '')
                : list[i].control_identifier;

            html += '<li class="objectives__item" data-id="' + list[i].id + '" data-result="' + esc(list[i].item_result) + '">'
                + '<div class="objectives__text"><div class="objectives__head"><span class="objectives__id">' + esc(short_id) + '</span>'
                + '<button type="button" class="objectives__evidence" data-id="' + list[i].id + '" aria-label="Evidence for ' + esc(list[i].control_identifier) + '" title="Evidence for ' + esc(list[i].control_identifier) + '"><i class="fa-regular fa-paperclip" aria-hidden="true"></i><span class="objectives__evidence-count">' + (parseInt(list[i].evidence_count, 10) || 0) + '</span></button></div>'
                + (list[i].description && list[i].description !== list[i].control_title ? '<span class="objectives__title">' + esc(list[i].control_title) + '</span>' : '')
                + '<span class="objectives__statement">' + esc(sentence(list[i].description || list[i].control_title)) + '</span></div>'
                + choice
                + '</li>';
        }

        $('#item_objectives').html(html);
    }

    function set_result(item_result) {
        $('#item_result .segmented__btn').removeClass('is-on').attr('aria-pressed', 'false');
        $('#item_result .segmented__btn[data-value="' + item_result + '"]').addClass('is-on').attr('aria-pressed', 'true');
    }

    function current_result() {
        return $('#item_result .segmented__btn.is-on').attr('data-value') || 'Not Assessed';
    }

    function objective_values() {
        return $('#item_objectives .objectives__item').map(function () {
            return {
                id: $(this).attr('data-id'),
                result: $(this).find('.segmented__btn.is-on').attr('data-value') || 'Not Assessed'
            };
        }).get();
    }

    function sync_locked_result() {

        var list = objective_values();
        var excluded = $('#applicability_row').css('display') !== 'none' && $('#item_applicability').val() === 'Excluded';

        if (excluded) {
            set_result('Not Applicable');
        } else if (list.length > 0) {
            set_result(result_from_objectives(list.map(function (o) {
                return o.result;
            })));
        }

        $('#result_group').toggle(!excluded && list.length === 0);
    }

    $('#item_result').on('click', '.segmented__btn', function () {
        set_result($(this).attr('data-value'));
    });

    $('#item_objectives').on('click', '.segmented__btn', function () {

        var group = $(this).closest('.segmented');
        var was_on = $(this).hasClass('is-on');

        group.find('.segmented__btn').removeClass('is-on').attr('aria-pressed', 'false');

        if (!was_on) {
            $(this).addClass('is-on').attr('aria-pressed', 'true');
        }

        $(this).closest('.objectives__item').attr('data-result', was_on ? 'Not Assessed' : $(this).attr('data-value'));

        sync_locked_result();
    });

    $('#item_applicability').on('change', function () {
        $('#justification_group').toggle($(this).val() === 'Excluded');
        sync_locked_result();
    });

    function open_item(id) {

        current_item = null;

        for (var i = 0; i < controls.length; i++) {
            if (parseInt(controls[i].id, 10) === parseInt(id, 10)) {
                current_item = controls[i];
                break;
            }
        }

        if (!current_item) {
            return;
        }

        var flags = flags_of(current_item);
        var list = objectives_of[current_item.control_identifier] || [];
        var guidance = (current_item.guidance || '').trim();
        var weight = current_item.control_weight === null ? null : parseInt(current_item.control_weight, 10);
        var partial = current_item.partial_weight === null ? null : parseInt(current_item.partial_weight, 10);
        var excluded = current_item.applicability === 'Excluded';

        $('#items_body .item__row').removeClass('is-selected');
        $('#items_body .item__row[data-id="' + current_item.id + '"]').addClass('is-selected');

        $('#item_identifier').text(current_item.control_identifier);
        $('#item_title').text(current_item.control_title);
        $('#item_family').text(current_item.family === '' ? 'Ungrouped' : current_item.family);
        $('#item_description').text(current_item.description === current_item.control_title ? '' : current_item.description).toggle(current_item.description !== '' && current_item.description !== current_item.control_title);
        $('#item_guidance').html(guidance === '' ? '' : guidance.split('\n').filter(function (line) {
            return line.trim() !== '';
        }).map(function (line) {

            var match = line.match(/^([^:]{2,60}):\s*(.+)$/);

            return match
                ? '<li><strong>' + esc(match[1]) + '</strong> ' + esc(match[2]) + '</li>'
                : '<li>' + esc(line) + '</li>';
        }).join(''));
        bootstrap.Dropdown.getOrCreateInstance(document.getElementById('item_guidance_toggle')).hide();
        $('#item_guidance_wrap').toggle(guidance !== '' || (current_item.description !== '' && current_item.description !== current_item.control_title));

        $('#objectives_group').toggle(list.length > 0);
        render_objectives(list);

        if (access.client_edit_results) {
            $('#applicability_row').toggle(flags.applicability === true);
            $('#item_applicability').val(current_item.applicability || 'Applicable');
            $('#item_justification').val(current_item.applicability_justification || '');
            $('#justification_group').toggle(excluded);
            $('#partial_row').toggle(partial !== null);
            $('#partial_label').text(partial === null ? '' : (partial_labels[current_item.control_identifier] || 'Partially effective') + ': subtract ' + partial + ' points instead of ' + weight);
            $('#item_partial_credit').prop('checked', parseInt(current_item.partial_credit, 10) === 1);
            set_result(current_item.item_result);
            sync_locked_result();
        } else {
            $('#applicability_view').toggle(excluded);
            $('#item_justification_view').text(current_item.applicability_justification || '');
            $('#result_view').toggle(list.length === 0 || excluded);
            $('#item_result_view').html(result_badge(current_item.item_result));
        }

        $('#detail_empty').prop('hidden', true);
        $('#detail_form').prop('hidden', false);
        $('#detail .workbench__scroll').scrollTop(0);

        evidence_target = current_item;
        $('#evidence_count').text(evidence_total(current_item));

    }

    $('#items_body').on('click', '.item__row', function () {
        open_item($(this).attr('data-id'));
    });

    $('#items_body').on('keydown', '.item__row', function (e) {
        if (e.key === 'Enter') {
            open_item($(this).attr('data-id'));
        }
    });

    var saving = false;
    var save_again = false;

    function save_item() {

        if (!current_item || !access.client_edit_results) {
            return;
        }

        if ($('#applicability_row').css('display') !== 'none' && $('#item_applicability').val() === 'Excluded' && $('#item_justification').val().trim() === '') {
            return;
        }

        if (saving) {
            save_again = true;
            return;
        }

        saving = true;

        var values = {
            item_id: current_item.id,
            item_result: current_result(),
            partial_credit: $('#item_partial_credit').is(':checked') ? '1' : '0',
            applicability: $('#item_applicability').val(),
            applicability_justification: $('#item_justification').val().trim(),
            objectives: objective_values()
        };

        ApiDataSvc.apiCall('post', 'portal_save_item', values, function (data) {

            var obj = JSON.parse(data);

            saving = false;

            if (obj.success) {
                load(true);
                load_score();
            } else {
                toastr.error(obj.message);
            }

            if (save_again) {
                save_again = false;
                save_item();
            }
        }, function () {
            saving = false;
            toastr.error('That change could not be saved. Try again.');
        });
    }

    $('#item_objectives, #item_result').on('click', '.segmented__btn', save_item);
    $('#item_applicability, #item_justification, #item_partial_credit').on('change', save_item);

    function open_evidence(target) {
        evidence_target = target;
        $('#item_evidence_modal_title').text('Evidence for ' + target.control_identifier);
        $('#item_evidence').html('<li class="evidence__none"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading evidence&hellip;</li>');
        load_item_evidence();
        modal('item_evidence_modal').show();
    }

    $('#do_evidence_open').click(function () {
        open_evidence(current_item);
    });

    $('#item_objectives').on('click', '.objectives__evidence', function () {

        var id = parseInt($(this).attr('data-id'), 10);
        var target = (objectives_of[current_item.control_identifier] || []).filter(function (objective) {
            return parseInt(objective.id, 10) === id;
        })[0];

        if (target) {
            open_evidence(target);
        }
    });

    function load_item_evidence() {

        if (!evidence_target) {
            return;
        }

        var target = evidence_target;
        var is_objective = target.control_kind === 'objective';

        ApiDataSvc.apiCall('post', 'portal_item_evidence', { item_id: target.id }, function (data) {

            var list = JSON.parse(data);
            var html = '';

            for (var i = 0; i < list.length; i++) {
                html += '<li class="evidence__item" data-id="' + list[i].id + '">'
                    + '<div><a href="#" class="evidence__open" data-id="' + list[i].id + '">' + esc(list[i].evidence_title) + '</a>'
                    + '<span class="evidence__meta">' + esc(list[i].file_name) + ' · ' + size_label(list[i].file_size) + '</span></div>'
                    + (access.client_manage_evidence && list[i].can_unlink
                        ? '<button type="button" class="btn btn--tertiary btn--sm" data-action="detach" data-id="' + list[i].id + '" aria-label="Detach ' + esc(list[i].evidence_title) + '"><i class="fa-regular fa-link-slash"></i></button>'
                        : '')
                    + '</li>';
            }

            if (evidence_target !== target) {
                return;
            }

            $('#item_evidence').html(html === '' ? '<li class="evidence__none">No evidence attached to this ' + (is_objective ? 'objective' : 'control') + ' yet.</li>' : html);

            if (is_objective) {
                target.evidence_count = list.length;
                $('#item_objectives .objectives__evidence[data-id="' + target.id + '"] .objectives__evidence-count').text(list.length);
            } else {
                target.evidence_count = list.length;
                $('#evidence_count').text(evidence_total(target));
            }
        });
    }

    $('#item_evidence').on('click', '[data-action="detach"]', function () {

        var button = this;

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'portal_unlink_evidence', {
            item_id: evidence_target.id,
            evidence_id: $(this).attr('data-id')
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading(button, false);

            if (obj.success) {
                toastr.success(obj.message);
                load_item_evidence();
                load(true);
            } else {
                toastr.error(obj.message);
            }
        }, function () {
            set_loading(button, false);
        });
    });

    function open_evidence_file(link, evidence_id) {

        set_loading(link, true);

        ApiDataSvc.apiCall('post', 'portal_evidence_url', { evidence_id: evidence_id }, function (data) {

            var obj = JSON.parse(data);

            set_loading(link, false);

            if (obj.success) {
                window.open(obj.url, '_blank', 'noopener');
            } else {
                toastr.error(obj.message);
            }
        }, function () {
            set_loading(link, false);
        });
    }

    $('#item_evidence, #pick_list, #evidence_body').on('click', '.evidence__open', function (e) {
        e.preventDefault();
        open_evidence_file(this, $(this).attr('data-id'));
    });

    var pick = {
        mode: 'control',
        folders: [],
        evidence: [],
        folder: 0,
        sort: 'date_created',
        dir: 'desc'
    };

    function extension_of(name) {

        var at = String(name || '').lastIndexOf('.');

        return at === -1 ? 'FILE' : String(name).slice(at + 1).toUpperCase().slice(0, 4);
    }

    function attached_ids() {

        if (pick.mode === 'poam') {
            return poam.payload.evidence.map(function (link) {
                return String(link.evidence_id);
            });
        }

        return $('#item_evidence .evidence__item').map(function () {
            return String($(this).attr('data-id'));
        }).get();
    }

    function pick_children(parent_id) {

        var out = [];

        for (var i = 0; i < pick.folders.length; i++) {
            if (parseInt(pick.folders[i].parent_id, 10) === parseInt(parent_id, 10)) {
                out.push(pick.folders[i]);
            }
        }

        return out;
    }

    function pick_count_of(id) {

        var total = 0;

        for (var i = 0; i < pick.evidence.length; i++) {
            if (parseInt(id, 10) === 0 || parseInt(pick.evidence[i].folder_id, 10) === parseInt(id, 10)) {
                total++;
            }
        }

        return '<span class="vault__count' + (total === 0 ? ' vault__count--empty' : '') + '">' + total + '</span>';
    }

    function pick_branch(parent_id, depth) {

        var html = '';
        var kids = pick_children(parent_id);

        for (var i = 0; i < kids.length; i++) {
            html += '<li class="vault__item' + (pick.folder === parseInt(kids[i].id, 10) ? ' is-on' : '') + '" style="--tree-depth:' + depth + '">'
                + '<button type="button" class="vault__link" data-id="' + kids[i].id + '">'
                + '<i class="fa-regular fa-folder"></i><span class="vault__name">' + esc(kids[i].folder_name) + '</span>'
                + pick_count_of(kids[i].id) + '</button></li>'
                + pick_branch(kids[i].id, depth + 1);
        }

        return html;
    }

    function pick_render_tree() {
        $('#pick_tree').html('<li class="vault__item' + (pick.folder === 0 ? ' is-on' : '') + '" style="--tree-depth:0">'
            + '<button type="button" class="vault__link" data-id="0">'
            + '<i class="fa-regular fa-inbox"></i><span class="vault__name">All Evidence</span>'
            + pick_count_of(0) + '</button></li>'
            + pick_branch(0, 0));
    }

    function pick_key(row) {

        if (pick.sort === 'file_size' || pick.sort === 'link_count') {
            return parseInt(row[pick.sort], 10) || 0;
        }

        if (pick.sort === 'date_created') {
            return parseInt(row.id, 10) || 0;
        }

        return String(row.evidence_title || row.file_name).toLowerCase();
    }

    function pick_visible() {

        var term = $('#pick_search').val().trim().toLowerCase();
        var out = [];

        for (var i = 0; i < pick.evidence.length; i++) {

            var e = pick.evidence[i];

            if (pick.folder !== 0 && parseInt(e.folder_id, 10) !== pick.folder) {
                continue;
            }

            if (term !== '' && (e.evidence_title + ' ' + e.file_name).toLowerCase().indexOf(term) === -1) {
                continue;
            }

            out.push(e);
        }

        out.sort(function (a, b) {

            var x = pick_key(a);
            var y = pick_key(b);

            return (x < y ? -1 : (x > y ? 1 : 0)) * (pick.dir === 'asc' ? 1 : -1);
        });

        return out;
    }

    function pick_empty_text() {

        var term = $('#pick_search').val().trim();

        if (pick.evidence.length === 0) {
            return 'No evidence has been collected yet.';
        }

        if (term !== '') {
            return 'No files match “' + term + '”.';
        }

        return 'This folder is empty.';
    }

    function pick_row(row, attached) {

        var already = attached.indexOf(String(row.id)) !== -1;
        var used = parseInt(row.link_count, 10);

        return '<tr class="vault__row">'
            + '<td class="vault__cell-name"><span class="vault__line">'
            + '<a href="#" class="vault__title evidence__open" data-id="' + row.id + '" title="' + esc(row.evidence_title) + '">' + esc(row.evidence_title) + '</a>'
            + '<span class="vault__file" title="' + esc(row.file_name) + '">' + esc(row.file_name) + ' &middot; ' + esc(extension_of(row.file_name)) + '</span>'
            + '</span></td>'
            + '<td class="vault__col-size">' + size_label(row.file_size) + '</td>'
            + '<td class="vault__col-date">' + esc(row.date_created_display) + '</td>'
            + '<td class="vault__col-links"><span class="chip' + (used > 0 ? '' : ' chip--empty') + '">' + used + '</span></td>'
            + '<td class="pick__col-attach">' + (already
                ? '<span class="badge badge--active">Attached</span>'
                : '<button type="button" class="btn btn--secondary btn--sm" data-action="attach" data-id="' + row.id + '">Attach</button>')
            + '</td></tr>';
    }

    function mark_sort() {
        $('#portal_attach_modal .pick__sort').removeClass('is-asc is-desc');
        $('#portal_attach_modal .pick__sort[data-sort="' + pick.sort + '"]').addClass(pick.dir === 'asc' ? 'is-asc' : 'is-desc');
    }

    function pick_render() {

        var rows = pick_visible();
        var attached = attached_ids();
        var html = '';

        for (var i = 0; i < rows.length; i++) {
            html += pick_row(rows[i], attached);
        }

        $('#pick_list').html(html);
        $('#pick_table').toggle(rows.length > 0);
        $('#pick_empty').prop('hidden', rows.length > 0).text(pick_empty_text());
        $('#pick_count').text(pick.evidence.length + (pick.evidence.length === 1 ? ' file' : ' files'));
        mark_sort();
    }

    function pick_open(mode, button) {

        pick.mode = mode;
        $('#portal_attach_modal .modal-dialog').toggleClass('pick--wide', mode === 'poam');
        pick.folders = [];
        pick.evidence = [];
        pick.folder = 0;
        pick.sort = 'date_created';
        pick.dir = 'desc';

        $('#pick_search').val('');
        $('#pick_list').empty();
        pick_render_tree();
        pick_render();
        set_loading(button, true);

        var pending = 2;

        function finish() {

            pending--;

            if (pending > 0) {
                return;
            }

            set_loading(button, false);
            pick_render_tree();
            pick_render();
            modal('portal_attach_modal').show();
        }

        ApiDataSvc.apiCall('post', 'portal_folders', {}, function (data) {
            pick.folders = JSON.parse(data);
            finish();
        }, function () {
            set_loading(button, false);
        });

        ApiDataSvc.apiCall('post', 'portal_evidence', {}, function (data) {
            pick.evidence = JSON.parse(data);
            finish();
        }, function () {
            set_loading(button, false);
        });
    }

    $('#do_attach_open').click(function () {
        pick_open('control', this);
    });

    $('#pick_tree').on('click', '.vault__link', function () {
        pick.folder = parseInt($(this).attr('data-id'), 10);
        pick_render_tree();
        pick_render();
    });

    $('#pick_search').on('input', pick_render);

    $(document).on('click', '#portal_attach_modal .is-sortable', function () {

        var column = $(this).attr('data-sort');

        if (pick.sort === column) {
            pick.dir = (pick.dir === 'asc') ? 'desc' : 'asc';
        } else {
            pick.sort = column;
            pick.dir = (column === 'evidence_title') ? 'asc' : 'desc';
        }

        pick_render();
    });

    function link_target(evidence_id, done) {

        if (pick.mode === 'poam') {
            ApiDataSvc.apiCall('post', 'portal_poam_evidence_link', {
                item_id: poam.payload.item.id,
                evidence_id: evidence_id
            }, done);
            return;
        }

        ApiDataSvc.apiCall('post', 'portal_link_evidence', {
            item_id: evidence_target.id,
            evidence_id: evidence_id
        }, done);
    }

    function refresh_target() {

        if (pick.mode === 'poam') {
            poam.changed = true;
            poam_reload_item();
            return;
        }

        load_item_evidence();
        load(true);
    }

    $('#pick_list').on('click', '[data-action="attach"]', function () {

        var button = this;

        set_loading(button, true);

        link_target($(this).attr('data-id'), function (data) {

            var obj = JSON.parse(data);

            set_loading(button, false);

            if (obj.success) {
                modal('portal_attach_modal').hide();
                toastr.success(obj.message);
                refresh_target();
            } else {
                toastr.error(obj.message);
            }
        });
    });

    function file_title(name) {

        var at = String(name).lastIndexOf('.');

        return (at > 0 ? String(name).slice(0, at) : String(name)).replace(/[_-]+/g, ' ').trim();
    }

    var uploaded = 0;

    function upload_next(files, index, done) {

        if (index >= files.length) {
            done();
            return;
        }

        var form_data = new FormData();

        form_data.append('folder_id', 0);
        form_data.append('evidence_file', files[index]);
        form_data.append('evidence_title', file_title(files[index].name));
        form_data.append('description', '');
        form_data.append('csrf_token', $('meta[name="csrf-token"]').attr('content'));

        $.ajax({
            url: '/api/portal_upload_evidence',
            type: 'POST',
            data: form_data,
            processData: false,
            contentType: false,
            success: function (data) {

                var obj = JSON.parse(data);

                if (!obj.success) {
                    toastr.error(files[index].name + ': ' + obj.message);
                    upload_next(files, index + 1, done);
                    return;
                }

                link_target(obj.evidence_id, function (linked) {

                    var res = JSON.parse(linked);

                    if (res.success) {
                        uploaded++;
                    } else {
                        toastr.error(files[index].name + ': ' + res.message);
                    }

                    upload_next(files, index + 1, done);
                });
            },
            error: function () {
                toastr.error(files[index].name + ' could not be uploaded.');
                upload_next(files, index + 1, done);
            }
        });
    }

    function upload_files(mode, input, button) {

        var files = Array.prototype.slice.call(input.files || []);

        if (files.length === 0) {
            return;
        }

        pick.mode = mode;
        uploaded = 0;
        set_loading(button, true);

        upload_next(files, 0, function () {

            set_loading(button, false);

            if (uploaded > 0) {
                toastr.success(uploaded === 1 ? 'Evidence uploaded' : uploaded + ' files uploaded');
            }

            refresh_target();
        });
    }

    $('#do_item_upload_open').click(function () {
        $('#item_upload_file').val('').trigger('click');
    });

    $('#item_upload_file').on('change', function () {
        upload_files('control', this, '#do_item_upload_open');
    });

    var poam = {
        items: [],
        payload: null,
        changed: false
    };
    var POAM_STATUS_CLASS = {
        'Open': 'badge--prospect',
        'In Progress': 'badge--onboarding',
        'Ready for Validation': 'badge--admin',
        'Closed': 'badge--active'
    };
    var POAM_MILESTONE_CLASS = {
        'Not Started': 'badge--inactive',
        'In Progress': 'badge--onboarding',
        'Completed': 'badge--active'
    };

    function poam_badge(value, classes) {
        return '<span class="badge ' + (classes[value] || 'badge--inactive') + '">' + esc(value) + '</span>';
    }

    function poam_date(value) {

        if (!value || String(value).indexOf('0000') === 0) {
            return '';
        }

        var parts = String(value).slice(0, 10).split('-');
        var date = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));

        return date.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric'
        });
    }

    function poam_set_empty(text, loading) {
        $('#poam_empty').html(loading ? '<i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> ' + esc(text) : esc(text)).prop('hidden', false);
    }

    function poam_load() {

        poam_set_empty('Loading items…', true);
        $('#poam_table').prop('hidden', true);

        ApiDataSvc.apiCall('post', 'portal_poam_list', { assessment_id: assessment_id }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                poam_set_empty(obj.message, false);
                toastr.error(obj.message);
                return;
            }

            poam.items = obj.items;
            poam_render();
        }, function () {
            poam_set_empty('The register could not be loaded.', false);
        });
    }

    function poam_visible() {

        var term = $('#poam_search').val().trim().toLowerCase();
        var status = $('#poam_status_filter').val() || '';
        var out = [];

        for (var i = 0; i < poam.items.length; i++) {

            var item = poam.items[i];
            var haystack = [
                item.poam_ref,
                item.source_ref,
                item.source_title,
                item.weakness,
                item.owner_name
            ].join(' ').toLowerCase();

            if (status !== '' && item.poam_status !== status) {
                continue;
            }

            if (term !== '' && haystack.indexOf(term) === -1) {
                continue;
            }

            out.push(item);
        }

        return out;
    }

    function poam_row(item) {

        var owner = item.owner_name ? esc(item.owner_name) : '<span class="poam__muted">Not assigned</span>';
        var scheduled = item.scheduled_completion_date ? '<span class="' + (item.overdue ? 'poam__overdue' : '') + '">' + esc(poam_date(item.scheduled_completion_date)) + '</span>' : '';

        return '<tr class="rowlink poam__row" tabindex="0" data-id="' + item.id + '">'
            + '<td class="poam__col-id">' + esc(item.poam_ref) + '</td>'
            + '<td class="poam__col-control" title="' + esc(item.source_title) + '">' + esc(item.source_ref) + '</td>'
            + '<td class="poam__clip" title="' + esc(item.weakness) + '">' + esc(item.weakness) + '</td>'
            + '<td class="poam__col-owner poam__clip">' + owner + '</td>'
            + '<td class="poam__col-date">' + scheduled + '</td>'
            + '<td class="poam__col-status">' + poam_badge(item.poam_status, POAM_STATUS_CLASS) + '</td>'
            + '</tr>';
    }

    function poam_render() {

        var rows = poam_visible();
        var html = '';

        for (var i = 0; i < rows.length; i++) {
            html += poam_row(rows[i]);
        }

        $('#poam_list').html(html);
        $('#poam_table').prop('hidden', rows.length === 0);

        if (rows.length > 0) {
            $('#poam_empty').prop('hidden', true);
            return;
        }

        poam_set_empty(poam.items.length === 0 ? 'No POA&M items' : 'No items match.', false);
    }

    $('#do_poam_open').click(function () {
        $('#poam_search').val('');
        $('#poam_status_filter').val('');
        modal('poam_modal').show();
        poam_load();
    });

    $('#poam_search').on('input', function () {
        poam_render();
    });

    $('#poam_status_filter').on('change', function () {
        poam_render();
    });

    $('#poam_list').on('click', '.poam__row', function () {
        poam_open_item($(this).attr('data-id'));
    });

    $('#poam_list').on('keydown', '.poam__row', function (event) {

        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();
        poam_open_item($(this).attr('data-id'));
    });

    $('#poam_item_modal').on('hidden.bs.modal', function () {

        if (!poam.changed) {
            return;
        }

        poam.changed = false;
        poam_load();
    });

    function poam_open_item(item_id) {

        var row = $('#poam_list .poam__row[data-id="' + item_id + '"]');

        row.addClass('is-loading');

        ApiDataSvc.apiCall('post', 'portal_poam_item_load', { item_id: item_id }, function (data) {

            var obj = JSON.parse(data);

            row.removeClass('is-loading');

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            if (!$('#poam_item_modal').hasClass('show')) {
                modal('poam_item_modal').show();
            }

            poam_fill(obj);
        }, function () {
            row.removeClass('is-loading');
        });
    }

    function poam_reload_item() {

        ApiDataSvc.apiCall('post', 'portal_poam_item_load', { item_id: poam.payload.item.id }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            poam_fill(obj);
        });
    }

    function poam_is_closed() {
        return poam.payload.item.poam_status === 'Closed' || !access.client_edit_poam;
    }

    function poam_fill(obj) {

        var item = obj.item;

        poam.payload = obj;

        $('#poam_item_modal_title').text(item.poam_ref);
        $('#poam_item_control').text(item.source_ref);
        $('#poam_item_title').text(item.source_title);
        $('#poam_item_status').html(poam_badge(item.poam_status, POAM_STATUS_CLASS));
        $('#poam_item_priority').text(item.priority !== '' ? 'Remediation Priority: ' + item.priority : '').prop('hidden', item.priority === '');

        $('#poam_weakness').text(item.weakness).closest('.form-group').prop('hidden', item.weakness === '');
        $('#poam_action').text(item.action).closest('.form-group').prop('hidden', item.action === '');
        $('#poam_owner').val(item.owner_name || '');
        $('#poam_resources').val(item.resources || '');
        $('#poam_status').val(poam_is_closed() ? 'Open' : item.poam_status);
        $('#poam_comments').val(item.comments || '');

        $('#poam_item_fields .is-invalid').removeClass('is-invalid');
        $('#poam_item_fields').find('input, textarea, select').prop('disabled', poam_is_closed());
        $('#poam_status').closest('.form-group').prop('hidden', poam_is_closed());

        $('#do_poam_save').prop('hidden', poam_is_closed());
        $('#poam_item_dismiss').text(poam_is_closed() ? 'Close' : 'Cancel');
        $('#do_poam_milestone_add').prop('hidden', poam_is_closed());
        $('#poam_ev_actions').prop('hidden', poam_is_closed());

        poam_render_milestones();
        poam_render_evidence();
    }

    function poam_render_evidence() {

        var list = poam.payload.evidence;
        var html = '';

        for (var i = 0; i < list.length; i++) {
            html += '<li class="evidence__item">'
                + '<div class="poam__ev"><span class="poam__ev-title">' + esc(list[i].evidence_title) + '</span><span class="poam__ev-file">' + esc(poam_date(list[i].date_created)) + '</span></div>'
                + '<span class="badge ' + (list[i].evidence_role === 'Closure' ? 'badge--active' : 'badge--prospect') + '">' + esc(list[i].evidence_role) + '</span>'
                + (list[i].can_unlink && !poam_is_closed() ? '<button type="button" class="btn btn--secondary btn--sm" data-action="poam_ev_unlink" data-id="' + list[i].id + '">Unlink</button>' : '')
                + '</li>';
        }

        $('#poam_ev_list').html(html).prop('hidden', list.length === 0);
        $('#poam_ev_empty').prop('hidden', list.length > 0);
    }

    $('#do_poam_ev_attach_open').click(function () {
        pick_open('poam', this);
    });

    $('#do_poam_ev_upload_open').click(function () {
        $('#poam_ev_upload_file').val('').trigger('click');
    });

    $('#poam_ev_upload_file').on('change', function () {
        upload_files('poam', this, '#do_poam_ev_upload_open');
    });

    $('#poam_ev_list').on('click', '[data-action="poam_ev_unlink"]', function () {

        var button = this;

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'portal_poam_evidence_unlink', { link_id: $(this).attr('data-id') }, function (data) {

            var response = JSON.parse(data);

            set_loading(button, false);

            if (!response.success) {
                toastr.error(response.message);
                return;
            }

            toastr.success(response.message);
            poam.changed = true;
            poam_reload_item();
        }, function () {
            set_loading(button, false);
        });
    });

    function poam_value(selector) {
        return String($(selector).val() || '').trim();
    }

    $('#do_poam_save').click(function () {

        var button = this;
        var obj = {
            item_id: poam.payload.item.id,
            owner_name: poam_value('#poam_owner'),
            resources: poam_value('#poam_resources'),
            poam_status: poam_value('#poam_status'),
            comments: poam_value('#poam_comments')
        };

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'portal_poam_item_save', obj, function (data) {

            var response = JSON.parse(data);

            set_loading(button, false);

            if (!response.success) {
                toastr.error(response.message);
                return;
            }

            toastr.success(response.message);
            poam.changed = true;
            poam_reload_item();
        }, function () {
            set_loading(button, false);
        });
    });

    function poam_milestone_view(milestone) {

        var actions = poam_is_closed() ? '' : '<button type="button" class="btn btn--icon btn--sm" data-action="ms_edit" data-id="' + milestone.id + '" aria-label="Edit milestone" title="Edit"><i class="fa-regular fa-pen"></i></button>'
            + '<button type="button" class="btn btn--icon btn--sm" data-action="ms_delete" data-id="' + milestone.id + '" aria-label="Delete milestone" title="Delete"><i class="fa-regular fa-trash"></i></button>';

        return '<tr class="poam__ms" data-id="' + milestone.id + '">'
            + '<td class="poam__ms-text">' + esc(milestone.milestone_text) + '</td>'
            + '<td class="poam__ms-date">' + esc(poam_date(milestone.due_date)) + '</td>'
            + '<td class="poam__ms-date">' + esc(poam_date(milestone.completed_date)) + '</td>'
            + '<td class="poam__ms-status">' + poam_badge(milestone.milestone_status, POAM_MILESTONE_CLASS) + '</td>'
            + '<td class="poam__ms-actions">' + actions + '</td>'
            + '</tr>';
    }

    function poam_milestone_form(milestone) {

        var statuses = poam.payload.milestone_statuses;
        var options = '';

        for (var i = 0; i < statuses.length; i++) {
            options += '<option value="' + esc(statuses[i]) + '"' + (statuses[i] === milestone.milestone_status ? ' selected' : '') + '>' + esc(statuses[i]) + '</option>';
        }

        return '<tr class="poam__ms poam__ms--edit" data-id="' + milestone.id + '">'
            + '<td class="poam__ms-text"><input type="text" class="form-control" data-field="milestone_text" aria-label="Milestone" maxlength="2000" value="' + esc(milestone.milestone_text) + '"></td>'
            + '<td class="poam__ms-date"><input type="date" class="form-control" data-field="due_date" aria-label="Due date" placeholder="Due" value="' + esc(milestone.due_date || '') + '"></td>'
            + '<td class="poam__ms-date"><input type="date" class="form-control" data-field="completed_date" aria-label="Completed date" placeholder="Completed" max="' + esc(new Date().toISOString().slice(0, 10)) + '" value="' + esc(milestone.completed_date || '') + '"></td>'
            + '<td class="poam__ms-status"><select class="form-control" data-field="milestone_status" data-style="form-control" aria-label="Status">' + options + '</select></td>'
            + '<td class="poam__ms-actions">'
            + '<button type="button" class="btn btn--icon btn--sm" data-action="ms_save" data-id="' + milestone.id + '" aria-label="Save milestone" title="Save"><i class="fa-regular fa-check"></i></button>'
            + '<button type="button" class="btn btn--icon btn--sm" data-action="ms_cancel" aria-label="Cancel" title="Cancel"><i class="fa-regular fa-xmark"></i></button>'
            + '</td>'
            + '</tr>';
    }

    function poam_render_milestones() {

        var list = poam.payload.milestones;
        var html = '';

        for (var i = 0; i < list.length; i++) {
            html += poam_milestone_view(list[i]);
        }

        $('#poam_milestones').html(html);
        $('#poam_milestones_table').prop('hidden', list.length === 0);
        $('#poam_milestones_empty').prop('hidden', list.length > 0);
    }

    function poam_find_milestone(milestone_id) {

        var list = poam.payload.milestones;

        for (var i = 0; i < list.length; i++) {
            if (parseInt(list[i].id, 10) === parseInt(milestone_id, 10)) {
                return list[i];
            }
        }

        return null;
    }

    function poam_edit_row(row) {
        date_pickers(row);
        row.find('[data-field="milestone_text"]').trigger('focus');
    }

    $('#do_poam_milestone_add').click(function () {

        poam_render_milestones();

        var row = $(poam_milestone_form({
            id: 0,
            milestone_text: '',
            due_date: '',
            completed_date: '',
            milestone_status: 'Not Started'
        }));

        $('#poam_milestones').append(row);
        $('#poam_milestones_table').prop('hidden', false);
        $('#poam_milestones_empty').prop('hidden', true);
        poam_edit_row(row);
    });

    $('#poam_milestones').on('click', '[data-action="ms_edit"]', function () {

        poam_render_milestones();

        var milestone = poam_find_milestone($(this).attr('data-id'));

        if (milestone === null) {
            return;
        }

        var row = $(poam_milestone_form(milestone));

        $('#poam_milestones .poam__ms[data-id="' + milestone.id + '"]').replaceWith(row);
        poam_edit_row(row);
    });

    $('#poam_milestones').on('click', '[data-action="ms_cancel"]', function () {
        poam_render_milestones();
    });

    $('#poam_milestones').on('click', '[data-action="ms_save"]', function () {

        var button = this;
        var row = $(this).closest('.poam__ms');
        var obj = {
            item_id: poam.payload.item.id,
            milestone_id: $(this).attr('data-id'),
            milestone_text: String(row.find('[data-field="milestone_text"]').val() || '').trim(),
            due_date: String(row.find('[data-field="due_date"]').val() || '').trim(),
            completed_date: String(row.find('[data-field="completed_date"]').val() || '').trim(),
            milestone_status: String(row.find('select[data-field="milestone_status"]').val() || '').trim()
        };

        row.find('[data-field="milestone_text"]').removeClass('is-invalid');

        if (obj.milestone_text === '') {
            row.find('[data-field="milestone_text"]').addClass('is-invalid');
            toastr.error('Describe the milestone');
            return;
        }

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'portal_poam_milestone_save', obj, function (data) {

            var response = JSON.parse(data);

            set_loading(button, false);

            if (!response.success) {
                toastr.error(response.message);
                return;
            }

            toastr.success(response.message);
            poam.changed = true;
            poam_reload_item();
        }, function () {
            set_loading(button, false);
        });
    });

    $('#poam_milestones').on('click', '[data-action="ms_delete"]', function () {

        var button = this;

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'portal_poam_milestone_delete', { milestone_id: $(this).attr('data-id') }, function (data) {

            var response = JSON.parse(data);

            set_loading(button, false);

            if (!response.success) {
                toastr.error(response.message);
                return;
            }

            toastr.success(response.message);
            poam.changed = true;
            poam_reload_item();
        }, function () {
            set_loading(button, false);
        });
    });


    if (access.client_view_controls || access.client_view_dashboard) {
        load();
    }

    load_score();
    load_dashboard_poam();

});
</script>

<?php if ((int) $this->assessment['client_view_vault'] === 1) { ?>
<script>
$(document).ready(function () {

    var vault_user_id = <?php echo (int) Session::get('user_id'); ?>;
    var can_manage = <?php echo (int) $this->assessment['client_manage_evidence'] === 1 ? 'true' : 'false'; ?>;
    var folders = [];
    var evidence = [];
    var selected_folder = 0;
    var loaded = false;
    var DOCUMENT_TYPES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'rtf', 'odt', 'ods'];
    var IMAGE_TYPES = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'heic'];
    var ARCHIVE_TYPES = ['zip', 'gz', 'tgz', '7z'];

    function size_label(bytes) {

        var n = parseInt(bytes, 10) || 0;

        if (n < 1024) {
            return n + ' B';
        }

        if (n < 1048576) {
            return Math.round(n / 1024) + ' KB';
        }

        return (n / 1048576).toFixed(1) + ' MB';
    }

    function extension_of(name) {

        var at = String(name || '').lastIndexOf('.');

        return at === -1 ? '' : String(name).slice(at + 1).toLowerCase();
    }

    function type_of(name) {

        var ext = extension_of(name);

        if (DOCUMENT_TYPES.indexOf(ext) !== -1) {
            return 'document';
        }

        if (IMAGE_TYPES.indexOf(ext) !== -1) {
            return 'image';
        }

        if (ARCHIVE_TYPES.indexOf(ext) !== -1) {
            return 'archive';
        }

        return 'other';
    }

    function children_of(parent_id) {

        var out = [];

        for (var i = 0; i < folders.length; i++) {
            if (parseInt(folders[i].parent_id, 10) === parseInt(parent_id, 10)) {
                out.push(folders[i]);
            }
        }

        return out;
    }

    function file_count_of(id) {

        var total = 0;

        for (var i = 0; i < evidence.length; i++) {
            if (parseInt(id, 10) === 0 || parseInt(evidence[i].folder_id, 10) === parseInt(id, 10)) {
                total++;
            }
        }

        return '<span class="vault__count' + (total === 0 ? ' vault__count--empty' : '') + '">' + total + '</span>';
    }

    function tree_branch(parent_id, depth) {

        var html = '';
        var kids = children_of(parent_id);

        for (var i = 0; i < kids.length; i++) {
            html += '<li class="vault__item' + (selected_folder === parseInt(kids[i].id, 10) ? ' is-on' : '') + '" style="--tree-depth:' + depth + '">'
                + '<button type="button" class="vault__link" data-id="' + kids[i].id + '">'
                + '<i class="fa-regular fa-folder"></i><span class="vault__name">' + esc(kids[i].folder_name) + '</span>'
                + file_count_of(kids[i].id) + '</button></li>'
                + tree_branch(kids[i].id, depth + 1);
        }

        return html;
    }

    function render_tree() {
        $('#folder_tree').html('<li class="vault__item' + (selected_folder === 0 ? ' is-on' : '') + '" style="--tree-depth:0">'
            + '<button type="button" class="vault__link" data-id="0">'
            + '<i class="fa-regular fa-inbox"></i><span class="vault__name">All Evidence</span>'
            + file_count_of(0) + '</button></li>'
            + tree_branch(0, 0));
    }

    function visible_evidence() {

        var term = $('#evidence_search').val().trim().toLowerCase();
        var type = $('#type_filter').val();
        var out = [];

        for (var i = 0; i < evidence.length; i++) {

            var e = evidence[i];

            if (selected_folder !== 0 && parseInt(e.folder_id, 10) !== selected_folder) {
                continue;
            }

            if (type !== '' && type_of(e.file_name) !== type) {
                continue;
            }

            if (term !== '' && (e.evidence_title + ' ' + e.file_name).toLowerCase().indexOf(term) === -1) {
                continue;
            }

            out.push(e);
        }

        return out;
    }

    function can_delete(e) {
        return can_manage && parseInt(e.uploaded_by, 10) === vault_user_id && parseInt(e.link_count, 10) === 0;
    }

    function render() {

        var rows = visible_evidence();
        var html = '';

        for (var i = 0; i < rows.length; i++) {

            var e = rows[i];
            var links = parseInt(e.link_count, 10);
            var ext = extension_of(e.file_name);

            html += '<tr class="vault__row" data-id="' + e.id + '">'
                + '<td class="vault__cell-name"><span class="vault__line">'
                + '<a href="#" class="vault__title evidence__open" data-id="' + e.id + '" title="' + esc(e.evidence_title) + '">' + esc(e.evidence_title) + '</a>'
                + '<span class="vault__file" title="' + esc(e.file_name) + '">' + esc(e.file_name) + (ext === '' ? '' : ' &middot; ' + esc(ext.toUpperCase())) + '</span>'
                + '</span></td>'
                + '<td class="vault__col-size">' + size_label(e.file_size) + '</td>'
                + '<td class="vault__col-date">' + esc(e.date_created_display) + '</td>'
                + '<td class="vault__col-links"><span class="chip' + (links > 0 ? '' : ' chip--empty') + '">' + links + '</span></td>'
                + '<td class="controls__actions">' + (can_delete(e)
                    ? '<span class="dropdown vault__menu">'
                        + '<button type="button" class="btn btn--tertiary btn--sm" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Evidence actions"><i class="fa-regular fa-ellipsis"></i></button>'
                        + '<ul class="dropdown-menu dropdown-menu-end">'
                        + '<li><button type="button" class="dropdown-item dropdown-item--danger" data-action="delete" data-id="' + e.id + '" data-title="' + esc(e.evidence_title) + '"><i class="fa-regular fa-trash-can"></i> Delete</button></li>'
                        + '</ul></span>'
                    : '') + '</td>'
                + '</tr>';
        }

        $('#evidence_body').html(html);
        $('#evidence_table').toggle(rows.length > 0);
        $('#evidence_empty').prop('hidden', rows.length > 0);

        if (rows.length === 0) {
            $('#evidence_empty').text(
                $('#evidence_search').val().trim() !== '' || $('#type_filter').val() !== ''
                    ? 'Nothing matches the current search or filter.'
                    : (selected_folder === 0 ? 'No evidence uploaded yet.' : 'This folder is empty.'));
        }
    }

    function load(done) {

        var pending = 2;

        function finish() {

            pending--;

            if (pending > 0) {
                return;
            }

            loaded = true;
            render_tree();
            render();

            if (done) {
                done();
            }
        }

        ApiDataSvc.apiCall('post', 'portal_folders', {}, function (data) {
            folders = JSON.parse(data);
            finish();
        });

        ApiDataSvc.apiCall('post', 'portal_evidence', {}, function (data) {
            evidence = JSON.parse(data);
            finish();
        });
    }

    $('#tab_vault_btn').on('shown.bs.tab', function () {
        load();
    });

    if ($('#tab_vault').hasClass('active')) {
        load();
    }

    $('#folder_tree').on('click', '.vault__link', function () {
        selected_folder = parseInt($(this).attr('data-id'), 10);
        render_tree();
        render();
    });

    $('#evidence_search').on('input', render);
    $('#type_filter').on('change', render);

    $('#evidence_body').on('click', '[data-action="delete"]', function () {
        $('#delete_id').val($(this).attr('data-id'));
        $('#delete_title').text($(this).attr('data-title'));
        modal('delete_modal').show();
    });

    $('#do_delete').click(function () {

        set_loading('#do_delete', true);

        ApiDataSvc.apiCall('post', 'portal_delete_evidence', { evidence_id: $('#delete_id').val() }, function (data) {

            var obj = JSON.parse(data);

            if (!obj.success) {
                set_loading('#do_delete', false);
                toastr.error(obj.message);
                return;
            }

            load(function () {
                set_loading('#do_delete', false);
                modal('delete_modal').hide();
                toastr.success(obj.message);
            });
        }, function () {
            set_loading('#do_delete', false);
        });
    });

    function file_title(name) {

        var at = String(name).lastIndexOf('.');

        return (at > 0 ? String(name).slice(0, at) : String(name)).replace(/[_-]+/g, ' ').trim();
    }

    function upload_next(files, index, done) {

        if (index >= files.length) {
            done();
            return;
        }

        var form_data = new FormData();

        form_data.append('folder_id', selected_folder);
        form_data.append('evidence_file', files[index]);
        form_data.append('evidence_title', file_title(files[index].name));
        form_data.append('description', '');
        form_data.append('csrf_token', $('meta[name="csrf-token"]').attr('content'));

        $.ajax({
            url: '/api/portal_upload_evidence',
            type: 'POST',
            data: form_data,
            processData: false,
            contentType: false,
            success: function (data) {

                var obj = JSON.parse(data);

                if (!obj.success) {
                    toastr.error(files[index].name + ': ' + obj.message);
                }

                upload_next(files, index + 1, done);
            },
            error: function () {
                toastr.error(files[index].name + ' could not be uploaded.');
                upload_next(files, index + 1, done);
            }
        });
    }

    $('#do_upload_open').click(function () {
        $('#evidence_file').val('').trigger('click');
    });

    $('#evidence_file').on('change', function () {

        var files = Array.prototype.slice.call(this.files || []);

        if (files.length === 0) {
            return;
        }

        set_loading('#do_upload_open', true);

        upload_next(files, 0, function () {
            load(function () {
                set_loading('#do_upload_open', false);
                toastr.success(files.length === 1 ? 'Evidence uploaded' : files.length + ' files uploaded');
            });
        });
    });

});
</script>
<?php } ?>
