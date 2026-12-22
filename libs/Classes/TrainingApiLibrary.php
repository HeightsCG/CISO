<?php
/**
 * Content library API actions (training_library_*, training_module_*, training_import_*). Owned by the library area.
 * Staff may view, edit, copy, archive and import; only a firm admin may publish.
 */
trait TrainingApiLibrary
{
    private $library_model_instance = null;

    private function library_model(): TrainingLibraryModel
    {
        if ($this->library_model_instance === null) {
            $this->library_model_instance = new TrainingLibraryModel();
        }

        return $this->library_model_instance;
    }

    /** The library module when the caller's firm owns it; refuses otherwise. */
    private function t_module_or_fail(int $module_id)
    {
        $module = $this->library_model()->get_module(TrainingAccess::firm_id(), $module_id);

        if ($module === null) {
            $this->t_fail('Module not found.');
        }

        return $module;
    }

    private function t_choice(string $key, array $allowed): string
    {
        $value = $this->t_input($key);

        return in_array($value, $allowed, true) ? $value : '';
    }

    public function training_library_listAction()
    {
        if (!TrainingAccess::api_allows('library.view')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->library_model();
        $rows = $model->list_modules(
            $company_id,
            mb_substr($this->t_input('text'), 0, 200),
            $this->t_int('program_type_id'),
            mb_substr($this->t_input('topic'), 0, 60),
            $this->t_choice('level', TrainingImport::LEVELS),
            mb_substr($this->t_input('standard'), 0, 120),
            $this->t_choice('module_status', array('Draft', 'Published', 'Archived')),
            $this->t_choice('review_status', TrainingImport::REVIEW_STATUSES),
            $this->t_choice('module_role', TrainingImport::MODULE_ROLES)
        );

        $this->t_ok('ok', array(
            'modules' => $rows,
            'options' => $model->filter_options($company_id),
            'can_edit' => TrainingAccess::can('library.edit'),
            'can_publish' => TrainingAccess::can('library.publish')
        ));
    }

    public function training_module_loadAction()
    {
        if (!TrainingAccess::api_allows('library.view')) {
            return;
        }

        $module = $this->t_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->library_model();
        $content = $module['content'];
        unset($module['content'], $module['draft_content']);
        $settings = $model->training()->settings_values($company_id);
        $standard_choices = is_array($settings['standards'] ?? null) ? $settings['standards'] : array();
        foreach ($module['standards'] as $standard) {
            if (!in_array($standard, $standard_choices, true)) {
                $standard_choices[] = $standard;
            }
        }

        $policy_choices = is_array($settings['policies'] ?? null) ? $settings['policies'] : array();
        foreach (is_array($content['items'] ?? null) ? $content['items'] : array() as $item) {
            $name = is_array($item) ? trim((string) ($item['policy_name'] ?? '')) : '';
            if ($name !== '' && !in_array($name, $policy_choices, true)) {
                $policy_choices[] = $name;
            }
        }

        $this->t_ok('ok', array(
            'standard_choices' => array_values($standard_choices),
            'policy_choices' => array_values($policy_choices),
            'module' => $module,
            'content' => $content,
            'errors' => TrainingImport::validate_module($content),
            'merge_fields' => $model->merge_report($company_id, $content),
            'versions' => $model->versions($company_id, (int) $module['id']),
            'program_types' => $model->training()->program_types($company_id),
            'can_edit' => TrainingAccess::can('library.edit'),
            'can_publish' => TrainingAccess::can('library.publish')
        ));
    }

    public function training_module_createAction()
    {
        if (!TrainingAccess::api_allows('library.edit')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->library_model();
        $title = $this->t_input('title');
        $type_id = $this->t_int('program_type_id');
        $role = $this->t_choice('module_role', TrainingImport::MODULE_ROLES);
        $level = $this->t_choice('level', TrainingImport::LEVELS);
        $summary = $this->t_input('summary');

        if ($title === '' || mb_strlen($title) > 150) {
            $this->t_fail('Enter a title of up to 150 characters.');
            return;
        }

        if ($model->program_type_name($company_id, $type_id) === '') {
            $this->t_fail('Choose a program type.');
            return;
        }

        if ($role === '' || $level === '') {
            $this->t_fail('Choose a role and a level.');
            return;
        }

        if (mb_strlen($summary) > 1000) {
            $this->t_fail('The summary must be at most 1000 characters.');
            return;
        }

        $id = $model->create_module($company_id, TrainingAccess::user_id(), $title, $type_id, $role, $level, $summary);
        $this->t_ok('Module created', array(
            'module_id' => $id
        ));
    }

    /** Saves the whole draft (MODULE object posted as JSON). Incomplete drafts may be saved; publishing checks everything. */
    public function training_module_saveAction()
    {
        if (!TrainingAccess::api_allows('library.edit')) {
            return;
        }

        $module = $this->t_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            return;
        }

        $content = $this->t_json_input('content');

        if (!is_array($content) || TrainingImport::is_list($content)) {
            $this->t_fail('The module could not be read.');
            return;
        }

        if (strlen(json_encode($content)) > 2000000) {
            $this->t_fail('The module is too large.');
            return;
        }

        $title = $content['title'] ?? null;
        if (!is_string($title) || trim($title) === '' || mb_strlen($title) > 150) {
            $this->t_fail('Enter a title of up to 150 characters.');
            return;
        }

        $items = $content['items'] ?? array();
        if (!TrainingImport::is_list($items) || count($items) > 40) {
            $this->t_fail('A module may have at most 40 items.');
            return;
        }

        foreach ($items as $item) {
            if (!is_array($item) || !in_array($item['type'] ?? '', TrainingImport::ITEM_TYPES, true)) {
                $this->t_fail('An item has an unknown type.');
                return;
            }
        }

        foreach (array_keys($content) as $field) {
            if (!in_array($field, TrainingImport::MODULE_KEYS, true)) {
                unset($content[$field]);
            }
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->library_model();
        $changed = $model->save_draft($company_id, TrainingAccess::user_id(), (int) $module['id'], $content);
        $saved = $model->get_module($company_id, (int) $module['id']);

        $this->t_ok($changed ? 'Draft saved' : 'No changes to save', array(
            'module' => array_diff_key($saved, array('content' => 1, 'draft_content' => 1)),
            'content' => $saved['content'],
            'errors' => TrainingImport::validate_module($saved['content']),
            'merge_fields' => $model->merge_report($company_id, $saved['content'])
        ));
    }

    public function training_module_copyAction()
    {
        if (!TrainingAccess::api_allows('library.edit')) {
            return;
        }

        $module = $this->t_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            return;
        }

        $id = $this->library_model()->copy_module(TrainingAccess::firm_id(), TrainingAccess::user_id(), (int) $module['id']);
        $this->t_ok('Copy created', array(
            'module_id' => $id
        ));
    }

    public function training_module_archiveAction()
    {
        if (!TrainingAccess::api_allows('library.edit')) {
            return;
        }

        $module = $this->t_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            return;
        }

        $this->library_model()->archive_module(TrainingAccess::firm_id(), TrainingAccess::user_id(), (int) $module['id']);
        $this->t_ok('Module archived');
    }

