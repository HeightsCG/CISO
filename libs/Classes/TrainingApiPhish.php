<?php
/**
 * Simulated-phishing actions for ApiController: templates, monthly campaigns and
 * the campaigns assigned to a client. Firm staff only; every template, campaign and client is
 * looked up inside the caller's firm. The public open/click/credential endpoints
 * live on TrainingController, keyed by token, not here.
 */
trait TrainingApiPhish
{
    private $training_phish_model = null;

    private $training_phish_campaigns_model = null;

    private function phish_campaigns_model(): TrainingPhishCampaignsModel
    {
        if ($this->training_phish_campaigns_model === null) {
            $this->training_phish_campaigns_model = new TrainingPhishCampaignsModel();
        }

        return $this->training_phish_campaigns_model;
    }

    private function phish_model(): TrainingPhishModel
    {
        if ($this->training_phish_model === null) {
            $this->training_phish_model = new TrainingPhishModel();
        }

        return $this->training_phish_model;
    }

    private function phish_template_or_fail(int $template_id)
    {
        $template = $template_id > 0 ? $this->phish_model()->get_template($template_id, TrainingAccess::firm_id()) : null;

        if ($template === null) {
            $this->t_fail('Phishing email not found.');
        }

        return $template;
    }

    private function phish_campaign_or_fail(int $campaign_id)
    {
        $campaign = $campaign_id > 0 ? $this->phish_campaigns_model()->get_campaign($campaign_id, TrainingAccess::firm_id()) : null;

        if ($campaign === null) {
            $this->t_fail('Campaign not found.');
        }

        return $campaign;
    }

    private function phish_client_or_fail(int $client_id)
    {
        $client = $client_id > 0 ? (new TrainingModel())->get_client($client_id, TrainingAccess::firm_id()) : null;

        if ($client === null) {
            $this->t_fail('Client not found.');
        }

        return $client;
    }

    /** Validates the posted template fields. Returns array(error, clean fields). */
    private function phish_clean_template(): array
    {
        $name = preg_replace('/\s+/', ' ', $this->t_input('template_name'));
        $sender_name = preg_replace('/\s+/', ' ', $this->t_input('sender_name'));
        $sender_email = mb_strtolower($this->t_input('sender_email'));
        $subject = preg_replace('/\s+/', ' ', $this->t_input('email_subject'));
        $body = TrainingPhishModel::sanitize_html($this->t_input('email_body'));

        if ($name === '' || mb_strlen($name) > 150) {
            return array('Enter a name.', array());
        }

        if ($sender_email === '' || !filter_var($sender_email, FILTER_VALIDATE_EMAIL)) {
            return array('Enter the sender email address the test comes from.', array());
        }

        if ($subject === '' || mb_strlen($subject) > 200) {
            return array('Enter the email subject.', array());
        }

        if ((trim(strip_tags($body)) === '' && strpos($body, '<img') === false) || mb_strlen($body) > TrainingPhishModel::MAX_BODY) {
            return array('Write the email body.', array());
        }

        return array('', array(
            'template_name' => $name,
            'sender_name' => mb_substr($sender_name, 0, 150),
            'sender_email' => $sender_email,
            'email_subject' => $subject,
            'email_body' => $body,
            'lure_kind' => 'Link Click'
        ));
    }

    public function training_phish_templates_listAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if (!$this->t_ready() || !TrainingPhishModel::phish_ready()) {
            $this->t_ok('', array(
                'templates' => array()
            ));
            exit;
        }

        $templates = array();

        foreach ($this->phish_model()->templates(TrainingAccess::firm_id()) as $row) {
            $templates[] = array(
                'id' => (int) $row['id'],
                'template_name' => $row['template_name'],
                'sender_name' => $row['sender_name'],
                'sender_email' => $row['sender_email'],
                'email_subject' => $row['email_subject'],
                'template_status' => (string) $row['template_status']
            );
        }

