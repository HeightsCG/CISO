<?php
/**
 * Training settings. Every value is stored in training_settings and resolved
 * Firm, then Template, then client Program, each overriding the one before.
 * The defaults below are only the starting values written for a firm the
 * first time its training settings are read; after that the firm manages them.
 */
class TrainingSettings
{
    const ENDINGS = array(
        'Extend',
        'Start Another Program',
        'Repeat',
        'End'
    );

    const RENEWAL_MODES = array(
        'Wait for Review',
        'Launch Automatically'
    );

    const DEFAULT_STANDARDS = array(
        'NIST CSF 2.0 PR.AT-01',
        'NIST CSF 2.0 PR.AT-02',
        'ISO/IEC 27001:2022 A.6.3',
        'CIS Controls v8 14.1',
        'CIS Controls v8 14.2',
        'CIS Controls v8 14.3',
        'CIS Controls v8 14.4',
        'CIS Controls v8 14.5',
        'CIS Controls v8 14.6',
        'CIS Controls v8 14.7',
        'CIS Controls v8 14.8',
        'CIS Controls v8 14.9'
    );

    const DEFAULT_PROGRAM_TYPES = array(
        'Security Awareness'
    );

    /** key => definition. type: int, text, longtext, list, choice, time. */
    public static function definitions(): array
    {
        return array(
            'passing_score' => array(
                'label' => 'Passing Score',
                'type' => 'int',
                'min' => 1,
                'max' => 100,
                'suffix' => '%',
                'default' => 80
            ),
            'due_window_days' => array(
                'label' => 'Due Window',
                'type' => 'int',
                'min' => 1,
                'max' => 365,
                'suffix' => 'days',
                'default' => 30
            ),
            'retake_limit' => array(
                'label' => 'Retake Limit',
                'type' => 'int',
                'min' => 0,
                'max' => 20,
                'suffix' => 'retakes',
                'default' => 3
            ),
            'reporting_contact' => array(
                'label' => 'Reporting Contact',
                'type' => 'text',
                'max' => 250,
                'default' => ''
            ),
            'emergency_contact' => array(
                'label' => 'Emergency Contact',
                'type' => 'text',
                'max' => 250,
                'default' => ''
            ),
            'standards' => array(
                'label' => 'Standards',
                'type' => 'list',
                'max' => 100,
                'default' => self::DEFAULT_STANDARDS
            ),
            'record_retention_months' => array(
                'label' => 'Record Retention',
                'type' => 'int',
                'min' => 12,
                'max' => 600,
                'suffix' => 'months',
                'default' => 72
            ),
            'policies' => array(
                'label' => 'Policies',
                'type' => 'list',
                'max' => 100,
                'default' => array(
                    'Acceptable Use Policy',
                    'Information Security Policy'
                )
            ),
            'email_subject' => array(
                'label' => 'Monthly Email Subject',
                'type' => 'text',
                'max' => 200,
                'default' => 'Your {{MONTH_NAME}} Training Is Ready'
            ),
            'email_message' => array(
                'label' => 'Monthly Email Message',
                'type' => 'longtext',
                'max' => 5000,
                'default' => "Hello {{FIRST_NAME}},\n\nYour training for {{MONTH_NAME}} is ready. Sign in to complete it by {{DUE_DATE}}.\n\n{{TRAINING_LIST}}\n\nThank you,\n{{FIRM_NAME}}"
            ),
            'send_day' => array(
                'label' => 'Send Day',
                'type' => 'int',
                'min' => 1,
                'max' => 28,
                'suffix' => 'of the month',
                'default' => 1
            ),
            'send_time' => array(
                'label' => 'Send Time',
                'type' => 'time',
                'default' => '09:00'
            ),
            'when_program_ends' => array(
                'label' => 'When Program Ends',
                'type' => 'choice',
                'choices' => self::ENDINGS,
                'default' => 'Start Another Program'
            ),
            'renewal_notice_days' => array(
                'label' => 'Renewal Notice',
                'type' => 'int',
                'min' => 0,
                'max' => 365,
                'suffix' => 'days',
                'default' => 30
            ),
            'renewal_without_review' => array(
                'label' => 'Renewal Without Review',
                'type' => 'choice',
                'choices' => self::RENEWAL_MODES,
                'default' => 'Wait for Review'
            ),
            'removal_review_limit' => array(
                'label' => 'Removal Review Limit',
                'type' => 'int',
                'min' => 0,
                'max' => 100000,
                'suffix' => 'people per sync',
                'default' => 5
            )
        );
    }

    /** Checks and normalises one value. Returns array(ok, value_or_message). */
    public static function validate(string $key, $value): array
    {
        $defs = self::definitions();

        if (!isset($defs[$key])) {
            return array(false, 'Unknown setting.');
        }

        $def = $defs[$key];

        switch ($def['type']) {
            case 'int':
                if (!is_numeric($value) || (string) (int) $value !== trim((string) $value)) {
                    return array(false, $def['label'].' must be a whole number.');
                }
                $value = (int) $value;
                if ($value < $def['min'] || $value > $def['max']) {
                    return array(false, $def['label'].' must be between '.$def['min'].' and '.$def['max'].'.');
                }
                return array(true, $value);
            case 'text':
            case 'longtext':
                $value = trim((string) $value);
                if (mb_strlen($value) > $def['max']) {
                    return array(false, $def['label'].' is too long.');
                }
                return array(true, $value);
            case 'list':
                if (!is_array($value)) {
                    $value = preg_split('/\r?\n/', (string) $value);
                }
                $clean = array();
                foreach ($value as $entry) {
                    $entry = trim((string) $entry);
                    if ($entry !== '' && !in_array($entry, $clean, true)) {
                        $clean[] = mb_substr($entry, 0, 250);
                    }
                }
                if (count($clean) > $def['max']) {
                    return array(false, $def['label'].' has too many entries.');
                }
                return array(true, $clean);
            case 'choice':
                if (!in_array($value, $def['choices'], true)) {
                    return array(false, 'Choose a value for '.$def['label'].'.');
                }
                return array(true, $value);
            case 'time':
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value)) {
                    return array(false, $def['label'].' must be a time such as 09:00.');
                }
                return array(true, (string) $value);
        }

        return array(false, 'Unknown setting.');
    }

    public static function encode($value): string
    {
        return json_encode($value);
    }

    public static function decode(string $stored)
    {
        return json_decode($stored, true);
    }
}
