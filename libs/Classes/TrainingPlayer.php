<?php
/**
 * Pure logic for the learner player: decoding version content, filling merge
 * fields, building the browser-safe view (no answers, no feedback, no
 * outcomes), shuffling quizzes, scoring quizzes and checking exercises. No
 * database access here, so the same code serves real attempts and staff
 * preview, and the tests can call it directly.
 */
class TrainingPlayer
{
    const UPLOAD_TYPES = array(
        'pdf' => array('application/pdf'),
        'png' => array('image/png'),
        'jpg' => array('image/jpeg'),
        'jpeg' => array('image/jpeg'),
        'gif' => array('image/gif'),
        'txt' => array('text/plain'),
        'csv' => array('text/plain', 'text/csv', 'application/csv'),
        'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'),
        'xlsx' => array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'),
        'pptx' => array('application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip')
    );

    /** The MODULE object from stored JSON, or null when it is not usable. */
    public static function decode(string $json)
    {
        $module = json_decode($json, true);

        if (!is_array($module) || !isset($module['items']) || !is_array($module['items'])) {
            return null;
        }

        $module['items'] = array_values($module['items']);

        return $module;
    }

    /** Fills {{FIELD}} placeholders in every string of the module. */
    public static function fill(array $module, array $values): array
    {
        array_walk_recursive($module, function (&$value) use ($values) {
            if (is_string($value) && strpos($value, '{{') !== false) {
                $value = TrainingModel::fill_merge_fields($value, $values)[0];
            }
        });

        return $module;
    }

    public static function is_required(array $item): bool
    {
        return !array_key_exists('required', $item) || !empty($item['required']);
    }

    /** Item index of each lesson, keyed by its 1-based position among lessons. */
    public static function lesson_positions(array $module): array
    {
        $out = array();
        $n = 0;

        foreach ($module['items'] as $index => $item) {
            if (($item['type'] ?? '') === 'lesson') {
                $n++;
                $out[$n] = $index;
            }
        }

        return $out;
    }

    /** What the browser may see: everything needed to show a step, nothing that reveals an answer. */
    public static function client_items(array $module): array
    {
        $out = array();

        foreach ($module['items'] as $index => $item) {
            $type = (string) ($item['type'] ?? '');
            $view = array(
                'index' => $index,
                'type' => $type,
                'title' => (string) ($item['title'] ?? ''),
                'required' => self::is_required($item)
            );

            if ($type === 'lesson') {
                $view['body'] = (string) ($item['body'] ?? '');
            } elseif ($type === 'exercise') {
                $view['exercise_type'] = (string) ($item['exercise_type'] ?? '');
                $view['instructions'] = (string) ($item['instructions'] ?? '');
                $view['data'] = self::client_exercise_data($view['exercise_type'], is_array($item['data'] ?? null) ? $item['data'] : array());
            } elseif ($type === 'quiz') {
                $view['question_count'] = count($item['questions'] ?? array());
            } elseif ($type === 'signoff') {
                $view['policy_text'] = (string) ($item['policy_text'] ?? '');
                $view['policy_name'] = trim((string) ($item['policy_name'] ?? ''));
            }

            $out[] = $view;
        }

        return $out;
    }

    private static function client_exercise_data(string $type, array $data): array
    {
        switch ($type) {
            case 'checklist':
                return array(
                    'items' => array_values(array_map('strval', $data['items'] ?? array()))
                );
            case 'sorting':
                $cards = array();
                foreach ($data['cards'] ?? array() as $card) {
                    $cards[] = array(
                        'text' => (string) ($card['text'] ?? '')
                    );
                }
                return array(
                    'categories' => array_values(array_map('strval', $data['categories'] ?? array())),
                    'cards' => $cards
                );
            case 'choose_response':
                $options = array();
                foreach ($data['options'] ?? array() as $option) {
                    $options[] = array(
                        'text' => (string) ($option['text'] ?? '')
                    );
                }
                return array(
                    'scenario' => (string) ($data['scenario'] ?? ''),
                    'options' => $options
                );
            case 'branching':
                $start = (string) ($data['start'] ?? '');
                $node = $data['nodes'][$start] ?? array();
                return array(
                    'start' => $start,
                    'node' => self::client_node($node)
                );
            case 'written':
                return array(
                    'prompt' => (string) ($data['prompt'] ?? ''),
                    'guidance' => (string) ($data['guidance'] ?? ''),
                    'min_words' => (int) ($data['min_words'] ?? 0)
                );
            case 'upload':
                return array(
                    'prompt' => (string) ($data['prompt'] ?? ''),
                    'accept' => self::upload_accept($data),
                    'max_mb' => self::upload_max_mb($data)
                );
        }

        return array();
    }

    /** One branching node for the browser: its text and the choice texts only. */
    public static function client_node(array $node): array
    {
        $choices = array();

        foreach ($node['choices'] ?? array() as $choice) {
            $choices[] = array(
                'text' => (string) ($choice['text'] ?? '')
            );
        }

        return array(
            'text' => (string) ($node['text'] ?? ''),
            'choices' => $choices,
            'end' => !empty($node['end'])
        );
    }

    public static function upload_accept(array $data): array
    {
        $out = array();

        foreach ($data['accept'] ?? array() as $ext) {
            $ext = strtolower(trim((string) $ext, ". \t"));
            if (isset(self::UPLOAD_TYPES[$ext])) {
                $out[] = $ext;
            }
        }

        return array_values(array_unique($out));
    }

    public static function upload_max_mb(array $data): int
    {
        $mb = (int) ($data['max_mb'] ?? 5);

        return max(1, min(20, $mb));
    }

    /* ---------- Quiz ---------- */

    /** A fresh display order: questions shuffled, and each question's choices shuffled. */
    public static function shuffle_order(array $quiz): array
    {
        $questions = array_keys($quiz['questions'] ?? array());
        shuffle($questions);
        $order = array();

        foreach ($questions as $qi) {
            $choices = array_keys($quiz['questions'][$qi]['choices'] ?? array());
            shuffle($choices);
            $order[] = array(
                'q' => $qi,
                'c' => $choices
            );
        }

        return $order;
    }

    /** Questions in the given order with prompt and choice texts only. */
    public static function client_questions(array $quiz, array $order): array
    {
        $out = array();

        foreach ($order as $entry) {
            $question = $quiz['questions'][$entry['q']] ?? null;
            if (!is_array($question)) {
                continue;
            }
            $choices = array();
            foreach ($entry['c'] as $ci) {
                $choices[] = array(
                    'id' => (int) $ci,
                    'text' => (string) ($question['choices'][$ci]['text'] ?? '')
                );
            }
            $out[] = array(
                'id' => (int) $entry['q'],
                'prompt' => (string) ($question['prompt'] ?? ''),
                'choices' => $choices
            );
        }

        return $out;
    }

    /** Whether a stored order is a full permutation of the quiz's questions and choices. */
    public static function valid_order(array $quiz, $order): bool
    {
        if (!is_array($order)) {
            return false;
        }

        $questions = $quiz['questions'] ?? array();
        $seen = array();

        foreach ($order as $entry) {
            $qi = $entry['q'] ?? null;
            if (!is_int($qi) || !isset($questions[$qi]) || isset($seen[$qi])) {
                return false;
            }
            $seen[$qi] = true;
            $choices = $entry['c'] ?? null;
            if (!is_array($choices)) {
                return false;
            }
            $sorted = $choices;
            sort($sorted);
            if ($sorted !== array_keys($questions[$qi]['choices'] ?? array())) {
                return false;
            }
        }

        return count($seen) === count($questions);
    }

    /**
     * Scores answers (question index => choice index) against the content.
     * Every question must be answered. Returns null when the answers are
     * incomplete or name choices that do not exist.
     */
    public static function score_quiz(array $quiz, array $answers, float $passing_score, array $lesson_positions, array $module): ?array
    {
        $questions = $quiz['questions'] ?? array();
        $results = array();
        $correct = 0;
        $missed_lessons = array();

        foreach ($questions as $qi => $question) {
            if (!array_key_exists((string) $qi, $answers) && !array_key_exists($qi, $answers)) {
                return null;
            }
            $raw = $answers[$qi] ?? $answers[(string) $qi];
            if (!is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
                return null;
            }
            $chosen = (int) $raw;
            if (!isset($question['choices'][$chosen])) {
                return null;
            }
            $right_index = null;
            foreach ($question['choices'] as $ci => $choice) {
                if (!empty($choice['correct'])) {
                    $right_index = $ci;
                }
            }
            $is_right = $chosen === $right_index;
            if ($is_right) {
                $correct++;
            } else {
                $position = (int) ($question['lesson'] ?? 0);
                if (isset($lesson_positions[$position])) {
                    $missed_lessons[$lesson_positions[$position]] = true;
                }
            }
            $results[] = array(
                'id' => (int) $qi,
                'prompt' => (string) ($question['prompt'] ?? ''),
                'chosen' => $chosen,
                'chosen_text' => (string) ($question['choices'][$chosen]['text'] ?? ''),
                'correct' => $is_right,
                'correct_text' => $right_index === null ? '' : (string) ($question['choices'][$right_index]['text'] ?? ''),
                'explanation' => (string) ($question['explanation'] ?? '')
            );
        }

        $count = count($questions);
        $score = $count > 0 ? round($correct * 100 / $count, 2) : 0.0;
        $lessons = array();

        foreach (array_keys($missed_lessons) as $item_index) {
            $lessons[] = array(
                'index' => $item_index,
                'title' => (string) ($module['items'][$item_index]['title'] ?? '')
            );
        }

        usort($lessons, function ($a, $b) {
            return $a['index'] <=> $b['index'];
        });

        return array(
            'correct_count' => $correct,
            'question_count' => $count,
            'score' => $score,
            'passing_score' => $passing_score,
            'passed' => $score >= $passing_score,
            'questions' => $results,
            'lessons' => $lessons
        );
    }

    /* ---------- Exercises ---------- */

    /**
     * Checks a response to an exercise. Returns array(error, done, outcome,
     * feedback, stored_response). A non-empty error means nothing is saved.
     */
    public static function check_exercise(array $item, $response): array
    {
        $type = (string) ($item['exercise_type'] ?? '');
        $data = is_array($item['data'] ?? null) ? $item['data'] : array();

        if (!is_array($response)) {
            return array('Something went wrong. Please try again.', false, '', array(), array());
        }

        switch ($type) {
            case 'checklist':
                return self::check_checklist($data, $response);
            case 'sorting':
                return self::check_sorting($data, $response);
            case 'choose_response':
                return self::check_choose($data, $response);
            case 'branching':
                return self::check_branching($data, $response);
            case 'written':
                return self::check_written($data, $response);
        }

        return array('This exercise cannot be answered here.', false, '', array(), array());
    }

    private static function check_checklist(array $data, array $response): array
    {
        $count = count($data['items'] ?? array());
        $ticked = array();

        foreach ($response['checked'] ?? array() as $index) {
            if (is_int($index) && $index >= 0 && $index < $count) {
                $ticked[$index] = true;
            }
        }

        if (count($ticked) < $count) {
            return array('Tick every item to finish this checklist.', false, '', array(), array());
        }

        $stored = array(
            'checked' => array_keys($ticked)
        );

        return array('', true, 'Completed', array(), $stored);
    }

    private static function check_sorting(array $data, array $response): array
    {
        $categories = array_values($data['categories'] ?? array());
        $cards = array_values($data['cards'] ?? array());
        $answers = is_array($response['answers'] ?? null) ? $response['answers'] : array();
        $feedback = array();
        $right = 0;
        $stored = array();

        foreach ($cards as $index => $card) {
            $answer = $answers[$index] ?? ($answers[(string) $index] ?? null);
            if (!is_string($answer) || !in_array($answer, $categories, true)) {
                return array('Choose a category for every card.', false, '', array(), array());
            }
            $is_right = $answer === ($card['category'] ?? null);
            if ($is_right) {
                $right++;
            }
            $stored[$index] = $answer;
            $feedback[] = array(
                'index' => $index,
                'correct' => $is_right,
                'category' => (string) ($card['category'] ?? ''),
                'explanation' => (string) ($card['explanation'] ?? '')
            );
        }

        $outcome = $right === count($cards) ? 'All Correct' : $right.' of '.count($cards).' Correct';

        return array('', true, $outcome, array(
            'cards' => $feedback,
            'right' => $right,
            'total' => count($cards)
        ), array(
            'answers' => $stored
        ));
    }

    private static function check_choose(array $data, array $response): array
    {
        $options = array_values($data['options'] ?? array());
        $choice = $response['choice'] ?? null;

        if (!is_int($choice) || !isset($options[$choice])) {
            return array('Choose a response.', false, '', array(), array());
        }

        $best = !empty($options[$choice]['best']);

        return array('', true, $best ? 'Best Response' : 'Other Response', array(
            'best' => $best,
            'feedback' => (string) ($options[$choice]['feedback'] ?? '')
        ), array(
            'choice' => $choice
        ));
    }

    /**
     * Walks the path of choice positions from the start node. Mid-path it
     * returns the feedback for the last choice and the next node; reaching an
     * end node finishes the exercise with that node's outcome.
     */
    private static function check_branching(array $data, array $response): array
    {
        $nodes = is_array($data['nodes'] ?? null) ? $data['nodes'] : array();
        $current = (string) ($data['start'] ?? '');
        $path = is_array($response['path'] ?? null) ? $response['path'] : array();
        $feedback = '';
        $visited = array();

        if ($path === array() || count($path) > 50) {
            return array('Choose an option.', false, '', array(), array());
        }

        foreach ($path as $step) {
            $node = $nodes[$current] ?? null;
            if (!is_array($node) || !empty($node['end']) || !is_int($step) || !isset($node['choices'][$step])) {
                return array('That choice is not available. Start the scenario again.', false, '', array(), array());
            }
            $choice = $node['choices'][$step];
            $visited[] = array(
                'node' => $current,
                'choice' => (string) ($choice['text'] ?? '')
            );
            $feedback = (string) ($choice['feedback'] ?? '');
            $current = (string) ($choice['next'] ?? '');
        }

        $node = $nodes[$current] ?? null;

        if (!is_array($node)) {
            return array('That choice is not available. Start the scenario again.', false, '', array(), array());
        }

        $ended = !empty($node['end']);
        $outcome = $ended ? ((($node['outcome'] ?? '') === 'good') ? 'Good Outcome' : 'Poor Outcome') : '';

        return array('', $ended, $outcome, array(
            'feedback' => $feedback,
            'node' => self::client_node($node),
            'ended' => $ended,
            'good' => $ended && ($node['outcome'] ?? '') === 'good'
        ), array(
            'path' => $path,
            'steps' => $visited,
            'end_node' => $current
        ));
    }

    public static function word_count(string $text): int
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        return is_array($words) ? count($words) : 0;
    }

    private static function check_written(array $data, array $response): array
    {
        $text = trim((string) ($response['text'] ?? ''));
        $min = max(0, (int) ($data['min_words'] ?? 0));
        $words = self::word_count($text);

        if ($text === '' || $words < $min) {
            return array('Write at least '.$min.' words. You have '.$words.'.', false, '', array(), array());
        }

        if (mb_strlen($text) > 20000) {
            return array('Keep your answer under 20,000 characters.', false, '', array(), array());
        }

        return array('', true, 'Submitted', array(
            'words' => $words
        ), array(
            'text' => $text,
            'words' => $words
        ));
    }

    /**
     * Checks an uploaded file against the exercise's accept list and size.
     * Returns array(error, ext, mime).
     */
    public static function check_upload(array $item, string $original_name, string $tmp_path, int $size): array
    {
        $data = is_array($item['data'] ?? null) ? $item['data'] : array();
        $accept = self::upload_accept($data);
        $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

        if ($ext === '' || !in_array($ext, $accept, true)) {
            return array('Upload one of these file types: '.strtoupper(implode(', ', $accept)).'.', '', '');
        }

        if ($size <= 0 || $size > self::upload_max_mb($data) * 1048576) {
            return array('The file must be smaller than '.self::upload_max_mb($data).' MB.', '', '');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp_path);

        if (!in_array($mime, self::UPLOAD_TYPES[$ext], true)) {
            return array('That file does not look like a '.strtoupper($ext).' file.', '', '');
        }

        return array('', $ext, $mime);
    }

    /** Whether every required item is done, given item index => item_state. */
    public static function all_required_done(array $module, array $states): bool
    {
        foreach ($module['items'] as $index => $item) {
            if (self::is_required($item) && ($states[$index] ?? '') !== 'Done') {
                return false;
            }
        }

        return true;
    }
}
