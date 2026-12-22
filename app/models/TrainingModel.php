<?php
/**
 * Shared training queries: tenancy lookups, settings, program types and change
 * history. Every method takes the firm id and scopes by it; a client id of 0
 * means the firm's own team.
 */
class TrainingModel extends Model
{
    public function __construct(?Database $db = null)
    {
        if ($db !== null) {
            $this->db = $db;
            return;
        }
        parent::__construct();
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** The client row when it belongs to the firm; for client 0 the firm itself. */
    public function get_client(int $client_id, int $company_id)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );

        if ($client_id === 0) {
            $sql = "SELECT id, company_name, timezone, brand_color, logo_path, 0 AS is_client
                    FROM companies
                    WHERE id = :company_id and parent_company_id = 0 and deleted = 0 and :id = 0";
            $rows = parent::select($sql, $where);
        } else {
            $sql = "SELECT id, company_name, timezone, brand_color, logo_path, 1 AS is_client
                    FROM companies
                    WHERE id = :id and parent_company_id = :company_id and deleted = 0";
            $rows = parent::select($sql, $where);
        }

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function owns_client(int $client_id, int $company_id): bool
    {
        return $this->get_client($client_id, $company_id) !== null;
    }

    public function get_firm(int $company_id)
    {
        $where = array(
            'id' => $company_id
        );
        $sql = "SELECT id, company_name, timezone, brand_color, brand_color_secondary, brand_color_accent, logo_path
                FROM companies
                WHERE id = :id and parent_company_id = 0 and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function firm_timezone(int $company_id): string
    {
        $firm = $this->get_firm($company_id);
        $zone = $firm['timezone'] ?? 'UTC';

        return in_array($zone, DateTimeZone::listIdentifiers(), true) ? $zone : 'UTC';
    }

    /** A program or template when it belongs to the firm. */
    public function get_program(int $program_id, int $company_id)
    {
        $where = array(
            'id' => $program_id,
            'company_id' => $company_id
        );
        $sql = "SELECT p.*, t.type_name
                FROM training_programs p
                LEFT JOIN training_program_types t ON t.id = p.program_type_id and t.company_id = p.company_id
                WHERE p.id = :id and p.company_id = :company_id and p.deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Learner records linked to a signed-in account, within its firm. */
    public function learners_for_user(int $user_id, int $company_id): array
    {
        $where = array(
            'user_id' => $user_id,
            'company_id' => $company_id
        );
        $sql = "SELECT *
                FROM training_learners
                WHERE user_id = :user_id and company_id = :company_id";

        return parent::select($sql, $where);
    }

    public function history(int $company_id, int $client_id, string $entity_type, int $entity_id, string $action, $details, int $user_id): void
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'history_action' => $action,
            'details' => is_string($details) ? $details : json_encode($details),
            'changed_by' => $user_id,
            'date_created' => self::now()
        );
        parent::insert('training_history', $data);
    }

    public function load_history(int $company_id, string $entity_type, int $entity_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id
        );
        $sql = "SELECT h.*, CONCAT(u.first_name, ' ', u.last_name) AS changed_by_name
                FROM training_history h
                LEFT JOIN user_accounts u ON u.user_id = h.changed_by
                WHERE h.company_id = :company_id and h.entity_type = :entity_type and h.entity_id = :entity_id
                ORDER BY h.id DESC";

