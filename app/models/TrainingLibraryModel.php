<?php
/**
 * The firm's content library: modules (library rows only, client_program_id
 * IS NULL), drafts, publishing, copies, import and export. draft_content holds
 * the import-format MODULE object; the title, role, level, topics, standards,
 * summary and program type columns are kept in step with it for listing.
 */
class TrainingLibraryModel extends Model
{
    const STASH_TTL = 3600;

    private $training;

    public function __construct()
    {
        parent::__construct();
        $this->training = new TrainingModel($this->db);
    }

    public function training(): TrainingModel
    {
        return $this->training;
    }

    /* ---------- Reading ---------- */

    /**
     * Library modules for the firm with optional filters. A blank status shows
     * Draft and Published; Archived modules show only when asked for.
     */
    public function list_modules(int $company_id, string $text = '', int $program_type_id = 0, string $topic = '', string $level = '', string $standard = '', string $module_status = '', string $review_status = '', string $module_role = ''): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT m.id, m.module_key, m.title, m.program_type_id, t.type_name, m.module_role, m.module_level, m.topics, m.standards,
                       m.summary, m.module_status, m.review_status, m.published_version_id, m.date_updated, m.draft_content,
                       v.version_number AS published_version_number, v.content_hash AS published_hash
                FROM training_modules m
                LEFT JOIN training_program_types t ON t.id = m.program_type_id and t.company_id = m.company_id
                LEFT JOIN training_module_versions v ON v.id = m.published_version_id and v.company_id = m.company_id
                WHERE m.company_id = :company_id and m.deleted = 0 and m.client_program_id IS NULL
                ORDER BY m.title, m.id";
        $rows = parent::select($sql, $where);
        $out = array();
        $needle = mb_strtolower(trim($text));

        foreach ($rows as $row) {
            $row = $this->shape_row($row);

            if ($module_status === '' && $row['module_status'] === 'Archived') {
                continue;
            }
            if ($module_status !== '' && $row['module_status'] !== $module_status) {
                continue;
            }
            if ($program_type_id > 0 && (int) $row['program_type_id'] !== $program_type_id) {
                continue;
            }
            if ($topic !== '' && !in_array($topic, $row['topics'], true)) {
                continue;
            }
            if ($standard !== '' && !in_array($standard, $row['standards'], true)) {
                continue;
            }
            if ($level !== '' && $row['module_level'] !== $level) {
                continue;
            }
            if ($review_status !== '' && $row['review_status'] !== $review_status) {
                continue;
            }
            if ($module_role !== '' && $row['module_role'] !== $module_role) {
                continue;
            }
            if ($needle !== '') {
                $hay = mb_strtolower($row['title'].' '.$row['module_key'].' '.$row['summary'].' '.implode(' ', $row['topics']).' '.implode(' ', $row['standards']).' '.$row['type_name']);
                if (mb_strpos($hay, $needle) === false) {
                    continue;
                }
            }

            $out[] = $row;
        }

