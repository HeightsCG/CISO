<?php
/**
 * The Content Library: modules (a title, details, one video, Draft or Published) and
 * their one or two multiple choice questions. Every method is scoped by the
 * firm. A module that loses its video or all its questions goes back to Draft.
 */
class TrainingLibraryModel extends Model
{
    const MAX_QUESTIONS = 2;

    const MAX_DETAILS = 10000;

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

    /** The Modules page: every module with its details and video, in the order programs teach them. */
    public function gallery(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'months_company_id' => $company_id
        );
        $sql = "SELECT m.id, m.title, m.module_status, m.module_details, m.video_key
                FROM training_modules m
                LEFT JOIN (SELECT module_id, MIN(month_number) AS first_month
                           FROM training_program_months
                           WHERE company_id = :months_company_id
                           GROUP BY module_id) pm ON pm.module_id = m.id
                WHERE m.company_id = :company_id
                ORDER BY pm.first_month IS NULL, pm.first_month, m.title, m.id";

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

    /**
     * What a module still needs before it can be published and sent: a written
     * lesson, a video, and at least one question. Returns the missing pieces in
     * reading order, or an empty list when the module is ready. A module can be
     * built up from drafts; this is only checked when it is made operational.
     */
    public function module_missing(int $module_id, int $company_id): array
    {
        $module = $this->get_module($module_id, $company_id);

        if ($module === null) {
            return array('the module');
        }

        $missing = array();

        if (trim((string) $module['module_details']) === '') {
            $missing[] = 'a written lesson';
        }

        if ((string) $module['video_key'] === '') {
            $missing[] = 'a video';
        }

        if (count($this->questions($module_id, $company_id)) === 0) {
            $missing[] = 'a question';
        }

        return $missing;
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

    public function create_module(int $company_id, string $title, string $module_details, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'title' => $title,
            'module_details' => $module_details,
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

    public function save_module(int $company_id, int $module_id, string $title, string $module_details, int $by): void
    {
        $data = array(
            'title' => $title,
            'module_details' => $module_details,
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

    /** Deletes the module and its questions and empties the months using it. What people already did stays in their history. */
    public function delete_module(int $company_id, int $module_id): void
    {
        $this->db->beginTransaction();

        try {
            $where = array(
                'used_module_id' => $module_id,
                'company_id' => $company_id
            );
            $data = array(
                'module_id' => null,
                'date_updated' => TrainingModel::now()
            );
            parent::update('training_program_months', $data, 'module_id = :used_module_id and company_id = :company_id', $where);

            $where = array(
                'module_id' => $module_id,
                'company_id' => $company_id
            );
            parent::delete_all('training_questions', 'module_id = :module_id and company_id = :company_id', $where);

            $where = array(
                'id' => $module_id,
                'company_id' => $company_id
            );
            parent::delete('training_modules', 'id = :id and company_id = :company_id', 1, $where);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
