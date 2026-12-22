<?php
/**
 * Directory connections (Microsoft 365, Google Workspace) and the log of what
 * each sync changed. Every method takes the firm id and scopes by it; client
 * id 0 is the firm's own team. Access tokens and the Google admin email are
 * stored as plain values and never leave this model except to the sync itself.
 *
 * Column use: tenant_ref holds the Microsoft tenant ID or domain, or the
 * Google Workspace domain. admin_subject_enc holds the Google admin
 * email (domain-wide delegation issues no refresh token). include_groups is a
 * JSON list of {id, name}; excluded_ids is JSON {ids: [], patterns: []}.
 */
class TrainingDirectoryModel extends Model
{
    const PROVIDERS = array(
        'Microsoft',
        'Google'
    );

    const MAX_EXCLUSIONS = 500;

    private $training;

    public function __construct()
    {
        parent::__construct();
        $this->training = new TrainingModel();
    }

    /* ---------- Connections ---------- */

    public function connections(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'firm_id' => $company_id
        );
        $sql = "SELECT c.id, c.client_id, c.provider, c.tenant_ref, c.connection_status, c.include_mode, c.include_groups,
                       c.excluded_ids, c.exclude_service_accounts, c.program_id, c.last_sync_at, c.last_sync_status, c.last_error,
                       c.state_token, IF(c.admin_subject_enc IS NULL or c.admin_subject_enc = '', 0, 1) AS has_admin_email,
                       COALESCE(co.company_name, '') AS client_name, COALESCE(p.title, '') AS program_title,
                       (SELECT COUNT(*) FROM training_learners l
                         WHERE l.company_id = c.company_id and l.directory_connection_id = c.id and l.learner_status <> 'Removed') AS learner_count,
                       (SELECT COUNT(*) FROM training_directory_changes h
                         WHERE h.company_id = c.company_id and h.connection_id = c.id and h.change_status = 'Held') AS held_count
                FROM training_directory_connections c
                LEFT JOIN companies co ON co.id = c.client_id and co.parent_company_id = :firm_id
                LEFT JOIN training_programs p ON p.id = c.program_id and p.company_id = c.company_id
                WHERE c.company_id = :company_id and c.deleted = 0
                ORDER BY c.client_id = 0 DESC, co.company_name, c.id";

