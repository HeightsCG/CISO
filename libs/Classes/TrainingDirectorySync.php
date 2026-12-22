<?php
/**
 * Runs a directory sync for one connection. A sync reads a full snapshot
 * first; if any page or call fails, nothing is changed and the failure is
 * recorded. On success it works out:
 *   Add     a new directory id: a learner and Learner account are created
 *           (TrainingLearnersModel) and enrolled in the connection's program.
 *   Update  name, email, department or job title changed; a manual or CSV
 *           learner with the same email is linked (directory_id set).
 *   Remove  a Microsoft/Google learner of this connection who is gone,
 *           disabled, a guest or excluded: status Removed, account disabled,
 *           every record kept. Manual and CSV learners are never removed.
 *   Return  a learner removed by sync whose directory id is back: the same
 *           row is made Active again.
 * More removals in one run than the Removal Review Limit setting are all held
 * for a firm admin to approve or reject; adds and updates still apply. A
 * rejected removal keeps the learner and makes them Manual, so later syncs
 * still update them but never remove them.
 * Learners are matched by permanent directory id, never by email alone.
 */
class TrainingDirectorySync
{
    const REMOVED_PREFIX = 'Directory sync: ';

    const NOT_APPROVED = 'The client administrator has not approved this connection for this directory yet. Complete the client approval, then check again.';

    const DIRECTORY_SOURCES = array(
        'Microsoft',
        'Google'
    );

    const FIELDS = array(
        'first_name',
        'last_name',
        'email',
        'department',
        'job_title'
    );

    private $model;

    private $learners;

    private $training;

    private $factory;

    /** $factory(connection row, TrainingDirectoryModel) returns a TrainingDirectoryProvider; default reads app.ini. */
    public function __construct(?callable $factory = null)
    {
        $this->model = new TrainingDirectoryModel();
        $this->learners = new TrainingLearnersModel();
        $this->training = new TrainingModel();
        $this->factory = $factory ?? self::default_factory(new TrainingDirectoryCurl());
    }

    /* ---------- Configuration ---------- */

    public static function ms_credentials(): array
    {
        $config = Main::get_config();

        return array(
            trim((string) ($config['global']['training_ms_client_id'] ?? '')),
            trim((string) ($config['global']['training_ms_client_secret'] ?? ''))
        );
    }

    public static function ms_configured(): bool
    {
        list($id, $secret) = self::ms_credentials();

        return $id !== '' && $secret !== '';
    }

    public static function google_key()
    {
        $config = Main::get_config();

        return TrainingDirectoryGoogle::load_key_file(trim((string) ($config['global']['training_google_key_file'] ?? '')));
    }

    public static function google_configured(): bool
    {
        return self::google_key() !== null;
    }

    public static function redirect_uri(): string
    {
        $config = Main::get_config();
        $env = (string) Main::get_environment();

        return rtrim((string) ($config[$env]['app_url'] ?? ''), '/').'/training/directory';
    }

    public static function default_factory(TrainingDirectoryTransport $transport): callable
    {
        return function (array $connection, TrainingDirectoryModel $model) use ($transport) {
            if (!TrainingCrypto::configured()) {
                throw new TrainingDirectoryError('Directory connections need the training encryption key in app.ini.');
            }

            list($token, $expires) = $model->cached_token($connection);

            if ($connection['provider'] === 'Microsoft') {
                list($client_id, $secret) = self::ms_credentials();
                if ($client_id === '' || $secret === '') {
                    throw new TrainingDirectoryError('Microsoft is not configured.');
                }
                $tenant = trim((string) ($connection['consented_tenant'] ?? ''));
                if ($tenant === '') {
                    $tenant = (string) $connection['tenant_ref'];
                }
                return new TrainingDirectoryMicrosoft($transport, $tenant, $client_id, $secret, $token, $expires);
            }

            $key = self::google_key();

            if ($key === null) {
                throw new TrainingDirectoryError('Google is not configured.');
            }

            return new TrainingDirectoryGoogle($transport, $key, $model->admin_email($connection), $token, $expires);
        };
    }

