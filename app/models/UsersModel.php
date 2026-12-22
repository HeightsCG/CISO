<?php
class UsersModel extends Model {
    /** user_roles.id of the old Learner role. Leftover Learner accounts from the old Training build stay hidden until the training schema change removes them. */
    const LEARNER_ROLE_ID = 4;

    /**
     * A user belongs to one company. For staff that is their firm; for a client
     * portal account it is the client company, whose parent is the firm. Reads
     * hand back company_id as the firm and client_id as the client company so
     * every caller keeps scoping by firm.
     */
    const FIRM_ID = "CAST(IF(u.user_type = 'portal', uc.parent_company_id, u.company_id) AS UNSIGNED)";

    const CLIENT_ID = "CAST(IF(u.user_type = 'portal', u.company_id, 0) AS UNSIGNED)";

    public function __construct(){
        parent::__construct();
    }

    public function get_profile($user_id)
    {
        $where = array(
            'user_id' => $user_id
        );
        $sql = "SELECT
                    u.user_id,
                    u.u_name,
                    u.user_email,
                    u.first_name,
                    u.last_name,
                    u.user_status,
                    u.date_created,
                    DATE_FORMAT(u.date_created, df.sql_format) AS date_created_display,
                    c.company_name,
                    r.role_name
                FROM
                    user_accounts u
                    LEFT JOIN companies c ON c.id = u.company_id and c.deleted = 0
                    LEFT JOIN companies f ON f.id = IF(u.user_type = 'portal', c.parent_company_id, u.company_id)
                    LEFT JOIN date_formats df ON df.id = f.date_format_id
                    LEFT JOIN user_roles r ON r.id = u.role_id and r.deleted = 0
                WHERE
                    u.user_id = :user_id
                    and
                    u.deleted = 0";
        return parent::select($sql, $where);
    }

