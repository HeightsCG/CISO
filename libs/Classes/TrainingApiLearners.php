<?php
/**
 * Learner management (training_learners_*, staff with learners.manage) and
 * the player's learner actions (learn_*). Every learn_* action looks the
 * assignment up again through the signed-in account's own learner records,
 * so nothing posted can reach another person's work. With preview = 1 a
 * learn_* action is for staff trying a module: it checks and scores the same
 * way and writes nothing.
 */
trait TrainingApiLearners
{
    private $learners_model_instance = null;

    private function learners_model(): TrainingLearnersModel
    {
        if ($this->learners_model_instance === null) {
            $this->learners_model_instance = new TrainingLearnersModel();
        }

        return $this->learners_model_instance;
    }

    private function learner_fields(): array
    {
        return array(
            'first_name' => $this->t_input('first_name'),
            'last_name' => $this->t_input('last_name'),
            'email' => $this->t_input('email'),
            'department' => $this->t_input('department'),
            'job_title' => $this->t_input('job_title'),
            'manager_learner_id' => $this->t_int('manager_learner_id'),
            'is_manager' => $this->t_input('is_manager') === '1'
        );
    }

    private function invite_extra(string $raw_token): array
    {
        if ($raw_token === '') {
            return array();
        }

        if (Main::get_environment() === 'production') {
            return array(
                'invite_note' => 'A sign-in account was created. The invite is sent with their first training email.'
            );
        }

        return array(
            'invite_url' => TrainingLearnersModel::invite_url($raw_token)
        );
    }

    /* ---------- Staff: learners ---------- */

    public function training_learners_listAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        $client_id = $this->t_int('client_id');

        if ($this->t_client_or_fail($client_id) === null) {
            return;
        }

        $rows = $this->learners_model()->list_learners(TrainingAccess::firm_id(), $client_id);
        $learners = array();

        foreach ($rows as $row) {
            $learners[] = array(
                'id' => (int) $row['id'],
                'name' => trim($row['first_name'].' '.$row['last_name']),
                'email' => $row['email'],
                'department' => $row['department'],
                'job_title' => $row['job_title'],
                'is_manager' => (int) $row['is_manager'] === 1,
                'manager_name' => (string) $row['manager_name'],
                'status' => $row['learner_status'],
                'program_count' => (int) $row['program_count']
            );
        }

