<?php
/**
 * The Training section. Programs and Content Library pages and the
 * module and program pages are for firm staff; each page loads its data
 * through the training_* API actions, which check firm and role again.
 *
 * The learner page (take) and its video are public: the emailed token is the
 * only key, and no sign-in is asked for. With a preview id instead of a
 * token they are the Preview of a library module, for staff only.
 */
class TrainingController extends Controller
{
    public $protected = 1;

    public $public_actions = array(
        'takeAction',
        'videoAction',
        'phishopenAction',
        'phishclickAction',
        'phishenterAction',
        'phishtaughtAction'
    );

    public function __construct()
    {
        parent::__construct();

        if (!in_array(Main::method_name(), $this->public_actions, true) && !TrainingAccess::is_staff()) {
            Errors::access_denied();
            exit;
        }
    }

    /** Programs list. */
    public function indexAction()
    {
        $this->view->render();
    }

    /** Content Library list. */
    public function libraryAction()
    {
        $this->view->render();
    }

    /** Phishing templates and campaigns. */
    public function phishingAction()
    {
        $this->view->render();
    }

    /** One phishing campaign: /training/campaign/id/<campaign id>. */
    public function campaignAction()
    {
        $campaign = TrainingPhishModel::phish_ready() ? (new TrainingPhishCampaignsModel())->get_campaign((int) Main::get_param('id'), TrainingAccess::firm_id()) : null;

        if ($campaign === null) {
            Errors::page_not_found();
            return;
        }

        $this->view->campaign_id = (int) $campaign['id'];
        $this->view->crumb_title = (string) $campaign['campaign_name'];
        $this->view->campaign_description = (string) $campaign['campaign_description'];
        $this->view->render();
    }

    /** The client hub: each client's training programs and phishing campaigns. */
    public function clientsAction()
    {
        $this->view->render();
    }

    /** Training and phishing reports. */
    public function reportsAction()
    {
        $this->view->render();
    }

    /** One module: /training/module/id/<module id>. */
    public function moduleAction()
    {
        $module = TrainingModel::schema_ready() ? (new TrainingLibraryModel())->get_module((int) Main::get_param('id'), TrainingAccess::firm_id()) : null;

        if ($module === null) {
            Errors::page_not_found();
            return;
        }

        $this->view->module_id = (int) $module['id'];
        $this->view->crumb_title = (string) $module['title'];
        $this->view->module_details = (string) $module['module_details'];
        $this->view->render();
    }

    /** One program: /training/program/id/<program id>. */
    public function programAction()
    {
        $program = TrainingModel::schema_ready() ? (new TrainingProgramsModel())->get_program((int) Main::get_param('id'), TrainingAccess::firm_id()) : null;

        if ($program === null) {
            Errors::page_not_found();
            return;
        }

        $this->view->program_id = (int) $program['id'];
        $this->view->crumb_title = (string) $program['program_name'];
        $this->view->program_description = (string) $program['program_description'];
        $this->view->render();
    }

    /**
     * The learner page: /training/take/token/<token>, or for staff
     * /training/take/preview/<module id>. A standalone page without the app
     * shell. An unknown or past-due token shows the expired message.
     */
    public function takeAction()
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');

        $preview_id = (int) Main::get_param('preview');
        $module = null;
        $send = null;

        if ($preview_id > 0) {
            $module = TrainingTake::preview_module($preview_id);

            if ($module === null) {
                Errors::page_not_found();
                return;
            }
        } else {
            $send = TrainingTake::open_send((string) Main::get_param('token'));
            $module = $send === null ? null : (new TrainingLibraryModel())->get_module((int) $send['module_id'], (int) $send['company_id']);
        }