    private function provider(array $connection): TrainingDirectoryProvider
    {
        $provider = ($this->factory)($connection, $this->model);

        if (!$provider instanceof TrainingDirectoryProvider) {
            throw new TrainingDirectoryError('The directory reader could not be started.');
        }

        return $provider;
    }

    private function keep_token(int $company_id, int $connection_id, $provider): void
    {
        if (!$provider instanceof TrainingDirectoryProvider) {
            return;
        }

        $fresh = $provider->fresh_token();

        if ($fresh !== null) {
            $this->model->store_token($company_id, $connection_id, $fresh[0], $fresh[1]);
        }
    }

    private static function safe_message(Throwable $e): string
    {
        if ($e instanceof TrainingDirectoryError) {
            return $e->getMessage();
        }

        error_log('[training-directory] '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());

        return 'The directory could not be read.';
    }

    /* ---------- Check and groups ---------- */

    /** Gets a new token and reads one user. Returns array(ok, message). */
    public function check(int $company_id, int $connection_id, int $by): array
    {
        $connection = $this->model->get_connection($connection_id, $company_id);

        if ($connection === null) {
            return array(false, 'Connection not found.');
        }

        if ($connection['connection_status'] === 'Disconnected') {
            return array(false, 'This connection is disconnected.');
        }

        if (!TrainingDirectoryModel::consented($connection)) {
            return array(false, self::NOT_APPROVED);
        }

        $provider = null;

        try {
            $provider = $this->provider($connection);
            $provider->check();
        } catch (Throwable $e) {
            $message = self::safe_message($e);
            $this->keep_token($company_id, $connection_id, $provider);
            $status = $connection['connection_status'] === 'Pending Approval' ? 'Pending Approval' : 'Error';
            $this->model->set_connection_status($company_id, $connection, $status, $message, 'Connection Check Failed', $by);

            return array(false, $message);
        }

        $this->keep_token($company_id, $connection_id, $provider);
        $this->model->set_connection_status($company_id, $connection, 'Connected', '', 'Connection Checked', $by);

        return array(true, $connection['provider'].' is connected.');
    }

    /** Groups to choose from. Returns array(error, groups). */
    public function groups(int $company_id, int $connection_id): array
    {
        $connection = $this->model->get_connection($connection_id, $company_id);

        if ($connection === null) {
            return array('Connection not found.', array());
        }

        if ($connection['connection_status'] === 'Disconnected' || !TrainingDirectoryModel::consented($connection)) {
            return array(self::NOT_APPROVED, array());
        }

        $provider = null;

        try {
            $provider = $this->provider($connection);
            $groups = $provider->groups();
        } catch (Throwable $e) {
            $this->keep_token($company_id, $connection_id, $provider);
            return array(self::safe_message($e), array());
        }

        $this->keep_token($company_id, $connection_id, $provider);

        return array('', $groups);
    }

    /* ---------- Sync ---------- */

