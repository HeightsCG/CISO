<?php
/**
 * The only way training email leaves the app. Every message is written to a
 * log first (training_email_log for the monthly email, training_history for
 * invites) and is delivered only when app.ini [global] training_email_live = 1
 * AND the environment is production. Anywhere else it stays Logged, so a
 * test or a development run can never reach a real inbox.
 */
class TrainingMailer
{
    const DEFAULT_BRAND = '#1F5FAD';

    const LIST_MARK = '%%TRAINING_LIST_PLACE%%';

    private $training;

    private $schedule;

    private $learners = null;

    public function __construct(?TrainingModel $training = null, ?TrainingScheduleModel $schedule = null)
    {
        $this->training = $training ?? new TrainingModel();
        $this->schedule = $schedule ?? new TrainingScheduleModel();
    }

    private function learners_model(): TrainingLearnersModel
    {
        if ($this->learners === null) {
            $this->learners = new TrainingLearnersModel();
        }

        return $this->learners;
    }

    public static function live_enabled(): bool
    {
        $config = Main::get_config();
        $flag = (string) ($config['global']['training_email_live'] ?? '0');

        return $flag === '1' && Main::get_environment() === 'production';
    }

    public static function app_url(): string
    {
        $config = Main::get_config();
        $env = (string) Main::get_environment();
        $base = rtrim((string) ($config[$env]['app_url'] ?? ''), '/');

        return $base !== '' ? $base : Main::get_base_domain();
    }

    public static function assignment_url(int $assignment_id, string $kind): string
    {
        if ($kind === 'Certificate') {
            return self::app_url().'/training/my';
        }

        return self::app_url().'/training/take/id/'.$assignment_id;
    }

