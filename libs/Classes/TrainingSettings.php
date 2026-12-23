<?php
/**
 * A client's Training settings, stored one row per key
 * in training_settings with the firm and client ids. A client that has never saved them uses the defaults.
 *
 * Email Subject and Email Message hold merge fields as {{TAGS}} in the
 * database, but people only ever see and type the plain name in brackets,
 * such as [First Name]: to_display() and from_display() convert between the
 * two, so a raw tag never reaches the screen.
 */
class TrainingSettings
{
    const KEYS = array(
        'send_day',
        'send_time',
        'due_window_days',
        'email_subject',
        'email_message',
        'pass_score'
    );

    const DEFAULT_PASS_SCORE = 80;

    /** Tag => plain name, in the order the picker shows them. */
    const MERGE_FIELDS = array(
        'PERSON_NAME' => 'Person Name',
        'FIRST_NAME' => 'First Name',
        'MONTH_NAME' => 'Month Name',
        'DUE_DATE' => 'Due Date',
        'MODULE_TITLE' => 'Module Title',
        'CLIENT_NAME' => 'Client Name',
        'FIRM_NAME' => 'Firm Name',
        'TRAINING_LINK' => 'Training Link'
    );

    public static function defaults(): array
    {
        return array(
            'send_day' => 1,
            'send_time' => '09:00',
            'due_window_days' => 30,
            'email_subject' => 'Your {{MONTH_NAME}} Training Is Ready',
            'email_message' => "Hello {{FIRST_NAME}},\n\nYour {{MONTH_NAME}} training is ready. Watch the video and answer the questions by {{DUE_DATE}}.\n\n{{TRAINING_LINK}}\n\nThank you,\n{{FIRM_NAME}}",
            'pass_score' => self::DEFAULT_PASS_SCORE
        );
    }

    /** Send Time choices, every half hour, as value => label. */
    public static function send_times(): array
    {
        $times = array();

        for ($minutes = 0; $minutes < 24 * 60; $minutes += 30) {
            $value = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            $times[$value] = date('g:i A', mktime(intdiv($minutes, 60), $minutes % 60, 0, 1, 1, 2000));
        }

        return $times;
    }

    /** The plain-name list for the picker: array of array(label, token as typed). */
    public static function merge_field_list(): array
    {
        $list = array();

        foreach (self::MERGE_FIELDS as $label) {
            $list[] = array(
                'label' => $label,
                'insert' => '['.$label.']'
            );
        }

        return $list;
    }

    /** {{FIRST_NAME}} becomes [First Name]. */
    public static function to_display(string $text): string
    {
        return preg_replace_callback('/\{\{([A-Z_]+)\}\}/', function ($m) {
            return isset(self::MERGE_FIELDS[$m[1]]) ? '['.self::MERGE_FIELDS[$m[1]].']' : '';
        }, $text);
    }

    /** [First Name] becomes {{FIRST_NAME}}; any other bracketed text stays as typed, and typed {{ }} is removed. */
    public static function from_display(string $text): string
    {
        $text = preg_replace('/\{\{|\}\}/', '', $text);
        $by_label = array();

        foreach (self::MERGE_FIELDS as $tag => $label) {
            $by_label[strtolower($label)] = $tag;
        }

        return preg_replace_callback('/\[([^\[\]]{1,40})\]/', function ($m) use ($by_label) {
            $key = strtolower(trim(preg_replace('/\s+/', ' ', $m[1])));

            return isset($by_label[$key]) ? '{{'.$by_label[$key].'}}' : $m[0];
        }, $text);
    }

    /** Replaces {{TAGS}} with values; a tag without a value is removed. */
    public static function fill(string $text, array $values): string
    {
        return preg_replace_callback('/\{\{([A-Z_]+)\}\}/', function ($m) use ($values) {
            return array_key_exists($m[1], $values) ? (string) $values[$m[1]] : '';
        }, $text);
    }

    /**
     * Checks a full set of posted values. Returns array(error, clean values);
     * error is '' when every value is valid. Subject and message are taken in
     * display form.
     */
    public static function validate(string $send_day, string $send_time, string $due_window_days, string $email_subject, string $email_message, string $pass_score = ''): array
    {
        if (!ctype_digit($send_day) || (int) $send_day < 1 || (int) $send_day > 28) {
            return array('Choose a Send Day.', array());
        }

        if (!array_key_exists($send_time, self::send_times())) {
            return array('Choose a Send Time.', array());
        }

        if (!ctype_digit($due_window_days) || (int) $due_window_days < 1 || (int) $due_window_days > 365) {
            return array('Due Window must be between 1 and 365 days.', array());
        }

        $subject = trim(preg_replace('/\s+/', ' ', $email_subject));
        $message = trim(str_replace("\r", '', $email_message));

        if ($subject === '') {
            return array('Enter an Email Subject.', array());
        }

        if (mb_strlen($subject) > 200) {
            return array('Email Subject is too long.', array());
        }

        if ($message === '') {
            return array('Enter an Email Message.', array());
        }

        if (mb_strlen($message) > 5000) {
            return array('Email Message is too long.', array());
        }

        $pass = $pass_score === '' ? (string) self::DEFAULT_PASS_SCORE : $pass_score;

        if (!ctype_digit($pass) || (int) $pass < 0 || (int) $pass > 100) {
            return array('Passing score must be between 0 and 100.', array());
        }

        return array('', array(
            'send_day' => (int) $send_day,
            'send_time' => $send_time,
            'due_window_days' => (int) $due_window_days,
            'email_subject' => self::from_display($subject),
            'email_message' => self::from_display($message),
            'pass_score' => (int) $pass
        ));
    }
}