        return $out;
    }

    /** Distinct topics and standards across the library, for the filter menus. */
    public function filter_options(int $company_id): array
    {
        $topics = array();
        $standards = array();

        foreach ($this->list_modules($company_id, '', 0, '', '', '', '') as $row) {
            $topics = array_merge($topics, $row['topics']);
            $standards = array_merge($standards, $row['standards']);
        }

        $topics = array_values(array_unique($topics));
        $standards = array_values(array_unique($standards));
        sort($topics);
        sort($standards);

        return array(
            'topics' => $topics,
            'standards' => $standards,
            'program_types' => $this->training->program_types($company_id)
        );
    }

    private function shape_row(array $row): array
    {
        $content = (string) ($row['draft_content'] ?? '');
        unset($row['draft_content']);
        $row['topics'] = $this->decode_list($row['topics']);
        $row['standards'] = $this->decode_list($row['standards']);
        $row['type_name'] = (string) ($row['type_name'] ?? '');
        $row['published_version_number'] = $row['published_version_number'] === null ? 0 : (int) $row['published_version_number'];
        $row['has_unpublished_changes'] = $row['published_hash'] !== null && $row['published_hash'] !== hash('sha256', $content);
        unset($row['published_hash']);
        $decoded = json_decode($content, true);
        $row['item_count'] = is_array($decoded) && is_array($decoded['items'] ?? null) ? count($decoded['items']) : 0;

        return $row;
    }

    private function decode_list($value): array
    {
        $list = json_decode((string) $value, true);

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : array();
    }

    /** A library module of the firm (never a client customization) with its decoded draft, or null. */
    public function get_module(int $company_id, int $module_id)
    {
        $where = array(
            'id' => $module_id,
            'company_id' => $company_id
        );
        $sql = "SELECT m.*, t.type_name, v.version_number AS published_version_number, v.content_hash AS published_hash
                FROM training_modules m
                LEFT JOIN training_program_types t ON t.id = m.program_type_id and t.company_id = m.company_id
                LEFT JOIN training_module_versions v ON v.id = m.published_version_id and v.company_id = m.company_id
                WHERE m.id = :id and m.company_id = :company_id and m.deleted = 0 and m.client_program_id IS NULL";
        $rows = parent::select($sql, $where);

        if (count($rows) !== 1) {
            return null;
        }

        $row = $rows[0];
        $row['content'] = json_decode((string) $row['draft_content'], true);
        if (!is_array($row['content'])) {
            $row['content'] = array();
        }
        $row['topics'] = $this->decode_list($row['topics']);
        $row['standards'] = $this->decode_list($row['standards']);
        $row['type_name'] = (string) ($row['type_name'] ?? '');
        $row['published_version_number'] = $row['published_version_number'] === null ? 0 : (int) $row['published_version_number'];
        $row['has_unpublished_changes'] = $row['published_hash'] !== null && $row['published_hash'] !== hash('sha256', (string) $row['draft_content']);
        unset($row['published_hash']);

        return $row;
    }

    /** Any firm module row with this key (library, client copy or removed), or null. */
    public function find_by_key(int $company_id, string $key)
    {
        $where = array(
            'company_id' => $company_id,
            'module_key' => $key
        );
        $sql = "SELECT id, module_key, title, module_status, review_status, draft_content, published_version_id, client_program_id, deleted
                FROM training_modules
                WHERE company_id = :company_id and module_key = :module_key";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Library module keys of the firm. */
    public function library_keys(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT module_key FROM training_modules WHERE company_id = :company_id and deleted = 0 and client_program_id IS NULL";

        return array_column(parent::select($sql, $where), 'module_key');
    }

    /** Every published version of a module, newest first. */
    public function versions(int $company_id, int $module_id): array
    {
        $where = array(
            'module_id' => $module_id,
            'company_id' => $company_id
        );
        $sql = "SELECT v.id, v.version_number, v.title, v.change_note, v.date_published, v.published_by,
                       TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS published_by_name
                FROM training_module_versions v
                LEFT JOIN user_accounts u ON u.user_id = v.published_by
                WHERE v.module_id = :module_id and v.company_id = :company_id
                ORDER BY v.version_number DESC";

        return parent::select($sql, $where);
    }

    /** {{FIELD}} names the content uses with the firm's current values; empty ones are flagged. */
    public function merge_report(int $company_id, array $content): array
    {
        $values = $this->training->merge_values($company_id, 0);
        $out = array();

        foreach (TrainingImport::merge_field_names(json_encode($content)) as $name) {
            $known = array_key_exists($name, $values);
            $out[] = array(
                'field' => $name,
                'known' => $known,
                'value' => $known ? (string) $values[$name] : '',
                'empty' => !$known || trim((string) $values[$name]) === ''
            );
        }

        return $out;
    }

    /* ---------- Writing ---------- */

    /** Column values that mirror the MODULE object. */
    private function columns_from_content(array $content, int $program_type_id): array
    {
        $topics = is_array($content['topics'] ?? null) ? array_values($content['topics']) : array();
        $standards = is_array($content['standards'] ?? null) ? array_values($content['standards']) : array();
        $role = in_array($content['module_role'] ?? '', TrainingImport::MODULE_ROLES, true) ? $content['module_role'] : 'monthly';
        $level = in_array($content['level'] ?? '', TrainingImport::LEVELS, true) ? $content['level'] : 'Foundational';

        return array(
            'title' => mb_substr((string) ($content['title'] ?? ''), 0, 150),
            'program_type_id' => $program_type_id,
            'module_role' => $role,
            'module_level' => $level,
            'topics' => TrainingImport::encode($topics),
            'standards' => TrainingImport::encode($standards),
            'summary' => mb_substr((string) ($content['summary'] ?? ''), 0, 1000),
            'draft_content' => TrainingImport::encode($content)
        );
    }

    /** The firm's Program Type id for a name, created when missing (program types are data). */
    public function program_type_id_for(int $company_id, string $name, int $user_id, bool $create): int
    {
        $name = trim($name);

        if ($name === '') {
            return 0;
        }

        $type = $this->training->program_type_by_name($company_id, $name);

        if ($type !== null) {
            return (int) $type['id'];
        }

        if (!$create) {
            return 0;
        }

        $id = $this->training->save_program_type($company_id, 0, mb_substr($name, 0, 120), '', $user_id);
        $this->training->history($company_id, 0, 'program_type', $id, 'Program Type Added', array(
            'name' => $name,
            'source' => 'Import'
        ), $user_id);

        return $id;
    }

    public function program_type_name(int $company_id, int $type_id): string
    {
        foreach ($this->training->program_types($company_id) as $type) {
            if ((int) $type['id'] === $type_id) {
                return (string) $type['type_name'];
            }
        }

        return '';
    }

    /** A key made from the title that is not yet used in the firm. */
    public function unique_key(int $company_id, string $base): string
    {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $base), '-'));
        $base = preg_replace('/-+/', '-', $base);

        if (strlen($base) < 3) {
            $base = 'module-'.$base;
            $base = rtrim($base, '-');
        }

        $base = rtrim(substr($base, 0, 70), '-');
        $key = $base;
        $n = 2;

        while ($this->find_by_key($company_id, $key) !== null) {
            $key = $base.'-'.$n;
            $n++;
        }

        return $key;
    }

    private function insert_module(int $company_id, int $user_id, string $key, array $content, int $program_type_id, string $review_status, $copied_from): int
    {
        $now = TrainingModel::now();
        $data = array_merge($this->columns_from_content($content, $program_type_id), array(
            'company_id' => $company_id,
            'module_key' => $key,
            'module_status' => 'Draft',
            'review_status' => $review_status,
            'draft_version_number' => 1,
            'copied_from_module_id' => $copied_from,
            'created_by' => $user_id,
            'updated_by' => $user_id,
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        ));

        return (int) parent::insert('training_modules', $data);
    }

    private function update_module(int $company_id, int $module_id, array $data): void
    {
        $where = array(
            'id' => $module_id,
            'company_id' => $company_id
        );
        parent::update('training_modules', $data, 'id = :id and company_id = :company_id and client_program_id IS NULL', $where);
    }

    /** A new Draft module with the given metadata and no items yet. Returns the id. */
    public function create_module(int $company_id, int $user_id, string $title, int $program_type_id, string $module_role, string $level, string $summary): int
    {
        $key = $this->unique_key($company_id, $title);
        $content = array(
            'key' => $key,
            'title' => $title,
            'program_type' => $this->program_type_name($company_id, $program_type_id),
            'module_role' => $module_role,
            'topics' => array(),
            'level' => $level,
            'standards' => array(),
            'summary' => $summary,
            'goal' => '',
            'estimated_minutes' => 15,
            'review_status' => 'Needs Review',
            'items' => array()
        );
        $id = $this->insert_module($company_id, $user_id, $key, $content, $program_type_id, 'Needs Review', null);
        $this->training->history($company_id, 0, 'module', $id, 'Module Created', array(
            'key' => $key,
            'title' => $title
        ), $user_id);

        return $id;
    }

    /**
     * Replaces a module's draft with $content (a MODULE object). The key never
     * changes. A changed draft goes back to Needs Review. Returns true when
     * something changed.
     */
    public function save_draft(int $company_id, int $user_id, int $module_id, array $content): bool
    {
        $module = $this->get_module($company_id, $module_id);

        if ($module === null) {
            throw new RuntimeException('Module not found.');
        }

        $content['key'] = $module['module_key'];
        $type_id = $this->program_type_id_for($company_id, (string) ($content['program_type'] ?? ''), $user_id, false);

        if ($type_id === 0) {
            $type_id = (int) $module['program_type_id'];
            $content['program_type'] = $this->program_type_name($company_id, $type_id);
        }

        $content['review_status'] = 'Needs Review';
        $before = $module['content'];

        if (self::same_content($content, (string) $module['draft_content'])) {
            return false;
        }

        $data = array_merge($this->columns_from_content($content, $type_id), array(
            'review_status' => 'Needs Review',
            'updated_by' => $user_id,
            'date_updated' => TrainingModel::now()
        ));
        $this->update_module($company_id, $module_id, $data);
        $this->training->history($company_id, 0, 'module', $module_id, 'Draft Saved', array(
            'changed' => $this->changed_fields($before, $content)
        ), $user_id);

        return true;
    }

    private function changed_fields(array $before, array $after): array
    {
        $changed = array();

        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /** A Draft copy with a new key that records the module it came from. Returns the new id. */
    public function copy_module(int $company_id, int $user_id, int $module_id): int
    {
        $module = $this->get_module($company_id, $module_id);

        if ($module === null) {
            throw new RuntimeException('Module not found.');
        }

        $content = $module['content'];
        $key = $this->unique_key($company_id, $module['module_key'].'-copy');
        $content['key'] = $key;
        $content['title'] = mb_substr((string) ($content['title'] ?? $module['title']).' (Copy)', 0, 150);
        $content['review_status'] = 'Needs Review';
        $id = $this->insert_module($company_id, $user_id, $key, $content, (int) $module['program_type_id'], 'Needs Review', $module_id);
        $this->training->history($company_id, 0, 'module', $id, 'Module Copied', array(
            'from_module_id' => $module_id,
            'from_key' => $module['module_key']
        ), $user_id);

        return $id;
    }

    public function archive_module(int $company_id, int $user_id, int $module_id): void
    {
        $module = $this->get_module($company_id, $module_id);

        if ($module === null) {
            throw new RuntimeException('Module not found.');
        }

        if ($module['module_status'] === 'Archived') {
            return;
        }

        $this->update_module($company_id, $module_id, array(
            'module_status' => 'Archived',
            'updated_by' => $user_id,
            'date_updated' => TrainingModel::now()
        ));
        $this->training->history($company_id, 0, 'module', $module_id, 'Archived', array(
            'previous_status' => $module['module_status']
        ), $user_id);
    }

    /** Back to Published when a version exists, otherwise Draft. */
    public function unarchive_module(int $company_id, int $user_id, int $module_id): string
    {
        $module = $this->get_module($company_id, $module_id);

        if ($module === null) {
            throw new RuntimeException('Module not found.');
        }

        if ($module['module_status'] !== 'Archived') {
            return $module['module_status'];
        }

        $status = empty($module['published_version_id']) ? 'Draft' : 'Published';
        $this->update_module($company_id, $module_id, array(
            'module_status' => $status,
            'updated_by' => $user_id,
            'date_updated' => TrainingModel::now()
        ));
        $this->training->history($company_id, 0, 'module', $module_id, 'Unarchived', array(
            'status' => $status
        ), $user_id);

        return $status;
    }

    /**
     * Publishes the draft as an immutable version when it passes validation.
     * Returns array('errors' => [...], 'version_id' => int, 'version_number' => int, 'new_version' => bool).
     * Callers check library.publish first.
     */
    public function publish(int $company_id, int $user_id, int $module_id, string $note, bool $mark_reviewed): array
    {
        $module = $this->get_module($company_id, $module_id);

        if ($module === null) {
            return array(
                'errors' => array('Module not found.'),
                'version_id' => 0,
                'version_number' => 0,
                'new_version' => false
            );
        }

        if ($module['module_status'] === 'Archived') {
            return array(
                'errors' => array('Unarchive the module before publishing it.'),
                'version_id' => 0,
                'version_number' => 0,
                'new_version' => false
            );
        }

        $content = $module['content'];
        $errors = TrainingImport::validate_module($content);

        if (count($errors) > 0) {
            return array(
                'errors' => $errors,
                'version_id' => 0,
                'version_number' => 0,
                'new_version' => false
            );
        }

        if ($mark_reviewed && $module['review_status'] !== 'Reviewed') {
            $content['review_status'] = 'Reviewed';
            $this->update_module($company_id, $module_id, array(
                'review_status' => 'Reviewed',
                'draft_content' => TrainingImport::encode($content),
                'updated_by' => $user_id,
                'date_updated' => TrainingModel::now()
            ));
            $this->training->history($company_id, 0, 'module', $module_id, 'Marked Reviewed', '', $user_id);
        }

        $before = count($this->versions($company_id, $module_id));
        $version_id = $this->training->publish_module($company_id, $module_id, $user_id, $note);
        $version = $this->training->get_version($version_id, $company_id);
        $number = (int) ($version['version_number'] ?? 0);
        $this->update_module($company_id, $module_id, array(
            'draft_version_number' => $number + 1
        ));

        return array(
            'errors' => array(),
            'version_id' => $version_id,
            'version_number' => $number,
            'new_version' => count($this->versions($company_id, $module_id)) > $before
        );
    }

    /* ---------- Import ---------- */

    /**
     * Validates a parsed document and describes what importing it would do,
     * without writing anything.
     */
    public function preview_import(int $company_id, $doc): array
    {
        $checked = TrainingImport::validate_document($doc, $this->library_keys($company_id));
        $rows = array();
        $errors = $checked['errors'];
        $new_types = array();

        foreach ($checked['modules'] as $entry) {
            $m = $entry['module'];
            $key = (string) $entry['key'];
            $existing = TrainingImport::valid_key($key) ? $this->find_by_key($company_id, $key) : null;
            $action = 'New';
            $row_errors = $entry['errors'];

            if ($existing !== null) {
                if ((int) $existing['deleted'] === 1 || $existing['client_program_id'] !== null) {
                    $action = 'Blocked';
                    $message = 'The key "'.$key.'" is already used by a removed module or a client customization.';
                    $row_errors[] = $message;
                    $errors[] = 'Module '.$key.': '.$message;
                } elseif (is_array($m) && self::same_content($this->import_content($m), (string) $existing['draft_content'])) {
                    $action = 'Unchanged';
                } else {
                    $action = 'New Draft';
                }
            }

            $type = is_array($m) ? (string) ($m['program_type'] ?? '') : '';
            if ($type !== '' && $this->training->program_type_by_name($company_id, $type) === null && !in_array($type, $new_types, true)) {
                $new_types[] = $type;
            }

            $rows[] = array(
                'key' => $key,
                'title' => is_array($m) ? (string) ($m['title'] ?? '') : '',
                'program_type' => $type,
                'action' => $action,
                'existing_id' => $existing !== null ? (int) $existing['id'] : 0,
                'existing_status' => $existing !== null ? (string) $existing['module_status'] : '',
                'errors' => $row_errors
            );
        }

        $program = null;
        if ($checked['kind'] === 'program' && is_array($checked['program'])) {
            $p = $checked['program'];
            $template_key = (string) ($p['key'] ?? '');
            $exists = $template_key !== '' && $this->template_by_key($company_id, $template_key) !== null;
            $slots = 0;
            foreach ((is_array($p['months'] ?? null) ? $p['months'] : array()) as $month) {
                $slots += is_array($month['modules'] ?? null) ? count($month['modules']) : 0;
            }
            $type = (string) ($p['program_type'] ?? '');
            if ($type !== '' && $this->training->program_type_by_name($company_id, $type) === null && !in_array($type, $new_types, true)) {
                $new_types[] = $type;
            }
            $program = array(
                'key' => $template_key,
                'title' => (string) ($p['title'] ?? ''),
                'length_months' => (int) ($p['length_months'] ?? 0),
                'slot_count' => $slots + (empty($p['onboarding_module']) ? 0 : 1),
                'action' => $exists ? 'Exists' : 'New Template'
            );
        }

        $counts = array(
            'New' => 0,
            'New Draft' => 0,
            'Unchanged' => 0,
            'Blocked' => 0
        );
        foreach ($rows as $row) {
            $counts[$row['action']]++;
        }

        return array(
            'kind' => $checked['kind'],
            'errors' => $errors,
            'modules' => $rows,
            'counts' => $counts,
            'program' => $program,
            'new_program_types' => $new_types,
            'can_import' => count($errors) === 0
        );
    }

    /** The MODULE object as stored: review_status defaults to Needs Review. */
    /** An imported module always needs review, whatever the file says: a person reviews it in this firm. */
    private function import_content(array $m): array
    {
        $m['review_status'] = 'Needs Review';

        return $m;
    }

    /** Whether the stored draft holds the same content, apart from its review status. */
    private static function same_content(array $content, string $stored): bool
    {
        if (TrainingImport::encode($content) === $stored) {
            return true;
        }

        $draft = json_decode($stored, true);

        if (!is_array($draft)) {
            return false;
        }

        unset($draft['review_status'], $content['review_status']);

        return TrainingImport::encode($draft) === TrainingImport::encode($content);
    }

    /**
     * Writes a validated document: new keys become Draft modules, existing keys
     * get the file as their new draft (a Published module stays on its current
     * published version until someone publishes again). A program file also
     * creates a Template. Nothing is written when the file has any error.
     */
    public function import_document(int $company_id, int $user_id, $doc, string $source_name): array
    {
        $preview = $this->preview_import($company_id, $doc);
        $result = array(
            'errors' => $preview['errors'],
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'module_ids' => array(),
            'template_id' => 0,
            'template_note' => ''
        );

        if (!$preview['can_import']) {
            return $result;
        }

        $this->db->beginTransaction();

        try {
            foreach ($doc['modules'] ?? array() as $m) {
                $content = $this->import_content($m);
                $key = (string) $content['key'];
                $type_id = $this->program_type_id_for($company_id, (string) $content['program_type'], $user_id, true);
                $existing = $this->find_by_key($company_id, $key);

                if ($existing === null) {
                    $id = $this->insert_module($company_id, $user_id, $key, $content, $type_id, (string) $content['review_status'], null);
                    $this->training->history($company_id, 0, 'module', $id, 'Imported', array(
                        'key' => $key,
                        'source' => $source_name
                    ), $user_id);
                    $result['created']++;
                    $result['module_ids'][$key] = $id;
                    continue;
                }

                $id = (int) $existing['id'];
                $result['module_ids'][$key] = $id;

                if (self::same_content($content, (string) $existing['draft_content'])) {
                    $result['unchanged']++;
                    continue;
                }

                $before = json_decode((string) $existing['draft_content'], true);
                $data = array_merge($this->columns_from_content($content, $type_id), array(
                    'review_status' => (string) $content['review_status'],
                    'updated_by' => $user_id,
                    'date_updated' => TrainingModel::now()
                ));
                $this->update_module($company_id, $id, $data);
                $this->training->history($company_id, 0, 'module', $id, 'Import Replaced Draft', array(
                    'key' => $key,
                    'source' => $source_name,
                    'status' => $existing['module_status'],
                    'changed' => $this->changed_fields(is_array($before) ? $before : array(), $content)
                ), $user_id);
                $result['updated']++;
            }

            if ($preview['kind'] === 'program' && is_array($doc['program'] ?? null)) {
                list($template_id, $note) = $this->import_template($company_id, $user_id, $doc['program'], $source_name);
                $result['template_id'] = $template_id;
                $result['template_note'] = $note;
            }

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $result;
    }

    const STARTER_FILES = array(
        'training-core.json',
        'training-modules-g.json',
        'training-modules-h.json'
    );

    /**
     * Imports the bundled starter modules into the firm. Only keys the firm
     * does not have yet are added (as Draft, Needs Review), so running it again
     * changes nothing and never overwrites a module someone has edited.
     * Returns array('errors' => [...], 'created' => int, 'skipped' => int).
     */
    public function load_starter(int $company_id, int $user_id): array
    {
        $out = array(
            'errors' => array(),
            'created' => 0,
            'skipped' => 0
        );

        foreach (self::STARTER_FILES as $file) {
            list($doc, $error) = TrainingImport::parse((string) file_get_contents(dirname(__DIR__, 2).'/libs/data/'.$file));

            if ($doc === null) {
                $out['errors'][] = $file.': '.$error;
                continue;
            }

            $missing = array();
            foreach ($doc['modules'] ?? array() as $m) {
                if (is_array($m) && is_string($m['key'] ?? null) && $this->find_by_key($company_id, $m['key']) === null) {
                    $m['review_status'] = 'Needs Review';
                    $missing[] = $m;
                } else {
                    $out['skipped']++;
                }
            }

            if (count($missing) === 0) {
                continue;
            }

            $doc['modules'] = $missing;
            $result = $this->import_document($company_id, $user_id, $doc, 'Starter Content: '.$file);
            foreach ($result['errors'] as $message) {
                $out['errors'][] = $file.': '.$message;
            }
            $out['created'] += $result['created'];
        }

        return $out;
    }

    public function template_by_key(int $company_id, string $key)
    {
        $where = array(
            'company_id' => $company_id,
            'template_key' => $key
        );
        $sql = "SELECT id, title, deleted FROM training_programs WHERE company_id = :company_id and template_key = :template_key";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * Creates a Template with its month slots. A template that already exists
     * with this key is left as it is (programs may have been built from it).
     */
    private function import_template(int $company_id, int $user_id, array $p, string $source_name): array
    {
        $key = (string) $p['key'];
        $existing = $this->template_by_key($company_id, $key);

        if ($existing !== null) {
            return array((int) $existing['id'], 'A template with this key already exists, so it was left unchanged.');
        }

        $now = TrainingModel::now();
        $type_id = $this->program_type_id_for($company_id, (string) $p['program_type'], $user_id, true);
        $onboarding = $p['onboarding_module'] ?? null;
        $template_id = (int) parent::insert('training_programs', array(
            'company_id' => $company_id,
            'client_id' => 0,
            'program_kind' => 'Template',
            'template_key' => $key,
            'title' => mb_substr((string) $p['title'], 0, 200),
            'program_type_id' => $type_id,
            'length_months' => (int) $p['length_months'],
            'program_status' => 'Draft',
            'onboarding_enabled' => $onboarding === null ? 0 : 1,
            'created_by' => $user_id,
            'updated_by' => $user_id,
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        ));

        $plan = array();
        if (is_string($onboarding)) {
            $plan[] = array(0, array($onboarding));
        }
        foreach ($p['months'] as $month) {
            $plan[] = array((int) $month['month'], $month['modules']);
        }

        foreach ($plan as $entry) {
            foreach (array_values($entry[1]) as $order => $module_key) {
                $module = $this->find_by_key($company_id, (string) $module_key);
                parent::insert('training_program_slots', array(
                    'company_id' => $company_id,
                    'program_id' => $template_id,
                    'month_number' => $entry[0],
                    'slot_order' => $order,
                    'slot_kind' => 'Module',
                    'module_id' => $module !== null ? (int) $module['id'] : null,
                    'is_required' => 1,
                    'slot_title' => $module !== null ? mb_substr((string) $module['title'], 0, 200) : '',
                    'date_created' => $now,
                    'date_updated' => $now,
                    'deleted' => 0
                ));
            }
        }

        $skipped = array();
        foreach ((is_array($p['settings'] ?? null) ? $p['settings'] : array()) as $setting => $value) {
            $checked = TrainingSettings::validate((string) $setting, $value);
            if ($checked[0]) {
                $this->training->write_setting($company_id, 'Template', $template_id, (string) $setting, $checked[1], $user_id);
            } else {
                $skipped[] = (string) $setting;
            }
        }

        $this->training->history($company_id, 0, 'program', $template_id, 'Template Imported', array(
            'key' => $key,
            'source' => $source_name,
            'skipped_settings' => $skipped
        ), $user_id);

        return array($template_id, count($skipped) > 0 ? 'These settings were not valid and were skipped: '.implode(', ', $skipped).'.' : '');
    }

    /* ---------- Stashed previews ---------- */

    private function stash_dir(): string
    {
        $dir = sys_get_temp_dir().'/ciso-training-import';

        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir;
    }

    /** Keeps a previewed document for the confirm step. Returns its token. */
    public function stash(int $company_id, int $user_id, $doc, string $source_name): string
    {
        $dir = $this->stash_dir();

        foreach (glob($dir.'/*.json') ?: array() as $old) {
            if (filemtime($old) < time() - self::STASH_TTL) {
                @unlink($old);
            }
        }

        $token = bin2hex(random_bytes(16));
        file_put_contents($dir.'/'.$company_id.'-'.$user_id.'-'.$token.'.json', json_encode(array(
            'source' => $source_name,
            'doc' => $doc
        )));

        return $token;
    }

    /** The stashed document for this firm and user, or null. */
    public function unstash(int $company_id, int $user_id, string $token, bool $remove)
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }

        $file = $this->stash_dir().'/'.$company_id.'-'.$user_id.'-'.$token.'.json';

        if (!is_file($file) || filemtime($file) < time() - self::STASH_TTL) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);

        if ($remove) {
            @unlink($file);
        }

        return is_array($data) ? $data : null;
    }

    /* ---------- Export ---------- */

    /** A FORMAT.md document holding the given library modules' drafts, in the order given. */
    public function export_modules(int $company_id, array $module_ids): array
    {
        $modules = array();

        foreach ($module_ids as $id) {
            $module = $this->get_module($company_id, (int) $id);
            if ($module !== null && count($module['content']) > 0) {
                $modules[] = $this->export_content($module);
            }
        }

        return array(
            'format' => TrainingImport::FORMAT,
            'format_version' => TrainingImport::FORMAT_VERSION,
            'kind' => 'modules',
            'modules' => $modules
        );
    }

    private function export_content(array $module): array
    {
        $content = $module['content'];
        $content['key'] = $module['module_key'];
        $content['review_status'] = $module['review_status'];

        return $content;
    }

    /** A program or template with its slots and the modules it uses, or null. */
    public function export_program(int $company_id, int $program_id)
    {
        $program = $this->training->get_program($program_id, $company_id);

        if ($program === null) {
            return null;
        }

        $where = array(
            'program_id' => $program_id,
            'company_id' => $company_id
        );
        $sql = "SELECT s.month_number, s.slot_order, s.module_id, m.module_key, m.client_program_id, m.copied_from_module_id
                FROM training_program_slots s
                JOIN training_modules m ON m.id = s.module_id and m.company_id = s.company_id
                WHERE s.program_id = :program_id and s.company_id = :company_id and s.deleted = 0 and s.slot_kind = 'Module'
                ORDER BY s.month_number, s.slot_order, s.id";
        $slots = parent::select($sql, $where);
        $ids = array();
        $months = array();
        $onboarding = null;

        foreach ($slots as $slot) {
            $module_id = (int) $slot['module_id'];
            if ($slot['client_program_id'] !== null && !empty($slot['copied_from_module_id'])) {
                $module_id = (int) $slot['copied_from_module_id'];
            }
            $module = $this->get_module($company_id, $module_id);
            if ($module === null) {
                continue;
            }
            if (!in_array($module_id, $ids, true)) {
                $ids[] = $module_id;
            }
            $month = (int) $slot['month_number'];
            if ($month === 0) {
                if ($onboarding === null) {
                    $onboarding = $module['module_key'];
                }
                continue;
            }
            if (!isset($months[$month])) {
                $months[$month] = array();
            }
            if (!in_array($module['module_key'], $months[$month], true)) {
                $months[$month][] = $module['module_key'];
            }
        }

        ksort($months);
        $month_list = array();
        foreach ($months as $month => $keys) {
            $month_list[] = array(
                'month' => $month,
                'modules' => $keys
            );
        }

        $scope = $program['program_kind'] === 'Template' ? 'Template' : 'Program';
        $key = (string) ($program['template_key'] ?? '');
        if (!TrainingImport::valid_key($key)) {
            $key = trim(preg_replace('/-+/', '-', preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $program['title']))), '-');
            $key = substr($key, 0, 70);
            if (strlen($key) < 3) {
                $key = 'program-'.$program_id;
            }
        }

        $doc = $this->export_modules($company_id, $ids);
        $doc['kind'] = 'program';
        $doc['program'] = array(
            'key' => $key,
            'title' => (string) $program['title'],
            'program_type' => (string) ($program['type_name'] ?? ''),
            'length_months' => (int) $program['length_months'],
            'onboarding_module' => $onboarding,
            'months' => $month_list,
            'settings' => (object) $this->training->settings_at($company_id, $scope, $program_id)
        );

        return $doc;
    }
}
