<?php
/**
 * Content Library actions for ApiController. Firm staff only; every module
 * is looked up inside the caller's firm.
 */
trait TrainingApiLibrary
{
    private $training_library_model = null;

    private function library_model(): TrainingLibraryModel
    {
        if ($this->training_library_model === null) {
            $this->training_library_model = new TrainingLibraryModel();
        }

        return $this->training_library_model;
    }

    /** The module when the caller's firm owns it; refuses otherwise. */
    private function library_module_or_fail(int $module_id)
    {
        $module = $module_id > 0 ? $this->library_model()->get_module($module_id, TrainingAccess::firm_id()) : null;

        if ($module === null) {
            $this->t_fail('Module not found.');
        }

        return $module;
    }

    /** The module as the module page reads it. */
    private function library_payload(int $module_id): array
    {
        $firm = TrainingAccess::firm_id();
        $module = $this->library_model()->get_module($module_id, $firm);
        $questions = array();

        foreach ($this->library_model()->questions($module_id, $firm) as $question) {
            $questions[] = array(
                'question_number' => $question['question_number'],
                'question_text' => $question['question_text'],
                'choices' => $question['choices'],
                'correct_choice' => $question['correct_choice'],
                'explanation' => $question['explanation']
            );
        }

        return array(
            'id' => (int) $module['id'],
            'title' => $module['title'],
            'module_details' => (string) $module['module_details'],
            'module_status' => $module['module_status'],
            'video' => (string) $module['video_key'] === '' ? null : array(
                'name' => $module['video_name'],
                'size' => (int) $module['video_size'],
                'url' => TrainingVideo::staff_url((int) $module['id'], (string) $module['video_key'])
            ),
            'questions' => $questions
        );
    }

    public function training_library_listAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if (!$this->t_ready()) {
            $this->t_ok('', array(
                'modules' => array()
            ));
            exit;
        }

        $modules = array();

        foreach ($this->library_model()->gallery(TrainingAccess::firm_id()) as $row) {
            $modules[] = array(
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'module_status' => $row['module_status'],
                'module_details' => (string) $row['module_details'],
                'video_url' => (string) $row['video_key'] === '' ? '' : TrainingVideo::staff_url((int) $row['id'], (string) $row['video_key'])
            );
        }

