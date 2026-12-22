<?php
/**
 * A client's directory connection (Microsoft 365 or Google Workspace), at
 * most one per client. Microsoft needs the client's administrator to approve
 * the app (admin consent); the approval comes back to /training/directory
 * with a state token, and the approved tenant is recorded here. Google reads
 * with a service account acting as the client admin email given here.
 */
class TrainingDirectoryModel extends Model
{
    public function client_connection(int $company_id, int $client_id)
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT * FROM training_directory_connections WHERE company_id = :company_id and client_id = :client_id ORDER BY id DESC LIMIT 1";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function get_connection(int $connection_id, int $company_id)
    {
        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        $rows = parent::select("SELECT * FROM training_directory_connections WHERE id = :id and company_id = :company_id", $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Connected connections whose last sync is older than a day, in every firm. */
    public function due_for_sync(string $before): array
    {
        $where = array(
            'before' => $before
        );
        $sql = "SELECT * FROM training_directory_connections
                WHERE connection_status = 'Connected' and (last_sync_at IS NULL or last_sync_at < :before)
                ORDER BY id";

        return parent::select($sql, $where);
    }

    public static function is_guid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /** Whether the directory has approved reading: a recorded tenant (Microsoft) or a matching admin domain (Google). */
    public static function consented(array $connection): bool
    {
        return trim((string) ($connection['consented_tenant'] ?? '')) !== '';
    }

    /** Whether another client already reads this directory. One directory feeds one client. */
    public function tenant_in_use(string $provider, string $tenant, int $except_id): bool
    {
        if ($tenant === '') {
            return false;
        }

        $where = array(
            'provider' => $provider,
            'tenant_ref' => strtolower($tenant),
            'consented_tenant' => strtolower($tenant),
            'except_id' => $except_id
        );
        $sql = "SELECT COUNT(*) AS found FROM training_directory_connections
                WHERE provider = :provider and id <> :except_id and (LOWER(tenant_ref) = :tenant_ref or LOWER(consented_tenant) = :consented_tenant)";
        $rows = parent::select($sql, $where);

        return (int) $rows[0]['found'] > 0;
    }

    public function create_connection(int $company_id, int $client_id, string $provider, string $tenant_ref, string $admin_email, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'provider' => $provider,
            'tenant_ref' => strtolower($tenant_ref),
            'consented_tenant' => $provider === 'Google' ? strtolower($tenant_ref) : null,
            'connection_status' => 'Pending Approval',
            'state_token' => bin2hex(random_bytes(32)),
            'access_token' => null,
            'admin_email' => $admin_email,
            'token_expires_at' => null,
            'last_sync_at' => null,
            'last_error' => '',
            'created_by' => $by,
            'updated_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_directory_connections', $data);
    }

    public function delete_connection(int $company_id, int $connection_id): void
    {
        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        parent::delete('training_directory_connections', 'id = :id and company_id = :company_id', 1, $where);
    }

    /**
     * Records a Microsoft admin approval that came back with $state. Returns
     * array(error, connection row).
     */
    public function record_consent(int $company_id, string $state, string $tenant, int $by): array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $state)) {
            return array('This approval link is not valid. Connect Microsoft again.', null);
        }

        $where = array(
            'company_id' => $company_id,
            'state_token' => $state
        );
        $sql = "SELECT * FROM training_directory_connections
                WHERE company_id = :company_id and state_token = :state_token and provider = 'Microsoft'";
        $rows = parent::select($sql, $where);

        if (count($rows) !== 1 || !hash_equals((string) $rows[0]['state_token'], $state)) {
            return array('This approval does not match a connection of this firm. Connect Microsoft again.', null);
        }

        $connection = $rows[0];
        $tenant = strtolower(trim($tenant));
        $tenant_ref = strtolower((string) $connection['tenant_ref']);

        if (!self::is_guid($tenant)) {
            return array('Microsoft did not say which tenant approved the connection.', $connection);
        }

        if (self::is_guid($tenant_ref) && $tenant !== $tenant_ref) {
            return array('The approval came from a different tenant than the one entered. Nothing was changed.', $connection);
        }

        if ($this->tenant_in_use('Microsoft', $tenant, (int) $connection['id'])) {
            return array('Another client already reads this directory. Nothing was changed.', $connection);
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

        return array('', $this->get_connection((int) $connection['id'], $company_id));
    }

    /** The cached access token as array(token, expires_unix), or array('', 0). */
    public function cached_token(array $connection): array
    {
        $stored = (string) ($connection['access_token'] ?? '');
        $expires = strtotime((string) ($connection['token_expires_at'] ?? ''));

        if ($stored === '' || $expires === false) {
            return array('', 0);
        }

        return array($stored, (int) $expires);
    }

    public function store_token(int $company_id, int $connection_id, string $token, int $expires_at): void
    {
        $data = array(
            'access_token' => $token,
            'token_expires_at' => date('Y-m-d H:i:s', $expires_at)
        );
        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** Records a sync or check: Connected with the time, or Error with the reason. */
    public function set_state(int $company_id, int $connection_id, string $connection_status, string $last_error, bool $synced): void
    {
        $data = array(
            'connection_status' => $connection_status,
            'last_error' => mb_substr($last_error, 0, 1000),
            'date_updated' => TrainingModel::now()
        );

        if ($synced) {
            $data['last_sync_at'] = TrainingModel::now();
        }

        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $where);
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
}
