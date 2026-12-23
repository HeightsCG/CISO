<?php
/**
 * Shared Training queries: the firm, its clients and the firm's Training
 * settings. Every method takes the firm id and scopes by it.
 */
class TrainingModel extends Model
{
    private static $schema_ready = null;

    /** Whether the database has the Training tables this code reads. */
    public static function schema_ready(): bool
    {
        if (self::$schema_ready === null) {
            $model = new self();
            $rows = $model->select("SELECT COUNT(*) AS found FROM information_schema.tables
                                    WHERE table_schema = DATABASE() and table_name IN ('training_program_months', 'training_questions', 'training_client_programs', 'training_sends', 'training_answers', 'training_people')");
            $column = $model->select("SELECT COUNT(*) AS found FROM information_schema.columns
                                      WHERE table_schema = DATABASE() and table_name = 'training_settings' and column_name = 'client_id'");
            self::$schema_ready = (int) ($rows[0]['found'] ?? 0) === 6 && (int) ($column[0]['found'] ?? 0) === 1;
        }

        return self::$schema_ready;
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** The client row when it belongs to the firm, or null. */
    public function get_client(int $client_id, int $company_id)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $sql = "SELECT id, company_name, timezone
                FROM companies
                WHERE id = :id and parent_company_id = :company_id and parent_company_id > 0 and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** The firm's live clients, by name. */
    public function clients(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT id, company_name
                FROM companies
                WHERE parent_company_id = :company_id and parent_company_id > 0 and deleted = 0
                ORDER BY company_name";

        return parent::select($sql, $where);
    }

    public function get_firm(int $company_id)
    {
        $where = array(
            'id' => $company_id
        );
        $sql = "SELECT id, company_name, timezone, brand_color, logo_path
                FROM companies
                WHERE id = :id and parent_company_id = 0 and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** The client's time zone, else the firm's, else UTC. */
    public function client_zone(int $client_id, int $company_id): DateTimeZone
    {
        $zones = DateTimeZone::listIdentifiers();
        $client = $this->get_client($client_id, $company_id);

        if ($client !== null && in_array((string) $client['timezone'], $zones, true)) {
            return new DateTimeZone((string) $client['timezone']);
        }

        $firm = $this->get_firm($company_id);

        if ($firm !== null && in_array((string) $firm['timezone'], $zones, true)) {
            return new DateTimeZone((string) $firm['timezone']);
        }

        return new DateTimeZone('UTC');
    }

    /** A client's Training settings; firm-wide settings and defaults fill keys never saved for the client. */
    public function settings(int $company_id, int $client_id): array
    {
        $values = TrainingSettings::defaults();
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT setting_key, setting_value
                FROM training_settings
                WHERE company_id = :company_id and client_id IN (0, :client_id)
                ORDER BY client_id ASC";

        foreach (parent::select($sql, $where) as $row) {
            if (!array_key_exists($row['setting_key'], $values)) {
                continue;
            }
            $decoded = json_decode((string) $row['setting_value'], true);
            if ($decoded !== null) {
                $values[$row['setting_key']] = $decoded;
            }
        }

        return $values;
    }

    public function save_settings(int $company_id, int $client_id, int $send_day, string $send_time, int $due_window_days, string $email_subject, string $email_message, int $by): void
    {
        $values = array(
            'send_day' => $send_day,
            'send_time' => $send_time,
            'due_window_days' => $due_window_days,
            'email_subject' => $email_subject,
            'email_message' => $email_message
        );

        foreach ($values as $key => $value) {
            $params = array(
                'company_id' => $company_id,
                'client_id' => $client_id,
                'setting_key' => $key,
                'setting_value' => json_encode($value),
                'updated_by' => $by,
                'date_updated' => self::now()
            );
            $sql = "INSERT INTO training_settings (company_id, client_id, setting_key, setting_value, updated_by, date_updated)
                    VALUES (:company_id, :client_id, :setting_key, :setting_value, :updated_by, :date_updated)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), date_updated = VALUES(date_updated)";
            parent::sql($sql, $params);
        }
    }
}