    /**
     * Reads the directory and applies the changes. Returns array(ok, message,
     * summary). On any read failure nothing is changed.
     */
    public function run(int $company_id, int $connection_id, int $by): array
    {
        $connection = $this->model->get_connection($connection_id, $company_id);

        if ($connection === null) {
            return array(false, 'Connection not found.', array());
        }

        if ($connection['connection_status'] === 'Disconnected') {
            return array(false, 'This connection is disconnected.', array());
        }

        if (!TrainingDirectoryModel::consented($connection)) {
            return array(false, self::NOT_APPROVED, array());
        }

        if (!$this->model->acquire_sync_lock($connection_id)) {
            return array(false, 'A sync is already running for this connection. Try again in a moment.', array());
        }

        $run = 'S'.date('YmdHis').'-'.bin2hex(random_bytes(4));
        $client_id = (int) $connection['client_id'];
        $provider = null;

        try {
            try {
                $provider = $this->provider($connection);
                list($users, $eligible, $reasons) = $this->snapshot($provider, $connection);
            } catch (Throwable $e) {
                $message = self::safe_message($e);
                $this->keep_token($company_id, $connection_id, $provider);
                $this->model->add_change($company_id, $client_id, $connection_id, $run, 0, '', 'Sync', 'Failed', array(
                    'event' => 'Sync Failed',
                    'error' => $message
                ));
                $this->model->record_sync($company_id, $connection, $run, 'Failed', $message, array(), $by);

                return array(false, 'Sync failed. Nothing was changed. '.$message, array());
            }

            $this->keep_token($company_id, $connection_id, $provider);
            $summary = $this->apply($company_id, $connection, $run, $users, $eligible, $reasons, $by);
            $status = $summary['held'] > 0 ? 'Synced, Removals Held' : 'Synced';
            $this->model->record_sync($company_id, $connection, $run, $status, '', $summary, $by);

            return array(true, self::describe($summary), $summary);
        } finally {
            $this->model->release_sync_lock($connection_id);
        }
    }

    public static function describe(array $s): string
    {
        $parts = array();
        $labels = array(
            'added' => 'added',
            'updated' => 'updated',
            'linked' => 'linked',
            'returned' => 'returned',
            'removed' => 'removed',
            'held' => 'removals held for approval',
            'failed' => 'could not be added'
        );

        foreach ($labels as $key => $label) {
            if (!empty($s[$key])) {
                $parts[] = $s[$key].' '.$label;
            }
        }

        return count($parts) === 0 ? 'Sync finished. No changes.' : 'Sync finished: '.implode(', ', $parts).'.';
    }

    /**
     * The complete directory read. Returns array(all users by id, eligible
     * users by id, reason by id for users not eligible). Throws on any failure.
     */
    private function snapshot(TrainingDirectoryProvider $provider, array $connection): array
    {
        $users = array();

        foreach ($provider->users() as $user) {
            $users[$user['id']] = $user;
        }

        $members = null;

        if ($connection['include_mode'] === 'Groups') {
            $groups = TrainingDirectoryModel::groups_of($connection);

            if (count($groups) === 0) {
                throw new TrainingDirectoryError('Choose at least one group, or include everyone.');
            }

            $members = array();

            foreach ($groups as $group) {
                foreach ($provider->group_member_ids((string) $group['id']) as $member_id) {
                    $members[$member_id] = true;
                }
            }
        }

        $exclusions = TrainingDirectoryModel::exclusions_of($connection);
        $skip_service = (int) $connection['exclude_service_accounts'] === 1;
        $eligible = array();
        $reasons = array();

        foreach ($users as $id => $user) {
            $reason = '';

            if (!$user['enabled']) {
                $reason = 'Disabled in the directory';
            } elseif ($user['guest']) {
                $reason = 'Guest account';
            } elseif ($skip_service && $user['service']) {
                $reason = 'Service or shared account';
            } elseif (TrainingDirectoryModel::is_excluded($exclusions, (string) $id, $user['email'])) {
                $reason = 'On the exclusion list';
            } elseif ($members !== null && !isset($members[$id])) {
                $reason = 'Not in a chosen group';
            } elseif ($user['email'] === '' || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
                $reason = 'No usable email';
            }

            if ($reason === '') {
                $eligible[$id] = $user;
            } else {
                $reasons[$id] = $reason;
            }
        }

        return array($users, $eligible, $reasons);
    }

    private static function field_changes(array $learner, array $user): array
    {
        $changes = array();

        foreach (self::FIELDS as $field) {
            $value = mb_substr((string) $user[$field], 0, $field === 'email' ? 255 : ($field === 'first_name' || $field === 'last_name' ? 120 : 200));

            if ($value === '' && ($field === 'first_name' || $field === 'last_name' || $field === 'email')) {
                continue;
            }

            if ((string) $learner[$field] !== $value) {
                $changes[$field] = $value;
            }
        }

        return $changes;
    }