    public function training_module_unarchiveAction()
    {
        if (!TrainingAccess::api_allows('library.edit')) {
            return;
        }

        $module = $this->t_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            return;
        }

        $status = $this->library_model()->unarchive_module(TrainingAccess::firm_id(), TrainingAccess::user_id(), (int) $module['id']);
        $this->t_ok('Module restored', array(
            'module_status' => $status
        ));
    }

    public function training_module_publishAction()
    {
        if (!TrainingAccess::api_allows('library.publish')) {
            return;
        }

        $module = $this->t_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            return;
        }

        $note = mb_substr($this->t_input('change_note'), 0, 500);
        $result = $this->library_model()->publish(TrainingAccess::firm_id(), TrainingAccess::user_id(), (int) $module['id'], $note, $this->t_input('mark_reviewed') === '1');

        if (count($result['errors']) > 0) {
            echo json_encode(array(
                'success' => false,
                'message' => 'Fix the problems listed before publishing.',
                'errors' => $result['errors']
            ));
            return;
        }

        $this->t_ok($result['new_version'] ? 'Published as version '.$result['version_number'] : 'Already published, no changes since version '.$result['version_number'], array(
            'version_id' => $result['version_id'],
            'version_number' => $result['version_number'],
            'new_version' => $result['new_version']
        ));
    }

    /** Firm admins: adds the bundled starter modules the firm does not have yet, as Draft and Needs Review. */
    public function training_library_load_starterAction()
    {
        if (!TrainingAccess::api_allows('library.publish')) {
            return;
        }

        $result = $this->library_model()->load_starter(TrainingAccess::firm_id(), TrainingAccess::user_id());

        if (count($result['errors']) > 0) {
            echo json_encode(array(
                'success' => false,
                'message' => 'The starter content could not be loaded.',
                'errors' => $result['errors']
            ));
            return;
        }

        $this->t_ok($result['created'] > 0 ? 'Added '.$result['created'].' starter modules as drafts' : 'The starter content is already in the library', array(
            'created' => $result['created'],
            'skipped' => $result['skipped']
        ));
    }

    /** Step 1: reads an uploaded .json file or pasted JSON, validates it and returns a preview. Writes nothing. */
    public function training_import_previewAction()
    {
        if (!TrainingAccess::api_allows('library.edit')) {
            return;
        }

        $source = 'Pasted JSON';
        $text = '';

        if (isset($_FILES['import_file']) && is_array($_FILES['import_file'])) {
            $file = $_FILES['import_file'];

            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > TrainingImport::MAX_BYTES) {
                $this->t_fail('The file must be 5 MB or smaller.');
                return;
            }

            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
                $this->t_fail('The file could not be uploaded.');
                return;
            }

            $name = basename((string) $file['name']);

            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'json') {
                $this->t_fail('Choose a .json file.');
                return;
            }

            $source = mb_substr($name, 0, 200);
            $text = (string) file_get_contents((string) $file['tmp_name']);
        } else {
            $text = $this->t_input('json_text');
        }

        list($doc, $error) = TrainingImport::parse($text);

        if ($doc === null) {
            $this->t_fail($error);
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->library_model();
        $preview = $model->preview_import($company_id, $doc);
        $token = $preview['can_import'] ? $model->stash($company_id, TrainingAccess::user_id(), $doc, $source) : '';

        $this->t_ok($preview['can_import'] ? 'Ready to import' : 'The file has problems to fix before it can be imported.', array(
            'token' => $token,
            'source' => $source,
            'preview' => $preview
        ));
    }

    /** Step 2: writes the previewed file. */
    public function training_import_confirmAction()
    {
        if (!TrainingAccess::api_allows('library.edit')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $user_id = TrainingAccess::user_id();
        $model = $this->library_model();
        $stash = $model->unstash($company_id, $user_id, $this->t_input('token'), true);

        if ($stash === null) {
            $this->t_fail('This preview has expired. Choose the file again.');
            return;
        }

        $result = $model->import_document($company_id, $user_id, $stash['doc'], (string) $stash['source']);

        if (count($result['errors']) > 0) {
            echo json_encode(array(
                'success' => false,
                'message' => 'The file has problems to fix before it can be imported.',
                'errors' => $result['errors']
            ));
            return;
        }

        $parts = array();
        $parts[] = $result['created'].' new';
        $parts[] = $result['updated'].' updated';
        $parts[] = $result['unchanged'].' unchanged';

        $this->t_ok('Imported: '.implode(', ', $parts), array(
            'created' => $result['created'],
            'updated' => $result['updated'],
            'unchanged' => $result['unchanged'],
            'template_id' => $result['template_id'],
            'template_note' => $result['template_note']
        ));
    }
}