        return parent::select($sql, $where);
    }

    /* ---------- Settings ---------- */

    /** Writes the starting values the first time a firm's settings are read. */
    public function ensure_firm_defaults(int $company_id): void
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT setting_key FROM training_settings WHERE company_id = :company_id and setting_scope = 'Firm' and scope_id = 0";
        $have = array_column(parent::select($sql, $where), 'setting_key');

        foreach (TrainingSettings::definitions() as $key => $def) {
            if (!in_array($key, $have, true)) {
                $this->write_setting($company_id, 'Firm', 0, $key, $def['default'], 0);
            }
        }

        $sql = "SELECT COUNT(*) AS n FROM training_program_types WHERE company_id = :company_id";
        $count = parent::select($sql, $where);

        if ((int) $count[0]['n'] === 0) {
            foreach (TrainingSettings::DEFAULT_PROGRAM_TYPES as $index => $name) {
                $this->save_program_type($company_id, 0, $name, '', 0);
            }
        }
    }

    public function write_setting(int $company_id, string $scope, int $scope_id, string $key, $value, int $user_id): void
    {
        $sql = "INSERT INTO training_settings (company_id, setting_scope, scope_id, setting_key, setting_value, updated_by, date_updated)
                VALUES (:company_id, :setting_scope, :scope_id, :setting_key, :setting_value, :updated_by, :date_updated)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), date_updated = VALUES(date_updated)";
        $q = $this->db->prepare($sql);
        $q->execute(array(
            'company_id' => $company_id,
            'setting_scope' => $scope,
            'scope_id' => $scope_id,
            'setting_key' => $key,
            'setting_value' => TrainingSettings::encode($value),
            'updated_by' => $user_id,
            'date_updated' => self::now()
        ));
    }

    /** Removes an override so the level above applies again. */
    public function clear_setting(int $company_id, string $scope, int $scope_id, string $key): void
    {
        $where = array(
            'company_id' => $company_id,
            'setting_scope' => $scope,
            'scope_id' => $scope_id,
            'setting_key' => $key
        );
        parent::delete_all('training_settings', 'company_id = :company_id and setting_scope = :setting_scope and scope_id = :scope_id and setting_key = :setting_key', $where);
    }

    /** Raw stored values at one level: key => value. */
    public function settings_at(int $company_id, string $scope, int $scope_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'setting_scope' => $scope,
            'scope_id' => $scope_id
        );
        $sql = "SELECT setting_key, setting_value FROM training_settings
                WHERE company_id = :company_id and setting_scope = :setting_scope and scope_id = :scope_id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[$row['setting_key']] = TrainingSettings::decode($row['setting_value']);
        }

        return $out;
    }

    /**
     * Effective settings for a firm, optionally for one template or program.
     * A program inherits from the template it was made from (source_program_id
     * when that row is a template), and a template from the firm.
     * Returns key => array(value, level) so screens can show where each comes from.
     */
    public function resolve_settings(int $company_id, int $program_id = 0): array
    {
        $this->ensure_firm_defaults($company_id);
        $resolved = array();

        foreach ($this->settings_at($company_id, 'Firm', 0) as $key => $value) {
            $resolved[$key] = array(
                'value' => $value,
                'level' => 'Firm'
            );
        }

        foreach (TrainingSettings::definitions() as $key => $def) {
            if (!isset($resolved[$key])) {
                $resolved[$key] = array(
                    'value' => $def['default'],
                    'level' => 'Firm'
                );
            }
        }

        if ($program_id > 0) {
            $program = $this->get_program($program_id, $company_id);

            if ($program !== null) {
                $template_id = 0;

                if ($program['program_kind'] === 'Template') {
                    $template_id = (int) $program['id'];
                } elseif (!empty($program['source_program_id'])) {
                    $source = $this->get_program((int) $program['source_program_id'], $company_id);
                    if ($source !== null && $source['program_kind'] === 'Template') {
                        $template_id = (int) $source['id'];
                    }
                }

                if ($template_id > 0) {
                    foreach ($this->settings_at($company_id, 'Template', $template_id) as $key => $value) {
                        $resolved[$key] = array(
                            'value' => $value,
                            'level' => 'Template'
                        );
                    }
                }

                if ($program['program_kind'] === 'Program') {
                    foreach ($this->settings_at($company_id, 'Program', (int) $program['id']) as $key => $value) {
                        $resolved[$key] = array(
                            'value' => $value,
                            'level' => 'Program'
                        );
                    }
                }
            }
        }

        return $resolved;
    }

    /** Effective values only: key => value. */
    public function settings_values(int $company_id, int $program_id = 0): array
    {
        $out = array();

        foreach ($this->resolve_settings($company_id, $program_id) as $key => $entry) {
            $out[$key] = $entry['value'];
        }

        return $out;
    }

    public function client_training_enabled(int $company_id, int $client_id): bool
    {
        $values = $this->settings_at($company_id, 'Client', $client_id);

        return !empty($values['training_enabled']);
    }

    public function set_client_training_enabled(int $company_id, int $client_id, bool $enabled, int $user_id): void
    {
        $this->write_setting($company_id, 'Client', $client_id, 'training_enabled', $enabled ? 1 : 0, $user_id);
        $this->history($company_id, $client_id, 'client', $client_id, $enabled ? 'Training Turned On' : 'Training Turned Off', '', $user_id);
    }

    /* ---------- Program types ---------- */

    public function program_types(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT id, type_name, type_description, sort_order
                FROM training_program_types
                WHERE company_id = :company_id and deleted = 0
                ORDER BY sort_order, type_name";

        return parent::select($sql, $where);
    }

    public function program_type_by_name(int $company_id, string $name)
    {
        $where = array(
            'company_id' => $company_id,
            'type_name' => $name
        );
        $sql = "SELECT id, type_name FROM training_program_types
                WHERE company_id = :company_id and type_name = :type_name and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) > 0 ? $rows[0] : null;
    }

    public function save_program_type(int $company_id, int $type_id, string $name, string $description, int $user_id): int
    {
        $now = self::now();

        if ($type_id > 0) {
            $data = array(
                'type_name' => $name,
                'type_description' => $description,
                'updated_by' => $user_id,
                'date_updated' => $now
            );
            $where = array(
                'id' => $type_id,
                'company_id' => $company_id
            );
            parent::update('training_program_types', $data, 'id = :id and company_id = :company_id and deleted = 0', $where);

            return $type_id;
        }

        $data = array(
            'company_id' => $company_id,
            'type_name' => $name,
            'type_description' => $description,
            'sort_order' => 0,
            'created_by' => $user_id,
            'updated_by' => $user_id,
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        );

        return (int) parent::insert('training_program_types', $data);
    }

    public function program_type_in_use(int $company_id, int $type_id): bool
    {
        $where = array(
            'company_a' => $company_id,
            'type_a' => $type_id,
            'company_b' => $company_id,
            'type_b' => $type_id
        );
        $sql = "SELECT
                    (SELECT COUNT(*) FROM training_modules WHERE company_id = :company_a and program_type_id = :type_a and deleted = 0)
                  + (SELECT COUNT(*) FROM training_programs WHERE company_id = :company_b and program_type_id = :type_b and deleted = 0) AS n";
        $rows = parent::select($sql, $where);

        return (int) $rows[0]['n'] > 0;
    }

    public function remove_program_type(int $company_id, int $type_id, int $user_id): void
    {
        $data = array(
            'deleted' => 1,
            'updated_by' => $user_id,
            'date_updated' => self::now()
        );
        $where = array(
            'id' => $type_id,
            'company_id' => $company_id
        );
        parent::update('training_program_types', $data, 'id = :id and company_id = :company_id', $where);
    }

    /* ---------- Module versions ---------- */

    /** A module (library or client copy) when it belongs to the firm. */
    public function get_module(int $module_id, int $company_id)
    {
        $where = array(
            'id' => $module_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_modules WHERE id = :id and company_id = :company_id and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function get_version(int $version_id, int $company_id)
    {
        $where = array(
            'id' => $version_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_module_versions WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * Snapshots the module's current draft_content as a new immutable version and
     * marks the module Published. When the draft is identical to the latest
     * version no new version is made. Returns the published version id.
     * Callers check library.publish and validate the content first.
     */
    public function publish_module(int $company_id, int $module_id, int $user_id, string $note = ''): int
    {
        $module = $this->get_module($module_id, $company_id);

        if ($module === null) {
            throw new RuntimeException('Module not found.');
        }

        $content = (string) $module['draft_content'];
        $hash = hash('sha256', $content);
        $where = array(
            'module_id' => $module_id,
            'company_id' => $company_id
        );
        $sql = "SELECT id, version_number, content_hash FROM training_module_versions
                WHERE module_id = :module_id and company_id = :company_id
                ORDER BY version_number DESC LIMIT 1";
        $latest = parent::select($sql, $where);
        $now = self::now();

        if (count($latest) === 1 && $latest[0]['content_hash'] === $hash) {
            $version_id = (int) $latest[0]['id'];
        } else {
            $number = count($latest) === 1 ? (int) $latest[0]['version_number'] + 1 : 1;
            $data = array(
                'company_id' => $company_id,
                'module_id' => $module_id,
                'version_number' => $number,
                'title' => $module['title'],
                'content' => $content,
                'content_hash' => $hash,
                'change_note' => mb_substr($note, 0, 500),
                'published_by' => $user_id,
                'date_published' => $now
            );
            $version_id = (int) parent::insert('training_module_versions', $data);
        }

        $data = array(
            'module_status' => 'Published',
            'published_version_id' => $version_id,
            'updated_by' => $user_id,
            'date_updated' => $now
        );
        $where = array(
            'id' => $module_id,
            'company_id' => $company_id
        );
        parent::update('training_modules', $data, 'id = :id and company_id = :company_id', $where);
        $this->history($company_id, 0, 'module', $module_id, 'Published', array(
            'version_id' => $version_id,
            'note' => $note
        ), $user_id);

        return $version_id;
    }

    /* ---------- Merge fields ---------- */

    /** Values for {{FIELD}} placeholders in module content. Empty ones are reported, never guessed. */
    public function merge_values(int $company_id, int $client_id, int $program_id = 0): array
    {
        $firm = $this->get_firm($company_id);
        $client = $this->get_client($client_id, $company_id);
        $settings = $this->settings_values($company_id, $program_id);

        return array(
            'COMPANY_NAME' => (string) ($client['company_name'] ?? ''),
            'FIRM_NAME' => (string) ($firm['company_name'] ?? ''),
            'REPORTING_CONTACT' => (string) ($settings['reporting_contact'] ?? ''),
            'EMERGENCY_CONTACT' => (string) ($settings['emergency_contact'] ?? '')
        );
    }

    /** Returns array(text, missing_field_names). Unknown fields are left as typed. */
    public static function fill_merge_fields(string $text, array $values): array
    {
        $missing = array();
        $filled = preg_replace_callback('/\{\{([A-Z_]+)\}\}/', function ($m) use ($values, &$missing) {
            if (!array_key_exists($m[1], $values)) {
                return $m[0];
            }
            if (trim((string) $values[$m[1]]) === '') {
                $missing[$m[1]] = true;
                return '['.ucwords(strtolower(str_replace('_', ' ', $m[1]))).' Not Set]';
            }
            return (string) $values[$m[1]];
        }, $text);

        return array(
            $filled,
            array_keys($missing)
        );
    }
}
