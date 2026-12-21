<?php
/**
 * Programs and templates: the month-by-month builder, copies between programs
 * and templates, client customizations, gaps, fill suggestions, length
 * changes, readiness and launch. Every query is scoped by the firm id. A month
 * that already has assignments is locked: nothing in it may change, and the
 * program may not be shortened below it.
 */
class TrainingProgramsModel extends Model
{
    const STATUSES = array(
        'Draft',
        'Scheduled',
        'Active',
        'Paused',
        'Completed',
        'Archived'
    );

    const MAX_LENGTH = 600;

    const SLOT_KINDS = array(
        'Module',
        'Assessment',
        'Certificate'
    );

    /** Topics every year of the sample templates must cover. */
    const CORE_TOPICS = array(
        'phishing',
        'social engineering',
        'acceptable use',
        'insider threat',
        'incident reporting'
    );

    private $training = null;

    public function __construct()
    {
        parent::__construct();
        $this->training = new TrainingModel();
    }

    public function training(): TrainingModel
    {
        return $this->training;
    }

    /** Topics and standards are stored as JSON arrays; older rows may hold a comma list. */
    public static function list_field($value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('strval', $value), 'strlen'));
        }

        $value = trim((string) $value);

        if ($value === '') {
            return array();
        }

        $decoded = json_decode($value, true);

        if (is_array($decoded)) {
            return array_values(array_filter(array_map(function ($v) {
                return trim((string) $v);
            }, $decoded), 'strlen'));
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
    }

    public function today(int $company_id): string
    {
        $zone = new DateTimeZone($this->training->firm_timezone($company_id));

        return (new DateTime('now', $zone))->format('Y-m-d');
    }

    public static function valid_date(string $date): bool
    {
        $d = DateTime::createFromFormat('Y-m-d', $date);

        return $d !== false && $d->format('Y-m-d') === $date;
    }

    /** Whether the program's slots may change at all (assigned months are checked separately). */
    public static function is_editable(array $program): bool
    {
        return !in_array($program['program_status'], array('Completed', 'Archived'), true);
    }

    public static function is_launched(array $program): bool
    {
        return $program['program_kind'] === 'Program' && $program['program_status'] !== 'Draft';
    }

    /* ---------- Lists ---------- */

    public function list_programs(int $company_id, string $kind): array
    {
        $where = array(
            'company_id' => $company_id,
            'kind' => $kind
        );
        $sql = "SELECT p.id, p.title, p.client_id, p.program_kind, p.program_status, p.start_date, p.length_months,
                       p.onboarding_enabled, p.template_key, p.launched_at, t.type_name,
                       CASE WHEN p.client_id = 0 THEN 'Own Team' ELSE c.company_name END AS client_name,
                       (SELECT COUNT(*) FROM training_program_slots s WHERE s.program_id = p.id and s.company_id = p.company_id and s.deleted = 0) AS slot_count,
                       (SELECT COUNT(*) FROM training_enrollments e WHERE e.program_id = p.id and e.company_id = p.company_id and e.enrollment_status = 'Active') AS enrolled_count
                FROM training_programs p
                LEFT JOIN training_program_types t ON t.id = p.program_type_id and t.company_id = p.company_id
                LEFT JOIN companies c ON c.id = p.client_id and c.parent_company_id = p.company_id
                WHERE p.company_id = :company_id and p.program_kind = :kind and p.deleted = 0
                ORDER BY p.date_created DESC, p.id DESC";

        return parent::select($sql, $where);
    }

    public function client_programs(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT p.id, p.title, p.program_status, p.start_date, p.length_months,
                       (SELECT COUNT(*) FROM training_enrollments e WHERE e.program_id = p.id and e.company_id = p.company_id and e.enrollment_status = 'Active') AS enrolled_count
                FROM training_programs p
                WHERE p.company_id = :company_id and p.client_id = :client_id and p.program_kind = 'Program' and p.deleted = 0
                ORDER BY FIELD(p.program_status, 'Active', 'Scheduled', 'Paused', 'Draft', 'Completed', 'Archived'), p.id DESC";

        return parent::select($sql, $where);
    }

    /** Clients a new program may be for: own team plus every client with training turned on. */
    public function program_clients(int $company_id, bool $only_enabled): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT c.id, c.company_name,
                       COALESCE((SELECT s.setting_value FROM training_settings s
                                 WHERE s.company_id = c.parent_company_id and s.setting_scope = 'Client' and s.scope_id = c.id and s.setting_key = 'training_enabled'), '0') AS enabled_value
                FROM companies c
                WHERE c.parent_company_id = :company_id and c.deleted = 0
                ORDER BY c.company_name";
        $out = array(
            array(
                'id' => 0,
                'company_name' => 'Own Team',
                'training_enabled' => 1
            )
        );

        foreach (parent::select($sql, $where) as $row) {
            $on = !empty(TrainingSettings::decode($row['enabled_value'])) ? 1 : 0;
            if ($only_enabled && $on === 0) {
                continue;
            }
            $out[] = array(
                'id' => (int) $row['id'],
                'company_name' => $row['company_name'],
                'training_enabled' => $on
            );
        }

        return $out;
    }

    public function enrolled_count(int $company_id, int $program_id): int
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT COUNT(*) AS n FROM training_enrollments
                WHERE company_id = :company_id and program_id = :program_id and enrollment_status = 'Active'";

        return (int) parent::select($sql, $where)[0]['n'];
    }

    /* ---------- Slots and modules ---------- */

    public function get_slots(int $company_id, int $program_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT s.id, s.program_id, s.month_number, s.slot_order, s.slot_kind, s.module_id, s.track_id, s.is_required, s.slot_title,
                       m.title AS module_title, m.module_key, m.module_role, m.module_level, m.module_status, m.published_version_id,
                       m.topics, m.standards, m.client_program_id, m.copied_from_module_id, m.program_type_id AS module_type_id,
                       COALESCE(m.copied_from_module_id, m.id) AS origin_id, tr.track_name
                FROM training_program_slots s
                LEFT JOIN training_modules m ON m.id = s.module_id and m.company_id = s.company_id
                LEFT JOIN training_tracks tr ON tr.id = s.track_id and tr.company_id = s.company_id and tr.deleted = 0
                WHERE s.company_id = :company_id and s.program_id = :program_id and s.deleted = 0
                ORDER BY s.month_number, s.slot_order, s.id";
        $rows = parent::select($sql, $where);

        foreach ($rows as $i => $row) {
            $rows[$i]['topics'] = self::list_field($row['topics']);
            $rows[$i]['standards'] = self::list_field($row['standards']);
        }

        return $rows;
    }

    public function get_slot(int $company_id, int $slot_id)
    {
        $where = array(
            'id' => $slot_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_program_slots WHERE id = :id and company_id = :company_id and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Library modules (not client copies), optionally filtered. */
    public function library_modules(int $company_id, array $filters = array()): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT m.id, m.module_key, m.title, m.module_role, m.module_level, m.module_status, m.published_version_id,
                       m.topics, m.standards, m.summary, m.program_type_id, t.type_name
                FROM training_modules m
                LEFT JOIN training_program_types t ON t.id = m.program_type_id and t.company_id = m.company_id
                WHERE m.company_id = :company_id and m.deleted = 0 and m.client_program_id IS NULL and m.module_status <> 'Archived'
                ORDER BY m.title";
        $out = array();
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        foreach (parent::select($sql, $where) as $row) {
            $row['topics'] = self::list_field($row['topics']);
            $row['standards'] = self::list_field($row['standards']);

            if (!empty($filters['type_id']) && (int) $row['program_type_id'] !== (int) $filters['type_id']) {
                continue;
            }
            if (!empty($filters['topic']) && !in_array($filters['topic'], $row['topics'], true)) {
                continue;
            }
            if (!empty($filters['standard']) && !in_array($filters['standard'], $row['standards'], true)) {
                continue;
            }
            if (!empty($filters['level']) && $row['module_level'] !== $filters['level']) {
                continue;
            }
            if (!empty($filters['published_only']) && $row['module_status'] !== 'Published') {
                continue;
            }
            if ($search !== '' && strpos(strtolower($row['title'].' '.$row['summary'].' '.$row['module_key'].' '.implode(' ', $row['topics'])), $search) === false) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /** A library module or a copy owned by this program. Copies owned by other programs are refused. */
    public function usable_module(int $company_id, int $module_id, int $program_id)
    {
        $module = $this->training->get_module($module_id, $company_id);

        if ($module === null || $module['module_status'] === 'Archived') {
            return null;
        }

        if ($module['client_program_id'] !== null && (int) $module['client_program_id'] !== $program_id) {
            return null;
        }

        return $module;
    }

    /** Month numbers that already have assignments for this program. */
    public function assigned_months(int $company_id, int $program_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT DISTINCT month_number FROM training_assignments
                WHERE company_id = :company_id and program_id = :program_id
                ORDER BY month_number";

        return array_map('intval', array_column(parent::select($sql, $where), 'month_number'));
    }

    public function month_locked(int $company_id, int $program_id, int $month): bool
    {
        return in_array($month, $this->assigned_months($company_id, $program_id), true);
    }

    /** Returns an error message, or '' when the month may change. */
    public function month_problem(int $company_id, array $program, int $month): string
    {
        if (!self::is_editable($program)) {
            return 'This program is '.strtolower($program['program_status']).' and can no longer change.';
        }

        if ($month < 0 || $month > (int) $program['length_months']) {
            return 'Choose a month within the program.';
        }

        if ($month === 0 && (int) $program['onboarding_enabled'] !== 1) {
            return 'Onboarding is turned off for this program.';
        }

        if ($this->month_locked($company_id, (int) $program['id'], $month)) {
            return ($month === 0 ? 'Onboarding' : 'Month '.$month).' has already been assigned and is locked.';
        }

        return '';
    }

    /** Returns an error message, or '' when this module may go in a slot of this kind in this program. */
    public function module_problem(array $program, array $module, string $kind): string
    {
        if ($kind === 'Assessment' && $module['module_role'] !== 'assessment') {
            return 'Choose an assessment module for an assessment slot.';
        }

        if ($kind === 'Module' && $module['module_role'] === 'assessment') {
            return 'Assessment modules go in an assessment slot.';
        }

        if (self::is_launched($program) && $module['module_status'] !== 'Published') {
            return 'Only published modules can be added to a launched program.';
        }

        return '';
    }

    private function next_order(int $company_id, int $program_id, int $month): int
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id,
            'month_number' => $month
        );
        $sql = "SELECT COALESCE(MAX(slot_order), 0) AS n FROM training_program_slots
                WHERE company_id = :company_id and program_id = :program_id and month_number = :month_number and deleted = 0";

        return (int) parent::select($sql, $where)[0]['n'] + 1;
    }

    public function add_slot(int $company_id, int $program_id, int $month, string $kind, $module_id, $track_id, int $required, string $title = ''): int
    {
        $now = TrainingModel::now();
        $data = array(
            'company_id' => $company_id,
            'program_id' => $program_id,
            'month_number' => $month,
            'slot_order' => $this->next_order($company_id, $program_id, $month),
            'slot_kind' => $kind,
            'module_id' => $module_id === null ? null : (int) $module_id,
            'track_id' => $track_id === null ? null : (int) $track_id,
            'is_required' => $required ? 1 : 0,
            'slot_title' => mb_substr($title, 0, 200),
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        );

        return (int) parent::insert('training_program_slots', $data);
    }

    public function update_slot(int $company_id, int $slot_id, array $changes): void
    {
        $data = array();

        foreach (array('module_id', 'track_id', 'is_required', 'month_number', 'slot_order', 'slot_title', 'deleted') as $key) {
            if (array_key_exists($key, $changes)) {
                $data[$key] = $changes[$key];
            }
        }

        $data['date_updated'] = TrainingModel::now();
        $where = array(
            'slot_id' => $slot_id,
            'slot_company' => $company_id
        );
        parent::update('training_program_slots', $data, 'id = :slot_id and company_id = :slot_company', $where);
    }

    /** Puts slots in a month in the given order (slots may come from other months). */
    public function order_month(int $company_id, int $month, array $slot_ids): void
    {
        $order = 1;

        foreach ($slot_ids as $slot_id) {
            $this->update_slot($company_id, (int) $slot_id, array(
                'month_number' => $month,
                'slot_order' => $order
            ));
            $order++;
        }
    }

    public function get_track(int $company_id, int $program_id, int $track_id)
    {
        $where = array(
            'id' => $track_id,
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT * FROM training_tracks WHERE id = :id and company_id = :company_id and program_id = :program_id and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function tracks(int $company_id, int $program_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT id, track_name, match_departments, match_job_titles
                FROM training_tracks WHERE company_id = :company_id and program_id = :program_id and deleted = 0
                ORDER BY track_name";

        return parent::select($sql, $where);
    }

    public static function clean_list(string $text): string
    {
        $parts = array();

        foreach (preg_split('/[,\n]/', $text) as $part) {
            $part = trim($part);
            if ($part !== '' && !in_array(strtolower($part), array_map('strtolower', $parts), true)) {
                $parts[] = mb_substr($part, 0, 120);
            }
        }

        return mb_substr(implode(', ', $parts), 0, 1000);
    }

    public function save_track(int $company_id, int $program_id, int $track_id, string $name, string $departments, string $titles): int
    {
        $data = array(
            'track_name' => mb_substr($name, 0, 120),
            'match_departments' => self::clean_list($departments),
            'match_job_titles' => self::clean_list($titles)
        );

        if ($track_id > 0) {
            $where = array(
                'track_id' => $track_id,
                'track_company' => $company_id,
                'track_program' => $program_id
            );
            parent::update('training_tracks', $data, 'id = :track_id and company_id = :track_company and program_id = :track_program and deleted = 0', $where);

            return $track_id;
        }

        $data['company_id'] = $company_id;
        $data['program_id'] = $program_id;
        $data['date_created'] = TrainingModel::now();
        $data['deleted'] = 0;

        return (int) parent::insert('training_tracks', $data);
    }

    /** Removes a track; its slots go back to everyone. */
    public function remove_track(int $company_id, int $program_id, int $track_id): void
    {
        $where = array(
            'track_id' => $track_id,
            'track_company' => $company_id,
            'track_program' => $program_id
        );
        parent::update('training_tracks', array(
            'deleted' => 1
        ), 'id = :track_id and company_id = :track_company and program_id = :track_program', $where);
        parent::update('training_program_slots', array(
            'track_id' => null,
            'date_updated' => TrainingModel::now()
        ), 'track_id = :track_id and company_id = :track_company and program_id = :track_program', $where);
    }

    /* ---------- Creating and copying ---------- */

    public function create_program(int $company_id, int $user_id, array $fields): int
    {
        $now = TrainingModel::now();
        $data = array(
            'company_id' => $company_id,
            'client_id' => (int) ($fields['client_id'] ?? 0),
            'program_kind' => $fields['program_kind'] ?? 'Program',
            'template_key' => $fields['template_key'] ?? null,
            'title' => mb_substr((string) $fields['title'], 0, 200),
            'program_type_id' => (int) ($fields['program_type_id'] ?? 0),
            'start_date' => $fields['start_date'] ?? null,
            'length_months' => (int) $fields['length_months'],
            'program_status' => 'Draft',
            'onboarding_enabled' => isset($fields['onboarding_enabled']) ? (int) $fields['onboarding_enabled'] : 1,
            'source_program_id' => $fields['source_program_id'] ?? null,
            'renewal_state' => 'None',
            'renewal_note' => '',
            'created_by' => $user_id,
            'updated_by' => $user_id,
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        );

        return (int) parent::insert('training_programs', $data);
    }

    public function update_program(int $company_id, int $program_id, array $changes, int $user_id): void
    {
        $changes['updated_by'] = $user_id;
        $changes['date_updated'] = TrainingModel::now();
        $where = array(
            'program_ref' => $program_id,
            'program_company' => $company_id
        );
        parent::update('training_programs', $changes, 'id = :program_ref and company_id = :program_company and deleted = 0', $where);
    }

    private function key_exists(int $company_id, string $key): bool
    {
        $where = array(
            'company_id' => $company_id,
            'module_key' => $key
        );
        $sql = "SELECT id FROM training_modules WHERE company_id = :company_id and module_key = :module_key";

        return count(parent::select($sql, $where)) > 0;
    }

    public function unique_key(int $company_id, string $base): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($base)), '-');
        $base = substr($base === '' ? 'module' : $base, 0, 70);

        if (strlen($base) < 3) {
            $base = str_pad($base, 3, 'x');
        }

        $key = $base;
        $n = 2;

        while ($this->key_exists($company_id, $key)) {
            $key = substr($base, 0, 70).'-'.$n;
            $n++;
        }

        return $key;
    }

    /**
     * Copies a module into a new row owned by one program or template. The copy
     * keeps the content; when the source was published, the copy is published
     * with the same content so the program stays ready. The source row is never changed.
     */
    public function copy_module(int $company_id, int $module_id, int $owner_program_id, int $user_id): int
    {
        $module = $this->training->get_module($module_id, $company_id);

        if ($module === null) {
            throw new RuntimeException('Module not found.');
        }

        $origin = $module['copied_from_module_id'] !== null ? (int) $module['copied_from_module_id'] : (int) $module['id'];
        $origin_row = $this->training->get_module($origin, $company_id);
        $root_key = $origin_row !== null ? $origin_row['module_key'] : $module['module_key'];
        $content = (string) $module['draft_content'];
        $published = false;

        if ($module['module_status'] === 'Published' && !empty($module['published_version_id'])) {
            $version = $this->training->get_version((int) $module['published_version_id'], $company_id);
            if ($version !== null) {
                $content = (string) $version['content'];
                $published = true;
            }
        }

        $key = $this->unique_key($company_id, substr($root_key, 0, 56).'-p'.$owner_program_id);
        $decoded = json_decode($content, true);

        if (is_array($decoded)) {
            $decoded['key'] = $key;
            $content = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $now = TrainingModel::now();
        $data = array(
            'company_id' => $company_id,
            'module_key' => $key,
            'program_type_id' => (int) $module['program_type_id'],
            'title' => $module['title'],
            'module_role' => $module['module_role'],
            'module_level' => $module['module_level'],
            'topics' => $module['topics'],
            'standards' => $module['standards'],
            'summary' => $module['summary'],
            'module_status' => 'Draft',
            'review_status' => $module['review_status'],
            'draft_content' => $content,
            'draft_version_number' => 1,
            'published_version_id' => null,
            'client_program_id' => $owner_program_id,
            'copied_from_module_id' => $origin,
            'created_by' => $user_id,
            'updated_by' => $user_id,
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        );
        $copy_id = (int) parent::insert('training_modules', $data);
        $this->training->history($company_id, 0, 'module', $copy_id, 'Customized Copy Created', array(
            'copied_from_module_id' => $origin,
            'source_module_id' => (int) $module['id'],
            'program_id' => $owner_program_id
        ), $user_id);

        if ($published) {
            $this->training->publish_module($company_id, $copy_id, $user_id, 'Copied from '.$module['module_key']);
        }

        return $copy_id;
    }

    /**
     * Copies tracks, slots and setting overrides from one program or template
     * into another. Modules owned by the source become new copies owned by the target.
     */
    public function copy_structure(int $company_id, array $source, array $target, int $user_id): void
    {
        $source_id = (int) $source['id'];
        $target_id = (int) $target['id'];
        $track_map = array();

        foreach ($this->tracks($company_id, $source_id) as $track) {
            $track_map[(int) $track['id']] = $this->save_track($company_id, $target_id, 0, $track['track_name'], $track['match_departments'], $track['match_job_titles']);
        }

        $copies = array();

        foreach ($this->get_slots($company_id, $source_id) as $slot) {
            $month = (int) $slot['month_number'];
            if ($month > (int) $target['length_months']) {
                continue;
            }
            $module_id = $slot['module_id'] === null ? null : (int) $slot['module_id'];
            if ($module_id !== null && $slot['client_program_id'] !== null && (int) $slot['client_program_id'] === $source_id) {
                if (!isset($copies[$module_id])) {
                    $copies[$module_id] = $this->copy_module($company_id, $module_id, $target_id, $user_id);
                }
                $module_id = $copies[$module_id];
            }
            $track_id = $slot['track_id'] !== null && isset($track_map[(int) $slot['track_id']]) ? $track_map[(int) $slot['track_id']] : null;
            $this->add_slot($company_id, $target_id, $month, $slot['slot_kind'], $module_id, $track_id, (int) $slot['is_required'], (string) $slot['slot_title']);
        }

        $scope = $target['program_kind'] === 'Template' ? 'Template' : 'Program';
        $values = array();

        foreach ($this->training->resolve_settings($company_id, $source_id) as $key => $entry) {
            if ($entry['level'] !== 'Firm') {
                $values[$key] = $entry['value'];
            }
        }

        if ($scope === 'Program' && $source['program_kind'] === 'Template' && (int) ($target['source_program_id'] ?? 0) === $source_id) {
            $values = $this->training->settings_at($company_id, 'Program', $source_id);
        }

        foreach ($values as $key => $value) {
            $this->training->write_setting($company_id, $scope, $target_id, $key, $value, $user_id);
        }
    }

    /** A minimal valid MODULE for a module written in place in a program. */
    public static function starter_content(string $key, string $title, string $type_name, string $role, string $topic): array
    {
        $items = array(
            array(
                'type' => 'lesson',
                'title' => 'Introduction',
                'required' => true,
                'body' => 'Write the lesson for '.$title.' here.'
            )
        );

        if ($role === 'assessment') {
            $items[] = array(
                'type' => 'quiz',
                'title' => 'Knowledge Check',
                'required' => true,
                'questions' => array(
                    array(
                        'prompt' => 'Replace this question before publishing.',
                        'choices' => array(
                            array(
                                'text' => 'Correct answer',
                                'correct' => true
                            ),
                            array(
                                'text' => 'Wrong answer',
                                'correct' => false
                            ),
                            array(
                                'text' => 'Another wrong answer',
                                'correct' => false
                            )
                        ),
                        'explanation' => 'Explain the right answer.',
                        'lesson' => 1
                    )
                )
            );
        }

        return array(
            'key' => $key,
            'title' => $title,
            'program_type' => $type_name,
            'module_role' => $role,
            'topics' => array($topic),
            'level' => 'Foundational',
            'standards' => array(),
            'summary' => $title.'.',
            'goal' => 'Complete '.$title.'.',
            'estimated_minutes' => 10,
            'review_status' => 'Needs Review',
            'items' => $items
        );
    }

    /** Structural check used when the library's validator is not available. Returns errors. */
    public static function basic_module_check(array $m): array
    {
        $errors = array();

        if (!isset($m['key']) || !preg_match('/^[a-z0-9-]{3,80}$/', (string) $m['key'])) {
            $errors[] = 'Key must be 3 to 80 lowercase letters, digits or hyphens.';
        }
        if (trim((string) ($m['title'] ?? '')) === '' || mb_strlen((string) $m['title']) > 150) {
            $errors[] = 'Title is required, up to 150 characters.';
        }
        if (!in_array($m['module_role'] ?? '', array('monthly', 'onboarding', 'assessment', 'track'), true)) {
            $errors[] = 'Unknown module role.';
        }
        if (!is_array($m['topics'] ?? null) || count($m['topics']) < 1 || count($m['topics']) > 8) {
            $errors[] = 'One to eight topics are required.';
        }
        if (!is_array($m['items'] ?? null) || count($m['items']) < 1 || count($m['items']) > 40) {
            $errors[] = 'One to forty items are required.';
        }

        return $errors;
    }

    public function write_module(int $company_id, array $program, string $title, string $role, string $topic, int $user_id): int
    {
        $type_name = '';

        foreach ($this->training->program_types($company_id) as $type) {
            if ((int) $type['id'] === (int) $program['program_type_id']) {
                $type_name = $type['type_name'];
            }
        }

        if ($type_name === '') {
            throw new RuntimeException('Choose a program type for this program in Program Details first.');
        }

        $key = $this->unique_key($company_id, 'program-'.$program['id'].'-'.$title);
        $content = self::starter_content($key, $title, $type_name, $role, $topic);
        $errors = class_exists('TrainingImport') && method_exists('TrainingImport', 'validate_module')
            ? (array) TrainingImport::validate_module($content)
            : self::basic_module_check($content);

        if (count($errors) > 0) {
            throw new RuntimeException('The new module is not valid: '.implode(' ', array_map(function ($e) {
                return is_array($e) ? implode(' ', $e) : (string) $e;
            }, $errors)));
        }

        $now = TrainingModel::now();
        $data = array(
            'company_id' => $company_id,
            'module_key' => $key,
            'program_type_id' => (int) $program['program_type_id'],
            'title' => $title,
            'module_role' => $role,
            'module_level' => 'Foundational',
            'topics' => json_encode($content['topics']),
            'standards' => json_encode(array()),
            'summary' => $content['summary'],
            'module_status' => 'Draft',
            'review_status' => 'Needs Review',
            'draft_content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'draft_version_number' => 1,
            'published_version_id' => null,
            'client_program_id' => (int) $program['id'],
            'copied_from_module_id' => null,
            'created_by' => $user_id,
            'updated_by' => $user_id,
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        );
        $module_id = (int) parent::insert('training_modules', $data);
        $this->training->history($company_id, (int) $program['client_id'], 'module', $module_id, 'Module Written in Program', array(
            'program_id' => (int) $program['id'],
            'title' => $title
        ), $user_id);

        return $module_id;
    }

    /* ---------- Gaps and suggestions ---------- */

    /** Month numbers the program shows: 0 when onboarding is on, then 1..length. */
    public static function months(array $program): array
    {
        $months = (int) $program['onboarding_enabled'] === 1 ? array(0) : array();

        for ($m = 1; $m <= (int) $program['length_months']; $m++) {
            $months[] = $m;
        }

        return $months;
    }

    public function gaps(int $company_id, array $program, ?array $slots = null): array
    {
        if ($slots === null) {
            $slots = $this->get_slots($company_id, (int) $program['id']);
        }

        $filled = array();
        $origins = array();
        $topics = array();
        $standards = array();

        foreach ($slots as $slot) {
            $filled[(int) $slot['month_number']] = true;
            if ($slot['module_id'] === null) {
                continue;
            }
            $origin = (int) $slot['origin_id'];
            $origins[$origin][] = array(
                'month' => (int) $slot['month_number'],
                'title' => $slot['module_title']
            );
            foreach ($slot['topics'] as $t) {
                $topics[$t] = true;
            }
            foreach ($slot['standards'] as $s) {
                $standards[$s] = true;
            }
        }

        $empty = array();

        for ($m = 1; $m <= (int) $program['length_months']; $m++) {
            if (!isset($filled[$m])) {
                $empty[] = $m;
            }
        }

        $repeated = array();

        foreach ($origins as $origin => $uses) {
            if (count($uses) > 1) {
                $repeated[] = array(
                    'module_id' => $origin,
                    'title' => $uses[0]['title'],
                    'months' => array_column($uses, 'month')
                );
            }
        }

        $wanted_topics = array();
        $filters = (int) $program['program_type_id'] > 0 ? array(
            'type_id' => (int) $program['program_type_id']
        ) : array();

        foreach ($this->library_modules($company_id, $filters) as $module) {
            foreach ($module['topics'] as $t) {
                $wanted_topics[$t] = true;
            }
        }

        $settings = $this->training->settings_values($company_id, (int) $program['id']);
        $wanted_standards = is_array($settings['standards'] ?? null) ? $settings['standards'] : array();

        return array(
            'empty_months' => $empty,
            'onboarding_empty' => (int) $program['onboarding_enabled'] === 1 && !isset($filled[0]),
            'repeated' => $repeated,
            'topics_missing' => array_values(array_diff(array_keys($wanted_topics), array_keys($topics))),
            'standards_missing' => array_values(array_diff($wanted_standards, array_keys($standards)))
        );
    }

    /**
     * One library module per empty month: same program type first, then the
     * module covering the most topics and standards not yet covered. Never a
     * module (or library origin) already in the program, never twice.
     */
    public function fill_suggestions(int $company_id, array $program): array
    {
        $slots = $this->get_slots($company_id, (int) $program['id']);
        $gaps = $this->gaps($company_id, $program, $slots);
        $used = array();
        $topics = array();
        $standards = array();

        foreach ($slots as $slot) {
            if ($slot['module_id'] !== null) {
                $used[(int) $slot['origin_id']] = true;
                foreach ($slot['topics'] as $t) {
                    $topics[$t] = true;
                }
                foreach ($slot['standards'] as $s) {
                    $standards[$s] = true;
                }
            }
        }

        $settings = $this->training->settings_values($company_id, (int) $program['id']);
        $wanted_standards = is_array($settings['standards'] ?? null) ? $settings['standards'] : array();
        $launched = self::is_launched($program);
        $levels = array(
            'Foundational' => 0,
            'Intermediate' => 1,
            'Advanced' => 2
        );
        $pool = array();

        foreach ($this->library_modules($company_id) as $module) {
            if (in_array($module['module_role'], array('assessment', 'onboarding'), true)) {
                continue;
            }
            if ($launched && $module['module_status'] !== 'Published') {
                continue;
            }
            $pool[] = $module;
        }

        $locked = $this->assigned_months($company_id, (int) $program['id']);
        $out = array();

        foreach ($gaps['empty_months'] as $month) {
            if (in_array($month, $locked, true)) {
                continue;
            }
            $best = null;
            $best_score = null;
            foreach ($pool as $module) {
                if (isset($used[(int) $module['id']])) {
                    continue;
                }
                $new_topics = count(array_diff($module['topics'], array_keys($topics)));
                $new_standards = count(array_intersect(array_diff($module['standards'], array_keys($standards)), $wanted_standards));
                $score = array(
                    (int) $module['program_type_id'] === (int) $program['program_type_id'] ? 1 : 0,
                    $new_topics,
                    $new_standards,
                    $module['module_status'] === 'Published' ? 1 : 0,
                    -($levels[$module['module_level']] ?? 0)
                );
                if ($best === null || $score > $best_score) {
                    $best = $module;
                    $best_score = $score;
                }
            }
            if ($best === null) {
                $out[] = array(
                    'month' => $month,
                    'module_id' => 0,
                    'title' => ''
                );
                continue;
            }
            $used[(int) $best['id']] = true;
            foreach ($best['topics'] as $t) {
                $topics[$t] = true;
            }
            foreach ($best['standards'] as $s) {
                $standards[$s] = true;
            }
            $out[] = array(
                'month' => $month,
                'module_id' => (int) $best['id'],
                'title' => $best['title']
            );
        }

        return array(
            'suggestions' => $out,
            'candidates' => array_values(array_filter($pool, function ($m) use ($slots) {
                foreach ($slots as $slot) {
                    if ($slot['module_id'] !== null && (int) $slot['origin_id'] === (int) $m['id']) {
                        return false;
                    }
                }
                return true;
            }))
        );
    }

    /* ---------- Length ---------- */

    /** Slots that a shorter length would remove. */
    public function removed_by_length(int $company_id, int $program_id, int $length): array
    {
        $out = array();

        foreach ($this->get_slots($company_id, $program_id) as $slot) {
            if ((int) $slot['month_number'] > $length) {
                $out[] = array(
                    'slot_id' => (int) $slot['id'],
                    'month' => (int) $slot['month_number'],
                    'kind' => $slot['slot_kind'],
                    'title' => $slot['slot_kind'] === 'Certificate' ? 'Certificate' : (string) $slot['module_title']
                );
            }
        }

        return $out;
    }

    public function apply_length(int $company_id, array $program, int $length, int $user_id): array
    {
        $removed = $this->removed_by_length($company_id, (int) $program['id'], $length);

        foreach ($removed as $slot) {
            $this->update_slot($company_id, $slot['slot_id'], array(
                'deleted' => 1
            ));
        }

        $this->update_program($company_id, (int) $program['id'], array(
            'length_months' => $length
        ), $user_id);
        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Length Changed', array(
            'from' => (int) $program['length_months'],
            'to' => $length,
            'removed_slots' => $removed
        ), $user_id);

        return $removed;
    }

    /* ---------- Readiness and launch ---------- */

    public function readiness(int $company_id, array $program): array
    {
        $blockers = array();
        $warnings = array();
        $program_id = (int) $program['id'];
        $slots = $this->get_slots($company_id, $program_id);
        $gaps = $this->gaps($company_id, $program, $slots);

        foreach ($gaps['empty_months'] as $month) {
            $blockers[] = 'Month '.$month.' is empty.';
        }

        if ($gaps['onboarding_empty']) {
            $blockers[] = 'Onboarding is turned on but has nothing in it.';
        }

        $seen = array();

        foreach ($slots as $slot) {
            if ($slot['slot_kind'] === 'Certificate') {
                continue;
            }
            if ($slot['module_id'] === null) {
                $blockers[] = ($slot['month_number'] == 0 ? 'Onboarding' : 'Month '.$slot['month_number']).' has a slot with no module.';
                continue;
            }
            if (($slot['module_status'] !== 'Published' || empty($slot['published_version_id'])) && !isset($seen[(int) $slot['module_id']])) {
                $seen[(int) $slot['module_id']] = true;
                $blockers[] = $slot['module_title'].' is not published.';
            }
        }

        $settings = $this->training->settings_values($company_id, $program_id);

        foreach (array(
            'reporting_contact' => 'Reporting Contact',
            'emergency_contact' => 'Emergency Contact',
            'email_subject' => 'Monthly Email Subject',
            'email_message' => 'Monthly Email Message'
        ) as $key => $label) {
            if (trim((string) ($settings[$key] ?? '')) === '') {
                $blockers[] = $label.' is empty.';
            }
        }

        if ($program['program_status'] === 'Draft') {
            if (empty($program['start_date'])) {
                $blockers[] = 'Start date is missing.';
            } elseif ($program['start_date'] < $this->today($company_id)) {
                $blockers[] = 'Start date is in the past.';
            }
        }

        if ((int) $program['client_id'] > 0 && !$this->training->client_training_enabled($company_id, (int) $program['client_id'])) {
            $blockers[] = 'Training is turned off for this client.';
        }

        if ($this->enrolled_count($company_id, $program_id) === 0) {
            $warnings[] = 'No learners are enrolled yet.';
        }

        return array(
            'blockers' => $blockers,
            'warnings' => $warnings,
            'ready' => count($blockers) === 0
        );
    }

    public function launch(int $company_id, array $program, int $user_id): string
    {
        $status = $program['start_date'] > $this->today($company_id) ? 'Scheduled' : 'Active';
        $this->update_program($company_id, (int) $program['id'], array(
            'program_status' => $status,
            'launched_at' => TrainingModel::now(),
            'launched_by' => $user_id
        ), $user_id);
        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Launched', array(
            'status' => $status,
            'start_date' => $program['start_date']
        ), $user_id);

        return $status;
    }

    /** Pause, Resume or Archive. Returns the new status, or '' when not allowed. */
    public function change_status(int $company_id, array $program, string $action, int $user_id): string
    {
        $status = $program['program_status'];
        $new = '';

        if ($action === 'pause' && in_array($status, array('Scheduled', 'Active'), true)) {
            $new = 'Paused';
        } elseif ($action === 'resume' && $status === 'Paused') {
            $new = (!empty($program['start_date']) && $program['start_date'] > $this->today($company_id)) ? 'Scheduled' : 'Active';
        } elseif ($action === 'archive' && $status !== 'Archived') {
            $new = 'Archived';
        }

        if ($new === '') {
            return '';
        }

        $this->update_program($company_id, (int) $program['id'], array(
            'program_status' => $new
        ), $user_id);
        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], array(
            'pause' => 'Paused',
            'resume' => 'Resumed',
            'archive' => 'Archived'
        )[$action], array(
            'from' => $status,
            'to' => $new
        ), $user_id);

        return $new;
    }

    /* ---------- Templates ---------- */

    public function save_as_template(int $company_id, array $source, string $title, int $user_id): int
    {
        $template_id = $this->create_program($company_id, $user_id, array(
            'program_kind' => 'Template',
            'client_id' => 0,
            'title' => $title,
            'program_type_id' => (int) $source['program_type_id'],
            'length_months' => (int) $source['length_months'],
            'onboarding_enabled' => (int) $source['onboarding_enabled'],
            'source_program_id' => (int) $source['id']
        ));
        $template = $this->training->get_program($template_id, $company_id);
        $this->copy_structure($company_id, $source, $template, $user_id);
        $this->training->history($company_id, 0, 'program', $template_id, 'Template Created', array(
            'from_program_id' => (int) $source['id']
        ), $user_id);

        return $template_id;
    }

    public function module_by_key(int $company_id, string $key)
    {
        $where = array(
            'company_id' => $company_id,
            'module_key' => $key
        );
        $sql = "SELECT * FROM training_modules WHERE company_id = :company_id and module_key = :module_key and deleted = 0 and client_program_id IS NULL";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function template_by_key(int $company_id, string $key)
    {
        $where = array(
            'company_id' => $company_id,
            'template_key' => $key
        );
        $sql = "SELECT id FROM training_programs WHERE company_id = :company_id and template_key = :template_key";
        $rows = parent::select($sql, $where);

        return count($rows) > 0 ? $rows[0] : null;
    }

    public static function sample_templates_file(): string
    {
        return Main::app_path().'/libs/data/training-templates.json';
    }

    /**
     * Adds the sample templates in libs/data/training-templates.json that the
     * firm does not have yet. Modules are matched by key in the firm's library;
     * a template whose modules are missing is skipped and reported.
     */
    public function add_sample_templates(int $company_id, int $user_id, string $file = ''): array
    {
        $file = $file === '' ? self::sample_templates_file() : $file;
        $doc = json_decode((string) @file_get_contents($file), true);
        $added = array();
        $skipped = array();

        if (!is_array($doc) || !isset($doc['documents']) || !is_array($doc['documents'])) {
            return array(
                'added' => $added,
                'skipped' => array('The sample templates file could not be read.')
            );
        }

        foreach ($doc['documents'] as $tpl) {
            $program = ($tpl['kind'] ?? '') === 'program' ? ($tpl['program'] ?? null) : null;
            if (!is_array($program) || empty($program['key'])) {
                continue;
            }
            if ($this->template_by_key($company_id, (string) $program['key']) !== null) {
                continue;
            }
            $keys = array();
            if (!empty($program['onboarding_module'])) {
                $keys[] = (string) $program['onboarding_module'];
            }
            foreach ($program['months'] as $month) {
                foreach ($month['modules'] ?? array() as $key) {
                    $keys[] = (string) $key;
                }
            }
            $missing = array();
            $ids = array();
            foreach (array_unique($keys) as $key) {
                $module = $this->module_by_key($company_id, $key);
                if ($module === null) {
                    $missing[] = $key;
                } else {
                    $ids[$key] = (int) $module['id'];
                }
            }
            if (count($missing) > 0) {
                $skipped[] = $program['title'].': library is missing '.implode(', ', $missing).'.';
                continue;
            }
            $type = $this->training->program_type_by_name($company_id, (string) ($program['program_type'] ?? ''));
            $template_id = $this->create_program($company_id, $user_id, array(
                'program_kind' => 'Template',
                'template_key' => (string) $program['key'],
                'client_id' => 0,
                'title' => (string) $program['title'],
                'program_type_id' => $type !== null ? (int) $type['id'] : 0,
                'length_months' => (int) $program['length_months'],
                'onboarding_enabled' => empty($program['onboarding_module']) ? 0 : 1
            ));
            if (!empty($program['onboarding_module'])) {
                $this->add_slot($company_id, $template_id, 0, 'Module', $ids[$program['onboarding_module']], null, 1);
            }
            foreach ($program['months'] as $month) {
                foreach ($month['modules'] ?? array() as $key) {
                    $this->add_slot($company_id, $template_id, (int) $month['month'], 'Module', $ids[$key], null, 1);
                }
                if (!empty($month['certificate'])) {
                    $this->add_slot($company_id, $template_id, (int) $month['month'], 'Certificate', null, null, 1, 'Certificate');
                }
            }
            foreach ($program['settings'] ?? array() as $key => $value) {
                $check = TrainingSettings::validate((string) $key, $value);
                if ($check[0]) {
                    $this->training->write_setting($company_id, 'Template', $template_id, (string) $key, $check[1], $user_id);
                }
            }
            $this->training->history($company_id, 0, 'program', $template_id, 'Sample Template Added', array(
                'key' => $program['key']
            ), $user_id);
            $added[] = $template_id;
        }

        return array(
            'added' => $added,
            'skipped' => $skipped
        );
    }
}
