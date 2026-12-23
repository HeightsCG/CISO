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
        'videoAction'
    );

    public function __construct()
    {
        parent::__construct();

        if (!in_array(Main::method_name(), $this->public_actions, true) && !TrainingAccess::is_staff()) {
            Errors::access_denied();
            exit;
        }
    }

    /** The client progress above the Programs and Modules tabs; null before the training tables exist. */
    private function stats()
    {
        return TrainingModel::schema_ready() ? TrainingOverview::build(TrainingAccess::firm_id(), date('Y-m-d H:i:s')) : null;
    }

    /** Programs list. */
    public function indexAction()
    {
        $this->view->stats = $this->stats();
        $this->view->render();
    }

    /** Content Library list. */
    public function libraryAction()
    {
        $this->view->stats = $this->stats();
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
}
