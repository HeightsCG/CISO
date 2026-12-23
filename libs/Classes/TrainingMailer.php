<?php
/**
 * The monthly Training email: one message per person per month, built from
 * the firm's Email Subject and Email Message settings, with a link to each
 * training sent to that person this month. Every message is kept in
 * training_email_log. It is handed to the mail service only in production
 * with training_email_live = 1 in app.ini; everywhere else it is logged only.
 */
class TrainingMailer
{
    const DEFAULT_BRAND = '#1F5FAD';

    const LINK_MARK = '%%TRAINING_LINK_PLACE%%';

    public static function live_enabled(): bool
    {
        $config = Main::get_config();
        $flag = (string) ($config['global']['training_email_live'] ?? '0');

        return $flag === '1' && Main::get_environment() === 'production';
    }

    public static function take_url(string $token): string
    {
        return Main::get_base_domain().'/training/take/token/'.$token;
    }

    private static function h(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    private static function brand(array $firm): array
    {
        $color = (string) ($firm['brand_color'] ?? '');
        $logo = (string) ($firm['logo_path'] ?? '');

        return array(
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : self::DEFAULT_BRAND,
            'logo' => preg_match('#^https://#', $logo) ? $logo : Main::get_base_domain().'/images/logo-light.png'
        );
    }

    /**
     * Builds the message for one person. $sends: that person's sends this
     * month (each with send_token, module_title, due_at). Returns
     * array(subject, html body).
     */
    public static function compose(array $settings, array $firm, array $client, array $person, array $sends, DateTimeImmutable $local): array
    {
        $brand = self::brand($firm);
        $zone = $local->getTimezone();
        $due = '';
        $titles = array();
        $links = '';

        foreach ($sends as $send) {
            if ($due === '' || $send['due_at'] < $due) {
                $due = (string) $send['due_at'];
            }
            $titles[] = (string) $send['module_title'];
            $links .= '<p style="margin:0 0 16px 0;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:15px;line-height:22px;">'
                .'<a href="'.self::h(self::take_url((string) $send['send_token'])).'" style="display:inline-block;padding:10px 18px;border-radius:8px;background:'.$brand['color'].';color:#FFFFFF;font-weight:600;text-decoration:none;">'.self::h((string) $send['module_title']).'</a></p>';
        }

        $name = trim((string) $person['person_name']);
        $values = array(
            'PERSON_NAME' => $name,
            'FIRST_NAME' => $name === '' ? '' : explode(' ', $name)[0],
            'MONTH_NAME' => $local->format('F'),
            'DUE_DATE' => $due === '' ? '' : (new DateTimeImmutable($due))->setTimezone($zone)->format('F j, Y'),
            'MODULE_TITLE' => implode(', ', $titles),
            'CLIENT_NAME' => (string) ($client['company_name'] ?? ''),
            'FIRM_NAME' => (string) ($firm['company_name'] ?? '')
        );
        $subject = trim(preg_replace('/\s+/', ' ', TrainingSettings::fill((string) $settings['email_subject'], $values)));
        $escaped = array();

        foreach ($values as $key => $value) {
            $escaped[$key] = self::h($value);
        }

        $escaped['TRAINING_LINK'] = self::LINK_MARK;
        $message = TrainingSettings::fill(self::h((string) $settings['email_message']), $escaped);
        $paragraphs = '';

        foreach (preg_split('/\n\s*\n/', str_replace("\r", '', $message)) as $block) {
            foreach (explode(self::LINK_MARK, trim($block)) as $i => $part) {
                if ($i > 0) {
                    $paragraphs .= $links;
                }
                if (trim($part) !== '') {
                    $paragraphs .= '<p style="margin:0 0 16px 0;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:15px;line-height:22px;color:#1B2631;">'.nl2br(trim($part)).'</p>';
                }
            }
        }

        if (strpos($message, self::LINK_MARK) === false) {
            $paragraphs .= $links;
        }

        $notifications = new Notifications();
        $content = $notifications->clean_template('training_monthly', array(
            'brand_color' => $brand['color'],
            'firm_name' => self::h((string) ($firm['company_name'] ?? '')),
            'message' => $paragraphs
        ));
        $body = $notifications->clean_template('master', array(
            'content' => $content,
            'subject' => self::h($subject),
            'preheader' => self::h('Your '.$local->format('F').' training'),
            'footnote' => self::h('Questions about your training? Contact '.($firm['company_name'] ?? 'your administrator').'.'),
            'site_name' => self::h(Main::site_name()),
            'logo_url' => self::h($brand['logo']),
            'year' => date('Y')
        ));

        return array($subject, $body);
    }

    /** Logs the message and, when live, hands it to the mail service. Returns the log id, or 0 when live delivery failed. */
    public static function send(int $company_id, int $client_id, array $person, string $calendar_month, string $subject, string $body, string $when): int
    {
        $sends = new TrainingSendsModel();
        $log_id = $sends->log_email($company_id, $client_id, (int) $person['id'], $calendar_month, (string) $person['email'], $subject, $body, 'Logged', self::live_enabled() ? '' : 'Logged only. Training email is not live here.', $when);

        if ($log_id > 0 && self::live_enabled()) {
            $sent = (bool) (new Notifications())->send_email(array(
                array(
                    'email' => (string) $person['email'],
                    'name' => (string) $person['person_name']
                )
            ), 0, $subject, $body);
            $sends->set_delivery($company_id, $log_id, $sent ? 'Sent' : 'Failed', $sent ? '' : 'The mail service did not accept the message.');

            if (!$sent) {
                return 0;
            }
        }

        return $log_id;
    }
}
