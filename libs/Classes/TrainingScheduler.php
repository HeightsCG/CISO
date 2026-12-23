<?php
/**
 * The monthly Training run (bin/training-worker.php). Safe to run every few
 * minutes: everything is keyed by person, assignment and program month, and
 * a database lock stops two runs overlapping.
 *
 * For each Active assignment, once the client's Send Day and Send Time have
 * passed in the client's time zone, the assignment's current month is
 * worked out. Past the program's last month it is Completed. Otherwise, when
 * that month holds a Published module, every live person of the client gets
 * a send for it (a person added later in the month gets it on the next run),
 * due when the Due Window ends. Then each person gets one email covering
 * their sends not emailed yet.
 */
class TrainingScheduler
{
    private $training;

    private $clients;

    private $programs;

    private $sends;

    private $settings_cache = array();

    public function __construct()
    {
        $this->training = new TrainingModel();
        $this->clients = new TrainingClientsModel();
        $this->programs = new TrainingProgramsModel();
        $this->sends = new TrainingSendsModel();
    }

    /** A moment as the app stores datetimes (PHP default time zone). */
    public static function db_time(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    private function settings(int $company_id, int $client_id): array
    {
        $key = $company_id.'|'.$client_id;

        if (!isset($this->settings_cache[$key])) {
            $this->settings_cache[$key] = $this->training->settings($company_id, $client_id);
        }

        return $this->settings_cache[$key];
    }

    /** This calendar month's send moment for the firm, in $local's time zone. */
    public function send_moment(int $company_id, int $client_id, DateTimeImmutable $local): DateTimeImmutable
    {
        $settings = $this->settings($company_id, $client_id);
        $day = max(1, min(28, (int) $settings['send_day']));
        $time = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $settings['send_time']) ? (string) $settings['send_time'] : TrainingSettings::defaults()['send_time'];

        return new DateTimeImmutable($local->format('Y-m-').sprintf('%02d', $day).' '.$time.':00', $local->getTimezone());
    }

    /** Runs at $now for one firm, or every firm ($only_firm 0). Returns counts. */
    public function run(DateTimeImmutable $now, int $only_firm = 0, bool $sync_directories = false): array
    {
        $totals = array(
            'status' => 'ok',
            'sends' => 0,
            'emails' => 0,
            'completed' => 0,
            'phish_sends' => 0,
            'directory_syncs' => 0
        );

        if (!TrainingModel::schema_ready()) {
            $totals['status'] = 'not ready';
            return $totals;
        }

        if (!$this->sends->acquire_run_lock()) {
            $totals['status'] = 'locked';
            return $totals;
        }

        try {
            if ($sync_directories) {
                $totals['directory_syncs'] = $this->sync_directories($only_firm, $now);
            }

            $firms = array();

            foreach ($this->clients->active_assignments($only_firm) as $assignment) {
                $firms[(int) $assignment['company_id']] = true;
                list($sent, $completed) = $this->run_assignment($assignment, $now);
                $totals['sends'] += $sent;
                $totals['completed'] += $completed;
            }

            foreach (array_keys($firms) as $company_id) {
                $totals['emails'] += $this->send_emails($company_id, $now);
            }

            $totals['phish_sends'] = $this->run_phishing($now, $only_firm);
        } finally {
            $this->sends->release_run_lock();
        }

        return $totals;
    }

    /**
     * Runs each Active phishing campaign: once its Send Day and the client's Send
     * Time have passed this month, the month's email goes to every live person as
     * one test. Past the last month the assignment is Completed. A month with no
     * email sends nothing. A test is keyed by assignment and month and its
     * targets by person, so a re-run resumes a test cut short and never doubles
     * one. Returns the number of emails sent (logged only off production).
     */
    private function run_phishing(DateTimeImmutable $now, int $only_firm): int
    {
        if (!TrainingPhishModel::phish_ready()) {
            return 0;
        }

        $campaigns = new TrainingPhishCampaignsModel();
        $delivered = 0;

        foreach ($campaigns->active_assignments($only_firm) as $assignment) {
            $delivered += $this->run_phish_assignment($campaigns, $assignment, $now);
        }

        return $delivered;
    }

