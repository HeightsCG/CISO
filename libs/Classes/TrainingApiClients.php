<?php
/**
 * The Training panel on the client page, for ApiController: assigned
 * programs (Assign, Pause, Resume, End), the client's people (Add, Import
 * CSV, Remove, and each person's months), and the Microsoft or Google
 * directory connection. Firm staff only; connecting and disconnecting a
 * directory is for a firm admin. Every action checks the client belongs to
 * the caller's firm.
 */
trait TrainingApiClients
{
    private $training_clients_model = null;

    private function clients_model(): TrainingClientsModel
    {
        if ($this->training_clients_model === null) {
            $this->training_clients_model = new TrainingClientsModel();
        }

        return $this->training_clients_model;
    }

    /** The client when it belongs to the caller's firm; refuses otherwise. */
    private function training_client_or_fail(int $client_id)
    {
        $client = $client_id > 0 ? (new TrainingModel())->get_client($client_id, TrainingAccess::firm_id()) : null;

        if ($client === null) {
            $this->t_fail('Client not found.');
        }

        return $client;
    }

    /** The client's calendar month (YYYY-MM) in its time zone. */
    private function client_month(int $client_id): string
    {
        return (new DateTimeImmutable('now', (new TrainingModel())->client_zone($client_id, TrainingAccess::firm_id())))->format('Y-m');
    }

    private static function month_label(string $month): string
    {
        return DateTimeImmutable::createFromFormat('!Y-m', $month)->format('F Y');
    }

    /** Start Month choices: the last 12 months, this month and the next 12, as value => label. */
    private function start_month_choices(string $month): array
    {
        $base = DateTimeImmutable::createFromFormat('!Y-m', $month);
        $choices = array();

        for ($offset = -12; $offset <= 12; $offset++) {
            $value = $base->modify(($offset >= 0 ? '+' : '').$offset.' months')->format('Y-m');
            $choices[] = array(
                'value' => $value,
                'label' => self::month_label($value)
            );
        }

        return $choices;
    }

    /** Assignments as the panel shows them; an Active one past its last month is completed here. */
    private function client_assignments_payload(int $client_id): array
    {
        $firm = TrainingAccess::firm_id();
        $month = $this->client_month($client_id);
        $out = array();

        foreach ($this->clients_model()->assignments($firm, $client_id) as $row) {
            $current = TrainingClientsModel::current_month($row, $month);

            if ($row['assignment_status'] === 'Active' && $current > (int) $row['program_months']) {
                $this->clients_model()->complete($firm, $row);
                $row['assignment_status'] = 'Completed';
            }

            $out[] = array(
                'id' => (int) $row['id'],
                'program_id' => (int) $row['program_id'],
                'program_name' => $row['program_name'],
                'start_month' => $row['start_month'],
                'started' => self::month_label((string) $row['start_month']),
                'current_month' => $row['assignment_status'] === 'Completed' || $current < 1 ? 0 : $current,
                'months' => (int) $row['program_months'],
                'assignment_status' => $row['assignment_status']
            );
        }

        return $out;
    }

    private function client_people_payload(int $client_id): array
    {
        $firm = TrainingAccess::firm_id();
        $done = (new TrainingSendsModel())->this_month($firm, $client_id, $this->client_month($client_id));
        $out = array();

        foreach ($this->clients_model()->people($firm, $client_id) as $row) {
            $out[] = array(
                'id' => (int) $row['id'],
                'person_name' => $row['person_name'],
                'email' => $row['email'],
                'person_source' => $row['person_source'],
                'this_month' => $done[(int) $row['id']] ?? ''
            );
        }

        return $out;
    }

