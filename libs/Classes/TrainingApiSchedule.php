<?php
/**
 * Schedule, monthly email and renewal API actions (training_schedule_*).
 * The email log and Needs Attention are read by firm staff; starting a
 * waiting renewal needs program.launch; sending an invite needs learners.manage.
 */
trait TrainingApiSchedule
{
    private $schedule_model_instance = null;

    private function schedule_model(): TrainingScheduleModel
    {
        if ($this->schedule_model_instance === null) {
            $this->schedule_model_instance = new TrainingScheduleModel();
        }

        return $this->schedule_model_instance;
    }

    private static function schedule_month_label(string $calendar_month): string
    {
        $moment = DateTime::createFromFormat('!Y-m', $calendar_month);

        return $moment === false ? $calendar_month : $moment->format('F Y');
    }

    /** The firm's email log, optionally for one client (0 = own team) and one month. */
    public function training_schedule_emailsAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $client = $this->t_input('client_id');
        $month = $this->t_input('month');
        $client_id = null;

        if ($client !== '') {
            if (!ctype_digit($client)) {
                $this->t_fail('Client not found.');
                return;
            }
            if ($this->t_client_or_fail((int) $client) === null) {
                return;
            }
            $client_id = (int) $client;
        }

        if ($month !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $this->t_fail('Choose a month.');
            return;
        }

        $rows = array();

        foreach ($this->schedule_model()->email_log($company_id, $client_id, $month) as $row) {
            $rows[] = array(
                'id' => (int) $row['id'],
                'learner' => trim((string) $row['first_name'].' '.(string) $row['last_name']),
                'to_email' => $row['to_email'],
                'client_name' => (string) $row['client_name'],
                'month' => self::schedule_month_label((string) $row['calendar_month']),
                'subject' => $row['subject'],
                'delivery_status' => $row['delivery_status']
            );
        }

        $this->t_ok('Loaded', array(
            'emails' => $rows
        ));
    }

    /** One logged message exactly as it was (or would have been) sent. */
    public function training_schedule_emailAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $email = $this->schedule_model()->get_email(TrainingAccess::firm_id(), $this->t_int('email_id'));

        if ($email === null) {
            $this->t_fail('Message not found.');
            return;
        }

        $this->t_ok('Loaded', array(
            'email' => array(
                'id' => (int) $email['id'],
                'learner' => trim((string) $email['first_name'].' '.(string) $email['last_name']),
                'to_email' => $email['to_email'],
                'month' => self::schedule_month_label((string) $email['calendar_month']),
                'subject' => $email['subject'],
                'body' => $email['body'],
                'delivery_status' => $email['delivery_status'],
                'delivery_note' => $email['delivery_note'],
                'item_count' => count((array) json_decode((string) $email['assignment_ids'], true))
            )
        ));
    }

    /** Needs Attention for the programs list. */
    public function training_schedule_attentionAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $items = (new TrainingScheduler())->needs_attention(TrainingAccess::firm_id(), new DateTimeImmutable('now'));
        $can_launch = TrainingAccess::can('program.launch');

        foreach ($items as $i => $item) {
            $items[$i]['can_start'] = $can_launch && !empty($item['can_start']);
        }

        $this->t_ok('Loaded', array(
            'items' => $items
        ));
    }

    /** Starts a waiting renewal: the extension (Extend) or the renewal draft's launch (Start Another Program). */
    public function training_schedule_renewal_startAction()
    {
        if (!TrainingAccess::api_allows('program.launch')) {
            return;
        }

        $program = $this->t_program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $error = (new TrainingScheduler())->start_renewal(TrainingAccess::firm_id(), (int) $program['id'], TrainingAccess::user_id(), new DateTimeImmutable('now'));

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $this->t_ok('Renewal started. Waiting learners continue at the next scheduled run.');
    }

    /**
     * A new set-password link for a learner, emailed when training email is
     * live and logged otherwise. The link itself goes back to the browser only
     * outside production. A learner who already set a password gets a new
     * link only from a firm admin with a reason.
     */
    public function training_schedule_inviteAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        list($error, $url) = (new TrainingMailer())->invite(TrainingAccess::firm_id(), $this->t_int('learner_id'), TrainingAccess::is_firm_admin(), $this->t_input('reason'), TrainingAccess::user_id());

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        if (Main::get_environment() === 'production') {
            $this->t_ok(TrainingMailer::live_enabled() ? 'Invite sent.' : 'Invite logged. Training email is not live, so it was not sent.');
            return;
        }

        $this->t_ok(TrainingMailer::live_enabled() ? 'Invite sent.' : 'Invite logged. Email is not live here, so share the link yourself.', array(
            'invite_url' => $url
        ));
    }
}
