<?php
class ApiController extends Controller {

    public $protected = 1;
    public $json = 1;
    public $public_actions = array(
        'loginAction',
        'mfa_verifyAction',
        'mfa_switchAction',
        'forgot_passwordAction',
        'reset_passwordAction',
        'request_demoAction'
    );

    /** user_roles.id for Client; a portal account always carries it. */
    const CLIENT_ROLE_ID = 3;

    /** user_roles.id for Admin - the administrator of a single company. */
    const ADMIN_ROLE_ID = 1;

    /** The same words whether or not the name has an account, so a refusal reveals nothing. */
    const THROTTLE_MESSAGE = 'Too many attempts. Try again in 15 minutes.';

    public $user_model;
    public $notifications_model;
    public $companies_model;
    public $clients_model;
    public $assessments_model;
    public $evidence_model;
    public $standards_model;
    public $dashboard_model;
    public $invoices_model;
    public $subscriptions_model;
    public $poam_model;
    public $leads_model;
    public $time_entries_model;

    public function __construct(){
        parent::__construct();
        $this->user_model = new UsersModel();
        $this->notifications_model = new NotificationsModel();
        $this->subscriptions_model = new SubscriptionsModel();
        $this->companies_model = new CompaniesModel();
        $this->clients_model = new ClientsModel();
        $this->assessments_model = new AssessmentsModel();
        $this->standards_model = new StandardsModel();
        $this->evidence_model = new EvidenceModel();
        $this->dashboard_model = new DashboardModel();
        $this->invoices_model = new InvoicesModel();
        $this->poam_model = new PoamModel();
        $this->leads_model = new LeadsModel();
        $this->time_entries_model = new TimeEntriesModel();
    }

