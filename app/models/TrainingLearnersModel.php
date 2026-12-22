<?php
/**
 * Learners, their sign-in accounts, CSV import, enrollment, and the learner's
 * own assignments and results. Every method takes the firm id and scopes by
 * it; client id 0 is the firm's own team. The four result tables
 * (training_completions, training_quiz_attempts, training_exercise_results,
 * training_signoffs) are only ever inserted into here.
 */
class TrainingLearnersModel extends Model
{
    const STATUSES = array(
        'Active',
        'Paused',
        'Removed'
    );

    const CSV_COLUMNS = array(
        'first_name',
        'last_name',
        'email',
        'department',
        'job_title',
        'manager_email',
        'is_manager'
    );

    const INVITE_DAYS = 7;

    private $training;

    public function __construct()
    {
        parent::__construct();
        $this->training = new TrainingModel();
    }

    /* ---------- Clients and learners ---------- */

    /** The firm's own team first, then its clients by name. */
    public function client_choices(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT id, company_name
                FROM companies
                WHERE parent_company_id = :company_id and deleted = 0
                ORDER BY company_name";
        $out = array(
            array(
                'id' => 0,
                'name' => 'Own Team'
            )
        );

        foreach (parent::select($sql, $where) as $row) {
            $out[] = array(
                'id' => (int) $row['id'],
                'name' => $row['company_name']
            );
        }

        return $out;
    }

    public function list_learners(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT l.id, l.first_name, l.last_name, l.email, l.department, l.job_title, l.is_manager,
                       l.learner_status, l.learner_source, l.user_id, l.manager_learner_id,
                       CONCAT(m.first_name, ' ', m.last_name) AS manager_name,
                       (SELECT COUNT(*) FROM training_enrollments e
                         WHERE e.learner_id = l.id and e.company_id = l.company_id and e.enrollment_status <> 'Removed') AS program_count
                FROM training_learners l
                LEFT JOIN training_learners m ON m.id = l.manager_learner_id and m.company_id = l.company_id
                WHERE l.company_id = :company_id and l.client_id = :client_id
                ORDER BY l.last_name, l.first_name";

        return parent::select($sql, $where);
    }

