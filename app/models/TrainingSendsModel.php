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
    /** Sends numbered from here up belong to a month since removed from the program. */
    const REMOVED_MONTH = 1000000;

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

    /**
     * A remedial training send queued when a person fails a phishing test.
     * Keyed by the test (month_number = test id, client_program_id 0) so
     * one person can be remediated once per test without clashing with their
     * monthly program sends, and marked emailed now because the teachable page is
     * its delivery: the monthly worker never re-emails it. Returns the send id, or
     * the existing one for this test.
     */
    public function create_remediation_send(int $company_id, int $client_id, int $person_id, int $test_id, int $module_id, string $module_title, string $due_at): int
    {
        if ($this->has_send(0, $person_id, $test_id)) {
            $where = array(
                'person_id' => $person_id,
                'test_id' => $test_id
            );
            $rows = parent::select("SELECT id FROM training_sends WHERE client_program_id = 0 and person_id = :person_id and month_number = :test_id", $where);

            return count($rows) === 1 ? (int) $rows[0]['id'] : 0;
        }

        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'person_id' => $person_id,
            'client_program_id' => 0,
            'month_number' => $test_id,
            'module_id' => $module_id,
            'module_title' => mb_substr($module_title, 0, 150),
            'calendar_month' => date('Y-m'),
            'send_token' => bin2hex(random_bytes(32)),
            'due_at' => $due_at,
            'emailed_at' => TrainingModel::now(),
            'video_done_at' => null,
            'finished_at' => null,
            'date_created' => TrainingModel::now()
        );

        return (int) parent::insert('training_sends', $data);
    }

    /** The emailed-link token for a send the firm owns, or '' if absent. */
    public function token_for(int $send_id, int $company_id): string
    {
        $where = array(
            'id' => $send_id,
            'company_id' => $company_id
        );
        $rows = parent::select("SELECT send_token FROM training_sends WHERE id = :id and company_id = :company_id", $where);

        return count($rows) === 1 ? (string) $rows[0]['send_token'] : '';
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

    /**
     * Finishes a send and records its assessment once: the correct and total
     * answer counts, the passing score in force for the client at that moment,
     * and the resulting Passed or Failed. The finished_at IS NULL guard makes it
     * run exactly once, so a later passing-score change never rewrites history.
     * Completion and assessment are separate: a failed assessment still finishes.
     */
    public function mark_finished(int $company_id, int $send_id): void
    {
        $send = $this->get_send($send_id, $company_id);

        if ($send === null || $send['finished_at'] !== null) {
            return;
        }

        $answers = $this->answers($send_id, $company_id);
        $total = count($answers);
        $correct = 0;

        foreach ($answers as $answer) {
            if ((int) $answer['is_correct'] === 1) {
                $correct++;
            }
        }

        $pass = (int) (new TrainingModel())->settings($company_id, (int) $send['client_id'])['pass_score'];
        $score = $total > 0 ? (int) round($correct / $total * 100) : 100;
        $data = array(
            'finished_at' => TrainingModel::now(),
            'correct_count' => $correct,
            'question_count' => $total,
            'pass_score' => $pass,
            'assessment_result' => $score >= $pass ? 'Passed' : 'Failed'
        );
        $where = array(
            'id' => $send_id,
            'company_id' => $company_id
        );
        parent::update('training_sends', $data, 'id = :id and company_id = :company_id and finished_at IS NULL', $where);
    }

    /** The recorded assessment of a finished send: result, correct, total and the required score. Null before it finishes. */
    public function assessment(int $company_id, int $send_id)
    {
        $send = $this->get_send($send_id, $company_id);

        if ($send === null || $send['finished_at'] === null || $send['assessment_result'] === null) {
            return null;
        }

        $total = (int) $send['question_count'];
        $correct = (int) $send['correct_count'];

        return array(
            'result' => (string) $send['assessment_result'],
            'passed' => $send['assessment_result'] === 'Passed',
            'score' => $total > 0 ? (int) round($correct / $total * 100) : 100,
            'correct' => $correct,
            'total' => $total,
            'required' => (int) $send['pass_score']
        );
    }

    /** Finishes open sends of a module whose video is done and every remaining question is answered. */
    public function finish_answered_sends(int $company_id, int $module_id, array $question_numbers): void
    {
        $where = array(
            'company_id' => $company_id,
            'module_id' => $module_id
        );
        $sql = "SELECT id FROM training_sends
                WHERE company_id = :company_id and module_id = :module_id and video_done_at IS NOT NULL and finished_at IS NULL";

        foreach (parent::select($sql, $where) as $row) {
            $answered = array();
            foreach ($this->answers((int) $row['id'], $company_id) as $answer) {
                $answered[(int) $answer['question_number']] = true;
            }
            $done = true;
            foreach ($question_numbers as $number) {
                if (!isset($answered[(int) $number])) {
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

    /** Every month a person was sent, newest first, with program name (null when the program was deleted). */
    public function person_sends(int $company_id, int $person_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'person_id' => $person_id
        );
        $sql = "SELECT s.id, s.month_number, s.module_title, s.calendar_month, s.due_at, s.finished_at, p.program_name
                FROM training_sends s
                JOIN training_client_programs cp ON cp.id = s.client_program_id and cp.company_id = s.company_id
                LEFT JOIN training_programs p ON p.id = cp.program_id and p.company_id = cp.company_id
                WHERE s.company_id = :company_id and s.person_id = :person_id
                ORDER BY s.calendar_month DESC, p.program_name, s.month_number DESC";

        return parent::select($sql, $where);
    }

    /** The latest month anyone still live was sent training, or an empty string. */
    public function latest_month(int $company_id): string
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT MAX(s.calendar_month) AS latest
                FROM training_sends s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                JOIN companies c ON c.id = s.client_id and c.parent_company_id = s.company_id and c.deleted = 0
                WHERE s.company_id = :company_id";

        return (string) parent::select($sql, $where)[0]['latest'];
    }

    /** Every client sent training that month and how its people stand, the ones needing attention first. */
    public function client_progress(int $company_id, string $calendar_month, string $now): array
    {
        $where = array(
            'company_id' => $company_id,
            'calendar_month' => $calendar_month,
            'now' => $now,
            'now_watched' => $now
        );
        $sql = "SELECT c.id, c.company_name,
                       COUNT(*) AS sent,
                       SUM(s.finished_at IS NOT NULL) AS finished,
                       SUM(s.finished_at IS NULL and s.due_at <= :now) AS missed,
                       SUM(s.finished_at IS NULL and s.due_at > :now_watched and s.video_done_at IS NOT NULL) AS watched
                FROM training_sends s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                JOIN companies c ON c.id = s.client_id and c.parent_company_id = s.company_id and c.deleted = 0
                WHERE s.company_id = :company_id and s.calendar_month = :calendar_month
                GROUP BY c.id, c.company_name
                ORDER BY missed DESC, finished / sent, c.company_name, c.id";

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