    private function client_directory_payload(int $client_id): array
    {
        $connection = (new TrainingDirectoryModel())->client_connection(TrainingAccess::firm_id(), $client_id);
        $status = 'Not connected.';

        if ($connection !== null) {
            if ($connection['connection_status'] === 'Connected') {
                $status = 'Connected to '.$connection['provider'].'. People are added and removed automatically.';
            } elseif ($connection['connection_status'] === 'Error') {
                $status = $connection['provider'].' could not be read: '.$connection['last_error'];
            } elseif ($connection['provider'] === 'Microsoft' && !TrainingDirectoryModel::consented($connection)) {
                $status = 'Waiting for the client\'s Microsoft administrator to approve the connection.';
            } else {
                $status = 'Connecting to '.$connection['provider'].'.';
            }
        }

        return array(
            'connected' => $connection !== null,
            'provider' => $connection === null ? '' : $connection['provider'],
            'connection_status' => $connection === null ? '' : $connection['connection_status'],
            'status_text' => $status,
            'consent_url' => $connection !== null && $connection['provider'] === 'Microsoft' && !TrainingDirectoryModel::consented($connection)
                ? TrainingDirectoryMicrosoft::consent_url((string) $connection['tenant_ref'], TrainingDirectorySync::ms_credentials()[0], (string) $connection['state_token'], TrainingDirectorySync::redirect_uri())
                : '',
            'can_manage' => TrainingAccess::is_firm_admin(),
            'microsoft_ready' => TrainingDirectorySync::ms_configured(),
            'google_ready' => TrainingDirectorySync::google_configured()
        );
    }

    /** Everything the panel shows. */
    public function training_client_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        if (!$this->t_ready()) {
            $this->t_ok('', array(
                'assignments' => array(),
                'people' => array(),
                'programs' => array(),
                'start_months' => array(),
                'this_month' => '',
                'directory' => null
            ));
            exit;
        }

        $id = (int) $client['id'];
        $programs = array();

        foreach ((new TrainingProgramsModel())->programs(TrainingAccess::firm_id()) as $program) {
            $programs[] = array(
                'id' => (int) $program['id'],
                'program_name' => $program['program_name'],
                'months' => (int) $program['months']
            );
        }

