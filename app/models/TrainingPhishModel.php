<?php
/**
 * Simulated phishing: reusable email templates, a campaign run against one
 * client's people, and one target row per person that records what they did
 * (opened, clicked, entered credentials, was taught). A campaign snapshots the
 * template's send fields so later edits never rewrite history, and no password
 * a person types is ever stored: only that an entry happened. Every method is
 * scoped by the firm.
 */
class TrainingPhishModel extends Model
{
    const MAX_BODY = 20000;

    const LURE_KINDS = array('Link Click', 'Credential Capture');

    private static $ready = null;

    /** Whether the database has the three phishing tables this code writes. */
    public static function phish_ready(): bool
    {
        if (self::$ready === null) {
            $model = new self();
            $rows = $model->select("SELECT COUNT(*) AS found FROM information_schema.tables
                                    WHERE table_schema = DATABASE() and table_name IN ('training_phish_templates', 'training_phish_campaigns', 'training_phish_targets')");
            self::$ready = (int) ($rows[0]['found'] ?? 0) === 3;
        }

        return self::$ready;
    }

    /* ---------------------------------------------------------- templates */

    /** Templates for the Phishing tab, with the remediation module's title. */
    public function templates(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT t.id, t.template_name, t.sender_name, t.sender_email, t.email_subject,
                       t.lure_kind, t.template_status, t.remediation_module_id, m.title AS remediation_title
                FROM training_phish_templates t
                LEFT JOIN training_modules m ON m.id = t.remediation_module_id and m.company_id = t.company_id
                WHERE t.company_id = :company_id and t.deleted = 0
                ORDER BY t.template_name, t.id";

        return parent::select($sql, $where);
    }

    public function get_template(int $template_id, int $company_id)
    {
        $where = array(
            'id' => $template_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_phish_templates WHERE id = :id and company_id = :company_id and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function create_template(int $company_id, array $fields, int $by): int
    {
        $data = array_merge($fields, array(
            'company_id' => $company_id,
            'created_by' => $by,
            'deleted' => 0,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        ));

        return (int) parent::insert('training_phish_templates', $data);
    }

    public function save_template(int $company_id, int $template_id, array $fields): void
    {
        $data = array_merge($fields, array(
            'date_updated' => TrainingModel::now()
        ));
        $where = array(
            'id' => $template_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_templates', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function delete_template(int $company_id, int $template_id): void
    {
        $data = array(
            'deleted' => 1,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $template_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_templates', $data, 'id = :id and company_id = :company_id', $where);
    }

    /* ---------------------------------------------------------- campaigns */

    /** One campaign per client run, snapshotting the template so later edits do not change it. */
    public function create_campaign(int $company_id, int $client_id, array $template, string $campaign_name, $provider, string $scheduled_at, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'template_id' => (int) $template['id'],
            'campaign_name' => mb_substr($campaign_name, 0, 200),
            'sender_name' => (string) $template['sender_name'],
            'sender_email' => (string) $template['sender_email'],
            'email_subject' => (string) $template['email_subject'],
            'email_body' => (string) $template['email_body'],
            'lure_kind' => (string) $template['lure_kind'],
            'teachable_html' => (string) $template['teachable_html'],
            'remediation_module_id' => $template['remediation_module_id'] === null ? null : (int) $template['remediation_module_id'],
            'delivery_provider' => $provider === null ? null : (string) $provider,
            'campaign_status' => 'Scheduled',
            'scheduled_at' => $scheduled_at,
            'completed_at' => null,
            'created_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_phish_campaigns', $data);
    }

    public function get_campaign(int $campaign_id, int $company_id)
    {
        $where = array(
            'id' => $campaign_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_phish_campaigns WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Campaigns for the Phishing tab, newest first, with client name and headline counts. */
    public function campaigns(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT c.id, c.client_id, c.campaign_name, c.lure_kind, c.campaign_status, c.scheduled_at, c.completed_at,
                       co.company_name AS client_name,
                       COUNT(g.id) AS people,
                       COALESCE(SUM(g.delivered_at IS NOT NULL), 0) AS delivered,
                       COALESCE(SUM(g.clicked_at IS NOT NULL), 0) AS clicked,
                       COALESCE(SUM(g.credential_at IS NOT NULL), 0) AS entered
                FROM training_phish_campaigns c
                JOIN companies co ON co.id = c.client_id
                LEFT JOIN training_phish_targets g ON g.campaign_id = c.id and g.company_id = c.company_id
                WHERE c.company_id = :company_id
                GROUP BY c.id
                ORDER BY c.id DESC";

        return parent::select($sql, $where);
    }

    /** Campaigns run against one client, newest first, with headline counts. */
    public function client_campaigns(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT c.id, c.campaign_name, c.lure_kind, c.campaign_status, c.scheduled_at, c.completed_at,
                       COUNT(g.id) AS people,
                       COALESCE(SUM(g.delivered_at IS NOT NULL), 0) AS delivered,
                       COALESCE(SUM(g.clicked_at IS NOT NULL), 0) AS clicked,
                       COALESCE(SUM(g.credential_at IS NOT NULL), 0) AS entered
                FROM training_phish_campaigns c
                LEFT JOIN training_phish_targets g ON g.campaign_id = c.id and g.company_id = c.company_id
                WHERE c.company_id = :company_id and c.client_id = :client_id
                GROUP BY c.id
                ORDER BY c.id DESC";

        return parent::select($sql, $where);
    }

    /** Scheduled campaigns due to send at or before $now, oldest first. */
    public function due_campaigns(string $now, int $only_company): array
    {
        $where = array(
            'now' => $now
        );
        $sql = "SELECT * FROM training_phish_campaigns
                WHERE campaign_status = 'Scheduled' and scheduled_at IS NOT NULL and scheduled_at <= :now";

        if ($only_company > 0) {
            $where['company_id'] = $only_company;
            $sql .= " and company_id = :company_id";
        }

        $sql .= " ORDER BY id";

        return parent::select($sql, $where);
    }

    public function set_campaign_status(int $company_id, int $campaign_id, string $status, $completed_at): void
    {
        $data = array(
            'campaign_status' => $status,
            'completed_at' => $completed_at,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $campaign_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_campaigns', $data, 'id = :id and company_id = :company_id', $where);
    }

    /* ------------------------------------------------------------ targets */

    /** Creates a target with a fresh token. Returns its id, or 0 when this person is already a target of this campaign. */
    public function create_target(int $company_id, int $campaign_id, int $client_id, array $person): int
    {
        if ($this->target_for_person($company_id, $campaign_id, (int) $person['id']) !== null) {
            return 0;
        }

        $data = array(
            'company_id' => $company_id,
            'campaign_id' => $campaign_id,
            'client_id' => $client_id,
            'person_id' => (int) $person['id'],
            'person_name' => mb_substr((string) $person['person_name'], 0, 250),
            'email' => mb_substr((string) $person['email'], 0, 255),
            'phish_token' => bin2hex(random_bytes(32)),
            'date_created' => TrainingModel::now()
        );

        return (int) parent::insert('training_phish_targets', $data);
    }

    public function target_for_person(int $company_id, int $campaign_id, int $person_id)
    {
        $where = array(
            'company_id' => $company_id,
            'campaign_id' => $campaign_id,
            'person_id' => $person_id
        );
        $sql = "SELECT * FROM training_phish_targets WHERE company_id = :company_id and campaign_id = :campaign_id and person_id = :person_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function get_target(int $target_id, int $company_id)
    {
        $where = array(
            'id' => $target_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_phish_targets WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** The target plus its campaign's lure and teachable fields, by public token. */
    public function target_by_token(string $token)
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }

        $where = array(
            'token' => $token
        );
        $sql = "SELECT g.*, c.lure_kind, c.teachable_html, c.remediation_module_id, c.campaign_name, c.sender_name
                FROM training_phish_targets g
                JOIN training_phish_campaigns c ON c.id = g.campaign_id and c.company_id = g.company_id
                WHERE g.phish_token = :token";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function targets(int $campaign_id, int $company_id): array
    {
        $where = array(
            'campaign_id' => $campaign_id,
            'company_id' => $company_id
        );
        $sql = "SELECT id, person_id, person_name, email, delivered_at, deliver_error, opened_at,
                       clicked_at, credential_at, teachable_at, remediation_send_id
                FROM training_phish_targets
                WHERE campaign_id = :campaign_id and company_id = :company_id
                ORDER BY credential_at IS NULL, clicked_at IS NULL, opened_at IS NULL, person_name, id";

        return parent::select($sql, $where);
    }

    /** Sent / opened / clicked / entered counts for one campaign. */
    public function rollup(int $campaign_id, int $company_id): array
    {
        $where = array(
            'campaign_id' => $campaign_id,
            'company_id' => $company_id
        );
        $sql = "SELECT COUNT(*) AS people,
                       COALESCE(SUM(delivered_at IS NOT NULL), 0) AS delivered,
                       COALESCE(SUM(opened_at IS NOT NULL), 0) AS opened,
                       COALESCE(SUM(clicked_at IS NOT NULL), 0) AS clicked,
                       COALESCE(SUM(credential_at IS NOT NULL), 0) AS entered
                FROM training_phish_targets
                WHERE campaign_id = :campaign_id and company_id = :company_id";
        $row = parent::select($sql, $where)[0];

        return array(
            'people' => (int) $row['people'],
            'delivered' => (int) $row['delivered'],
            'opened' => (int) $row['opened'],
            'clicked' => (int) $row['clicked'],
            'entered' => (int) $row['entered']
        );
    }

    public function mark_delivered(int $company_id, int $target_id, string $error, string $when): void
    {
        $data = array(
            'delivered_at' => $error === '' ? $when : null,
            'deliver_error' => mb_substr($error, 0, 255)
        );
        $where = array(
            'id' => $target_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_targets', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** Stamps a milestone column on a target by token, only the first time. */
    public function mark(string $column, string $token): void
    {
        if (!in_array($column, array('opened_at', 'clicked_at', 'credential_at', 'teachable_at'), true)) {
            return;
        }

        parent::update('training_phish_targets', array($column => TrainingModel::now()), 'phish_token = :token and '.$column.' IS NULL', array('token' => $token));
    }

    public function set_remediation(int $company_id, int $target_id, int $send_id): void
    {
        $data = array(
            'remediation_send_id' => $send_id
        );
        $where = array(
            'id' => $target_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_targets', $data, 'id = :id and company_id = :company_id and remediation_send_id IS NULL', $where);
    }
}
