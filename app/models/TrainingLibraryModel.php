<?php
/**
 * The Content Library: modules (a title, one video, Draft or Published) and
 * their one or two multiple choice questions. Every method is scoped by the
 * firm. A module that loses its video or all its questions goes back to Draft.
 */
class TrainingLibraryModel extends Model
{
    const MAX_QUESTIONS = 2;

    const MIN_CHOICES = 2;

    const MAX_CHOICES = 6;

    /** Library list: id, title, module_status. */
    public function modules(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT id, title, module_status
                FROM training_modules
                WHERE company_id = :company_id
                ORDER BY title, id";

        return parent::select($sql, $where);
    }

    public function get_module(int $module_id, int $company_id)
    {
        $where = array(
            'id' => $module_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_modules WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Questions in order, choices decoded to a list of strings. */
    public function questions(int $module_id, int $company_id): array
    {
        $where = array(
            'module_id' => $module_id,
            'company_id' => $company_id
        );
        $sql = "SELECT id, question_number, question_text, choices, correct_choice, explanation
                FROM training_questions
                WHERE module_id = :module_id and company_id = :company_id
                ORDER BY question_number";
        $rows = parent::select($sql, $where);

        foreach ($rows as $i => $row) {
            $choices = json_decode((string) $row['choices'], true);
            $rows[$i]['id'] = (int) $row['id'];
            $rows[$i]['choices'] = is_array($choices) ? array_values(array_map('strval', $choices)) : array();
            $rows[$i]['question_number'] = (int) $row['question_number'];
            $rows[$i]['correct_choice'] = (int) $row['correct_choice'];
        }

        return $rows;
    }

    public function create_module(int $company_id, string $title, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'title' => $title,
            'module_status' => 'Draft',
            'video_key' => '',
            'video_name' => '',
            'video_type' => '',
            'video_size' => 0,
            'created_by' => $by,
            'updated_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_modules', $data);
    }

    public function save_title(int $company_id, int $module_id, string $title, int $by): void
    {
        $data = array(
            'title' => $title,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $module_id,
            'company_id' => $company_id
        );
        parent::update('training_modules', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function save_question(int $company_id, int $module_id, int $question_number, string $question_text, array $choices, int $correct_choice, string $explanation): void
    {
        $params = array(
            'company_id' => $company_id,
            'module_id' => $module_id,
            'question_number' => $question_number,
            'question_text' => $question_text,
            'choices' => json_encode(array_values($choices)),
            'correct_choice' => $correct_choice,
            'explanation' => $explanation,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );
        $sql = "INSERT INTO training_questions (company_id, module_id, question_number, question_text, choices, correct_choice, explanation, date_created, date_updated)
                VALUES (:company_id, :module_id, :question_number, :question_text, :choices, :correct_choice, :explanation, :date_created, :date_updated)
                ON DUPLICATE KEY UPDATE question_text = VALUES(question_text), choices = VALUES(choices), correct_choice = VALUES(correct_choice),
                    explanation = VALUES(explanation), date_updated = VALUES(date_updated)";
        parent::sql($sql, $params);
    }

    /**
     * Writes the module's questions in order, keeping each unchanged question's
     * id so answers stay attached to the question that was asked.
     */
    public function replace_questions(int $company_id, int $module_id, array $questions): void
    {
        $existing = $this->questions($module_id, $company_id);
        $matched_ids = array();
        $used = array();

        foreach ($questions as $index => $question) {
            $matched_ids[$index] = 0;
            foreach ($existing as $row) {
                if (isset($used[$row['id']])) {
                    continue;
                }
                if ($this->same_question($row, $question)) {
                    $matched_ids[$index] = (int) $row['id'];
                    $used[$row['id']] = true;
                    break;
                }
            }
        }

        foreach (array_keys($questions) as $index) {
            if ($matched_ids[$index] > 0) {
                continue;
            }
            if (isset($existing[$index]) && !isset($used[$existing[$index]['id']])) {
                $matched_ids[$index] = (int) $existing[$index]['id'];
                $used[$existing[$index]['id']] = true;
            }
        }

        foreach ($existing as $row) {
            if (!isset($used[$row['id']])) {
                $where = array(
                    'id' => $row['id'],
                    'company_id' => $company_id
                );
                parent::delete('training_questions', 'id = :id and company_id = :company_id', 1, $where);
            }
        }

        foreach ($matched_ids as $index => $id) {
            if ($id < 1) {
                continue;
            }
            $data = array(
                'question_number' => 100 + $index,
                'date_updated' => TrainingModel::now()
            );
            $where = array(
                'id' => $id,
                'company_id' => $company_id
            );
            parent::update('training_questions', $data, 'id = :id and company_id = :company_id', $where);
        }

        foreach ($questions as $index => $question) {
            $id = $matched_ids[$index];

            if ($id > 0) {
                $data = array(
                    'question_number' => $index + 1,
                    'question_text' => $question['question_text'],
                    'choices' => json_encode(array_values($question['choices'])),
                    'correct_choice' => $question['correct_choice'],
                    'explanation' => $question['explanation'],
                    'date_updated' => TrainingModel::now()
                );
                $where = array(
                    'id' => $id,
                    'company_id' => $company_id
                );
                parent::update('training_questions', $data, 'id = :id and company_id = :company_id', $where);
            } else {
                $this->save_question($company_id, $module_id, $index + 1, $question['question_text'], $question['choices'], $question['correct_choice'], $question['explanation']);
            }
        }
    }

    /** Removes questions numbered above $keep. */
    public function trim_questions(int $company_id, int $module_id, int $keep): void
    {
        $where = array(
            'company_id' => $company_id,
            'module_id' => $module_id,
            'keep' => $keep
        );
        parent::delete_all('training_questions', 'company_id = :company_id and module_id = :module_id and question_number > :keep', $where);
    }

    private function same_question(array $existing, array $posted): bool
    {
        return (string) $existing['question_text'] === (string) $posted['question_text']
            && $existing['choices'] === array_values($posted['choices'])
            && (int) $existing['correct_choice'] === (int) $posted['correct_choice']
            && (string) $existing['explanation'] === (string) $posted['explanation'];
    }

    public function set_video(int $company_id, int $module_id, string $video_key, string $video_name, string $video_type, int $video_size, int $by): void
    {
        $data = array(
            'video_key' => $video_key,
            'video_name' => $video_name,
            'video_type' => $video_type,
            'video_size' => $video_size,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $module_id,
            'company_id' => $company_id
        );
        parent::update('training_modules', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function set_status(int $company_id, int $module_id, string $module_status, int $by): void
    {
        $data = array(
            'module_status' => $module_status,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $module_id,
            'company_id' => $company_id
        );
        parent::update('training_modules', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** The publish rule: a video and at least one question. */
    public function can_publish(int $module_id, int $company_id): bool
    {
        $module = $this->get_module($module_id, $company_id);

        return $module !== null
            && (string) $module['video_key'] !== ''
            && count($this->questions($module_id, $company_id)) > 0;
    }

    /** Puts a Published module back to Draft when it no longer meets the publish rule. */
    public function enforce_publish_rule(int $company_id, int $module_id, int $by): void
    {
        $module = $this->get_module($module_id, $company_id);

        if ($module !== null && $module['module_status'] === 'Published' && !$this->can_publish($module_id, $company_id)) {
            $this->set_status($company_id, $module_id, 'Draft', $by);
        }
    }
}
