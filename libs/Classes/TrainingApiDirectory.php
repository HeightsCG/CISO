<?php
/**
 * Microsoft 365 and Google Workspace directory API actions
 * (training_directory_*). Staff may list; every change needs
 * directory.manage (firm admin). Tokens, secrets and the Google admin email
 * are never sent to the browser.
 */
trait TrainingApiDirectory
{
    private $directory_model_instance = null;

    private function directory_model(): TrainingDirectoryModel
    {
        if ($this->directory_model_instance === null) {
            $this->directory_model_instance = new TrainingDirectoryModel();
        }

        return $this->directory_model_instance;
    }

    private function directory_connection_or_fail(int $connection_id)
    {
        $connection = $this->directory_model()->get_connection($connection_id, TrainingAccess::firm_id());

        if ($connection === null) {
            $this->t_fail('Connection not found.');
        }

        return $connection;
    }

    private function directory_program_ok(int $client_id, int $program_id): bool
    {
        if ($program_id === 0) {
            return true;
        }

        $learners = new TrainingLearnersModel();

        foreach ($learners->programs_for_client(TrainingAccess::firm_id(), $client_id) as $program) {
            if ((int) $program['id'] === $program_id) {
                return true;
            }
        }

        return false;
    }

    private static function directory_domain_ok(string $domain): bool
    {
        return preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $domain) === 1;
    }

    private static function directory_change_summary(array $row): string
    {
        $details = json_decode((string) $row['details'], true);
        $details = is_array($details) ? $details : array();

        if (!empty($details['event'])) {
            return (string) $details['event'].': '.(string) ($details['error'] ?? '');
        }

        if (!empty($details['error'])) {
            return (string) $details['error'];
        }

        if (!empty($details['linked'])) {
            return 'Linked to an existing '.(string) ($details['source'] ?? 'Manual').' learner with the same email.';
        }

        $labels = array(
            'first_name' => 'First Name',
            'last_name' => 'Last Name',
            'email' => 'Email',
            'department' => 'Department',
            'job_title' => 'Job Title'
        );

        if (!empty($details['changed']) && is_array($details['changed']) && is_array($details['changed'][0] ?? null)) {
            $parts = array();
            foreach ($details['changed'] as $change) {
                $label = $labels[$change['field']] ?? $change['field'];
                $parts[] = $label.' changed to '.($change['to'] === '' ? 'blank' : $change['to']);
            }
            return implode('; ', $parts).'.';
        }

        $text = '';

        if (!empty($details['reason'])) {
            $text = (string) $details['reason'].'.';
        }

        if ($row['change_type'] === 'Add' && !empty($details['enrolled'])) {
            $text = 'Enrolled in the connection program.';
        }

        if ($row['change_type'] === 'Return') {
            $text = 'Back in the directory. Training history restored.';
        }

        if (!empty($details['kept'])) {
            $text .= ($text !== '' ? ' ' : '').(string) $details['kept'].'.';
        }

        if (!empty($details['closed'])) {
            $text .= ($text !== '' ? ' ' : '').(string) $details['closed'].'.';
        }

        return $text;
    }

    private static function directory_when(string $datetime): string
    {
        $time = strtotime($datetime);

        return $time === false ? '' : date('M j, Y g:i A', $time);
    }

    public function training_directory_listAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        $firm = TrainingAccess::firm_id();
        $model = $this->directory_model();
        $manage = TrainingAccess::can('directory.manage');
        list($ms_client_id) = TrainingDirectorySync::ms_credentials();
        $google_key = TrainingDirectorySync::google_key();
        $ready = array(
            'Microsoft' => TrainingDirectorySync::ms_configured() && TrainingCrypto::configured(),
            'Google' => $google_key !== null && TrainingCrypto::configured()
        );
        $connections = array();

        foreach ($model->connections($firm) as $row) {
            $item = array(
                'id' => (int) $row['id'],
                'client_id' => (int) $row['client_id'],
                'client_name' => (int) $row['client_id'] === 0 ? 'Own Team' : (string) $row['client_name'],
                'provider' => $row['provider'],
                'tenant_ref' => $row['tenant_ref'],
                'status' => $row['connection_status'],
                'include_mode' => $row['include_mode'],
                'groups' => TrainingDirectoryModel::groups_of($row),
                'exclude_service' => (int) $row['exclude_service_accounts'] === 1,
                'program_id' => (int) $row['program_id'],
                'program_title' => (string) $row['program_title'],
                'last_sync_at' => (string) $row['last_sync_at'],
                'last_sync_label' => self::directory_when((string) $row['last_sync_at']),
                'last_sync_status' => (string) $row['last_sync_status'],
                'last_error' => (string) $row['last_error'],
                'learner_count' => (int) $row['learner_count'],
                'held_count' => (int) $row['held_count'],
                'has_admin_email' => (int) $row['has_admin_email'] === 1,
                'not_ready' => $ready[$row['provider']] ? '' : ($row['provider'] === 'Microsoft' ? 'Microsoft is not configured.' : 'Google is not configured.')
            );

            if ($manage) {
                $exclusions = TrainingDirectoryModel::exclusions_of($row);
                $item['exclusions'] = implode("\n", array_merge($exclusions['ids'], $exclusions['patterns']));

                if ($row['provider'] === 'Microsoft' && $ms_client_id !== '') {
                    $item['consent_url'] = TrainingDirectoryMicrosoft::consent_url((string) $row['tenant_ref'], $ms_client_id, (string) $row['state_token'], TrainingDirectorySync::redirect_uri());
                }
            }

            $connections[] = $item;
        }

        $held = array();

        foreach ($model->held_changes($firm) as $row) {
            $details = json_decode((string) $row['details'], true);
            $held[] = array(
                'id' => (int) $row['id'],
                'connection_id' => (int) $row['connection_id'],
                'name' => trim($row['first_name'].' '.$row['last_name']),
                'email' => (string) $row['email'],
                'reason' => (string) ($details['reason'] ?? ''),
                'date_label' => self::directory_when((string) $row['date_created'])
            );
        }

        $changes = array();
        $client_names = array();

        foreach ($connections as $item) {
            $client_names[$item['id']] = $item['client_name'];
        }

        foreach ($model->recent_changes($firm, 200) as $row) {
            $details = json_decode((string) $row['details'], true);
            $name = trim($row['first_name'].' '.$row['last_name']);

            if ($name === '' && is_array($details) && !empty($details['name'])) {
                $name = (string) $details['name'];
            }

            $changes[] = array(
                'id' => (int) $row['id'],
                'learner_id' => (int) $row['learner_id'],
                'client_name' => $client_names[(int) $row['connection_id']] ?? '',
                'provider' => $row['provider'],
                'name' => $name,
                'type' => $row['change_type'],
                'status' => $row['change_status'],
                'summary' => self::directory_change_summary($row),
                'date_label' => self::directory_when((string) $row['date_created']),
                'decided_by' => trim((string) $row['decided_by_name'])
            );
        }

        $this->t_ok('', array(
            'can_manage' => $manage,
            'connections' => $connections,
            'held' => $held,
            'changes' => $changes,
            'google_client_id' => $manage && $google_key !== null ? $google_key['client_id'] : '',
            'google_scopes' => TrainingDirectoryGoogle::SCOPES,
            'ms_permissions' => TrainingDirectoryMicrosoft::PERMISSIONS
        ));
    }

    public function training_directory_programsAction()
    {
        if (!TrainingAccess::api_allows('directory.manage')) {
            return;
        }

        $client_id = $this->t_int('client_id');

        if ($this->t_client_or_fail($client_id) === null) {
            return;
        }

        $learners = new TrainingLearnersModel();
        $programs = array();

        foreach ($learners->programs_for_client(TrainingAccess::firm_id(), $client_id) as $row) {
            $programs[] = array(
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'status' => $row['program_status']
            );
        }

        $this->t_ok('', array(
            'programs' => $programs
        ));
    }

    public function training_directory_createAction()
    {
        if (!TrainingAccess::api_allows('directory.manage')) {
            return;
        }

        $firm = TrainingAccess::firm_id();
        $client_id = $this->t_int('client_id');
        $provider = $this->t_input('provider');
        $tenant = strtolower($this->t_input('tenant_ref'));
        $admin_email = strtolower($this->t_input('admin_email'));
        $program_id = $this->t_int('program_id');

        if ($this->t_client_or_fail($client_id) === null) {
            return;
        }

        if (!TrainingCrypto::configured()) {
            $this->t_fail('Directory connections need the training encryption key in app.ini.');
            return;
        }

        if (!in_array($provider, TrainingDirectoryModel::PROVIDERS, true)) {
            $this->t_fail('Choose Microsoft 365 or Google Workspace.');
            return;
        }

        if ($provider === 'Microsoft' && !TrainingDirectorySync::ms_configured()) {
            $this->t_fail('Microsoft is not configured.');
            return;
        }

        if ($provider === 'Google' && !TrainingDirectorySync::google_configured()) {
            $this->t_fail('Google is not configured.');
            return;
        }

        if ($provider === 'Microsoft' && !TrainingDirectoryMicrosoft::valid_tenant($tenant)) {
            $this->t_fail('Enter the tenant ID or domain, for example contoso.onmicrosoft.com.');
            return;
        }

        if ($provider === 'Google') {
            if (!self::directory_domain_ok($tenant)) {
                $this->t_fail('Enter the Google Workspace domain, for example example.com.');
                return;
            }
            if (!filter_var($admin_email, FILTER_VALIDATE_EMAIL) || mb_strlen($admin_email) > 255) {
                $this->t_fail('Enter the client admin email that Google access acts as.');
                return;
            }
            if (!TrainingDirectoryModel::admin_domain_matches($tenant, $admin_email)) {
                $this->t_fail('The client admin email must be in the Workspace domain '.$tenant.'.');
                return;
            }
        } else {
            $admin_email = '';
        }

        if (!$this->directory_program_ok($client_id, $program_id)) {
            $this->t_fail('Choose a program of this client.');
            return;
        }

        if ($this->directory_model()->client_connection($firm, $client_id) !== null) {
            $this->t_fail('This client already has a directory connection.');
            return;
        }

        if ($this->directory_model()->tenant_in_use($provider, $tenant, 0)) {
            $this->t_fail('Another connection already reads this directory. Each directory can have only one connection.');
            return;
        }

        $id = $this->directory_model()->create_connection($firm, $client_id, $provider, $tenant, $admin_email, $program_id, TrainingAccess::user_id());

        $this->t_ok('Connection added. Send the approval to the client administrator, then check the connection.', array(
            'connection_id' => $id
        ));
    }

    public function training_directory_saveAction()
    {
        if (!TrainingAccess::api_allows('directory.manage')) {
            return;
        }

        $connection = $this->directory_connection_or_fail($this->t_int('connection_id'));

        if ($connection === null) {
            return;
        }

        $client_id = (int) $connection['client_id'];
        $tenant = strtolower($this->t_input('tenant_ref'));
        $admin_email = strtolower($this->t_input('admin_email'));
        $include_mode = $this->t_input('include_mode');
        $program_id = $this->t_int('program_id');
        $groups_in = $this->t_json_input('groups');
        $groups = array();

        if ($connection['provider'] === 'Microsoft' && !TrainingDirectoryMicrosoft::valid_tenant($tenant)) {
            $this->t_fail('Enter the tenant ID or domain.');
            return;
        }

        if ($connection['provider'] === 'Google' && !self::directory_domain_ok($tenant)) {
            $this->t_fail('Enter the Google Workspace domain.');
            return;
        }

        if ($connection['provider'] !== 'Google') {
            $admin_email = '';
        } elseif ($admin_email !== '' && (!filter_var($admin_email, FILTER_VALIDATE_EMAIL) || mb_strlen($admin_email) > 255)) {
            $this->t_fail('Enter a valid client admin email.');
            return;
        }

        if ($connection['provider'] === 'Google') {
            $check_email = $admin_email !== '' ? $admin_email : $this->directory_model()->admin_email($connection);
            if (!TrainingDirectoryModel::admin_domain_matches($tenant, $check_email)) {
                $this->t_fail('The client admin email must be in the Workspace domain '.$tenant.'.');
                return;
            }
        }

        if ($tenant !== strtolower((string) $connection['tenant_ref']) && $this->directory_model()->tenant_in_use((string) $connection['provider'], $tenant, (int) $connection['id'])) {
            $this->t_fail('Another connection already reads this directory. Each directory can have only one connection.');
            return;
        }

        if ($admin_email !== '' && !TrainingCrypto::configured()) {
            $this->t_fail('Directory connections need the training encryption key in app.ini.');
            return;
        }

        if (!in_array($include_mode, array('Everyone', 'Groups'), true)) {
            $this->t_fail('Choose who is included.');
            return;
        }

        foreach (is_array($groups_in) ? $groups_in : array() as $group) {
            $id = is_array($group) ? trim((string) ($group['id'] ?? '')) : '';
            $name = is_array($group) ? trim((string) ($group['name'] ?? '')) : '';
            if (!preg_match('/^[A-Za-z0-9._:@-]{1,255}$/', $id)) {
                $this->t_fail('A chosen group is not valid. Load the groups again.');
                return;
            }
            $groups[$id] = array(
                'id' => $id,
                'name' => mb_substr($name !== '' ? $name : $id, 0, 255)
            );
        }

        if (count($groups) > 100) {
            $this->t_fail('Choose at most 100 groups.');
            return;
        }

        if ($include_mode === 'Groups' && count($groups) === 0) {
            $this->t_fail('Choose at least one group, or include everyone.');
            return;
        }

        if (!$this->directory_program_ok($client_id, $program_id)) {
            $this->t_fail('Choose a program of this client.');
            return;
        }

        list($error, $ids, $patterns) = TrainingDirectoryModel::parse_exclusions($this->t_input('exclusions'));

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $this->directory_model()->save_settings(TrainingAccess::firm_id(), $connection, $tenant, $admin_email, $include_mode, array_values($groups), $program_id, $this->t_input('exclude_service') === '1', $ids, $patterns, TrainingAccess::user_id());

        $reapprove = $tenant !== (string) $connection['tenant_ref'] || $admin_email !== '';

        $this->t_ok($reapprove ? 'Settings saved. The directory changed, so the connection needs approval again.' : 'Settings saved.');
    }

    public function training_directory_checkAction()
    {
        if (!TrainingAccess::api_allows('directory.manage')) {
            return;
        }

        $connection = $this->directory_connection_or_fail($this->t_int('connection_id'));

        if ($connection === null) {
            return;
        }

        $sync = new TrainingDirectorySync();
        list($ok, $message) = $sync->check(TrainingAccess::firm_id(), (int) $connection['id'], TrainingAccess::user_id());

        if (!$ok) {
            $this->t_fail($message);
            return;
        }

        $this->t_ok($message);
    }

    public function training_directory_groupsAction()
    {
        if (!TrainingAccess::api_allows('directory.manage')) {
            return;
        }

        $connection = $this->directory_connection_or_fail($this->t_int('connection_id'));

        if ($connection === null) {
            return;
        }

        $sync = new TrainingDirectorySync();
        list($error, $groups) = $sync->groups(TrainingAccess::firm_id(), (int) $connection['id']);

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $this->t_ok('', array(
            'groups' => $groups
        ));
    }

    public function training_directory_syncAction()
    {
        if (!TrainingAccess::api_allows('directory.manage')) {
            return;
        }

        $connection = $this->directory_connection_or_fail($this->t_int('connection_id'));

        if ($connection === null) {
            return;
        }

        set_time_limit(600);
        $sync = new TrainingDirectorySync();
        list($ok, $message, $summary) = $sync->run(TrainingAccess::firm_id(), (int) $connection['id'], TrainingAccess::user_id());

        if (!$ok) {
            $this->t_fail($message);
            return;
        }

        $this->t_ok($message, array(
            'summary' => $summary
        ));
    }

    public function training_directory_decideAction()
    {
        if (!TrainingAccess::api_allows('directory.manage')) {
            return;
        }

        $decision = $this->t_input('decision');

        if (!in_array($decision, array('Approve', 'Reject'), true)) {
            $this->t_fail('Choose Approve or Reject.');
            return;
        }

        $sync = new TrainingDirectorySync();
        $error = $sync->decide(TrainingAccess::firm_id(), $this->t_int('change_id'), $decision === 'Approve', TrainingAccess::user_id());

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $this->t_ok($decision === 'Approve' ? 'Removal approved. The learner can no longer sign in.' : 'Removal rejected. The learner stays and is now managed by hand.');
    }

    public function training_directory_disconnectAction()
    {
        if (!TrainingAccess::api_allows('directory.manage')) {
            return;
        }

        $connection = $this->directory_connection_or_fail($this->t_int('connection_id'));

        if ($connection === null) {
            return;
        }

        $this->directory_model()->set_connection_status(TrainingAccess::firm_id(), $connection, 'Disconnected', '', 'Disconnected', TrainingAccess::user_id());

        $this->t_ok('Disconnected. Learners and their records are kept.');
    }
}