        $this->t_ok('', array(
            'learners' => $learners,
            'programs' => $this->learners_model()->programs_for_client(TrainingAccess::firm_id(), $client_id),
            'managers' => $this->learners_model()->manager_choices(TrainingAccess::firm_id(), $client_id)
        ));
    }

    public function training_learners_saveAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        $client_id = $this->t_int('client_id');
        $learner_id = $this->t_int('learner_id');

        if ($this->t_client_or_fail($client_id) === null) {
            return;
        }

        list($error, $id, $invite, $created) = $this->learners_model()->save_learner(TrainingAccess::firm_id(), $client_id, $learner_id, $this->learner_fields(), 'Manual', TrainingAccess::user_id());

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $this->t_ok($created ? 'Learner added' : 'Learner saved', array_merge(array(
            'learner_id' => $id
        ), $this->invite_extra($invite)));
    }

    public function training_learners_statusAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        $status = $this->t_input('learner_status');
        $error = $this->learners_model()->set_status(TrainingAccess::firm_id(), $this->t_int('learner_id'), $status, $this->t_input('reason'), TrainingAccess::user_id());

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $messages = array(
            'Active' => 'Learner resumed',
            'Paused' => 'Learner paused',
            'Removed' => 'Learner removed'
        );
        $this->t_ok($messages[$status]);
    }

    public function training_learners_inviteAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        list($error, $raw) = $this->learners_model()->new_invite(TrainingAccess::firm_id(), $this->t_int('learner_id'), TrainingAccess::user_id());

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $this->t_ok('New invite link made', $this->invite_extra($raw));
    }

    public function training_learners_enrollAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        $ids = $this->t_json_input('learner_ids');

        if (!is_array($ids) || count($ids) === 0) {
            $this->t_fail('Choose at least one learner.');
            return;
        }

        list($error, $enrolled, $already, $skipped) = $this->learners_model()->enroll(TrainingAccess::firm_id(), $this->t_int('program_id'), $ids, TrainingAccess::user_id());

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $parts = array($enrolled.' enrolled');

        if ($already > 0) {
            $parts[] = $already.' already enrolled';
        }

        if ($skipped > 0) {
            $parts[] = $skipped.' not eligible';
        }

        $this->t_ok(implode(', ', $parts), array(
            'enrolled' => $enrolled,
            'already' => $already,
            'skipped' => $skipped
        ));
    }

    /** Reads the uploaded CSV (file upload, so it arrives by raw $.post) and returns the checked rows. Writes nothing. */
    public function training_learners_csv_previewAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        $client_id = $this->t_int('client_id');

        if ($this->t_client_or_fail($client_id) === null) {
            return;
        }

        if (!isset($_FILES['csv_file']) || !is_array($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $this->t_fail('Choose a CSV file.');
            return;
        }

        if ((int) $_FILES['csv_file']['size'] > 2097152) {
            $this->t_fail('The file must be smaller than 2 MB.');
            return;
        }

        if (strtolower(pathinfo((string) $_FILES['csv_file']['name'], PATHINFO_EXTENSION)) !== 'csv') {
            $this->t_fail('Upload a .csv file.');
            return;
        }

        $text = (string) file_get_contents($_FILES['csv_file']['tmp_name']);

        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        list($error, $rows) = TrainingLearnersModel::parse_csv($text);

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $checked = $this->learners_model()->preview_csv(TrainingAccess::firm_id(), $client_id, $rows);
        $counts = array(
            'Add' => 0,
            'Update' => 0,
            'Skip' => 0
        );

        foreach ($checked as $row) {
            $counts[$row['action']]++;
        }

        $this->t_ok('', array(
            'rows' => $checked,
            'counts' => $counts
        ));
    }

    /** Applies previewed rows. They are checked again here; rows with errors are skipped. */
    public function training_learners_csv_applyAction()
    {
        if (!TrainingAccess::api_allows('learners.manage')) {
            return;
        }

        $client_id = $this->t_int('client_id');

        if ($this->t_client_or_fail($client_id) === null) {
            return;
        }

        $rows = $this->t_json_input('rows');

        if (!is_array($rows) || count($rows) === 0 || count($rows) > 5000) {
            $this->t_fail('Preview the file again.');
            return;
        }

        $clean = array();

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $entry = array(
                'line' => (int) ($row['line'] ?? 0)
            );
            foreach (TrainingLearnersModel::CSV_COLUMNS as $column) {
                $entry[$column] = is_scalar($row[$column] ?? null) ? (string) $row[$column] : '';
            }
            $clean[] = $entry;
        }

        $result = $this->learners_model()->apply_csv(TrainingAccess::firm_id(), $client_id, $clean, TrainingAccess::user_id());
        $invites = array();

        if (Main::get_environment() !== 'production') {
            $invites = $result['invites'];
        }

        $this->t_ok($result['added'].' added, '.$result['updated'].' updated, '.$result['skipped'].' skipped', array(
            'added' => $result['added'],
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
            'invites' => $invites
        ));
    }

    /* ---------- Learner: player ---------- */

    /**
     * The context for a learn_* call: the assignment (or preview), the filled
     * module and the item. Refuses and returns null when the caller may not
     * act on it. For writes the assignment must not be Completed.
     */
    private function learn_context(bool $for_write = true)
    {
        $item_index = $this->t_int('item_index');

        if ($this->t_input('preview') === '1') {
            if (!TrainingAccess::is_staff()) {
                $this->t_fail('You do not have access to this.');
                return null;
            }
            $loaded = $this->learners_model()->preview_module(TrainingAccess::firm_id(), $this->t_int('module_id'), $this->t_int('program_id'));
            if ($loaded === null) {
                $this->t_fail('Module not found.');
                return null;
            }
            list($module, $program_id) = $loaded;
            $assignment = null;
        } else {
            $assignment = $this->learners_model()->owned_assignment(TrainingAccess::firm_id(), TrainingAccess::user_id(), $this->t_int('assignment_id'));
            if ($assignment === null) {
                $this->t_fail('This training is not available.');
                return null;
            }
            if ($for_write && $assignment['assignment_status'] === 'Completed') {
                $this->t_fail('This training is already complete.');
                return null;
            }
            $version = $this->training_model()->get_version((int) $assignment['module_version_id'], TrainingAccess::firm_id());
            $module = $version === null ? null : TrainingPlayer::decode((string) $version['content']);
            if ($module === null) {
                $this->t_fail('This training is not available.');
                return null;
            }
            $program_id = (int) $assignment['program_id'];
            $module = TrainingPlayer::fill($module, $this->training_model()->merge_values(TrainingAccess::firm_id(), (int) $assignment['learner_client_id'], $program_id));
        }

        if (!isset($module['items'][$item_index])) {
            $this->t_fail('Something went wrong. Please try again.');
            return null;
        }

        return array(
            'assignment' => $assignment,
            'module' => $module,
            'program_id' => $program_id,
            'item_index' => $item_index,
            'item' => $module['items'][$item_index]
        );
    }

    /** After an item is done: completes the assignment when every required item is. */
    private function learn_finish_check(array $context): bool
    {
        if ($context['assignment'] === null) {
            return false;
        }

        $states = array();

        foreach ($this->learners_model()->progress(TrainingAccess::firm_id(), (int) $context['assignment']['id']) as $index => $row) {
            $states[$index] = $row['item_state'];
        }

        if (!TrainingPlayer::all_required_done($context['module'], $states)) {
            return false;
        }

        return $this->learners_model()->complete_assignment(TrainingAccess::firm_id(), $context['assignment'], TrainingAccess::user_id());
    }

    private function learn_state(array $context): array
    {
        if ($context['assignment'] === null) {
            return array(
                'item_state' => '',
                'data' => array()
            );
        }

        $progress = $this->learners_model()->progress(TrainingAccess::firm_id(), (int) $context['assignment']['id']);

        return $progress[$context['item_index']] ?? array(
            'item_state' => '',
            'data' => array()
        );
    }

    /** Saves that a step was opened; a lesson counts as done once opened. Clears it from any quiz review list. */
    public function learn_progressAction()
    {
        $context = $this->learn_context();

        if ($context === null) {
            return;
        }

        if ($context['assignment'] === null) {
            $this->t_ok('', array(
                'completed' => false
            ));
            return;
        }

        $is_lesson = ($context['item']['type'] ?? '') === 'lesson';
        $current = $this->learn_state($context);
        $state = $current['item_state'] === 'Done' || $is_lesson ? 'Done' : 'Viewed';
        $this->learners_model()->save_progress(TrainingAccess::firm_id(), $context['assignment'], $context['item_index'], $state, $current['data']);

        if ($is_lesson) {
            $all = $this->learners_model()->progress(TrainingAccess::firm_id(), (int) $context['assignment']['id']);
            foreach ($all as $index => $row) {
                $review = $row['data']['review'] ?? array();
                if (is_array($review) && in_array($context['item_index'], $review, true)) {
                    $row['data']['review'] = array_values(array_diff($review, array($context['item_index'])));
                    $this->learners_model()->save_progress(TrainingAccess::firm_id(), $context['assignment'], $index, $row['item_state'], $row['data']);
                }
            }
        }

        $this->t_ok('', array(
            'item_state' => $state,
            'completed' => $this->learn_finish_check($context)
        ));
    }

    public function learn_exerciseAction()
    {
        $context = $this->learn_context();

        if ($context === null) {
            return;
        }

        if (($context['item']['type'] ?? '') !== 'exercise' || ($context['item']['exercise_type'] ?? '') === 'upload') {
            $this->t_fail('Something went wrong. Please try again.');
            return;
        }

        list($error, $done, $outcome, $feedback, $stored) = TrainingPlayer::check_exercise($context['item'], $this->t_json_input('response'));

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        $completed = false;

        if ($context['assignment'] !== null) {
            if ($done) {
                $this->learners_model()->add_exercise_result(TrainingAccess::firm_id(), $context['assignment'], $context['item_index'], (string) $context['item']['exercise_type'], $stored, $outcome, '', '', TrainingAccess::user_id());
                $current = $this->learn_state($context);
                $this->learners_model()->save_progress(TrainingAccess::firm_id(), $context['assignment'], $context['item_index'], 'Done', $current['data']);
                $completed = $this->learn_finish_check($context);
            }
        }

        $this->t_ok('', array(
            'done' => $done,
            'outcome' => $outcome,
            'feedback' => $feedback,
            'completed' => $completed
        ));
    }

    public function learn_uploadAction()
    {
        $context = $this->learn_context();

        if ($context === null) {
            return;
        }

        if (($context['item']['type'] ?? '') !== 'exercise' || ($context['item']['exercise_type'] ?? '') !== 'upload') {
            $this->t_fail('Something went wrong. Please try again.');
            return;
        }

        if (!isset($_FILES['upload_file']) || !is_array($_FILES['upload_file']) || $_FILES['upload_file']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['upload_file']['tmp_name'])) {
            $this->t_fail('Choose a file to upload.');
            return;
        }

        $original = basename(str_replace('\\', '/', (string) $_FILES['upload_file']['name']));
        list($error, $ext, $mime) = TrainingPlayer::check_upload($context['item'], $original, (string) $_FILES['upload_file']['tmp_name'], (int) $_FILES['upload_file']['size']);

        if ($error !== '') {
            $this->t_fail($error);
            return;
        }

        if ($context['assignment'] === null) {
            $this->t_ok('', array(
                'done' => true,
                'outcome' => 'Submitted',
                'completed' => false
            ));
            return;
        }

        $firm = TrainingAccess::firm_id();
        $key = 'training/'.$firm.'/'.(int) $context['assignment']['learner_id'].'/'.bin2hex(random_bytes(16)).'.'.$ext;

        if (!self::store_training_file($key, (string) $_FILES['upload_file']['tmp_name'], $mime)) {
            $this->t_fail('The file could not be saved. Please try again.');
            return;
        }

        $safe_name = preg_replace('/[^\w.\- ]+/u', '_', $original);
        $this->learners_model()->add_exercise_result($firm, $context['assignment'], $context['item_index'], 'upload', array(
            'mime' => $mime,
            'size' => (int) $_FILES['upload_file']['size']
        ), 'Submitted', $key, (string) $safe_name, TrainingAccess::user_id());
        $current = $this->learn_state($context);
        $this->learners_model()->save_progress($firm, $context['assignment'], $context['item_index'], 'Done', $current['data']);

        $this->t_ok('', array(
            'done' => true,
            'outcome' => 'Submitted',
            'completed' => $this->learn_finish_check($context)
        ));
    }

    /**
     * Private storage for learner uploads. S3 (private object) in production
     * when configured; elsewhere a folder beside the app, outside public/, so a
     * development run never writes to a real bucket. Files are never served
     * from here directly.
     */
    private static function store_training_file(string $key, string $tmp_path, string $mime): bool
    {
        if (Main::get_environment() === 'production' && S3Service::configured()) {
            return S3Service::put_private($key, $tmp_path, $mime);
        }

        $path = self::local_training_path($key);
        $dir = dirname($path);

        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            return false;
        }

        return move_uploaded_file($tmp_path, $path) || copy($tmp_path, $path);
    }

    private static function local_training_path(string $key): string
    {
        return dirname(Main::app_path()).'/training-private/'.$key;
    }

    /** Starts (or resumes) a quiz attempt: questions in a fresh shuffled order, without answers. */
    public function learn_quiz_startAction()
    {
        $context = $this->learn_context();

        if ($context === null) {
            return;
        }

        if (($context['item']['type'] ?? '') !== 'quiz') {
            $this->t_fail('Something went wrong. Please try again.');
            return;
        }

        $quiz = $context['item'];

        if ($context['assignment'] === null) {
            $order = TrainingPlayer::shuffle_order($quiz);
            $this->t_ok('', array(
                'questions' => TrainingPlayer::client_questions($quiz, $order)
            ));
            return;
        }

        $firm = TrainingAccess::firm_id();
        $current = $this->learn_state($context);
        $gate = $this->quiz_gate($context, $current);

        if ($gate !== null) {
            $this->t_fail($gate['message']);
            return;
        }

        $order = $current['data']['order'] ?? null;

        if (!TrainingPlayer::valid_order($quiz, $order)) {
            $order = TrainingPlayer::shuffle_order($quiz);
            $current['data']['order'] = $order;
            $this->learners_model()->save_progress($firm, $context['assignment'], $context['item_index'], $current['item_state'] === 'Done' ? 'Done' : 'Viewed', $current['data']);
        }

        $this->t_ok('', array(
            'questions' => TrainingPlayer::client_questions($quiz, $order)
        ));
    }

    /** Why a new attempt may not start (passed, out of retakes, lessons to review), or null. */
    private function quiz_gate(array $context, array $current)
    {
        $firm = TrainingAccess::firm_id();
        $attempts = $this->learners_model()->quiz_attempts($firm, (int) $context['assignment']['id'], $context['item_index']);

        foreach ($attempts as $attempt) {
            if ((int) $attempt['passed'] === 1) {
                return array(
                    'message' => 'You have already passed this quiz.'
                );
            }
        }

        $settings = $this->training_model()->settings_values($firm, $context['program_id']);
        $allowed = 1 + max(0, (int) ($settings['retake_limit'] ?? 0));

        if (count($attempts) >= $allowed) {
            return array(
                'message' => $this->contact_message($context)
            );
        }

        $review = $current['data']['review'] ?? array();

        if (is_array($review) && count($review) > 0) {
            return array(
                'message' => 'Review the lessons listed before you retake the quiz.'
            );
        }

        return null;
    }

    private function contact_message(array $context): string
    {
        $values = $this->training_model()->merge_values(TrainingAccess::firm_id(), (int) ($context['assignment']['learner_client_id'] ?? 0), $context['program_id']);

        return TrainingModel::fill_merge_fields('You have used every attempt for this quiz. Please contact {{REPORTING_CONTACT}} for help.', $values)[0];
    }

    public function learn_quiz_submitAction()
    {
        $context = $this->learn_context();

        if ($context === null) {
            return;
        }

        if (($context['item']['type'] ?? '') !== 'quiz') {
            $this->t_fail('Something went wrong. Please try again.');
            return;
        }

        $firm = TrainingAccess::firm_id();
        $answers = $this->t_json_input('answers');
        $settings = $this->training_model()->settings_values($firm, $context['program_id']);
        $passing = (float) ($settings['passing_score'] ?? 80);
        $retake_limit = max(0, (int) ($settings['retake_limit'] ?? 0));

        if (!is_array($answers)) {
            $this->t_fail('Answer every question.');
            return;
        }

        $result = TrainingPlayer::score_quiz($context['item'], $answers, $passing, TrainingPlayer::lesson_positions($context['module']), $context['module']);

        if ($result === null) {
            $this->t_fail('Answer every question.');
            return;
        }

        if ($context['assignment'] === null) {
            $result['attempts_left'] = $retake_limit;
            $result['completed'] = false;
            $result['exhausted'] = false;
            $this->t_ok('', $result);
            return;
        }

        $current = $this->learn_state($context);
        $order = $current['data']['order'] ?? null;

        if (!TrainingPlayer::valid_order($context['item'], $order)) {
            $this->t_fail('Start the quiz again.');
            return;
        }

        $gate = $this->quiz_gate($context, $current);

        if ($gate !== null) {
            $this->t_fail($gate['message']);
            return;
        }

        $attempts = $this->learners_model()->quiz_attempts($firm, (int) $context['assignment']['id'], $context['item_index']);
        $number = count($attempts) + 1;
        $clean_answers = array();

        foreach ($result['questions'] as $question) {
            $clean_answers[(string) $question['id']] = $question['chosen'];
        }

        $this->learners_model()->add_quiz_attempt($firm, $context['assignment'], $context['item_index'], $number, $order, $clean_answers, $result, TrainingAccess::user_id());
        unset($current['data']['order']);
        $left = 1 + $retake_limit - $number;

        if ($result['passed']) {
            $current['data']['review'] = array();
            $this->learners_model()->save_progress($firm, $context['assignment'], $context['item_index'], 'Done', $current['data']);
        } else {
            $current['data']['review'] = $left > 0 ? array_column($result['lessons'], 'index') : array();
            $this->learners_model()->save_progress($firm, $context['assignment'], $context['item_index'], 'Viewed', $current['data']);
        }

        $result['attempt_number'] = $number;
        $result['attempts_left'] = max(0, $left);
        $result['exhausted'] = !$result['passed'] && $left <= 0;
        $result['contact_message'] = $result['exhausted'] ? $this->contact_message($context) : '';
        $result['completed'] = $result['passed'] ? $this->learn_finish_check($context) : false;
        $this->t_ok('', $result);
    }

    public function learn_signoffAction()
    {
        $context = $this->learn_context();

        if ($context === null) {
            return;
        }

        if (($context['item']['type'] ?? '') !== 'signoff') {
            $this->t_fail('Something went wrong. Please try again.');
            return;
        }

        $name = preg_replace('/\s+/u', ' ', $this->t_input('signed_name'));

        if (mb_strlen($name) < 3 || mb_strlen($name) > 250) {
            $this->t_fail('Type your full name.');
            return;
        }

        if ($this->t_input('agreed') !== '1') {
            $this->t_fail('Tick the box to confirm you agree.');
            return;
        }

        if ($context['assignment'] === null) {
            $this->t_ok('Signed', array(
                'completed' => false
            ));
            return;
        }

        $firm = TrainingAccess::firm_id();
        $current = $this->learn_state($context);

        if ($current['item_state'] !== 'Done') {
            $this->learners_model()->add_signoff($firm, $context['assignment'], $context['item_index'], (string) ($context['item']['policy_text'] ?? ''), $name, $this->get_ip_address(), TrainingAccess::user_id());
            $this->learners_model()->save_progress($firm, $context['assignment'], $context['item_index'], 'Done', $current['data']);
        }

        $this->t_ok('Signed', array(
            'completed' => $this->learn_finish_check($context)
        ));
    }
}
