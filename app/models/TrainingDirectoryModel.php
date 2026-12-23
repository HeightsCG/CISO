<?php
/**
 * A client's directory connection (Microsoft 365 or Google Workspace), at
 * most one per client. An administrator signs in at Microsoft or Google; the
 * sign-in comes back to /training/directory with the state token kept here.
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

    /** Whether someone has signed in for this connection. */
    public static function consented(array $connection): bool
    {
        return trim((string) ($connection['consented_tenant'] ?? '')) !== '' && trim((string) ($connection['refresh_token'] ?? '')) !== '';
    }

    public function create_connection(int $company_id, int $client_id, string $provider, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'provider' => $provider,
            'tenant_ref' => '',
            'consented_tenant' => null,
            'connection_status' => 'Pending Approval',
            'state_token' => bin2hex(random_bytes(32)),
            'access_token' => null,
            'refresh_token' => null,
            'admin_email' => '',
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

    /** A new state token for one sign-in by this user. */
    public function new_state(int $company_id, int $connection_id, int $by): string
    {
        $state = bin2hex(random_bytes(32));
        $data = array(
            'state_token' => $state,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $where);

        return $state;
    }

    /** The connection a sign-in started by this user belongs to, or null. The state works once. */
    public function take_state(int $company_id, string $state, int $by)
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $state)) {
            return null;
        }

        $where = array(
            'company_id' => $company_id,
            'state_token' => $state,
            'updated_by' => $by
        );
        $rows = parent::select("SELECT * FROM training_directory_connections WHERE company_id = :company_id and state_token = :state_token and updated_by = :updated_by", $where);

        if (count($rows) !== 1) {
            return null;
        }

        $this->new_state($company_id, (int) $rows[0]['id'], $by);

        return $rows[0];
    }

    public function record_sign_in(int $company_id, int $connection_id, string $tenant, string $domain, string $email, string $refresh_token, int $by): void
    {
        $data = array(
            'consented_tenant' => $tenant,
            'tenant_ref' => mb_substr($domain, 0, 255),
            'admin_email' => mb_substr($email, 0, 255),
            'refresh_token' => $refresh_token,
            'last_error' => '',
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        parent::update('training_directory_connections', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function delete_connection(int $company_id, int $connection_id): void
    {
        $where = array(
            'id' => $connection_id,
            'company_id' => $company_id
        );
        parent::delete('training_directory_connections', 'id = :id and company_id = :company_id', 1, $where);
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

    public function store_token(int $company_id, int $connection_id, string $token, int $expires_at, string $refresh_token): void
    {
        $data = array(
            'access_token' => $token,
            'refresh_token' => $refresh_token,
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