        return parent::select($sql, $where);
    }

    public function get_connection(int $connection_id, int $company_id)
    {
        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_directory_connections WHERE id = :id and company_id = :company_id and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** The live (not disconnected) connection for a client, if any. */
    public function client_connection(int $company_id, int $client_id)
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT * FROM training_directory_connections
                WHERE company_id = :company_id and client_id = :client_id and deleted = 0 and connection_status <> 'Disconnected'";
        $rows = parent::select($sql, $where);

        return count($rows) > 0 ? $rows[0] : null;
    }

    public static function groups_of(array $connection): array
    {
        $groups = json_decode((string) $connection['include_groups'], true);

        return is_array($groups) ? $groups : array();
    }

    public static function exclusions_of(array $connection): array
    {
        $data = json_decode((string) $connection['excluded_ids'], true);

        return array(
            'ids' => is_array($data['ids'] ?? null) ? $data['ids'] : array(),
            'patterns' => is_array($data['patterns'] ?? null) ? $data['patterns'] : array()
        );
    }

    /**
     * Splits the exclusion text (one entry per line) into directory ids and
     * email patterns. Returns array(error, ids, patterns).
     */
    public static function parse_exclusions(string $text): array
    {
        $ids = array();
        $patterns = array();
        $lines = preg_split('/[\r\n,;]+/', $text);

        foreach ($lines as $line) {
            $line = strtolower(trim($line));

            if ($line === '') {
                continue;
            }

            if (strlen($line) > 255) {
                return array('Each exclusion must be 255 characters or fewer.', array(), array());
            }

            if (strpos($line, '@') !== false || strpos($line, '*') !== false) {
                if (!preg_match("/^[a-z0-9._%+'*@-]+$/", $line)) {
                    return array('"'.$line.'" is not an email pattern. Use letters, numbers, @ and * only.', array(), array());
                }
                $patterns[$line] = $line;
            } else {
                if (!preg_match('/^[a-z0-9._:-]+$/', $line)) {
                    return array('"'.$line.'" is not a directory ID.', array(), array());
                }
                $ids[$line] = $line;
            }
        }

        if (count($ids) + count($patterns) > self::MAX_EXCLUSIONS) {
            return array('Enter at most '.self::MAX_EXCLUSIONS.' exclusions.', array(), array());
        }

        return array('', array_values($ids), array_values($patterns));
    }

    /** Whether a directory user is on the connection's manual exclusion list. */
    public static function is_excluded(array $exclusions, string $directory_id, string $email): bool
    {
        if (in_array(strtolower($directory_id), $exclusions['ids'], true)) {
            return true;
        }

        $email = strtolower($email);

        foreach ($exclusions['patterns'] as $pattern) {
            if (strpos($pattern, '@') === 0) {
                $pattern = '*'.$pattern;
            }
            if (fnmatch($pattern, $email)) {
                return true;
            }
        }

        return false;
    }

    public function create_connection(int $company_id, int $client_id, string $provider, string $tenant_ref, string $admin_email, int $program_id, int $by): int
    {
        $now = TrainingModel::now();
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'provider' => $provider,
            'tenant_ref' => $tenant_ref,
            'consented_tenant' => $provider === 'Google' && self::admin_domain_matches($tenant_ref, $admin_email) ? $tenant_ref : null,
            'connection_status' => 'Pending Approval',
            'state_token' => bin2hex(random_bytes(32)),
            'access_token_enc' => null,
            'admin_subject_enc' => $admin_email !== '' ? $admin_email : null,
            'token_expires_at' => null,
            'include_mode' => 'Everyone',
            'include_groups' => '[]',
            'excluded_ids' => json_encode(array(
                'ids' => array(),
                'patterns' => array()
            )),
            'exclude_service_accounts' => 1,
            'program_id' => $program_id > 0 ? $program_id : null,
            'last_sync_status' => '',
            'last_error' => '',
            'created_by' => $by,
            'updated_by' => $by,
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        );
        $id = (int) parent::insert('training_directory_connections', $data);
        $this->training->history($company_id, $client_id, 'directory_connection', $id, 'Connection Added', array(
            'provider' => $provider,
            'tenant' => $tenant_ref,
            'program_id' => $program_id
        ), $by);

        return $id;
    }

    /**
     * Saves the settings the firm edits. $groups: list of {id, name};
     * $admin_email '' keeps the stored one. Records what changed.
     */
    public function save_settings(int $company_id, array $connection, string $tenant_ref, string $admin_email, string $include_mode, array $groups, int $program_id, bool $exclude_service, array $ids, array $patterns, int $by): void
    {
        $data = array(
            'tenant_ref' => $tenant_ref,
            'include_mode' => $include_mode,
            'include_groups' => json_encode(array_values($groups)),
            'program_id' => $program_id > 0 ? $program_id : null,
            'exclude_service_accounts' => $exclude_service ? 1 : 0,
            'excluded_ids' => json_encode(array(
                'ids' => array_values($ids),
                'patterns' => array_values($patterns)
            )),
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );

        if ($admin_email !== '') {
            $data['admin_subject_enc'] = $admin_email;
        }

        $changed = array();
        $before = array(
            'tenant_ref' => (string) $connection['tenant_ref'],
            'include_mode' => (string) $connection['include_mode'],
            'include_groups' => (string) $connection['include_groups'],
            'program_id' => $connection['program_id'] === null ? null : (int) $connection['program_id'],
            'exclude_service_accounts' => (int) $connection['exclude_service_accounts'],
            'excluded_ids' => (string) $connection['excluded_ids']
        );

        foreach ($before as $key => $value) {
            if ($value !== $data[$key]) {
                $changed[] = $key;
            }
        }

        if ($admin_email !== '') {
            $changed[] = 'admin_email';
        }

        if ($tenant_ref !== (string) $connection['tenant_ref'] || $admin_email !== '') {
            $data['access_token_enc'] = null;
            $data['token_expires_at'] = null;
            $data['consented_tenant'] = null;
            $data['state_token'] = bin2hex(random_bytes(32));
            $data['connection_status'] = 'Pending Approval';
            $changed[] = 'approval_cleared';

            if ($connection['provider'] === 'Google') {
                $email = $admin_email !== '' ? $admin_email : $this->admin_email($connection);
                if (self::admin_domain_matches($tenant_ref, $email)) {
                    $data['consented_tenant'] = $tenant_ref;
                }
            }
        }

        $where = array(
            'id' => (int) $connection['id'],
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $where);
        $this->training->history($company_id, (int) $connection['client_id'], 'directory_connection', (int) $connection['id'], 'Settings Changed', array(
            'changed' => $changed,
            'include_mode' => $include_mode,
            'groups' => array_column($groups, 'name'),
            'program_id' => $program_id,
            'exclusions' => count($ids) + count($patterns)
        ), $by);
    }

    /** Whether the Google admin email belongs to the Workspace domain the connection reads. */
    public static function admin_domain_matches(string $domain, string $admin_email): bool
    {
        $at = strrpos($admin_email, '@');

        if ($at === false || $domain === '') {
            return false;
        }

        return strtolower(substr($admin_email, $at + 1)) === strtolower($domain);
    }

    private static function is_guid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /**
     * Whether the directory owner approved this connection for its current
     * tenant: Microsoft records the tenant GUID its admin consent returned for
     * this connection's state (legacy approvals may hold the matching domain);
     * Google records the domain when the admin email is inside it. Changing
     * the tenant or admin email clears it.
     */
    public static function consented(array $connection): bool
    {
        $consented = strtolower((string) ($connection['consented_tenant'] ?? ''));
        $tenant_ref = strtolower((string) ($connection['tenant_ref'] ?? ''));

        if ($consented === '' || $tenant_ref === '') {
            return false;
        }

        if (($connection['provider'] ?? '') === 'Microsoft') {
            if (self::is_guid($consented)) {
                return !self::is_guid($tenant_ref) || $consented === $tenant_ref;
            }

            return !self::is_guid($tenant_ref) && $consented === $tenant_ref;
        }

        return $consented === $tenant_ref;
    }

    /**
     * Whether another live connection, in any firm, already reads this
     * directory. One directory may feed only one connection.
     */
    public function tenant_in_use(string $provider, string $tenant_ref, int $except_id): bool
    {
        $where = array(
            'provider' => $provider,
            'tenant_ref' => strtolower($tenant_ref),
            'consented' => strtolower($tenant_ref),
            'except_id' => $except_id
        );
        $sql = "SELECT id FROM training_directory_connections
                WHERE provider = :provider and (LOWER(tenant_ref) = :tenant_ref or LOWER(COALESCE(consented_tenant, '')) = :consented)
                  and deleted = 0 and connection_status <> 'Disconnected' and id <> :except_id
                LIMIT 1";

        return count(parent::select($sql, $where)) > 0;
    }

    /**
     * Records a Microsoft admin consent that came back to the directory page.
     * The state must be the one issued for a live Microsoft connection of this
     * firm; when the connection names a tenant ID the returned tenant must be
     * that ID. The state is replaced so a consent link works once. Returns
     * array(error, connection id).
     */
    public function record_consent(int $company_id, string $state, string $tenant, int $by): array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $state)) {
            return array('This approval link is not valid. Copy a new link from the connection.', 0);
        }

        $where = array(
            'company_id' => $company_id,
            'state_token' => $state
        );
        $sql = "SELECT * FROM training_directory_connections
                WHERE company_id = :company_id and state_token = :state_token and provider = 'Microsoft'
                  and deleted = 0 and connection_status <> 'Disconnected'";
        $rows = parent::select($sql, $where);

        if (count($rows) !== 1 || !hash_equals((string) $rows[0]['state_token'], $state)) {
            return array('This approval does not match a connection of this firm. Copy a new link from the connection.', 0);
        }

        $connection = $rows[0];
        $tenant = strtolower(trim($tenant));
        $tenant_ref = strtolower((string) $connection['tenant_ref']);

        if (!self::is_guid($tenant)) {
            return array('Microsoft did not say which tenant approved the connection.', 0);
        }

        if (self::is_guid($tenant_ref) && $tenant !== $tenant_ref) {
            return array('The approval came from a different tenant than this connection names. Nothing was changed.', 0);
        }

        if ($this->tenant_in_use('Microsoft', $tenant, (int) $connection['id']) || $this->tenant_in_use('Microsoft', $tenant_ref, (int) $connection['id'])) {
            return array('Another connection already reads this directory. Nothing was changed.', 0);
        }

        $data = array(
            'consented_tenant' => $tenant,
            'state_token' => bin2hex(random_bytes(32)),
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $update_where = array(
            'id' => (int) $connection['id'],
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $update_where);
        $this->training->history($company_id, (int) $connection['client_id'], 'directory_connection', (int) $connection['id'], 'Admin Consent Recorded', array(
            'tenant' => $tenant_ref,
            'tenant_id' => $tenant
        ), $by);

        return array('', (int) $connection['id']);
    }

    public function admin_email(array $connection): string
    {
        $stored = (string) ($connection['admin_subject_enc'] ?? '');

        if (strpos($stored, 'v1:') === 0) {
            return self::decrypt_legacy($stored);
        }

        return $stored;
    }

    /** The cached access token as array(token, expires_unix), or array('', 0). */
    public function cached_token(array $connection): array
    {
        $stored = (string) ($connection['access_token_enc'] ?? '');
        $expires = strtotime((string) ($connection['token_expires_at'] ?? ''));

        if ($stored === '' || $expires === false) {
            return array('', 0);
        }

        if (strpos($stored, 'v1:') === 0) {
            $stored = self::decrypt_legacy($stored);
            if ($stored === '') {
                return array('', 0);
            }
        }

        return array($stored, (int) $expires);
    }

    /** Decrypts a legacy TrainingCrypto v1: value when the key is still in app.ini; '' otherwise. */
    private static function decrypt_legacy(string $stored): string
    {
        $config = Main::get_config();
        $encoded = (string) ($config['global']['training_encryption_key'] ?? '');

        if ($encoded === '') {
            return '';
        }

        $key = base64_decode($encoded, true);

        if ($key === false || strlen($key) !== 32) {
            return '';
        }

        $raw = base64_decode(substr($stored, 3), true);

        if ($raw === false || strlen($raw) < 29) {
            return '';
        }

        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        return $plain === false ? '' : $plain;
    }

    public function store_token(int $company_id, int $connection_id, string $token, int $expires_at): void
    {
        $data = array(
            'access_token_enc' => $token,
            'token_expires_at' => date('Y-m-d H:i:s', $expires_at)
        );
        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function set_connection_status(int $company_id, array $connection, string $status, string $error, string $action, int $by): void
    {
        $data = array(
            'connection_status' => $status,
            'last_error' => mb_substr($error, 0, 1000),
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );

        if ($status === 'Disconnected') {
            $data['access_token_enc'] = null;
            $data['token_expires_at'] = null;
        }

        $where = array(
            'id' => (int) $connection['id'],
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $where);
        $this->training->history($company_id, (int) $connection['client_id'], 'directory_connection', (int) $connection['id'], $action, array(
            'from' => $connection['connection_status'],
            'to' => $status,
            'error' => $error
        ), $by);
    }

    public function acquire_sync_lock(int $connection_id): bool
    {
        $rows = parent::select("SELECT GET_LOCK(:lock_name, 0) AS got", array(
            'lock_name' => 'ciso_training_dir_sync_'.$connection_id
        ));

        return count($rows) === 1 && (int) $rows[0]['got'] === 1;
    }

    public function release_sync_lock(int $connection_id): void
    {
        parent::select("SELECT RELEASE_LOCK(:lock_name) AS released", array(
            'lock_name' => 'ciso_training_dir_sync_'.$connection_id
        ));
    }

    public function record_sync(int $company_id, array $connection, string $run, string $sync_status, string $error, array $summary, int $by): void
    {
        $data = array(
            'last_sync_at' => TrainingModel::now(),
            'last_sync_status' => mb_substr($sync_status, 0, 40),
            'last_error' => mb_substr($error, 0, 1000),
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );

        if ($error === '') {
            $data['connection_status'] = 'Connected';
        } elseif ($connection['connection_status'] === 'Connected') {
            $data['connection_status'] = 'Error';
        }

        $where = array(
            'id' => (int) $connection['id'],
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $where);
        $this->training->history($company_id, (int) $connection['client_id'], 'directory_connection', (int) $connection['id'], $error === '' ? 'Synced' : 'Sync Failed', array_merge(array(
            'run' => $run,
            'error' => $error
        ), $summary), $by);
    }

    /* ---------- Learners ---------- */

    public function client_learners(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT id, user_id, first_name, last_name, email, department, job_title, learner_source,
                       directory_connection_id, directory_id, learner_status, removed_reason
                FROM training_learners
                WHERE company_id = :company_id and client_id = :client_id";

        return parent::select($sql, $where);
    }

    /**
     * Writes directory values onto a learner: link fields and any changed
     * name, email, department or job title. A Learner-role account follows an
     * email change when no other account uses the new address. Returns notes
     * about anything left unchanged.
     */
    public function apply_directory_fields(int $company_id, int $client_id, array $learner, array $fields, int $by): array
    {
        $notes = array();
        $data = array();

        foreach ($fields as $key => $value) {
            $data[$key] = $value;
        }

        if (isset($data['email'])) {
            $where = array(
                'company_id' => $company_id,
                'client_id' => $client_id,
                'email' => $data['email'],
                'id' => (int) $learner['id']
            );
            $sql = "SELECT id FROM training_learners WHERE company_id = :company_id and client_id = :client_id and email = :email and id <> :id";

            if (count(parent::select($sql, $where)) > 0) {
                unset($data['email']);
                $notes[] = 'Email not changed: another learner in this client uses it.';
            }
        }

        if (count($data) === 0) {
            return $notes;
        }

        $data['updated_by'] = $by;
        $data['date_updated'] = TrainingModel::now();
        $where = array(
            'id' => (int) $learner['id'],
            'company_id' => $company_id
        );
        parent::update('training_learners', $data, 'id = :id and company_id = :company_id', $where);

        if (isset($data['email']) && (int) $learner['user_id'] > 0) {
            $notes = array_merge($notes, $this->follow_account_email($company_id, (int) $learner['user_id'], (string) $data['email'], $by));
        }

        return $notes;
    }

    private function follow_account_email(int $company_id, int $user_id, string $email, int $by): array
    {
        $where = array(
            'user_email' => $email,
            'u_name' => $email,
            'user_id' => $user_id
        );
        $sql = "SELECT user_id FROM user_accounts WHERE (user_email = :user_email or u_name = :u_name) and user_id <> :user_id and deleted = 0";

        if (count(parent::select($sql, $where)) > 0) {
            return array('Sign-in email not changed: another account uses it.');
        }

        $data = array(
            'user_email' => $email,
            'u_name' => $email,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'target_user_id' => $user_id,
            'target_company_id' => $company_id,
            'learner_role_id' => TrainingAccess::LEARNER_ROLE_ID
        );
        $count = parent::update('user_accounts', $data, "user_id = :target_user_id and company_id = :target_company_id and role_id = :learner_role_id and user_type = 'staff' and deleted = 0", $where);

        return $count > 0 ? array() : array('Sign-in email not changed: the learner signs in with their own account.');
    }

    /* ---------- Changes ---------- */

    public function add_change(int $company_id, int $client_id, int $connection_id, string $run, int $learner_id, string $directory_id, string $type, string $status, array $details): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'connection_id' => $connection_id,
            'sync_run' => $run,
            'learner_id' => $learner_id > 0 ? $learner_id : null,
            'directory_id' => mb_substr($directory_id, 0, 255),
            'change_type' => $type,
            'change_status' => $status,
            'details' => json_encode($details),
            'date_created' => TrainingModel::now()
        );

        return (int) parent::insert('training_directory_changes', $data);
    }

    public function get_change(int $change_id, int $company_id)
    {
        $where = array(
            'id' => $change_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_directory_changes WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function held_changes(int $company_id, int $connection_id = 0): array
    {
        $where = array(
            'company_id' => $company_id,
            'connection_a' => $connection_id,
            'connection_b' => $connection_id
        );
        $sql = "SELECT h.id, h.connection_id, h.client_id, h.sync_run, h.learner_id, h.directory_id, h.details, h.date_created,
                       c.provider, COALESCE(l.first_name, '') AS first_name, COALESCE(l.last_name, '') AS last_name,
                       COALESCE(l.email, '') AS email
                FROM training_directory_changes h
                JOIN training_directory_connections c ON c.id = h.connection_id and c.company_id = h.company_id
                LEFT JOIN training_learners l ON l.id = h.learner_id and l.company_id = h.company_id
                WHERE h.company_id = :company_id and h.change_status = 'Held' and (:connection_a = 0 or h.connection_id = :connection_b)
                ORDER BY h.id";

        return parent::select($sql, $where);
    }

    public function recent_changes(int $company_id, int $limit): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT h.id, h.connection_id, h.client_id, h.sync_run, h.learner_id, h.directory_id, h.change_type, h.change_status,
                       h.details, h.date_created, h.decided_at, c.provider,
                       COALESCE(l.first_name, '') AS first_name, COALESCE(l.last_name, '') AS last_name,
                       CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) AS decided_by_name
                FROM training_directory_changes h
                JOIN training_directory_connections c ON c.id = h.connection_id and c.company_id = h.company_id
                LEFT JOIN training_learners l ON l.id = h.learner_id and l.company_id = h.company_id
                LEFT JOIN user_accounts u ON u.user_id = h.decided_by
                WHERE h.company_id = :company_id
                ORDER BY h.id DESC
                LIMIT ".max(1, min(500, $limit));

        return parent::select($sql, $where);
    }

    public function decide_change(int $company_id, array $change, string $status, array $extra, int $by): void
    {
        $details = json_decode((string) $change['details'], true);
        $details = is_array($details) ? array_merge($details, $extra) : $extra;
        $data = array(
            'change_status' => $status,
            'details' => json_encode($details),
            'decided_by' => $by > 0 ? $by : null,
            'decided_at' => TrainingModel::now()
        );
        $where = array(
            'id' => (int) $change['id'],
            'company_id' => $company_id
        );
        parent::update('training_directory_changes', $data, "id = :id and company_id = :company_id and change_status = 'Held'", $where);
    }
}