    private static function removed_by_sync(array $learner): bool
    {
        return strpos((string) $learner['removed_reason'], self::REMOVED_PREFIX) === 0;
    }

    private function apply(int $company_id, array $connection, string $run, array $users, array $eligible, array $reasons, int $by): array
    {
        $connection_id = (int) $connection['id'];
        $client_id = (int) $connection['client_id'];
        $source = (string) $connection['provider'];
        $summary = array(
            'added' => 0,
            'updated' => 0,
            'linked' => 0,
            'returned' => 0,
            'removed' => 0,
            'held' => 0,
            'failed' => 0,
            'skipped' => count($reasons),
            'directory_users' => count($users)
        );

        $learners = $this->model->client_learners($company_id, $client_id);
        $by_directory = array();
        $by_email = array();

        foreach ($learners as $learner) {
            if ((string) $learner['directory_id'] !== '') {
                $by_directory[(string) $learner['directory_id']] = $learner;
            }
            $by_email[strtolower((string) $learner['email'])] = $learner;
        }

        foreach ($this->model->held_changes($company_id, $connection_id) as $held) {
            if (isset($eligible[(string) $held['directory_id']])) {
                $this->model->decide_change($company_id, $held, 'Rejected', array(
                    'closed' => 'Back in the directory before a decision'
                ), 0);
            }
        }

        $still_held = array();

        foreach ($this->model->held_changes($company_id, $connection_id) as $held) {
            $still_held[(int) $held['learner_id']] = true;
        }

        $program_id = (int) $connection['program_id'];

        foreach ($eligible as $id => $user) {
            $id = (string) $id;

            if (isset($by_directory[$id])) {
                $learner = $by_directory[$id];

                if ($learner['learner_status'] === 'Removed') {
                    if (!in_array($learner['learner_source'], self::DIRECTORY_SOURCES, true) || !self::removed_by_sync($learner)) {
                        continue;
                    }
                    $this->learners->set_status($company_id, (int) $learner['id'], 'Active', '', $by);
                    $changes = self::field_changes($learner, $user);
                    $changes['directory_connection_id'] = $connection_id;
                    $notes = $this->model->apply_directory_fields($company_id, $client_id, $learner, $changes, $by);
                    unset($changes['directory_connection_id']);
                    $this->model->add_change($company_id, $client_id, $connection_id, $run, (int) $learner['id'], $id, 'Return', 'Applied', array(
                        'name' => trim($user['first_name'].' '.$user['last_name']),
                        'changed' => array_keys($changes),
                        'notes' => $notes
                    ));
                    $this->training->history($company_id, $client_id, 'learner', (int) $learner['id'], 'Returned From Directory', array(
                        'provider' => $source,
                        'run' => $run
                    ), $by);
                    $summary['returned']++;
                    continue;
                }

                $changes = self::field_changes($learner, $user);
                $relink = in_array($learner['learner_source'], self::DIRECTORY_SOURCES, true) && (int) $learner['directory_connection_id'] !== $connection_id;

                if ($relink) {
                    $this->model->apply_directory_fields($company_id, $client_id, $learner, array(
                        'directory_connection_id' => $connection_id
                    ), $by);
                }

                if (count($changes) === 0) {
                    continue;
                }

                $notes = $this->model->apply_directory_fields($company_id, $client_id, $learner, $changes, $by);
                $this->model->add_change($company_id, $client_id, $connection_id, $run, (int) $learner['id'], $id, 'Update', 'Applied', array(
                    'name' => trim($user['first_name'].' '.$user['last_name']),
                    'changed' => self::describe_changes($learner, $changes),
                    'notes' => $notes
                ));
                $this->training->history($company_id, $client_id, 'learner', (int) $learner['id'], 'Updated From Directory', array(
                    'provider' => $source,
                    'changed' => array_keys($changes)
                ), $by);
                $summary['updated']++;
                continue;
            }

            if (isset($by_email[$user['email']])) {
                $learner = $by_email[$user['email']];

                if ((string) $learner['directory_id'] !== '') {
                    $this->model->add_change($company_id, $client_id, $connection_id, $run, (int) $learner['id'], $id, 'Add', 'Failed', array(
                        'name' => trim($user['first_name'].' '.$user['last_name']),
                        'error' => 'A learner with this email is already linked to a different directory account.'
                    ));
                    $summary['failed']++;
                    continue;
                }

                $changes = self::field_changes($learner, $user);
                unset($changes['email']);
                $changes['directory_id'] = $id;
                $changes['directory_connection_id'] = $connection_id;
                $notes = $this->model->apply_directory_fields($company_id, $client_id, $learner, $changes, $by);
                $this->model->add_change($company_id, $client_id, $connection_id, $run, (int) $learner['id'], $id, 'Update', 'Applied', array(
                    'name' => trim($user['first_name'].' '.$user['last_name']),
                    'linked' => true,
                    'source' => $learner['learner_source'],
                    'notes' => $notes
                ));
                $this->training->history($company_id, $client_id, 'learner', (int) $learner['id'], 'Linked To Directory', array(
                    'provider' => $source,
                    'directory_id' => $id
                ), $by);
                $summary['linked']++;
                continue;
            }

            $this->add_learner($company_id, $connection, $run, $id, $user, $program_id, $by, $summary);
        }

        $removals = array();

        foreach ($learners as $learner) {
            $directory_id = (string) $learner['directory_id'];

            if (!in_array($learner['learner_source'], self::DIRECTORY_SOURCES, true)
                || (int) $learner['directory_connection_id'] !== $connection_id
                || $learner['learner_status'] === 'Removed'
                || $directory_id === ''
                || isset($eligible[$directory_id])
                || isset($still_held[(int) $learner['id']])) {
                continue;
            }

            $removals[] = array(
                'learner' => $learner,
                'reason' => $reasons[$directory_id] ?? 'No longer in the directory'
            );
        }

        $settings = $this->training->settings_values($company_id, $program_id);
        $limit = max(0, (int) ($settings['removal_review_limit'] ?? 0));
        $hold = count($removals) > $limit;

        foreach ($removals as $removal) {
            $learner = $removal['learner'];
            $details = array(
                'name' => trim($learner['first_name'].' '.$learner['last_name']),
                'email' => $learner['email'],
                'reason' => $removal['reason']
            );

            if ($hold) {
                $details['limit'] = $limit;
                $details['in_run'] = count($removals);
                $this->model->add_change($company_id, $client_id, $connection_id, $run, (int) $learner['id'], (string) $learner['directory_id'], 'Remove', 'Held', $details);
                $summary['held']++;
                continue;
            }

            $this->learners->set_status($company_id, (int) $learner['id'], 'Removed', self::REMOVED_PREFIX.$removal['reason'], $by);
            $this->model->add_change($company_id, $client_id, $connection_id, $run, (int) $learner['id'], (string) $learner['directory_id'], 'Remove', 'Applied', $details);
            $summary['removed']++;
        }

        return $summary;
    }

