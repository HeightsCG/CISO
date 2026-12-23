<?php
/**
 * Monthly sends: one row per person, client assignment and program month,
 * holding the emailed link's token, the due date, and when the video was
 * watched and the training finished. Answers are kept as text copies so a
 * later edit of the module never changes what someone answered. The
 * client panel's Done / Not Done is read from here.
 */
class TrainingSendsModel extends Model
{
    /** A send by its emailed token, with the person still live, or null. */
    public function by_token(string $token)
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }

        $where = array(
            'send_token' => $token
        );
        $sql = "SELECT s.*, pe.person_name, pe.email
                FROM training_sends s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                JOIN companies c ON c.id = s.client_id and c.parent_company_id = s.company_id and c.deleted = 0
                WHERE s.send_token = :send_token";
        $rows = parent::select($sql, $where);

        if (count($rows) !== 1 || !hash_equals((string) $rows[0]['send_token'], $token)) {
            return null;
        }

        return $rows[0];
    }

    public function get_send(int $send_id, int $company_id)
    {
        $where = array(
            'id' => $send_id,
            'company_id' => $company_id
        );
        $rows = parent::select("SELECT * FROM training_sends WHERE id = :id and company_id = :company_id", $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function has_send(int $client_program_id, int $person_id, int $month_number): bool
    {
        $where = array(
            'client_program_id' => $client_program_id,
            'person_id' => $person_id,
            'month_number' => $month_number
        );
        $sql = "SELECT COUNT(*) AS found FROM training_sends
                WHERE client_program_id = :client_program_id and person_id = :person_id and month_number = :month_number";
        $rows = parent::select($sql, $where);

        return (int) $rows[0]['found'] > 0;
    }

    /** Creates a send with a new token. Returns its id, or 0 when this person already has this month. */
    public function create_send(int $company_id, int $client_id, int $person_id, int $client_program_id, int $month_number, int $module_id, string $module_title, string $calendar_month, string $due_at): int
    {
        if ($this->has_send($client_program_id, $person_id, $month_number)) {
            return 0;
        }

        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'person_id' => $person_id,
            'client_program_id' => $client_program_id,
            'month_number' => $month_number,
            'module_id' => $module_id,
            'module_title' => mb_substr($module_title, 0, 150),
            'calendar_month' => $calendar_month,
            'send_token' => bin2hex(random_bytes(32)),
            'due_at' => $due_at,
            'emailed_at' => null,
            'video_done_at' => null,
            'finished_at' => null,
            'date_created' => TrainingModel::now()
        );

        return (int) parent::insert('training_sends', $data);
    }

    /** Sends not emailed yet and not past due, with the person, grouped later by person. */
    public function unemailed(int $company_id, string $now): array
    {
        $where = array(
            'company_id' => $company_id,
            'now' => $now
        );
        $sql = "SELECT s.*, pe.person_name, pe.email
                FROM training_sends s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                WHERE s.company_id = :company_id and s.emailed_at IS NULL and s.finished_at IS NULL and s.due_at > :now
                ORDER BY s.person_id, s.id";

        return parent::select($sql, $where);
    }

    /** Firms that still have a send waiting to be emailed and not past due. */
    public function firms_awaiting_email(string $now, int $company_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'any_firm' => $company_id,
            'now' => $now
        );
        $sql = "SELECT DISTINCT s.company_id
                FROM training_sends s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                WHERE s.emailed_at IS NULL and s.finished_at IS NULL and s.due_at > :now
                  and (:any_firm = 0 or s.company_id = :company_id)";
        $ids = array();

        foreach (parent::select($sql, $where) as $row) {
            $ids[] = (int) $row['company_id'];
        }

        return $ids;
    }

    public function mark_emailed(int $company_id, int $send_id, string $when): void
    {
        $data = array(
            'emailed_at' => $when
        );
        $where = array(
            'id' => $send_id,
            'company_id' => $company_id
        );
        parent::update('training_sends', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function mark_video_done(int $company_id, int $send_id): void
    {
        $data = array(
            'video_done_at' => TrainingModel::now()
        );
        $where = array(
            'id' => $send_id,
            'company_id' => $company_id
        );
        parent::update('training_sends', $data, 'id = :id and company_id = :company_id and video_done_at IS NULL', $where);
    }

    public function mark_finished(int $company_id, int $send_id): void
    {
        $data = array(
            'finished_at' => TrainingModel::now()
        );
        $where = array(
            'id' => $send_id,
            'company_id' => $company_id
        );
        parent::update('training_sends', $data, 'id = :id and company_id = :company_id and finished_at IS NULL', $where);
    }

    /**
     * The saved answer for a current question, or null. Live answers match
     * question_id so a later renumber cannot attach them to a different
     * question; migrated rows with no question_id still match by number.
     */
    public static function answer_for_question(array $question, array $answers)
    {
        $question_id = (int) ($question['id'] ?? 0);

        foreach ($answers as $answer) {
            if ((int) ($answer['question_id'] ?? 0) > 0 && (int) $answer['question_id'] === $question_id) {
                return $answer;
            }
        }

        foreach ($answers as $answer) {
            if ((int) ($answer['question_id'] ?? 0) === 0 && (int) $answer['question_number'] === (int) $question['question_number']) {
                return $answer;
            }
        }

        return null;
    }

    /** Finishes open sends of a module whose video is done and every remaining question is answered. */
    public function finish_answered_sends(int $company_id, int $module_id, array $questions): void
    {
        $where = array(
            'company_id' => $company_id,
            'module_id' => $module_id
        );
        $sql = "SELECT id FROM training_sends
                WHERE company_id = :company_id and module_id = :module_id and video_done_at IS NOT NULL and finished_at IS NULL";

        foreach (parent::select($sql, $where) as $row) {
            $answers = $this->answers((int) $row['id'], $company_id);
            $done = true;
            foreach ($questions as $question) {
                if (self::answer_for_question($question, $answers) === null) {
                    $done = false;
                    break;
                }
            }
            if ($done) {
                $this->mark_finished($company_id, (int) $row['id']);
            }
        }
    }

    /** Answers of one send by question number. */
    public function answers(int $send_id, int $company_id): array
    {
        $where = array(
            'send_id' => $send_id,
            'company_id' => $company_id
        );
        $sql = "SELECT question_id, question_number, question_text, chosen_text, is_correct, date_created
                FROM training_answers
                WHERE send_id = :send_id and company_id = :company_id
                ORDER BY question_number";

        return parent::select($sql, $where);
    }

    /** Saves one answer. Returns false when that question was already answered (no retakes). */
    public function add_answer(int $company_id, int $send_id, int $question_id, int $question_number, string $question_text, string $chosen_text, bool $is_correct): bool
    {
        foreach ($this->answers($send_id, $company_id) as $answer) {
            if ((int) ($answer['question_id'] ?? 0) === $question_id && $question_id > 0) {
                return false;
            }
        }

        $params = array(
            'company_id' => $company_id,
            'send_id' => $send_id,
            'question_id' => $question_id,
            'question_number' => $question_number,
            'question_text' => mb_substr($question_text, 0, 1000),
            'chosen_text' => mb_substr($chosen_text, 0, 500),
            'is_correct' => $is_correct ? 1 : 0,
            'date_created' => TrainingModel::now()
        );
        $sql = "INSERT IGNORE INTO training_answers (company_id, send_id, question_id, question_number, question_text, chosen_text, is_correct, date_created)
                VALUES (:company_id, :send_id, :question_id, :question_number, :question_text, :chosen_text, :is_correct, :date_created)";
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        if ($statement->rowCount() === 1) {
            return true;
        }

        $where = array(
            'company_id' => $company_id,
            'send_id' => $send_id,
            'question_number' => $question_number
        );
        $rows = parent::select("SELECT question_id FROM training_answers
                                WHERE company_id = :company_id and send_id = :send_id and question_number = :question_number", $where);

        if (count($rows) !== 1 || (int) ($rows[0]['question_id'] ?? 0) === $question_id || (int) ($rows[0]['question_id'] ?? 0) === 0) {
            return false;
        }

        $sql = "UPDATE training_answers
                SET question_id = :question_id, question_text = :question_text, chosen_text = :chosen_text,
                    is_correct = :is_correct, date_created = :date_created
                WHERE company_id = :company_id and send_id = :send_id and question_number = :question_number";
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->rowCount() === 1;
    }

    /** Done / Not Done for this calendar month per live person of the client: person id => 'Done' or 'Not Done'. */
    public function this_month(int $company_id, int $client_id, string $calendar_month): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'calendar_month' => $calendar_month
        );
        $sql = "SELECT person_id, SUM(finished_at IS NULL) AS open_count
                FROM training_sends
                WHERE company_id = :company_id and client_id = :client_id and calendar_month = :calendar_month
                GROUP BY person_id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(int) $row['person_id']] = (int) $row['open_count'] === 0 ? 'Done' : 'Not Done';
        }

        return $out;
    }

    /** Every month a person was sent, newest first, with program name. */
    public function person_sends(int $company_id, int $person_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'person_id' => $person_id
        );
        $sql = "SELECT s.id, s.month_number, s.module_title, s.calendar_month, s.due_at, s.finished_at, p.program_name
                FROM training_sends s
                JOIN training_client_programs cp ON cp.id = s.client_program_id and cp.company_id = s.company_id
                JOIN training_programs p ON p.id = cp.program_id
                WHERE s.company_id = :company_id and s.person_id = :person_id
                ORDER BY s.calendar_month DESC, p.program_name, s.month_number DESC";

        return parent::select($sql, $where);
    }

    /** Logs one monthly email. Returns the log id. */
    public function log_email(int $company_id, int $client_id, int $person_id, string $calendar_month, string $to_email, string $subject, string $body, string $delivery_status, string $delivery_note, string $when): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'person_id' => $person_id,
            'calendar_month' => $calendar_month,
            'to_email' => $to_email,
            'subject' => mb_substr($subject, 0, 300),
            'body' => $body,
            'delivery_status' => $delivery_status,
            'delivery_note' => mb_substr($delivery_note, 0, 500),
            'date_created' => $when
        );

        return (int) parent::insert('training_email_log', $data);
    }

    public function set_delivery(int $company_id, int $log_id, string $delivery_status, string $delivery_note): void
    {
        $data = array(
            'delivery_status' => $delivery_status,
            'delivery_note' => mb_substr($delivery_note, 0, 500)
        );
        $where = array(
            'id' => $log_id,
            'company_id' => $company_id
        );
        parent::update('training_email_log', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** One scheduler run at a time. */
    public function acquire_run_lock(): bool
    {
        $rows = parent::select("SELECT GET_LOCK('ciso_training_scheduler', 0) AS got", array());

        return count($rows) === 1 && (int) $rows[0]['got'] === 1;
    }

    public function release_run_lock(): void
    {
        parent::select("SELECT RELEASE_LOCK('ciso_training_scheduler') AS released", array());
    }
}