        $this->view->token = $send === null ? '' : (string) $send['send_token'];
        $this->view->preview_module_id = $preview_id;
        $this->view->expired = $module === null;
        $this->view->take = $module === null ? null : TrainingTake::payload($module, $send);
        $this->view->firm_name = $module === null ? Main::site_name() : (string) ((new TrainingModel())->get_firm((int) $module['company_id'])['company_name'] ?? Main::site_name());
        $this->view->content();
    }

    /**
     * The module video: /training/video/token/<token> for the learner page,
     * /training/video/module/<module id> for staff (module page and Preview).
     */
    public function videoAction()
    {
        $module = null;
        $token = (string) Main::get_param('token');

        if ($token !== '' && $token !== '0') {
            $send = TrainingTake::open_send($token);
            $module = $send === null ? null : (new TrainingLibraryModel())->get_module((int) $send['module_id'], (int) $send['company_id']);
        } else {
            $module = TrainingTake::preview_module((int) Main::get_param('module'));
        }

        if ($module === null || (string) ($module['video_key'] ?? '') === '') {
            Errors::page_not_found();
            return;
        }

        TrainingVideo::send((string) $module['video_key'], (string) $module['video_type']);
    }

    /**
     * A Microsoft or Google sign-in comes back here, in the window the
     * Connect button opened. The result arrives only as query string values
     * (code and state, or error) on a GET redirect, so this one action reads
     * QUERY_STRING with parse_str and never $_GET. The state must be the one
     * given to this signed-in firm admin. The page tells the client page how
     * it went and closes.
     */
    public function directoryAction()
    {
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');

        if (!TrainingAccess::is_firm_admin() || !TrainingModel::schema_ready()) {
            Errors::access_denied();
            return;
        }

        $query = array();
        parse_str((string) ($_SERVER['QUERY_STRING'] ?? ''), $query);
        $state = is_string($query['state'] ?? null) ? $query['state'] : '';
        $code = is_string($query['code'] ?? null) ? $query['code'] : '';
        $firm = TrainingAccess::firm_id();
        $user = TrainingAccess::user_id();
        $connection = (new TrainingDirectoryModel())->take_state($firm, $state, $user);

        if ($connection === null) {
            Errors::page_not_found();
            return;
        }

        if ($code === '') {
            $ok = false;
            $message = $connection['provider'].' was not connected.';
        } else {
            list($ok, $message) = (new TrainingDirectorySync())->sign_in($firm, $connection, $code, $user);
        }

        $this->view->client_id = (int) $connection['client_id'];
        $this->view->ok = $ok;
        $this->view->message = $message;
        $this->view->content();
    }

    private function phish_headers(): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
    }

    /**
     * The open pixel: /training/phishopen/token/<token>. Records the first open and
     * returns a 1x1 transparent GIF, whatever the token.
     */
    public function phishOpenAction()
    {
        $this->phish_headers();

        if (TrainingPhishModel::phish_ready()) {
            (new TrainingPhishModel())->mark('opened_at', (string) Main::get_param('token'));
        }

        header('Content-Type: image/gif');
        echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        exit;
    }

    private function phish_taught_redirect(string $token): void
    {
        header('Location: '.Main::get_base_domain().'/training/phishtaught/token/'.rawurlencode($token));
        exit;
    }

    /**
     * The lure link: /training/phishclick/token/<token>. Records the click. A
     * credential-capture test then shows a neutral sign-in page that captures
     * nothing (phishclick.php); a link-click test goes straight to the teachable
     * page.
     */
    public function phishClickAction()
    {
        $this->phish_headers();
        $token = (string) Main::get_param('token');
        $target = TrainingPhishModel::phish_ready() ? (new TrainingPhishModel())->target_by_token($token) : null;

        if ($target === null) {
            $this->phish_taught_redirect($token);
            return;
        }

        (new TrainingPhishModel())->mark('clicked_at', $token);

        if ((string) $target['lure_kind'] !== 'Credential Capture') {
            $this->phish_taught_redirect($token);
            return;
        }

        $this->view->token = $token;
        $this->view->sender_name = (string) $target['sender_name'];
        $this->view->content();
    }

    /**
     * The fake sign-in's button: /training/phishenter/token/<token>. Records that a
     * credential entry was attempted — never any typed value — then sends the
     * person to the teachable page.
     */
    public function phishEnterAction()
    {
        $this->phish_headers();
        $token = (string) Main::get_param('token');

        if (TrainingPhishModel::phish_ready() && (new TrainingPhishModel())->target_by_token($token) !== null) {
            (new TrainingPhishModel())->mark('credential_at', $token);
        }

        $this->phish_taught_redirect($token);
    }

    /**
     * The teachable page: /training/phishtaught/token/<token>. On the first view it
     * records teachable_at and queues the remediation training once, linking the
     * learner to it (phishtaught.php).
     */
    public function phishTaughtAction()
    {
        $this->phish_headers();
        $token = (string) Main::get_param('token');
        $target = TrainingPhishModel::phish_ready() ? (new TrainingPhishModel())->target_by_token($token) : null;
        $firm_id = 0;
        $take_url = '';

        if (is_array($target)) {
            $firm_id = (int) $target['company_id'];
            (new TrainingPhishModel())->mark('teachable_at', $token);
            $take_url = $this->phish_remediation_link($target);
        } elseif ($token === 'sample' && TrainingAccess::is_staff()) {
            $firm_id = TrainingAccess::firm_id();
        }

        $firm = $firm_id > 0 ? (new TrainingModel())->get_firm($firm_id) : null;
        $this->view->firm_name = $firm === null ? Main::site_name() : (string) $firm['company_name'];
        $this->view->message = $firm === null ? TrainingPhishModel::DEFAULT_MESSAGE : (new TrainingPhishModel())->settings($firm_id)['message'];
        $this->view->take_url = $take_url;
        $this->view->fail_video = is_array($target)
            ? (new TrainingPhishModel())->fail_video($target)
            : TrainingPhishModel::FAIL_VIDEOS[(int) date('z') % count(TrainingPhishModel::FAIL_VIDEOS)];
        $this->view->content();
    }

    /** Queues the remediation training once and returns the learner's take link, or ''. */
    private function phish_remediation_link(array $target): string
    {
        $company_id = (int) $target['company_id'];
        $module_id = (new TrainingPhishModel())->settings($company_id)['module_id'];
        $module = $module_id > 0 ? (new TrainingLibraryModel())->get_module($module_id, $company_id) : null;

        if ($module === null) {
            return '';
        }

        $sends = new TrainingSendsModel();
        $due_at = (new DateTimeImmutable('now'))->modify('+14 days')->format('Y-m-d H:i:s');
        $send_id = $sends->create_remediation_send($company_id, (int) $target['client_id'], (int) $target['person_id'], (int) $target['test_id'], (int) $module['id'], (string) $module['title'], $due_at);

        if ($send_id > 0) {
            (new TrainingPhishModel())->set_remediation($company_id, (int) $target['id'], $send_id);
        }

        $token = $send_id > 0 ? $sends->token_for($send_id, $company_id) : '';

        return $token === '' ? '' : TrainingMailer::take_url($token);
    }
}