    private static function describe_changes(array $learner, array $changes): array
    {
        $out = array();

        foreach ($changes as $field => $value) {
            $out[] = array(
                'field' => $field,
                'from' => (string) ($learner[$field] ?? ''),
                'to' => (string) $value
            );
        }

        return $out;
    }

    private function add_learner(int $company_id, array $connection, string $run, string $id, array $user, int $program_id, int $by, array &$summary): void
    {
        $connection_id = (int) $connection['id'];
        $client_id = (int) $connection['client_id'];
        $fields = array(
            'first_name' => mb_substr($user['first_name'], 0, 120),
            'last_name' => mb_substr($user['last_name'], 0, 120),
            'email' => $user['email'],
            'department' => mb_substr($user['department'], 0, 200),
            'job_title' => mb_substr($user['job_title'], 0, 200),
            'manager_learner_id' => 0,
            'is_manager' => false
        );
        $name = trim($fields['first_name'].' '.$fields['last_name']);
        list($error, $learner_id) = $this->learners->save_learner($company_id, $client_id, 0, $fields, (string) $connection['provider'], $by);

        if ($error !== '' || $learner_id <= 0) {
            $this->model->add_change($company_id, $client_id, $connection_id, $run, 0, $id, 'Add', 'Failed', array(
                'name' => $name,
                'email' => $user['email'],
                'error' => $error !== '' ? $error : 'The learner could not be added.'
            ));
            $summary['failed']++;
            return;
        }

        $learner = $this->learners->get_learner($learner_id, $company_id);
        $this->model->apply_directory_fields($company_id, $client_id, $learner, array(
            'directory_id' => $id,
            'directory_connection_id' => $connection_id
        ), $by);
        $enrolled = false;

        if ($program_id > 0) {
            list($enroll_error, $count) = $this->learners->enroll($company_id, $program_id, array($learner_id), $by);
            $enrolled = $enroll_error === '' && $count > 0;
        }

        $this->model->add_change($company_id, $client_id, $connection_id, $run, $learner_id, $id, 'Add', 'Applied', array(
            'name' => $name,
            'email' => $user['email'],
            'enrolled' => $enrolled
        ));
        $summary['added']++;
    }

