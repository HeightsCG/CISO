<?php
/**
 * Simulated-phishing actions for ApiController: templates, campaigns and the
 * per-campaign report. Firm staff only; every template, campaign and client is
 * looked up inside the caller's firm. The public open/click/credential endpoints
 * live on TrainingController, keyed by token, not here.
 */
trait TrainingApiPhish
{
    private $training_phish_model = null;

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
            $this->t_fail('Template not found.');
        }

        return $template;
    }

    private function phish_campaign_or_fail(int $campaign_id)
    {
        $campaign = $campaign_id > 0 ? $this->phish_model()->get_campaign($campaign_id, TrainingAccess::firm_id()) : null;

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
        $body = str_replace("\r\n", "\n", $this->t_input('email_body'));
        $lure = $this->t_input('lure_kind');
        $teachable = str_replace("\r\n", "\n", $this->t_input('teachable_html'));
        $module_id = $this->t_int('remediation_module_id');
        $status = $this->t_input('template_status') === 'Ready' ? 'Ready' : 'Draft';

        if ($name === '' || mb_strlen($name) > 150) {
            return array('Enter a template name.', array());
        }

        if ($sender_email === '' || !filter_var($sender_email, FILTER_VALIDATE_EMAIL)) {
            return array('Enter the sender email address the test comes from.', array());
        }

        if ($subject === '' || mb_strlen($subject) > 200) {
            return array('Enter the email subject.', array());
        }

        if ($body === '' || mb_strlen($body) > TrainingPhishModel::MAX_BODY) {
            return array('Write the email body.', array());
        }

        if (!in_array($lure, TrainingPhishModel::LURE_KINDS, true)) {
            return array('Choose what the test asks the person to do.', array());
        }

        if ($teachable === '' || mb_strlen($teachable) > TrainingPhishModel::MAX_BODY) {
            return array('Write the teachable page shown after the test.', array());
        }

        $module = null;

        if ($module_id > 0) {
            $module = (new TrainingLibraryModel())->get_module($module_id, TrainingAccess::firm_id());

            if ($module === null) {
                return array('Choose a training module that exists.', array());
            }
        }

        return array('', array(
            'template_name' => $name,
            'sender_name' => mb_substr($sender_name, 0, 150),
            'sender_email' => $sender_email,
            'email_subject' => $subject,
            'email_body' => $body,
            'lure_kind' => $lure,
            'teachable_html' => $teachable,
            'remediation_module_id' => $module === null ? null : (int) $module['id'],
            'template_status' => $status
        ));
    }

    public function training_phish_templates_listAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if (!$this->t_ready() || !TrainingPhishModel::phish_ready()) {
            $this->t_ok('', array(
                'templates' => array(),
                'modules' => array()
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
                'lure_kind' => $row['lure_kind'],
                'template_status' => $row['template_status'],
                'remediation_module_id' => $row['remediation_module_id'] === null ? 0 : (int) $row['remediation_module_id'],
                'remediation_title' => (string) ($row['remediation_title'] ?? '')
            );
        }

        $modules = array();

        foreach ((new TrainingLibraryModel())->modules(TrainingAccess::firm_id()) as $module) {
            $modules[] = array(
                'id' => (int) $module['id'],
                'title' => $module['title']
            );
        }

        $this->t_ok('', array(
            'templates' => $templates,
            'modules' => $modules
        ));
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
                'lure_kind' => $template['lure_kind'],
                'teachable_html' => (string) $template['teachable_html'],
                'remediation_module_id' => $template['remediation_module_id'] === null ? 0 : (int) $template['remediation_module_id'],
                'template_status' => $template['template_status']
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
            $this->t_ok('Template saved.', array(
                'template_id' => $template_id
            ));
            exit;
        }

        $new_id = $this->phish_model()->create_template($firm, $fields, TrainingAccess::user_id());

        $this->t_ok('Template created.', array(
            'template_id' => $new_id
        ));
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

        $this->t_ok('Template deleted.');
        exit;
    }

    /** Every campaign for the Phishing tab. */
    public function training_phish_campaign_listAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if (!$this->t_ready() || !TrainingPhishModel::phish_ready()) {
            $this->t_ok('', array(
                'campaigns' => array()
            ));
            exit;
        }

        $this->t_ok('', array(
            'campaigns' => $this->phish_campaign_rows($this->phish_model()->campaigns(TrainingAccess::firm_id()), true)
        ));
        exit;
    }

    /** Campaigns for one client, used by the Clients tab and the client page. */
    public function training_phish_client_campaignsAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->phish_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        if (!TrainingPhishModel::phish_ready()) {
            $this->t_ok('', array(
                'campaigns' => array()
            ));
            exit;
        }

        $this->t_ok('', array(
            'campaigns' => $this->phish_campaign_rows($this->phish_model()->client_campaigns(TrainingAccess::firm_id(), (int) $client['id']), false)
        ));
        exit;
    }

    private function phish_campaign_rows(array $rows, bool $with_client): array
    {
        $out = array();

        foreach ($rows as $row) {
            $item = array(
                'id' => (int) $row['id'],
                'campaign_name' => $row['campaign_name'],
                'lure_kind' => $row['lure_kind'],
                'campaign_status' => $row['campaign_status'],
                'scheduled_at' => (string) $row['scheduled_at'],
                'people' => (int) $row['people'],
                'delivered' => (int) $row['delivered'],
                'clicked' => (int) $row['clicked'],
                'entered' => (int) $row['entered']
            );

            if ($with_client) {
                $item['client_id'] = (int) $row['client_id'];
                $item['client_name'] = (string) $row['client_name'];
            }

            $out[] = $item;
        }

        return $out;
    }

    /**
     * Schedules a campaign for a client from a Ready template. Posts client_id,
     * template_id and an optional scheduled_at ('YYYY-MM-DDTHH:MM' or blank for
     * now). People are gathered when it sends, so adding people later includes them.
     */
    public function training_phish_campaign_createAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->phish_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $template = $this->phish_template_or_fail($this->t_int('template_id'));

        if ($template === null) {
            exit;
        }

        if ((string) $template['template_status'] !== 'Ready') {
            $this->t_fail('Mark the template Ready before you run it.');
            exit;
        }

        $people = (new TrainingClientsModel())->people(TrainingAccess::firm_id(), (int) $client['id']);

        if (count($people) === 0) {
            $this->t_fail('This client has no people to test.');
            exit;
        }

        $when = $this->phish_scheduled_at();

        if ($when === '') {
            $this->t_fail('Choose a valid send time.');
            exit;
        }

        $connection = (new TrainingDirectoryModel())->client_connection(TrainingAccess::firm_id(), (int) $client['id']);
        $provider = $connection === null ? null : (string) $connection['provider'];
        $name = preg_replace('/\s+/', ' ', $this->t_input('campaign_name'));

        if ($name === '') {
            $name = (string) $template['template_name'].' — '.(string) $client['company_name'];
        }

        $campaign_id = $this->phish_model()->create_campaign(TrainingAccess::firm_id(), (int) $client['id'], $template, $name, $provider, $when, TrainingAccess::user_id());

        $this->t_ok('Campaign scheduled.', array(
            'campaign_id' => $campaign_id
        ));
        exit;
    }

    private function phish_scheduled_at(): string
    {
        $raw = $this->t_input('scheduled_at');

        if ($raw === '') {
            return TrainingModel::now();
        }

        $stamp = strtotime(str_replace('T', ' ', $raw));

        return $stamp === false ? '' : date('Y-m-d H:i:s', $stamp);
    }

    /** The per-campaign report: headline counts plus one row per person. */
    public function training_phish_campaign_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $targets = array();

        foreach ($this->phish_model()->targets((int) $campaign['id'], $firm) as $row) {
            $targets[] = array(
                'person_name' => $row['person_name'],
                'email' => $row['email'],
                'delivered_at' => (string) $row['delivered_at'],
                'deliver_error' => (string) $row['deliver_error'],
                'opened_at' => (string) $row['opened_at'],
                'clicked_at' => (string) $row['clicked_at'],
                'credential_at' => (string) $row['credential_at'],
                'teachable_at' => (string) $row['teachable_at'],
                'remediated' => $row['remediation_send_id'] !== null
            );
        }

        $this->t_ok('', array(
            'campaign' => array(
                'id' => (int) $campaign['id'],
                'campaign_name' => $campaign['campaign_name'],
                'lure_kind' => $campaign['lure_kind'],
                'campaign_status' => $campaign['campaign_status'],
                'scheduled_at' => (string) $campaign['scheduled_at'],
                'sender_name' => $campaign['sender_name'],
                'sender_email' => $campaign['sender_email'],
                'email_subject' => $campaign['email_subject']
            ),
            'rollup' => $this->phish_model()->rollup((int) $campaign['id'], $firm),
            'targets' => $targets
        ));
        exit;
    }

    /**
     * The Clients tab: every client with its people count, active training
     * program and latest phishing campaign, so a program can be assigned and a
     * campaign launched per client from one place.
     */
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
        $phish_ready = TrainingPhishModel::phish_ready();
        $programs = array();

        foreach ($clients_model->active_assignments($firm) as $assignment) {
            $client_id = (int) $assignment['client_id'];
            if (!isset($programs[$client_id])) {
                $programs[$client_id] = array(
                    'program_name' => (string) $assignment['program_name'],
                    'program_months' => (int) $assignment['program_months']
                );
            }
        }

        $clients = array();

        foreach ((new TrainingModel())->clients($firm) as $client) {
            $client_id = (int) $client['id'];
            $assigned = $programs[$client_id] ?? null;
            $latest = null;

            if ($phish_ready) {
                $rows = $this->phish_model()->client_campaigns($firm, $client_id);
                if (count($rows) > 0) {
                    $latest = array(
                        'campaign_name' => $rows[0]['campaign_name'],
                        'campaign_status' => $rows[0]['campaign_status'],
                        'delivered' => (int) $rows[0]['delivered'],
                        'clicked' => (int) $rows[0]['clicked'],
                        'entered' => (int) $rows[0]['entered']
                    );
                }
            }

            $clients[] = array(
                'id' => $client_id,
                'company_name' => (string) $client['company_name'],
                'people' => count($clients_model->people($firm, $client_id)),
                'program_name' => $assigned === null ? '' : $assigned['program_name'],
                'program_months' => $assigned === null ? 0 : $assigned['program_months'],
                'latest' => $latest
            );
        }

        $this->t_ok('', array(
            'clients' => $clients
        ));
        exit;
    }

    public function training_phish_campaign_cancelAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $campaign = $this->phish_campaign_or_fail($this->t_int('campaign_id'));

        if ($campaign === null) {
            exit;
        }

        if (!in_array((string) $campaign['campaign_status'], array('Draft', 'Scheduled'), true)) {
            $this->t_fail('This campaign has already started.');
            exit;
        }

        $this->phish_model()->set_campaign_status(TrainingAccess::firm_id(), (int) $campaign['id'], 'Canceled', null);

        $this->t_ok('Campaign canceled.');
        exit;
    }
}