    public function get_users_by_company($company_id)
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT
                    u.user_id,
                    u.u_name,
                    u.user_email,
                    u.first_name,
                    u.last_name,
                    u.user_status,
                    u.reset_pw,
                    u.role_id,
                    u.user_type,
                    ".self::CLIENT_ID." AS client_id,
                    u.bill_rate_cents,
                    u.global_admin,
                    IF(u.user_type = 'portal', uc.company_name, NULL) AS client_name,
                    u.date_created,
                    DATE_FORMAT(u.date_created, df.sql_format) AS date_created_display,
                    r.role_name
                FROM
                    user_accounts u
                    JOIN companies uc ON uc.id = u.company_id
                    JOIN companies c ON c.id = ".self::FIRM_ID."
                    JOIN date_formats df ON df.id = c.date_format_id
                    LEFT JOIN user_roles r ON r.id = u.role_id and r.deleted = 0
                WHERE
                    c.id = :company_id
                    and
                    u.role_id <> ".self::LEARNER_ROLE_ID."
                    and
                    u.deleted = 0
                ORDER BY
                    u.first_name,
                    u.last_name";
        return parent::select($sql, $where);
    }

    public function count_users($company_id)
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT COUNT(*) AS total
                FROM 
                    user_accounts
                WHERE 
                    company_id = :company_id 
                    and 
                    user_type = 'staff' 
                    and 
                    role_id <> ".self::LEARNER_ROLE_ID."
                    and 
                    deleted = 0";
        $rows = parent::select($sql, $where);

        return (int) ($rows[0]['total'] ?? 0);
    }

    public function get_all_users()
    {
        $sql = "SELECT
                    u.user_id,
                    ".self::FIRM_ID." AS company_id,
                    u.u_name,
                    u.user_email,
                    u.first_name,
                    u.last_name,
                    u.user_status,
                    u.reset_pw,
                    u.role_id,
                    u.user_type,
                    ".self::CLIENT_ID." AS client_id,
                    u.global_admin,
                    u.bill_rate_cents,
                    c.company_name,
                    IF(u.user_type = 'portal', uc.company_name, NULL) AS client_name,
                    u.date_created,
                    DATE_FORMAT(u.date_created, df.sql_format) AS date_created_display,
                    r.role_name
                FROM
                    user_accounts u
                    JOIN companies uc ON uc.id = u.company_id
                    JOIN companies c ON c.id = ".self::FIRM_ID."
                    JOIN date_formats df ON df.id = c.date_format_id
                    LEFT JOIN user_roles r ON r.id = u.role_id and r.deleted = 0
                WHERE
                    u.deleted = 0
                ORDER BY
                    c.company_name,
                    u.first_name,
                    u.last_name";
        return parent::select($sql);
    }

    /**
     * One account by id with no company predicate, for the global admin actions.
     * Named columns rather than u.*, so the password hash and reset token cannot
     * reach a caller that echoes the row.
     */
    public function get_any_user($user_id)
    {
        $where = array(
            'user_id' => $user_id
        );
        $sql = "SELECT
                    u.user_id,
                    ".self::FIRM_ID." AS company_id,
                    u.u_name,
                    u.user_email,
                    u.first_name,
                    u.last_name,
                    u.user_status,
                    u.role_id,
                    u.user_type,
                    ".self::CLIENT_ID." AS client_id,
                    u.global_admin
                FROM
                    user_accounts u
                    LEFT JOIN companies uc ON uc.id = u.company_id
                WHERE
                    u.user_id = :user_id
                    and
                    u.deleted = 0";
        return parent::select($sql, $where);
    }

    /**
     * Set apart from update_user because that method is shared with the per-company
     * users page, which must never be able to write this column.
     */
    public function set_global_admin($user_id, $global_admin)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'global_admin' => $global_admin,
            'updated_by' => Session::get('user_id'),
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    /** The hourly rate time is billed at for this user; null clears it. */
    public function set_bill_rate($user_id, $bill_rate_cents)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'bill_rate_cents' => $bill_rate_cents,
            'updated_by' => Session::get('user_id'),
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    public function check_email($user_email, $exclude_user_id = 0)
    {

        $where_text = '';

        $where = array(
            'user_email' => $user_email,
        );

        if ($exclude_user_id > 0) {
            $where['exclude_user_id'] = $exclude_user_id;
            $where_text = ' and u.user_id != :exclude_user_id';
        }

        $sql = "SELECT
                    u.user_id
                FROM
                    user_accounts u
                WHERE
                    u.user_email = :user_email
                    and
                    u.deleted = 0" . $where_text;
        return parent::select($sql, $where);
    }

    public function check_username($u_name, $exclude_user_id = 0)
    {

        $where_text = '';

        $where = array(
            'u_name' => $u_name,
        );

        if ($exclude_user_id > 0) {
            $where['exclude_user_id'] = $exclude_user_id;
            $where_text = ' and u.user_id != :exclude_user_id';
        }

        $sql = "SELECT
                    u.user_id
                FROM
                    user_accounts u
                WHERE
                    u.u_name = :u_name
                    and
                    u.deleted = 0" . $where_text;
        return parent::select($sql, $where);
    }

    public function update_profile($user_id, $first_name, $last_name, $u_name, $user_email)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'first_name' => $first_name,
            'last_name' => $last_name,
            'u_name' => $u_name,
            'user_email' => $user_email,
            'updated_by' => Session::get('user_id'),
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    public function get_user_by_username($u_name)
    {
        $where = array(
            'u_name' => $u_name
        );
        $sql = "SELECT
                    u.*,
                    ".self::FIRM_ID." AS company_id,
                    ".self::CLIENT_ID." AS client_id
                FROM
                    user_accounts u
                    LEFT JOIN companies uc ON uc.id = u.company_id
                WHERE
                    u.u_name = :u_name
                    and
                    u.deleted = 0";
        return parent::select($sql, $where);
    }

    public function get_user_by_email($user_email)
    {
        $where = array(
            'user_email' => $user_email
        );
        $sql = "SELECT
                    u.*,
                    ".self::FIRM_ID." AS company_id,
                    ".self::CLIENT_ID." AS client_id
                FROM
                    user_accounts u
                    LEFT JOIN companies uc ON uc.id = u.company_id
                WHERE
                    u.user_email = :user_email
                    and
                    u.deleted = 0";
        return parent::select($sql, $where);
    }

    public function get_user_by_id($user_id)
    {
        $where = array(
            'user_id' => $user_id
        );
        $sql = "SELECT
                    u.*,
                    ".self::FIRM_ID." AS company_id,
                    ".self::CLIENT_ID." AS client_id
                FROM
                    user_accounts u
                    LEFT JOIN companies uc ON uc.id = u.company_id
                WHERE
                    u.user_id = :user_id
                    and
                    u.deleted = 0";
        return parent::select($sql, $where);
    }

    /**
     * What the session is allowed to keep trusting, read fresh on every request.
     * A missing row means the account was deleted.
     */
    public function get_session_state($user_id)
    {
        $where = array(
            'user_id' => $user_id
        );
        $sql = "SELECT
                    u.user_id,
                    ".self::FIRM_ID." AS company_id,
                    u.role_id,
                    u.user_type,
                    ".self::CLIENT_ID." AS client_id,
                    u.global_admin,
                    u.user_status,
                    u.reset_pw,
                    c.deleted AS company_deleted,
                    IF(u.user_type = 'portal' AND uc.parent_company_id > 0, uc.deleted, NULL) AS client_deleted
                FROM
                    user_accounts u
                    LEFT JOIN companies uc ON uc.id = u.company_id
                    LEFT JOIN companies c ON c.id = ".self::FIRM_ID." AND c.parent_company_id = 0
                WHERE
                    u.user_id = :user_id
                    and
                    u.deleted = 0";
        return parent::select($sql, $where);
    }

    /** Disable every portal account belonging to a client that is being removed. */
    public function disable_client_users($client_id)
    {
        $where = array(
            'client_id' => $client_id
        );
        $data = array(
            'user_status' => 'Disabled',
            'updated_by' => Session::get('user_id'),
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('user_accounts', $data, "company_id = :client_id and user_type = 'portal'", $where);
    }

    public function get_user_by_reset_token($raw_token)
    {
        $where = array(
            'reset_token' => hash('sha256', (string) $raw_token),
            'reset_token_expires' => date('Y-m-d H:i:s')
        );
        $sql = "SELECT
                    u.*,
                    ".self::FIRM_ID." AS company_id,
                    ".self::CLIENT_ID." AS client_id
                FROM
                    user_accounts u
                    LEFT JOIN companies uc ON uc.id = u.company_id
                WHERE
                    u.reset_token = :reset_token
                    and
                    u.reset_token_expires > :reset_token_expires
                    and
                    u.deleted = 0";
        return parent::select($sql, $where);
    }

    public function set_reset_token($user_id)
    {
        $where = array(
            'user_id' => $user_id
        );
        $raw_token = bin2hex(random_bytes(32));
        $data = array(
            'reset_token'         => hash('sha256', $raw_token),
            'reset_token_expires' => date('Y-m-d H:i:s', strtotime('+1 hour')),
            'date_updated'        => date('Y-m-d H:i:s'),
            'updated_by'          => Session::get('user_id')
        );
        parent::update('user_accounts', $data, 'user_id = :user_id', $where);
        return $raw_token;
    }

    public function change_password($user_id, $p_word){
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'p_word'              => password_hash($p_word, PASSWORD_DEFAULT),
            'reset_pw'            => 0,
            'reset_token'         => null,
            'reset_token_expires' => null,
            'password_changed_at' => date('Y-m-d H:i:s'),
            'updated_by'          => Session::get('user_id'),
            'date_updated'        => date('Y-m-d H:i:s')
        );
        parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    /**
     * Record the outcome of a failed sign-in for the account-lockout policy.
     * $locked_until is a datetime string once the attempt count has crossed the
     * company's threshold, or null while it is still below it. No updated_by is
     * written because there is no authenticated user during a failed sign-in.
     */
    public function set_login_failure($user_id, $failed_login_count, $locked_until)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'failed_login_count' => (int) $failed_login_count,
            'last_failed_login'  => date('Y-m-d H:i:s'),
            'locked_until'       => $locked_until
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    /** Clear the lockout counters after a successful sign-in. */
    public function clear_login_failures($user_id)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'failed_login_count' => 0,
            'locked_until'       => null
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    /** Failures one name may have inside the window before it is refused. */
    const THROTTLE_IDENTIFIER_LIMIT = 5;

    /** Failures one address may have inside the window before it is refused. */
    const THROTTLE_IP_LIMIT = 20;

    const THROTTLE_WINDOW_MINUTES = 15;

    /**
     * The name a throttle row is kept under: decoded, trimmed and lower-cased,
     * so the same account typed two ways shares one counter.
     */
    public static function throttle_identifier($raw)
    {
        return mb_substr(mb_strtolower(trim(html_entity_decode((string) $raw, ENT_QUOTES, 'UTF-8'))), 0, 255);
    }

    /** Whether either counter has reached its limit. */
    public static function throttle_blocks($identifier_count, $ip_count)
    {
        return (int) $identifier_count >= self::THROTTLE_IDENTIFIER_LIMIT
            || (int) $ip_count >= self::THROTTLE_IP_LIMIT;
    }

    /**
     * Whether a sign-in or reset request from this address for this name is
     * refused. It does not look at user_accounts, so a name with no account is
     * throttled exactly like a real one and the refusal reveals nothing.
     */
    public function is_throttled($throttle_scope, $throttle_ip, $throttle_identifier)
    {
        $where = array(
            'scope_a' => $throttle_scope,
            'identifier' => self::throttle_identifier($throttle_identifier),
            'cutoff_a' => date('Y-m-d H:i:s', time() - self::THROTTLE_WINDOW_MINUTES * 60),
            'scope_b' => $throttle_scope,
            'ip' => (string) $throttle_ip,
            'cutoff_b' => date('Y-m-d H:i:s', time() - self::THROTTLE_WINDOW_MINUTES * 60)
        );
        $sql = "SELECT
                    (SELECT COUNT(*) FROM login_throttle t WHERE t.throttle_scope = :scope_a and t.throttle_identifier = :identifier and t.date_created > :cutoff_a) AS identifier_count,
                    (SELECT COUNT(*) FROM login_throttle t WHERE t.throttle_scope = :scope_b and t.throttle_ip = :ip and t.date_created > :cutoff_b) AS ip_count";
        $rows = parent::select($sql, $where);

        if (!is_array($rows) || count($rows) !== 1) {
            return false;
        }

        return self::throttle_blocks($rows[0]['identifier_count'], ($throttle_ip === '' ? 0 : $rows[0]['ip_count']));
    }

    /** Count one failure, and drop rows too old to matter to any window. */
    public function add_throttle_failure($throttle_scope, $throttle_ip, $throttle_identifier)
    {
        parent::delete_all(
            'login_throttle',
            'date_created < :cutoff',
            array(
                'cutoff' => date('Y-m-d H:i:s', time() - 86400)
            )
        );

        $data = array(
            'throttle_scope' => $throttle_scope,
            'throttle_ip' => (string) $throttle_ip,
            'throttle_identifier' => self::throttle_identifier($throttle_identifier),
            'date_created' => date('Y-m-d H:i:s')
        );
        return parent::insert('login_throttle', $data);
    }

    /** A completed sign-in wipes that name's failures; the address keeps its count. */
    public function clear_throttle_failures($throttle_scope, $throttle_identifier)
    {
        return parent::delete_all(
            'login_throttle',
            'throttle_scope = :throttle_scope and throttle_identifier = :throttle_identifier',
            array(
                'throttle_scope' => $throttle_scope,
                'throttle_identifier' => self::throttle_identifier($throttle_identifier)
            )
        );
    }

    /** Force this account through the reset screen on its next request. */
    public function flag_password_reset($user_id)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'reset_pw' => 1
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    public function set_mfa_totp($user_id, $mfa_totp_secret, $mfa_totp_last_step)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'mfa_totp_secret' => $mfa_totp_secret,
            'mfa_totp_last_step' => $mfa_totp_last_step
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    public function set_mfa_email_code($user_id, $raw_code)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'mfa_email_code' => hash('sha256', (string) $raw_code),
            'mfa_email_expires' => date('Y-m-d H:i:s', time() + 600),
            'mfa_email_sent_at' => date('Y-m-d H:i:s')
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    public function clear_mfa_email_code($user_id)
    {
        $where = array(
            'user_id' => $user_id
        );
        $data = array(
            'mfa_email_code' => null,
            'mfa_email_expires' => null
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id', $where);
    }

    public function get_roles()
    {
        $sql = "SELECT 
                    r.id, 
                    r.role_name
                FROM 
                    user_roles r
                WHERE 
                    r.deleted = 0
                    and
                    r.id <> ".self::LEARNER_ROLE_ID."
                ORDER BY 
                    r.role_name";
        return parent::select($sql);
    }

    public function get_company_user($user_id, $company_id)
    {
        $where = array(
            'user_id' => $user_id,
            'company_id' => $company_id
        );
        $sql = "SELECT
                    u.user_id,
                    ".self::FIRM_ID." AS company_id,
                    u.role_id,
                    u.u_name,
                    u.user_email,
                    u.first_name,
                    u.last_name,
                    u.user_status,
                    u.reset_pw,
                    u.user_type,
                    ".self::CLIENT_ID." AS client_id,
                    u.global_admin,
                    DATE_FORMAT(u.date_created, df.sql_format) AS date_created_display
                FROM
                    user_accounts u
                    JOIN companies uc ON uc.id = u.company_id
                    JOIN companies c ON c.id = ".self::FIRM_ID."
                    JOIN date_formats df ON df.id = c.date_format_id
                WHERE
                    u.user_id = :user_id
                    and
                    c.id = :company_id
                    and
                    u.deleted = 0";
        return parent::select($sql, $where);
    }

    public function update_user($user_id, $company_id, $role_id, $first_name, $last_name, $u_name, $user_email, $user_status, $user_type, $client_id)
    {
        $where = array(
            'user_id' => $user_id,
            'scope_firm_id' => $company_id,
            'scope_parent_id' => $company_id
        );
        $data = array(
            'company_id' => ($user_type === 'portal' ? $client_id : $company_id),
            'role_id' => $role_id,
            'user_type' => $user_type,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'u_name' => $u_name,
            'user_email' => $user_email,
            'user_status' => $user_status,
            'updated_by' => Session::get('user_id'),
            'date_updated' => date('Y-m-d H:i:s'),
        );
        return parent::update('user_accounts', $data, 'user_id = :user_id and (company_id = :scope_firm_id OR company_id IN (SELECT id FROM companies WHERE parent_company_id = :scope_parent_id))', $where);
    }

    public function delete_user($user_id, $company_id)
    {
        $params = array(
            'user_id' => $user_id,
            'scope_firm_id' => $company_id,
            'scope_parent_id' => $company_id,
            'updated_by' => Session::get('user_id'),
            'date_updated' => date('Y-m-d H:i:s')
        );
        $sql = "UPDATE
                    user_accounts
                SET
                    deleted = 1,
                    user_status = 'Disabled',
                    u_name = CONCAT('removed.', user_id, '.', u_name),
                    user_email = CONCAT('removed.', user_id, '.', user_email),
                    reset_token = NULL,
                    reset_token_expires = NULL,
                    updated_by = :updated_by,
                    date_updated = :date_updated
                WHERE
                    user_id = :user_id
                    and
                    (company_id = :scope_firm_id OR company_id IN (SELECT id FROM companies WHERE parent_company_id = :scope_parent_id))
                    and
                    deleted = 0";
        return parent::sql($sql, $params);
    }

    public function global_update_user($user_id, $company_id, $role_id, $first_name, $last_name, $u_name, $user_email, $user_status, $user_type, $client_id, $global_admin, $bill_rate_cents)
    {
        $where = array(
            'target_user_id' => $user_id
        );
        $data = array(
            'company_id' => ($user_type === 'portal' ? $client_id : $company_id),
            'role_id' => $role_id,
            'user_type' => $user_type,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'u_name' => $u_name,
            'user_email' => $user_email,
            'user_status' => $user_status,
            'global_admin' => $global_admin,
            'bill_rate_cents' => $bill_rate_cents,
            'updated_by' => Session::get('user_id'),
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('user_accounts', $data, 'user_id = :target_user_id and deleted = 0', $where);
    }

    public function count_other_active_admins($company_id, $exclude_user_id)
    {
        $where = array(
            'company_id' => $company_id,
            'exclude_user_id' => $exclude_user_id,
            'admin_role_id' => ApiController::ADMIN_ROLE_ID
        );
        $sql = "SELECT COUNT(*) AS total
                FROM
                    user_accounts
                WHERE
                    company_id = :company_id
                    and
                    user_id != :exclude_user_id
                    and
                    user_type = 'staff'
                    and
                    role_id = :admin_role_id
                    and
                    user_status = 'Active'
                    and
                    deleted = 0";
        $rows = parent::select($sql, $where);

        return (int) ($rows[0]['total'] ?? 0);
    }

    public function staff_role_ids()
    {
        $ids = array();

        foreach ($this->get_roles() as $role) {
            if ((int) $role['id'] !== ApiController::CLIENT_ROLE_ID) {
                $ids[] = (int) $role['id'];
            }
        }

        return $ids;
    }

    public function add_user($company_id, $role_id, $first_name, $last_name, $u_name, $user_email, $user_status, $user_type, $client_id)
    {
        $data = array(
            'company_id' => ($user_type === 'portal' ? $client_id : $company_id),
            'role_id' => $role_id,
            'user_type' => $user_type,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'u_name' => $u_name,
            'user_email' => $user_email,
            'user_status' => $user_status,
            'p_word' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            'reset_pw' => 1,
            'created_by' => Session::get('user_id'),
            'updated_by' => Session::get('user_id'),
            'date_created' => date('Y-m-d H:i:s'),
            'date_updated' => date('Y-m-d H:i:s'),
            'deleted' => 0
        );
        return parent::insert('user_accounts', $data);
    }

}
