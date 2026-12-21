<?php
/**
 * Validation for the training import format (FORMAT.md, version 1). Pure
 * functions with no database access, so the library, program builder and
 * tests can all call them. Errors are plain sentences naming where the
 * problem is, for example "Item 4 (Exercise): exactly one option must be best".
 */
class TrainingImport
{
    const FORMAT = 'ciso-training';

    const FORMAT_VERSION = 1;

    const MAX_BYTES = 5242880;

    const MODULE_ROLES = array(
        'monthly',
        'onboarding',
        'assessment',
        'track'
    );

    const LEVELS = array(
        'Foundational',
        'Intermediate',
        'Advanced'
    );

    const REVIEW_STATUSES = array(
        'Needs Review',
        'Reviewed'
    );

    const ITEM_TYPES = array(
        'lesson',
        'exercise',
        'quiz',
        'signoff'
    );

    const EXERCISE_TYPES = array(
        'checklist',
        'sorting',
        'choose_response',
        'branching',
        'written',
        'upload'
    );

    const MERGE_FIELDS = array(
        'COMPANY_NAME',
        'FIRM_NAME',
        'REPORTING_CONTACT',
        'EMERGENCY_CONTACT'
    );

    const MODULE_KEYS = array(
        'key',
        'title',
        'program_type',
        'module_role',
        'topics',
        'level',
        'standards',
        'summary',
        'goal',
        'estimated_minutes',
        'review_status',
        'items'
    );

    const PROGRAM_KEYS = array(
        'key',
        'title',
        'program_type',
        'length_months',
        'onboarding_module',
        'months',
        'settings'
    );

    /** Item keys allowed by type (exercise data keys are checked per exercise type). */
    const ITEM_KEYS = array(
        'lesson' => array('type', 'title', 'required', 'body'),
        'exercise' => array('type', 'title', 'required', 'exercise_type', 'instructions', 'data'),
        'quiz' => array('type', 'title', 'required', 'questions'),
        'signoff' => array('type', 'title', 'required', 'policy_text', 'policy_name')
    );

    const DATA_KEYS = array(
        'checklist' => array('items'),
        'sorting' => array('categories', 'cards'),
        'choose_response' => array('scenario', 'options'),
        'branching' => array('start', 'nodes'),
        'written' => array('prompt', 'guidance', 'min_words'),
        'upload' => array('prompt', 'accept', 'max_mb')
    );

    const UPLOAD_TYPES = array(
        'pdf',
        'png',
        'jpg',
        'jpeg',
        'gif',
        'webp',
        'txt',
        'docx',
        'xlsx',
        'pptx',
        'csv'
    );

    public static function valid_key($key): bool
    {
        return is_string($key) && preg_match('/^[a-z0-9](?:[a-z0-9-]{1,78})[a-z0-9]$/', $key) === 1 && strpos($key, '--') === false;
    }

    public static function item_label(array $item, int $position): string
    {
        $type = isset($item['type']) && is_string($item['type']) ? $item['type'] : '';
        $names = array(
            'lesson' => 'Lesson',
            'exercise' => 'Exercise',
            'quiz' => 'Quiz',
            'signoff' => 'Sign-Off'
        );

        return 'Item '.$position.(isset($names[$type]) ? ' ('.$names[$type].')' : '');
    }