        $this->t_ok('', array(
            'assignments' => $this->client_assignments_payload($id),
            'people' => $this->client_people_payload($id),
            'programs' => $programs,
            'start_months' => $this->start_month_choices($this->client_month($id)),
            'this_month' => $this->client_month($id),
            'directory' => $this->client_directory_payload($id)
        ));
        exit;
    }

    public function training_client_assignAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $program = (new TrainingProgramsModel())->get_program($this->t_int('program_id'), TrainingAccess::firm_id());
        $start = $this->t_input('start_month');

        if ($program === null) {
            $this->t_fail('Choose a program.');
            exit;
        }

        if (!TrainingClientsModel::valid_month($start)) {
            $this->t_fail('Choose a start month.');
            exit;
        }

        if ((new TrainingProgramsModel())->month_count((int) $program['id'], TrainingAccess::firm_id()) === 0) {
            $this->t_fail('That program has no months yet.');
            exit;
        }

        $this->clients_model()->assign(TrainingAccess::firm_id(), (int) $client['id'], (int) $program['id'], $start, TrainingAccess::user_id());

        $this->t_ok('Program assigned.', array(
            'assignments' => $this->client_assignments_payload((int) $client['id'])
        ));
        exit;
    }

    /** Pause, Resume or End one assignment: change is pause, resume or end. */
    public function training_client_assignment_changeAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $assignment = $this->clients_model()->get_assignment($this->t_int('assignment_id'), $firm, (int) $client['id']);
        $change = $this->t_input('change');

        if ($assignment === null) {
            $this->t_fail('Assignment not found.');
            exit;
        }

        if ($change === 'pause' && $assignment['assignment_status'] === 'Active') {
            $this->clients_model()->pause($firm, $assignment, $this->client_month((int) $client['id']));
            $message = 'Program paused.';
        } elseif ($change === 'resume' && $assignment['assignment_status'] === 'Paused') {
            $this->clients_model()->resume($firm, $assignment, $this->client_month((int) $client['id']));
            $message = 'Program resumed.';
        } elseif ($change === 'remove') {
            $this->clients_model()->remove_assignment($firm, (int) $assignment['id']);
            $message = 'Program removed.';
        } elseif ($change === 'end' && $assignment['assignment_status'] !== 'Completed') {
            $this->clients_model()->complete($firm, $assignment);
            $message = 'Program ended.';
        } else {
            $this->t_fail('That change is not possible for this program.');
            exit;
        }

        $this->t_ok($message, array(
            'assignments' => $this->client_assignments_payload((int) $client['id'])
        ));
        exit;
    }

    public function training_client_person_addAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $name = mb_substr(preg_replace('/\s+/', ' ', $this->t_input('person_name')), 0, 250);
        $email = strtolower($this->t_input('email'));

        if ($name === '') {
            $this->t_fail('Enter a name.');
            exit;
        }

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 255) {
            $this->t_fail('Enter a valid email.');
            exit;
        }

        list($error) = $this->clients_model()->add_or_return(TrainingAccess::firm_id(), (int) $client['id'], $name, $email, 'Manual', TrainingAccess::user_id());

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $this->t_ok('Person added.', array(
            'people' => $this->client_people_payload((int) $client['id'])
        ));
        exit;
    }

    public function training_client_person_removeAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $person = $this->clients_model()->get_person($this->t_int('person_id'), TrainingAccess::firm_id(), (int) $client['id']);

        if ($person === null || $person['removed_at'] !== null) {
            $this->t_fail('Person not found.');
            exit;
        }

        $this->clients_model()->remove_person(TrainingAccess::firm_id(), (int) $person['id']);

        $this->t_ok('Person removed.', array(
            'people' => $this->client_people_payload((int) $client['id'])
        ));
        exit;
    }

    /** Import CSV: multipart POST of csv_file, client_id and csv_token (a file upload, so FormData). */
    public function training_client_importAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $file = $_FILES['csv_file'] ?? null;

        if (!is_array($file) || is_array($file['error'] ?? null) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $this->t_fail('Choose a CSV file.');
            exit;
        }

        if ((int) $file['size'] > 2 * 1024 * 1024) {
            $this->t_fail('That file is too large.');
            exit;
        }

        list($error, $people, $skipped) = TrainingImport::parse((string) file_get_contents((string) $file['tmp_name']));

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $added = 0;

        foreach ($people as $person) {
            list($add_error) = $this->clients_model()->add_or_return(TrainingAccess::firm_id(), (int) $client['id'], $person['name'], $person['email'], 'CSV', TrainingAccess::user_id());
            if ($add_error === '') {
                $added++;
            } else {
                $skipped[] = $add_error;
            }
        }

        $this->t_ok($added.' '.($added === 1 ? 'person' : 'people').' added'.(count($skipped) > 0 ? ', '.count($skipped).' skipped.' : '.'), array(
            'added' => $added,
            'skipped' => $skipped,
            'people' => $this->client_people_payload((int) $client['id'])
        ));
        exit;
    }

    /** One person: each month sent, with the module, their answers and when they finished. */
    public function training_client_personAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $person = $this->clients_model()->get_person($this->t_int('person_id'), $firm, (int) $client['id']);

        if ($person === null) {
            $this->t_fail('Person not found.');
            exit;
        }

        $sends = new TrainingSendsModel();
        $months = array();

        foreach ($sends->person_sends($firm, (int) $person['id']) as $row) {
            $answers = array();
            foreach ($sends->answers((int) $row['id'], $firm) as $answer) {
                $answers[] = array(
                    'question_text' => $answer['question_text'],
                    'chosen_text' => $answer['chosen_text'],
                    'is_correct' => (int) $answer['is_correct'] === 1
                );
            }
            $months[] = array(
                'program_name' => $row['program_name'],
                'month_number' => (int) $row['month_number'],
                'month' => self::month_label((string) $row['calendar_month']),
                'module_title' => $row['module_title'],
                'finished' => $row['finished_at'] === null ? '' : date('M j, Y', strtotime((string) $row['finished_at'])),
                'answers' => $answers
            );
        }

        $this->t_ok('', array(
            'person' => array(
                'id' => (int) $person['id'],
                'person_name' => $person['person_name'],
                'email' => $person['email']
            ),
            'months' => $months
        ));
        exit;
    }

    /**
     * Connect Microsoft (tenant: the client's Microsoft domain or tenant ID;
     * answers with consent_url for the client's administrator) or Google
     * (admin_email: a Google Workspace admin of the client; reads at once).
     */
    public function training_client_directory_connectAction()
    {
        if (!TrainingAccess::api_admin()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $directory = new TrainingDirectoryModel();
        $provider = $this->t_input('provider');

        if ($directory->client_connection($firm, (int) $client['id']) !== null) {
            $this->t_fail('This client is already connected. Disconnect first.');
            exit;
        }

        if ($provider === 'Microsoft') {
            $tenant = strtolower($this->t_input('tenant'));

            if (!TrainingDirectorySync::ms_configured()) {
                $this->t_fail('Connecting to Microsoft is not set up on this site yet: its Microsoft app ID and secret are missing from the site configuration.');
                exit;
            }

            if (!TrainingDirectoryMicrosoft::valid_tenant($tenant)) {
                $this->t_fail('Enter the client\'s Microsoft domain, such as contoso.com.');
                exit;
            }

            if ($directory->tenant_in_use('Microsoft', $tenant, 0)) {
                $this->t_fail('Another client already reads this directory.');
                exit;
            }

            $directory->create_connection($firm, (int) $client['id'], 'Microsoft', $tenant, '', TrainingAccess::user_id());

            $this->t_ok('Send the approval link to the client\'s Microsoft administrator.', array(
                'directory' => $this->client_directory_payload((int) $client['id'])
            ));
            exit;
        }

        if ($provider !== 'Google') {
            $this->t_fail('Choose Microsoft or Google.');
            exit;
        }

        $admin_email = strtolower($this->t_input('admin_email'));

        if (!TrainingDirectorySync::google_configured()) {
            $this->t_fail('Connecting to Google is not set up on this site yet: its Google service account key is missing from the site configuration.');
            exit;
        }

        if (filter_var($admin_email, FILTER_VALIDATE_EMAIL) === false) {
            $this->t_fail('Enter the email of a Google Workspace admin at the client.');
            exit;
        }

        $domain = substr((string) strrchr($admin_email, '@'), 1);

        if ($directory->tenant_in_use('Google', $domain, 0)) {
            $this->t_fail('Another client already reads this directory.');
            exit;
        }

        $id = $directory->create_connection($firm, (int) $client['id'], 'Google', $domain, $admin_email, TrainingAccess::user_id());
        list($ok, $message) = (new TrainingDirectorySync())->run($firm, $id, TrainingAccess::user_id());

        $this->t_ok($ok ? $message : 'Google could not be read: '.$message, array(
            'directory' => $this->client_directory_payload((int) $client['id']),
            'people' => $this->client_people_payload((int) $client['id'])
        ));
        exit;
    }

    /** Reads the directory now instead of waiting for the daily sync. */
    public function training_client_directory_syncAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $connection = (new TrainingDirectoryModel())->client_connection(TrainingAccess::firm_id(), (int) $client['id']);

        if ($connection === null) {
            $this->t_fail('This client is not connected.');
            exit;
        }

        list($ok, $message) = (new TrainingDirectorySync())->run(TrainingAccess::firm_id(), (int) $connection['id'], TrainingAccess::user_id());

        if (!$ok) {
            $this->t_fail($message);
            exit;
        }

        $this->t_ok($message, array(
            'directory' => $this->client_directory_payload((int) $client['id']),
            'people' => $this->client_people_payload((int) $client['id'])
        ));
        exit;
    }

    /** Disconnects; the people stay and are managed by hand from now on. */
    public function training_client_directory_disconnectAction()
    {
        if (!TrainingAccess::api_admin()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $directory = new TrainingDirectoryModel();
        $connection = $directory->client_connection($firm, (int) $client['id']);

        if ($connection === null) {
            $this->t_fail('This client is not connected.');
            exit;
        }

        $this->clients_model()->release_directory_people($firm, (int) $connection['id']);
        $directory->delete_connection($firm, (int) $connection['id']);

        $this->t_ok('Directory disconnected.', array(
            'directory' => $this->client_directory_payload((int) $client['id']),
            'people' => $this->client_people_payload((int) $client['id'])
        ));
        exit;
    }
}