    /* ---------- Held removals ---------- */

    /** Approves or rejects one held removal. Returns error text, '' on success. */
    public function decide(int $company_id, int $change_id, bool $approve, int $by): string
    {
        $change = $this->model->get_change($change_id, $company_id);

        if ($change === null || $change['change_type'] !== 'Remove') {
            return 'Change not found.';
        }

        if ($change['change_status'] !== 'Held') {
            return 'This removal was already decided.';
        }

        $learner = $change['learner_id'] !== null ? $this->learners->get_learner((int) $change['learner_id'], $company_id) : null;

        if ($approve) {
            if ($learner !== null && $learner['learner_status'] !== 'Removed' && in_array($learner['learner_source'], self::DIRECTORY_SOURCES, true)) {
                $details = json_decode((string) $change['details'], true);
                $reason = is_array($details) && !empty($details['reason']) ? (string) $details['reason'] : 'No longer in the directory';
                $this->learners->set_status($company_id, (int) $learner['id'], 'Removed', self::REMOVED_PREFIX.$reason, $by);
            }
            $this->model->decide_change($company_id, $change, 'Approved', array(), $by);
        } else {
            if ($learner !== null && in_array($learner['learner_source'], self::DIRECTORY_SOURCES, true)) {
                $this->model->apply_directory_fields($company_id, (int) $learner['client_id'], $learner, array(
                    'learner_source' => 'Manual'
                ), $by);
            }
            $this->model->decide_change($company_id, $change, 'Rejected', array(
                'kept' => 'Kept and now managed by hand, so sync will not remove them'
            ), $by);
        }

        $this->training->history($company_id, (int) $change['client_id'], 'directory_connection', (int) $change['connection_id'], $approve ? 'Removal Approved' : 'Removal Rejected', array(
            'change_id' => (int) $change['id'],
            'learner_id' => (int) $change['learner_id']
        ), $by);

        if ($learner !== null) {
            $this->training->history($company_id, (int) $change['client_id'], 'learner', (int) $learner['id'], $approve ? 'Directory Removal Approved' : 'Directory Removal Rejected', array(
                'change_id' => (int) $change['id']
            ), $by);
        }

        return '';
    }
}
