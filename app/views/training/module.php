<div class="page tmod" id="tmod" data-module-id="<?php echo (int) $this->module_id; ?>" data-can-edit="<?php echo $this->can_edit ? '1' : '0'; ?>" data-can-publish="<?php echo $this->can_publish ? '1' : '0'; ?>">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title" id="tmod_title"></h1>
        </div>
        <div class="headline__actions">
            <?php if ($this->can_publish) { ?>
            <button type="button" class="btn btn--primary btn--pill" id="do_publish_open" disabled><i class="fa-regular fa-arrow-up-from-bracket"></i> Publish</button>
            <?php } else { ?>
            <a class="btn btn--primary btn--pill" href="/training/module_preview/id/<?php echo (int) $this->module_id; ?>" target="_blank" rel="noopener"><i class="fa-regular fa-eye"></i> Preview</a>
            <?php } ?>
            <div class="dropdown">
                <button type="button" class="btn btn--round" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More Actions"><i class="fa-regular fa-ellipsis"></i></button>
                <ul class="dropdown-menu dropdown-menu-end headline__menu">
                    <?php if ($this->can_publish) { ?>
                    <li><a class="dropdown-item" href="/training/module_preview/id/<?php echo (int) $this->module_id; ?>" target="_blank" rel="noopener"><i class="fa-regular fa-eye"></i> Preview</a></li>
                    <?php } ?>
                    <?php if ($this->can_edit) { ?>
                    <li><button type="button" class="dropdown-item" id="do_details_open"><i class="fa-regular fa-pen"></i> Edit Details</button></li>
                    <li><button type="button" class="dropdown-item" id="do_copy"><i class="fa-regular fa-copy"></i> Copy</button></li>
                    <?php } ?>
                    <li><a class="dropdown-item" href="/training/library_export/id/<?php echo (int) $this->module_id; ?>"><i class="fa-regular fa-file-export"></i> Export</a></li>
                    <?php if ($this->can_edit) { ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><button type="button" class="dropdown-item headline__danger" id="do_archive" hidden><i class="fa-regular fa-box-archive"></i> Archive</button></li>
                    <li><button type="button" class="dropdown-item" id="do_unarchive" hidden><i class="fa-regular fa-box-open"></i> Unarchive</button></li>
                    <?php } ?>
                </ul>
            </div>
        </div>
    </header>

    <div class="tmod__grid">
        <div class="tmod__side">
            <section class="panel tmod__panel">
                <div class="panel__head">
                    <h2 class="panel__title">Details</h2>
                    <?php if ($this->can_edit) { ?>
                    <button type="button" class="btn btn--icon" id="do_details_open_icon" aria-label="Edit Details" title="Edit Details"><i class="fa-regular fa-pen"></i></button>
                    <?php } ?>
                </div>
                <div class="panel__body tmod__scroll">
                    <dl class="tmod__meta" id="tmod_meta"></dl>
                </div>
            </section>
            <section class="panel tmod__panel">
                <div class="panel__head">
                    <h2 class="panel__title">Merge Fields</h2>
                </div>
                <div class="panel__body tmod__scroll" id="tmod_merge"></div>
            </section>
            <section class="panel tmod__panel">
                <div class="panel__head">
                    <h2 class="panel__title">Versions</h2>
                </div>
                <div class="panel__body panel__body--flush tmod__scroll">
                    <table class="data" id="tmod_versions" hidden>
                        <thead>
                            <tr>
                                <th scope="col">Version</th>
                                <th scope="col">Published</th>
                                <th scope="col">By</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                    <p class="tiles__empty" id="tmod_versions_empty" hidden>Not published yet.</p>
                </div>
            </section>
        </div>
        <section class="panel tmod__panel tmod__items">
            <div class="panel__head">
                <h2 class="panel__title">Items</h2>
                <?php if ($this->can_edit) { ?>
                <div class="dropdown">
                    <button type="button" class="btn btn--icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Add Item" title="Add Item"><i class="fa-regular fa-plus"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end headline__menu" id="tmod_add_menu">
                        <li><button type="button" class="dropdown-item" data-add="lesson"><i class="fa-regular fa-book-open"></i> Lesson</button></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><button type="button" class="dropdown-item" data-add="exercise" data-exercise="checklist"><i class="fa-regular fa-list-check"></i> Checklist Exercise</button></li>
                        <li><button type="button" class="dropdown-item" data-add="exercise" data-exercise="sorting"><i class="fa-regular fa-layer-group"></i> Sorting Exercise</button></li>
                        <li><button type="button" class="dropdown-item" data-add="exercise" data-exercise="choose_response"><i class="fa-regular fa-hand-pointer"></i> Choose a Response Exercise</button></li>
                        <li><button type="button" class="dropdown-item" data-add="exercise" data-exercise="branching"><i class="fa-regular fa-code-branch"></i> Branching Scenario</button></li>
                        <li><button type="button" class="dropdown-item" data-add="exercise" data-exercise="written"><i class="fa-regular fa-pen-line"></i> Written Response</button></li>
                        <li><button type="button" class="dropdown-item" data-add="exercise" data-exercise="upload"><i class="fa-regular fa-upload"></i> File Upload</button></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><button type="button" class="dropdown-item" data-add="quiz"><i class="fa-regular fa-circle-question"></i> Quiz</button></li>
                        <li><button type="button" class="dropdown-item" data-add="signoff"><i class="fa-regular fa-signature"></i> Policy Sign-Off</button></li>
                    </ul>
                </div>
                <?php } ?>
            </div>
            <div class="panel__body panel__body--flush tmod__scroll">
                <ul class="alert alert-warning tmod__problems" id="tmod_problems" hidden></ul>
                <ol class="tmod__list" id="tmod_items"></ol>
                <p class="tiles__empty" id="tmod_items_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading module&hellip;</p>
            </div>
        </section>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="item_modal" tabindex="-1" aria-labelledby="item_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="item_modal_title">Item</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="item_modal_body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="do_item_save">Save Item</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="details_modal" tabindex="-1" aria-labelledby="details_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="details_modal_title">Edit Details</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-8">
                        <div class="form-group">
                            <label for="d_title">Title</label>
                            <input type="text" class="form-control" id="d_title" maxlength="150">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="d_minutes">Estimated Minutes</label>
                            <input type="number" class="form-control" id="d_minutes" min="1" max="240" step="1">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="d_type">Program Type</label>
                            <select id="d_type" class="form-select" data-style="form-control"></select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="d_role">Role</label>
                            <select id="d_role" class="form-select" data-style="form-control">
                                <?php foreach ($this->roles as $value => $label) { ?>
                                <option value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="d_level">Level</label>
                            <select id="d_level" class="form-select" data-style="form-control">
                                <?php foreach ($this->levels as $level) { ?>
                                <option value="<?php echo htmlspecialchars($level, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($level, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label for="d_topics">Topics</label>
                            <input type="text" class="form-control" id="d_topics" maxlength="500" autocomplete="off">
                            <small class="form-text">Separate topics with commas, up to 8.</small>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <span class="tmod__label" id="d_standards_label">Standards</span>
                            <div class="tmod__checks" id="d_standards" role="group" aria-labelledby="d_standards_label"></div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label for="d_summary">Summary</label>
                            <textarea class="form-control" id="d_summary" rows="2" maxlength="1000"></textarea>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label for="d_goal">Goal</label>
                            <textarea class="form-control" id="d_goal" rows="2" maxlength="1000"></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="do_details_save">Save Details</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="tmod_confirm_modal" tabindex="-1" aria-labelledby="tmod_confirm_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tmod_confirm_title">Are You Sure?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="tmod_confirm_text"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--destructive" id="do_tmod_confirm">Confirm</button>
            </div>
        </div>
    </div>
</div>

<?php if ($this->can_publish) { ?>
<div class="modal fade" data-bs-backdrop="static" id="publish_modal" tabindex="-1" aria-labelledby="publish_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="publish_modal_title">Publish Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="publish_blocked" hidden>
                    <p>Fix these problems before publishing.</p>
                    <ul class="tlib__errors" id="publish_errors"></ul>
                </div>
                <div id="publish_ready" hidden>
                    <p id="publish_intro"></p>
                    <div class="row">
                        <div class="col-12">
                            <div class="form-group">
                                <label for="publish_note">Change Note</label>
                                <input type="text" class="form-control" id="publish_note" maxlength="500">
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="publish_reviewed">
                                <label class="form-check-label" for="publish_reviewed">I Have Reviewed This Content</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn--primary" id="do_publish" hidden>Publish</button>
            </div>
        </div>
    </div>
</div>
<?php } ?>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
<script src="/js/training.library.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/training.library.js'); ?>"></script>
<script>
$(document).ready(function () {
    TrainingModuleEditor.start('#tmod');
});
</script>