    private static function h(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /** Replaces {{FIELD}} placeholders; unknown ones stay as typed. */
    private static function fill(string $text, array $values): string
    {
        return preg_replace_callback('/\{\{([A-Z_]+)\}\}/', function ($m) use ($values) {
            return array_key_exists($m[1], $values) ? (string) $values[$m[1]] : $m[0];
        }, $text);
    }

    private function brand(array $firm): array
    {
        $color = (string) ($firm['brand_color'] ?? '');
        $logo = (string) ($firm['logo_path'] ?? '');

        return array(
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : self::DEFAULT_BRAND,
            'logo' => preg_match('#^https://#', $logo) ? $logo : self::app_url().'/images/logo-light.png'
        );
    }

    /** The full message inside the shared master template, with the firm's logo. */
    private function wrap(string $subject, string $preheader, string $footnote, string $content, array $brand): string
    {
        $shell = array(
            'content' => $content,
            'subject' => self::h($subject),
            'preheader' => self::h($preheader),
            'footnote' => self::h($footnote),
            'site_name' => self::h(Main::site_name()),
            'logo_url' => self::h($brand['logo']),
            'year' => date('Y')
        );

        return (new Notifications())->clean_template('master', $shell);
    }

    private function local_date(string $stored, DateTimeZone $zone): string
    {
        $moment = new DateTimeImmutable($stored, new DateTimeZone(date_default_timezone_get()));

        return $moment->setTimezone($zone)->format('F j, Y');
    }

    /** A Set Your Password link for a Learner account that has never set one; '' otherwise. */
    private function password_link(int $company_id, array $learner): string
    {
        $user_id = (int) ($learner['user_id'] ?? 0);

        if ($user_id <= 0 || !$this->schedule->account_needs_password($company_id, $user_id)) {
            return '';
        }

        $raw = $this->learners_model()->issue_invite_token($company_id, $user_id, false, 0);

        return $raw === '' ? '' : TrainingLearnersModel::invite_url($raw);
    }

    /**
     * Builds and logs one learner's monthly email, then delivers it when live.
     * Returns the log id, or 0 when the learner already has this month's email.
     * $program is the learner's earliest-started active program; its settings
     * give the subject and message.
     */
    public function monthly(int $company_id, array $learner, string $calendar_month, array $items, array $program, DateTimeImmutable $local): int
    {
        if ($this->schedule->has_email_log($company_id, (int) $learner['id'], $calendar_month)) {
            return 0;
        }

        $zone = $local->getTimezone();
        $settings = $this->training->settings_values($company_id, (int) $program['id']);
        $firm = $this->training->get_firm($company_id) ?? array();
        $client = $this->training->get_client((int) $learner['client_id'], $company_id) ?? array();
        $brand = $this->brand($firm);
        $due = '';
        $ids = array();
        $rows = '';

        foreach ($items as $item) {
            $ids[] = (int) $item['id'];
            if ((int) $item['is_new'] === 1 && ($due === '' || $item['due_at'] < $due)) {
                $due = (string) $item['due_at'];
            }
            $title = trim((string) $item['item_title']);
            if ($title === '') {
                $title = $item['assignment_kind'] === 'Certificate' ? 'Certificate' : 'Training';
            }
            $state = (int) $item['is_new'] === 1 ? 'Due '.$this->local_date((string) $item['due_at'], $zone) : 'Overdue since '.$this->local_date((string) $item['due_at'], $zone);
            $rows .= '<tr><td style="padding:10px 0;border-bottom:1px solid #E3E8EE;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:14px;line-height:20px;color:#1B2631;">'
                .'<a href="'.self::h(self::assignment_url((int) $item['id'], (string) $item['assignment_kind'])).'" style="color:'.$brand['color'].';font-weight:600;text-decoration:none;">'.self::h($title).'</a><br>'
                .'<span style="font-size:12px;color:'.((int) $item['is_new'] === 1 ? '#55636F' : '#B3261E').';">'.self::h($item['program_title'].' · '.$state).'</span>'
                .'</td></tr>';
        }

        $list = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 8px 0;">'.$rows.'</table>';
        $due_text = $due !== '' ? $this->local_date($due, $zone) : $local->format('F j, Y');
        $values = array(
            'FIRST_NAME' => (string) $learner['first_name'],
            'MONTH_NAME' => $local->format('F'),
            'DUE_DATE' => $due_text,
            'FIRM_NAME' => (string) ($firm['company_name'] ?? ''),
            'COMPANY_NAME' => (string) ($client['company_name'] ?? ($firm['company_name'] ?? ''))
        );
        $subject = trim(preg_replace('/\s+/', ' ', self::fill((string) ($settings['email_subject'] ?? ''), $values)));
        $escaped = array();

        foreach ($values as $key => $value) {
            $escaped[$key] = self::h($value);
        }

        $escaped['TRAINING_LIST'] = self::LIST_MARK;
        $message = self::fill(self::h((string) ($settings['email_message'] ?? '')), $escaped);
        $paragraphs = '';

        foreach (preg_split('/\n\s*\n/', str_replace("\r", '', $message)) as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            if (strpos($block, self::LIST_MARK) !== false) {
                foreach (explode(self::LIST_MARK, $block) as $i => $part) {
                    if ($i > 0) {
                        $paragraphs .= $list;
                    }
                    if (trim($part) !== '') {
                        $paragraphs .= '<p style="margin:0 0 16px 0;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:15px;line-height:22px;color:#1B2631;">'.nl2br(trim($part)).'</p>';
                    }
                }
                continue;
            }
            $paragraphs .= '<p style="margin:0 0 16px 0;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:15px;line-height:22px;color:#1B2631;">'.nl2br($block).'</p>';
        }

        if (strpos($message, self::LIST_MARK) === false) {
            $paragraphs .= $list;
        }

        $password_url = $this->password_link($company_id, $learner);
        $password = $password_url === '' ? '' : '<p style="margin:16px 0 0 0;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:14px;line-height:20px;color:#1B2631;">First time here? <a href="'.self::h($password_url).'" style="color:'.$brand['color'].';font-weight:600;">Set Your Password</a> (the link works for '.TrainingLearnersModel::INVITE_DAYS.' days).</p>';
        $content = (new Notifications())->clean_template('training_monthly', array(
            'brand_color' => $brand['color'],
            'firm_name' => self::h((string) ($firm['company_name'] ?? '')),
            'message' => $paragraphs,
            'password' => $password
        ));
        $body = $this->wrap($subject, count($items).' training '.(count($items) === 1 ? 'item' : 'items').' for '.$local->format('F'), 'Each link opens after you sign in. Questions about your training? Contact '.($firm['company_name'] ?? 'your administrator').'.', $content, $brand);
        $log_id = $this->schedule->insert_email_log(array(
            'company_id' => $company_id,
            'client_id' => (int) $learner['client_id'],
            'learner_id' => (int) $learner['id'],
            'calendar_month' => $calendar_month,
            'to_email' => (string) $learner['email'],
            'subject' => mb_substr($subject, 0, 300),
            'body' => self::redact($body, $password_url),
            'assignment_ids' => json_encode($ids),
            'delivery_status' => 'Logged',
            'delivery_note' => self::live_enabled() ? '' : 'Logged only. Training email is not live here.',
            'date_created' => TrainingScheduler::db_time($local)
        ));

        if ($log_id === 0) {
            return 0;
        }

        if (self::live_enabled()) {
            $sent = $this->deliver((string) $learner['email'], trim($learner['first_name'].' '.$learner['last_name']), $subject, $body);
            $this->schedule->set_delivery($company_id, $log_id, $sent ? 'Sent' : 'Failed', $sent ? '' : 'The mail service did not accept the message.');
        }

        return $log_id;
    }

    /**
     * An invite for a learner with a Learner sign-in: a new password link
     * (C's new_invite), logged in the learner's history and delivered only
     * when live. Returns array(error, invite_url).
     */
    public function invite(int $company_id, int $learner_id, bool $is_firm_admin, string $reason, int $by): array
    {
        $learners = $this->learners_model();
        $learner = $learners->get_learner($learner_id, $company_id);

        if ($learner === null) {
            return array('Learner not found.', '');
        }

        list($error, $raw) = $learners->new_invite($company_id, $learner_id, $is_firm_admin, $reason, $by);

        if ($error !== '') {
            return array($error, '');
        }

        $url = TrainingLearnersModel::invite_url($raw);
        $firm = $this->training->get_firm($company_id) ?? array();
        $brand = $this->brand($firm);
        $firm_name = (string) ($firm['company_name'] ?? '');
        $subject = 'Your Training Sign-In From '.$firm_name;
        $content = (new Notifications())->clean_template('training_monthly', array(
            'brand_color' => $brand['color'],
            'firm_name' => self::h($firm_name),
            'message' => '<p style="margin:0 0 16px 0;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:15px;line-height:22px;color:#1B2631;">Hello '.self::h((string) $learner['first_name']).',</p>'
                .'<p style="margin:0 0 16px 0;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:15px;line-height:22px;color:#1B2631;">'.self::h($firm_name).' has set up training for you. Choose a password to sign in.</p>'
                .'<p style="margin:0 0 16px 0;"><a href="'.self::h($url).'" style="display:inline-block;padding:10px 20px;background-color:'.$brand['color'].';color:#FFFFFF;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:15px;font-weight:600;text-decoration:none;border-radius:999px;">Set Your Password</a></p>',
            'password' => ''
        ));
        $body = $this->wrap($subject, 'Choose a password to start your training.', 'The link works for '.TrainingLearnersModel::INVITE_DAYS.' days. Not expecting this? You can ignore it.', $content, $brand);
        $live = self::live_enabled();
        $sent = $live ? $this->deliver((string) $learner['email'], trim($learner['first_name'].' '.$learner['last_name']), $subject, $body) : false;
        $this->training->history($company_id, (int) $learner['client_id'], 'learner', $learner_id, 'Invite Email '.($live ? ($sent ? 'Sent' : 'Failed') : 'Logged'), array(
            'to_email' => (string) $learner['email'],
            'subject' => $subject,
            'delivery_status' => $live ? ($sent ? 'Sent' : 'Failed') : 'Logged'
        ), $by);

        return array('', $url);
    }

    /** The message as stored: the set-password link (a live sign-in secret) is replaced with a label. */
    public static function redact(string $body, string $password_url): string
    {
        if ($password_url === '') {
            return $body;
        }

        return str_replace(array(self::h($password_url), $password_url), '[Set Password Link]', $body);
    }

    /** Hands a message to the app's mail service. Reached only when live_enabled() is true. */
    private function deliver(string $to_email, string $to_name, string $subject, string $body): bool
    {
        if (!self::live_enabled()) {
            return false;
        }

        return (bool) (new Notifications())->send_email(array(
            array(
                'email' => $to_email,
                'name' => $to_name
            )
        ), 0, $subject, $body);
    }
}