    public function get_learner(int $learner_id, int $company_id)
    {
        $where = array(
            'id' => $learner_id,
            'company_id' => $company_id
        );
        $sql = "SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) AS manager_name,
                       u.role_id AS account_role_id, u.user_type AS account_type, u.user_status AS account_status,
                       u.reset_pw AS account_reset_pw
                FROM training_learners l
                LEFT JOIN training_learners m ON m.id = l.manager_learner_id and m.company_id = l.company_id
                LEFT JOIN user_accounts u ON u.user_id = l.user_id and u.deleted = 0
                WHERE l.id = :id and l.company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function learner_by_email(int $company_id, int $client_id, string $email)
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'email' => $email
        );
        $sql = "SELECT * FROM training_learners WHERE company_id = :company_id and client_id = :client_id and email = :email";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Learners who may be chosen as someone's manager in this client. */
    public function manager_choices(int $company_id, int $client_id, int $exclude_id = 0): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'exclude_id' => $exclude_id
        );
        $sql = "SELECT id, first_name, last_name, email, is_manager
                FROM training_learners
                WHERE company_id = :company_id and client_id = :client_id and learner_status <> 'Removed' and id <> :exclude_id
                ORDER BY is_manager DESC, last_name, first_name";

        return parent::select($sql, $where);
    }

    public static function normalize_email(string $email): string
    {
        return strtolower(trim($email));
    }

    /** Field errors for one learner's details, empty when valid. */
    public static function field_error(string $first, string $last, string $email, string $department, string $job_title): string
    {
        if ($first === '' || $last === '') {
            return 'First and last name are required.';
        }

        if (mb_strlen($first) > 120 || mb_strlen($last) > 120) {
            return 'Names must be 120 characters or fewer.';
        }

        if ($email === '' || !EmailRules::is_valid_format($email) || mb_strlen($email) > 255) {
            return 'Enter a valid email address.';
        }

        if (mb_strlen($department) > 200 || mb_strlen($job_title) > 200) {
            return 'Department and job title must be 200 characters or fewer.';
        }

        return '';
    }

    /* ---------- Accounts ---------- */

    /**
     * How a learner with this email signs in. Returns array(error, user_id,
     * create): an existing account in the same firm is linked (a portal
     * contact only for its own client); an account in another firm is refused;
     * otherwise a Learner account is to be created.
     */
    public function resolve_account(int $company_id, int $client_id, string $email): array
    {
        $where = array(
            'user_email' => $email,
            'u_name' => $email
        );
        $sql = "SELECT u.user_id, u.user_type, u.role_id, u.company_id AS own_company_id,
                       CAST(IF(u.user_type = 'portal', uc.parent_company_id, u.company_id) AS UNSIGNED) AS firm_id,
                       CAST(IF(u.user_type = 'portal', u.company_id, 0) AS UNSIGNED) AS portal_client_id
                FROM user_accounts u
                LEFT JOIN companies uc ON uc.id = u.company_id
                WHERE (u.user_email = :user_email or u.u_name = :u_name) and u.deleted = 0";
        $rows = parent::select($sql, $where);

        if (count($rows) > 1) {
            return array('More than one account uses this email. Ask an admin to tidy the user accounts first.', 0, false);
        }

        if (count($rows) === 0) {
            return array('', 0, true);
        }

        $account = $rows[0];

        if ((int) $account['firm_id'] !== $company_id) {
            return array('This email belongs to an account outside your firm.', 0, false);
        }

        if ($account['user_type'] === 'portal' && (int) $account['portal_client_id'] !== $client_id) {
            return array('This email belongs to a portal contact of a different client.', 0, false);
        }

        return array('', (int) $account['user_id'], false);
    }

    /** A new Learner account with an unusable password; returns the user id. */
    public function create_learner_account(int $company_id, string $first, string $last, string $email, int $by): int
    {
        $now = TrainingModel::now();
        $data = array(
            'company_id' => $company_id,
            'role_id' => TrainingAccess::LEARNER_ROLE_ID,
            'user_type' => 'staff',
            'first_name' => $first,
            'last_name' => $last,
            'u_name' => $email,
            'user_email' => $email,
            'user_status' => 'Active',
            'p_word' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            'reset_pw' => 1,
            'global_admin' => 0,
            'created_by' => $by,
            'updated_by' => $by,
            'date_created' => $now,
            'date_updated' => $now,
            'deleted' => 0
        );

        return (int) parent::insert('user_accounts', $data);
    }

    /**
     * A password-set token stored the way UsersModel::set_reset_token stores it
     * (sha256 of the raw token), valid for INVITE_DAYS. Only for Learner-role
     * accounts of this firm: staff and portal accounts keep their own passwords.
     * Returns the raw token, or '' when the account is not a Learner account.
     */
    /**
     * A new set-password token for a Learner-role account. An account that
     * already set its password gets one only when $replace_password is true
     * (a firm admin with a recorded reason); otherwise ''.
     */
    public function issue_invite_token(int $company_id, int $user_id, bool $replace_password, int $by): string
    {
        $where = array(
            'user_id' => $user_id,
            'company_id' => $company_id,
            'role_id' => TrainingAccess::LEARNER_ROLE_ID
        );
        $sql = "SELECT user_id, reset_pw FROM user_accounts
                WHERE user_id = :user_id and company_id = :company_id and role_id = :role_id and user_type = 'staff' and deleted = 0";
        $rows = parent::select($sql, $where);

        if (count($rows) !== 1) {
            return '';
        }

        if ((int) $rows[0]['reset_pw'] !== 1 && !$replace_password) {
            return '';
        }

        $raw = bin2hex(random_bytes(32));
        $data = array(
            'reset_token' => hash('sha256', $raw),
            'reset_token_expires' => date('Y-m-d H:i:s', strtotime('+'.self::INVITE_DAYS.' days')),
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'target_user_id' => $user_id
        );
        parent::update('user_accounts', $data, 'user_id = :target_user_id', $where);

        return $raw;
    }

    public static function invite_url(string $raw_token): string
    {
        $config = Main::get_config();
        $env = (string) Main::get_environment();
        $base = rtrim((string) ($config[$env]['app_url'] ?? ''), '/');

        return ($base !== '' ? $base : Main::get_base_domain()).'/account/reset/token/'.$raw_token;
    }

    /** Learner-role accounts follow their learner records: disabled when no record is left in use. */
    private function sync_account_status(int $company_id, int $user_id, int $by): void
    {
        if ($user_id <= 0) {
            return;
        }

        $where = array(
            'user_id' => $user_id,
            'company_id' => $company_id
        );
        $sql = "SELECT COUNT(*) AS n FROM training_learners
                WHERE user_id = :user_id and company_id = :company_id and learner_status <> 'Removed'";
        $rows = parent::select($sql, $where);
        $status = ((int) $rows[0]['n'] > 0) ? 'Active' : 'Disabled';
        $data = array(
            'user_status' => $status,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'target_user_id' => $user_id,
            'target_company_id' => $company_id,
            'learner_role_id' => TrainingAccess::LEARNER_ROLE_ID
        );
        parent::update('user_accounts', $data, "user_id = :target_user_id and company_id = :target_company_id and role_id = :learner_role_id and user_type = 'staff' and deleted = 0", $where);
    }

    /* ---------- Save ---------- */

    /**
     * Adds a learner or updates one found by id or by email in the same client.
     * $fields: first_name, last_name, email, department, job_title,
     * manager_learner_id (0 = none), is_manager. Returns array(error,
     * learner_id, invite_token, created).
     */
    public function save_learner(int $company_id, int $client_id, int $learner_id, array $fields, string $source, int $by): array
    {
        $first = trim((string) $fields['first_name']);
        $last = trim((string) $fields['last_name']);
        $email = self::normalize_email((string) $fields['email']);
        $department = trim((string) $fields['department']);
        $job_title = trim((string) $fields['job_title']);
        $manager_id = (int) $fields['manager_learner_id'];
        $is_manager = !empty($fields['is_manager']) ? 1 : 0;
        $error = self::field_error($first, $last, $email, $department, $job_title);

        if ($error !== '') {
            return array($error, 0, '', false);
        }

        $existing = null;

        if ($learner_id > 0) {
            $existing = $this->get_learner($learner_id, $company_id);
            if ($existing === null || (int) $existing['client_id'] !== $client_id) {
                return array('Learner not found.', 0, '', false);
            }
            $clash = $this->learner_by_email($company_id, $client_id, $email);
            if ($clash !== null && (int) $clash['id'] !== $learner_id) {
                return array('Another learner in this client already uses that email.', 0, '', false);
            }
        } else {
            $existing = $this->learner_by_email($company_id, $client_id, $email);
        }

        if ($manager_id > 0) {
            $manager = $this->get_learner($manager_id, $company_id);
            if ($manager === null || (int) $manager['client_id'] !== $client_id || ($existing !== null && (int) $existing['id'] === $manager_id)) {
                return array('Choose a manager from this client.', 0, '', false);
            }
        }

        $user_id = $existing !== null ? (int) $existing['user_id'] : 0;
        $email_changed = $existing === null || self::normalize_email((string) $existing['email']) !== $email;
        $create_account = false;

        if ($email_changed || $user_id === 0) {
            list($account_error, $found_user, $create_account) = $this->resolve_account($company_id, $client_id, $email);
            if ($account_error !== '') {
                return array($account_error, 0, '', false);
            }
            if ($existing !== null && $user_id > 0 && $email_changed) {
                return array('This learner already has a sign-in. Their email is changed from their own profile.', 0, '', false);
            }
            $user_id = $found_user;
        }

        $now = TrainingModel::now();
        $invite = '';

        if ($create_account) {
            $user_id = $this->create_learner_account($company_id, $first, $last, $email, $by);
            $invite = $this->issue_invite_token($company_id, $user_id, false, $by);
        }

        $data = array(
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'department' => $department,
            'job_title' => $job_title,
            'manager_learner_id' => $manager_id > 0 ? $manager_id : null,
            'is_manager' => $is_manager,
            'user_id' => $user_id > 0 ? $user_id : null,
            'updated_by' => $by,
            'date_updated' => $now
        );

        if ($existing !== null) {
            $where = array(
                'id' => (int) $existing['id'],
                'company_id' => $company_id
            );
            parent::update('training_learners', $data, 'id = :id and company_id = :company_id', $where);
            $id = (int) $existing['id'];
            $this->training->history($company_id, $client_id, 'learner', $id, 'Updated', array(
                'source' => $source
            ), $by);
        } else {
            $data['company_id'] = $company_id;
            $data['client_id'] = $client_id;
            $data['learner_source'] = $source;
            $data['learner_status'] = 'Active';
            $data['created_by'] = $by;
            $data['date_created'] = $now;
            $id = (int) parent::insert('training_learners', $data);
            $this->training->history($company_id, $client_id, 'learner', $id, 'Added', array(
                'source' => $source,
                'linked_account' => !$create_account && $user_id > 0
            ), $by);
        }

        if ($invite !== '') {
            $this->training->history($company_id, $client_id, 'learner', $id, 'Invite Created', array(
                'user_id' => $user_id,
                'expires_days' => self::INVITE_DAYS,
                'delivery' => 'Not sent: shown to staff, email delivery is left to the training mailer'
            ), $by);
        }

        return array('', $id, $invite, $existing === null);
    }

    /**
     * A new set-password link for a learner's Learner account. Once the
     * learner has set a password, only a firm admin may replace it, with a
     * reason that is kept in the learner's history. Returns array(error, raw token).
     */
    public function new_invite(int $company_id, int $learner_id, bool $is_firm_admin, string $reason, int $by): array
    {
        $learner = $this->get_learner($learner_id, $company_id);

        if ($learner === null || (int) $learner['user_id'] === 0 || $learner['learner_status'] === 'Removed') {
            return array('Learner not found.', '');
        }

        if ((int) $learner['account_role_id'] !== TrainingAccess::LEARNER_ROLE_ID) {
            return array('This learner signs in with their existing account, so no invite is needed.', '');
        }

        $password_set = (int) $learner['account_reset_pw'] !== 1;
        $reason = trim($reason);

        if ($password_set && !$is_firm_admin) {
            return array('This learner already set a password. Only a firm admin can send a new set-password link.', '');
        }

        if ($password_set && $reason === '') {
            return array('This learner already set a password. Enter the reason for sending a new set-password link.', '');
        }

        if (mb_strlen($reason) > 1000) {
            return array('Keep the reason under 1,000 characters.', '');
        }

        $raw = $this->issue_invite_token($company_id, (int) $learner['user_id'], $password_set, $by);

        if ($raw === '') {
            return array('This learner signs in with their existing account, so no invite is needed.', '');
        }

        $details = array(
            'user_id' => (int) $learner['user_id'],
            'expires_days' => self::INVITE_DAYS
        );

        if ($password_set) {
            $details['password_already_set'] = true;
            $details['reason'] = $reason;
        }

        $this->training->history($company_id, (int) $learner['client_id'], 'learner', $learner_id, 'Invite Created', $details, $by);

        return array('', $raw);
    }

    /* ---------- Status ---------- */

    public function set_status(int $company_id, int $learner_id, string $status, string $reason, int $by): string
    {
        if (!in_array($status, self::STATUSES, true)) {
            return 'Choose a status.';
        }

        $learner = $this->get_learner($learner_id, $company_id);

        if ($learner === null) {
            return 'Learner not found.';
        }

        if ($learner['learner_status'] === $status) {
            return '';
        }

        $data = array(
            'learner_status' => $status,
            'removed_at' => $status === 'Removed' ? TrainingModel::now() : null,
            'removed_reason' => $status === 'Removed' ? mb_substr($reason, 0, 500) : '',
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $learner_id,
            'company_id' => $company_id
        );
        parent::update('training_learners', $data, 'id = :id and company_id = :company_id', $where);
        $actions = array(
            'Active' => 'Resumed',
            'Paused' => 'Paused',
            'Removed' => 'Removed'
        );
        $this->training->history($company_id, (int) $learner['client_id'], 'learner', $learner_id, $actions[$status], array(
            'from' => $learner['learner_status'],
            'reason' => $reason
        ), $by);
        $this->sync_account_status($company_id, (int) $learner['user_id'], $by);

        return '';
    }

    /* ---------- CSV import ---------- */

    /** Rows of column => value from CSV text. Returns array(error, rows). */
    public static function parse_csv(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $text);
        rewind($handle);
        $header = fgetcsv($handle, 0, ',', '"', '');

        if (!is_array($header)) {
            fclose($handle);
            return array('The file is empty.', array());
        }

        $header = array_map(function ($h) {
            return strtolower(trim((string) $h));
        }, $header);

        foreach (array('first_name', 'last_name', 'email') as $required) {
            if (!in_array($required, $header, true)) {
                fclose($handle);
                return array('The first row must name the columns: '.implode(',', self::CSV_COLUMNS).'.', array());
            }
        }

        $rows = array();
        $line = 1;

        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            if ($cells === array(null) || trim(implode('', $cells)) === '') {
                continue;
            }
            $row = array(
                'line' => $line
            );
            foreach (self::CSV_COLUMNS as $column) {
                $at = array_search($column, $header, true);
                $row[$column] = $at === false ? '' : trim((string) ($cells[$at] ?? ''));
            }
            $rows[] = $row;
            if (count($rows) > 5000) {
                fclose($handle);
                return array('Import 5,000 learners or fewer at a time.', array());
            }
        }

        fclose($handle);

        if (count($rows) === 0) {
            return array('The file has no learner rows.', array());
        }

        return array('', $rows);
    }

    public static function truthy(string $value): bool
    {
        return in_array(strtolower(trim($value)), array('1', 'yes', 'y', 'true', 'x'), true);
    }

    /**
     * Checks every row without writing anything. Each row gains action
     * (Add, Update, Skip) and errors (list of text).
     */
    public function preview_csv(int $company_id, int $client_id, array $rows): array
    {
        $out = array();
        $seen = array();
        $file_emails = array();

        foreach ($rows as $row) {
            $email = self::normalize_email((string) ($row['email'] ?? ''));
            if ($email !== '') {
                $file_emails[$email] = true;
            }
        }

        foreach ($rows as $row) {
            $clean = array(
                'line' => (int) ($row['line'] ?? 0)
            );
            foreach (self::CSV_COLUMNS as $column) {
                $clean[$column] = trim((string) ($row[$column] ?? ''));
            }
            $clean['email'] = self::normalize_email($clean['email']);
            $clean['manager_email'] = self::normalize_email($clean['manager_email']);
            $errors = array();
            $field_error = self::field_error($clean['first_name'], $clean['last_name'], $clean['email'], $clean['department'], $clean['job_title']);

            if ($clean['email'] === '') {
                $errors[] = 'Email is missing.';
            } elseif (!EmailRules::is_valid_format($clean['email'])) {
                $errors[] = 'Email is not valid.';
            } elseif ($field_error !== '') {
                $errors[] = $field_error;
            }

            if ($clean['email'] !== '' && isset($seen[$clean['email']])) {
                $errors[] = 'Duplicate of row '.$seen[$clean['email']].' in this file.';
            } elseif ($clean['email'] !== '') {
                $seen[$clean['email']] = $clean['line'];
            }

            if ($clean['manager_email'] !== '') {
                if ($clean['manager_email'] === $clean['email']) {
                    $errors[] = 'A learner cannot be their own manager.';
                } elseif (!isset($file_emails[$clean['manager_email']]) && $this->learner_by_email($company_id, $client_id, $clean['manager_email']) === null) {
                    $errors[] = 'Manager '.$clean['manager_email'].' is not in this file or this client.';
                }
            }

            $existing = ($clean['email'] !== '' && count($errors) === 0) ? $this->learner_by_email($company_id, $client_id, $clean['email']) : null;

            if (count($errors) === 0 && ($existing === null || (int) $existing['user_id'] === 0)) {
                list($account_error) = $this->resolve_account($company_id, $client_id, $clean['email']);
                if ($account_error !== '') {
                    $errors[] = $account_error;
                }
            }

            $clean['errors'] = $errors;
            $clean['action'] = count($errors) > 0 ? 'Skip' : ($existing !== null ? 'Update' : 'Add');
            $out[] = $clean;
        }

        return $out;
    }

    /**
     * Re-checks the rows and applies the valid ones: learners first, then
     * manager links once everyone in the file exists. Returns counts and the
     * invite links made for new accounts.
     */
    public function apply_csv(int $company_id, int $client_id, array $rows, int $by): array
    {
        $checked = $this->preview_csv($company_id, $client_id, $rows);
        $added = 0;
        $updated = 0;
        $skipped = 0;
        $invites = array();
        $ids = array();

        foreach ($checked as $row) {
            if ($row['action'] === 'Skip') {
                $skipped++;
                continue;
            }
            $existing = $this->learner_by_email($company_id, $client_id, $row['email']);
            list($error, $id, $invite, $created) = $this->save_learner($company_id, $client_id, 0, array(
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'email' => $row['email'],
                'department' => $row['department'],
                'job_title' => $row['job_title'],
                'manager_learner_id' => $existing !== null ? (int) $existing['manager_learner_id'] : 0,
                'is_manager' => self::truthy($row['is_manager'])
            ), 'CSV', $by);
            if ($error !== '') {
                $skipped++;
                continue;
            }
            $ids[$row['email']] = $id;
            if ($created) {
                $added++;
            } else {
                $updated++;
            }
            if ($invite !== '') {
                $invites[] = array(
                    'email' => $row['email'],
                    'url' => self::invite_url($invite)
                );
            }
        }

        foreach ($checked as $row) {
            if ($row['action'] === 'Skip' || $row['manager_email'] === '' || !isset($ids[$row['email']])) {
                continue;
            }
            $manager = $this->learner_by_email($company_id, $client_id, $row['manager_email']);
            if ($manager === null) {
                continue;
            }
            $data = array(
                'manager_learner_id' => (int) $manager['id'],
                'date_updated' => TrainingModel::now()
            );
            $where = array(
                'id' => $ids[$row['email']],
                'company_id' => $company_id
            );
            parent::update('training_learners', $data, 'id = :id and company_id = :company_id', $where);
        }

        $this->training->history($company_id, $client_id, 'client', $client_id, 'Learners Imported', array(
            'added' => $added,
            'updated' => $updated,
            'skipped' => $skipped
        ), $by);

        return array(
            'added' => $added,
            'updated' => $updated,
            'skipped' => $skipped,
            'invites' => $invites
        );
    }

    /** Neutralises spreadsheet formulas in a value written to a CSV this section outputs. */
    public static function csv_safe(string $value): string
    {
        if ($value !== '' && in_array($value[0], array('=', '+', '-', '@', "\t", "\r"), true)) {
            return "'".$value;
        }

        return $value;
    }

    /* ---------- Programs and enrollment ---------- */

    /** Programs a learner of this client may be enrolled in. */
    public function programs_for_client(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT id, title, program_status, length_months, start_date
                FROM training_programs
                WHERE company_id = :company_id and client_id = :client_id and program_kind = 'Program'
                      and deleted = 0 and program_status NOT IN ('Completed', 'Archived')
                ORDER BY title";

        return parent::select($sql, $where);
    }

    public function program_tracks(int $company_id, int $program_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT id, track_name, match_departments, match_job_titles
                FROM training_tracks
                WHERE company_id = :company_id and program_id = :program_id and deleted = 0
                ORDER BY id";

        return parent::select($sql, $where);
    }

    /** The first track whose department or job title list names this learner's. */
    public static function match_track(array $tracks, string $department, string $job_title)
    {
        $split = function (string $list) {
            $out = array();
            foreach (explode(',', $list) as $part) {
                $part = strtolower(trim($part));
                if ($part !== '') {
                    $out[] = $part;
                }
            }
            return $out;
        };
        $department = strtolower(trim($department));
        $job_title = strtolower(trim($job_title));

        foreach ($tracks as $track) {
            if ($department !== '' && in_array($department, $split((string) $track['match_departments']), true)) {
                return (int) $track['id'];
            }
            if ($job_title !== '' && in_array($job_title, $split((string) $track['match_job_titles']), true)) {
                return (int) $track['id'];
            }
        }

        return null;
    }

    /** Returns array(error, enrolled, already, skipped). */
    public function enroll(int $company_id, int $program_id, array $learner_ids, int $by): array
    {
        $program = $this->training->get_program($program_id, $company_id);

        if ($program === null || $program['program_kind'] !== 'Program' || in_array($program['program_status'], array('Completed', 'Archived'), true)) {
            return array('Program not found.', 0, 0, 0);
        }

        $client_id = (int) $program['client_id'];
        $tracks = $this->program_tracks($company_id, $program_id);
        $enrolled = 0;
        $already = 0;
        $skipped = 0;
        $today = date('Y-m-d');
        $now = TrainingModel::now();

        foreach (array_unique(array_map('intval', $learner_ids)) as $learner_id) {
            $learner = $this->get_learner($learner_id, $company_id);
            if ($learner === null || (int) $learner['client_id'] !== $client_id || $learner['learner_status'] !== 'Active') {
                $skipped++;
                continue;
            }
            $where = array(
                'program_id' => $program_id,
                'learner_id' => $learner_id,
                'company_id' => $company_id
            );
            $sql = "SELECT id FROM training_enrollments
                    WHERE program_id = :program_id and learner_id = :learner_id and company_id = :company_id and enrollment_status <> 'Removed'";
            if (count(parent::select($sql, $where)) > 0) {
                $already++;
                continue;
            }
            $sql = "SELECT COALESCE(MAX(cycle_number), 0) AS n FROM training_enrollments
                    WHERE program_id = :program_id and learner_id = :learner_id and company_id = :company_id";
            $cycle = (int) parent::select($sql, $where)[0]['n'] + 1;
            $track_id = self::match_track($tracks, (string) $learner['department'], (string) $learner['job_title']);
            $data = array(
                'company_id' => $company_id,
                'client_id' => $client_id,
                'program_id' => $program_id,
                'learner_id' => $learner_id,
                'track_id' => $track_id,
                'cycle_number' => $cycle,
                'enrolled_on' => $today,
                'next_month_number' => 1,
                'enrollment_status' => 'Active',
                'date_created' => $now,
                'date_updated' => $now
            );
            $enrollment_id = (int) parent::insert('training_enrollments', $data);
            $this->training->history($company_id, $client_id, 'learner', $learner_id, 'Enrolled', array(
                'program_id' => $program_id,
                'enrollment_id' => $enrollment_id,
                'track_id' => $track_id
            ), $by);
            $enrolled++;
        }

        return array('', $enrolled, $already, $skipped);
    }

    public function learner_enrollments(int $company_id, int $learner_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'learner_id' => $learner_id
        );
        $sql = "SELECT e.id, e.program_id, e.cycle_number, e.enrolled_on, e.enrollment_status, e.next_month_number,
                       p.title AS program_title, p.program_status, t.track_name
                FROM training_enrollments e
                JOIN training_programs p ON p.id = e.program_id and p.company_id = e.company_id
                LEFT JOIN training_tracks t ON t.id = e.track_id and t.company_id = e.company_id
                WHERE e.company_id = :company_id and e.learner_id = :learner_id
                ORDER BY e.enrolled_on DESC, e.id DESC";

        return parent::select($sql, $where);
    }

    public function learner_assignments(int $company_id, int $learner_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'learner_id' => $learner_id
        );
        $sql = "SELECT a.id, a.assignment_kind, a.calendar_month, a.due_at, a.assignment_status, a.completed_at, a.best_score,
                       COALESCE(v.title, m.title, '') AS module_title, p.title AS program_title
                FROM training_assignments a
                JOIN training_programs p ON p.id = a.program_id and p.company_id = a.company_id
                LEFT JOIN training_module_versions v ON v.id = a.module_version_id and v.company_id = a.company_id
                LEFT JOIN training_modules m ON m.id = a.module_id and m.company_id = a.company_id
                WHERE a.company_id = :company_id and a.learner_id = :learner_id
                ORDER BY a.assigned_at DESC, a.id DESC";

        return parent::select($sql, $where);
    }

    /* ---------- The learner's own work ---------- */

    /** Learner records of this account that may take training (not Paused or Removed). */
    public function active_records_for_user(int $company_id, int $user_id): array
    {
        $out = array();

        foreach ($this->training->learners_for_user($user_id, $company_id) as $row) {
            if ($row['learner_status'] === 'Active') {
                $out[] = $row;
            }
        }

        return $out;
    }

    /** Every assignment of the account's active learner records, with an overdue flag. */
    public function my_assignments(int $company_id, int $user_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'user_id' => $user_id
        );
        $sql = "SELECT a.id, a.assignment_kind, a.calendar_month, a.assigned_at, a.due_at, a.assignment_status,
                       a.completed_at, a.best_score, COALESCE(v.title, '') AS module_title, p.title AS program_title
                FROM training_assignments a
                JOIN training_learners l ON l.id = a.learner_id and l.company_id = a.company_id
                JOIN training_enrollments e ON e.id = a.enrollment_id and e.company_id = a.company_id
                JOIN training_programs p ON p.id = a.program_id and p.company_id = a.company_id
                LEFT JOIN training_module_versions v ON v.id = a.module_version_id and v.company_id = a.company_id
                WHERE a.company_id = :company_id and l.user_id = :user_id and l.learner_status = 'Active'
                      and e.enrollment_status <> 'Removed' and a.assignment_status <> 'Cancelled'
                      and a.module_version_id IS NOT NULL
                ORDER BY a.due_at, a.id";
        $now = TrainingModel::now();
        $rows = parent::select($sql, $where);

        foreach ($rows as &$row) {
            $row['is_overdue'] = $row['assignment_status'] !== 'Completed' && $row['due_at'] < $now;
        }

        return $rows;
    }

    /**
     * The assignment when it belongs to a learner record linked to this
     * account, in this firm, and may be opened: not Cancelled, learner Active,
     * enrollment not Removed. Null otherwise.
     */
    public function owned_assignment(int $company_id, int $user_id, int $assignment_id)
    {
        if ($assignment_id <= 0 || $user_id <= 0) {
            return null;
        }

        $where = array(
            'id' => $assignment_id,
            'company_id' => $company_id,
            'user_id' => $user_id
        );
        $sql = "SELECT a.*, l.first_name, l.last_name, l.email AS learner_email, l.client_id AS learner_client_id,
                       e.enrollment_status
                FROM training_assignments a
                JOIN training_learners l ON l.id = a.learner_id and l.company_id = a.company_id
                JOIN training_enrollments e ON e.id = a.enrollment_id and e.company_id = a.company_id
                WHERE a.id = :id and a.company_id = :company_id and l.user_id = :user_id
                      and l.learner_status = 'Active' and e.enrollment_status <> 'Removed'
                      and a.assignment_status <> 'Cancelled' and a.module_version_id IS NOT NULL";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * Staff preview: the module's latest published version, or its draft when
     * never published, filled for the program's client. Both must be the firm's.
     * Returns array(module, program_id) or null.
     */
    public function preview_module(int $company_id, int $module_id, int $program_id)
    {
        $training = $this->training;
        $module_row = $training->get_module($module_id, $company_id);
        $program = $training->get_program($program_id, $company_id);

        if ($module_row === null || $program === null) {
            return null;
        }

        $content = (string) $module_row['draft_content'];

        if (!empty($module_row['published_version_id'])) {
            $version = $training->get_version((int) $module_row['published_version_id'], $company_id);
            if ($version !== null) {
                $content = (string) $version['content'];
            }
        }

        $module = TrainingPlayer::decode($content);

        if ($module === null) {
            return null;
        }

        $module = TrainingPlayer::fill($module, $training->merge_values($company_id, (int) $program['client_id'], $program_id));

        return array(
            $module,
            $program_id
        );
    }

    /** Item index => progress row. */
    public function progress(int $company_id, int $assignment_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'assignment_id' => $assignment_id
        );
        $sql = "SELECT item_index, item_state, state_data, date_updated
                FROM training_progress
                WHERE company_id = :company_id and assignment_id = :assignment_id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $decoded = json_decode((string) $row['state_data'], true);
            $row['data'] = is_array($decoded) ? $decoded : array();
            $out[(int) $row['item_index']] = $row;
        }

        return $out;
    }

    public function save_progress(int $company_id, array $assignment, int $item_index, string $state, array $data): void
    {
        $sql = "INSERT INTO training_progress (company_id, assignment_id, learner_id, item_index, item_state, state_data, date_updated)
                VALUES (:company_id, :assignment_id, :learner_id, :item_index, :item_state, :state_data, :date_updated)
                ON DUPLICATE KEY UPDATE item_state = VALUES(item_state), state_data = VALUES(state_data), date_updated = VALUES(date_updated)";
        $q = $this->db->prepare($sql);
        $q->execute(array(
            'company_id' => $company_id,
            'assignment_id' => (int) $assignment['id'],
            'learner_id' => (int) $assignment['learner_id'],
            'item_index' => $item_index,
            'item_state' => $state,
            'state_data' => json_encode($data),
            'date_updated' => TrainingModel::now()
        ));
        $this->mark_started($company_id, (int) $assignment['id']);
    }

    private function mark_started(int $company_id, int $assignment_id): void
    {
        $now = TrainingModel::now();
        $data = array(
            'assignment_status' => 'In Progress',
            'started_at' => $now,
            'date_updated' => $now
        );
        $where = array(
            'id' => $assignment_id,
            'company_id' => $company_id
        );
        parent::update('training_assignments', $data, "id = :id and company_id = :company_id and assignment_status = 'Assigned'", $where);
    }

    public function add_exercise_result(int $company_id, array $assignment, int $item_index, string $type, array $response, string $outcome, string $file_key, string $file_name, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'assignment_id' => (int) $assignment['id'],
            'learner_id' => (int) $assignment['learner_id'],
            'module_version_id' => (int) $assignment['module_version_id'],
            'item_index' => $item_index,
            'exercise_type' => mb_substr($type, 0, 30),
            'response' => json_encode($response),
            'file_key' => $file_key,
            'file_name' => mb_substr($file_name, 0, 255),
            'outcome' => mb_substr($outcome, 0, 30),
            'entry_type' => 'Result',
            'created_by' => $by,
            'date_created' => TrainingModel::now()
        );

        return (int) parent::insert('training_exercise_results', $data);
    }

    public function quiz_attempts(int $company_id, int $assignment_id, int $item_index): array
    {
        $where = array(
            'company_id' => $company_id,
            'assignment_id' => $assignment_id,
            'item_index' => $item_index
        );
        $sql = "SELECT id, attempt_number, score, passing_score, passed, correct_count, question_count, date_created
                FROM training_quiz_attempts
                WHERE company_id = :company_id and assignment_id = :assignment_id and item_index = :item_index and entry_type = 'Attempt'
                ORDER BY attempt_number";

        return parent::select($sql, $where);
    }

    /**
     * Where a learner stands on one quiz, with corrections applied: attempts
     * used, extra attempts a firm admin allowed (Correction rows that correct
     * no attempt), whether any attempt counts as passed (an attempt's latest
     * score correction decides), and the last attempt number.
     */
    public function quiz_standing(int $company_id, int $assignment_id, int $item_index): array
    {
        $where = array(
            'company_id' => $company_id,
            'assignment_id' => $assignment_id,
            'item_index' => $item_index
        );
        $sql = "SELECT id, entry_type, corrects_id, attempt_number, score, passed
                FROM training_quiz_attempts
                WHERE company_id = :company_id and assignment_id = :assignment_id and item_index = :item_index
                ORDER BY id";
        $attempts = array();
        $grants = 0;

        foreach (parent::select($sql, $where) as $row) {
            if ($row['entry_type'] === 'Attempt') {
                $attempts[(int) $row['id']] = $row;
            } elseif ($row['corrects_id'] === null) {
                $grants++;
            } elseif (isset($attempts[(int) $row['corrects_id']])) {
                $attempts[(int) $row['corrects_id']]['score'] = $row['score'];
                $attempts[(int) $row['corrects_id']]['passed'] = $row['passed'];
            }
        }

        $passed = false;
        $last = 0;

        foreach ($attempts as $attempt) {
            $passed = $passed || (int) $attempt['passed'] === 1;
            $last = max($last, (int) $attempt['attempt_number']);
        }

        return array(
            'used' => count($attempts),
            'grants' => $grants,
            'passed' => $passed,
            'last_number' => $last
        );
    }

    /** What a learner who used every quiz attempt is told; never a placeholder when no contact is set. */
    public function quiz_contact_message(int $company_id, int $client_id, int $program_id): string
    {
        $values = $this->training->merge_values($company_id, $client_id, $program_id);
        $contact = trim((string) ($values['REPORTING_CONTACT'] ?? ''));

        if ($contact === '') {
            $contact = 'your administrator';
        }

        return 'You have used every attempt for this quiz. Please contact '.$contact.' for help.';
    }

    /** Best passing score across the assignment's quizzes, each attempt at its latest correction; null when none passed. */
    private function effective_best_score(int $company_id, int $assignment_id)
    {
        $where = array(
            'company_id' => $company_id,
            'assignment_id' => $assignment_id
        );
        $sql = "SELECT id, entry_type, corrects_id, score, passed
                FROM training_quiz_attempts
                WHERE company_id = :company_id and assignment_id = :assignment_id
                ORDER BY id";
        $attempts = array();

        foreach (parent::select($sql, $where) as $row) {
            if ($row['entry_type'] === 'Attempt') {
                $attempts[(int) $row['id']] = $row;
            } elseif ($row['corrects_id'] !== null && isset($attempts[(int) $row['corrects_id']])) {
                $attempts[(int) $row['corrects_id']]['score'] = $row['score'];
                $attempts[(int) $row['corrects_id']]['passed'] = $row['passed'];
            }
        }

        $best = null;

        foreach ($attempts as $attempt) {
            if ((int) $attempt['passed'] === 1 && ($best === null || (float) $attempt['score'] > (float) $best)) {
                $best = $attempt['score'];
            }
        }

        return $best;
    }

    /**
     * Appends a Correction row that allows one more attempt at a quiz. It
     * corrects no attempt (corrects_id NULL, attempt_number 0), so it never
     * changes a score. Returns array(error, id).
     */
    public function allow_quiz_attempt(int $company_id, array $assignment, int $item_index, string $reason, int $by): array
    {
        $data = array(
            'company_id' => $company_id,
            'assignment_id' => (int) $assignment['id'],
            'learner_id' => (int) $assignment['learner_id'],
            'module_version_id' => (int) $assignment['module_version_id'],
            'item_index' => $item_index,
            'attempt_number' => 0,
            'question_order' => '[]',
            'answers' => '{}',
            'correct_count' => 0,
            'question_count' => 0,
            'score' => 0,
            'passing_score' => 0,
            'passed' => 0,
            'entry_type' => 'Correction',
            'corrects_id' => null,
            'reason' => $reason,
            'created_by' => $by,
            'date_created' => TrainingModel::now()
        );
        $id = (int) parent::insert('training_quiz_attempts', $data);
        $this->training->history($company_id, (int) $assignment['client_id'], 'assignment', (int) $assignment['id'], 'Quiz Attempt Allowed', array(
            'item_index' => $item_index,
            'correction_id' => $id,
            'reason' => $reason
        ), $by);

        return array('', $id);
    }

    /**
     * After a correction gives a quiz a passing score: marks that quiz step
     * Done and completes the assignment when every required step is done.
     * Returns true when this call completed it.
     */
    public function finish_after_quiz_pass(int $company_id, array $assignment, int $item_index, int $by): bool
    {
        if (!in_array($assignment['assignment_status'], array('Assigned', 'In Progress'), true)) {
            return false;
        }

        $progress = $this->progress($company_id, (int) $assignment['id']);
        $data = $progress[$item_index]['data'] ?? array();
        unset($data['order']);
        $data['review'] = array();
        $this->save_progress($company_id, $assignment, $item_index, 'Done', $data);

        $version = $this->training->get_version((int) $assignment['module_version_id'], $company_id);
        $module = $version === null ? null : TrainingPlayer::decode((string) $version['content']);

        if ($module === null) {
            return false;
        }

        $states = array();

        foreach ($this->progress($company_id, (int) $assignment['id']) as $index => $row) {
            $states[$index] = $row['item_state'];
        }

        if (!TrainingPlayer::all_required_done($module, $states)) {
            return false;
        }

        return $this->complete_assignment($company_id, $assignment, $by);
    }

    /**
     * Appends one quiz attempt. Returns 0 when that attempt number is already
     * recorded (two submits at once): the unique key allows only one.
     */
    public function add_quiz_attempt(int $company_id, array $assignment, int $item_index, int $attempt_number, array $order, array $answers, array $result, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'assignment_id' => (int) $assignment['id'],
            'learner_id' => (int) $assignment['learner_id'],
            'module_version_id' => (int) $assignment['module_version_id'],
            'item_index' => $item_index,
            'attempt_number' => $attempt_number,
            'question_order' => json_encode($order),
            'answers' => json_encode($answers),
            'correct_count' => (int) $result['correct_count'],
            'question_count' => (int) $result['question_count'],
            'score' => $result['score'],
            'passing_score' => $result['passing_score'],
            'passed' => $result['passed'] ? 1 : 0,
            'entry_type' => 'Attempt',
            'created_by' => $by,
            'date_created' => TrainingModel::now()
        );

        try {
            return (int) parent::insert('training_quiz_attempts', $data);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                return 0;
            }
            throw $e;
        }
    }

    public function add_signoff(int $company_id, array $assignment, int $item_index, string $policy_text, string $signed_name, string $ip, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'assignment_id' => (int) $assignment['id'],
            'learner_id' => (int) $assignment['learner_id'],
            'module_version_id' => (int) $assignment['module_version_id'],
            'item_index' => $item_index,
            'policy_text' => $policy_text,
            'signed_name' => mb_substr($signed_name, 0, 250),
            'ip_address' => mb_substr($ip, 0, 64),
            'entry_type' => 'Signoff',
            'created_by' => $by,
            'date_created' => TrainingModel::now()
        );

        return (int) parent::insert('training_signoffs', $data);
    }

    /** Latest outcome per exercise item, for the read-only view. */
    public function exercise_outcomes(int $company_id, int $assignment_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'assignment_id' => $assignment_id
        );
        $sql = "SELECT item_index, outcome, file_name, date_created
                FROM training_exercise_results
                WHERE company_id = :company_id and assignment_id = :assignment_id
                ORDER BY id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(int) $row['item_index']] = $row;
        }

        return $out;
    }

    public function signoffs(int $company_id, int $assignment_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'assignment_id' => $assignment_id
        );
        $sql = "SELECT item_index, signed_name, date_created
                FROM training_signoffs
                WHERE company_id = :company_id and assignment_id = :assignment_id and entry_type = 'Signoff'
                ORDER BY id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(int) $row['item_index']] = $row;
        }

        return $out;
    }

    /**
     * Marks the assignment Completed once and appends one completion row.
     * The conditional update is the guard: only the request that moves the
     * status writes the completion. Returns true when this call completed it.
     */
    public function complete_assignment(int $company_id, array $assignment, int $by): bool
    {
        $best = $this->effective_best_score($company_id, (int) $assignment['id']);
        $now = TrainingModel::now();
        $data = array(
            'assignment_status' => 'Completed',
            'completed_at' => $now,
            'best_score' => $best,
            'date_updated' => $now
        );
        $where = array(
            'id' => (int) $assignment['id'],
            'company_id' => $company_id
        );
        $changed = parent::update('training_assignments', $data, "id = :id and company_id = :company_id and assignment_status IN ('Assigned', 'In Progress')", $where);

        if ($changed !== 1) {
            return false;
        }

        $data = array(
            'company_id' => $company_id,
            'client_id' => (int) $assignment['client_id'],
            'assignment_id' => (int) $assignment['id'],
            'learner_id' => (int) $assignment['learner_id'],
            'module_version_id' => (int) $assignment['module_version_id'],
            'entry_type' => 'Completion',
            'completion_result' => 'Completed',
            'score' => $best,
            'created_by' => $by,
            'date_created' => $now
        );
        parent::insert('training_completions', $data);
        $this->training->history($company_id, (int) $assignment['client_id'], 'assignment', (int) $assignment['id'], 'Completed', array(
            'score' => $best
        ), $by);

        if (class_exists('TrainingResultsModel') && method_exists('TrainingResultsModel', 'on_assignment_completed')) {
            try {
                $results = new TrainingResultsModel();
                $results->on_assignment_completed($company_id, (int) $assignment['id']);
            } catch (Throwable $e) {
                error_log('[training] on_assignment_completed failed for assignment '.(int) $assignment['id'].': '.$e->getMessage());
            }
        }

        return true;
    }
}
