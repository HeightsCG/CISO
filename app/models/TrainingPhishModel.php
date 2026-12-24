<?php
/**
 * Simulated phishing: reusable email templates, the monthly tests sent to a
 * client from its assigned campaign (TrainingPhishCampaignsModel), and one
 * target row per person that records what they did (opened, clicked, entered
 * credentials, was taught). A test snapshots the template's send fields so
 * later edits never rewrite history, and no password a person types is ever
 * stored: only that an entry happened. Every method is scoped by the firm.
 */
class TrainingPhishModel extends Model
{
    const MAX_BODY = 20000;

    const LURE_KINDS = array('Link Click', 'Credential Capture');

    /** Shown after a failed test until the firm saves its own message. */
    const DEFAULT_MESSAGE = "Before you click a link in an email, check the sender's address and ask yourself if you were expecting the message. If you are not sure, contact the sender another way.";

    /** Short lessons played on the "you failed" page. To add one, add its file and a line here; next_video() rotates whatever is listed. */
    const FAIL_VIDEOS = array(
        array('src' => '/videos/phishing/01-Check-the-Sender.mp4', 'title' => 'Check the Sender'),
        array('src' => '/videos/phishing/02-Resist-the-Rush.mp4', 'title' => 'Resist the Rush'),
        array('src' => '/videos/phishing/03-Verify-Shared-Files.mp4', 'title' => 'Verify Shared Files')
    );

    /**
     * The next lesson for a person, from any list of videos and the ones they were shown before (oldest first).
     * The least shown comes next, then the one shown longest ago, so every video is seen before a repeat and
     * a video added to the list is picked up by everyone.
     */
    public static function next_video(array $videos, array $shown): array
    {
        $counts = array_count_values($shown);
        $last = array_flip($shown);
        $next = null;
        $best = array();

        foreach ($videos as $video) {
            $rank = array(
                $counts[$video['src']] ?? 0,
                $last[$video['src']] ?? -1
            );

            if ($next === null || $rank < $best) {
                $next = $video;
                $best = $rank;
            }
        }

        return $next;
    }

    const ALLOWED_HTML = array(
        'p' => array('style', 'align'),
        'br' => array(),
        'div' => array('style', 'align'),
        'span' => array('style'),
        'strong' => array('style'),
        'b' => array('style'),
        'em' => array('style'),
        'i' => array('style'),
        'u' => array('style'),
        'small' => array('style'),
        'ul' => array('style'),
        'ol' => array('style'),
        'li' => array('style'),
        'h1' => array('style'),
        'h2' => array('style'),
        'h3' => array('style'),
        'h4' => array('style'),
        'blockquote' => array('style'),
        'hr' => array('style'),
        'a' => array('href', 'target', 'rel', 'style'),
        'img' => array('src', 'alt', 'width', 'height', 'style'),
        'table' => array('style', 'width', 'height', 'align', 'bgcolor', 'background', 'cellpadding', 'cellspacing', 'border', 'role'),
        'thead' => array('style'),
        'tbody' => array('style'),
        'tfoot' => array('style'),
        'tr' => array('style', 'align', 'valign', 'bgcolor', 'height'),
        'td' => array('style', 'width', 'height', 'align', 'valign', 'bgcolor', 'background', 'colspan', 'rowspan'),
        'th' => array('style', 'width', 'height', 'align', 'valign', 'bgcolor', 'background', 'colspan', 'rowspan'),
        'center' => array()
    );

    private static $ready = null;