    private function run_phish_assignment(TrainingPhishCampaignsModel $campaigns, array $assignment, DateTimeImmutable $now): int
    {
        $company_id = (int) $assignment['company_id'];
        $client_id = (int) $assignment['client_id'];
        $months = (int) $assignment['campaign_months'];
        $local = $now->setTimezone($this->training->client_zone($client_id, $company_id));
        $moment = $this->send_moment($company_id, $client_id, $local)->setDate((int) $local->format('Y'), (int) $local->format('n'), (int) $assignment['send_day']);
        $month = $local->format('Y-m');
        $number = TrainingClientsModel::current_month($assignment, $month);

        if ($number < 1 || $months === 0) {
            return 0;
        }

        if ($number > $months) {
            $campaigns->complete($company_id, $assignment);
            return 0;
        }

        if ($local < $moment) {
            return 0;
        }

        $model = new TrainingPhishModel();
        $test = $model->month_test($company_id, (int) $assignment['id'], $number);
        $connection = (new TrainingDirectoryModel())->client_connection($company_id, $client_id);
        $when = self::db_time($now);

        if ($test !== null && $test['test_status'] === 'Done') {
            return 0;
        }

        $people = $this->clients->people($company_id, $client_id);

        if ($test === null) {
            $template_id = $campaigns->template_for_month((int) $assignment['campaign_id'], $number, $company_id);

            if ($template_id === 0 || count($people) === 0) {
                return 0;
            }

            $provider = $connection === null ? null : (string) $connection['provider'];
            $test_id = $model->create_test($company_id, $client_id, (int) $assignment['id'], $number, $month, $model->get_template($template_id, $company_id), $provider, $when);
            $test = $model->get_test($test_id, $company_id);
        }

        $firm = $this->training->get_firm($company_id) ?? array();
        $client = $this->training->get_client($client_id, $company_id) ?? array();
        $delivered = 0;

        foreach ($people as $person) {
            $target_id = $model->create_target($company_id, (int) $test['id'], $client_id, $person);

            if ($target_id === 0) {
                continue;
            }

            list($ok, $error) = TrainingPhishMailer::deliver($test, $model->get_target($target_id, $company_id), $client, $firm, $connection);
            $model->mark_delivered($company_id, $target_id, $error, $when);

            if ($error === '') {
                $delivered++;
            }
        }

        $model->finish_test($company_id, (int) $test['id'], $when);

        return $delivered;
    }

    /** Returns array(sends created, 1 when completed). */
    private function run_assignment(array $assignment, DateTimeImmutable $now): array
    {
        $company_id = (int) $assignment['company_id'];
        $client_id = (int) $assignment['client_id'];
        $local = $now->setTimezone($this->training->client_zone($client_id, $company_id));
        $moment = $this->send_moment($company_id, $client_id, $local);

        if ($local < $moment) {
            return array(0, 0);
        }

        $month = $local->format('Y-m');
        $number = TrainingClientsModel::current_month($assignment, $month);

        if ($number < 1 || (int) $assignment['program_months'] === 0) {
            return array(0, 0);
        }

        if ($number > (int) $assignment['program_months']) {
            $this->clients->complete($company_id, $assignment);
            return array(0, 1);
        }

        $month_row = $this->programs->module_for_month((int) $assignment['program_id'], $number, $company_id);

        if ($month_row === null || $month_row['module_status'] !== 'Published') {
            return array(0, 0);
        }

        $due = self::db_time($local->modify('+'.max(1, (int) $this->settings($company_id, $client_id)['due_window_days']).' days'));
        $created = 0;

        foreach ($this->clients->people($company_id, $client_id) as $person) {
            if ($this->sends->create_send($company_id, $client_id, (int) $person['id'], (int) $assignment['id'], $number, (int) $month_row['module_id'], (string) $month_row['module_title'], $month, $due) > 0) {
                $created++;
            }
        }

        return array($created, 0);
    }

    /** One email per person and month, covering every send not emailed yet. Returns emails sent. */
    private function send_emails(int $company_id, DateTimeImmutable $now): int
    {
        $groups = array();

        foreach ($this->sends->unemailed($company_id, self::db_time($now)) as $send) {
            $groups[$send['person_id'].'|'.$send['calendar_month']][] = $send;
        }

        $firm = $this->training->get_firm($company_id) ?? array();
        $count = 0;

        foreach ($groups as $sends) {
            $first = $sends[0];
            $client_id = (int) $first['client_id'];
            $client = $this->training->get_client($client_id, $company_id) ?? array();
            $local = $now->setTimezone($this->training->client_zone($client_id, $company_id));
            $person = array(
                'id' => (int) $first['person_id'],
                'person_name' => (string) $first['person_name'],
                'email' => (string) $first['email']
            );
            list($subject, $body) = TrainingMailer::compose($this->settings($company_id, $client_id), $firm, $client, $person, $sends, $local);

            if (TrainingMailer::send($company_id, $client_id, $person, (string) $first['calendar_month'], $subject, $body, self::db_time($now)) > 0) {
                foreach ($sends as $send) {
                    $this->sends->mark_emailed($company_id, (int) $send['id'], self::db_time($now));
                }
                $count++;
            }
        }

        return $count;
    }

    /** Reads each Connected directory once a day. A failure is recorded on its connection and never stops the run. */
    private function sync_directories(int $only_firm, DateTimeImmutable $now): int
    {
        $synced = 0;
        $connections = (new TrainingDirectoryModel())->due_for_sync(self::db_time($now->modify('-1 day')));
        $sync = count($connections) > 0 ? new TrainingDirectorySync() : null;

        foreach ($connections as $connection) {
            if ($only_firm > 0 && (int) $connection['company_id'] !== $only_firm) {
                continue;
            }
            try {
                $sync->run((int) $connection['company_id'], (int) $connection['id'], 0);
                $synced++;
            } catch (Throwable $e) {
                error_log('[training-worker] directory sync '.(int) $connection['id'].' failed: '.$e->getMessage());
            }
        }

        return $synced;
    }
}