    public function loginAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (empty($this->post['u_name'])) {
            $response['message'] = 'Username is required';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['p_word'])) {
            $response['message'] = 'Password is required';
            echo json_encode($response);
            exit;
        }

        if ($this->user_model->is_throttled('login', $this->get_ip_address(), $this->post['u_name'])) {
            $response['message'] = self::THROTTLE_MESSAGE;
            echo json_encode($response);
            exit;
        }

        $rows = $this->user_model->get_user_by_username($this->post['u_name']);

        if (empty($rows)) {
            $this->user_model->add_throttle_failure('login', $this->get_ip_address(), $this->post['u_name']);
            $response['message'] = 'Username or password is incorrect';
            echo json_encode($response);
            exit;
        }

        $user = $rows[0];

        $company_rows = $this->companies_model->get_company($user['company_id']);
        $company = (is_array($company_rows) && count($company_rows) === 1) ? $company_rows[0] : array();

        $lockout_enabled  = (int) ($company['account_lockout_enabled'] ?? 0) === 1;
        $lockout_attempts = max(1, (int) ($company['lockout_attempts'] ?? 5));
        $lockout_minutes  = max(1, (int) ($company['lockout_minutes'] ?? 15));

        /* A live lock refuses the attempt before the password is even checked,
           so a locked account cannot be probed while it is locked. */
        if ($lockout_enabled
            && !empty($user['locked_until'])
            && strtotime((string) $user['locked_until']) > time()) {
            $response['message'] = 'Too many failed attempts. Try again in a few minutes.';
            echo json_encode($response);
            exit;
        }

        if (!password_verify($this->post['p_word'], $user['p_word'])) {

            $this->user_model->add_throttle_failure('login', $this->get_ip_address(), $this->post['u_name']);

            if ($lockout_enabled) {
                $count = (int) ($user['failed_login_count'] ?? 0) + 1;
                if ($count >= $lockout_attempts) {
                    $this->user_model->set_login_failure($user['user_id'], 0, date('Y-m-d H:i:s', time() + $lockout_minutes * 60));
                    $response['message'] = 'Too many failed attempts. Your account is locked for '.$lockout_minutes.' minutes.';
                } else {
                    $this->user_model->set_login_failure($user['user_id'], $count, null);
                    $response['message'] = 'Username or password is incorrect';
                }
            } else {
                $response['message'] = 'Username or password is incorrect';
            }

            echo json_encode($response);
            exit;
        }

        if ($lockout_enabled) {
            $this->user_model->clear_login_failures($user['user_id']);
        }

        $user_status = $user['user_status'];

        if ($user_status != 'Active') {
            $response['message'] = 'Your account is not active. Please contact support.';
            echo json_encode($response);
            exit;
        }

        /* An expired password does not block the sign-in; it forces the reset
           screen on the way in, through the same reset_pw gate a new account
           uses. The baseline falls back to account creation for any row that
           predates password-age tracking. */
        $expiry_enabled = (int) ($company['password_expiry_enabled'] ?? 0) === 1;
        $expiry_days    = max(1, (int) ($company['password_expiry_days'] ?? 90));

        if ($expiry_enabled) {
            $changed_at = !empty($user['password_changed_at'])
                ? strtotime((string) $user['password_changed_at'])
                : strtotime((string) ($user['date_created'] ?? ''));
            if ($changed_at > 0 && (time() - $changed_at) > $expiry_days * 86400) {
                $this->user_model->flag_password_reset($user['user_id']);
                $user['reset_pw'] = 1;
            }
        }

        $mfa_methods = $this->mfa_methods($company);

        if (count($mfa_methods) > 0) {
            $csrf_token = Session::get(CSRF::SESSION_KEY);
            $_SESSION = array();
            Session::set(CSRF::SESSION_KEY, $csrf_token);
            session_regenerate_id(true);
            Session::set('mfa_user_id', (int) $user['user_id']);
            Session::set('mfa_started', time());
            Session::set('mfa_attempts', 0);

            echo json_encode($this->mfa_challenge($user, $mfa_methods, ''));
            exit;
        }

        $this->finish_login($user, $company);
    }

    /**
     * Everything that turns a checked identity into a signed-in session. The
     * session is emptied first, keeping only the CSRF token, so nothing from
     * a half-finished sign-in or an earlier account survives into it.
     */
    private function finish_login(array $user, array $company): void
    {
        $this->user_model->clear_throttle_failures('login', $user['u_name']);

        $csrf_token = Session::get(CSRF::SESSION_KEY);
        $_SESSION = array();
        Session::set(CSRF::SESSION_KEY, $csrf_token);

        $this->load_user_session($user);

        session_regenerate_id(true);

        Session::set('session_timeout_minutes', (int) ($company['session_timeout_minutes'] ?? 0));

        Session::set('last_activity', time());

        echo json_encode(array(
            'success' => true,
            'message' => 'Signed in successfully'
        ));
    }

    /** The second-factor methods the firm requires, or none when MFA is off. */
    private function mfa_methods(array $company): array
    {
        if ((int) ($company['mfa_enabled'] ?? 0) !== 1) {
            return array();
        }

        $methods = array();

        foreach (explode(',', (string) ($company['mfa_methods'] ?? '')) as $method) {
            $method = trim($method);
            if (in_array($method, array('authenticator', 'email'), true) && !in_array($method, $methods, true)) {
                $methods[] = $method;
            }
        }

        return $methods;
    }

    /**
     * Picks the step the person sees after their password: their authenticator
     * app if enrolled, setting one up if the firm allows apps and they have
     * none, otherwise a code by email. $preferred lets them switch.
     */
    private function mfa_challenge(array $user, array $methods, string $preferred): array
    {
        $can_app = in_array('authenticator', $methods, true);
        $can_email = in_array('email', $methods, true);
        $response = array(
            'success' => true,
            'message' => '',
            'can_email' => $can_email,
            'can_app' => $can_app
        );

        Session::destroyValue('mfa_new_secret');

        if ($can_app && $preferred !== 'email') {

            if ((string) ($user['mfa_totp_secret'] ?? '') !== '') {
                Session::set('mfa_mode', 'authenticator');
                $response['mfa'] = 'authenticator';
                return $response;
            }

            $secret = Totp::new_secret();
            Session::set('mfa_mode', 'enroll');
            Session::set('mfa_new_secret', $secret);
            $response['mfa'] = 'enroll';
            $response['secret'] = trim(chunk_split($secret, 4, ' '));
            $response['uri'] = Totp::uri($secret, (string) $user['user_email'], Main::site_name());
            return $response;
        }

        Session::set('mfa_mode', 'email');
        $response['mfa'] = 'email';
        $response['email'] = $this->mask_email((string) $user['user_email']);

        $sent_at = strtotime((string) ($user['mfa_email_sent_at'] ?? ''));
        $live = strtotime((string) ($user['mfa_email_expires'] ?? '')) > time();

        if ($live && $sent_at > 0 && time() - $sent_at < 60) {
            return $response;
        }

        $raw_code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->user_model->set_mfa_email_code($user['user_id'], $raw_code);
        $this->notifications_model->send_mfa_code($user['user_email'], $user['first_name'], $raw_code);

        return $response;
    }

    private function mask_email(string $email): string
    {
        $parts = explode('@', $email, 2);

        if (count($parts) !== 2 || $parts[0] === '') {
            return $email;
        }

        return mb_substr($parts[0], 0, 1).str_repeat('*', max(2, mb_strlen($parts[0]) - 1)).'@'.$parts[1];
    }

    /** The account part-way through a sign-in, or null once it has lapsed. */
    private function mfa_pending_user(): ?array
    {
        $user_id = (int) Session::get('mfa_user_id');

        if ($user_id <= 0 || time() - (int) Session::get('mfa_started') > 600) {
            return null;
        }

        $rows = $this->user_model->get_user_by_id($user_id);

        if (empty($rows) || $rows[0]['user_status'] !== 'Active') {
            return null;
        }

        return $rows[0];
    }

    private function mfa_abandon(string $message): void
    {
        $csrf_token = Session::get(CSRF::SESSION_KEY);
        $_SESSION = array();
        Session::set(CSRF::SESSION_KEY, $csrf_token);

        echo json_encode(array(
            'success' => false,
            'restart' => true,
            'message' => $message
        ));
        exit;
    }

    public function mfa_switchAction(){

        $user = $this->mfa_pending_user();

        if ($user === null) {
            $this->mfa_abandon('Your sign-in timed out. Sign in again.');
        }

        $company_rows = $this->companies_model->get_company($user['company_id']);
        $methods = $this->mfa_methods(is_array($company_rows) && count($company_rows) === 1 ? $company_rows[0] : array());
        $preferred = ((string) ($this->post['method'] ?? '') === 'email' ? 'email' : 'authenticator');

        if (!in_array($preferred, $methods, true)) {
            echo json_encode(array(
                'success' => false,
                'message' => 'That method is not allowed for your organization'
            ));
            exit;
        }

        echo json_encode($this->mfa_challenge($user, $methods, $preferred));
    }

    public function mfa_verifyAction(){

        $user = $this->mfa_pending_user();

        if ($user === null) {
            $this->mfa_abandon('Your sign-in timed out. Sign in again.');
        }

        $attempts = (int) Session::get('mfa_attempts') + 1;
        Session::set('mfa_attempts', $attempts);

        if ($attempts > 5) {
            $this->mfa_abandon('Too many incorrect codes. Sign in again.');
        }

        if ($this->user_model->is_throttled('login', $this->get_ip_address(), $user['u_name'])) {
            $this->mfa_abandon(self::THROTTLE_MESSAGE);
        }

        $code = preg_replace('/\D/', '', (string) ($this->post['code'] ?? ''));
        $mode = (string) Session::get('mfa_mode');
        $verified = false;

        if (strlen($code) === 6 && $mode === 'authenticator' && (string) ($user['mfa_totp_secret'] ?? '') !== '') {
            $last_step = ($user['mfa_totp_last_step'] === null ? null : (int) $user['mfa_totp_last_step']);
            $step = Totp::matching_step((string) $user['mfa_totp_secret'], $code, $last_step);
            if ($step !== null) {
                $this->user_model->set_mfa_totp($user['user_id'], $user['mfa_totp_secret'], $step);
                $verified = true;
            }
        }

        if (strlen($code) === 6 && $mode === 'enroll' && (string) Session::get('mfa_new_secret') !== '') {
            $secret = (string) Session::get('mfa_new_secret');
            $step = Totp::matching_step($secret, $code, null);
            if ($step !== null) {
                $this->user_model->set_mfa_totp($user['user_id'], $secret, $step);
                $verified = true;
            }
        }

        if (strlen($code) === 6 && $mode === 'email' && (string) ($user['mfa_email_code'] ?? '') !== '') {
            if (strtotime((string) $user['mfa_email_expires']) > time() && hash_equals((string) $user['mfa_email_code'], hash('sha256', $code))) {
                $this->user_model->clear_mfa_email_code($user['user_id']);
                $verified = true;
            }
        }

        if (!$verified) {
            $this->user_model->add_throttle_failure('login', $this->get_ip_address(), $user['u_name']);
            echo json_encode(array(
                'success' => false,
                'message' => 'That code is not right. Check it and try again.'
            ));
            exit;
        }

        $rows = $this->user_model->get_user_by_id($user['user_id']);
        $company_rows = $this->companies_model->get_company($rows[0]['company_id']);

        $this->finish_login($rows[0], (is_array($company_rows) && count($company_rows) === 1) ? $company_rows[0] : array());
    }

    public function forgot_passwordAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (empty($this->post['reset_email'])) {
            $response['message'] = 'Email address is required';
            echo json_encode($response);
            exit;
        }

        if (!filter_var($this->post['reset_email'], FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'Enter a valid email address';
            echo json_encode($response);
            exit;
        }

        if ($this->user_model->is_throttled('reset', $this->get_ip_address(), $this->post['reset_email'])) {
            $response['message'] = self::THROTTLE_MESSAGE;
            echo json_encode($response);
            exit;
        }

        $this->user_model->add_throttle_failure('reset', $this->get_ip_address(), $this->post['reset_email']);

        $rows = $this->user_model->get_user_by_email($this->post['reset_email']);

        if (is_array($rows) && count($rows) === 1) {
            $user = $rows[0];

            /* Throttle resends so a known address cannot be mail-bombed and the
               mail quota burned: a token lasts an hour, so one issued in the
               last five minutes leaves reset_token_expires above now + 55m and
               the resend is skipped. The response is identical either way, so
               nothing here reveals whether the address exists. */
            $issued_recently = !empty($user['reset_token_expires'])
                && strtotime((string) $user['reset_token_expires']) > time() + 3300;

            if (!$issued_recently) {
                $raw_token = $this->user_model->set_reset_token($user['user_id']);
                $this->notifications_model->send_password_reset($user['user_email'], $user['first_name'], $raw_token);
            }
        }

        $response['success'] = true;
        $response['message'] = 'If that account is on our system, a reset link is on its way.';
        echo json_encode($response);
    }

    /**
     * The public demo and pricing form. company_website is a field people never
     * see, so anything in it came from a bot: it is answered as a success and
     * dropped. Each address may send five requests an hour.
     */
    public function request_demoAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if ($this->input('company_website') !== '') {
            $response['success'] = true;
            $response['message'] = 'Thanks. We will be in touch shortly.';
            echo json_encode($response);
            exit;
        }

        $lead_type = $this->input('lead_type');
        $first_name = mb_substr($this->input('first_name'), 0, 100);
        $last_name = mb_substr($this->input('last_name'), 0, 100);
        $lead_email = mb_substr($this->input('lead_email'), 0, 255);
        $lead_phone = mb_substr(preg_replace('/[^0-9+()\-. ]/', '', $this->input('lead_phone')), 0, 40);
        $company_name = mb_substr($this->input('company_name'), 0, 200);
        $organization_type = $this->input('organization_type');
        $lead_message = mb_substr($this->input('lead_message'), 0, 4000);

        if (!in_array($lead_type, array('demo', 'pricing'), true)) {
            $response['message'] = 'Choose a demo or pricing request';
            echo json_encode($response);
            exit;
        }

        if ($first_name === '' || $last_name === '' || $company_name === '') {
            $response['message'] = 'Please fill in the required fields';
            echo json_encode($response);
            exit;
        }

        if (!filter_var($lead_email, FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'Enter a valid work email address';
            echo json_encode($response);
            exit;
        }

        if (!in_array($organization_type, LeadsModel::ORGANIZATION_TYPES, true)) {
            $response['message'] = 'Choose your organization type';
            echo json_encode($response);
            exit;
        }

        $ip_address = $this->get_ip_address();

        if ($this->leads_model->count_recent_from_ip($ip_address) >= 5) {
            $response['message'] = 'Too many requests. Please try again later.';
            echo json_encode($response);
            exit;
        }

        $lead_id = $this->leads_model->add_lead(
            $lead_type,
            $first_name,
            $last_name,
            $lead_email,
            $lead_phone,
            $company_name,
            $organization_type,
            $lead_message,
            $ip_address,
            $this->get_user_agent()
        );

        if (empty($lead_id)) {
            echo json_encode($response);
            exit;
        }

        $this->notifications_model->send_lead_alert(
            $lead_type,
            $first_name,
            $last_name,
            $lead_email,
            $lead_phone,
            $company_name,
            $organization_type,
            $lead_message
        );

        $response['success'] = true;
        $response['message'] = 'Thanks. We will be in touch shortly.';
        echo json_encode($response);
    }

    public function reset_passwordAction(){

        $response = array(
            'success' => false, 
            'message' => 'Something went wrong'
        );

        if (empty($this->post['reset_token'])) {
            $response['message'] = 'That reset link is invalid or has expired';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['pw1'])) {
            $response['message'] = 'Password is required';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['pw2'])) {
            $response['message'] = 'Confirm your new password';
            echo json_encode($response);
            exit;
        }

        if ($this->post['pw1'] !== $this->post['pw2']) {
            $response['message'] = 'The two passwords do not match';
            echo json_encode($response);
            exit;
        }

        if (strlen($this->post['pw1']) < 12) {
            $response['message'] = 'Password must be at least 12 characters';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/[A-Z]/', $this->post['pw1'])) {
            $response['message'] = 'Password must contain an uppercase letter';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/[a-z]/', $this->post['pw1'])) {
            $response['message'] = 'Password must contain a lowercase letter';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/[0-9]/', $this->post['pw1'])) {
            $response['message'] = 'Password must contain a number';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/[^A-Za-z0-9]/', $this->post['pw1'])) {
            $response['message'] = 'Password must contain a special character';
            echo json_encode($response);
            exit;
        }

        if (strlen($this->post['pw1']) > 72) {
            $response['message'] = 'Password must be 72 characters or fewer';
            echo json_encode($response);
            exit;
        }

        $rows = $this->user_model->get_user_by_reset_token($this->post['reset_token']);

        if (empty($rows)) {
            $response['message'] = 'That reset link is invalid or has expired';
            echo json_encode($response);
            exit;
        }

        $user = $rows[0];
        $this->user_model->change_password($user['user_id'], $this->post['pw1']);

        $response['success'] = true;
        $response['message'] = 'Your password has been changed';
        echo json_encode($response);
    }

    public function change_passwordAction(){

        $this->refuse_while_impersonating();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $user_id = Session::get('user_id');

        if (empty($this->post['pw1'])) {
            $response['message'] = 'Password is required';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['pw2'])) {
            $response['message'] = 'Confirm your new password';
            echo json_encode($response);
            exit;
        }

        if ($this->post['pw1'] !== $this->post['pw2']) {
            $response['message'] = 'The two passwords do not match';
            echo json_encode($response);
            exit;
        }

        if (strlen($this->post['pw1']) < 12) {
            $response['message'] = 'Password must be at least 12 characters';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/[A-Z]/', $this->post['pw1'])) {
            $response['message'] = 'Password must contain an uppercase letter';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/[a-z]/', $this->post['pw1'])) {
            $response['message'] = 'Password must contain a lowercase letter';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/[0-9]/', $this->post['pw1'])) {
            $response['message'] = 'Password must contain a number';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/[^A-Za-z0-9]/', $this->post['pw1'])) {
            $response['message'] = 'Password must contain a special character';
            echo json_encode($response);
            exit;
        }

        if (strlen($this->post['pw1']) > 72) {
            $response['message'] = 'Password must be 72 characters or fewer';
            echo json_encode($response);
            exit;
        }

        $rows = $this->user_model->get_user_by_id($user_id);

        if (empty($rows)) {
            $response['message'] = 'Your session has expired. Sign in again.';
            echo json_encode($response);
            exit;
        }

        $user = $rows[0];

        if (Session::get('reset_pw') != 1) {

            if (empty($this->post['current_pw'])) {
                $response['message'] = 'Enter your current password';
                echo json_encode($response);
                exit;
            }

            if (!password_verify($this->post['current_pw'], $user['p_word'])) {
                $response['message'] = 'Your current password is incorrect';
                echo json_encode($response);
                exit;
            }
        }

        if (password_verify($this->post['pw1'], $user['p_word'])) {
            $response['message'] = 'Choose a password you have not used before';
            echo json_encode($response);
            exit;
        }

        $this->user_model->change_password($user_id, $this->post['pw1']);

        Session::set('reset_pw', 0);

        $response['success'] = true;
        $response['message'] = 'Your password has been changed';
        echo json_encode($response);
    }

    public function save_profileAction(){

        $this->refuse_while_impersonating();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $user_id = Session::get('user_id');

        if (empty($user_id)) {
            $response['message'] = 'Your session has expired. Sign in again.';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['first_name'])) {
            $response['message'] = 'First name is required';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['last_name'])) {
            $response['message'] = 'Last name is required';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['u_name'])) {
            $response['message'] = 'Username is required';
            echo json_encode($response);
            exit;
        }

        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $this->post['u_name'])) {
            $response['message'] = 'Username must be 3 to 60 characters using letters, numbers, dot, dash or underscore';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['user_email'])) {
            $response['message'] = 'Email address is required';
            echo json_encode($response);
            exit;
        }

        if (!filter_var($this->post['user_email'], FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'Enter a valid email address';
            echo json_encode($response);
            exit;
        }

        $taken = $this->user_model->check_username($this->post['u_name'], $user_id);

        if (!empty($taken)) {
            $response['message'] = 'That username is already in use';
            echo json_encode($response);
            exit;
        }

        $taken = $this->user_model->check_email($this->post['user_email'], $user_id);

        if (!empty($taken)) {
            $response['message'] = 'That email address is already in use';
            echo json_encode($response);
            exit;
        }

        $previous = array(
            'user_email' => (string) Session::get('user_email'),
            'first_name' => (string) Session::get('first_name')
        );

        $this->user_model->update_profile(
            $user_id,
            $this->post['first_name'],
            $this->post['last_name'],
            $this->post['u_name'],
            $this->post['user_email']
        );

        $this->notify_email_change($previous, (string) $this->post['user_email']);

        Session::set('first_name', $this->post['first_name']);
        Session::set('last_name', $this->post['last_name']);
        Session::set('u_name', $this->post['u_name']);
        Session::set('user_email', $this->post['user_email']);

        $response['success'] = true;
        $response['message'] = 'Your profile has been updated';
        echo json_encode($response);
    }

    private function timezone_list(): array
    {
        $groups = array(
            'America'    => 'Americas',
            'Atlantic'   => 'Americas',
            'Europe'     => 'Europe',
            'Africa'     => 'Africa',
            'Asia'       => 'Asia',
            'Indian'     => 'Asia',
            'Australia'  => 'Australia',
            'Pacific'    => 'Pacific'
        );

        $now = new DateTime('now');
        $list = array();

        foreach (timezone_identifiers_list() as $id) {

            $zone = new DateTimeZone($id);
            $prefix = explode('/', $id)[0];
            $group = $groups[$prefix] ?? 'Other';

            $city = str_replace('_', ' ', substr($id, strrpos($id, '/') === false ? 0 : strrpos($id, '/') + 1));
            $name = IntlTimeZone::createTimeZone($id)->getDisplayName(false, IntlTimeZone::DISPLAY_LONG_GENERIC, 'en_US');

            $current = $zone->getOffset($now);
            $standard = $current;
            $daylight = $current;

            foreach ($zone->getTransitions($now->getTimestamp() - 31536000, $now->getTimestamp() + 31536000) as $transition) {
                if ($transition['isdst']) {
                    $daylight = $transition['offset'];
                } else {
                    $standard = $transition['offset'];
                }
            }

            $offset = $this->format_offset($standard);

            if ($daylight !== $standard) {
                $offset .= ' / ' . $this->format_offset($daylight) . ' DST';
            }

            $location = $zone->getLocation();
            $country_code = (string) ($location['country_code'] ?? '');
            $country = ($country_code !== '' && $country_code !== '??') ? (string) Locale::getDisplayRegion('-' . $country_code, 'en') : '';

            $list[] = array(
                'id' => $id,
                'group' => $group,
                'label' => $name . ' — ' . $city . ' (' . $offset . ')',
                'tokens' => trim($city . ' ' . $country . ' ' . $country_code . ' ' . $name . ' ' . $this->format_offset($current) . ' ' . str_replace('_', ' ', $id) . ' ' . $now->setTimezone($zone)->format('T'))
            );
        }

        usort($list, function ($a, $b) {
            return ($a['group'] === $b['group']) ? strcmp($a['label'], $b['label']) : strcmp($a['group'], $b['group']);
        });

        return $list;
    }

    private function format_offset($seconds): string
    {
        $sign = ($seconds < 0) ? "\xE2\x88\x92" : '+';
        $seconds = abs($seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        return 'UTC' . $sign . $hours . ($minutes > 0 ? ':' . str_pad((string) $minutes, 2, '0', STR_PAD_LEFT) : '');
    }

    public function get_companyAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company = $this->companies_model->get_company(Session::get('company_id'));

        if (!is_array($company) || count($company) !== 1) {
            $response['message'] = 'That organization could not be found';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'Organization loaded';
        $response['data'] = $company[0];
        $response['timezones'] = $this->timezone_list();
        $response['date_formats'] = $this->companies_model->get_date_formats();
        echo json_encode($response);
    }

    public function save_companyAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (empty($this->post['company_name'])) {
            $response['message'] = 'Organization name is required';
            echo json_encode($response);
            exit;
        }

        if (!empty($this->post['website']) && !$this->is_web_url(html_entity_decode($this->post['website'], ENT_QUOTES, 'UTF-8'))) {
            $response['message'] = 'Enter a valid website address, including https://';
            echo json_encode($response);
            exit;
        }

        if (!empty($this->post['email_domain']) && !preg_match('/^(?!-)[A-Za-z0-9-]{1,63}(?<!-)(\.(?!-)[A-Za-z0-9-]{1,63}(?<!-))+$/', $this->post['email_domain'])) {
            $response['message'] = 'Enter a valid email domain, such as example.aero';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['timezone']) || !in_array($this->post['timezone'], timezone_identifiers_list())) {
            $response['message'] = 'Select a valid timezone';
            echo json_encode($response);
            exit;
        }

        $date_format_ids = array_column($this->companies_model->get_date_formats(), 'id');

        if (!in_array((int) ($this->post['date_format_id'] ?? 0), array_map('intval', $date_format_ids), true)) {
            $response['message'] = 'Select a valid date format';
            echo json_encode($response);
            exit;
        }

        $time_formats = array('H:i', 'H:i:s', 'g:i A', 'g:i a', 'g:i:s A');

        if (empty($this->post['time_format']) || !in_array($this->post['time_format'], $time_formats)) {
            $response['message'] = 'Select a valid time format';
            echo json_encode($response);
            exit;
        }

        if (empty($this->post['brand_color']) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $this->post['brand_color'])) {
            $response['message'] = 'Enter a valid primary brand color as a six digit hex value';
            echo json_encode($response);
            exit;
        }

        if (!empty($this->post['brand_color_secondary']) && !preg_match('/^#[0-9A-Fa-f]{6}$/', $this->post['brand_color_secondary'])) {
            $response['message'] = 'Enter a valid secondary brand color as a six digit hex value';
            echo json_encode($response);
            exit;
        }

        if (!empty($this->post['brand_color_accent']) && !preg_match('/^#[0-9A-Fa-f]{6}$/', $this->post['brand_color_accent'])) {
            $response['message'] = 'Enter a valid accent brand color as a six digit hex value';
            echo json_encode($response);
            exit;
        }

        $this->companies_model->update_company(
            Session::get('company_id'),
            $this->post['company_name'],
            ($this->post['address_1'] ?? ''),
            ($this->post['address_2'] ?? ''),
            $this->post['city'],
            $this->post['state'],
            $this->post['postal_code'],
            $this->post['country'],
            $this->post['website'],
            strtolower($this->post['email_domain']),
            $this->post['timezone'],
            (int) $this->post['date_format_id'],
            $this->post['time_format'],
            strtoupper($this->post['brand_color']),
            strtoupper($this->post['brand_color_secondary']),
            strtoupper($this->post['brand_color_accent']),
            Session::get('user_id')
        );

        $response['success'] = true;
        $response['message'] = 'Organization details updated';
        echo json_encode($response);
    }

    public function save_securityAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $session_timeout_enabled = (empty($this->post['session_timeout_enabled']) ? 0 : 1);
        $password_expiry_enabled = (empty($this->post['password_expiry_enabled']) ? 0 : 1);
        $account_lockout_enabled = (empty($this->post['account_lockout_enabled']) ? 0 : 1);
        $mfa_enabled = (empty($this->post['mfa_enabled']) ? 0 : 1);

        $required = array();

        if ($session_timeout_enabled === 1) {
            $required['session_timeout_minutes'] = array('Sign out after', 5, 1440);
        }

        if ($password_expiry_enabled === 1) {
            $required['password_expiry_days'] = array('Change every', 1, 3650);
        }

        if ($account_lockout_enabled === 1) {
            $required['lockout_attempts'] = array('Failed attempts', 1, 100);
            $required['lockout_minutes'] = array('Lock for', 1, 1440);
        }

        foreach ($required as $field => $rule) {

            $value = (string) ($this->post[$field] ?? '');

            if ($value === '' || !ctype_digit($value) || (int) $value < 1) {
                $response['message'] = $rule[0] . ' must be a whole number greater than zero';
                echo json_encode($response);
                exit;
            }

            if ((int) $value < $rule[1] || (int) $value > $rule[2]) {
                $response['message'] = $rule[0] . ' must be between ' . $rule[1] . ' and ' . $rule[2];
                echo json_encode($response);
                exit;
            }
        }

        $allowed_methods = array('authenticator', 'email');
        $methods = array();

        foreach (explode(',', (string) ($this->post['mfa_methods'] ?? '')) as $method) {

            $method = trim($method);

            if ($method !== '' && in_array($method, $allowed_methods) && !in_array($method, $methods)) {
                $methods[] = $method;
            }
        }

        if ($mfa_enabled === 1 && count($methods) === 0) {
            $response['message'] = 'Choose at least one multi-factor method';
            echo json_encode($response);
            exit;
        }

        $this->companies_model->update_security(
            Session::get('company_id'),
            $session_timeout_enabled,
            (int) ($this->post['session_timeout_minutes'] ?? 0),
            $password_expiry_enabled,
            (int) ($this->post['password_expiry_days'] ?? 0),
            $account_lockout_enabled,
            (int) ($this->post['lockout_attempts'] ?? 0),
            (int) ($this->post['lockout_minutes'] ?? 0),
            $mfa_enabled,
            implode(',', $methods),
            Session::get('user_id')
        );

        Session::set('session_timeout_minutes', ($session_timeout_enabled === 1 ? (int) $this->post['session_timeout_minutes'] : 0));

        $response['success'] = true;
        $response['message'] = 'Security settings updated';
        echo json_encode($response);
    }

    public function save_logoAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (!isset($_FILES['logo_file']) || $_FILES['logo_file']['error'] !== UPLOAD_ERR_OK) {
            $response['message'] = 'Choose a logo file to upload';
            echo json_encode($response);
            exit;
        }

        $tmp_name = $_FILES['logo_file']['tmp_name'];

        if (!is_uploaded_file($tmp_name)) {
            $response['message'] = 'That upload could not be read';
            echo json_encode($response);
            exit;
        }

        if ($_FILES['logo_file']['size'] > 2097152) {
            $response['message'] = 'The logo must be 2MB or smaller';
            echo json_encode($response);
            exit;
        }

        $size = getimagesize($tmp_name);

        if ($size === false || !in_array($size[2], array(IMAGETYPE_PNG, IMAGETYPE_JPEG))) {
            $response['message'] = 'The logo must be a PNG or JPG image';
            echo json_encode($response);
            exit;
        }

        if ($size[0] < 120 || $size[1] < 40) {
            $response['message'] = 'The logo must be at least 120 by 40 pixels to print cleanly on reports';
            echo json_encode($response);
            exit;
        }

        if (!S3Service::configured()) {
            $response['message'] = 'File storage is not configured';
            echo json_encode($response);
            exit;
        }

        $company_id = Session::get('company_id');
        $extension = ($size[2] === IMAGETYPE_PNG ? 'png' : 'jpg');
        $content_type = ($size[2] === IMAGETYPE_PNG ? 'image/png' : 'image/jpeg');
        $key = 'branding/' . $company_id . '/logo_' . bin2hex(random_bytes(8)) . '.' . $extension;

        $original_name = basename((string) $_FILES['logo_file']['name']);
        $logo_size = (int) $_FILES['logo_file']['size'];
        $logo_path = S3Service::upload_file($key, $tmp_name, $content_type);

        if ($logo_path === '') {
            $response['message'] = 'The logo could not be saved';
            echo json_encode($response);
            exit;
        }

        $company = $this->companies_model->get_company($company_id);

        if (is_array($company) && count($company) === 1 && $company[0]['logo_path'] !== '') {
            S3Service::delete_by_url($company[0]['logo_path']);
        }

        $this->companies_model->update_logo($company_id, $logo_path, $original_name, $logo_size, Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Logo updated';
        $response['logo_path'] = $logo_path;
        $response['logo_filename'] = $original_name;
        $response['logo_size'] = $logo_size;
        echo json_encode($response);
    }

    public function remove_logoAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $company = $this->companies_model->get_company($company_id);

        if (is_array($company) && count($company) === 1 && $company[0]['logo_path'] !== '') {
            S3Service::delete_by_url($company[0]['logo_path']);
        }

        $this->companies_model->update_logo($company_id, '', '', 0, Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Logo removed';
        echo json_encode($response);
    }

    public function load_clientsAction(){
        $data = $this->clients_model->load_clients(Session::get('company_id'));
        echo json_encode($data);
    }

    /** Every live assessment in the organisation, for the Assessments list. */
    public function load_all_assessmentsAction(){
        $data = $this->assessments_model->load_all_assessments(Session::get('company_id'));
        echo json_encode($data);
    }

    /**
     * The client whose portal this request is for. A client account always gets
     * its own. Staff previewing a client's portal get that client only for reads,
     * and only while the client still belongs to their organisation, so every
     * write in the portal keeps refusing staff exactly as before.
     */
    private function refuse_preview_unless_company_admin(): void
    {
        if (Session::get('user_type') === 'portal') {
            return;
        }

        $this->refuse_unless_company_admin();
    }

    private function refuse_while_impersonating(): void
    {
        if ((int) Session::get('impersonator_id') <= 0) {
            return;
        }

        echo json_encode(array(
            'success' => false,
            'message' => 'Sign-in details cannot be changed while signed in as someone else'
        ));
        exit;
    }

    private function portal_assessment_access(int $assessment_id, bool $read = false)
    {
        $client_id = $this->portal_client_id($read);

        if ($client_id === 0 || $assessment_id <= 0) {
            return null;
        }

        $assessment = $this->assessments_model->client_assessment($assessment_id, $client_id, Session::get('company_id'));

        return (is_array($assessment) && count($assessment) === 1) ? $assessment[0] : null;
    }

    private function portal_allows(int $assessment_id, array $flags, bool $read = false): bool
    {
        $assessment = $this->portal_assessment_access($assessment_id, $read);

        if ($assessment === null) {
            return false;
        }

        foreach ($flags as $flag) {
            if ((int) ($assessment[$flag] ?? 0) === 1) {
                return true;
            }
        }

        return false;
    }

    private function portal_vault_allows(array $flags, bool $read = false): bool
    {
        $client_id = $this->portal_client_id($read);

        if ($client_id === 0) {
            return false;
        }

        $access = $this->assessments_model->client_vault_access($client_id, Session::get('company_id'));

        foreach ($flags as $flag) {
            if ((int) ($access[$flag] ?? 0) === 1) {
                return true;
            }
        }

        return false;
    }

    private function portal_refuse(string $message): void
    {
        echo json_encode(array(
            'success' => false,
            'message' => $message
        ));
        exit;
    }

    private function portal_client_id(bool $read = false): int
    {
        if (Session::get('user_type') === 'portal') {
            return (int) Session::get('client_id');
        }

        $preview_id = (int) Session::get('portal_preview_client_id');

        if (!$read || Session::get('user_type') !== 'staff' || $preview_id <= 0) {
            return 0;
        }

        $client = $this->clients_model->get_client($preview_id, Session::get('company_id'));

        return (is_array($client) && count($client) === 1) ? $preview_id : 0;
    }

    /**
     * client_id comes from the session, never from POST: it is the whole of the
     * caller's entitlement, so accepting it as a parameter would let any signed-in
     * client name someone else's.
     */
    public function portal_assessmentsAction(){

        $client_id = $this->portal_client_id(true);

        if ($client_id === 0) {
            echo json_encode(array());
            exit;
        }

        $data = array_values(array_filter($this->assessments_model->client_assessments($client_id, Session::get('company_id')), function ($row) {
            return (int) $row['client_can_open'] === 1;
        }));
        echo json_encode($data);
    }

    public function portal_foldersAction(){

        $client_id = $this->portal_client_id(true);

        if ($client_id === 0 || !$this->portal_vault_allows(array('client_view_vault', 'client_manage_evidence', 'client_edit_poam'), true)) {
            echo json_encode(array());
            exit;
        }

        $data = $this->evidence_model->portal_folders($client_id, Session::get('company_id'));
        echo json_encode($data);
    }

    public function portal_evidenceAction(){

        $client_id = $this->portal_client_id(true);

        if ($client_id === 0 || !$this->portal_vault_allows(array('client_view_vault', 'client_manage_evidence', 'client_edit_poam'), true)) {
            echo json_encode(array());
            exit;
        }

        $data = $this->evidence_model->portal_evidence($client_id, Session::get('company_id'));
        echo json_encode($data);
    }

    /**
     * A signed URL for one vault file. The row is re-fetched through the client
     * scope rather than by id alone, so a guessed id cannot produce a link, and a
     * file marked private is not reachable at all.
     */
    public function portal_evidence_urlAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $evidence = $this->portal_evidence_row((int) ($this->post['evidence_id'] ?? 0), true);

        if ($evidence === null || !$this->portal_vault_allows(array('client_open_files'), true)) {
            $response['message'] = 'That evidence could not be found';
            echo json_encode($response);
            exit;
        }

        $url = S3Service::presigned_get_url($evidence['file_key'], 300, html_entity_decode((string) $evidence['file_name'], ENT_QUOTES, 'UTF-8'));

        if ($url === '') {
            $response['message'] = 'That file could not be opened';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'ok';
        $response['url'] = $url;
        echo json_encode($response);
    }

    /**
     * One vault row the calling client is entitled to see, or null. Reached by id
     * within the organisation, then re-checked against the caller's own client.
     */
    private function portal_evidence_row($evidence_id, bool $read = false)
    {
        $client_id = $this->portal_client_id($read);

        if ($client_id === 0 || empty($evidence_id)) {
            return null;
        }

        $evidence = $this->evidence_model->get_evidence($evidence_id, Session::get('company_id'));

        if (!is_array($evidence) || count($evidence) !== 1) {
            return null;
        }

        if ((int) $evidence[0]['evidence_private'] === 1) {
            return null;
        }

        if ((int) $evidence[0]['client_id'] !== $client_id) {
            return null;
        }

        return $evidence[0];
    }

    public function portal_item_evidenceAction(){

        $item = $this->portal_item_row((int) ($this->post['item_id'] ?? 0), true);

        if ($item === null || !$this->portal_allows((int) $item['assessment_id'], array('client_view_controls'), true)) {
            echo json_encode(array());
            exit;
        }

        $data = $this->evidence_model->portal_item_evidence(
            (int) $this->post['item_id'],
            $this->portal_client_id(true),
            Session::get('company_id')
        );

        foreach ($data as $index => $row) {
            $data[$index]['can_unlink'] = ((int) $row['linked_by'] > 0 && (int) $row['linked_by'] === (int) Session::get('user_id'));
            unset($data[$index]['linked_by']);
        }

        echo json_encode($data);
    }

    public function portal_link_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item = $this->portal_item_row((int) ($this->post['item_id'] ?? 0));
        $evidence = $this->portal_evidence_row((int) ($this->post['evidence_id'] ?? 0));

        if ($item === null || $evidence === null || !$this->portal_allows((int) $item['assessment_id'], array('client_manage_evidence'))) {
            $response['message'] = 'That evidence could not be attached to this control';
            echo json_encode($response);
            exit;
        }

        $link_id = $this->evidence_model->link_evidence(
            $evidence['id'],
            $item['id'],
            Session::get('company_id'),
            Session::get('user_id')
        );

        if (empty($link_id)) {
            $response['message'] = 'That evidence could not be attached to this control';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'Evidence attached';
        echo json_encode($response);
    }

    public function portal_unlink_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item = $this->portal_item_row((int) ($this->post['item_id'] ?? 0));
        $evidence = $this->portal_evidence_row((int) ($this->post['evidence_id'] ?? 0));

        if ($item === null || $evidence === null || !$this->portal_allows((int) $item['assessment_id'], array('client_manage_evidence'))) {
            $response['message'] = 'That attachment could not be found';
            echo json_encode($response);
            exit;
        }

        $rows = $this->evidence_model->portal_unlink_evidence($evidence['id'], $item['id'], Session::get('company_id'), (int) Session::get('user_id'));

        if ($rows === 0) {
            $response['message'] = 'You can only detach evidence you attached';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'Evidence detached';
        echo json_encode($response);
    }

    /**
     * A client may withdraw a file they uploaded themselves, and only while no
     * control has been evidenced with it: delete_evidence purges the link rows, so
     * removing an attached file would silently unpick an assessor's work.
     */
    public function portal_delete_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $evidence = $this->portal_evidence_row((int) ($this->post['evidence_id'] ?? 0));

        if ($evidence === null || !$this->portal_vault_allows(array('client_manage_evidence'))) {
            $response['message'] = 'That evidence could not be found';
            echo json_encode($response);
            exit;
        }

        if ((int) $evidence['uploaded_by'] !== (int) Session::get('user_id')) {
            $response['message'] = 'You can only remove files you uploaded';
            echo json_encode($response);
            exit;
        }

        if (count($this->evidence_model->load_evidence_links($evidence['id'], Session::get('company_id'))) > 0) {
            $response['message'] = 'This file is attached to a control. Ask us to remove it.';
            echo json_encode($response);
            exit;
        }

        $this->evidence_model->delete_evidence($evidence['id'], Session::get('company_id'), Session::get('user_id'));
        S3Service::delete_key($evidence['file_key']);

        $response['success'] = true;
        $response['message'] = 'Evidence removed';
        echo json_encode($response);
    }

    /**
     * One control the calling client is entitled to. get_item returns the
     * assessment's client_id, so the check needs no extra query - and its
     * ai.* includes notes, which stays server-side.
     */
    private function portal_item_row($item_id, bool $read = false)
    {
        $client_id = $this->portal_client_id($read);

        if ($client_id === 0 || empty($item_id)) {
            return null;
        }

        $item = $this->assessments_model->get_item($item_id, Session::get('company_id'));

        if (!is_array($item) || count($item) !== 1) {
            return null;
        }

        if ((int) $item[0]['client_id'] !== $client_id) {
            return null;
        }

        return $item[0];
    }

    /**
     * The portal's way in to the shared upload. The client is taken from the
     * session and written over whatever was posted, so a client can only ever
     * upload into its own vault.
     */
    public function portal_upload_evidenceAction(){

        if (Session::get('user_type') !== 'portal' || empty(Session::get('client_id'))) {
            echo json_encode(array(
                'success' => false,
                'message' => 'That client could not be found'
            ));
            exit;
        }

        if (!$this->portal_vault_allows(array('client_manage_evidence', 'client_edit_poam'))) {
            $this->portal_refuse('Uploading evidence is not turned on for you');
        }

        $this->post['client_id'] = (int) Session::get('client_id');
        $this->upload_evidenceAction();
    }

    public function portal_itemsAction(){

        $client_id = $this->portal_client_id(true);

        if ($client_id === 0 || !$this->portal_allows((int) ($this->post['assessment_id'] ?? 0), array('client_view_controls', 'client_view_dashboard'), true)) {
            echo json_encode(array());
            exit;
        }

        $data = $this->assessments_model->portal_items(
            (int) ($this->post['assessment_id'] ?? 0),
            $client_id,
            Session::get('company_id')
        );

        echo json_encode($data);
    }

    public function portal_assessment_scoreAction(){

        $assessment = $this->portal_assessment_access((int) ($this->post['assessment_id'] ?? 0), true);

        if ($assessment === null || (int) $assessment['client_view_dashboard'] !== 1) {
            $this->portal_refuse('That assessment could not be found');
        }

        $full = $this->assessments_model->get_assessment((int) $assessment['id'], Session::get('company_id'));
        $review = $this->assessment_review($full[0]);

        echo json_encode(array(
            'success' => true,
            'score' => $review['score']
        ));
    }

    /** The client records results on their own assessment when its access settings allow it; save_item does the rest. */
    public function portal_save_itemAction(){

        $item = $this->portal_item_row((int) ($this->post['item_id'] ?? 0));

        if ($item === null || !$this->portal_allows((int) $item['assessment_id'], array('client_edit_results'))) {
            $this->portal_refuse('That control could not be found');
        }

        $this->save_itemAction();
    }

    public function load_client_assessmentsAction(){

        $client_id = (int) ($this->post['client_id'] ?? 0);

        if (!$this->owns_client($client_id)) {
            echo json_encode(array());
            exit;
        }

        $data = $this->assessments_model->client_assessments($client_id, Session::get('company_id'));
        echo json_encode($data);
    }

    /**
     * Everything the dashboard draws, in one request. Grouped queries rather than
     * one per client or per assessment, so the page cost does not grow with the
     * size of the organisation.
     */
    public function load_dashboardAction(){

        $company_id = Session::get('company_id');
        $totals = $this->dashboard_model->totals($company_id);

        $response = array(
            'totals' => (count($totals) === 1 ? $totals[0] : array()),
            'results' => $this->dashboard_model->result_totals($company_id),
            'assessment_status' => $this->dashboard_model->assessment_status($company_id),
            'poam' => $this->dashboard_model->poam_totals($company_id),
            'milestones' => $this->dashboard_model->upcoming_milestones($company_id),
            'attention' => $this->dashboard_model->attention($company_id)
        );

        echo json_encode($response);
    }

    /**
     * The plan this company is on, read from its subscription in the platform's
     * own Stripe account. Memoised for the request: the gates below can fire more
     * than once in a single call and this is a network round trip.
     *
     * Two deliberate fallbacks, both open rather than closed:
     *
     * A Stripe failure returns '' and every gate passes. Blocking creation across
     * the product because a payments API is unreachable trades a billing rule for
     * an outage, which is the wrong way round.
     *
     * A company with no subscription also passes. Every tenant predates billing,
     * so gating them at nothing would lock existing customers out of their own
     * data the moment this shipped. Restricting unsubscribed companies is a
     * product decision, not a technical one - it is made by giving them a plan.
     */
    /**
     * The plan this company is on.
     *
     * Returns Plans::FREE when it has never subscribed - a free account is a plan
     * with its own limits, not an absence of one. Returns '' only when the answer
     * could not be established, which is an outage rather than a fact about the
     * company, and callers let that pass rather than dropping a paying customer
     * to the free tier because the payment service was briefly unreachable.
     */
    private function company_plan_name(): string
    {
        static $plan_name = null;

        if ($plan_name !== null) {
            return $plan_name;
        }

        $plan_name = '';

        $company = $this->companies_model->get_company(Session::get('company_id'));

        if (!is_array($company) || count($company) !== 1) {
            return $plan_name;
        }

        $customer_id = (string) ($company[0]['platform_customer_id'] ?? '');

        /* No billing record at all is a company that has never subscribed. */
        if ($customer_id === '') {
            $plan_name = Plans::FREE;
            return $plan_name;
        }

        $lookup = StripeService::subscription_lookup($customer_id);

        if (!$lookup['reachable']) {
            return $plan_name;
        }

        if (empty($lookup['subscription']['id'])) {
            $plan_name = Plans::FREE;
            return $plan_name;
        }

        $price_id = $lookup['subscription']['items']['data'][0]['price']['id'] ?? '';

        /* The product comes back as an id unless expanded, so the plan is matched
           by the name held against that price in the catalogue Stripe returns. */
        foreach (StripeService::platform_plans() as $plan) {
            if ($plan['price_id'] === $price_id) {
                $plan_name = $plan['name'];
                break;
            }
        }

        /* Reachable, with a live subscription whose price is not in the catalogue
           (archived, internal, or otherwise off-catalogue): that is a fact about
           the company, not an outage, so it fails closed to the free tier rather
           than staying '' and reading as "limits unknown, allow everything". */
        if ($plan_name === '') {
            $plan_name = Plans::FREE;
        }

        return $plan_name;
    }

    /**
     * Refuse when this company's plan does not include invoicing at all. Free
     * accounts do the compliance work; billing is what the subscription buys.
     */
    private function refuse_unless_plan_allows_billing(): void
    {
        $plan_name = $this->company_plan_name();

        if ($plan_name === '' || Plans::allows_billing($plan_name)) {
            return;
        }

        echo json_encode(array(
            'success'    => false,
            'message'    => 'Billing is not included on the free account. Subscribe to raise invoices.',
            'plan_limit' => 'billing'
        ));
        exit;
    }

    /**
     * Refuse when the company's plan has no room left. Echoes and exits like the
     * permission refusals do, so a gate that is forgotten reads as a broken
     * feature rather than an unenforced limit.
     */
    private function refuse_unless_plan_allows(string $limit, int $existing, string $noun): void
    {
        $plan_name = $this->company_plan_name();

        if ($plan_name === '' || Plans::allows($plan_name, $limit, $existing)) {
            return;
        }

        $cap = Plans::limits($plan_name)[$limit] ?? 0;

        echo json_encode(array(
            'success'    => false,
            'message'    => ($plan_name === Plans::FREE)
                ? 'The free account includes '.$cap.' '.($cap === 1 ? rtrim($noun, 's') : $noun).'. Subscribe to add more.'
                : 'Your plan includes '.$cap.' '.$noun.'. Upgrade to add more.',
            'plan_limit' => $limit
        ));
        exit;
    }

    public function save_clientAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $company_id = Session::get('company_id');

        /* Only on create. Editing the fifth client must stay possible on a plan
           whose ceiling is five, or the limit would lock the data it allows. */
        if ($client_id === 0) {
            $this->refuse_unless_plan_allows('clients', $this->clients_model->count_clients($company_id), 'clients');
        }

        if (empty($this->post['company_name'])) {
            $response['message'] = 'Company name is required';
            echo json_encode($response);
            return;
        }

        $email = html_entity_decode((string) ($this->post['contact_email'] ?? ''), ENT_QUOTES, 'UTF-8');

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'Enter a valid contact email address';
            echo json_encode($response);
            return;
        }

        $billing_name  = $this->input('billing_name');
        $billing_email = html_entity_decode((string) ($this->post['billing_email'] ?? ''), ENT_QUOTES, 'UTF-8');

        if ($billing_email !== '' && !filter_var($billing_email, FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'Enter a valid billing email address';
            echo json_encode($response);
            return;
        }

        $country = $this->input('country');

        $problem = $this->client_problem($email, $billing_email, $country);

        if ($problem !== '') {
            $response['message'] = $problem;
            echo json_encode($response);
            return;
        }

        $found = Regions::find($country);
        $country = ($found === null ? $country : $found['name']);
        $contact_phone = Regions::phone($country, $this->input('contact_phone'));
        $billing_phone = Regions::phone($country, $this->input('billing_phone'));

        if ($client_id > 0) {

            $client = $this->clients_model->get_client($client_id, $company_id);

            if (!is_array($client) || count($client) !== 1) {
                $response['message'] = 'That client could not be found';
                echo json_encode($response);
                return;
            }

            $this->clients_model->update_client(
                $client_id,
                $company_id,
                $this->post['company_name'],
                $this->post['contact_name'],
                $this->post['contact_title'],
                $this->post['contact_email'],
                $contact_phone,
                ($this->post['address_1'] ?? ''),
                ($this->post['address_2'] ?? ''),
                $this->post['city'],
                $this->post['state'],
                $this->post['postal_code'],
                $country,
                $billing_name,
                $this->input('billing_title'),
                $billing_email,
                $billing_phone,
                Session::get('user_id')
            );

            $response['success'] = true;
            $response['message'] = 'Client updated';
            $response['client_id'] = $client_id;
            echo json_encode($response);
            return;
        }

        $response['client_id'] = $this->clients_model->add_client(
            $company_id,
            $this->post['company_name'],
            ($this->post['contact_name'] ?? ''),
            ($this->post['contact_title'] ?? ''),
            ($this->post['contact_email'] ?? ''),
            $contact_phone,
            ($this->post['address_1'] ?? ''),
            ($this->post['address_2'] ?? ''),
            ($this->post['city'] ?? ''),
            ($this->post['state'] ?? ''),
            ($this->post['postal_code'] ?? ''),
            $country,
            $billing_name,
            $this->input('billing_title'),
            $billing_email,
            $billing_phone,
            Session::get('user_id')
        );

        $response['success'] = true;
        $response['message'] = 'Client added';
        echo json_encode($response);
    }

    /**
     * The checks a client must pass on add and edit: business email addresses in a valid
     * format, phone numbers in international format, and a known country and
     * state. Returns the first problem, or '' when there is none.
     */
    private function client_problem($email, $billing_email, $country): string
    {
        $emails = array(
            'primary contact' => $email,
            'billing contact' => $billing_email
        );

        foreach ($emails as $who => $address) {

            if ($address === '') {
                continue;
            }

            if (!EmailRules::is_valid_format($address)) {
                return 'Enter a valid email address for the '.$who;
            }

            if (EmailRules::is_free($address)) {
                return 'Use a business email address for the '.$who.', not a free provider';
            }
        }

        $phones = array(
            'primary contact' => $this->input('contact_phone'),
            'billing contact' => $this->input('billing_phone')
        );

        foreach ($phones as $who => $phone) {

            if ($phone === '') {
                continue;
            }

            $full = Regions::phone($country, $phone);

            if ($full === '') {
                return 'Choose a country on the Company step so the '.$who.' phone number gets its country code';
            }

            if (!EmailRules::is_phone($full)) {
                return 'Enter a valid phone number for the '.$who;
            }
        }

        if ($country === '') {
            return '';
        }

        $found = Regions::find($country);

        if ($found === null) {
            return 'Choose a country from the list';
        }

        $state = $this->input('state');

        if ($state !== '' && !Regions::is_state($found['name'], $state)) {
            return 'Choose a state from the list for '.$found['name'];
        }

        return '';
    }

    /** A client's company name, edited from the client page. */
    public function save_client_nameAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $company_id = Session::get('company_id');
        $name = $this->input('company_name');

        $client = $this->clients_model->get_client($client_id, $company_id);

        if (!is_array($client) || count($client) !== 1) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            return;
        }

        if ($name === '') {
            $response['message'] = 'Enter the company name';
            echo json_encode($response);
            return;
        }

        $this->clients_model->update_company_name($client_id, $company_id, $name, Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Client renamed';
        echo json_encode($response);
    }

    /** A client's address, edited from the client page. */
    public function save_client_addressAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $company_id = Session::get('company_id');
        $country = $this->input('country');
        $state = $this->input('state');

        $client = $this->clients_model->get_client($client_id, $company_id);

        if (!is_array($client) || count($client) !== 1) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            return;
        }

        $found = Regions::find($country);

        if ($country !== '' && $found === null) {
            $response['message'] = 'Choose a country from the list';
            echo json_encode($response);
            return;
        }

        if ($state !== '' && ($found === null || !Regions::is_state($found['name'], $state))) {
            $response['message'] = 'Choose a state from the list';
            echo json_encode($response);
            return;
        }

        $this->clients_model->update_address(
            $client_id,
            $company_id,
            $this->input('address_1'),
            $this->input('address_2'),
            $this->input('city'),
            $state,
            $this->input('postal_code'),
            ($found === null ? '' : $found['name']),
            Session::get('user_id')
        );

        $response['success'] = true;
        $response['message'] = 'Address saved';
        echo json_encode($response);
    }

    /** One contact on a client, primary or billing, edited from the client page. */
    public function save_client_contactAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $company_id = Session::get('company_id');
        $which = $this->input('contact');
        $email = $this->input('email');
        $phone = $this->input('phone');

        if ($which !== 'primary' && $which !== 'billing') {
            echo json_encode($response);
            return;
        }

        $client = $this->clients_model->get_client($client_id, $company_id);

        if (!is_array($client) || count($client) !== 1) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            return;
        }

        if ($email !== '' && !EmailRules::is_valid_format($email)) {
            $response['message'] = 'Enter a valid email address';
            echo json_encode($response);
            return;
        }

        if ($email !== '' && EmailRules::is_free($email)) {
            $response['message'] = 'Use a business email address, not a free provider';
            echo json_encode($response);
            return;
        }

        if ($phone !== '') {

            $phone = Regions::phone(html_entity_decode((string) $client[0]['country'], ENT_QUOTES, 'UTF-8'), $phone);

            if ($phone === '' || !EmailRules::is_phone($phone)) {
                $response['message'] = 'Enter a valid phone number';
                echo json_encode($response);
                return;
            }
        }

        if ($which === 'primary') {
            $this->clients_model->update_primary_contact($client_id, $company_id, $this->input('name'), $this->input('title'), $email, $phone, Session::get('user_id'));
        } else {
            $this->clients_model->update_billing_contact($client_id, $company_id, $this->input('name'), $this->input('title'), $email, $phone, Session::get('user_id'));
        }

        $response['success'] = true;
        $response['message'] = 'Contact saved';
        echo json_encode($response);
    }

    public function delete_clientAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

                /**
         * A client with money outstanding cannot simply disappear: Stripe would go
         * on emailing and dunning for an invoice this application could no longer
         * show as settled.
         */
        $outstanding = $this->invoices_model->count_open_client_invoices((int) ($this->post['client_id'] ?? 0), Session::get('company_id'));

        if ($outstanding > 0) {
            echo json_encode(array(
                'success' => false,
                'message' => 'This client has '.$outstanding.' invoice(s) still awaiting payment. Settle or void them first.'
            ));
            return;
        }

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $company_id = Session::get('company_id');
        $client = $this->clients_model->get_client($client_id, $company_id);

        if (!is_array($client) || count($client) !== 1) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            return;
        }

        $live = $this->subscriptions_model->count_live_client_subscriptions($client_id, $company_id);

        if ($live > 0) {
            $response['message'] = 'This client has '.$live.' active subscription(s). Cancel them first.';
            echo json_encode($response);
            return;
        }

        $this->clients_model->delete_client($client_id, $company_id, Session::get('user_id'));
        $this->user_model->disable_client_users($client_id);

        $response['success'] = true;
        $response['message'] = 'Client deleted';
        echo json_encode($response);
    }

    /* ------------------------------------------------------------ user admin */



    public function complete_assessmentAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $assessment = $this->assessments_model->get_assessment($assessment_id, Session::get('company_id'));

        if (count($assessment) !== 1) {
            $response['message'] = 'That assessment could not be found';
            echo json_encode($response);
            exit;
        }

        $review = $this->assessment_review($assessment[0]);
        $blocking = AssessmentChecks::blocking($review['issues']);

        if (count($blocking) > 0) {
            $response['message'] = count($blocking).' '.(count($blocking) === 1 ? 'check needs' : 'checks need').' fixing before this assessment can be completed';
            $response['issues'] = $review['issues'];
            echo json_encode($response);
            exit;
        }

        $this->assessments_model->set_assessment_status($assessment_id, Session::get('company_id'), 'Complete', Session::get('user_id'));
        ReportStates::sync($assessment_id, (int) Session::get('company_id'), (int) Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Assessment complete';
        $response['assessment_status'] = 'Complete';
        echo json_encode($response);
    }

    /** Score and checks for one assessment row (as returned by get_assessment). */
    private function assessment_review(array $assessment): array
    {
        $definition = FrameworkLibrary::get((string) $assessment['framework_key']);
        $controls = $this->assessments_model->load_controls((int) $assessment['id'], Session::get('company_id'));
        $score = $definition === null ? null : AssessmentScore::score($definition, $assessment, $controls);

        return array(
            'score' => $score,
            'issues' => AssessmentChecks::run($definition, $assessment, $controls, $score)
        );
    }

    public function assessment_checksAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $assessment = $this->assessments_model->get_assessment($assessment_id, Session::get('company_id'));

        if (count($assessment) !== 1) {
            echo json_encode(array(
                'success' => false,
                'message' => 'That assessment could not be found'
            ));
            exit;
        }

        $review = $this->assessment_review($assessment[0]);

        echo json_encode(array(
            'success' => true,
            'score' => $review['score'],
            'issues' => $review['issues']
        ));
    }

    public function load_usersAction(){

        $this->refuse_unless_company_admin();
        echo json_encode($this->user_model->get_users_by_company(Session::get('company_id')));
    }

    public function load_rolesAction(){
        echo json_encode($this->user_model->get_roles());
    }

    public function save_userAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $toDo = $this->post['toDo'];
        
        if ($toDo === '') {
            $response['message'] = 'Something went wrong';
            echo json_encode($response);
            exit;
        }

        /* Only on create. Editing an account must stay possible on a plan whose
           seat count is already full, or the limit would lock the people it
           allows out of their own details. */
        if ($toDo === 'add') {
            $this->refuse_unless_plan_allows('users', $this->user_model->count_users(Session::get('company_id')), 'users');
        }

        if ($this->post['first_name'] === '') {
            $response['message'] = 'First name is required';
            echo json_encode($response);
            exit;
        }

        if ($this->post['last_name'] === '') {
            $response['message'] = 'Last name is required';
            echo json_encode($response);
            exit;
        }
        
        if ($this->post['u_name'] === '') {
            $response['message'] = 'Username is required';
            echo json_encode($response);
            exit;
        }

        if ($this->post['user_email'] === '') {
            $response['message'] = 'Email is required';
            echo json_encode($response);
            exit;
        }

        if ($this->post['user_status'] === '') {
            $response['message'] = 'Status is required';
            echo json_encode($response);
            exit;
        }

        $bill_rate = $this->bill_rate_input('bill_rate');

        if ($bill_rate === false) {
            $response['message'] = 'Enter the bill rate as an amount, such as 150.00';
            echo json_encode($response);
            exit;
        }

        $company_id = Session::get('company_id');

        $check_email = ($toDo === 'add' ? $this->user_model->check_email($this->post['user_email']) : $this->user_model->check_email($this->post['user_email'], $this->post['user_id']));
        if (count($check_email) > 0) {
            $response['message'] = 'That email address is already in use';
            echo json_encode($response);
            exit;
        }

        $check_username = ($toDo === 'add' ? $this->user_model->check_username($this->post['u_name']) : $this->user_model->check_username($this->post['u_name'], $this->post['user_id']));
        if (count($check_username) > 0) {
            $response['message'] = 'That username is already in use';
            echo json_encode($response);
            exit;
        }

        /**
         * A client account is the pairing of user_type, the Client role and a real
         * client record; the database enforces all three together, so they are
         * settled here rather than trusted individually from the form.
         */

        $user_type = ($this->post['user_type'] === 'portal' ? 'portal' : 'staff');
        $client_id = ($user_type === 'portal' ? (int) ($this->post['client_id'] ?? 0) : 0);
        $role_id = ($user_type === 'portal' ? self::CLIENT_ROLE_ID : (int) $this->post['role_id']);

        if ($user_type === 'portal' && !$this->owns_client($client_id)) {
            $response['message'] = 'Choose the client this account belongs to';
            echo json_encode($response);
            exit;
        }

        if ($user_type === 'staff' && $role_id === self::CLIENT_ROLE_ID) {
            $response['message'] = 'The Client role is only for client portal accounts';
            echo json_encode($response);
            exit;
        }

        $existing = array();

        if ($toDo === 'update') {

            if (empty($this->post['user_id'])) {
                $response['message'] = 'User ID is required';
                echo json_encode($response);
                exit;
            }

            $existing = $this->editable_company_user($this->post['user_id']);

            if ($existing['user_type'] !== $user_type) {
                $response['message'] = 'A client account cannot become a staff account, or the reverse. Remove it and add a new one.';
                echo json_encode($response);
                exit;
            }
        }

        $rule_error = $this->account_rule_error($existing, (int) $company_id, $user_type, $role_id, (string) $this->post['user_status']);

        if ($rule_error !== '') {
            $response['message'] = $rule_error;
            echo json_encode($response);
            exit;
        }

        if ($toDo === 'update') {

            $this->retire_ai_history_if_access_changed($existing, (int) $company_id, $user_type, $client_id, $role_id);

            /* A portal account does not hold a seat, so turning one into staff
               takes a seat and has to pass the same limit as adding one. */
            if ($existing['user_type'] === 'portal' && $user_type === 'staff') {
                $this->refuse_unless_plan_allows('users', $this->user_model->count_users($company_id), 'users');
            }

            $this->user_model->update_user(
                $this->post['user_id'],
                $company_id,
                $role_id,
                $this->post['first_name'],
                $this->post['last_name'],
                $this->post['u_name'],
                $this->post['user_email'],
                $this->post['user_status'],
                $user_type,
                $client_id
            );
            if ($user_type !== 'staff' || array_key_exists('bill_rate', $this->post)) {
                $this->user_model->set_bill_rate($this->post['user_id'], ($user_type === 'staff' ? $bill_rate : null));
            }
            $this->notify_email_change($existing, $this->input('user_email'));
            $response['success'] = true;
            $response['message'] = 'User updated';
            echo json_encode($response);
            exit;
        } else if ($toDo === 'add') {

            $user_id = $this->user_model->add_user(
                Session::get('company_id'),
                $role_id,
                $this->post['first_name'],
                $this->post['last_name'],
                $this->post['u_name'],
                $this->post['user_email'],
                $this->post['user_status'],
                $user_type,
                $client_id
            );

            /**
             * add_user sets a random password and reset_pw, so the account is
             * unusable until the invite link is followed. Sent only once the row
             * exists, and only to an active account.
             */

            if (!empty($user_id) && $user_type === 'staff') {
                $this->user_model->set_bill_rate($user_id, $bill_rate);
            }

            $invited = false;

            if (!empty($user_id) && $this->post['user_status'] === 'Active') {
                $raw_token = $this->user_model->set_reset_token($user_id);
                $this->notifications_model->send_password_reset($this->input('user_email'), $this->input('first_name'), $raw_token);
                $invited = true;
            }

            $response['success'] = true;
            $response['message'] = ($invited
                ? 'User added and invited'
                : 'User added. Set the account to Active to send the invite.');
            echo json_encode($response);
            exit;
        }

        echo json_encode($response);
    }

    private function account_rule_error(array $existing, int $company_id, string $user_type, int $role_id, string $user_status): string
    {
        if (!in_array($user_status, array('Active', 'Disabled'), true)) {
            return 'Choose a status';
        }

        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', (string) $this->post['u_name'])) {
            return 'Username must be 3 to 60 characters using letters, numbers, dot, dash or underscore';
        }

        if (!filter_var($this->post['user_email'], FILTER_VALIDATE_EMAIL)) {
            return 'Enter a valid email address';
        }

        if ($user_type === 'staff' && !in_array($role_id, $this->user_model->staff_role_ids(), true)) {
            return 'Choose a role';
        }

        if (count($existing) === 0) {
            return '';
        }

        $was_admin = $existing['user_type'] === 'staff'
            && (int) $existing['role_id'] === self::ADMIN_ROLE_ID
            && $existing['user_status'] === 'Active';

        $stays_admin = $user_type === 'staff'
            && $role_id === self::ADMIN_ROLE_ID
            && $user_status === 'Active'
            && $company_id === (int) $existing['company_id'];

        if ($was_admin && !$stays_admin && $this->user_model->count_other_active_admins($existing['company_id'], $existing['user_id']) === 0) {
            return 'Every company needs an active admin. Make someone else an admin first.';
        }

        return '';
    }

    private function retire_ai_history_if_access_changed(array $existing, int $company_id, string $user_type, int $client_id, int $role_id): void
    {
        $changed = $existing['user_type'] !== $user_type
            || (int) $existing['client_id'] !== $client_id
            || (int) $existing['role_id'] !== $role_id
            || (int) $existing['company_id'] !== $company_id;

        if ($changed) {
            $ai_model = new AiModel();
            $ai_model->retire_user_history($existing['user_id']);
        }
    }

    private function refuse_removing_last_admin(array $user): void
    {
        $is_admin = $user['user_type'] === 'staff'
            && (int) $user['role_id'] === self::ADMIN_ROLE_ID
            && $user['user_status'] === 'Active';

        if ($is_admin && $this->user_model->count_other_active_admins($user['company_id'], $user['user_id']) === 0) {
            echo json_encode(array(
                'success' => false,
                'message' => 'Every company needs an active admin. Make someone else an admin first.'
            ));
            exit;
        }
    }

    /**
     * The global_ actions below are the only ones in the app that read across
     * tenants. Every one of them opens with this, and it answers rather than
     * returning a flag so that a missing check reads as a broken feature instead
     * of an open door.
     */
    private function refuse_unless_global_admin(): void
    {
        if ((int) Session::get('global_admin') === 1) {
            return;
        }

        echo json_encode(array(
            'success' => false,
            'message' => 'You do not have access to that'
        ));
        exit;
    }

    /**
     * Administering one's own organisation - its billing, its settings, its staff
     * accounts. Deliberately not global_admin: that flag is the cross-tenant
     * operator, and a company administrator must be able to run their own billing
     * without the ability to read every other organisation.
     *
     * This is the first thing in the application to read role_id, which until now
     * was a label shown in a dropdown. Answers rather than returning a flag, for
     * the same reason the global check does.
     */
    private function refuse_unless_company_admin(): void
    {
        if (Session::get('user_type') === 'staff' && (int) Session::get('role_id') === self::ADMIN_ROLE_ID) {
            return;
        }

        echo json_encode(array(
            'success' => false,
            'message' => 'You do not have access to that'
        ));
        exit;
    }

    public function global_usersAction(){

        $this->refuse_unless_global_admin();

        echo json_encode($this->user_model->get_all_users());
    }

    public function global_companiesAction(){

        $this->refuse_unless_global_admin();

        echo json_encode($this->companies_model->get_companies());
    }

    public function global_leadsAction(){

        $this->refuse_unless_global_admin();

        $sql_date_format = '%m/%d/%Y';
        $own = $this->companies_model->get_company(Session::get('company_id'));

        if (is_array($own) && count($own) === 1 && !empty($own[0]['date_format_sql'])) {
            $sql_date_format = $own[0]['date_format_sql'];
        }

        echo json_encode($this->leads_model->load_leads($sql_date_format));
    }

    /**
     * Every company's CISO.aero plan, read live from Stripe. Each row carries its
     * amount normalised to a month so the page can total MRR across intervals.
     */
    public function global_financialsAction(){

        $this->refuse_unless_global_admin();

        $response = array(
            'success' => false,
            'message' => 'Stripe could not be reached'
        );

        $lookup = StripeService::all_platform_subscriptions();

        if (!$lookup['reachable']) {
            $response['message'] = 'Stripe could not be reached: '.StripeService::last_error();
            echo json_encode($response);
            exit;
        }

        $companies = array();
        $customers = $this->companies_model->platform_customers();

        foreach (is_array($customers) ? $customers : array() as $company) {
            $companies[$company['platform_customer_id']] = $company;
        }

        $date_format = 'm/d/Y';
        $own = $this->companies_model->get_company(Session::get('company_id'));

        if (is_array($own) && count($own) === 1 && !empty($own[0]['date_format'])) {
            $date_format = $own[0]['date_format'];
        }

        $rows = array();

        foreach ($lookup['subscriptions'] as $subscription) {

            $customer_id = is_array($subscription['customer']) ? $subscription['customer']['id'] : (string) $subscription['customer'];

            if (!isset($companies[$customer_id])) {
                continue;
            }

            $monthly_cents = 0;
            $plan_name = '';
            $currency = (string) $subscription['currency'];
            $period_end = 0;

            foreach ($subscription['items']['data'] as $item) {

                $price = $item['price'];
                $amount = (int) $price['unit_amount'] * (int) ($item['quantity'] ?? 1);
                $count = max(1, (int) ($price['recurring']['interval_count'] ?? 1));

                switch ($price['recurring']['interval'] ?? 'month') {
                    case 'year':
                        $amount = $amount / (12 * $count);
                        break;
                    case 'week':
                        $amount = $amount * 52 / (12 * $count);
                        break;
                    case 'day':
                        $amount = $amount * 365 / (12 * $count);
                        break;
                    default:
                        $amount = $amount / $count;
                }

                $monthly_cents += $amount;

                if ($plan_name === '') {
                    $plan_name = (string) $item['product_name'];
                }

                $period_end = max($period_end, (int) ($item['current_period_end'] ?? 0));
            }

            $discount = StripeService::subscription_discount($subscription);
            $discount_label = '';

            if (!empty($discount) && ($discount['ends'] === 0 || $discount['ends'] > time())) {

                $months = 1;
                $first = $subscription['items']['data'][0]['price']['recurring'] ?? array();
                $count = max(1, (int) ($first['interval_count'] ?? 1));

                if (($first['interval'] ?? 'month') === 'year') {
                    $months = 12 * $count;
                } elseif (($first['interval'] ?? 'month') === 'month') {
                    $months = $count;
                }

                if ($discount['percent_off'] > 0) {
                    $monthly_cents = $monthly_cents * (1 - min(100, $discount['percent_off']) / 100);
                } elseif ($discount['amount_off'] > 0) {
                    $monthly_cents = max(0, $monthly_cents - $discount['amount_off'] / $months);
                }

                $discount_label = $discount['label'];
            }

            $ended_at = (int) ($subscription['ended_at'] ?? 0);
            $canceled_at = (int) ($subscription['canceled_at'] ?? 0);
            $cancelling = !empty($subscription['cancel_at_period_end']) || !empty($subscription['cancel_at']);

            $rows[] = array(
                'subscription_id' => $subscription['id'],
                'company_id'      => (int) $companies[$customer_id]['id'],
                'company_name'    => html_entity_decode($companies[$customer_id]['company_name'], ENT_QUOTES, 'UTF-8'),
                'plan_name'       => $plan_name,
                'subscription_status' => $subscription['status'],
                'currency'        => $currency,
                'monthly_cents'   => (int) round($monthly_cents),
                'discount_label'  => $discount_label,
                'cancelling'      => $cancelling,
                'started_display' => date($date_format, (int) $subscription['start_date']),
                'renews_display'  => ($period_end > 0 && $subscription['status'] !== 'canceled') ? date($date_format, $period_end) : '',
                'ended_display'   => $ended_at > 0 ? date($date_format, $ended_at) : '',
                'ended_at'        => $ended_at,
                'canceled_at'     => $canceled_at
            );
        }

        $response['success'] = true;
        $response['message'] = '';
        $response['subscriptions'] = $rows;
        echo json_encode($response);
    }

    /**
     * The client list belongs to whichever company the account is being placed in,
     * not to the admin's own, so it is fetched per company rather than from the
     * session like load_clients does.
     */
    public function global_clientsAction(){

        $this->refuse_unless_global_admin();

        $clients = array();

        foreach ($this->clients_model->all_clients() as $client) {
            $clients[] = array(
                'id' => (int) $client['id'],
                'company_id' => (int) $client['company_id'],
                'company_name' => html_entity_decode((string) $client['company_name'], ENT_QUOTES, 'UTF-8')
            );
        }

        echo json_encode($clients);
    }

    public function global_save_userAction(){

        $this->refuse_unless_global_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $user_id = (int) ($this->post['user_id'] ?? 0);
        $toDo = ($user_id > 0 ? 'update' : 'add');

        $bill_rate = $this->bill_rate_input('bill_rate');

        if ($bill_rate === false) {
            $response['message'] = 'Enter the bill rate as an amount, such as 150.00';
            echo json_encode($response);
            exit;
        }

        if ($this->post['first_name'] === '') {
            $response['message'] = 'First name is required';
            echo json_encode($response);
            exit;
        }

        if ($this->post['last_name'] === '') {
            $response['message'] = 'Last name is required';
            echo json_encode($response);
            exit;
        }

        if ($this->post['u_name'] === '') {
            $response['message'] = 'Username is required';
            echo json_encode($response);
            exit;
        }

        if ($this->post['user_email'] === '') {
            $response['message'] = 'Email is required';
            echo json_encode($response);
            exit;
        }

        if ($this->post['user_status'] === '') {
            $response['message'] = 'Status is required';
            echo json_encode($response);
            exit;
        }

        $company_id = (int) ($this->post['company_id'] ?? 0);
        $company = $this->companies_model->get_company($company_id);

        if (!is_array($company) || count($company) !== 1) {
            $response['message'] = 'Choose the company this account belongs to';
            echo json_encode($response);
            exit;
        }

        $existing = array();

        if ($toDo === 'update') {

            $rows = $this->user_model->get_any_user($user_id);

            if (!is_array($rows) || count($rows) !== 1) {
                $response['message'] = 'That user could not be found';
                echo json_encode($response);
                exit;
            }

            $existing = $rows[0];
        }

        $check_email = ($toDo === 'add'
            ? $this->user_model->check_email($this->post['user_email'])
            : $this->user_model->check_email($this->post['user_email'], $user_id));

        if (count($check_email) > 0) {
            $response['message'] = 'That email address is already in use';
            echo json_encode($response);
            exit;
        }

        $check_username = ($toDo === 'add'
            ? $this->user_model->check_username($this->post['u_name'])
            : $this->user_model->check_username($this->post['u_name'], $user_id));

        if (count($check_username) > 0) {
            $response['message'] = 'That username is already in use';
            echo json_encode($response);
            exit;
        }

        $user_type = ($this->post['user_type'] === 'portal' ? 'portal' : 'staff');
        $client_id = ($user_type === 'portal' ? (int) ($this->post['client_id'] ?? 0) : 0);
        $role_id = ($user_type === 'portal' ? self::CLIENT_ROLE_ID : (int) $this->post['role_id']);
        $global_admin = ($user_type === 'staff' && (int) ($this->post['global_admin'] ?? 0) === 1 ? 1 : 0);

        if ($user_type === 'portal') {

            $client = $this->clients_model->get_client($client_id, $company_id);

            if (!is_array($client) || count($client) !== 1) {
                $response['message'] = 'Choose the client this account belongs to';
                echo json_encode($response);
                exit;
            }
        }

        if ($user_type === 'staff' && $role_id === self::CLIENT_ROLE_ID) {
            $response['message'] = 'The Client role is only for client portal accounts';
            echo json_encode($response);
            exit;
        }

        $rule_error = $this->account_rule_error($existing, $company_id, $user_type, $role_id, (string) $this->post['user_status']);

        if ($rule_error !== '') {
            $response['message'] = $rule_error;
            echo json_encode($response);
            exit;
        }

        /**
         * An admin cannot lock themselves out of this page or delete their own way
         * in. Both are checked here as well as hidden in the view.
         */

        if ($toDo === 'update' && $user_id === (int) Session::get('user_id')) {

            if ($global_admin !== 1) {
                $response['message'] = 'You cannot remove your own global admin access';
                echo json_encode($response);
                exit;
            }

            if ($this->post['user_status'] !== 'Active') {
                $response['message'] = 'You cannot disable your own account';
                echo json_encode($response);
                exit;
            }
        }

        if ($toDo === 'update') {

            $this->retire_ai_history_if_access_changed($existing, $company_id, $user_type, $client_id, $role_id);

            $this->user_model->global_update_user(
                $user_id,
                $company_id,
                $role_id,
                $this->post['first_name'],
                $this->post['last_name'],
                $this->post['u_name'],
                $this->post['user_email'],
                $this->post['user_status'],
                $user_type,
                $client_id,
                $global_admin,
                ($user_type === 'staff' ? $bill_rate : null)
            );

            $this->notify_email_change($existing, $this->input('user_email'));

            $response['success'] = true;
            $response['message'] = 'User updated';
            echo json_encode($response);
            exit;
        }

        $new_user_id = $this->user_model->add_user(
            $company_id,
            $role_id,
            $this->post['first_name'],
            $this->post['last_name'],
            $this->post['u_name'],
            $this->post['user_email'],
            $this->post['user_status'],
            $user_type,
            $client_id
        );

        if (empty($new_user_id)) {
            echo json_encode($response);
            exit;
        }

        if ($global_admin === 1) {
            $this->user_model->set_global_admin($new_user_id, $global_admin);
        }

        if ($user_type === 'staff') {
            $this->user_model->set_bill_rate($new_user_id, $bill_rate);
        }

        $invited = false;

        if ($this->post['user_status'] === 'Active') {
            $raw_token = $this->user_model->set_reset_token($new_user_id);
            $this->notifications_model->send_password_reset($this->input('user_email'), $this->input('first_name'), $raw_token);
            $invited = true;
        }

        $response['success'] = true;
        $response['message'] = ($invited
            ? 'User added and invited'
            : 'User added. Set the account to Active to send the invite.');
        echo json_encode($response);
    }

    public function global_delete_userAction(){

        $this->refuse_unless_global_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $user_id = (int) ($this->post['user_id'] ?? 0);

        if ($user_id === (int) Session::get('user_id')) {
            $response['message'] = 'You cannot remove your own account';
            echo json_encode($response);
            exit;
        }

        $rows = $this->user_model->get_any_user($user_id);

        if (!is_array($rows) || count($rows) !== 1) {
            $response['message'] = 'That user could not be found';
            echo json_encode($response);
            exit;
        }

        $this->refuse_removing_last_admin($rows[0]);

        $this->user_model->delete_user($user_id, $rows[0]['company_id']);

        $response['success'] = true;
        $response['message'] = 'User deleted';
        echo json_encode($response);
    }

    /**
     * Every column of the user row except the credential and lockout ones goes
     * into the session, at sign-in and on both sides of a switch. The plan and
     * portal preview values are per-company caches, so they are dropped.
     */
    private function load_user_session(array $user): void
    {
        $non_session_fields = array(
            'p_word',
            'reset_token',
            'reset_token_expires',
            'failed_login_count',
            'last_failed_login',
            'locked_until',
            'password_changed_at',
            'mfa_totp_secret',
            'mfa_totp_last_step',
            'mfa_email_code',
            'mfa_email_expires',
            'mfa_email_sent_at'
        );

        foreach ($user as $key => $value) {
            if (!in_array($key, $non_session_fields)) {
                Session::set($key, $value);
            }
        }

        Session::destroyValue('plan_name');
        Session::destroyValue('plan_name_at');
        Session::destroyValue('portal_preview_client_id');
    }

    /**
     * A global admin takes on another account to see what it sees. Their own
     * id is kept as impersonator_id, which is the only way back: the session
     * now carries the target's flags, global_admin included.
     */
    public function global_impersonateAction(){

        $this->refuse_unless_global_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if ((int) Session::get('impersonator_id') > 0) {
            $response['message'] = 'Return to your own account first';
            echo json_encode($response);
            exit;
        }

        $admin_id = (int) Session::get('user_id');
        $user_id = (int) ($this->post['user_id'] ?? 0);

        if ($user_id === $admin_id) {
            $response['message'] = 'That is your own account';
            echo json_encode($response);
            exit;
        }

        $rows = $this->user_model->get_user_by_id($user_id);

        if (!is_array($rows) || count($rows) !== 1) {
            $response['message'] = 'That user could not be found';
            echo json_encode($response);
            exit;
        }

        $user = $rows[0];

        if ($user['user_status'] !== 'Active') {
            $response['message'] = 'Only active accounts can be switched to';
            echo json_encode($response);
            exit;
        }

        if ((int) $user['global_admin'] === 1) {
            $response['message'] = 'Global admin accounts cannot be switched to';
            echo json_encode($response);
            exit;
        }

        $this->load_user_session($user);
        Session::set('impersonator_id', $admin_id);
        session_regenerate_id(true);

        error_log('[impersonation] user '.$admin_id.' switched to user '.$user_id);

        $response['success'] = true;
        $response['message'] = 'Switched to '.$user['first_name'].' '.$user['last_name'];
        echo json_encode($response);
    }

    /**
     * Restores the admin's own session. The admin row is re-read and must still
     * be an active global admin; if it is not, the whole session ends.
     */
    public function end_impersonationAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $admin_id = (int) Session::get('impersonator_id');

        if ($admin_id <= 0) {
            $response['message'] = 'You are already on your own account';
            echo json_encode($response);
            exit;
        }

        $user_id = (int) Session::get('user_id');
        $rows = $this->user_model->get_user_by_id($admin_id);

        if (!is_array($rows) || count($rows) !== 1 || $rows[0]['user_status'] !== 'Active' || (int) $rows[0]['global_admin'] !== 1) {
            Session::destroy();
            $response['message'] = 'Your session has ended. Sign in again.';
            echo json_encode($response);
            exit;
        }

        $this->load_user_session($rows[0]);
        Session::destroyValue('impersonator_id');
        session_regenerate_id(true);

        error_log('[impersonation] user '.$admin_id.' returned from user '.$user_id);

        $response['success'] = true;
        $response['message'] = 'Back on your own account';
        echo json_encode($response);
    }

    public function global_reset_passwordAction(){

        $this->refuse_unless_global_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $rows = $this->user_model->get_any_user((int) ($this->post['user_id'] ?? 0));

        if (!is_array($rows) || count($rows) !== 1) {
            $response['message'] = 'That user could not be found';
            echo json_encode($response);
            exit;
        }

        $user = $rows[0];
        $raw_token = $this->user_model->set_reset_token($user['user_id']);
        $this->notifications_model->send_password_reset($user['user_email'], $user['first_name'], $raw_token);

        $response['success'] = true;
        $response['message'] = 'A reset link has been sent to ' . $user['user_email'];
        echo json_encode($response);
    }

    public function delete_userAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $user = $this->editable_company_user($this->post['user_id'] ?? 0);

        if ((int) $user['user_id'] === (int) Session::get('user_id')) {
            $response['message'] = 'You cannot remove your own account';
            echo json_encode($response);
            exit;
        }

        $this->refuse_removing_last_admin($user);

        $this->user_model->delete_user($user['user_id'], Session::get('company_id'));

        $response['success'] = true;
        $response['message'] = 'User removed';
        echo json_encode($response);
    }

    public function reset_user_passwordAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $user = $this->editable_company_user($this->post['user_id'] ?? 0);
        $raw_token = $this->user_model->set_reset_token($user['user_id']);
        $this->notifications_model->send_password_reset($user['user_email'], $user['first_name'], $raw_token);

        $response['success'] = true;
        $response['message'] = 'A reset link has been sent to ' . $user['user_email'];
        echo json_encode($response);
    }

    public function address_suggestAction(){

        $query = trim((string) html_entity_decode((string) ($this->post['query'] ?? ''), ENT_QUOTES, 'UTF-8'));
        $country = trim((string) html_entity_decode((string) ($this->post['country'] ?? ''), ENT_QUOTES, 'UTF-8'));

        if (strlen($query) < 4) {
            echo json_encode(array('success' => true, 'message' => '', 'data' => array()));
            return;
        }

        $result = PlacesService::autocomplete($query, self::country_code($country));

        echo json_encode(array(
            'success' => ($result['error'] === ''),
            'message' => $result['error'],
            'data'    => $result['items']
        ));
    }

    public function address_placeAction(){

        $response = array(
            'success' => false,
            'message' => 'That address could not be loaded'
        );

        $result = PlacesService::get_place(html_entity_decode((string) ($this->post['place_id'] ?? ''), ENT_QUOTES, 'UTF-8'));

        if ($result['error'] !== '') {
            $response['message'] = $result['error'];
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Address loaded';
        $response['data'] = $result['address'];
        echo json_encode($response);
    }

    /**
     * Amazon Location filters countries by ISO code. Users type a country name in
     * the form, so a name is mapped to its code when recognised; anything else is
     * ignored so international addresses are never blocked.
     */
    private static function country_code($country): string
    {
        $country = trim($country);

        if ($country === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z]{3}$/', $country)) {
            return strtoupper($country);
        }

        $found = Regions::find($country);

        if ($found !== null) {
            return $found['iso3'];
        }

        $map = array(
            'switzerland' => 'CHE',
            'united states' => 'USA',
            'usa' => 'USA',
            'united kingdom' => 'GBR',
            'uk' => 'GBR',
            'germany' => 'DEU',
            'france' => 'FRA',
            'austria' => 'AUT',
            'norway' => 'NOR',
            'sweden' => 'SWE',
            'denmark' => 'DNK',
            'netherlands' => 'NLD',
            'belgium' => 'BEL',
            'ireland' => 'IRL',
            'italy' => 'ITA',
            'spain' => 'ESP',
            'portugal' => 'PRT',
            'poland' => 'POL',
            'czechia' => 'CZE',
            'czech republic' => 'CZE',
            'canada' => 'CAN',
            'australia' => 'AUS',
            'new zealand' => 'NZL'
        );

        return (string) ($map[strtolower($country)] ?? '');
    }



    /**
     * The start and end dates an assessment is saved with. Ongoing means no dates;
     * a caller that sends no schedule and no dates (the assistant) is ongoing too.
     * Fixed dates need both, in order. Exits with the reason when they are not.
     */
    private function assessment_dates($schedule, $start_date, $end_date): array
    {
        $ongoing = ($schedule === 'Ongoing' || ($schedule === '' && $start_date === '' && $end_date === ''));

        if ($ongoing) {
            return array(
                'start_date' => null,
                'end_date' => null
            );
        }

        foreach (array('start_date' => $start_date, 'end_date' => $end_date) as $label => $value) {
            if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                echo json_encode(array(
                    'success' => false,
                    'message' => 'Enter a valid '.str_replace('_', ' ', $label)
                ));
                exit;
            }
        }

        if ($end_date < $start_date) {
            echo json_encode(array(
                'success' => false,
                'message' => 'The end date cannot fall before the start date'
            ));
            exit;
        }

        return array(
            'start_date' => $start_date,
            'end_date' => $end_date
        );
    }

    public function load_active_standardsAction(){
        echo json_encode($this->standards_model->active_standards(Session::get('company_id')));
    }

    public function create_assessmentAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $standard_id = (int) ($this->post['standard_id'] ?? 0);
        $assessment_name = $this->input('assessment_name');

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            exit;
        }

        /* Counted after ownership is proven, so the count can never be taken
           against a client belonging to another company. */
        $this->refuse_unless_plan_allows(
            'assessments_per_client',
            $this->assessments_model->count_assessments($client_id, Session::get('company_id')),
            'assessments per client'
        );

        if ($assessment_name === '') {
            $response['message'] = 'Assessment name is required';
            echo json_encode($response);
            exit;
        }

        if ($standard_id === 0) {
            $response['message'] = 'Choose a standard to assess against';
            echo json_encode($response);
            exit;
        }

        $dates = $this->assessment_dates($this->input('schedule'), $this->input('start_date'), $this->input('end_date'));

        $assessment_id = $this->assessments_model->create_assessment(
            $client_id,
            Session::get('company_id'),
            $standard_id,
            $assessment_name,
            $dates['start_date'],
            $dates['end_date'],
            Session::get('user_id')
        );

        if (empty($assessment_id)) {
            $response['message'] = 'That standard is not available, or has no controls to assess';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'Assessment created';
        $response['assessment_id'] = (int) $assessment_id;
        echo json_encode($response);
    }

    public function save_assessmentAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $assessment_name = $this->input('assessment_name');

        if (!$this->owns_assessment($assessment_id)) {
            $response['message'] = 'That assessment could not be found';
            echo json_encode($response);
            exit;
        }

        if ($assessment_name === '') {
            $response['message'] = 'Assessment name is required';
            echo json_encode($response);
            exit;
        }

        $schedule = $this->input('schedule');
        $dates = null;

        if ($schedule !== '') {
            $dates = $this->assessment_dates($schedule, $this->input('start_date'), $this->input('end_date'));
        }

        $this->assessments_model->update_assessment(
            $assessment_id,
            Session::get('company_id'),
            $assessment_name,
            Session::get('user_id')
        );

        if ($dates !== null) {
            $this->assessments_model->set_schedule(
                $assessment_id,
                Session::get('company_id'),
                $dates['start_date'],
                $dates['end_date'],
                Session::get('user_id')
            );
        }

        $response['success'] = true;
        $response['message'] = 'Assessment updated';
        echo json_encode($response);
    }

    public function delete_assessmentAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);

        if (!$this->owns_assessment($assessment_id)) {
            $response['message'] = 'That assessment could not be found';
            echo json_encode($response);
            exit;
        }

        $this->assessments_model->delete_assessment($assessment_id, Session::get('company_id'), Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Assessment deleted';
        echo json_encode($response);
    }

    public function load_itemsAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);

        if (!$this->owns_assessment($assessment_id)) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->assessments_model->load_items($assessment_id, Session::get('company_id')));
    }

    public function save_itemAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item_id = (int) ($this->post['item_id'] ?? 0);
        $item = $this->assessments_model->get_item($item_id, Session::get('company_id'));

        if (count($item) !== 1) {
            $response['message'] = 'That item could not be found';
            echo json_encode($response);
            exit;
        }

        $assessment_id = (int) $item[0]['assessment_id'];
        $kept = function (string $key, string $column) use ($item) {
            return array_key_exists($key, $this->post) ? $this->input($key) : trim((string) ($item[0][$column] ?? ''));
        };
        $item_result = $this->input('item_result');
        $applicability = $kept('applicability', 'applicability') === 'Excluded' ? 'Excluded' : 'Applicable';
        $applicability_justification = $kept('applicability_justification', 'applicability_justification');
        $allowed = array(
            'Not Assessed',
            'Implemented',
            'Partially Implemented',
            'Not Implemented',
            'Not Applicable'
        );
        $objective_allowed = array(
            'Not Assessed',
            'Implemented',
            'Partially Implemented',
            'Not Implemented',
            'Not Applicable'
        );

        if ($item[0]['control_kind'] === 'objective') {
            $this->save_objective_item($item[0], $item_result, $objective_allowed);
        }

        if (!in_array($item_result, $allowed, true)) {
            $response['message'] = 'Choose a valid result';
            echo json_encode($response);
            exit;
        }

        if ($applicability === 'Excluded' && $applicability_justification === '') {
            $response['message'] = 'Give a justification for excluding this control';
            echo json_encode($response);
            exit;
        }

        $objectives = array();
        $posted_objectives = is_array($this->post['objectives'] ?? null) ? $this->post['objectives'] : array();

        foreach ($this->assessments_model->control_objectives($assessment_id, $item[0]['control_identifier']) as $objective) {
            $objectives[(int) $objective['id']] = $objective['item_result'];
        }

        foreach ($posted_objectives as $posted) {
            $objective_id = (int) ($posted['id'] ?? 0);
            $objective_result = trim((string) ($posted['result'] ?? ''));

            if (!isset($objectives[$objective_id]) || !in_array($objective_result, $objective_allowed, true)) {
                $response['message'] = 'An objective result is not valid';
                echo json_encode($response);
                exit;
            }

            $objectives[$objective_id] = $objective_result;
        }

        $framework_key = (string) $this->assessments_model->get_assessment($assessment_id, Session::get('company_id'))[0]['framework_key'];

        if (count($objectives) > 0) {
            $item_result = AssessmentsModel::result_from_objectives(array_values($objectives));
        }

        if ($applicability === 'Excluded') {
            $item_result = 'Not Applicable';
        }

        $this->assessments_model->begin();

        try {
            $this->assessments_model->save_control(
                $item_id,
                Session::get('company_id'),
                $item_result,
                array_key_exists('partial_credit', $this->post)
                    ? (($this->post['partial_credit'] === '1' && $item[0]['partial_weight'] !== null) ? 1 : 0)
                    : (int) $item[0]['partial_credit'],
                $applicability,
                $applicability === 'Excluded' ? $applicability_justification : '',
                Session::get('user_id')
            );

            foreach ($objectives as $objective_id => $objective_result) {
                $this->assessments_model->set_objective_result($objective_id, $assessment_id, $objective_result, Session::get('user_id'));
            }

            $this->assessments_model->commit();
        } catch (Throwable $e) {
            $this->assessments_model->roll_back();
            throw $e;
        }

        $assessment = $this->assessments_model->get_assessment($assessment_id, Session::get('company_id'));

        $response['assessment_status'] = $this->assessments_model->sync_assessment_status(
            $assessment_id,
            Session::get('company_id'),
            Session::get('user_id')
        );

        $response['success'] = true;
        $response['item_result'] = $item_result;
        $response['message'] = 'Control saved';
        echo json_encode($response);
    }

    /** Saves one objective's result on its own and re-works out its control's result, then responds. */
    private function save_objective_item(array $objective, string $item_result, array $allowed): void
    {
        $response = array(
            'success' => false,
            'message' => 'Choose Met, Partially Met, Not Met or Not Applicable for an objective'
        );

        if (!in_array($item_result, $allowed, true)) {
            echo json_encode($response);
            exit;
        }

        $assessment_id = (int) $objective['assessment_id'];
        $this->assessments_model->set_objective_result((int) $objective['id'], $assessment_id, $item_result, Session::get('user_id'));
        $control = null;

        foreach ($this->assessments_model->load_controls($assessment_id, Session::get('company_id')) as $row) {
            if ($row['control_identifier'] === $objective['parent_identifier']) {
                $control = $row;
            }
        }

        if ($control !== null && $control['applicability'] !== 'Excluded') {
            $results = array_column($this->assessments_model->control_objectives($assessment_id, $control['control_identifier']), 'item_result');
            $this->assessments_model->set_control_result((int) $control['id'], $assessment_id, AssessmentsModel::result_from_objectives($results), Session::get('user_id'));
        }

        $assessment = $this->assessments_model->get_assessment($assessment_id, Session::get('company_id'));
        $response['assessment_status'] = $this->assessments_model->sync_assessment_status($assessment_id, Session::get('company_id'), Session::get('user_id'));
        $response['success'] = true;
        $response['message'] = 'Objective saved';
        echo json_encode($response);
        exit;
    }

    public function load_compare_optionsAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);

        if (!$this->owns_assessment($assessment_id)) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->assessments_model->compare_options($assessment_id, Session::get('company_id')));
    }

    public function load_compare_resultsAction(){

        $response = array(
            'assessment_name' => '',
            'results' => array()
        );

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);

        if (!$this->owns_assessment($assessment_id)) {
            echo json_encode($response);
            exit;
        }

        $assessment = $this->assessments_model->get_assessment($assessment_id, Session::get('company_id'))[0];
        $compare_id = (int) $assessment['compare_assessment_id'];
        $options = array_column($this->assessments_model->compare_options($assessment_id, Session::get('company_id')), 'assessment_name', 'id');

        if ($compare_id === 0 || !array_key_exists($compare_id, $options)) {
            echo json_encode($response);
            exit;
        }

        $response['assessment_name'] = $options[$compare_id];

        foreach ($this->assessments_model->control_results($compare_id, Session::get('company_id')) as $row) {
            $response['results'][$row['control_identifier']] = $row['item_result'];
        }

        echo json_encode((object) $response);
    }

    public function save_assessment_detailsAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);

        if (!$this->owns_assessment($assessment_id)) {
            $response['message'] = 'That assessment could not be found';
            echo json_encode($response);
            exit;
        }

        $compare_assessment_id = (int) ($this->post['compare_assessment_id'] ?? 0);

        if ($compare_assessment_id > 0) {
            $options = array_map('intval', array_column($this->assessments_model->compare_options($assessment_id, Session::get('company_id')), 'id'));

            if (!in_array($compare_assessment_id, $options, true)) {
                $response['message'] = 'That assessment cannot be compared against';
                echo json_encode($response);
                exit;
            }
        }

        $ssi_reviewed = ($this->post['ssi_reviewed'] ?? '') === '1' ? 1 : 0;

        $this->assessments_model->save_details(
            $assessment_id,
            Session::get('company_id'),
            $compare_assessment_id,
            $ssi_reviewed,
            $ssi_reviewed === 1 ? $this->input('ssi_note') : '',
            Session::get('user_id')
        );

        $response['success'] = true;
        $response['message'] = 'Assessment details saved';
        echo json_encode($response);
    }

    public function save_client_accessAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);

        if (Session::get('user_type') !== 'staff' || !$this->owns_assessment($assessment_id)) {
            $response['message'] = 'That assessment could not be found';
            echo json_encode($response);
            exit;
        }

        $dashboard = (string) ($this->post['dashboard'] ?? '');
        $controls = (string) ($this->post['controls'] ?? '');
        $vault = (string) ($this->post['vault'] ?? '');
        $poam = (string) ($this->post['poam'] ?? '');

        if (!in_array($dashboard, array('none', 'view'), true)
            || !in_array($controls, array('none', 'view', 'edit'), true)
            || !in_array($vault, array('none', 'view', 'edit'), true)
            || !in_array($poam, array('none', 'view', 'edit'), true)) {
            $response['message'] = 'Choose an access level for every area';
            echo json_encode($response);
            exit;
        }

        $this->assessments_model->save_client_access(
            $assessment_id,
            Session::get('company_id'),
            $dashboard === 'view' ? 1 : 0,
            $controls === 'none' ? 0 : 1,
            $vault === 'none' ? 0 : 1,
            $poam === 'none' ? 0 : 1,
            $controls === 'edit' ? 1 : 0,
            $vault === 'edit' ? 1 : 0,
            $poam === 'edit' ? 1 : 0,
            Session::get('user_id')
        );

        $response['success'] = true;
        $response['message'] = 'Client access saved';
        echo json_encode($response);
    }

    public function load_item_evidenceAction(){

        $item_id = (int) ($this->post['item_id'] ?? 0);
        $item = $this->assessments_model->get_item($item_id, Session::get('company_id'));

        if (count($item) !== 1) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->evidence_model->load_item_evidence($item_id, Session::get('company_id')));
    }

    public function link_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item_id = (int) ($this->post['item_id'] ?? 0);
        $evidence_id = (int) ($this->post['evidence_id'] ?? 0);

        $link_id = $this->evidence_model->link_evidence(
            $evidence_id,
            $item_id,
            Session::get('company_id'),
            Session::get('user_id')
        );

        if (empty($link_id)) {
            $response['message'] = 'That evidence could not be attached to this control';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'Evidence attached';
        echo json_encode($response);
    }

    public function unlink_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item_id = (int) ($this->post['item_id'] ?? 0);
        $evidence_id = (int) ($this->post['evidence_id'] ?? 0);

        $rows = $this->evidence_model->unlink_evidence($evidence_id, $item_id, Session::get('company_id'));

        if ($rows === 0) {
            $response['message'] = 'That attachment could not be found';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'Evidence detached';
        echo json_encode($response);
    }

    public function load_framework_libraryAction() {
        echo json_encode($this->standards_model->framework_library(Session::get('company_id')));
    }

    public function load_controlsAction() {

        $standard_id = (int) ($this->post['standard_id'] ?? 0);

        if (!$this->can_read_standard($standard_id)) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->standards_model->load_controls($standard_id, Session::get('company_id')));
    }

    public function load_foldersAction(){

        $client_id = (int) ($this->post['client_id'] ?? 0);

        if (!$this->owns_client($client_id)) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->evidence_model->load_folders($client_id, Session::get('company_id')));
    }

    public function save_folderAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $folder_id = (int) ($this->post['folder_id'] ?? 0);
        $client_id = (int) ($this->post['client_id'] ?? 0);
        $parent_id = (int) ($this->post['parent_id'] ?? 0);
        $folder_name = $this->input('folder_name');
        $company_id = Session::get('company_id');

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            exit;
        }

        if ($folder_name === '') {
            $response['message'] = 'Folder name is required';
            echo json_encode($response);
            exit;
        }

        if ($parent_id > 0) {

            $parent = $this->evidence_model->get_folder($parent_id, $company_id);

            if (count($parent) !== 1 || (int) $parent[0]['client_id'] !== $client_id) {
                $response['message'] = 'That parent folder could not be found';
                echo json_encode($response);
                exit;
            }
        }

        if ($folder_id > 0) {

            $folder = $this->evidence_model->get_folder($folder_id, $company_id);

            if (count($folder) !== 1 || (int) $folder[0]['client_id'] !== $client_id) {
                $response['message'] = 'That folder could not be found';
                echo json_encode($response);
                exit;
            }

            if (in_array($parent_id, $this->evidence_model->folder_subtree($folder_id, $company_id), true)) {
                $response['message'] = 'A folder cannot be moved inside itself';
                echo json_encode($response);
                exit;
            }
        }

        if (count($this->evidence_model->check_folder_name($client_id, $parent_id, $folder_name, $folder_id)) > 0) {
            $response['message'] = 'A folder with that name is already here';
            echo json_encode($response);
            exit;
        }

        if ($folder_id > 0) {

            $this->evidence_model->update_folder($folder_id, $company_id, $client_id, $parent_id, $folder_name, Session::get('user_id'));

            $response['success'] = true;
            $response['message'] = 'Folder updated';
            $response['folder_id'] = $folder_id;
            echo json_encode($response);
            exit;
        }

        $response['folder_id'] = (int) $this->evidence_model->add_folder($company_id, $client_id, $parent_id, $folder_name, Session::get('user_id'));
        $response['success'] = true;
        $response['message'] = 'Folder created';
        echo json_encode($response);
    }

    public function delete_folderAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $folder_id = (int) ($this->post['folder_id'] ?? 0);
        $company_id = Session::get('company_id');

        if (count($this->evidence_model->get_folder($folder_id, $company_id)) !== 1) {
            $response['message'] = 'That folder could not be found';
            echo json_encode($response);
            exit;
        }

        $removed = $this->evidence_model->delete_folder($folder_id, $company_id, Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Folder deleted'
            .($removed > 1 ? ' with '.($removed - 1).' '.($removed - 1 === 1 ? 'subfolder' : 'subfolders') : '')
            .'. Any files inside moved up a level.';
        echo json_encode($response);
    }

    public function move_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $evidence_id = (int) ($this->post['evidence_id'] ?? 0);
        $folder_id = (int) ($this->post['folder_id'] ?? 0);
        $company_id = Session::get('company_id');

        $evidence = $this->evidence_model->get_evidence($evidence_id, $company_id);

        if (count($evidence) !== 1) {
            $response['message'] = 'That evidence could not be found';
            echo json_encode($response);
            exit;
        }

        if ($folder_id > 0) {

            $folder = $this->evidence_model->get_folder($folder_id, $company_id);

            if (count($folder) !== 1 || (int) $folder[0]['client_id'] !== (int) $evidence[0]['client_id']) {
                $response['message'] = 'That folder could not be found';
                echo json_encode($response);
                exit;
            }
        }

        $this->evidence_model->move_evidence($evidence_id, $company_id, $folder_id, Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Evidence moved';
        echo json_encode($response);
    }

    public function load_evidenceAction(){

        $client_id = (int) ($this->post['client_id'] ?? 0);

        if (!$this->owns_client($client_id)) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->evidence_model->load_evidence($client_id, Session::get('company_id')));
    }

    public function search_evidenceAction(){

        $client_id = (int) ($this->post['client_id'] ?? 0);

        if (!$this->owns_client($client_id)) {
            echo json_encode(array('total' => 0, 'rows' => array()));
            exit;
        }

        $folder_id = (isset($this->post['folder_id']) && $this->post['folder_id'] !== '' ? (int) $this->post['folder_id'] : null);
        $term = $this->input('search');
        $limit = (int) ($this->post['limit'] ?? 50);
        $offset = (int) ($this->post['offset'] ?? 0);
        $sort = $this->input('sort');
        $dir = $this->input('dir');

        // The total only changes when the search term does, so it is counted on
        // the first page and carried by the client for the rest. Re-counting on
        // every scroll page doubled the work for a number that never moved.
        $response = array(
            'rows' => $this->evidence_model->search_evidence($client_id, Session::get('company_id'), $term, $limit, $offset, $sort, $dir, $folder_id)
        );

        if ($offset === 0) {
            $response['total'] = $this->evidence_model->count_evidence($client_id, Session::get('company_id'), $term, $folder_id);
        }

        echo json_encode($response);
    }

    public function upload_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $folder_id = (int) ($this->post['folder_id'] ?? 0);
        $evidence_title = $this->input('evidence_title');
        $description = $this->input('description');

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            exit;
        }

        if ($evidence_title === '') {
            $response['message'] = 'Evidence title is required';
            echo json_encode($response);
            exit;
        }

        if ($folder_id > 0) {

            $folder = $this->evidence_model->get_folder($folder_id, Session::get('company_id'));

            if (count($folder) !== 1 || (int) $folder[0]['client_id'] !== $client_id) {
                $response['message'] = 'That folder could not be found';
                echo json_encode($response);
                exit;
            }
        }

        if (!isset($_FILES['evidence_file']) || $_FILES['evidence_file']['error'] !== UPLOAD_ERR_OK) {
            $response['message'] = 'Choose a file to upload';
            echo json_encode($response);
            exit;
        }

        $tmp_name = $_FILES['evidence_file']['tmp_name'];

        if (!is_uploaded_file($tmp_name)) {
            $response['message'] = 'That upload could not be read';
            echo json_encode($response);
            exit;
        }

        $this->store_evidence_file(
            $client_id,
            $folder_id,
            $evidence_title,
            $description,
            $tmp_name,
            basename((string) $_FILES['evidence_file']['name']),
            (int) $_FILES['evidence_file']['size']
        );
    }

    /**
     * The checks and storage every new evidence file goes through, whether it
     * was uploaded on the vault screen or filed from the assistant. Echoes the
     * response and exits like the actions it serves.
     */
    private function store_evidence_file($client_id, $folder_id, $evidence_title, $description, $tmp_name, $original_name, $file_size){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $max_bytes = 26214400;
        $allowed_extensions = array(
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'rtf', 'odt', 'ods',
            'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'heic',
            'zip', 'gz', 'tgz', '7z', 'json', 'xml', 'log', 'msg', 'eml'
        );

        if ($file_size > $max_bytes) {
            $response['message'] = 'The file must be 25MB or smaller';
            echo json_encode($response);
            exit;
        }

        $extension = strtolower((string) pathinfo($original_name, PATHINFO_EXTENSION));

        if ($extension === '' || !in_array($extension, $allowed_extensions, true)) {
            $response['message'] = 'That file type is not accepted as evidence';
            echo json_encode($response);
            exit;
        }

        if (!S3Service::configured()) {
            $response['message'] = 'File storage is not configured';
            echo json_encode($response);
            exit;
        }

        $content_type = 'application/octet-stream';

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detected = finfo_file($finfo, $tmp_name);
            finfo_close($finfo);
            if (is_string($detected) && $detected !== '') {
                $content_type = $detected;
            }
        }

        // Private, and keyed by company then client so a stray key can never be
        // read across orgs even if the bucket policy is loosened later.
        $key = 'evidence/'.Session::get('company_id').'/'.$client_id.'/'
            .bin2hex(random_bytes(12)).'.'.$extension;

        if (!S3Service::put_private($key, $tmp_name, $content_type)) {
            $response['message'] = 'That file could not be stored';
            echo json_encode($response);
            exit;
        }

        $evidence_id = $this->evidence_model->add_evidence(
            Session::get('company_id'),
            $client_id,
            $folder_id,
            $evidence_title,
            $description,
            $key,
            $original_name,
            $file_size,
            $content_type,
            Session::get('user_id')
        );

        $response['success'] = true;
        $response['message'] = 'Evidence uploaded';
        $response['evidence_id'] = (int) $evidence_id;
        echo json_encode($response);
    }

    public function save_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $evidence_id = (int) ($this->post['evidence_id'] ?? 0);
        $evidence_title = $this->input('evidence_title');
        $description = $this->input('description');

        $evidence = $this->evidence_model->get_evidence($evidence_id, Session::get('company_id'));

        if (count($evidence) !== 1) {
            $response['message'] = 'That evidence could not be found';
            echo json_encode($response);
            exit;
        }

        if ($evidence_title === '') {
            $response['message'] = 'Evidence title is required';
            echo json_encode($response);
            exit;
        }

        $this->evidence_model->update_evidence(
            $evidence_id,
            Session::get('company_id'),
            $evidence_title,
            $description,
            Session::get('user_id')
        );

        $response['success'] = true;
        $response['message'] = 'Evidence updated';
        echo json_encode($response);
    }

    /**
     * Marks a vault file as internal. Every portal query filters on this, so it is
     * the switch that keeps working papers out of the client's view.
     */
    public function save_evidence_privateAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $evidence_id = (int) ($this->post['evidence_id'] ?? 0);
        $evidence = $this->evidence_model->get_evidence($evidence_id, Session::get('company_id'));

        if (count($evidence) !== 1) {
            $response['message'] = 'That evidence could not be found';
            echo json_encode($response);
            exit;
        }

        $evidence_private = ((int) ($this->post['evidence_private'] ?? 0) === 1 ? 1 : 0);

        $this->evidence_model->set_evidence_private($evidence_id, Session::get('company_id'), $evidence_private, Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = ($evidence_private === 1 ? 'Marked private' : 'Shared with the client');
        echo json_encode($response);
    }

    public function delete_evidenceAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $evidence_id = (int) ($this->post['evidence_id'] ?? 0);
        $evidence = $this->evidence_model->get_evidence($evidence_id, Session::get('company_id'));

        if (count($evidence) !== 1) {
            $response['message'] = 'That evidence could not be found';
            echo json_encode($response);
            exit;
        }

        $links = $this->evidence_model->load_evidence_links($evidence_id, Session::get('company_id'));

        $this->evidence_model->delete_evidence($evidence_id, Session::get('company_id'), Session::get('user_id'));

        if ($evidence[0]['file_key'] !== '') {
            S3Service::delete_key($evidence[0]['file_key']);
        }

        $response['success'] = true;
        $response['message'] = 'Evidence deleted'
            .(count($links) > 0 ? ', '.count($links).' '.(count($links) === 1 ? 'attachment' : 'attachments').' removed' : '');
        $response['unlinked'] = count($links);
        echo json_encode($response);
    }

    public function load_evidence_linksAction(){

        $evidence_id = (int) ($this->post['evidence_id'] ?? 0);
        $evidence = $this->evidence_model->get_evidence($evidence_id, Session::get('company_id'));

        if (count($evidence) !== 1) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->evidence_model->load_evidence_links($evidence_id, Session::get('company_id')));
    }

    public function evidence_urlAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $evidence_id = (int) ($this->post['evidence_id'] ?? 0);
        $evidence = $this->evidence_model->get_evidence($evidence_id, Session::get('company_id'));

        if (count($evidence) !== 1) {
            $response['message'] = 'That evidence could not be found';
            echo json_encode($response);
            exit;
        }

        // Short-lived signed URL: the object itself stays private, so a link that
        // leaks stops working within minutes.
        $url = S3Service::presigned_get_url($evidence[0]['file_key'], 300, html_entity_decode((string) $evidence[0]['file_name'], ENT_QUOTES, 'UTF-8'));

        if ($url === '') {
            $response['message'] = 'That file could not be opened';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'ok';
        $response['url'] = $url;
        echo json_encode($response);
    }

    private function input(string $key): string
    {
        if (!isset($this->post[$key])) {
            return '';
        }

        return trim(html_entity_decode((string) $this->post[$key], ENT_QUOTES, 'UTF-8'));
    }

    private function owns_assessment($assessment_id): bool
    {
        if (empty($assessment_id)) {
            return false;
        }

        $assessment = $this->assessments_model->get_assessment($assessment_id, Session::get('company_id'));

        return is_array($assessment) && count($assessment) === 1;
    }

    /** Standards are read-only: an organisation can read the shared library and its own, and change neither. */
    private function can_read_standard($standard_id): bool
    {
        if (empty($standard_id)) {
            return false;
        }

        $standard = $this->standards_model->get_standard($standard_id, Session::get('company_id'));

        return is_array($standard) && count($standard) === 1;
    }

    /**
     * Pull the connected account's current state into the company row. Called
     * after onboarding returns and whenever the panel is refreshed, so the local
     * mirror is never the only thing that decides whether sending is allowed.
     */
    private function sync_connect_state($company_id, $stripe_connect_account_id): array
    {
        $account = StripeService::retrieve_account($stripe_connect_account_id);

        if (empty($account)) {
            return array();
        }

        $this->companies_model->set_connect_state(
            $company_id,
            StripeService::connect_status($account),
            empty($account['charges_enabled']) ? 0 : 1,
            empty($account['details_submitted']) ? 0 : 1,
            empty($account['payouts_enabled']) ? 0 : 1,
            StripeService::requirements_summary($account),
            $account['default_currency'] ?? 'usd'
        );

        return $account;
    }

    /**
     * Begin or resume Stripe onboarding. The account is created on first use and
     * reused thereafter; the link is minted fresh every time because Stripe's
     * onboarding links are single use and expire within minutes.
     */
    /** The company's own row, for the platform-side subscription actions. */
    private function platform_customer_id(): string
    {
        $company = $this->companies_model->get_company(Session::get('company_id'));

        if (!is_array($company) || count($company) !== 1) {
            return '';
        }

        return (string) ($company[0]['platform_customer_id'] ?? '');
    }

    /**
     * A price the browser sends is honoured only when it is one this platform
     * actually sells. Without this an admin could subscribe to any archived or
     * internal price in the Stripe account; company_plan_name() would then fail
     * to recognise it and the plan gates would read the account as unlimited.
     * The catalogue is fetched live, so a Stripe outage fails the write rather
     * than accepting an unverifiable price.
     */
    private function is_platform_price(string $price_id): bool
    {
        if ($price_id === '') {
            return false;
        }

        foreach (StripeService::platform_plans() as $plan) {
            if (($plan['price_id'] ?? '') === $price_id) {
                return true;
            }
        }

        return false;
    }

    /**
     * Start a subscription to this platform. The subscription comes back
     * incomplete with a client secret; the browser confirms the card against it
     * with Stripe Elements, so no card detail ever reaches this server.
     */
    public function subscription_startAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (!StripeService::configured()) {
            $response['message'] = 'Payments are not configured on this installation';
            echo json_encode($response);
            return;
        }

        $customer_id = $this->platform_customer_id();
        $price_id    = trim((string) ($this->post['price_id'] ?? ''));
        $promo_code  = strtoupper(preg_replace('/\s+/', '', $this->input('promo_code')));
        $promotion   = array();

        if ($customer_id === '' || !$this->is_platform_price($price_id)) {
            $response['message'] = 'That plan could not be found';
            echo json_encode($response);
            return;
        }

        if ($promo_code !== '') {

            $promotion = StripeService::find_promotion_code($promo_code);

            if (empty($promotion['id'])) {
                $response['message'] = 'That promo code is not valid';
                echo json_encode($response);
                return;
            }
        }

        /**
         * A subscription that exists already must never be duplicated. Two clicks
         * two seconds apart used to raise two subscriptions, each with its own
         * unpaid invoice, because nothing here looked before creating.
         */
        $live = StripeService::platform_subscription($customer_id);

        if (!empty($live['id'])) {
            $response['message'] = 'This company already has a subscription. Change the plan instead.';
            echo json_encode($response);
            return;
        }

        /* One that was started but never paid for is resumed rather than replaced,
           so the person carries on with the payment they already began. */
        $pending = StripeService::incomplete_platform_subscription($customer_id);

        if (!empty($pending['id'])) {

            if (empty($promotion['id']) && ($pending['items']['data'][0]['price']['id'] ?? '') === $price_id) {

                $response['success'] = true;
                $response['message'] = 'Subscription started';
                $response['client_secret'] = $pending['latest_invoice']['confirmation_secret']['client_secret'] ?? '';
                echo json_encode($response);
                return;
            }

            /* A different plan was chosen, so the abandoned one is cleared rather
               than left to expire alongside the new one. */
            StripeService::cancel_platform_subscription($pending['id'], false);
        }

        $subscription = StripeService::create_platform_subscription($customer_id, $price_id, Session::get('company_id'), $promotion['id'] ?? '');

        if (empty($subscription['id'])) {
            $response['message'] = 'The subscription could not be started: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        Plans::forget();

        $response['message'] = 'Subscription started';
        $response['client_secret'] = $this->payment_secret_if_due($subscription);
        echo json_encode($response);
    }

    /** Checks a promo code typed on the Subscription page and says what it gives. */
    public function subscription_promoAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'That promo code is not valid'
        );

        $promo_code = strtoupper(preg_replace('/\s+/', '', $this->input('promo_code')));

        if ($promo_code === '') {
            $response['message'] = 'Enter a promo code';
            echo json_encode($response);
            return;
        }

        $promotion = StripeService::find_promotion_code($promo_code);

        if (empty($promotion['id'])) {
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = $promotion['code'].': '.$promotion['label'];
        echo json_encode($response);
    }

    /**
     * The client secret is handed to the browser only when a payment genuinely
     * needs confirming.
     *
     * A plan change with prorations raises no new invoice - the proration is
     * carried to the next one - so latest_invoice is the previous, already-paid
     * invoice. Returning its secret makes the browser confirm a PaymentIntent
     * that has already succeeded, which Stripe refuses with
     * payment_intent_unexpected_state and the person reads as a failed payment
     * on a plan change that in fact went through.
     */
    private function payment_secret_if_due(array $subscription): string
    {
        $invoice = $subscription['latest_invoice'] ?? array();

        if (($invoice['status'] ?? '') === 'paid' || (int) ($invoice['amount_due'] ?? 0) <= 0) {
            return '';
        }

        /* A plan change whose charge did not go through leaves the subscription
           active with a pending_update, and the change only lands once this
           invoice is paid. */
        $awaiting_payment = in_array($subscription['status'] ?? '', array('incomplete', 'past_due', 'unpaid'), true)
            || !empty($subscription['pending_update']);

        if (!$awaiting_payment) {
            return '';
        }

        return (string) ($invoice['confirmation_secret']['client_secret'] ?? '');
    }

    /**
     * What a plan change costs, before it happens.
     *
     * The proration date is fixed here and returned, so the change can be applied
     * at the same instant it was quoted at. Without that the person agrees to one
     * figure and is billed another, because proration is measured from whenever
     * the request happens to arrive.
     */
    public function subscription_previewAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $customer_id = $this->platform_customer_id();
        $price_id    = trim((string) ($this->post['price_id'] ?? ''));

        if ($customer_id === '' || !$this->is_platform_price($price_id)) {
            $response['message'] = 'That plan could not be found';
            echo json_encode($response);
            return;
        }

        $current = StripeService::platform_subscription($customer_id);

        if (empty($current['id']) || empty($current['items']['data'][0]['id'])) {
            $response['message'] = 'There is no subscription to change';
            echo json_encode($response);
            return;
        }

        if (($current['items']['data'][0]['price']['id'] ?? '') === $price_id) {
            $response['message'] = 'This company is already on that plan';
            echo json_encode($response);
            return;
        }

        /**
         * Direction decides everything, because this platform issues no credit.
         * Moving up is charged for the rest of the period straight away; moving
         * down waits for the period already paid for to end.
         */
        $new_price = StripeService::retrieve_price($price_id);
        $now_price = (int) ($current['items']['data'][0]['price']['unit_amount'] ?? 0);

        if (empty($new_price['id'])) {
            $response['message'] = 'That plan could not be priced: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        if ((int) $new_price['unit_amount'] < $now_price) {

            $ends = (int) ($current['items']['data'][0]['current_period_end'] ?? 0);

            $response['success']      = true;
            $response['message']      = 'Priced';
            $response['is_downgrade'] = true;
            $response['starts_on']    = $ends > 0 ? date('n/j/Y', $ends) : '';
            echo json_encode($response);
            return;
        }

        $proration_date = time();

        $preview = StripeService::preview_plan_change(
            $customer_id,
            $current['id'],
            $current['items']['data'][0]['id'],
            $price_id,
            $proration_date
        );

        if (empty($preview['currency'])) {
            $response['message'] = 'The change could not be priced: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $due = (int) ($preview['amount_due'] ?? 0);

        $response['success']        = true;
        $response['message']        = 'Priced';
        $response['is_downgrade']   = false;
        $response['proration_date'] = $proration_date;
        $response['amount_due']     = $due;
        $response['due_display']    = Money::format($due, $preview['currency']);
        echo json_encode($response);
    }

    /**
     * Bring a scheduled plan change forward to now.
     *
     * The remainder of the period already paid for is forfeited rather than
     * refunded or credited, which is what the person agreed to when choosing it.
     */
    public function subscription_switch_nowAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $current = StripeService::platform_subscription($this->platform_customer_id());

        if (empty($current['id'])) {
            $response['message'] = 'There is no subscription to change';
            echo json_encode($response);
            return;
        }

        $scheduled = StripeService::scheduled_plan($current);

        if (empty($scheduled['price_id'])) {
            $response['message'] = 'There is no scheduled change to bring forward';
            echo json_encode($response);
            return;
        }

        $applied = StripeService::apply_scheduled_plan_now($current['id'], $scheduled['schedule_id'], $scheduled['price_id']);

        if (empty($applied['id'])) {
            $response['message'] = 'The plan could not be switched: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        Plans::forget();

        $response['success'] = true;
        $response['message'] = 'Plan switched';
        echo json_encode($response);
    }

    /** Move to a different plan. */
    public function subscription_changeAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $customer_id = $this->platform_customer_id();
        $price_id    = trim((string) ($this->post['price_id'] ?? ''));

        if ($customer_id === '' || !$this->is_platform_price($price_id)) {
            $response['message'] = 'That plan could not be found';
            echo json_encode($response);
            return;
        }

        $current = StripeService::platform_subscription($customer_id);

        if (empty($current['id']) || empty($current['items']['data'][0]['id'])) {
            $response['message'] = 'There is no subscription to change';
            echo json_encode($response);
            return;
        }

        /* Down is scheduled, up is charged - the same rule the preview quoted. */
        $new_price = StripeService::retrieve_price($price_id);
        $now_price = (int) ($current['items']['data'][0]['price']['unit_amount'] ?? 0);

        if (empty($new_price['id'])) {
            $response['message'] = 'That plan could not be priced: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        if ((int) $new_price['unit_amount'] < $now_price) {

            $scheduled = StripeService::schedule_plan_downgrade($current['id'], $price_id);

            if (empty($scheduled['id'])) {
                $response['message'] = 'The plan change could not be scheduled: '.StripeService::last_error();
                echo json_encode($response);
                return;
            }

            $ends = (int) ($current['items']['data'][0]['current_period_end'] ?? 0);

            Plans::forget();

            $response['success'] = true;
            $response['message'] = $ends > 0
                ? 'Plan changes on '.date('n/j/Y', $ends)
                : 'Plan changes at the end of this period';
            $response['client_secret'] = '';
            echo json_encode($response);
            return;
        }

        /* The preview fixes a proration_date so the change is applied at the
           instant it was priced. It is honoured only when it is genuinely
           recent: a value pushed toward the period end would make Stripe prorate
           the upgrade to almost nothing, so anything outside a short window is
           discarded and the change is re-prorated honestly at now. */
        $proration_date = (int) ($this->post['proration_date'] ?? 0);

        if (abs(time() - $proration_date) > 120) {
            $proration_date = time();
        }

        $changed = StripeService::change_platform_subscription(
            $current['id'],
            $current['items']['data'][0]['id'],
            $price_id,
            $proration_date
        );

        if (empty($changed['id'])) {
            $response['message'] = 'The plan could not be changed: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        Plans::forget();

        $response['success'] = true;
        $response['message'] = (empty($changed['pending_update']) ? 'Plan changed' : 'Complete the payment to change your plan');
        $response['client_secret'] = $this->payment_secret_if_due($changed);
        echo json_encode($response);
    }

    /** Start adding a card. The browser confirms the setup intent with Elements. */
    public function payment_method_addAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $customer_id = $this->platform_customer_id();

        if ($customer_id === '') {
            $response['message'] = 'This company has no billing record yet';
            echo json_encode($response);
            return;
        }

        $intent = StripeService::create_setup_intent($customer_id);

        if (empty($intent['client_secret'])) {
            $response['message'] = 'The card setup could not be started: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Ready';
        $response['client_secret'] = $intent['client_secret'];
        echo json_encode($response);
    }

    /** Choose which card future invoices are charged against. */
    public function payment_method_defaultAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $customer_id = $this->platform_customer_id();
        $method_id   = trim((string) ($this->post['payment_method_id'] ?? ''));

        if ($customer_id === '' || strpos($method_id, 'pm_') !== 0) {
            $response['message'] = 'That card could not be found';
            echo json_encode($response);
            return;
        }

        /* Checked against this customer's own cards before use: a payment method
           id is guessable enough that it must never be taken on trust from POST. */
        if (!$this->owns_payment_method($customer_id, $method_id)) {
            $response['message'] = 'That card could not be found';
            echo json_encode($response);
            return;
        }

        $updated = StripeService::set_default_payment_method($customer_id, $method_id);

        if (empty($updated['id'])) {
            $response['message'] = 'The default card could not be set: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Default card updated';
        echo json_encode($response);
    }

    /** Remove a card from the company's billing record. */
    public function payment_method_removeAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $customer_id = $this->platform_customer_id();
        $method_id   = trim((string) ($this->post['payment_method_id'] ?? ''));

        if ($customer_id === '' || strpos($method_id, 'pm_') !== 0 || !$this->owns_payment_method($customer_id, $method_id)) {
            $response['message'] = 'That card could not be found';
            echo json_encode($response);
            return;
        }

        $detached = StripeService::detach_payment_method($method_id);

        if (empty($detached['id'])) {
            $response['message'] = 'The card could not be removed: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Card removed';
        echo json_encode($response);
    }

    /** Whether a payment method really belongs to this company's customer. */
    private function owns_payment_method(string $customer_id, string $method_id): bool
    {
        foreach (StripeService::platform_payment_methods($customer_id) as $method) {
            if ($method['id'] === $method_id) {
                return true;
            }
        }

        return false;
    }

    /** Stop at the end of the period already paid for. */
    public function subscription_cancelAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $current = StripeService::platform_subscription($this->platform_customer_id());

        if (empty($current['id'])) {
            $response['message'] = 'There is no subscription to cancel';
            echo json_encode($response);
            return;
        }

        /* Ending now forfeits the rest of the period, which is not refunded or
           credited - the person is told that before choosing it. */
        $now = !empty($this->post['immediate']);

        $cancelled = StripeService::cancel_platform_subscription($current['id'], !$now);

        if (empty($cancelled['id'])) {
            $response['message'] = 'The subscription could not be cancelled: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        Plans::forget();

        $response['success'] = true;
        $response['message'] = $now
            ? 'The subscription has ended'
            : 'The subscription will end at the close of this period';
        echo json_encode($response);
    }

    /** Undo a pending cancellation. */
    public function subscription_resumeAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $current = StripeService::platform_subscription($this->platform_customer_id());

        if (empty($current['id'])) {
            $response['message'] = 'There is no subscription to resume';
            echo json_encode($response);
            return;
        }

        $resumed = StripeService::resume_platform_subscription($current['id']);

        if (empty($resumed['id'])) {
            $response['message'] = 'The subscription could not be resumed: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        Plans::forget();

        $response['success'] = true;
        $response['message'] = 'The subscription will continue';
        echo json_encode($response);
    }

    /**
     * Email the invoice to whoever the client's billing contact is, with a link to
     * the hosted payment page. Read back from the row after mirroring so the
     * number and amounts are the ones actually stored, not the ones we hoped for.
     *
     * A failure here is reported but never rolls the invoice back: it is already
     * finalised and payable, and un-sending it is not possible. Better a raised
     * invoice nobody emailed - which staff can resend - than a rollback that
     * raises a second one.
     */
    private function email_invoice($invoice_id, $company_id, array $stripe, bool $resent): bool
    {
        $invoice = $this->invoices_model->get_invoice($invoice_id, $company_id);

        if (!is_array($invoice) || count($invoice) !== 1) {
            return false;
        }

        $invoice = $invoice[0];
        $pay_url = $invoice['hosted_invoice_url'] !== '' ? $invoice['hosted_invoice_url'] : (string) ($stripe['hosted_invoice_url'] ?? '');

        if ($pay_url === '') {
            error_log('[billing] invoice '.$invoice_id.' has no payment page to email');
            return false;
        }

        $to_email = $invoice['client_billing_email'] !== '' ? $invoice['client_billing_email'] : $invoice['client_contact_email'];
        $to_name  = $invoice['client_billing_name'] !== '' ? $invoice['client_billing_name'] : $invoice['client_name'];

        if (trim($to_email) === '') {
            error_log('[billing] invoice '.$invoice_id.' has no address to email');
            return false;
        }

        $company = $this->companies_model->get_company($company_id);

        /* Names are stored entity-encoded; the email escapes them itself, so they
           are decoded here or the client reads O&#039;Neil. */
        return (bool) $this->notifications_model->send_invoice_email(
            $to_email,
            html_entity_decode((string) $to_name, ENT_QUOTES, 'UTF-8'),
            html_entity_decode((string) ((is_array($company) && count($company) === 1) ? $company[0]['company_name'] : Main::site_name()), ENT_QUOTES, 'UTF-8'),
            (string) $invoice['invoice_number'],
            $invoice['amount_due_display'],
            (string) ($invoice['due_date_display'] ?? ''),
            $pay_url,
            (string) ($invoice['invoice_pdf_url'] !== '' ? $invoice['invoice_pdf_url'] : ($stripe['invoice_pdf'] ?? '')),
            $resent
        );
    }

    /**
     * Send an already-issued invoice again. Distinct from send_invoice, which
     * finalises a draft: that path can only run once, and running it twice would
     * raise a second invoice against the same client.
     *
     * Deliberately unlimited. Chasing an unpaid invoice is ordinary collections
     * work, and Stripe's send carries no idempotency key precisely so a repeat is
     * treated as a repeat rather than swallowed.
     */
    public function resend_invoiceAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $invoice_id = (int) ($this->post['invoice_id'] ?? 0);

        $invoice = $this->invoices_model->get_invoice($invoice_id, $company_id);

        if (!is_array($invoice) || count($invoice) !== 1) {
            $response['message'] = 'That invoice could not be found';
            echo json_encode($response);
            return;
        }

        $invoice = $invoice[0];

        /* Only an issued, unsettled invoice can be chased. A draft has never been
           sent, and a paid or void one has nothing left to collect. */
        if (!in_array($invoice['invoice_status'], array('Open', 'Uncollectible'), true) || $invoice['stripe_invoice_id'] === null) {
            $response['message'] = 'Only an unpaid invoice that has already been issued can be resent';
            echo json_encode($response);
            return;
        }

        $account_id = $invoice['stripe_account_id'];

        if ($account_id === '') {
            $response['message'] = 'This invoice is not linked to a payment account';
            echo json_encode($response);
            return;
        }

        /* The recipient can be corrected on the way out - a bounced address is the
           usual reason an invoice needs sending again. */
        $recipient_email = trim((string) ($this->post['recipient_email'] ?? ''));
        $recipient_name  = trim((string) ($this->post['recipient_name'] ?? ''));

        if ($recipient_email !== '' && !filter_var($recipient_email, FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'That is not a valid email address';
            echo json_encode($response);
            return;
        }

        if (($recipient_email !== '' || $recipient_name !== '') && $invoice['stripe_customer_id'] !== '') {

            if (empty(StripeService::set_customer_contact($account_id, $invoice['stripe_customer_id'], $recipient_name, $recipient_email)['id'])) {
                $response['message'] = 'The recipient could not be updated: '.StripeService::last_error();
                echo json_encode($response);
                return;
            }

            $this->clients_model->set_billing_contact(
                $invoice['client_id'],
                $company_id,
                ($recipient_name === '' ? $invoice['client_billing_name'] : $recipient_name),
                ($recipient_email === '' ? $invoice['client_billing_email'] : $recipient_email),
                Session::get('user_id')
            );
        }

        if (!$this->email_invoice($invoice_id, $company_id, array(), true)) {
            $response['message'] = 'The invoice could not be emailed. Check the address and try again.';
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Invoice sent again';
        echo json_encode($response);
    }

    public function stripe_connect_startAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (!StripeService::configured()) {
            $response['message'] = 'Payments are not configured on this installation';
            echo json_encode($response);
            return;
        }

        $company_id = Session::get('company_id');
        $company    = $this->companies_model->get_company($company_id);

        if (!is_array($company) || count($company) !== 1) {
            echo json_encode($response);
            return;
        }

        $company    = $company[0];
        $account_id = $company['stripe_connect_account_id'];

        if ($account_id === null) {

            $account = StripeService::create_connected_account(
                $company_id,
                $company['company_name'],
                Session::get('user_email'),
                StripeService::country_code($company['country'])
            );

            if (empty($account['id'])) {
                $response['message'] = 'The payment account could not be created: '.StripeService::last_error();
                echo json_encode($response);
                return;
            }

            $claimed = $this->companies_model->set_connect_account($company_id, $account['id'], StripeService::livemode());

            /**
             * Another administrator won the race and wrote first. Their account is
             * the one of record; this request adopts it rather than leaving a
             * second account behind.
             */
            if ($claimed === 0) {
                $company    = $this->companies_model->get_company($company_id)[0];
                $account_id = $company['stripe_connect_account_id'];
            } else {
                $account_id = $account['id'];
            }
        }

        $base = Main::get_base_domain();
        $link = StripeService::create_account_link($account_id, $base.'/settings/stripe_refresh', $base.'/settings/stripe_return');

        if (empty($link['url'])) {
            $response['message'] = 'Payment setup could not be started: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'ok';
        $response['url'] = $link['url'];
        echo json_encode($response);
    }

    /** Re-read the account from Stripe so the panel reflects reality, not the mirror. */
    public function stripe_connect_refreshAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $company    = $this->companies_model->get_company($company_id);

        if (!is_array($company) || count($company) !== 1 || $company[0]['stripe_connect_account_id'] === null) {
            $response['message'] = 'No payment account is connected yet';
            echo json_encode($response);
            return;
        }

        if (empty($this->sync_connect_state($company_id, $company[0]['stripe_connect_account_id']))) {
            $response['message'] = 'The payment service could not be reached: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Payment account refreshed';
        echo json_encode($response);
    }

    /**
     * Unlink without touching Stripe. A Standard account belongs to the company,
     * not to this platform, so it is never deleted from here - disconnecting only
     * stops this application acting on it.
     */
    public function stripe_disconnectAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $open       = $this->invoices_model->count_open_invoices($company_id);

        if ($open > 0) {
            $response['message'] = 'There are '.$open.' invoice(s) still awaiting payment. Void or settle them before disconnecting.';
            echo json_encode($response);
            return;
        }

        $live = $this->subscriptions_model->count_live_subscriptions($company_id);

        if ($live > 0) {
            $response['message'] = 'There are '.$live.' client subscription(s) that Stripe may still be billing. Cancel them, and let them end, before disconnecting.';
            echo json_encode($response);
            return;
        }

        $this->companies_model->clear_connect_account($company_id);

        $response['success'] = true;
        $response['message'] = 'Payment account disconnected';
        echo json_encode($response);
    }

    /**
     * Billing is gated on global_admin, matching Standards and User Accounts.
     * Unlike the global_ actions this reads nothing across tenants - it is still
     * scoped to the caller's own company - so the gate is about who may bill,
     * not about who may see another organisation.
     */
    /* ------------------------------------------------- client subscriptions */

    public function load_subscriptionsAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        echo json_encode($this->subscriptions_model->load_subscriptions(Session::get('company_id')));
    }

    /**
     * Compose or amend a draft subscription. Only a draft is writable: once Stripe
     * holds the subscription it is billing a live cycle, and rewriting the row
     * here would leave the two describing different money.
     */
    public function save_subscriptionAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id      = Session::get('company_id');
        $subscription_id = (int) ($this->post['subscription_id'] ?? 0);
        $client_id       = (int) ($this->post['client_id'] ?? 0);
        $name            = $this->input('subscription_name');

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            return;
        }

        if ($name === '') {
            $response['message'] = 'Give this subscription a name';
            echo json_encode($response);
            return;
        }

        $unit_amount = Money::to_cents($this->post['unit_amount'] ?? '');

        if ($unit_amount === null || $unit_amount <= 0) {
            $response['message'] = 'Enter an amount greater than zero';
            echo json_encode($response);
            return;
        }

        $quantity = (int) ($this->post['quantity'] ?? 1);

        if ($quantity < 1) {
            $response['message'] = 'Quantity must be at least one';
            echo json_encode($response);
            return;
        }

        $interval = (string) ($this->post['billing_interval'] ?? 'Month');

        if (!in_array($interval, array('Month', 'Quarter', 'Year'), true)) {
            $response['message'] = 'Choose how often this bills';
            echo json_encode($response);
            return;
        }

        $due_days   = (int) ($this->post['due_days'] ?? 30);
        $start_date = trim((string) ($this->post['start_date'] ?? ''));

        if ($start_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
            $response['message'] = 'That is not a valid start date';
            echo json_encode($response);
            return;
        }

        /* Currency is the company's, not the client's: the subscription settles into
           the company's own connected account, which has one currency. */
        $company  = $this->companies_model->get_company($company_id);
        $currency = (is_array($company) && count($company) === 1) ? $company[0]['default_currency'] : 'usd';

        if (!Money::supported_currency($currency)) {
            $response['message'] = 'Billing in '.strtoupper($currency).' is not supported yet, because its amounts are not counted in hundredths. Contact support before billing in this currency.';
            echo json_encode($response);
            return;
        }

        if ($subscription_id > 0) {

            $existing = $this->subscriptions_model->get_subscription($subscription_id, $company_id);

            if (!is_array($existing) || count($existing) !== 1) {
                $response['message'] = 'That subscription could not be found';
                echo json_encode($response);
                return;
            }

            if ($existing[0]['subscription_status'] !== 'Draft') {
                $response['message'] = 'A live subscription cannot be edited. Cancel it and raise a new one.';
                echo json_encode($response);
                return;
            }

            $this->subscriptions_model->update_subscription($subscription_id, $company_id, $client_id, $name, $unit_amount, $quantity, $interval, $due_days, $start_date, Session::get('user_id'));

        } else {

            $subscription_id = (int) $this->subscriptions_model->add_subscription($company_id, $client_id, $name, $currency, $unit_amount, $quantity, $interval, $due_days, $start_date, Session::get('user_id'));
        }

        $response['success'] = true;
        $response['message'] = 'Subscription saved';
        $response['subscription_id'] = $subscription_id;
        echo json_encode($response);
    }

    /**
     * Hand the subscription to Stripe, which then owns its billing cycle and raises
     * every renewal invoice.
     *
     * The claim comes first for the same reason it does on an invoice: two admins
     * pressing Activate together would otherwise raise two subscriptions against
     * one client, and the client would be billed twice a month forever.
     */
    public function activate_subscriptionAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id      = Session::get('company_id');
        $subscription_id = (int) ($this->post['subscription_id'] ?? 0);

        $subscription = $this->subscriptions_model->get_subscription($subscription_id, $company_id);

        if (!is_array($subscription) || count($subscription) !== 1) {
            $response['message'] = 'That subscription could not be found';
            echo json_encode($response);
            return;
        }

        $subscription = $subscription[0];

        if ($subscription['subscription_status'] !== 'Draft') {
            $response['message'] = 'This subscription is already live';
            echo json_encode($response);
            return;
        }

        $company = $this->companies_model->get_company($company_id);
        $company = (is_array($company) && count($company) === 1) ? $company[0] : array();

        if (($company['stripe_connect_status'] ?? '') !== 'Connected' || (int) ($company['stripe_charges_enabled'] ?? 0) !== 1) {
            $response['message'] = 'Connect your payment account before starting a subscription';
            echo json_encode($response);
            return;
        }

        $account_id = (string) $company['stripe_connect_account_id'];

        if ($this->subscriptions_model->claim_provision($subscription_id, $company_id, Session::get('user_id')) !== 1) {
            $response['message'] = 'This subscription is already being started. Refresh in a moment.';
            echo json_encode($response);
            return;
        }

        try {

            $client = $this->clients_model->get_client($subscription['client_id'], $company_id);

            if (!is_array($client) || count($client) !== 1) {
                $this->subscriptions_model->fail_provision($subscription_id, 'Client could not be found');
                $response['message'] = 'That client could not be found';
                echo json_encode($response);
                return;
            }

            $customer_id = $this->connected_customer_for_client($client[0], $account_id);

            if ($customer_id === '') {
                $this->subscriptions_model->fail_provision($subscription_id, StripeService::last_error());
                $response['message'] = 'The client could not be set up for billing: '.StripeService::last_error();
                echo json_encode($response);
                return;
            }

            /* An earlier attempt may have created the subscription without hearing
               back. Adopt it rather than raise a second one. */
            $earlier = StripeService::find_connected_subscription($account_id, $customer_id, $subscription_id);

            if ($earlier === null) {
                $this->subscriptions_model->fail_provision($subscription_id, 'Could not check for an earlier attempt: '.StripeService::last_error());
                $response['message'] = 'We could not check Stripe for an earlier attempt, so nothing was started. Try again in a moment.';
                echo json_encode($response);
                return;
            }

            if (!empty($earlier['id'])) {
                $this->subscriptions_model->apply_stripe_subscription($subscription_id, $earlier, $account_id, StripeService::livemode());
                $response['success'] = true;
                $response['message'] = 'Subscription started';
                echo json_encode($response);
                return;
            }

            $price = StripeService::create_subscription_price(
                $account_id,
                $subscription['currency'],
                $subscription['subscription_name'],
                $subscription['unit_amount_cents'],
                $subscription['billing_interval'],
                $company_id,
                $subscription_id
            );

            if (empty($price['id'])) {
                $this->subscriptions_model->fail_provision($subscription_id, StripeService::last_error());
                $response['message'] = 'The price could not be created: '.StripeService::last_error();
                echo json_encode($response);
                return;
            }

            $stripe = StripeService::create_connected_subscription(
                $account_id,
                $customer_id,
                $price['id'],
                $subscription['quantity'],
                $subscription['due_days'],
                $subscription['start_date'],
                $company_id,
                $subscription_id,
                $subscription['client_id']
            );

            if (empty($stripe['id'])) {
                $error   = StripeService::last_error();
                $created = StripeService::find_connected_subscription($account_id, $customer_id, $subscription_id);

                if (!empty($created['id'])) {
                    $stripe = $created;
                }
            }

            if (empty($stripe['id'])) {
                $this->subscriptions_model->fail_provision($subscription_id, $error);
                $response['message'] = 'The subscription could not be started: '.$error;
                echo json_encode($response);
                return;
            }

            $this->subscriptions_model->apply_stripe_subscription($subscription_id, $stripe, $account_id, StripeService::livemode());

        } catch (\Throwable $e) {

            /* Stripe may hold a subscription this call never saw the answer to.
               A retry looks for it by its metadata before creating anything, so
               the client is never billed on two schedules. */
            $this->subscriptions_model->fail_provision($subscription_id, $e->getMessage());
            error_log('[billing] subscription '.$subscription_id.' could not be started: '.$e->getMessage());
            $response['message'] = 'We could not confirm this. Refresh in a moment before trying again.';
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Subscription started';
        echo json_encode($response);
    }

    /** Stop a live subscription at the end of the period the client has paid for. */
    public function cancel_subscriptionAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id      = Session::get('company_id');
        $subscription_id = (int) ($this->post['subscription_id'] ?? 0);

        $subscription = $this->subscriptions_model->get_subscription($subscription_id, $company_id);

        if (!is_array($subscription) || count($subscription) !== 1) {
            $response['message'] = 'That subscription could not be found';
            echo json_encode($response);
            return;
        }

        $subscription = $subscription[0];

        if ($subscription['stripe_subscription_id'] === null || $subscription['stripe_account_id'] === '') {
            $response['message'] = 'This subscription has not been started yet';
            echo json_encode($response);
            return;
        }

        $cancelled = StripeService::cancel_connected_subscription($subscription['stripe_account_id'], $subscription['stripe_subscription_id'], true);

        if (empty($cancelled['id'])) {
            $response['message'] = 'The subscription could not be cancelled: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $this->subscriptions_model->apply_stripe_subscription($subscription_id, $cancelled, $subscription['stripe_account_id'], StripeService::livemode());

        $response['success'] = true;
        $response['message'] = 'The subscription will end at the close of this period';
        echo json_encode($response);
    }

    /** Discard a draft that was never started. */
    public function delete_subscriptionAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $subscription_id = (int) ($this->post['subscription_id'] ?? 0);
        $existing        = $this->subscriptions_model->get_subscription($subscription_id, Session::get('company_id'));

        /* A draft whose start failed may still exist in Stripe if the failure was a
           lost answer. Deleting it here would leave Stripe billing with nothing
           in the app to cancel it from. */
        if (is_array($existing) && count($existing) === 1 && $existing[0]['provision_state'] === 'Failed') {

            $company = $this->companies_model->get_company(Session::get('company_id'));
            $client  = $this->clients_model->get_client($existing[0]['client_id'], Session::get('company_id'));
            $found   = null;

            if (is_array($company) && count($company) === 1 && is_array($client) && count($client) === 1) {
                $found = StripeService::find_connected_subscription($company[0]['stripe_connect_account_id'], (string) $client[0]['stripe_customer_id'], $subscription_id);
            }

            if ((string) ($client[0]['stripe_customer_id'] ?? '') !== '' && ($found === null || !empty($found['id']))) {
                $response['message'] = 'An earlier attempt to start this subscription may have reached Stripe. Press Start Subscription again to pick it up, then cancel it if it is not wanted.';
                echo json_encode($response);
                return;
            }
        }

        if ($this->subscriptions_model->delete_subscription($subscription_id, Session::get('company_id'), Session::get('user_id')) !== 1) {
            $response['message'] = 'Only a draft subscription can be deleted';
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Draft deleted';
        echo json_encode($response);
    }

    /**
     * A money amount typed for a bill rate. Empty is no rate (null); anything
     * else has to parse to zero or more, and false means it did not.
     */
    private function bill_rate_input(string $key)
    {
        $raw = $this->input($key);

        if ($raw === '') {
            return null;
        }

        $cents = Money::to_cents($raw);

        if ($cents === null || $cents < 0) {
            return false;
        }

        return $cents;
    }

    /**
     * Hours as people type them: 1.5, 1:30, 90m or 2h. Empty is zero; null
     * means it could not be read.
     */
    private function to_minutes(string $raw): ?int
    {
        $value = strtolower(str_replace(' ', '', $raw));

        if ($value === '') {
            return 0;
        }

        if (preg_match('/^(\d{1,2}):([0-5]?\d)$/', $value, $match)) {
            return ((int) $match[1] * 60) + (int) $match[2];
        }

        if (preg_match('/^(\d+(?:\.\d+)?)m(?:in|ins|inute|inutes)?$/', $value, $match)) {
            return (int) round((float) $match[1]);
        }

        if (preg_match('/^(\d+(?:\.\d*)?|\.\d+)(?:h|hr|hrs|hour|hours)?$/', $value, $match)) {
            return (int) round((float) $match[1] * 60);
        }

        return null;
    }

    private function refuse_unless_staff(): void
    {
        if (Session::get('user_type') === 'staff') {
            return;
        }

        echo json_encode(array(
            'success' => false,
            'message' => 'You do not have access to that'
        ));
        exit;
    }

    /** A Y-m-d string that is a real date, or ''. */
    private function week_start(int $timestamp): string
    {
        return date('Y-m-d', strtotime('-'.date('w', $timestamp).' days', strtotime(date('Y-m-d', $timestamp))));
    }

    private function iso_date(string $raw): string
    {
        $parsed = date_create_from_format('Y-m-d', $raw);

        if ($parsed === false || $parsed->format('Y-m-d') !== $raw) {
            return '';
        }

        return $raw;
    }

    public function delete_time_rowAction(){

        $this->refuse_unless_staff();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $user_id = Session::get('user_id');
        $client_id = (int) $this->input('client_id');
        $assessment_id = (int) $this->input('assessment_id');
        $requested = $this->iso_date($this->input('week_start'));

        if ($requested === '' || !$this->owns_client($client_id)) {
            echo json_encode($response);
            exit;
        }

        $week_start = $this->week_start(strtotime($requested));

        if ($this->time_entries_model->count_billed_in_row_week($company_id, $user_id, $client_id, $assessment_id, $week_start) > 0) {
            $response['message'] = 'Some of this time is already invoiced';
            echo json_encode($response);
            exit;
        }

        $this->time_entries_model->delete_row_week($company_id, $user_id, $client_id, $assessment_id, $week_start, $user_id);

        $response['success'] = true;
        $response['message'] = 'Row removed';
        echo json_encode($response);
    }

    /** The signed-in user's week of time, as grid rows, with the clients and assessments to add rows from. */
    public function load_timesheetAction(){

        $this->refuse_unless_staff();

        $company_id = Session::get('company_id');
        $requested = $this->iso_date($this->input('week_start'));
        $anchor = ($requested === '' ? time() : strtotime($requested));
        $week_start = $this->week_start($anchor);

        $days = array();

        for ($i = 0; $i < 7; $i++) {
            $day = strtotime($week_start.' +'.$i.' days');
            $days[] = array(
                'date' => date('Y-m-d', $day),
                'weekday' => date('D', $day),
                'day' => date('j', $day)
            );
        }

        $rows = array();

        foreach ($this->time_entries_model->get_week($company_id, Session::get('user_id'), $week_start) as $entry) {

            $key = $entry['client_id'].'-'.$entry['assessment_id'];

            if (!isset($rows[$key])) {
                $rows[$key] = array(
                    'client_id' => (int) $entry['client_id'],
                    'client_name' => html_entity_decode((string) $entry['client_name'], ENT_QUOTES, 'UTF-8'),
                    'assessment_id' => (int) $entry['assessment_id'],
                    'assessment_name' => html_entity_decode((string) ($entry['assessment_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
                    'cells' => array()
                );
            }

            $rows[$key]['cells'][$entry['entry_date']] = array(
                'minutes' => (int) $entry['minutes'],
                'notes' => (string) $entry['entry_notes'],
                'invoice_number' => ($entry['invoice_id'] === null ? '' : (string) ($entry['invoice_number'] ?? 'Draft')),
                'billed' => ($entry['invoice_id'] === null ? 0 : 1)
            );
        }

        $clients = array();

        foreach ($this->clients_model->load_clients($company_id) as $client) {
            $clients[] = array(
                'id' => (int) $client['id'],
                'name' => html_entity_decode((string) $client['company_name'], ENT_QUOTES, 'UTF-8')
            );
        }

        $assessments = array();

        foreach ($this->assessments_model->load_all_assessments($company_id) as $assessment) {
            $assessments[] = array(
                'id' => (int) $assessment['id'],
                'client_id' => (int) $assessment['client_id'],
                'name' => html_entity_decode((string) $assessment['assessment_name'], ENT_QUOTES, 'UTF-8')
            );
        }

        echo json_encode(array(
            'week_start' => $week_start,
            'this_week' => $this->week_start(time()),
            'week_label' => date('j M', strtotime($week_start)).' – '.date('j M Y', strtotime($week_start.' +6 days')),
            'days' => $days,
            'rows' => array_values($rows),
            'clients' => $clients,
            'assessments' => $assessments
        ));
    }

    /** Saves one cell of the signed-in user's grid; zero hours removes it. */
    public function save_time_cellAction(){

        $this->refuse_unless_staff();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $user_id = (int) Session::get('user_id');
        $client_id = (int) ($this->post['client_id'] ?? 0);
        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $entry_date = $this->iso_date($this->input('entry_date'));
        $minutes = $this->to_minutes($this->input('hours'));
        $notes = $this->input('notes');

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            exit;
        }

        if ($assessment_id > 0) {
            $assessment = $this->assessments_model->get_assessment($assessment_id, $company_id);
            if (!is_array($assessment) || count($assessment) !== 1 || (int) $assessment[0]['client_id'] !== $client_id) {
                $response['message'] = 'That assessment could not be found';
                echo json_encode($response);
                exit;
            }
        }

        if ($entry_date === '') {
            $response['message'] = 'That day could not be read';
            echo json_encode($response);
            exit;
        }

        if ($minutes === null) {
            $response['message'] = 'Enter hours as 1.5, 1:30 or 90m';
            echo json_encode($response);
            exit;
        }

        if (mb_strlen($notes) > 500) {
            $response['message'] = 'Notes must be 500 characters or less';
            echo json_encode($response);
            exit;
        }

        $cell = $this->time_entries_model->get_cell($company_id, $user_id, $client_id, $assessment_id, $entry_date);
        $existing = (is_array($cell) && count($cell) === 1) ? $cell[0] : null;

        if ($existing !== null && $existing['invoice_id'] !== null) {
            $response['message'] = 'That time is already invoiced';
            echo json_encode($response);
            exit;
        }

        if ($minutes === 0) {
            if ($existing !== null) {
                $this->time_entries_model->delete_entry($existing['id'], $company_id, $user_id);
            }
            $response['success'] = true;
            $response['message'] = 'Time removed';
            $response['minutes'] = 0;
            echo json_encode($response);
            exit;
        }

        $other = $this->time_entries_model->day_minutes_excluding($company_id, $user_id, $entry_date, ($existing === null ? 0 : $existing['id']));

        if ($other + $minutes > 1440) {
            $response['message'] = 'A day cannot hold more than 24 hours';
            echo json_encode($response);
            exit;
        }

        $client = $this->clients_model->get_client($client_id, $company_id);
        $rate = $client[0]['client_bill_rate_cents'];

        if ($rate === null) {
            $user = $this->user_model->get_user_by_id($user_id);
            $rate = $user[0]['bill_rate_cents'] ?? 0;
        }

        if ($existing === null) {
            $this->time_entries_model->add_entry($company_id, $user_id, $client_id, $assessment_id, $entry_date, $minutes, $notes, (int) $rate);
        } else {
            $this->time_entries_model->update_entry($existing['id'], $company_id, $minutes, $notes, (int) $rate, $user_id);
        }

        $response['success'] = true;
        $response['message'] = 'Time saved';
        $response['minutes'] = $minutes;
        echo json_encode($response);
    }

    /**
     * A client's unbilled time in a date range, as invoice lines: one per
     * assessment, person and rate, in hours at that rate.
     */
    public function unbilled_timeAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $client_id = (int) ($this->post['client_id'] ?? 0);
        $date_from = $this->iso_date($this->input('date_from'));
        $date_to = $this->iso_date($this->input('date_to'));

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            exit;
        }

        if ($date_from === '' || $date_to === '' || $date_from > $date_to) {
            $response['message'] = 'Choose a From date on or before the To date';
            echo json_encode($response);
            exit;
        }

        $groups = array();
        $total_minutes = 0;

        foreach ($this->time_entries_model->unbilled_for_client($company_id, $client_id, $date_from, $date_to) as $entry) {

            $key = $entry['assessment_id'].'-'.$entry['user_id'].'-'.$entry['bill_rate_cents'];

            if (!isset($groups[$key])) {
                $groups[$key] = array(
                    'user_name' => html_entity_decode((string) $entry['user_name'], ENT_QUOTES, 'UTF-8'),
                    'assessment_name' => html_entity_decode((string) ($entry['assessment_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
                    'rate' => (int) $entry['bill_rate_cents'],
                    'minutes' => 0,
                    'first' => $entry['entry_date'],
                    'last' => $entry['entry_date'],
                    'ids' => array()
                );
            }

            $groups[$key]['ids'][] = (int) $entry['id'];
            $groups[$key]['minutes'] += (int) $entry['minutes'];
            $groups[$key]['first'] = min($groups[$key]['first'], $entry['entry_date']);
            $groups[$key]['last'] = max($groups[$key]['last'], $entry['entry_date']);
            $total_minutes += (int) $entry['minutes'];
        }

        $lines = array();
        $total_cents = 0;

        foreach ($groups as $group) {

            $first = strtotime($group['first']);
            $last = strtotime($group['last']);
            $span = ($group['first'] === $group['last'])
                ? date('j M Y', $first)
                : date('j M', $first).' – '.date('j M Y', $last);
            $what = ($group['assessment_name'] === '' ? '' : ' – '.$group['assessment_name']);
            $quantity = rtrim(rtrim(number_format($group['minutes'] / 60, 3, '.', ''), '0'), '.');

            $lines[] = array(
                'item_description' => $group['user_name'].$what.', '.$span,
                'quantity' => $quantity,
                'unit_amount' => number_format($group['rate'] / 100, 2, '.', ''),
                'time_entry_ids' => implode(',', $group['ids'])
            );

            $total_cents += Money::line_amount(Money::to_quantity_milli($quantity), $group['rate']);
        }

        $company = $this->companies_model->get_company($company_id);
        $currency = (is_array($company) && count($company) === 1) ? $company[0]['default_currency'] : 'usd';

        $response['success'] = true;
        $response['message'] = '';
        $response['lines'] = $lines;
        $response['hours'] = rtrim(rtrim(number_format($total_minutes / 60, 2, '.', ''), '0'), '.');
        $response['total'] = Money::format($total_cents, $currency);
        echo json_encode($response);
    }

    /** The hourly rate for one client's time, used instead of each person's own. Empty clears it. */
    public function save_client_rateAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $rate = $this->bill_rate_input('bill_rate');

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            exit;
        }

        if ($rate === false) {
            $response['message'] = 'Enter the bill rate as an amount, such as 150.00';
            echo json_encode($response);
            exit;
        }

        $this->clients_model->set_bill_rate($client_id, Session::get('company_id'), $rate);

        $response['success'] = true;
        $response['message'] = ($rate === null ? 'Bill rate cleared' : 'Bill rate saved');
        echo json_encode($response);
    }

    public function load_invoicesAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        echo json_encode($this->invoices_model->load_invoices(Session::get('company_id')));
    }

    public function load_client_invoicesAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $client_id = (int) ($this->post['client_id'] ?? 0);

        if (!$this->owns_client($client_id)) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->invoices_model->client_invoices($client_id, Session::get('company_id')));
    }

    /**
     * Header and lines together, because the invoice view has no use for one
     * without the other and two round trips would let them be drawn from
     * different moments.
     */
    public function load_invoiceAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $invoice_id = (int) ($this->post['invoice_id'] ?? 0);
        $invoice    = $this->invoices_model->get_invoice($invoice_id, Session::get('company_id'));

        if (!is_array($invoice) || count($invoice) !== 1) {
            echo json_encode(array());
            exit;
        }

        echo json_encode(array(
            'invoice' => $invoice[0],
            'items'   => $this->invoices_model->get_invoice_items($invoice_id)
        ));
    }

    /**
     * Insert and update in one action, branching on invoice_id, and drafts only -
     * once Stripe has finalised an invoice its lines are the client's copy and
     * the record here stops being the thing that decides them.
     *
     * Lines arrive as one JSON string rather than a posted array because
     * clean_post_data() runs htmlentities over scalars but passes arrays through
     * untouched, which would put two different encodings in the same invoice.
     */
    public function save_invoiceAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $invoice_id = (int) ($this->post['invoice_id'] ?? 0);
        $client_id  = (int) ($this->post['client_id'] ?? 0);
        $due_days   = (int) ($this->post['due_days'] ?? 30);

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            return;
        }

        $client = $this->clients_model->get_client($client_id, $company_id);

        /**
         * Terms and a due date are two ways of saying the same thing. Either may be
         * given; an explicit date wins, because it is the one the client reads.
         */
        $due_date = $this->input('due_date');

        if ($due_date !== '') {

            $parsed = date_create_from_format('Y-m-d', $due_date);

            if ($parsed === false || $parsed->format('Y-m-d') !== $due_date) {
                $response['message'] = 'Enter the due date as a real calendar date';
                echo json_encode($response);
                return;
            }

            $due_days = max(0, (int) ceil((strtotime($due_date) - strtotime(date('Y-m-d'))) / 86400));

        } else {
            $due_date = null;
        }

        if ($due_days < 0 || $due_days > 180) {
            $response['message'] = 'Payment terms must be between 0 and 180 days';
            echo json_encode($response);
            return;
        }

        $lines = json_decode($this->input('lines_json'), true);

        if (!is_array($lines) || count($lines) === 0) {
            $response['message'] = 'Add at least one line item';
            echo json_encode($response);
            return;
        }

        if (count($lines) > 100) {
            $response['message'] = 'An invoice cannot carry more than 100 line items';
            echo json_encode($response);
            return;
        }

        $clean = array();

        foreach ($lines as $index => $line) {

            $description = trim((string) ($line['item_description'] ?? ''));

            if ($description === '' || mb_strlen($description) > 500) {
                $response['message'] = 'Every line needs a description of 500 characters or less';
                $response['line'] = $index;
                echo json_encode($response);
                return;
            }

            $quantity = Money::to_quantity_milli($line['quantity'] ?? '');

            if ($quantity === null) {
                $response['message'] = 'Line '.($index + 1).' has an invalid quantity';
                $response['line'] = $index;
                echo json_encode($response);
                return;
            }

            $unit_amount = Money::to_cents($line['unit_amount'] ?? '');

            if ($unit_amount === null || $unit_amount < 0) {
                $response['message'] = 'Line '.($index + 1).' has an invalid unit price';
                $response['line'] = $index;
                echo json_encode($response);
                return;
            }

            /* An empty discount is no discount; anything else has to parse, because
               a typo silently read as zero would bill the client the full rate they
               were told they would not pay. */
            $discount_raw   = trim((string) ($line['discount_value'] ?? ''));
            $discount_type  = (string) ($line['discount_type'] ?? 'None');
            $discount_bp    = 0;
            $discount_fixed = 0;

            /* Zero in either unit is no discount, so a line left at its default 0
               is stored as None rather than refused for failing to be a real rate. */
            if (!in_array($discount_type, array('None', 'Percent', 'Amount'), true) || $discount_raw === '') {
                $discount_type = 'None';
            } elseif ((float) str_replace(array(',', ' ', '%', '$'), '', $discount_raw) == 0) {
                $discount_type = 'None';
            }

            if ($discount_type === 'Percent') {

                $discount_bp = Money::to_percent_bp($discount_raw);

                if ($discount_bp === null) {
                    $response['message'] = 'Line '.($index + 1).' has an invalid discount percentage';
                    $response['line'] = $index;
                    echo json_encode($response);
                    return;
                }
            }

            if ($discount_type === 'Amount') {

                $discount_fixed = Money::to_cents($discount_raw);

                if ($discount_fixed === null || $discount_fixed < 0) {
                    $response['message'] = 'Line '.($index + 1).' has an invalid discount amount';
                    $response['line'] = $index;
                    echo json_encode($response);
                    return;
                }
            }

            $clean[] = array(
                'item_description'      => $description,
                'quantity_milli'        => $quantity,
                'unit_amount_cents'     => $unit_amount,
                'discount_type'         => $discount_type,
                'discount_percent_bp'   => $discount_bp,
                'discount_amount_cents' => $discount_fixed,
                'service_id'            => 0,
                'time_entry_ids'        => implode(',', array_filter(array_map('intval', explode(',', (string) ($line['time_entry_ids'] ?? ''))), function ($id) {
                    return $id > 0;
                }))
            );
        }

        /**
         * The currency is the company's, not the client's: invoices are raised on
         * the company's own connected Stripe account, which settles in one
         * currency, so a per-client choice could produce an invoice that account
         * cannot take payment in.
         */
        $company  = $this->companies_model->get_company($company_id);
        $currency = (is_array($company) && count($company) === 1) ? $company[0]['default_currency'] : 'usd';
        $footer   = $this->input('invoice_footer');

        if (!Money::supported_currency($currency)) {
            $response['message'] = 'Billing in '.strtoupper($currency).' is not supported yet, because its amounts are not counted in hundredths. Contact support before billing in this currency.';
            echo json_encode($response);
            return;
        }

        if ($invoice_id > 0) {

            $invoice = $this->invoices_model->get_invoice($invoice_id, $company_id);

            if (!is_array($invoice) || count($invoice) !== 1) {
                $response['message'] = 'That invoice could not be found';
                echo json_encode($response);
                return;
            }

            if ($invoice[0]['invoice_status'] !== 'Draft') {
                $response['message'] = 'A sent invoice cannot be edited. Void it and raise a new one.';
                echo json_encode($response);
                return;
            }

            $this->invoices_model->update_invoice($invoice_id, $company_id, $client_id, $currency, $footer, $due_days, $due_date, Session::get('user_id'));

        } else {

            $invoice_id = (int) $this->invoices_model->add_invoice($company_id, $client_id, $currency, $footer, $due_days, $due_date, Session::get('user_id'));
        }

        if ($this->invoices_model->save_invoice_lines($invoice_id, $clean, Session::get('user_id')) === false) {
            $response['message'] = 'This invoice is being sent or was sent, so it can no longer be edited. Reload the page to see it.';
            echo json_encode($response);
            return;
        }

        $time_entry_ids = array();

        foreach ($clean as $line) {
            if ($line['time_entry_ids'] !== '') {
                $time_entry_ids = array_merge($time_entry_ids, explode(',', $line['time_entry_ids']));
            }
        }

        $this->time_entries_model->release_unlisted($invoice_id, $company_id, $client_id, $time_entry_ids, Session::get('user_id'));

        if (count($time_entry_ids) > 0) {
            $this->time_entries_model->mark_billed($time_entry_ids, $invoice_id, $company_id, $client_id, Session::get('user_id'));
        }

        $response['success'] = true;
        $response['message'] = 'Invoice saved';
        $response['invoice_id'] = $invoice_id;
        echo json_encode($response);
    }

    /**
     * A customer for this client inside its company's connected account, created
     * on first use. Returns '' when it could not be established, which the caller
     * turns into a refusal rather than sending an invoice to nobody.
     */
    private function connected_customer_for_client(array $client, $account_id): string
    {
        if ($client['stripe_customer_id'] !== null && (int) $client['stripe_livemode'] === StripeService::livemode()) {
            return (string) $client['stripe_customer_id'];
        }

        $email = $client['billing_email'] !== '' ? $client['billing_email'] : $client['contact_email'];
        $name  = $client['billing_name'] !== '' ? $client['billing_name'] : $client['company_name'];

        $customer = StripeService::create_customer(
            $account_id,
            $client['company_id'],
            $client['id'],
            $name,
            $email,
            $client['address_1'],
            $client['address_2'],
            $client['city'],
            $client['state'],
            $client['postal_code'],
            $client['country']
        );

        if (empty($customer['id'])) {
            return '';
        }

        $claimed = $this->clients_model->set_stripe_customer($client['id'], $client['company_id'], $customer['id'], StripeService::livemode());

        if ($claimed === 0) {
            $fresh = $this->clients_model->get_client($client['id'], $client['company_id']);
            return (string) ($fresh[0]['stripe_customer_id'] ?? $customer['id']);
        }

        return (string) $customer['id'];
    }

    /**
     * Push a draft to the company's Stripe account, finalize it and let Stripe send
     * it. One action rather than three: three buttons would each leave a state the
     * user cannot see, and the intermediate failures have no distinct remedy.
     */
    public function send_invoiceAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $invoice_id = (int) ($this->post['invoice_id'] ?? 0);

        $invoice = $this->invoices_model->get_invoice($invoice_id, $company_id);

        if (!is_array($invoice) || count($invoice) !== 1) {
            $response['message'] = 'That invoice could not be found';
            echo json_encode($response);
            return;
        }

        $invoice = $invoice[0];

        if ($invoice['invoice_status'] !== 'Draft') {
            $response['message'] = 'Only a draft can be sent';
            echo json_encode($response);
            return;
        }

        $company = $this->companies_model->get_company($company_id);
        $company = (is_array($company) && count($company) === 1) ? $company[0] : array();

        if (empty($company['stripe_connect_account_id']) || $company['stripe_connect_status'] !== 'Connected') {
            $response['message'] = 'Connect a payment account in Settings before sending invoices';
            echo json_encode($response);
            return;
        }

        if ((int) $company['stripe_charges_enabled'] !== 1) {
            $response['message'] = 'Payments are not enabled on this account yet';
            echo json_encode($response);
            return;
        }

        $items = $this->invoices_model->get_invoice_items($invoice_id);

        if (count($items) === 0 || (int) $invoice['total_cents'] <= 0) {
            $response['message'] = 'Add at least one line with an amount before sending';
            echo json_encode($response);
            return;
        }

        $client = $this->clients_model->get_client($invoice['client_id'], $company_id);

        if (!is_array($client) || count($client) !== 1) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            return;
        }

        $client = $client[0];
        $email  = $client['billing_email'] !== '' ? $client['billing_email'] : $client['contact_email'];

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'Add a valid billing or contact email for this client before sending';
            echo json_encode($response);
            return;
        }

        /**
         * The mutex. Only the request that moves the invoice out of Draft proceeds,
         * so a double-clicked Send makes exactly one set of Stripe calls.
         */
        if ((int) $this->invoices_model->claim_finalize($invoice_id, $company_id, Session::get('user_id')) !== 1) {
            $response['message'] = 'That invoice is already being sent';
            echo json_encode($response);
            return;
        }

        $account_id = $company['stripe_connect_account_id'];

        /* Read again now the invoice is locked, so the lines billed are the ones saved last. */
        $items = $this->invoices_model->get_invoice_items($invoice_id);

        try {

            $customer_id = $this->connected_customer_for_client($client, $account_id);

            if ($customer_id === '') {
                $this->invoices_model->fail_finalize($invoice_id, 'Customer could not be created: '.StripeService::last_error(), true);
                $response['message'] = 'The client could not be set up for billing: '.StripeService::last_error();
                echo json_encode($response);
                return;
            }

            /**
             * The recipient can be changed at the moment of sending. The invoice
             * goes wherever the customer points when it is sent, so this is
             * pushed before finalisation - afterwards the email has already gone.
             * It is remembered against the client too, so the next invoice
             * defaults to the address that was actually used.
             */
            $recipient_email = trim((string) ($this->post['recipient_email'] ?? ''));
            $recipient_name  = trim((string) ($this->post['recipient_name'] ?? ''));

            $current_email = $client['billing_email'] !== '' ? $client['billing_email'] : $client['contact_email'];
            $current_name  = $client['billing_name'] !== '' ? $client['billing_name'] : $client['company_name'];

            $email_changed = ($recipient_email !== '' && strcasecmp($recipient_email, $current_email) !== 0);
            $name_changed  = ($recipient_name !== '' && strcmp($recipient_name, $current_name) !== 0);

            if ($email_changed || $name_changed) {

                if ($recipient_email !== '' && !filter_var($recipient_email, FILTER_VALIDATE_EMAIL)) {
                    $this->invoices_model->fail_finalize($invoice_id, 'Invalid recipient address', true);
                    $response['message'] = 'That is not a valid email address';
                    echo json_encode($response);
                    return;
                }

                if (empty(StripeService::set_customer_contact($account_id, $customer_id, $recipient_name, $recipient_email)['id'])) {
                    $this->invoices_model->fail_finalize($invoice_id, 'Recipient could not be updated: '.StripeService::last_error(), true);
                    $response['message'] = 'The recipient could not be updated: '.StripeService::last_error();
                    echo json_encode($response);
                    return;
                }

                $this->clients_model->set_billing_contact(
                    $client['id'],
                    $client['company_id'],
                    ($recipient_name === '' ? $client['billing_name'] : $recipient_name),
                    ($recipient_email === '' ? $client['billing_email'] : $recipient_email),
                    Session::get('user_id')
                );
            }

            $stripe_invoice_id = $invoice['stripe_invoice_id'];
            $create_key        = '';

            /**
             * A Stripe draft left by an earlier attempt that failed before
             * finalising may hold some of the lines, and none of the edits made
             * since. It is removed and the invoice is rebuilt from the saved
             * draft, so a retry never bills a line twice.
             */
            if ($stripe_invoice_id !== null && $stripe_invoice_id !== '') {

                if (!StripeService::delete_draft_invoice($invoice['stripe_account_id'] !== '' ? $invoice['stripe_account_id'] : $account_id, $stripe_invoice_id)) {
                    $this->invoices_model->fail_finalize($invoice_id, 'The earlier draft could not be removed: '.StripeService::last_error(), true);
                    $response['message'] = 'The earlier attempt could not be cleared from Stripe: '.StripeService::last_error();
                    echo json_encode($response);
                    return;
                }

                $create_key        = $stripe_invoice_id;
                $stripe_invoice_id = null;
            }

            if ($stripe_invoice_id === null) {

                $draft = StripeService::create_invoice(
                    $account_id,
                    $customer_id,
                    $invoice['currency'],
                    $invoice['invoice_footer'],
                    $invoice['due_days'],
                    $invoice['due_date'],
                    $company_id,
                    $invoice_id,
                    $invoice['client_id'],
                    $create_key,
                    $this->invoices_model->ensure_invoice_number($invoice_id, $company_id)
                );

                if (empty($draft['id'])) {
                    $this->invoices_model->fail_finalize($invoice_id, StripeService::last_error(), true);
                    $response['message'] = 'The invoice could not be created: '.StripeService::last_error();
                    echo json_encode($response);
                    return;
                }

                $stripe_invoice_id = $draft['id'];

                $this->invoices_model->set_stripe_invoice($invoice_id, $stripe_invoice_id, $account_id, $customer_id, StripeService::livemode());
            }

            foreach ($items as $item) {

                /**
                 * A discounted line reaches Stripe as its gross rate plus a coupon,
                 * not as a reduced rate, so the client's PDF shows the rate agreed
                 * and the discount taken off it rather than a price nobody quoted.
                 * Refusing to continue when the coupon fails is deliberate: pushing
                 * the line without it would bill the full amount.
                 */
                $coupon_id = '';

                if ((int) $item['discount_cents'] > 0) {

                    $coupon = StripeService::create_invoice_coupon(
                        $account_id,
                        $invoice['currency'],
                        $item['discount_type'],
                        $item['discount_percent_bp'],
                        $item['discount_cents'],
                        $company_id,
                        $invoice_id.'-'.$item['id']
                    );

                    if (empty($coupon['id'])) {
                        $this->invoices_model->fail_finalize($invoice_id, 'Discount rejected: '.StripeService::last_error(), true);
                        $response['message'] = 'A line discount was rejected: '.StripeService::last_error();
                        echo json_encode($response);
                        return;
                    }

                    $coupon_id = $coupon['id'];
                }

                $line = StripeService::add_invoice_line(
                    $account_id,
                    $stripe_invoice_id,
                    $customer_id,
                    $invoice['currency'],
                    $item['item_description'],
                    $item['quantity_milli'],
                    $item['unit_amount_cents'],
                    $item['amount_cents'],
                    $coupon_id,
                    $company_id,
                    $invoice_id,
                    $item['id']
                );

                if (empty($line['id'])) {
                    $this->invoices_model->fail_finalize($invoice_id, 'Line rejected: '.StripeService::last_error(), true);
                    $response['message'] = 'A line item was rejected: '.StripeService::last_error();
                    echo json_encode($response);
                    return;
                }
            }

            $finalized = StripeService::finalize_invoice($account_id, $stripe_invoice_id, $company_id, $invoice_id);

            if (empty($finalized['id'])) {
                /**
                 * Left in Finalizing on purpose. Stripe may have finalized and
                 * emailed it, and a retry past the idempotency window would raise a
                 * second invoice against the same client.
                 */
                $this->invoices_model->fail_finalize($invoice_id, StripeService::last_error(), false);
                $response['message'] = 'This could not be confirmed with the payment service. Refresh in a moment before trying again.';
                echo json_encode($response);
                return;
            }

            /**
             * Deliberately not asking the payment provider to email this. It would
             * send its own message in its own voice, and the client would get two
             * for one invoice. Finalising is what mints the payment page and the
             * PDF; carrying the link to the client is this application's job.
             */
            $current = StripeService::retrieve_invoice($account_id, $stripe_invoice_id);
            $mirror  = empty($current) ? $finalized : $current;

            $this->invoices_model->apply_stripe_invoice($invoice_id, $mirror, 0);

            $this->email_invoice($invoice_id, $company_id, $mirror, false);

        } catch (\Throwable $e) {
            $this->invoices_model->fail_finalize($invoice_id, $e->getMessage(), false);
            error_log('[billing] send failed for invoice '.$invoice_id.': '.$e->getMessage());
            $response['message'] = 'This could not be confirmed with the payment service. Refresh in a moment before trying again.';
            echo json_encode($response);
            return;
        }

        $response['success'] = true;
        $response['message'] = 'Invoice sent';
        $response['invoice_id'] = $invoice_id;
        echo json_encode($response);
    }

    /** Voiding is final in Stripe; the local mirror follows the account, not the other way round. */
    public function void_invoiceAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $invoice_id = (int) ($this->post['invoice_id'] ?? 0);
        $invoice    = $this->invoices_model->get_invoice($invoice_id, $company_id);

        if (!is_array($invoice) || count($invoice) !== 1) {
            $response['message'] = 'That invoice could not be found';
            echo json_encode($response);
            return;
        }

        $invoice = $invoice[0];

        if (!in_array($invoice['invoice_status'], array('Open', 'Uncollectible'), true) || $invoice['stripe_invoice_id'] === null) {
            $response['message'] = 'Only a sent invoice can be voided';
            echo json_encode($response);
            return;
        }

        $voided = StripeService::void_invoice($invoice['stripe_account_id'], $invoice['stripe_invoice_id'], $company_id, $invoice_id);

        if (empty($voided['id'])) {
            $response['message'] = 'That invoice could not be voided: '.StripeService::last_error();
            echo json_encode($response);
            return;
        }

        $this->invoices_model->apply_stripe_invoice($invoice_id, $voided, 0);
        $this->time_entries_model->release_invoice($invoice_id, Session::get('company_id'), Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Invoice voided';
        echo json_encode($response);
    }

    /**
     * Resolve one invoice against Stripe. Returns a short description of what
     * happened, so both the single-invoice button and the sweep can report it.
     *
     * The fifteen minute grace before returning a stuck invoice to Draft is
     * deliberately generous: sending it back sooner risks a second invoice going
     * to the client, whereas waiting only inconveniences staff.
     */
    private function reconcile_invoice(array $invoice, $company_id): string
    {
        if ($invoice['stripe_invoice_id'] !== null) {

            $current = StripeService::retrieve_invoice($invoice['stripe_account_id'], $invoice['stripe_invoice_id']);

            if (empty($current)) {
                return 'unreachable';
            }

            $this->invoices_model->apply_stripe_invoice($invoice['id'], $current, 0);

            return 'synced';
        }

        $orphan = StripeService::find_orphan_invoice(
            $invoice['stripe_account_id'],
            $invoice['stripe_customer_id'],
            $company_id,
            $invoice['id'],
            strtotime($invoice['date_updated']) - 3600
        );

        if (!empty($orphan['id'])) {

            $this->invoices_model->set_stripe_invoice(
                $invoice['id'],
                $orphan['id'],
                $invoice['stripe_account_id'],
                (string) ($orphan['customer'] ?? $invoice['stripe_customer_id']),
                StripeService::livemode()
            );

            $this->invoices_model->apply_stripe_invoice($invoice['id'], $orphan, 0);

            return 'adopted';
        }

        if ((time() - strtotime($invoice['date_updated'])) < 900) {
            return 'waiting';
        }

        $this->invoices_model->fail_finalize($invoice['id'], 'Not sent - Stripe never received it', true);

        return 'returned to draft';
    }

    /** The Refresh button on an invoice that is stuck mid-send. */
    public function sync_invoiceAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $invoice    = $this->invoices_model->get_invoice((int) ($this->post['invoice_id'] ?? 0), $company_id);

        if (!is_array($invoice) || count($invoice) !== 1) {
            $response['message'] = 'That invoice could not be found';
            echo json_encode($response);
            return;
        }

        if ($invoice[0]['stripe_account_id'] === '') {
            $response['message'] = 'That invoice was never sent for payment';
            echo json_encode($response);
            return;
        }

        $outcome = $this->reconcile_invoice($invoice[0], $company_id);

        $messages = array(
            'synced'           => 'Checked with Stripe and brought up to date',
            'adopted'          => 'Found it at Stripe - it had been sent after all',
            'waiting'          => 'Stripe has not confirmed it yet. Try again in a few minutes.',
            'returned to draft' => 'Stripe never received it, so it is a draft again and safe to send',
            'unreachable'      => 'The payment service could not be reached: '.StripeService::last_error()
        );

        $response['success'] = $outcome !== 'unreachable';
        $response['message'] = $messages[$outcome] ?? $outcome;
        echo json_encode($response);
    }

    /**
     * Sweep every invoice this company has left in an unresolved state. Safe to run
     * repeatedly - each step is either an idempotent apply or a guarded update.
     */
    public function billing_reconcileAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $company_id = Session::get('company_id');
        $outcomes   = array();

        foreach ($this->invoices_model->stuck_finalizing($company_id, 120) as $invoice) {
            $outcome = $this->reconcile_invoice($invoice, $company_id);
            $outcomes[$outcome] = ($outcomes[$outcome] ?? 0) + 1;
        }

        $refreshed = 0;

        foreach ($this->invoices_model->stale_open($company_id, 21600) as $invoice) {

            $current = StripeService::retrieve_invoice($invoice['stripe_account_id'], $invoice['stripe_invoice_id']);

            if (!empty($current)) {
                $this->invoices_model->apply_stripe_invoice($invoice['id'], $current, 0);
                $refreshed++;
            }
        }

        $parts = array();

        foreach ($outcomes as $outcome => $count) {
            $parts[] = $count.' '.$outcome;
        }

        if ($refreshed > 0) {
            $parts[] = $refreshed.' refreshed';
        }

        $response['success'] = true;
        $response['message'] = count($parts) === 0 ? 'Everything is already up to date' : implode(', ', $parts);
        echo json_encode($response);
    }

    public function delete_invoiceAction(){

        $this->refuse_unless_company_admin();
        $this->refuse_unless_plan_allows_billing();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $invoice_id = (int) ($this->post['invoice_id'] ?? 0);
        $invoice    = $this->invoices_model->get_invoice($invoice_id, Session::get('company_id'));

        if (!is_array($invoice) || count($invoice) !== 1) {
            $response['message'] = 'That invoice could not be found';
            echo json_encode($response);
            return;
        }

        if (!in_array($invoice[0]['invoice_status'], array('Draft', 'Void'), true)) {
            $response['message'] = 'Only a draft or a voided invoice can be deleted. Void a sent invoice first.';
            echo json_encode($response);
            return;
        }

        if ($invoice[0]['invoice_status'] === 'Draft' && (string) $invoice[0]['stripe_invoice_id'] !== '') {
            if (!StripeService::delete_draft_invoice($invoice[0]['stripe_account_id'], $invoice[0]['stripe_invoice_id'])) {
                $response['message'] = 'The draft could not be removed from Stripe, so it was not deleted. Try again in a moment.';
                echo json_encode($response);
                return;
            }
        }

        $deleted = $this->invoices_model->delete_invoice($invoice_id, Session::get('company_id'), Session::get('user_id'));

        if ((int) $deleted !== 1) {
            $response['message'] = 'This invoice changed while you were deleting it. Reload the page and try again.';
            echo json_encode($response);
            return;
        }

        $this->time_entries_model->release_invoice($invoice_id, Session::get('company_id'), Session::get('user_id'));

        $response['success'] = true;
        $response['message'] = 'Invoice deleted';
        echo json_encode($response);
    }

    /**
     * One invoice the calling client is entitled to see, or null.
     *
     * Mirrors portal_evidence_row: prove the caller is a portal user, fetch the
     * record scoped to the company, then re-prove it belongs to this client. A
     * draft is excluded outright - it is staff work in progress that Stripe has
     * never sent, and may carry an internal memo.
     */
    private function portal_invoice_row($invoice_id, bool $read = false)
    {
        $client_id = $this->portal_client_id($read);

        if ($client_id === 0 || empty($invoice_id)) {
            return null;
        }

        $invoice = $this->invoices_model->get_invoice($invoice_id, Session::get('company_id'));

        if (!is_array($invoice) || count($invoice) !== 1) {
            return null;
        }

        if ((int) $invoice[0]['client_id'] !== $client_id) {
            return null;
        }

        if (in_array($invoice[0]['invoice_status'], array('Draft', 'Finalizing'), true)) {
            return null;
        }

        return $invoice[0];
    }

    /**
     * client_id comes from the session, never from POST: it is the whole of the
     * caller's entitlement, so accepting it as a parameter would let any signed-in
     * client name someone else's.
     */
    public function portal_invoicesAction(){

        $this->refuse_preview_unless_company_admin();

        $client_id = $this->portal_client_id(true);

        if ($client_id === 0) {
            echo json_encode(array());
            exit;
        }

        echo json_encode($this->invoices_model->portal_invoices($client_id, Session::get('company_id')));
    }

    /**
     * The hosted payment page, minted per click rather than carried in the list.
     * It is a capability URL - possession is authorisation - and Stripe has already
     * emailed this same link to this same client, so handing it to them after an
     * entitlement check widens nothing. Keeping it out of the list payload keeps
     * the blast radius at one invoice rather than all of them.
     */
    public function portal_invoice_urlAction(){

        $this->refuse_preview_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'That invoice could not be found'
        );

        $link_type = ($this->post['link_type'] ?? 'pay') === 'pdf' ? 'pdf' : 'pay';
        $invoice = $this->portal_invoice_row((int) ($this->post['invoice_id'] ?? 0), $link_type === 'pdf');

        if ($invoice === null) {
            echo json_encode($response);
            exit;
        }

        /**
         * Re-read from Stripe so a voided invoice cannot still be paid from a stale
         * local copy. The stored URL is the fallback when Stripe cannot be reached.
         */
        $current = StripeService::retrieve_invoice($invoice['stripe_account_id'], $invoice['stripe_invoice_id']);

        $url = $link_type === 'pdf'
            ? (string) ($current['invoice_pdf'] ?? $invoice['invoice_pdf_url'])
            : (string) ($current['hosted_invoice_url'] ?? $invoice['hosted_invoice_url']);

        if ($url === '') {
            $response['message'] = 'That invoice could not be opened';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'ok';
        $response['url'] = $url;
        echo json_encode($response);
    }

    /**
     * A user in this company that a company admin may edit, reset or remove.
     * Global admins are refused: a company admin who could change their email
     * and send a reset would take over the cross-tenant account.
     */
    /**
     * Tells the address an account is leaving that it was changed. Only the
     * old inbox hears it: the new one belongs to whoever made the change.
     */
    private function notify_email_change(array $existing, string $new_email): void
    {
        $old_email = html_entity_decode((string) ($existing['user_email'] ?? ''), ENT_QUOTES, 'UTF-8');

        if ($old_email === '' || mb_strtolower(trim($old_email)) === mb_strtolower(trim($new_email))) {
            return;
        }

        $this->notifications_model->send_email_changed(
            $old_email,
            html_entity_decode((string) ($existing['first_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
            $new_email
        );
    }

    private function editable_company_user($user_id): array
    {
        $rows = $this->user_model->get_company_user((int) $user_id, Session::get('company_id'));

        if (!is_array($rows) || count($rows) !== 1 || (int) $rows[0]['global_admin'] === 1) {
            echo json_encode(array(
                'success' => false,
                'message' => 'That user could not be found'
            ));
            exit;
        }

        return $rows[0];
    }

    /* --------------------------------------------------------------- reports */

    /**
     * A ready-made report for Preview or Download. Nothing is rendered in
     * this request: a stored copy that still matches the assessment comes
     * back as a short-lived url, otherwise a background Report job is queued
     * (or a matching one reused) and its job_id comes back for
     * report_job_status.
     */
    public function ready_report_downloadAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (Session::get('user_type') !== 'staff') {
            $response['message'] = 'That report is not available';
            echo json_encode($response);
            exit;
        }

        $report_type = (string) ($this->post['report_type'] ?? '');
        $spec = ReadyReports::spec($report_type);
        $scope = (string) ($this->post['scope'] ?? ($spec['scope'] ?? ''));
        $target_id = (int) ($this->post['id'] ?? ($this->post['target_id'] ?? 0));

        if ($spec === null || $scope !== $spec['scope'] || $scope !== 'assessment' || !$this->owns_assessment($target_id)) {
            $response['message'] = 'That report could not be found';
            echo json_encode($response);
            exit;
        }

        $preview = (string) ($this->post['preview'] ?? '') === '1';

        echo json_encode(ReportJobs::dispatch_report(
            (int) Session::get('company_id'),
            $target_id,
            $report_type,
            $preview ? 'pdf' : (string) ($this->post['format'] ?? 'pdf'),
            isset($this->post['detail']) ? (string) $this->post['detail'] : null,
            isset($this->post['appendices']) ? (string) $this->post['appendices'] !== '0' : null,
            (int) Session::get('user_id')
        ));
        exit;
    }

    /* ------------------------------------------------------ report workflow */

    /** Everything the Reports tab shows: document state, readiness, narratives, latest jobs and the catalog. */
    public function report_centerAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $analysis = $this->narrative_analysis($assessment_id);
        $company_id = (int) Session::get('company_id');
        $states = ReportStates::narrative_states($analysis, $company_id);
        $applied = ReportNarratives::apply($analysis, $company_id);

        $narratives = array(
            'total' => count($states),
            'approved' => 0,
            'draft' => 0,
            'stale' => 0,
            'missing' => 0,
            'rejected' => 0,
            'sections' => array()
        );

        foreach ($states as $state) {
            if ($state['state'] === 'current') {
                $narratives[strtolower((string) $state['narrative_status'])]++;
            } else {
                $narratives[$state['state']]++;
            }
            $narratives['sections'][] = array(
                'section_key' => $state['section_key'],
                'label' => $state['label'],
                'state' => $state['state'],
                'narrative_status' => $state['narrative_status'],
                'edited' => $state['edited'],
                'revised' => $state['revised'],
                'date_generated' => $state['generated'],
                'stale_reason' => $state['stale_reason']
            );
        }

        $readiness = array();
        foreach ($applied['readiness'] as $issue) {
            $readiness[] = array(
                'severity' => $issue[0],
                'message' => $issue[1]
            );
        }

        $jobs_model = new ReportJobsModel();
        $jobs = array(
            'narratives' => null,
            'package' => null
        );

        foreach (ReportJobs::TYPES as $job_type) {
            $rows = $jobs_model->latest_job($assessment_id, $company_id, $job_type);
            if (count($rows) === 1) {
                ReportJobs::nudge($rows[0]);
                $jobs[strtolower($job_type)] = ReportJobs::payload($rows[0]);
            }
        }

        $reports = array();
        foreach (ReadyReports::catalog_for('assessment') as $item) {
            $reports[] = array(
                'key' => $item['key'],
                'name' => $item['name'],
                'description' => $item['description'],
                'formats' => $item['formats']
            );
        }

        echo json_encode(array(
            'success' => true,
            'message' => 'ok',
            'state' => ReportStates::summary($analysis, $company_id, $states),
            'readiness' => $readiness,
            'narratives' => $narratives,
            'quality' => $this->narrative_quality($states, $applied['quality'] ?? array()),
            'jobs' => $jobs,
            'reports' => $reports,
            'ai_configured' => AiAssistant::configured()
        ));
        exit;
    }

    /**
     * Narrative quality for the Reports tab: the AI review's issues and the
     * deterministic rules issues in one shape, {counts:{High,Medium,Low},
     * categories, sources:{review, rules}, issues:[{severity, category,
     * section, field, description, refs, source}]}.
     */
    private function narrative_quality(array $states, array $rules): array
    {
        $review = array();

        if (isset($states['review']) && $states['review']['usable'] && is_array($states['review']['content'])) {
            $review = ReportQuality::review_issues($states['review']['content']);
        }

        $summary = ReportQuality::summary(array_merge($review, $rules));
        $summary['categories'] = (object) $summary['categories'];
        $summary['sources'] = array(
            'review' => ReportQuality::summary($review)['counts'],
            'rules' => ReportQuality::summary($rules)['counts']
        );

        return $summary;
    }

    /** Queue a Narratives or Package job; the work runs in the background worker. */
    public function report_job_startAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $this->refuse_unless_report_staff($assessment_id);

        $options = json_decode($this->input('options'), true);

        $result = ReportJobs::dispatch(
            (int) Session::get('company_id'),
            $assessment_id,
            $this->input('job_type'),
            is_array($options) ? $options : array(),
            (int) Session::get('user_id')
        );

        echo json_encode($result);
        exit;
    }

    /** A job's progress; a completed package carries a short-lived download link. */
    public function report_job_statusAction(){

        $job = $this->report_job((int) ($this->post['job_id'] ?? 0));
        ReportJobs::nudge($job);

        $response = array(
            'success' => true,
            'message' => 'ok',
            'job' => ReportJobs::payload($job)
        );

        if (in_array($job['job_type'], array(
            'Package',
            ReportJobs::REPORT
        ), true) && $job['job_status'] === 'Completed' && (string) $job['result_key'] !== '') {
            $response['download_url'] = S3Service::presigned_get_url($job['result_key'], ReportJobs::DOWNLOAD_TTL, (string) $job['result_name']);
        }

        echo json_encode($response);
        exit;
    }

    /** Stop a queued or running job; a running worker stops after its current step. */
    /** Stop the assessment's running job of a type (or, without a type, the job given by id). */
    public function report_job_cancelAction(){

        $model = new ReportJobsModel();
        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $job_type = $this->input('job_type');
        $job_id = (int) ($this->post['job_id'] ?? 0);

        if ($assessment_id > 0 && in_array($job_type, ReportJobs::TYPES, true)) {
            $this->refuse_unless_report_staff($assessment_id);
            $active = $model->active_job($assessment_id, (int) Session::get('company_id'), $job_type);

            if (count($active) === 0) {
                echo json_encode(array(
                    'success' => false,
                    'message' => 'Nothing is running'
                ));
                exit;
            }

            $job_id = (int) $active[0]['id'];
        }

        $job = $this->report_job($job_id);
        $cancelled = $model->cancel_job((int) $job['id'], (int) Session::get('company_id'));

        echo json_encode(array(
            'success' => $cancelled === 1,
            'message' => $cancelled === 1 ? 'ok' : 'That job has already finished'
        ));
        exit;
    }

    /** Move the reports to Draft, In Review or Final; Final needs every narrative section current and approved. */
    private function refuse_unless_report_staff(int $assessment_id): void
    {
        if (Session::get('user_type') !== 'staff' || !$this->owns_assessment($assessment_id)) {
            echo json_encode(array(
                'success' => false,
                'message' => 'That assessment could not be found'
            ));
            exit;
        }
    }

    private function report_job(int $job_id): array
    {
        $rows = (new ReportJobsModel())->get_job($job_id, Session::get('company_id'));

        if (Session::get('user_type') !== 'staff' || count($rows) !== 1 || !$this->owns_assessment((int) $rows[0]['assessment_id'])) {
            echo json_encode(array(
                'success' => false,
                'message' => 'That job could not be found'
            ));
            exit;
        }

        return $rows[0];
    }

    /* ---------------------------------------------------- report narratives */

    /** Every AI narrative section of an assessment with its state: missing, current or stale. */
    public function report_narrative_sectionsAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $analysis = $this->narrative_analysis($assessment_id);

        $rows = (new ReportNarrativesModel())->load_narratives($assessment_id, Session::get('company_id'));
        $states = ReportNarratives::states($analysis, $rows);
        $issues = $this->section_issues($analysis, $states);
        $sections = array();

        foreach ($states as $state) {
            $sections[] = $this->narrative_section($state, $issues);
        }

        echo json_encode(array(
            'success' => true,
            'message' => 'ok',
            'configured' => AiAssistant::configured(),
            'sections' => $sections
        ));
        exit;
    }

    /** Rewrite one section: queues a single-section Narratives job and returns its id for polling. */
    public function report_narrative_generateAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $section_key = $this->input('section_key');
        $this->narrative_analysis($assessment_id);
        $this->refuse_unless_ai_configured();

        echo json_encode(ReportJobs::dispatch(
            (int) Session::get('company_id'),
            $assessment_id,
            'Narratives',
            array(
                'mode' => 'sections',
                'sections' => array(
                    $section_key
                ),
                'revise' => 'none'
            ),
            (int) Session::get('user_id')
        ));
        exit;
    }

    /** Store an assessor's edit of a section; it must keep the generated shape. */
    public function report_narrative_saveAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $section_key = $this->input('section_key');
        $this->narrative_analysis($assessment_id);

        $state = $this->narrative_state($assessment_id, $section_key);

        if ($state === null || $state['state'] === 'missing') {
            echo json_encode(array(
                'success' => false,
                'message' => 'Generate this section before editing it'
            ));
            exit;
        }

        $content = json_decode($this->input('content'), true);
        $errors = is_array($content) ? ReportAI::shape_errors(ReportAI::kind($section_key), $content) : array(
            'The content is not valid JSON'
        );

        if (count($errors) > 0) {
            echo json_encode(array(
                'success' => false,
                'message' => 'The edited section does not have the expected shape: '.implode('; ', array_slice($errors, 0, 3))
            ));
            exit;
        }

        (new ReportNarrativesModel())->save_edit(
            $assessment_id,
            Session::get('company_id'),
            $section_key,
            json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            Session::get('user_id')
        );

        ReportStates::sync($assessment_id, (int) Session::get('company_id'), (int) Session::get('user_id'));

        echo json_encode(array(
            'success' => true,
            'message' => 'ok',
            'section' => $this->narrative_state($assessment_id, $section_key)
        ));
        exit;
    }

    /** Approve or reject a section, or send it back to draft. */
    public function report_narrative_statusAction(){

        $this->refuse_unless_company_admin();

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $section_key = $this->input('section_key');
        $narrative_status = $this->input('narrative_status');
        $this->narrative_analysis($assessment_id);

        if (!in_array($narrative_status, array(
            'Draft',
            'Approved',
            'Rejected'
        ), true)) {
            echo json_encode(array(
                'success' => false,
                'message' => 'Choose Draft, Approved or Rejected'
            ));
            exit;
        }

        $state = $this->narrative_state($assessment_id, $section_key);

        if ($state === null || $state['state'] === 'missing') {
            echo json_encode(array(
                'success' => false,
                'message' => 'Generate this section first'
            ));
            exit;
        }

        (new ReportNarrativesModel())->set_narrative_status(
            $assessment_id,
            Session::get('company_id'),
            $section_key,
            $narrative_status,
            Session::get('user_id')
        );

        ReportStates::sync($assessment_id, (int) Session::get('company_id'), (int) Session::get('user_id'));

        echo json_encode(array(
            'success' => true,
            'message' => 'ok',
            'section' => $this->narrative_state($assessment_id, $section_key)
        ));
        exit;
    }

    /** The analysis behind the narratives, refusing anyone but staff of the owning company. */
    private function narrative_analysis(int $assessment_id): array
    {
        $analysis = null;

        if (Session::get('user_type') === 'staff' && $this->owns_assessment($assessment_id)) {
            $analysis = (new ReportAnalysis($assessment_id, (int) Session::get('company_id')))->build();
        }

        if ($analysis === null) {
            echo json_encode(array(
                'success' => false,
                'message' => 'That assessment could not be found'
            ));
            exit;
        }

        return $analysis;
    }

    private function narrative_state(int $assessment_id, string $section_key): ?array
    {
        $analysis = (new ReportAnalysis($assessment_id, (int) Session::get('company_id')))->build();
        $rows = (new ReportNarrativesModel())->load_narratives($assessment_id, Session::get('company_id'));
        $states = ReportNarratives::states($analysis, $rows);

        return isset($states[$section_key]) ? $this->narrative_section($states[$section_key], $this->section_issues($analysis, $states)) : null;
    }

    /** Review and rules issues on the sections in use, for the review modal. */
    private function section_issues(array $analysis, array $states): array
    {
        return $this->narrative_quality($states, ReportQuality::check($analysis, ReportQuality::usable_sections($states)))['issues'];
    }

    private function narrative_section(array $state, array $issues): array
    {
        return array(
            'section_key' => $state['section_key'],
            'label' => $state['label'],
            'state' => $state['state'],
            'narrative_status' => $state['narrative_status'],
            'edited' => $state['edited'],
            'revised' => $state['revised'],
            'generated' => $state['generated'],
            'stale_reason' => $state['stale_reason'],
            'rejected' => $state['rejected'],
            'content' => $state['content'],
            'fields' => ReportNarratives::fields($state['kind']),
            'issues' => ReportQuality::for_section($issues, $state['section_key'])
        );
    }

    /* ------------------------------------------------------------------ poam */

    /** The POA&M register of an assessment, after a sync: records, framework rules, overview counts. */
    public function poam_listAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $this->refuse_unless_report_staff($assessment_id);

        echo json_encode($this->poam_register($assessment_id, false));
        exit;
    }

    /** POA&M counts by remediation priority for the assessment dashboard. */
    public function poam_summaryAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $this->refuse_unless_report_staff($assessment_id);

        echo json_encode(array(
            'success' => true,
            'priorities' => $this->poam_model->priority_summary($assessment_id, (int) Session::get('company_id'))
        ));
        exit;
    }

    /** One record with its milestones, evidence and history. */
    public function poam_item_loadAction(){

        $item = $this->poam_staff_item((int) ($this->post['item_id'] ?? 0));

        echo json_encode($this->poam_item_payload($item, false));
        exit;
    }

    /** Saves the posted management fields of an open record; Closed cannot be set here. */
    public function poam_item_saveAction(){

        $item = $this->poam_staff_item((int) ($this->post['item_id'] ?? 0));

        $this->poam_save($item, false);
    }

    /** Adds (no milestone_id) or updates a milestone of an open record. */
    public function poam_milestone_saveAction(){

        $item = $this->poam_staff_item((int) ($this->post['item_id'] ?? 0));

        $this->poam_milestone_save($item, false);
    }

    public function poam_milestone_deleteAction(){

        $milestone = $this->poam_model->get_milestone((int) ($this->post['milestone_id'] ?? 0), Session::get('company_id'));

        if (count($milestone) !== 1) {
            $this->poam_fail('That milestone could not be found');
        }

        $item = $this->poam_staff_item((int) $milestone[0]['poam_item_id']);

        $this->poam_milestone_delete($item, (int) $milestone[0]['id'], false);
    }

    /** Links a vault file of the assessment's client to a record as Progress or Closure evidence. */
    public function poam_evidence_linkAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item = $this->poam_staff_item((int) ($this->post['item_id'] ?? 0));
        $evidence_role = $this->input('evidence_role');

        if (!in_array($evidence_role, Poam::EVIDENCE_ROLES, true)) {
            $this->poam_fail('Choose whether this is progress or closure evidence');
        }

        $evidence = $this->poam_model->client_evidence((int) ($this->post['evidence_id'] ?? 0), $item['client_id'], Session::get('company_id'));

        if (count($evidence) !== 1) {
            $this->poam_fail('That evidence could not be found');
        }

        $link_id = $this->poam_model->link_evidence(
            (int) $item['id'],
            Session::get('company_id'),
            (int) $evidence[0]['id'],
            (string) $evidence[0]['evidence_title'],
            $evidence_role,
            (int) Session::get('user_id')
        );

        if ($link_id === false) {
            $this->poam_fail('This item is closed. Reopen it to make changes.');
        }

        $response['success'] = true;
        $response['message'] = 'Evidence linked';
        $response['link_id'] = $link_id;
        echo json_encode($response);
        exit;
    }

    public function poam_evidence_unlinkAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $link = $this->poam_model->get_evidence_link((int) ($this->post['link_id'] ?? 0), Session::get('company_id'));

        if (count($link) !== 1) {
            $this->poam_fail('That evidence link could not be found');
        }

        $this->poam_staff_item((int) $link[0]['poam_item_id']);

        if (!$this->poam_model->unlink_evidence((int) $link[0]['id'], Session::get('company_id'), (int) Session::get('user_id'))) {
            $this->poam_fail('This item is closed. Reopen it to make changes.');
        }

        $response['success'] = true;
        $response['message'] = 'Evidence removed';
        echo json_encode($response);
        exit;
    }

    /**
     * Confirms closure (staff only): a note, closure evidence or a stated
     * reason, and override_ack when the control is not recorded Implemented.
     */
    public function poam_item_closeAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item = $this->poam_staff_item((int) ($this->post['item_id'] ?? 0));
        $closure_note = $this->input('closure_note');
        $closure_reason = $this->input('closure_reason');
        $override = $this->input('override_ack') === '1';
        $control_result = $this->poam_model->control_result($item['assessment_id'], $item['source_ref']);

        $error = Poam::closure_error(
            (string) Session::get('user_type'),
            (string) $item['poam_status'],
            $closure_note,
            $this->poam_model->closure_evidence_count((int) $item['id'], Session::get('company_id')),
            $closure_reason,
            $override,
            $control_result
        );

        if ($error !== '') {
            $this->poam_fail($error);
        }

        if (mb_strlen($closure_note) > 10000 || mb_strlen($closure_reason) > 10000) {
            $this->poam_fail('The closure note is too long');
        }

        $closed = $this->poam_model->close_item(
            (int) $item['id'],
            Session::get('company_id'),
            $closure_note,
            $closure_reason,
            $control_result,
            $override && $control_result !== 'Implemented',
            (int) Session::get('user_id')
        );

        if (!$closed) {
            $this->poam_fail('This item is already closed');
        }

        $response['success'] = true;
        $response['message'] = 'Closure confirmed';
        echo json_encode($response);
        exit;
    }

    /** Reopens a closed record as a new record linked to it (staff only); a reason is required. */
    public function poam_item_reopenAction(){

        $this->refuse_unless_company_admin();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item = $this->poam_staff_item((int) ($this->post['item_id'] ?? 0));
        $reopen_note = $this->input('reopen_note');

        if ($item['poam_status'] !== 'Closed') {
            $this->poam_fail('Only a closed item can be reopened');
        }

        if ($reopen_note === '') {
            $this->poam_fail('Say why this item is being reopened');
        }

        $new = $this->poam_model->reopen_item((int) $item['id'], Session::get('company_id'), mb_substr($reopen_note, 0, 400), (int) Session::get('user_id'));

        if ($new === null) {
            $this->poam_fail('This control already has a newer item');
        }

        $response['success'] = true;
        $response['message'] = 'Reopened as '.$new['poam_ref'];
        $response['item_id'] = $new['id'];
        $response['poam_ref'] = $new['poam_ref'];
        echo json_encode($response);
        exit;
    }

    /** The change history of one record (item_id) or of the whole register (assessment_id). */
    public function poam_historyAction(){

        $item_id = (int) ($this->post['item_id'] ?? 0);
        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);

        if ($item_id > 0) {
            $item = $this->poam_staff_item($item_id);
            $assessment_id = (int) $item['assessment_id'];
        } else {
            $this->refuse_unless_report_staff($assessment_id);
        }

        echo json_encode(array(
            'success' => true,
            'message' => 'ok',
            'history' => $this->poam_history_rows($this->poam_model->load_history($item_id, $assessment_id, Session::get('company_id')))
        ));
        exit;
    }

    /**
     * The client's view of their own assessment's register. client_id comes
     * from the session; close and reopen are not offered.
     */
    public function portal_poam_listAction(){

        $assessment_id = (int) ($this->post['assessment_id'] ?? 0);
        $this->refuse_unless_poam_portal($assessment_id);

        if (!$this->portal_allows($assessment_id, array('client_view_poam', 'client_view_dashboard'), true)) {
            $this->poam_fail('That assessment could not be found');
        }

        echo json_encode($this->poam_register($assessment_id, true));
        exit;
    }

    public function portal_poam_item_loadAction(){

        $item = $this->poam_portal_item((int) ($this->post['item_id'] ?? 0), true);

        echo json_encode($this->poam_item_payload($item, true));
        exit;
    }

    /** A client may update owner, resources, progress status and comments; anything else is refused. */
    public function portal_poam_item_saveAction(){

        $item = $this->poam_portal_item((int) ($this->post['item_id'] ?? 0));

        $this->poam_save($item, true);
    }

    public function portal_poam_milestone_saveAction(){

        $item = $this->poam_portal_item((int) ($this->post['item_id'] ?? 0));

        $this->poam_milestone_save($item, true);
    }

    public function portal_poam_milestone_deleteAction(){

        $milestone = $this->poam_model->get_milestone((int) ($this->post['milestone_id'] ?? 0), Session::get('company_id'));

        if (count($milestone) !== 1) {
            $this->poam_fail('That milestone could not be found');
        }

        $item = $this->poam_portal_item((int) $milestone[0]['poam_item_id']);

        $this->poam_milestone_delete($item, (int) $milestone[0]['id'], true);
    }

    /**
     * A client links one of their own client's shared vault files to their
     * item. The role is always Progress whatever is posted; private files and
     * files of another client are refused.
     */
    public function portal_poam_evidence_linkAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $item_id = $this->poam_post_id('item_id');
        $evidence_id = $this->poam_post_id('evidence_id');

        if ($item_id === 0 || $evidence_id === 0) {
            $this->poam_fail('That evidence could not be found');
        }

        $item = $this->poam_portal_item($item_id);

        if ($item['poam_status'] === 'Closed') {
            $this->poam_fail('This item is closed. Reopen it to make changes.');
        }

        $evidence = $this->poam_model->client_evidence($evidence_id, (int) Session::get('client_id'), Session::get('company_id'));

        if (count($evidence) !== 1 || (int) $evidence[0]['evidence_private'] !== 0) {
            $this->poam_fail('That evidence could not be found');
        }

        $result = $this->poam_model->portal_link_evidence(
            (int) $item['id'],
            Session::get('company_id'),
            (int) $evidence[0]['id'],
            (string) $evidence[0]['evidence_title'],
            (int) Session::get('user_id')
        );

        if (!is_int($result)) {
            $this->poam_fail($result);
        }

        $response['success'] = true;
        $response['message'] = 'Evidence linked';
        $response['link_id'] = $result;
        echo json_encode($response);
        exit;
    }

    /** A client removes a Progress link they made on their own open item. */
    public function portal_poam_evidence_unlinkAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $link_id = $this->poam_post_id('link_id');

        if ($link_id === 0) {
            $this->poam_fail('That evidence link could not be found');
        }

        $link = $this->poam_model->get_evidence_link($link_id, Session::get('company_id'));

        if (count($link) !== 1) {
            $this->poam_fail('That evidence link could not be found');
        }

        $item = $this->poam_portal_item((int) $link[0]['poam_item_id']);

        if ($item['poam_status'] === 'Closed') {
            $this->poam_fail('This item is closed. Reopen it to make changes.');
        }

        if (!PoamModel::portal_may_unlink($link[0], (int) Session::get('user_id'))) {
            $this->poam_fail('That evidence link could not be found');
        }

        $result = $this->poam_model->portal_unlink_evidence((int) $link[0]['id'], Session::get('company_id'), (int) Session::get('user_id'));

        if ($result !== true) {
            $this->poam_fail($result);
        }

        $response['success'] = true;
        $response['message'] = 'Evidence removed';
        echo json_encode($response);
        exit;
    }

    private function poam_register(int $assessment_id, bool $portal): array
    {
        $company_id = (int) Session::get('company_id');
        $analysis = (new ReportAnalysis($assessment_id, $company_id))->build();

        if ($analysis === null) {
            $this->poam_fail('That assessment could not be found');
        }

        $analysis = ReportNarratives::apply($analysis, $company_id);
        $sync = Poam::sync($assessment_id, $company_id, 0, $analysis);

        if (isset($sync['error'])) {
            $this->poam_fail($sync['error']);
        }

        $rules = Poam::framework_rules((string) $analysis['assessment']['framework_key'], $analysis['definition']);
        $today = date('Y-m-d');
        $items = array();

        foreach ($this->poam_model->load_items($assessment_id, $company_id) as $row) {
            $item = Poam::present($row, $rules, $today);
            unset($item['source_hash']);
            $items[] = $item;
        }

        $overview = Poam::overview($items, $this->poam_model->load_milestones(0, $assessment_id, $company_id), $today);

        if ($portal) {
            $items = array_map(array(
                'PoamModel',
                'portal_item'
            ), $items);
        }

        return array(
            'success' => true,
            'message' => 'ok',
            'sync' => $sync,
            'rules' => array(
                'profile' => $rules['profile'],
                'framework_name' => $rules['framework_name'],
                'banner' => $rules['banner'],
                'statement' => $rules['statement'],
                'internal_only' => $rules['internal_only'],
                'closeout_days' => $rules['closeout_days']
            ),
            'overview' => array(
                'open' => $overview['open'],
                'closed' => $overview['closed'],
                'overdue' => $overview['overdue'],
                'unassigned' => $overview['unassigned'],
                'resolved' => $overview['resolved'],
                'upcoming_milestones' => count($overview['upcoming_milestones']),
                'overdue_milestones' => count($overview['overdue_milestones'])
            ),
            'statuses' => Poam::EDITABLE_STATUSES,
            'can_close' => !$portal,
            'items' => $items
        );
    }

    /** One record for the item modal; a portal user gets the PoamModel portal_* allow-lists only. */
    private function poam_item_payload(array $item, bool $portal): array
    {
        $company_id = (int) Session::get('company_id');
        $rules = Poam::framework_rules((string) $item['framework_key'], FrameworkLibrary::get((string) $item['framework_key']));
        $presented = Poam::present($item, $rules, date('Y-m-d'));
        unset($presented['source_hash']);

        if ($portal) {
            return array(
                'success' => true,
                'message' => 'ok',
                'item' => PoamModel::portal_item($presented),
                'milestones' => PoamModel::portal_milestones($this->poam_model->load_milestones((int) $item['id'], 0, $company_id)),
                'evidence' => PoamModel::portal_evidence($this->poam_model->load_evidence((int) $item['id'], 0, $company_id, false), (int) Session::get('user_id'), $item['poam_status'] !== 'Closed'),
                'history' => PoamModel::portal_history($this->poam_history_rows($this->poam_model->load_history((int) $item['id'], 0, $company_id))),
                'statuses' => Poam::EDITABLE_STATUSES,
                'milestone_statuses' => Poam::MILESTONE_STATUSES,
                'editable' => Poam::PORTAL_FIELDS,
                'can_close' => false,
                'can_reopen' => false
            );
        }

        return array(
            'success' => true,
            'message' => 'ok',
            'item' => $presented,
            'control_result' => $this->poam_model->control_result($item['assessment_id'], $item['source_ref']),
            'milestones' => $this->poam_model->load_milestones((int) $item['id'], 0, $company_id),
            'evidence' => $this->poam_model->load_evidence((int) $item['id'], 0, $company_id, true),
            'history' => $this->poam_history_rows($this->poam_model->load_history((int) $item['id'], 0, $company_id)),
            'statuses' => Poam::EDITABLE_STATUSES,
            'milestone_statuses' => Poam::MILESTONE_STATUSES,
            'editable' => array_keys(Poam::STAFF_FIELDS),
            'can_close' => $item['poam_status'] !== 'Closed',
            'can_reopen' => $item['poam_status'] === 'Closed'
        );
    }

    private function poam_history_rows(array $rows): array
    {
        $out = array();

        foreach ($rows as $row) {
            $row['field_label'] = Poam::label((string) $row['field_name']);
            $out[] = $row;
        }

        return $out;
    }

    /** Validates every posted management field (a portal user only PORTAL_FIELDS) and saves the record. */
    private function poam_save(array $item, bool $portal): void
    {
        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if ($item['poam_status'] === 'Closed') {
            $this->poam_fail('This item is closed. Reopen it to make changes.');
        }

        $today = date('Y-m-d');
        $values = array();

        foreach (array_keys(Poam::STAFF_FIELDS) as $field) {
            if (!array_key_exists($field, $this->post)) {
                $values[$field] = $item[$field];
                continue;
            }
            $clean = Poam::clean_field($field, $this->input($field), $today, $portal);
            if (isset($clean['error'])) {
                $this->poam_fail($clean['error']);
            }
            $values[$field] = $clean['value'];
        }

        $order = Poam::date_order_error($values['detection_date'], $values['scheduled_completion_date']);

        if ($order !== '') {
            $this->poam_fail($order);
        }

        $changed = $this->poam_model->save_item(
            (int) $item['id'],
            Session::get('company_id'),
            $values['owner_name'],
            $values['resources'],
            $values['detection_date'],
            $values['scheduled_completion_date'],
            $values['completion_date'],
            $values['poam_status'],
            $values['comments'],
            $values['weakness_override'],
            $values['action_override'],
            $values['priority_override'],
            $values['risk_rating'],
            $values['vendor_dependency'],
            $values['vendor_product'],
            $values['vendor_checkin_date'],
            $values['deviation_type'],
            $values['deviation_rationale'],
            'User',
            (int) Session::get('user_id'),
            $portal
        );

        if ($changed === false) {
            $this->poam_fail('This item is closed. Reopen it to make changes.');
        }

        $response['success'] = true;
        $response['message'] = $changed > 0 ? 'Saved' : 'No changes to save';
        $response['changed'] = $changed;
        echo json_encode($response);
        exit;
    }

    private function poam_milestone_save(array $item, bool $portal): void
    {
        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $clean = Poam::clean_milestone(
            $this->input('milestone_text'),
            $this->input('due_date'),
            $this->input('completed_date'),
            $this->input('milestone_status'),
            date('Y-m-d')
        );

        if (isset($clean['error'])) {
            $this->poam_fail($clean['error']);
        }

        $milestone_id = $this->poam_model->save_milestone(
            (int) $item['id'],
            Session::get('company_id'),
            (int) ($this->post['milestone_id'] ?? 0),
            $clean['milestone']['milestone_text'],
            $clean['milestone']['due_date'],
            $clean['milestone']['completed_date'],
            $clean['milestone']['milestone_status'],
            'User',
            (int) Session::get('user_id'),
            $portal
        );

        if ($milestone_id === false) {
            $this->poam_fail($item['poam_status'] === 'Closed' ? 'This item is closed. Reopen it to make changes.' : 'That milestone could not be found');
        }

        $response['success'] = true;
        $response['message'] = 'Milestone saved';
        $response['milestone_id'] = $milestone_id;
        echo json_encode($response);
        exit;
    }

    private function poam_milestone_delete(array $item, int $milestone_id, bool $portal): void
    {
        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (!$this->poam_model->delete_milestone($milestone_id, Session::get('company_id'), 'User', (int) Session::get('user_id'), $portal)) {
            $this->poam_fail($item['poam_status'] === 'Closed' ? 'This item is closed. Reopen it to make changes.' : 'That milestone could not be found');
        }

        $response['success'] = true;
        $response['message'] = 'Milestone removed';
        echo json_encode($response);
        exit;
    }

    /** A record of the signed-in company, for staff only. */
    private function poam_staff_item(int $item_id): array
    {
        $rows = $this->poam_model->get_item($item_id, Session::get('company_id'));

        if (Session::get('user_type') !== 'staff' || count($rows) !== 1) {
            $this->poam_fail('That item could not be found');
        }

        return $rows[0];
    }

    /** A record of the signed-in client's own assessments, for portal users only. */
    private function poam_portal_item(int $item_id, bool $read = false): array
    {
        $client_id = $this->portal_client_id($read);

        if ($client_id === 0) {
            $this->poam_fail('That item could not be found');
        }

        $rows = $this->poam_model->get_item($item_id, Session::get('company_id'));

        if (count($rows) !== 1 || !PoamModel::portal_owns($rows[0], 'portal', $client_id)) {
            $this->poam_fail('That item could not be found');
        }

        if (!$this->portal_allows((int) $rows[0]['assessment_id'], array($read ? 'client_view_poam' : 'client_edit_poam'), $read)) {
            $this->poam_fail($read ? 'That item could not be found' : 'Changing POA&M items is not turned on for you');
        }

        return $rows[0];
    }

    private function refuse_unless_poam_portal(int $assessment_id): void
    {
        $client_id = $this->portal_client_id(true);

        if ($client_id === 0) {
            $this->poam_fail('That assessment could not be found');
        }

        $assessment = $this->assessments_model->client_assessment($assessment_id, $client_id, Session::get('company_id'));

        if (!is_array($assessment) || count($assessment) !== 1) {
            $this->poam_fail('That assessment could not be found');
        }
    }

    /** A posted id: a positive whole number, otherwise 0. */
    private function poam_post_id(string $key): int
    {
        $value = $this->post[$key] ?? '';

        if (!is_string($value) && !is_int($value)) {
            return 0;
        }

        $value = trim((string) $value);

        if ($value === '' || !ctype_digit($value) || strlen($value) > 10) {
            return 0;
        }

        return (int) $value;
    }

    private function poam_fail(string $message): void
    {
        echo json_encode(array(
            'success' => false,
            'message' => $message
        ));
        exit;
    }

    /* ------------------------------------------------------------ assistant */

    public function ai_conversationsAction(){

        $ai_model = new AiModel();
        echo json_encode($ai_model->load_conversations(Session::get('user_id'), Session::get('company_id')));
        exit;
    }

    public function ai_historyAction(){

        $this->refuse_unless_ai_configured();

        $assistant = new AiAssistant();
        echo json_encode($assistant->history((int) ($this->post['conversation_id'] ?? 0)));
        exit;
    }

    public function ai_sendAction(){

        $this->refuse_unless_ai_configured();

        set_time_limit(600);

        $attachment_ids = array_filter(array_map('intval', explode(',', (string) ($this->post['attachment_ids'] ?? ''))));

        $assistant = new AiAssistant();
        $response = $assistant->send(
            (int) ($this->post['conversation_id'] ?? 0),
            $this->input('message'),
            $attachment_ids,
            $this->input('page_path')
        );

        echo json_encode($response);
        exit;
    }

    public function ai_resolveAction(){

        $this->refuse_unless_ai_configured();

        set_time_limit(600);

        $outcomes = json_decode($this->input('outcomes_json'), true);

        $assistant = new AiAssistant();
        $response = $assistant->resolve(
            (int) ($this->post['conversation_id'] ?? 0),
            ($this->post['confirmed'] ?? '') === '1',
            is_array($outcomes) ? $outcomes : array()
        );

        echo json_encode($response);
        exit;
    }

    public function ai_uploadAction(){

        $this->refuse_unless_ai_configured();

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        if (!isset($_FILES['ai_file']) || $_FILES['ai_file']['error'] !== UPLOAD_ERR_OK) {
            $response['message'] = 'Choose a file to attach';
            echo json_encode($response);
            exit;
        }

        if ($_FILES['ai_file']['size'] > 26214400) {
            $response['message'] = 'The file must be 25MB or smaller';
            echo json_encode($response);
            exit;
        }

        $allowed_extensions = array(
            'pdf',
            'png',
            'jpg',
            'jpeg',
            'gif',
            'webp',
            'docx',
            'xlsx',
            'txt',
            'csv',
            'md',
            'json',
            'xml',
            'log'
        );

        $file_name = basename((string) $_FILES['ai_file']['name']);
        $extension = strtolower((string) pathinfo($file_name, PATHINFO_EXTENSION));

        if (!in_array($extension, $allowed_extensions, true)) {
            $response['message'] = 'The assistant reads PDF, image, Word, Excel and text files';
            echo json_encode($response);
            exit;
        }

        try {
            $assistant = new AiAssistant();
            $response = $assistant->upload($_FILES['ai_file']['tmp_name'], $file_name, (int) $_FILES['ai_file']['size']);
        } catch (\Throwable $e) {
            error_log('[ai] upload failed: '.$e->getMessage());
            $response['message'] = 'That file could not be attached';
        }

        echo json_encode($response);
        exit;
    }

    /**
     * File a chat attachment or a generated report into a client's evidence
     * vault. Called by the browser once the person confirms, so the same client
     * and folder checks as the vault upload apply, and the portal is held to its
     * own client.
     */
    public function ai_file_evidenceAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $client_id = (int) ($this->post['client_id'] ?? 0);
        $folder_id = (int) ($this->post['folder_id'] ?? 0);
        $evidence_title = $this->input('evidence_title');
        $description = $this->input('description');

        if (Session::get('user_type') === 'portal') {
            $client_id = (int) Session::get('client_id');
        }

        if (!$this->owns_client($client_id)) {
            $response['message'] = 'That client could not be found';
            echo json_encode($response);
            exit;
        }

        if ($evidence_title === '') {
            $response['message'] = 'Evidence title is required';
            echo json_encode($response);
            exit;
        }

        if ($folder_id > 0) {

            $folder = $this->evidence_model->get_folder($folder_id, Session::get('company_id'));

            if (count($folder) !== 1 || (int) $folder[0]['client_id'] !== $client_id) {
                $response['message'] = 'That folder could not be found';
                echo json_encode($response);
                exit;
            }
        }

        $ai_model = new AiModel();
        $file = $ai_model->get_attachment((int) ($this->post['attachment_id'] ?? 0), Session::get('user_id'), Session::get('company_id'));

        if (count($file) !== 1 || empty($file[0]['file_key'])) {
            $response['message'] = 'That file could not be found';
            echo json_encode($response);
            exit;
        }

        $tmp_name = tempnam(sys_get_temp_dir(), 'aiev');

        if (!S3Service::get_private_to_file($file[0]['file_key'], $tmp_name)) {
            @unlink($tmp_name);
            $response['message'] = 'That file could not be read';
            echo json_encode($response);
            exit;
        }

        register_shutdown_function(function () use ($tmp_name) {
            @unlink($tmp_name);
        });

        $this->store_evidence_file(
            $client_id,
            $folder_id,
            $evidence_title,
            $description,
            $tmp_name,
            $file[0]['file_name'],
            (int) filesize($tmp_name)
        );
    }

    public function ai_file_urlAction(){

        $response = array(
            'success' => false,
            'message' => 'Something went wrong'
        );

        $ai_model = new AiModel();
        $file = $ai_model->get_attachment((int) ($this->post['attachment_id'] ?? 0), Session::get('user_id'), Session::get('company_id'));

        if (count($file) !== 1 || empty($file[0]['file_key'])) {
            $response['message'] = 'That file could not be found';
            echo json_encode($response);
            exit;
        }

        $url = S3Service::presigned_get_url($file[0]['file_key'], 300, $file[0]['file_name']);

        if ($url === '') {
            $response['message'] = 'That file could not be opened';
            echo json_encode($response);
            exit;
        }

        $response['success'] = true;
        $response['message'] = 'ok';
        $response['url'] = $url;
        echo json_encode($response);
        exit;
    }

    public function ai_panelAction(){

        Session::set('ai_panel_open', ($this->post['open'] ?? '') === '1' ? 1 : 0);

        $response = array(
            'success' => true,
            'message' => 'ok'
        );

        echo json_encode($response);
        exit;
    }

    private function refuse_unless_ai_configured(): void
    {
        if (AiAssistant::configured()) {
            return;
        }

        echo json_encode(array(
            'success' => false,
            'message' => 'The assistant is not set up yet'
        ));
        exit;
    }

    /** A link that is safe to put in an href: http or https only, never javascript: or data:. */
    private function is_web_url(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && preg_match('#^https?://#i', $url) === 1;
    }

    private function owns_client($client_id): bool
    {
        if (empty($client_id)) {
            return false;
        }

        $client = $this->clients_model->get_client($client_id, Session::get('company_id'));

        return is_array($client) && count($client) === 1;
    }


    private function clean_cell($value): string
    {
        return trim(mb_convert_encoding((string) $value, 'UTF-8', 'UTF-8'));
    }

}