    /** Every {{FIELD}} name used anywhere in the given JSON text, in first-use order. */
    public static function merge_field_names(string $json): array
    {
        $names = array();

        if (preg_match_all('/\{\{([A-Z_]+)\}\}/', $json, $m)) {
            foreach ($m[1] as $name) {
                if (!in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }
        }

        return $names;
    }

    /** Errors for one MODULE object; an empty array means it is valid. */
    public static function validate_module($m): array
    {
        $e = array();

        if (!is_array($m) || self::is_list($m)) {
            return array('The module must be a JSON object.');
        }

        foreach (array_keys($m) as $name) {
            if (!in_array($name, self::MODULE_KEYS, true)) {
                $e[] = 'Unknown field "'.$name.'".';
            }
        }

        if (!self::valid_key($m['key'] ?? null)) {
            $e[] = 'Key must be 3 to 80 characters of lowercase letters, numbers and single hyphens, not starting or ending with a hyphen.';
        }

        self::text($e, $m, 'title', 'Title', 150, true);
        if (is_string($m['title'] ?? null) && preg_match('/^\p{Ll}/u', $m['title'])) {
            $e[] = 'Title must be in Title Case.';
        }
        self::text($e, $m, 'program_type', 'Program type', 120, true);
        self::choice($e, $m, 'module_role', 'Module role', self::MODULE_ROLES, true);
        self::choice($e, $m, 'level', 'Level', self::LEVELS, true);
        self::choice($e, $m, 'review_status', 'Review status', self::REVIEW_STATUSES, false);
        self::text($e, $m, 'summary', 'Summary', 1000, true);
        self::text($e, $m, 'goal', 'Goal', 1000, true);

        $topics = $m['topics'] ?? null;
        if (!self::is_list($topics) || count($topics) < 1 || count($topics) > 8) {
            $e[] = 'Topics must be a list of 1 to 8 entries.';
        } else {
            foreach ($topics as $i => $topic) {
                if (!is_string($topic) || trim($topic) === '' || mb_strlen($topic) > 60 || $topic !== mb_strtolower($topic)) {
                    $e[] = 'Topic '.($i + 1).' must be lowercase text of up to 60 characters.';
                }
            }
        }

        if (array_key_exists('standards', $m)) {
            $standards = $m['standards'];
            if (!self::is_list($standards) || count($standards) > 10) {
                $e[] = 'Standards must be a list of up to 10 entries.';
            } else {
                foreach ($standards as $i => $standard) {
                    if (!is_string($standard) || trim($standard) === '' || mb_strlen($standard) > 120) {
                        $e[] = 'Standard '.($i + 1).' must be text of up to 120 characters.';
                    }
                }
            }
        }

        $minutes = $m['estimated_minutes'] ?? null;
        if (!is_int($minutes) || $minutes < 1 || $minutes > 240) {
            $e[] = 'Estimated minutes must be a whole number from 1 to 240.';
        }

        $items = $m['items'] ?? null;
        if (!self::is_list($items) || count($items) < 1 || count($items) > 40) {
            $e[] = 'Items must be a list of 1 to 40 entries.';
            $items = array();
        }

        $lesson_count = 0;
        foreach ($items as $item) {
            if (is_array($item) && ($item['type'] ?? '') === 'lesson') {
                $lesson_count++;
            }
        }

        foreach ($items as $i => $item) {
            $label = is_array($item) ? self::item_label($item, $i + 1) : 'Item '.($i + 1);
            foreach (self::validate_item($item, $lesson_count) as $message) {
                $e[] = $label.': '.$message;
            }
        }

        foreach (self::merge_field_names(json_encode($m)) as $field) {
            if (!in_array($field, self::MERGE_FIELDS, true)) {
                $e[] = 'Unknown merge field {{'.$field.'}}.';
            }
        }

        return $e;
    }

    /** Errors for one item, without the item label prefix. */
    public static function validate_item($item, int $lesson_count): array
    {
        $e = array();

        if (!is_array($item) || self::is_list($item)) {
            return array('must be a JSON object.');
        }

        $type = $item['type'] ?? null;

        if (!is_string($type) || !in_array($type, self::ITEM_TYPES, true)) {
            return array('type must be lesson, exercise, quiz or signoff.');
        }

        foreach (array_keys($item) as $name) {
            if (!in_array($name, self::ITEM_KEYS[$type], true)) {
                $e[] = 'unknown field "'.$name.'".';
            }
        }

        self::text($e, $item, 'title', 'title', 150, true);

        if (!is_bool($item['required'] ?? null)) {
            $e[] = 'required must be true or false.';
        }

        if ($type === 'lesson') {
            self::text($e, $item, 'body', 'body', 30000, true);
        } elseif ($type === 'signoff') {
            self::text($e, $item, 'policy_text', 'policy text', 5000, true);
            self::text($e, $item, 'policy_name', 'policy name', 200, false);
        } elseif ($type === 'quiz') {
            self::validate_quiz($e, $item, $lesson_count);
        } else {
            self::validate_exercise($e, $item);
        }

        return $e;
    }

    private static function validate_quiz(array &$e, array $item, int $lesson_count): void
    {
        $questions = $item['questions'] ?? null;

        if (!self::is_list($questions) || count($questions) < 1 || count($questions) > 30) {
            $e[] = 'questions must be a list of 1 to 30 entries.';
            return;
        }

        foreach ($questions as $qi => $q) {
            $at = 'question '.($qi + 1);

            if (!is_array($q) || self::is_list($q)) {
                $e[] = $at.' must be a JSON object.';
                continue;
            }

            foreach (array_keys($q) as $name) {
                if (!in_array($name, array('prompt', 'choices', 'explanation', 'lesson'), true)) {
                    $e[] = $at.' has unknown field "'.$name.'".';
                }
            }

            self::text($e, $q, 'prompt', $at.' prompt', 1000, true);
            self::text($e, $q, 'explanation', $at.' explanation', 2000, true);

            $choices = $q['choices'] ?? null;
            if (!self::is_list($choices) || count($choices) < 3 || count($choices) > 5) {
                $e[] = $at.' must have 3 to 5 choices.';
            } else {
                $correct = 0;
                foreach ($choices as $ci => $c) {
                    if (!is_array($c) || !is_string($c['text'] ?? null) || trim($c['text']) === '' || mb_strlen($c['text']) > 500) {
                        $e[] = $at.' choice '.($ci + 1).' needs text of up to 500 characters.';
                        continue;
                    }
                    foreach (array_keys($c) as $name) {
                        if (!in_array($name, array('text', 'correct'), true)) {
                            $e[] = $at.' choice '.($ci + 1).' has unknown field "'.$name.'".';
                        }
                    }
                    if (array_key_exists('correct', $c) && !is_bool($c['correct'])) {
                        $e[] = $at.' choice '.($ci + 1).' correct must be true or false.';
                    }
                    if (($c['correct'] ?? false) === true) {
                        $correct++;
                    }
                }
                if ($correct !== 1) {
                    $e[] = $at.' must have exactly one correct choice.';
                }
            }

            $lesson = $q['lesson'] ?? null;
            if (!is_int($lesson) || $lesson < 1 || $lesson > $lesson_count) {
                $e[] = $at.' lesson must point to one of this module\'s '.$lesson_count.' lesson'.($lesson_count === 1 ? '' : 's').'.';
            }
        }
    }

    private static function validate_exercise(array &$e, array $item): void
    {
        $etype = $item['exercise_type'] ?? null;

        if (!is_string($etype) || !in_array($etype, self::EXERCISE_TYPES, true)) {
            $e[] = 'exercise type must be one of '.implode(', ', self::EXERCISE_TYPES).'.';
            return;
        }

        self::text($e, $item, 'instructions', 'instructions', 3000, true);
        $d = $item['data'] ?? null;

        if (!is_array($d) || self::is_list($d)) {
            $e[] = 'data must be a JSON object.';
            return;
        }

        foreach (array_keys($d) as $name) {
            if (!in_array($name, self::DATA_KEYS[$etype], true)) {
                $e[] = 'data has unknown field "'.$name.'".';
            }
        }

        if ($etype === 'checklist') {
            $list = $d['items'] ?? null;
            if (!self::is_list($list) || count($list) < 1 || count($list) > 20) {
                $e[] = 'checklist must have 1 to 20 items.';
            } else {
                foreach ($list as $i => $text) {
                    if (!is_string($text) || trim($text) === '' || mb_strlen($text) > 500) {
                        $e[] = 'checklist item '.($i + 1).' must be text of up to 500 characters.';
                    }
                }
            }
        } elseif ($etype === 'sorting') {
            $categories = $d['categories'] ?? null;
            $valid_categories = array();
            if (!self::is_list($categories) || count($categories) < 2 || count($categories) > 6) {
                $e[] = 'sorting needs 2 to 6 categories.';
            } else {
                foreach ($categories as $i => $c) {
                    if (!is_string($c) || trim($c) === '' || mb_strlen($c) > 80) {
                        $e[] = 'category '.($i + 1).' must be text of up to 80 characters.';
                    } elseif (in_array($c, $valid_categories, true)) {
                        $e[] = 'category "'.$c.'" is listed twice.';
                    } else {
                        $valid_categories[] = $c;
                    }
                }
            }
            $cards = $d['cards'] ?? null;
            if (!self::is_list($cards) || count($cards) < 1 || count($cards) > 30) {
                $e[] = 'sorting needs 1 to 30 cards.';
            } else {
                foreach ($cards as $i => $card) {
                    $at = 'card '.($i + 1);
                    if (!is_array($card) || self::is_list($card)) {
                        $e[] = $at.' must be a JSON object.';
                        continue;
                    }
                    foreach (array_keys($card) as $name) {
                        if (!in_array($name, array('text', 'category', 'explanation'), true)) {
                            $e[] = $at.' has unknown field "'.$name.'".';
                        }
                    }
                    self::text($e, $card, 'text', $at.' text', 500, true);
                    self::text($e, $card, 'explanation', $at.' explanation', 1000, false);
                    if (!is_string($card['category'] ?? null) || !in_array($card['category'], $valid_categories, true)) {
                        $e[] = $at.' category must be one of the categories.';
                    }
                }
            }
        } elseif ($etype === 'choose_response') {
            self::text($e, $d, 'scenario', 'scenario', 3000, true);
            $options = $d['options'] ?? null;
            if (!self::is_list($options) || count($options) < 2 || count($options) > 6) {
                $e[] = 'choose response needs 2 to 6 options.';
            } else {
                $best = 0;
                foreach ($options as $i => $o) {
                    $at = 'option '.($i + 1);
                    if (!is_array($o) || self::is_list($o)) {
                        $e[] = $at.' must be a JSON object.';
                        continue;
                    }
                    foreach (array_keys($o) as $name) {
                        if (!in_array($name, array('text', 'best', 'feedback'), true)) {
                            $e[] = $at.' has unknown field "'.$name.'".';
                        }
                    }
                    self::text($e, $o, 'text', $at.' text', 1000, true);
                    self::text($e, $o, 'feedback', $at.' feedback', 1000, false);
                    if (array_key_exists('best', $o) && !is_bool($o['best'])) {
                        $e[] = $at.' best must be true or false.';
                    }
                    if (($o['best'] ?? false) === true) {
                        $best++;
                    }
                }
                if ($best !== 1) {
                    $e[] = 'exactly one option must be marked best.';
                }
            }
        } elseif ($etype === 'branching') {
            self::validate_branching($e, $d);
        } elseif ($etype === 'written') {
            self::text($e, $d, 'prompt', 'prompt', 3000, true);
            self::text($e, $d, 'guidance', 'guidance', 3000, false);
            if (array_key_exists('min_words', $d) && (!is_int($d['min_words']) || $d['min_words'] < 0 || $d['min_words'] > 1000)) {
                $e[] = 'minimum words must be a whole number from 0 to 1000.';
            }
        } elseif ($etype === 'upload') {
            self::text($e, $d, 'prompt', 'prompt', 3000, true);
            $accept = $d['accept'] ?? null;
            if (!self::is_list($accept) || count($accept) < 1 || count($accept) > 10) {
                $e[] = 'accepted file types must be a list of 1 to 10 entries.';
            } else {
                foreach ($accept as $ext) {
                    if (!is_string($ext) || !in_array($ext, self::UPLOAD_TYPES, true)) {
                        $e[] = 'accepted file type "'.(is_string($ext) ? $ext : '').'" is not one of '.implode(', ', self::UPLOAD_TYPES).'.';
                    }
                }
            }
            $max = $d['max_mb'] ?? null;
            if (!is_int($max) || $max < 1 || $max > 25) {
                $e[] = 'maximum file size must be a whole number of megabytes from 1 to 25.';
            }
        }

        if (in_array($etype, array('written', 'upload', 'checklist'), true)) {
            $texts = array((string) ($item['instructions'] ?? ''), (string) ($d['prompt'] ?? ''), (string) ($d['guidance'] ?? ''));
            if ($etype === 'checklist' && self::is_list($d['items'] ?? null)) {
                foreach ($d['items'] as $text) {
                    $texts[] = is_string($text) ? $text : '';
                }
            }
            if (self::asks_for_credential(implode("\n", $texts))) {
                $e[] = 'exercises must never ask for a password, PIN or other real credential.';
            }
        }
    }

    private static function validate_branching(array &$e, array $d): void
    {
        $nodes = $d['nodes'] ?? null;
        $start = $d['start'] ?? null;

        if (!is_array($nodes) || self::is_list($nodes) || count($nodes) < 2 || count($nodes) > 40) {
            $e[] = 'branching needs 2 to 40 named nodes.';
            return;
        }

        if (!is_string($start) || !array_key_exists($start, $nodes)) {
            $e[] = 'branching start must name one of the nodes.';
            return;
        }

        $good_end = false;
        $edges = array();

        foreach ($nodes as $id => $node) {
            $at = 'node "'.$id.'"';
            $edges[$id] = array();

            if (!is_array($node) || self::is_list($node)) {
                $e[] = $at.' must be a JSON object.';
                continue;
            }

            foreach (array_keys($node) as $name) {
                if (!in_array($name, array('text', 'choices', 'end', 'outcome'), true)) {
                    $e[] = $at.' has unknown field "'.$name.'".';
                }
            }

            self::text($e, $node, 'text', $at.' text', 3000, true);

            if (($node['end'] ?? false) === true) {
                $outcome = $node['outcome'] ?? null;
                if ($outcome !== 'good' && $outcome !== 'poor') {
                    $e[] = $at.' is an ending, so its outcome must be good or poor.';
                }
                if ($outcome === 'good') {
                    $good_end = true;
                }
                if (array_key_exists('choices', $node)) {
                    $e[] = $at.' is an ending and cannot have choices.';
                }
                continue;
            }

            if (array_key_exists('end', $node) && $node['end'] !== false) {
                $e[] = $at.' end must be true or false.';
            }

            $choices = $node['choices'] ?? null;
            if (!self::is_list($choices) || count($choices) < 1 || count($choices) > 6) {
                $e[] = $at.' needs 1 to 6 choices, or must be an ending.';
                continue;
            }

            foreach ($choices as $ci => $c) {
                $cat = $at.' choice '.($ci + 1);
                if (!is_array($c) || self::is_list($c)) {
                    $e[] = $cat.' must be a JSON object.';
                    continue;
                }
                foreach (array_keys($c) as $name) {
                    if (!in_array($name, array('text', 'next', 'feedback'), true)) {
                        $e[] = $cat.' has unknown field "'.$name.'".';
                    }
                }
                self::text($e, $c, 'text', $cat.' text', 1000, true);
                self::text($e, $c, 'feedback', $cat.' feedback', 1000, false);
                $next = $c['next'] ?? null;
                if (!is_string($next) || !array_key_exists($next, $nodes)) {
                    $e[] = $cat.' leads to a node that does not exist.';
                } else {
                    $edges[$id][] = $next;
                }
            }
        }

        if (!$good_end) {
            $e[] = 'branching needs at least one ending with a good outcome.';
        }

        $seen = array(
            $start => true
        );
        $queue = array($start);

        while (count($queue) > 0) {
            $id = array_shift($queue);
            foreach ($edges[$id] ?? array() as $next) {
                if (!isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        foreach (array_keys($nodes) as $id) {
            if (!isset($seen[$id])) {
                $e[] = 'node "'.$id.'" cannot be reached from the start.';
            }
        }
    }

    /**
     * Whether learner-facing exercise text asks the learner to give a password,
     * PIN or other credential. A sentence that says not to (do not, never,
     * without, avoid) is a warning, not a request.
     */
    public static function asks_for_credential(string $text): bool
    {
        $credential = '(password|passwords|passcode|passphrase|pin|pin code|credentials?|login details|sign-in details|mfa code|one[- ]time code|verification code|security code)';
        $verb = '(enter|type|write|provide|share|submit|give|upload|paste|send|list|include|tell|record|add|confirm)';

        foreach (preg_split('/(?<=[.!?])\s+|\n+/', $text) as $sentence) {
            if (!preg_match('/\b'.$verb.'\b.{0,60}\b'.$credential.'\b/i', $sentence)) {
                continue;
            }
            if (preg_match('/\b(not|never|don\'t|no|without|avoid|nothing)\b/i', $sentence)) {
                continue;
            }
            return true;
        }

        return false;
    }

    /**
     * Validates a whole import document. $library_keys are module keys that
     * already exist in the firm's library (a program may use them). Returns
     * array('errors' => list of strings, 'modules' => list, 'program' => array|null, 'kind' => string).
     */
    public static function validate_document($doc, array $library_keys = array()): array
    {
        $out = array(
            'errors' => array(),
            'modules' => array(),
            'program' => null,
            'kind' => ''
        );

        if (!is_array($doc) || self::is_list($doc)) {
            $out['errors'][] = 'The file must contain one JSON object.';
            return $out;
        }

        foreach (array_keys($doc) as $name) {
            if (!in_array($name, array('format', 'format_version', 'kind', 'modules', 'program'), true)) {
                $out['errors'][] = 'Unknown top level field "'.$name.'".';
            }
        }

        if (($doc['format'] ?? null) !== self::FORMAT) {
            $out['errors'][] = 'format must be "'.self::FORMAT.'".';
        }

        if (($doc['format_version'] ?? null) !== self::FORMAT_VERSION) {
            $out['errors'][] = 'format_version must be '.self::FORMAT_VERSION.'.';
        }

        $kind = $doc['kind'] ?? null;
        if ($kind !== 'modules' && $kind !== 'program') {
            $out['errors'][] = 'kind must be "modules" or "program".';
            $kind = 'modules';
        }
        $out['kind'] = $kind;

        $modules = $doc['modules'] ?? array();
        if (!self::is_list($modules)) {
            $out['errors'][] = 'modules must be a list.';
            $modules = array();
        }

        if ($kind === 'modules' && count($modules) === 0) {
            $out['errors'][] = 'The file has no modules.';
        }

        if (count($modules) > 500) {
            $out['errors'][] = 'A file may hold at most 500 modules.';
            $modules = array();
        }

        $file_keys = array();

        foreach ($modules as $i => $m) {
            $key = is_array($m) && is_string($m['key'] ?? null) ? $m['key'] : 'module '.($i + 1);
            if (is_array($m) && is_string($m['key'] ?? null)) {
                if (in_array($m['key'], $file_keys, true)) {
                    $out['errors'][] = 'Module '.$key.': the key is used twice in this file.';
                }
                $file_keys[] = $m['key'];
            }
            $errors = self::validate_module($m);
            foreach ($errors as $message) {
                $out['errors'][] = 'Module '.$key.': '.$message;
            }
            $out['modules'][] = array(
                'key' => $key,
                'module' => $m,
                'errors' => $errors
            );
        }

        if ($kind === 'program') {
            $program = $doc['program'] ?? null;
            $errors = self::validate_program($program, array_merge($file_keys, $library_keys));
            foreach ($errors as $message) {
                $out['errors'][] = 'Program: '.$message;
            }
            $out['program'] = is_array($program) ? $program : null;
        } elseif (array_key_exists('program', $doc)) {
            $out['errors'][] = 'program is only allowed when kind is "program".';
        }

        return $out;
    }

    /** Errors for a PROGRAM object. $known_keys are module keys available from the file or library. */
    public static function validate_program($p, array $known_keys): array
    {
        $e = array();

        if (!is_array($p) || self::is_list($p)) {
            return array('a program file needs a program object.');
        }

        foreach (array_keys($p) as $name) {
            if (!in_array($name, self::PROGRAM_KEYS, true)) {
                $e[] = 'unknown field "'.$name.'".';
            }
        }

        if (!self::valid_key($p['key'] ?? null)) {
            $e[] = 'key must be 3 to 80 characters of lowercase letters, numbers and single hyphens.';
        }

        self::text($e, $p, 'title', 'title', 200, true);
        self::text($e, $p, 'program_type', 'program type', 120, true);

        $length = $p['length_months'] ?? null;
        if (!is_int($length) || $length < 1 || $length > 120) {
            $e[] = 'length in months must be a whole number from 1 to 120.';
            $length = 120;
        }

        $onboarding = $p['onboarding_module'] ?? null;
        if ($onboarding !== null && (!is_string($onboarding) || !in_array($onboarding, $known_keys, true))) {
            $e[] = 'onboarding module "'.(is_string($onboarding) ? $onboarding : '').'" is not in the file or the library.';
        }

        $months = $p['months'] ?? null;
        if (!self::is_list($months)) {
            $e[] = 'months must be a list.';
            $months = array();
        }

        $seen = array();
        foreach ($months as $i => $entry) {
            $at = 'months entry '.($i + 1);
            if (!is_array($entry) || self::is_list($entry)) {
                $e[] = $at.' must be a JSON object.';
                continue;
            }
            foreach (array_keys($entry) as $name) {
                if (!in_array($name, array('month', 'modules'), true)) {
                    $e[] = $at.' has unknown field "'.$name.'".';
                }
            }
            $month = $entry['month'] ?? null;
            if (!is_int($month) || $month < 1 || $month > $length) {
                $e[] = $at.' month must be from 1 to the program length.';
            } elseif (isset($seen[$month])) {
                $e[] = 'month '.$month.' is listed twice.';
            } else {
                $seen[$month] = true;
            }
            $keys = $entry['modules'] ?? null;
            if (!self::is_list($keys) || count($keys) > 10) {
                $e[] = $at.' modules must be a list of up to 10 module keys.';
                continue;
            }
            foreach ($keys as $key) {
                if (!is_string($key) || !in_array($key, $known_keys, true)) {
                    $e[] = $at.' uses module "'.(is_string($key) ? $key : '').'", which is not in the file or the library.';
                }
            }
        }

        if (array_key_exists('settings', $p) && (!is_array($p['settings']) || (count($p['settings']) > 0 && self::is_list($p['settings'])))) {
            $e[] = 'settings must be an object.';
        }

        return $e;
    }

    /** Parses JSON text into an array, or returns the reason it cannot. */
    public static function parse(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            return array(null, 'The file is larger than 5 MB.');
        }

        if (strncmp($json, "\xEF\xBB\xBF", 3) === 0) {
            $json = substr($json, 3);
        }

        if (trim($json) === '') {
            return array(null, 'The file is empty.');
        }

        $doc = json_decode($json, true, 64);

        if (!is_array($doc)) {
            return array(null, 'The file is not valid JSON: '.json_last_error_msg().'.');
        }

        return array($doc, '');
    }

    public static function encode($value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function is_list($value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        return $value === array() || array_keys($value) === range(0, count($value) - 1);
    }

    private static function text(array &$e, array $source, string $field, string $label, int $max, bool $required): void
    {
        if (!array_key_exists($field, $source)) {
            if ($required) {
                $e[] = ucfirst($label).' is required.';
            }
            return;
        }

        $value = $source[$field];

        if (!is_string($value)) {
            $e[] = ucfirst($label).' must be text.';
        } elseif ($required && trim($value) === '') {
            $e[] = ucfirst($label).' is required.';
        } elseif (mb_strlen($value) > $max) {
            $e[] = ucfirst($label).' must be at most '.$max.' characters.';
        }
    }

    private static function choice(array &$e, array $source, string $field, string $label, array $allowed, bool $required): void
    {
        if (!array_key_exists($field, $source)) {
            if ($required) {
                $e[] = $label.' is required.';
            }
            return;
        }

        if (!in_array($source[$field], $allowed, true)) {
            $e[] = $label.' must be one of '.implode(', ', $allowed).'.';
        }
    }
}