    /** Keeps only safe formatting tags and attributes from the email editor; drops scripts, event handlers and unsafe URLs. */
    public static function sanitize_html(string $html): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        return trim(self::render_clean($doc));
    }

    private static function render_clean(DOMNode $node): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $out .= htmlspecialchars($child->nodeValue, ENT_QUOTES, 'UTF-8');
                continue;
            }

            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $tag = strtolower($child->nodeName);
            $inner = self::render_clean($child);

            if (!array_key_exists($tag, self::ALLOWED_HTML)) {
                if ($tag !== 'script' && $tag !== 'style') {
                    $out .= $inner;
                }
                continue;
            }

            $attrs = '';

            foreach (self::ALLOWED_HTML[$tag] as $name) {
                if (!$child->hasAttribute($name)) {
                    continue;
                }

                $value = trim($child->getAttribute($name));

                if (($name === 'href' || $name === 'src' || $name === 'background') && !self::safe_url($value)) {
                    continue;
                }

                if (($name === 'width' || $name === 'height') && !preg_match('/^\d+%?$/', $value)) {
                    continue;
                }

                if (($name === 'cellpadding' || $name === 'cellspacing' || $name === 'border' || $name === 'colspan' || $name === 'rowspan') && !ctype_digit($value)) {
                    continue;
                }

                if (($name === 'align' || $name === 'valign') && !in_array(strtolower($value), array('left', 'right', 'center', 'justify', 'top', 'middle', 'bottom'), true)) {
                    continue;
                }

                if ($name === 'bgcolor' && !preg_match('/^#?[0-9a-z]+$/i', $value)) {
                    continue;
                }

                if ($name === 'role' && strtolower($value) !== 'presentation') {
                    continue;
                }

                if ($name === 'style' && !self::safe_style($value)) {
                    continue;
                }

                $attrs .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES, 'UTF-8').'"';
            }

            if ($tag === 'img') {
                if (strpos($attrs, ' src=') !== false) {
                    $out .= '<img'.$attrs.'>';
                }
            } elseif ($tag === 'br') {
                $out .= '<br>';
            } else {
                $out .= '<'.$tag.$attrs.'>'.$inner.'</'.$tag.'>';
            }
        }

        return $out;
    }

    private static function safe_url(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        if (strpos($url, '%%PHISH_LINK%%') !== false || strpos($url, '{{') !== false) {
            return true;
        }

        if ($url[0] === '#') {
            return true;
        }

        return (bool) preg_match('#^(https?:|mailto:)#i', $url);
    }

    /** Inline CSS from the email editor: allows normal declarations, blocks script-bearing ones. */
    private static function safe_style(string $style): bool
    {
        if ($style === '') {
            return true;
        }

        if (preg_match('/expression\s*\(|javascript:|vbscript:|behaviou?r\s*:|@import|-moz-binding|binding\s*:/i', $style)) {
            return false;
        }

        $urls = array();
        preg_match_all('/url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)/i', $style, $urls);

        foreach ($urls[1] as $url) {
            if (!self::safe_url(trim($url))) {
                return false;
            }
        }

        return (bool) preg_match('/^[a-z0-9 :;%#().,\-_\/\'"!]*$/i', $style);
    }

    /** Whether the database has the phishing tables this code writes. */
    public static function phish_ready(): bool
    {
        if (self::$ready === null) {
            $model = new self();
            $rows = $model->select("SELECT COUNT(*) AS found FROM information_schema.tables
                                    WHERE table_schema = DATABASE() and table_name IN ('training_phish_templates', 'training_phish_campaigns', 'training_phish_campaign_months',
                                                                                         'training_phish_assignments', 'training_phish_tests', 'training_phish_targets')");
            self::$ready = (int) ($rows[0]['found'] ?? 0) === 6;
        }

        return self::$ready;
    }

    /* ---------------------------------------------------------- templates */

    /** The firm's standard follow-up to every failed test: module_id (0 when none) and message. */
    public function settings(int $company_id): array
    {
        $values = array(
            'module_id' => 0,
            'message' => self::DEFAULT_MESSAGE
        );
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT setting_key, setting_value
                FROM training_settings
                WHERE company_id = :company_id and client_id = 0 and setting_key IN ('phish_module_id', 'phish_message')";

        foreach (parent::select($sql, $where) as $row) {
            if ($row['setting_key'] === 'phish_module_id') {
                $values['module_id'] = (int) json_decode((string) $row['setting_value'], true);
            } else {
                $values['message'] = (string) json_decode((string) $row['setting_value'], true);
            }
        }

        return $values;
    }

    public function save_settings(int $company_id, int $module_id, string $message, int $by): void
    {
        $values = array(
            'phish_module_id' => $module_id,
            'phish_message' => $message
        );

        foreach ($values as $key => $value) {
            $params = array(
                'company_id' => $company_id,
                'setting_key' => $key,
                'setting_value' => json_encode($value),
                'updated_by' => $by,
                'date_updated' => TrainingModel::now()
            );
            $sql = "INSERT INTO training_settings (company_id, client_id, setting_key, setting_value, updated_by, date_updated)
                    VALUES (:company_id, 0, :setting_key, :setting_value, :updated_by, :date_updated)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), date_updated = VALUES(date_updated)";
            parent::sql($sql, $params);
        }
    }

    /** Templates for the Phishing tab. */
    public function templates(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT t.id, t.template_name, t.template_description, t.sender_name, t.sender_email, t.email_subject, t.template_status
                FROM training_phish_templates t
                WHERE t.company_id = :company_id and t.deleted = 0
                ORDER BY t.template_name, t.id";

        return parent::select($sql, $where);
    }

    /** Only the Published templates, in name order, for picking into a campaign. */
    public function published_templates(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT t.id, t.template_name
                FROM training_phish_templates t
                WHERE t.company_id = :company_id and t.deleted = 0 and t.template_status = 'Published'
                ORDER BY t.template_name, t.id";

        return parent::select($sql, $where);
    }

    /** Sets one template's status to Draft or Published. */
    public function set_template_status(int $company_id, int $template_id, string $status): void
    {
        $data = array(
            'template_status' => $status === 'Published' ? 'Published' : 'Draft',
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $template_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_templates', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function get_template(int $template_id, int $company_id)
    {
        $where = array(
            'id' => $template_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_phish_templates WHERE id = :id and company_id = :company_id and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function create_template(int $company_id, array $fields, int $by): int
    {
        $data = array_merge(array(
            'teachable_html' => ''
        ), $fields, array(
            'company_id' => $company_id,
            'created_by' => $by,
            'deleted' => 0,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        ));

        return (int) parent::insert('training_phish_templates', $data);
    }

    public function save_template(int $company_id, int $template_id, array $fields): void
    {
        $data = array_merge($fields, array(
            'date_updated' => TrainingModel::now()
        ));
        $where = array(
            'id' => $template_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_templates', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function delete_template(int $company_id, int $template_id): void
    {
        $data = array(
            'deleted' => 1,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $template_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_templates', $data, 'id = :id and company_id = :company_id', $where);
    }

    /* -------------------------------------------------------------- tests */

    /** The test of one assignment month, or null when it has not started. */
    public function month_test(int $company_id, int $assignment_id, int $month_number)
    {
        $where = array(
            'company_id' => $company_id,
            'phish_assignment_id' => $assignment_id,
            'month_number' => $month_number
        );
        $sql = "SELECT * FROM training_phish_tests
                WHERE company_id = :company_id and phish_assignment_id = :phish_assignment_id and month_number = :month_number";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Starts one month's test, snapshotting the template so later edits do not change it. */
    public function create_test(int $company_id, int $client_id, int $assignment_id, int $month_number, string $calendar_month, array $template, $provider, string $started_at): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'phish_assignment_id' => $assignment_id,
            'month_number' => $month_number,
            'calendar_month' => $calendar_month,
            'template_id' => (int) $template['id'],
            'test_name' => (string) $template['template_name'],
            'sender_name' => (string) $template['sender_name'],
            'sender_email' => (string) $template['sender_email'],
            'email_subject' => (string) $template['email_subject'],
            'email_body' => (string) $template['email_body'],
            'lure_kind' => (string) $template['lure_kind'],
            'teachable_html' => (string) $template['teachable_html'],
            'remediation_module_id' => $template['remediation_module_id'] === null ? null : (int) $template['remediation_module_id'],
            'delivery_provider' => $provider === null ? null : (string) $provider,
            'test_status' => 'Sending',
            'started_at' => $started_at,
            'completed_at' => null,
            'created_by' => 0,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_phish_tests', $data);
    }

    public function get_test(int $test_id, int $company_id)
    {
        $where = array(
            'id' => $test_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_phish_tests WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** An assignment's tests in month order. */
    public function assignment_tests(int $company_id, int $assignment_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'phish_assignment_id' => $assignment_id
        );
        $sql = "SELECT t.id, t.month_number, t.calendar_month, t.test_name, t.test_status
                FROM training_phish_tests t
                WHERE t.company_id = :company_id and t.phish_assignment_id = :phish_assignment_id
                ORDER BY t.month_number";

        return parent::select($sql, $where);
    }

    public function finish_test(int $company_id, int $test_id, string $completed_at): void
    {
        $data = array(
            'test_status' => 'Done',
            'completed_at' => $completed_at,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $test_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_tests', $data, 'id = :id and company_id = :company_id', $where);
    }

    /* ------------------------------------------------------------ targets */

    /** Creates a target with a fresh token. Returns its id, or 0 when this person is already a target of this test. */
    public function create_target(int $company_id, int $test_id, int $client_id, array $person): int
    {
        if ($this->target_for_person($company_id, $test_id, (int) $person['id']) !== null) {
            return 0;
        }

        $data = array(
            'company_id' => $company_id,
            'test_id' => $test_id,
            'client_id' => $client_id,
            'person_id' => (int) $person['id'],
            'person_name' => mb_substr((string) $person['person_name'], 0, 250),
            'email' => mb_substr((string) $person['email'], 0, 255),
            'phish_token' => bin2hex(random_bytes(32)),
            'date_created' => TrainingModel::now()
        );

        return (int) parent::insert('training_phish_targets', $data);
    }

    public function target_for_person(int $company_id, int $test_id, int $person_id)
    {
        $where = array(
            'company_id' => $company_id,
            'test_id' => $test_id,
            'person_id' => $person_id
        );
        $sql = "SELECT * FROM training_phish_targets WHERE company_id = :company_id and test_id = :test_id and person_id = :person_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function get_target(int $target_id, int $company_id)
    {
        $where = array(
            'id' => $target_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_phish_targets WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** The target plus its test's lure and teachable fields, by public token. */
    public function target_by_token(string $token)
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }

        $where = array(
            'token' => $token
        );
        $sql = "SELECT g.*, c.lure_kind, c.teachable_html, c.remediation_module_id, c.test_name, c.sender_name
                FROM training_phish_targets g
                JOIN training_phish_tests c ON c.id = g.test_id and c.company_id = g.company_id
                WHERE g.phish_token = :token";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Sent / opened / clicked / entered counts for one test. */
    public function rollup(int $test_id, int $company_id): array
    {
        $where = array(
            'test_id' => $test_id,
            'company_id' => $company_id
        );
        $sql = "SELECT COUNT(*) AS people,
                       COALESCE(SUM(delivered_at IS NOT NULL), 0) AS delivered,
                       COALESCE(SUM(opened_at IS NOT NULL), 0) AS opened,
                       COALESCE(SUM(clicked_at IS NOT NULL), 0) AS clicked,
                       COALESCE(SUM(credential_at IS NOT NULL), 0) AS entered
                FROM training_phish_targets
                WHERE test_id = :test_id and company_id = :company_id";
        $row = parent::select($sql, $where)[0];

        return array(
            'people' => (int) $row['people'],
            'delivered' => (int) $row['delivered'],
            'opened' => (int) $row['opened'],
            'clicked' => (int) $row['clicked'],
            'entered' => (int) $row['entered']
        );
    }

    public function mark_delivered(int $company_id, int $target_id, string $error, string $when): void
    {
        $data = array(
            'delivered_at' => $error === '' ? $when : null,
            'deliver_error' => mb_substr($error, 0, 255)
        );
        $where = array(
            'id' => $target_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_targets', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** Stamps a milestone column on a target by token, only the first time. */
    public function mark(string $column, string $token): void
    {
        if (!in_array($column, array('opened_at', 'clicked_at', 'credential_at', 'teachable_at'), true)) {
            return;
        }

        parent::update('training_phish_targets', array($column => TrainingModel::now()), 'phish_token = :token and '.$column.' IS NULL', array('token' => $token));
    }

    /** The lesson for this failed test: chosen on the first view and saved, so reopening the page never changes it. */
    public function fail_video(array $target, array $videos = self::FAIL_VIDEOS): array
    {
        $where = array(
            'company_id' => (int) $target['company_id'],
            'person_id' => (int) $target['person_id']
        );
        $sql = "SELECT id, fail_video
                FROM training_phish_targets
                WHERE company_id = :company_id and person_id = :person_id and fail_video <> ''
                ORDER BY teachable_at, id";
        $listed = array_column($videos, null, 'src');
        $shown = array();
        $saved = '';

        foreach (parent::select($sql, $where) as $row) {
            if ((int) $row['id'] === (int) $target['id']) {
                $saved = (string) $row['fail_video'];
            } else {
                $shown[] = (string) $row['fail_video'];
            }
        }

        if (isset($listed[$saved])) {
            return $listed[$saved];
        }

        $video = self::next_video($videos, $shown);
        $data = array(
            'fail_video' => $video['src']
        );
        $where = array(
            'id' => (int) $target['id'],
            'company_id' => (int) $target['company_id'],
            'saved' => $saved
        );
        parent::update('training_phish_targets', $data, 'id = :id and company_id = :company_id and fail_video = :saved', $where);

        return $video;
    }

    public function set_remediation(int $company_id, int $target_id, int $send_id): void
    {
        $data = array(
            'remediation_send_id' => $send_id
        );
        $where = array(
            'id' => $target_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_targets', $data, 'id = :id and company_id = :company_id and remediation_send_id IS NULL', $where);
    }
}