        $this->t_ok('', array(
            'templates' => $templates
        ));
        exit;
    }

    /** Publishes or unpublishes one template. Draft templates cannot be picked into a campaign. */
    public function training_phish_template_publishAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $template = $this->phish_template_or_fail($this->t_int('template_id'));

        if ($template === null) {
            exit;
        }

        $status = $this->t_input('status') === 'Published' ? 'Published' : 'Draft';
        $this->phish_model()->set_template_status(TrainingAccess::firm_id(), (int) $template['id'], $status);
        $this->t_ok($status === 'Published' ? 'Phishing email published.' : 'Phishing email moved to draft.', array(
            'template_id' => (int) $template['id'],
            'template_status' => $status
        ));
        exit;
    }

    public function training_phish_settings_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $settings = $this->phish_model()->settings(TrainingAccess::firm_id());
        $modules = array();

        foreach ((new TrainingLibraryModel())->modules(TrainingAccess::firm_id()) as $module) {
            if ((string) $module['module_status'] === 'Published' || (int) $module['id'] === $settings['module_id']) {
                $modules[] = array(
                    'id' => (int) $module['id'],
                    'title' => $module['title']
                );
            }
        }

        $this->t_ok('', array(
            'module_id' => $settings['module_id'],
            'message_text' => $settings['message'],
            'modules' => $modules
        ));
        exit;
    }

    public function training_phish_settings_saveAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $module_id = $this->t_int('module_id');
        $message = trim(str_replace("\r\n", "\n", $this->t_input('message_text')));

        if ($module_id <= 0 || (new TrainingLibraryModel())->get_module($module_id, TrainingAccess::firm_id()) === null) {
            $this->t_fail('Choose the training.');
            exit;
        }

        if ($message === '' || mb_strlen($message) > 2000) {
            $this->t_fail('Enter a message of up to 2,000 characters.');
            exit;
        }

        $this->phish_model()->save_settings(TrainingAccess::firm_id(), $module_id, $message, TrainingAccess::user_id());
        $this->t_ok('Phishing settings saved.');
        exit;
    }

    public function training_phish_template_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $template = $this->phish_template_or_fail($this->t_int('template_id'));

        if ($template === null) {
            exit;
        }

        $this->t_ok('', array(
            'template' => array(
                'id' => (int) $template['id'],
                'template_name' => $template['template_name'],
                'sender_name' => $template['sender_name'],
                'sender_email' => $template['sender_email'],
                'email_subject' => $template['email_subject'],
                'email_body' => (string) $template['email_body'],
                'template_status' => (string) $template['template_status']
            )
        ));
        exit;
    }

    public function training_phish_template_saveAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        list($error, $fields) = $this->phish_clean_template();

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $template_id = $this->t_int('template_id');

        if ($template_id > 0) {
            if ($this->phish_template_or_fail($template_id) === null) {
                exit;
            }
            $this->phish_model()->save_template($firm, $template_id, $fields);
            $this->t_ok('Phishing email saved.', array(
                'template_id' => $template_id
            ));
            exit;
        }

        $new_id = $this->phish_model()->create_template($firm, $fields, TrainingAccess::user_id());

        $this->t_ok('Phishing email created.', array(
            'template_id' => $new_id
        ));
        exit;
    }

    public function training_phish_send_testAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $to = trim((string) Session::get('user_email'));

        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->t_fail('Your account has no email address to send a test to.');
            exit;
        }

        $subject = preg_replace('/\s+/', ' ', $this->t_input('email_subject'));
        $body = TrainingPhishModel::sanitize_html($this->t_input('email_body'));

        if ($subject === '' || (trim(strip_tags($body)) === '' && strpos($body, '<img') === false)) {
            $this->t_fail('Add a subject and a body before sending a test.');
            exit;
        }

        $first = trim((string) Session::get('first_name'));
        $full = trim($first.' '.trim((string) Session::get('last_name')));
        $firm = (new TrainingModel())->get_firm(TrainingAccess::firm_id());
        $firm_name = (string) ($firm['company_name'] ?? Main::site_name());

        $values = array(
            'PERSON_NAME' => $full === '' ? $to : $full,
            'FIRST_NAME' => $first === '' ? 'there' : $first,
            'EMAIL' => $to,
            'CLIENT_NAME' => $firm_name,
            'FIRM_NAME' => $firm_name
        );

        $subject = TrainingSettings::fill($subject, $values);
        $sample_link = Main::get_base_domain().'/training/phishtaught/token/sample';
        $html = str_replace('%%PHISH_LINK%%', $sample_link, TrainingSettings::fill($body, $values));

        $sent = (new Notifications())->send_email(array(array('email' => $to)), array(), '[Phishing test] '.$subject, $html);

        if (!$sent) {
            $this->t_fail('The test email could not be sent. Check the mail settings.');
            exit;
        }

        $this->t_ok('Test email sent to '.$to.'.');
        exit;
    }

    public function training_phish_template_deleteAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $template = $this->phish_template_or_fail($this->t_int('template_id'));

        if ($template === null) {
            exit;
        }

        $this->phish_model()->delete_template(TrainingAccess::firm_id(), (int) $template['id']);

        $this->t_ok('Phishing email deleted.');
        exit;
    }

    /* ---------------------------------------------------------- campaigns */

    private function phish_month_or_fail(int $campaign_id, int $month_id)
    {
        $month = $this->phish_campaigns_model()->get_month($month_id, $campaign_id, TrainingAccess::firm_id());

        if ($month === null) {
            $this->t_fail('Month not found.');
        }

        return $month;
    }

    private function phish_months_payload(int $campaign_id): array
    {
        $months = array();

        foreach ($this->phish_campaigns_model()->months($campaign_id, TrainingAccess::firm_id()) as $month) {
            $months[] = array(
                'id' => $month['id'],
                'month_number' => $month['month_number'],
                'template_id' => $month['template_id'],
                'template_name' => $month['template_name']
            );
        }

        return $months;
    }

    private static function phish_campaign_error(string $name, string $description): string
    {
        if ($name === '') {
            return 'Enter a name.';
        }

        if (mb_strlen($name) > 200) {
            return 'The name is too long.';
        }

        if (mb_strlen($description) > 1000) {
            return 'The description is too long.';
        }

        return '';
    }

    private function phish_campaign_choices(): array
    {
        $campaigns = array();

        foreach ($this->phish_campaigns_model()->campaigns(TrainingAccess::firm_id()) as $row) {
            $campaigns[] = array(
                'id' => (int) $row['id'],
                'campaign_name' => $row['campaign_name'],
                'campaign_description' => $row['campaign_description'],
                'months' => (int) $row['months'],
                'empty_months' => (int) $row['empty_months'],
                'complete' => (int) $row['months'] > 0 && (int) $row['empty_months'] === 0,
                'clients_assigned' => (int) $row['clients_assigned']
            );
        }

        return $campaigns;
    }

    public function training_phish_campaigns_listAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $this->t_ok('', array(
            'campaigns' => $this->t_ready() && TrainingPhishModel::phish_ready() ? $this->phish_campaign_choices() : array()
        ));
        exit;
    }

    public function training_phish_campaigns_createAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $name = preg_replace('/\s+/', ' ', $this->t_input('campaign_name'));
        $description = preg_replace('/\s+/', ' ', $this->t_input('campaign_description'));
        $error = self::phish_campaign_error($name, $description);

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $id = $this->phish_campaigns_model()->create_campaign(TrainingAccess::firm_id(), $name, $description, TrainingAccess::user_id());

        $this->t_ok('Campaign created.', array(
            'campaign_id' => $id
        ));
        exit;
    }

    /** The campaign page: name, months, and the phishing emails a month can use. */
    public function training_phish_campaigns_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        $templates = array();

        foreach ($this->phish_model()->published_templates(TrainingAccess::firm_id()) as $row) {
            $templates[] = array(
                'id' => (int) $row['id'],
                'template_name' => $row['template_name']
            );
        }

        $this->t_ok('', array(
            'campaign' => array(
                'id' => (int) $campaign['id'],
                'campaign_name' => $campaign['campaign_name'],
                'campaign_description' => $campaign['campaign_description']
            ),
            'months' => $this->phish_months_payload((int) $campaign['id']),
            'templates' => $templates
        ));
        exit;
    }

    public function training_phish_campaigns_saveAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        $name = preg_replace('/\s+/', ' ', $this->t_input('campaign_name'));
        $description = preg_replace('/\s+/', ' ', $this->t_input('campaign_description'));
        $error = self::phish_campaign_error($name, $description);

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $this->phish_campaigns_model()->save_campaign(TrainingAccess::firm_id(), (int) $campaign['id'], $name, $description, TrainingAccess::user_id());

        $this->t_ok('Campaign saved.');
        exit;
    }

    public function training_phish_campaigns_deleteAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        $this->phish_campaigns_model()->delete_campaign(TrainingAccess::firm_id(), (int) $campaign['id']);

        $this->t_ok('Campaign deleted.');
        exit;
    }

    /** Sets a month's phishing email; template_id 0 empties the month. */
    public function training_phish_campaigns_set_templateAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        $month = $this->phish_month_or_fail((int) $campaign['id'], $this->t_int('month_id'));

        if ($month === null) {
            exit;
        }

        $template_id = $this->t_int('template_id');

        if ($template_id > 0 && $this->phish_template_or_fail($template_id) === null) {
            exit;
        }

        $this->phish_campaigns_model()->set_month_template(TrainingAccess::firm_id(), (int) $campaign['id'], $month['id'], max(0, $template_id));

        $this->t_ok($template_id > 0 ? 'Month '.$month['month_number'].' saved.' : 'Email removed from Month '.$month['month_number'].'.', array(
            'months' => $this->phish_months_payload((int) $campaign['id'])
        ));
        exit;
    }

    public function training_phish_campaigns_add_monthAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        $this->phish_campaigns_model()->add_month(TrainingAccess::firm_id(), (int) $campaign['id']);

        $this->t_ok('Month added.', array(
            'months' => $this->phish_months_payload((int) $campaign['id'])
        ));
        exit;
    }

    public function training_phish_campaigns_remove_monthAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        $month = $this->phish_month_or_fail((int) $campaign['id'], $this->t_int('month_id'));

        if ($month === null) {
            exit;
        }

        $this->phish_campaigns_model()->remove_month(TrainingAccess::firm_id(), (int) $campaign['id'], $month['id']);

        $this->t_ok('Month removed.', array(
            'months' => $this->phish_months_payload((int) $campaign['id'])
        ));
        exit;
    }

    /** Reorders after a drag: month_ids is a JSON list of every month id in the new order. */
    public function training_phish_campaigns_reorderAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        $order = $this->t_json('month_ids');
        $current = array_column($this->phish_campaigns_model()->months((int) $campaign['id'], TrainingAccess::firm_id()), 'id');

        if (!is_array($order) || count($order) !== count($current) || count(array_diff($current, array_map('intval', $order))) > 0) {
            $this->t_fail('The months changed while you were moving them. Reload the page and try again.');
            exit;
        }

        $this->phish_campaigns_model()->renumber(TrainingAccess::firm_id(), (int) $campaign['id'], array_map('intval', $order));

        $this->t_ok('Months reordered.', array(
            'months' => $this->phish_months_payload((int) $campaign['id'])
        ));
        exit;
    }

    /* ---------------------------------------------------- client campaigns */

    /** The client's campaigns; an Active one past its last month is completed here. */
    private function phish_assignments_payload(int $client_id): array
    {
        $firm = TrainingAccess::firm_id();
        $month = $this->client_month($client_id);
        $out = array();

        foreach ($this->phish_campaigns_model()->assignments($firm, $client_id) as $row) {
            $current = TrainingClientsModel::current_month($row, $month);

            if ($row['assignment_status'] === 'Active' && (int) $row['campaign_months'] > 0 && $current > (int) $row['campaign_months']) {
                $this->phish_campaigns_model()->complete($firm, $row);
                $row['assignment_status'] = 'Completed';
            }

            $out[] = array(
                'id' => (int) $row['id'],
                'campaign_id' => (int) $row['campaign_id'],
                'campaign_name' => $row['campaign_name'],
                'start_month' => $row['start_month'],
                'send_day' => (int) $row['send_day'],
                'started' => self::month_label((string) $row['start_month']),
                'current_month' => $row['assignment_status'] === 'Completed' ? 0 : $current,
                'months' => (int) $row['campaign_months'],
                'assignment_status' => $row['assignment_status']
            );
        }

        return $out;
    }

    /** One client's phishing: its campaigns, and the campaigns it can be given. */
    public function training_phish_client_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->phish_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $ready = $this->t_ready() && TrainingPhishModel::phish_ready();

        $this->t_ok('', array(
            'assignments' => $ready ? $this->phish_assignments_payload((int) $client['id']) : array(),
            'campaigns' => $ready ? $this->phish_campaign_choices() : array()
        ));
        exit;
    }

    /**
     * Saves the client popup in one go. training and phishing are JSON lists of
     * rows: id (0 for a new one), choice (program or campaign id, 0 for none),
     * start_month, paused or off, and send_day for phishing. Every row is checked
     * before anything changes.
     */
    public function training_client_plan_saveAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->phish_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $client_id = (int) $client['id'];
        $programs = new TrainingProgramsModel();
        $training = $this->plan_rows('training');
        $phishing = $this->plan_rows('phishing');

        foreach ($training as $i => $row) {
            $training[$i]['assignment'] = $row['id'] > 0 ? $this->clients_model()->get_assignment($row['id'], $firm, $client_id) : null;

            if ($row['choice'] > 0 && $programs->get_program($row['choice'], $firm) === null) {
                $this->t_fail('Choose a program.');
                exit;
            }

            $keeps_program = $training[$i]['assignment'] !== null && (int) $training[$i]['assignment']['program_id'] === $row['choice'];

            if ($row['choice'] > 0 && !$keeps_program && !$programs->program_complete($firm, $row['choice'])) {
                $this->t_fail('That program has months without a published module. Finish it before assigning it.');
                exit;
            }
        }

        foreach ($phishing as $i => $row) {
            $phishing[$i]['assignment'] = $row['id'] > 0 ? $this->phish_campaigns_model()->get_assignment($row['id'], $firm, $client_id) : null;

            if ($row['choice'] > 0 && $this->phish_campaign_or_fail($row['choice']) === null) {
                exit;
            }

            $keeps_campaign = $row['assignment'] !== null && (int) $row['assignment']['campaign_id'] === $row['choice'];

            if ($row['choice'] > 0 && !$keeps_campaign && !$this->phish_campaigns_model()->campaign_complete($firm, $row['choice'])) {
                $this->t_fail('That campaign has months with no email. Finish it before assigning it.');
                exit;
            }

            if ($row['choice'] > 0 && ($row['send_day'] < 1 || $row['send_day'] > 28)) {
                $this->t_fail('Choose a send day.');
                exit;
            }
        }

        foreach (array_merge($training, $phishing) as $row) {
            if ($row['id'] > 0 && ($row['assignment'] === null || $row['assignment']['assignment_status'] === 'Completed')) {
                $this->t_fail('This client changed while you were editing. Close it and open it again.');
                exit;
            }

            if ($row['choice'] > 0 && !TrainingClientsModel::valid_month($row['start_month'])) {
                $this->t_fail('Choose a start month.');
                exit;
            }
        }

        $plan = new TrainingClientPlan();
        $month = $this->client_month($client_id);

        foreach ($training as $row) {
            if ($row['off']) {
                $plan->turn_off_training($firm, $row['assignment'], $month);
                continue;
            }

            $plan->set_training($firm, $client_id, $row['assignment'], $row['choice'], $row['start_month'], $row['paused'], $month, TrainingAccess::user_id());
        }

        foreach ($phishing as $row) {
            if ($row['off']) {
                $plan->turn_off_phishing($firm, $row['assignment'], $month);
                continue;
            }

            $plan->set_phishing($firm, $client_id, $row['assignment'], $row['choice'], $row['start_month'], $row['send_day'], $row['paused'], $month, TrainingAccess::user_id());
        }

        $this->t_ok('Saved.', array(
            'assignments' => $this->client_assignments_payload($client_id)
        ));
        exit;
    }

    private function plan_rows(string $name): array
    {
        $posted = $this->t_json($name);
        $rows = array();

        foreach (is_array($posted) ? $posted : array() as $row) {
            if (is_array($row)) {
                $rows[] = array(
                    'id' => max(0, (int) ($row['id'] ?? 0)),
                    'choice' => max(0, (int) ($row['choice'] ?? 0)),
                    'start_month' => (string) ($row['start_month'] ?? ''),
                    'send_day' => (int) ($row['send_day'] ?? 0),
                    'paused' => !empty($row['paused']),
                    'off' => !empty($row['off'])
                );
            }
        }

        return $rows;
    }

    /** Names of the Active and Paused assignments, a paused one marked. */
    private static function running_names(array $assignments, string $name): array
    {
        $names = array();

        foreach ($assignments as $row) {
            if ($row['assignment_status'] !== 'Completed') {
                $names[] = $row[$name].($row['assignment_status'] === 'Paused' ? ' (Paused)' : '');
            }
        }

        return $names;
    }

    /** The Clients tab: every client with its people count and its running training programs and phishing campaigns. */
    public function training_clients_overviewAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if (!$this->t_ready()) {
            $this->t_ok('', array(
                'clients' => array()
            ));
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $clients_model = new TrainingClientsModel();
        $clients = array();

        $phish_ready = TrainingPhishModel::phish_ready();

        foreach ((new TrainingModel())->clients($firm) as $client) {
            $client_id = (int) $client['id'];
            $clients[] = array(
                'id' => $client_id,
                'company_name' => (string) $client['company_name'],
                'people' => count($clients_model->people($firm, $client_id)),
                'programs' => self::running_names($clients_model->assignments($firm, $client_id), 'program_name'),
                'campaigns' => $phish_ready ? self::running_names($this->phish_campaigns_model()->assignments($firm, $client_id), 'campaign_name') : array()
            );
        }

        $this->t_ok('', array(
            'clients' => $clients
        ));
        exit;
    }
}