        $this->t_ok('', array(
            'modules' => $modules
        ));
        exit;
    }

    public function training_library_createAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $title = preg_replace('/\s+/', ' ', $this->t_input('title'));
        $details = str_replace("\r\n", "\n", $this->t_input('module_details'));

        if ($title === '') {
            $this->t_fail('Enter a title.');
            exit;
        }

        if (mb_strlen($title) > 150) {
            $this->t_fail('The title is too long.');
            exit;
        }

        if (mb_strlen($details) > TrainingLibraryModel::MAX_DETAILS) {
            $this->t_fail('The details are too long.');
            exit;
        }

        $id = $this->library_model()->create_module(TrainingAccess::firm_id(), $title, $details, TrainingAccess::user_id());

        $this->t_ok('Module created.', array(
            'module_id' => $id
        ));
        exit;
    }

    public function training_library_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if ($this->library_module_or_fail($this->t_int('module_id')) === null) {
            exit;
        }

        $this->t_ok('', array(
            'module' => $this->library_payload($this->t_int('module_id'))
        ));
        exit;
    }

    /**
     * Saves the title, details (kept as they are when not posted) and
     * questions. questions is a JSON list of one or two
     * objects: question_text, choices (list of strings), correct_choice
     * (index into choices) and explanation.
     */
    public function training_library_saveAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $module = $this->library_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            exit;
        }

        $title = preg_replace('/\s+/', ' ', $this->t_input('title'));
        $details = isset($this->post['module_details']) ? str_replace("\r\n", "\n", $this->t_input('module_details')) : (string) $module['module_details'];
        $posted = $this->t_json('questions');

        if ($title === '') {
            $this->t_fail('Enter a title.');
            exit;
        }

        if (mb_strlen($title) > 150) {
            $this->t_fail('The title is too long.');
            exit;
        }

        if (mb_strlen($details) > TrainingLibraryModel::MAX_DETAILS) {
            $this->t_fail('The details are too long.');
            exit;
        }

        if (!is_array($posted) || count($posted) > TrainingLibraryModel::MAX_QUESTIONS) {
            $this->t_fail('A module has one or two questions.');
            exit;
        }

        list($error, $questions) = self::library_clean_questions($posted);

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $id = (int) $module['id'];
        $this->library_model()->save_module($firm, $id, $title, $details, TrainingAccess::user_id());

        foreach ($questions as $index => $question) {
            $this->library_model()->save_question($firm, $id, $index + 1, $question['question_text'], $question['choices'], $question['correct_choice'], $question['explanation']);
        }

        $this->library_model()->trim_questions($firm, $id, count($questions));
        (new TrainingSendsModel())->finish_answered_sends($firm, $id, count($questions) > 0 ? range(1, count($questions)) : array());

        $this->t_ok('Module saved.', array(
            'module' => $this->library_payload($id)
        ));
        exit;
    }

    /** Joins a short list into prose: "a, b and c". */
    private static function readable_list(array $items): string
    {
        $count = count($items);

        if ($count <= 1) {
            return implode('', $items);
        }

        return implode(', ', array_slice($items, 0, $count - 1)).' and '.$items[$count - 1];
    }

    /** Checks posted questions. Returns array(error, clean list). */
    private static function library_clean_questions(array $posted): array
    {
        $clean = array();

        foreach (array_values($posted) as $index => $question) {
            $label = 'Question '.($index + 1);

            if (!is_array($question)) {
                return array($label.' could not be read.', array());
            }

            $text = trim(preg_replace('/\s+/', ' ', (string) ($question['question_text'] ?? '')));
            $explanation = trim(preg_replace('/\s+/', ' ', (string) ($question['explanation'] ?? '')));
            $choices = array();

            foreach ((is_array($question['choices'] ?? null) ? $question['choices'] : array()) as $choice) {
                $choice = trim(preg_replace('/\s+/', ' ', (string) $choice));
                if ($choice !== '') {
                    $choices[] = $choice;
                }
            }

            $correct = $question['correct_choice'] ?? null;

            if ($text === '') {
                return array('Enter the text of '.$label.'.', array());
            }

            if (mb_strlen($text) > 1000) {
                return array($label.' is too long.', array());
            }

            if (count($choices) < TrainingLibraryModel::MIN_CHOICES || count($choices) > TrainingLibraryModel::MAX_CHOICES) {
                return array($label.' needs between '.TrainingLibraryModel::MIN_CHOICES.' and '.TrainingLibraryModel::MAX_CHOICES.' answer choices.', array());
            }

            foreach ($choices as $choice) {
                if (mb_strlen($choice) > 500) {
                    return array('An answer choice in '.$label.' is too long.', array());
                }
            }

            if (count(array_unique(array_map('mb_strtolower', $choices))) !== count($choices)) {
                return array('Two answer choices in '.$label.' are the same.', array());
            }

            if (!is_numeric($correct) || (int) $correct < 0 || (int) $correct >= count($choices)) {
                return array('Choose the right answer for '.$label.'.', array());
            }

            if ($explanation === '') {
                return array('Enter the explanation for '.$label.'.', array());
            }

            if (mb_strlen($explanation) > 500) {
                return array('The explanation for '.$label.' is too long.', array());
            }

            $clean[] = array(
                'question_text' => $text,
                'choices' => $choices,
                'correct_choice' => (int) $correct,
                'explanation' => $explanation
            );
        }

        return array('', $clean);
    }

    public function training_library_publishAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $module = $this->library_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $missing = $this->library_model()->module_missing((int) $module['id'], $firm);

        if (count($missing) > 0) {
            $this->t_fail('This module still needs '.self::readable_list($missing).' before it can be published.');
            exit;
        }

        $this->library_model()->set_status($firm, (int) $module['id'], 'Published', TrainingAccess::user_id());

        $this->t_ok('Module published.', array(
            'module' => $this->library_payload((int) $module['id'])
        ));
        exit;
    }

    public function training_library_unpublishAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $module = $this->library_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            exit;
        }

        $this->library_model()->set_status(TrainingAccess::firm_id(), (int) $module['id'], 'Draft', TrainingAccess::user_id());

        $this->t_ok('Module moved to Draft.', array(
            'module' => $this->library_payload((int) $module['id'])
        ));
        exit;
    }

    /** Deletes a module with its questions and video. */
    public function training_library_deleteAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $module = $this->library_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            exit;
        }

        $this->library_model()->delete_module(TrainingAccess::firm_id(), (int) $module['id']);
        TrainingVideo::delete((string) $module['video_key']);

        $this->t_ok('Module deleted.');
        exit;
    }

    /**
     * Uploads or replaces the video: multipart POST of video_file, module_id
     * and csrf_token (a file upload, so the page posts FormData directly).
     */
    public function training_library_video_uploadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $module = $this->library_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            exit;
        }

        $file = $_FILES['video_file'] ?? null;

        if (!is_array($file) || is_array($file['error'] ?? null) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $this->t_fail((int) ($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'That video is too large.' : 'Choose a video to upload.');
            exit;
        }

        if ((int) $file['size'] <= 0 || (int) $file['size'] > TrainingVideo::MAX_BYTES) {
            $this->t_fail('That video is too large.');
            exit;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string) finfo_file($finfo, (string) $file['tmp_name']);
        finfo_close($finfo);

        if (!array_key_exists($mime, TrainingVideo::TYPES)) {
            $this->t_fail('Upload an MP4, WebM or MOV video.');
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $id = (int) $module['id'];
        $key = TrainingVideo::new_key($firm, $id, TrainingVideo::TYPES[$mime]);

        if (!TrainingVideo::store($key, (string) $file['tmp_name'], $mime)) {
            $this->t_fail('The video could not be stored.');
            exit;
        }

        $name = mb_substr(preg_replace('/[^\w.\- ()]+/u', '_', basename((string) $file['name'])), 0, 255);
        $this->library_model()->set_video($firm, $id, $key, $name, $mime, (int) $file['size'], TrainingAccess::user_id());
        TrainingVideo::delete((string) $module['video_key']);

        $this->t_ok('Video uploaded.', array(
            'module' => $this->library_payload($id)
        ));
        exit;
    }

    public function training_library_video_removeAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $module = $this->library_module_or_fail($this->t_int('module_id'));

        if ($module === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $id = (int) $module['id'];
        $this->library_model()->set_video($firm, $id, '', '', '', 0, TrainingAccess::user_id());
        TrainingVideo::delete((string) $module['video_key']);

        $this->t_ok('Video removed.', array(
            'module' => $this->library_payload($id)
        ));
        exit;
    }
}
