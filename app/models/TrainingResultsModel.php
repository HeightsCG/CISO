<?php
/**
 * Results, certificates, the manager team view, exports and record
 * corrections. Every method takes the firm id and scopes by it; a client id
 * of 0 is the firm's own team. The four result tables are append only: a
 * correction is a new row with entry_type Correction, corrects_id and a
 * reason, and the latest correction of a record decides its effective state.
 */
class TrainingResultsModel extends Model
{
    const WORK_KINDS = array(
        'Onboarding',
        'Module',
        'Assessment'
    );

    const EXPORT_SECTIONS = array(
        'assignments' => 'Assignments',
        'quiz_attempts' => 'Quiz Attempts',
        'exercise_results' => 'Exercise Results',
        'signoffs' => 'Sign-Offs',
        'completions' => 'Completions',
        'certificates' => 'Certificates'
    );

    private $training;

    public function __construct()
    {
        parent::__construct();
        $this->training = new TrainingModel();
    }

    /* ---------- Certificates ---------- */

    /** Called when the scheduler assigns a Certificate slot. Returns true when it was issued now. */
    public function on_certificate_due(int $company_id, int $assignment_id): bool
    {
        $assignment = $this->get_assignment($company_id, $assignment_id);

        if ($assignment === null || $assignment['assignment_kind'] !== 'Certificate') {
            return false;
        }

        return $this->evaluate_certificate($company_id, $assignment);
    }

    /**
     * Called after any assignment completes. Re-checks every open Certificate
     * assignment of the same enrollment, so a certificate held back by
     * unfinished work is issued when the last piece completes.
     */
    public function on_assignment_completed(int $company_id, int $assignment_id): int
    {
        $assignment = $this->get_assignment($company_id, $assignment_id);

        if ($assignment === null) {
            return 0;
        }

        $where = array(
            'company_id' => $company_id,
            'enrollment_id' => (int) $assignment['enrollment_id']
        );
        $sql = "SELECT * FROM training_assignments
                WHERE company_id = :company_id and enrollment_id = :enrollment_id and assignment_kind = 'Certificate'
                      and assignment_status IN ('Assigned', 'In Progress')
                ORDER BY month_number, id";
        $issued = 0;

        foreach (parent::select($sql, $where) as $certificate) {
            if ($this->evaluate_certificate($company_id, $certificate)) {
                $issued++;
            }
        }

        return $issued;
    }

    public function get_assignment(int $company_id, int $assignment_id)
    {
        $where = array(
            'id' => $assignment_id,
            'company_id' => $company_id
        );
        $sql = "SELECT * FROM training_assignments WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * Required work this certificate waits for: every required Onboarding,
     * Module or Assessment assignment of the enrollment (same program and
     * cycle) up to the certificate's month that is not Cancelled.
     * Returns the ones not effectively Completed.
     */
    public function certificate_blockers(int $company_id, array $certificate): array
    {
        $where = array(
            'company_id' => $company_id,
            'enrollment_id' => (int) $certificate['enrollment_id'],
            'program_id' => (int) $certificate['program_id'],
            'cycle_number' => (int) $certificate['cycle_number'],
            'month_number' => (int) $certificate['month_number']
        );
        $sql = "SELECT a.id, a.assignment_status,
                       (SELECT c.completion_result FROM training_completions c
                         WHERE c.company_id = a.company_id and c.assignment_id = a.id and c.entry_type = 'Correction'
                         ORDER BY c.id DESC LIMIT 1) AS correction_result
                FROM training_assignments a
                LEFT JOIN training_program_slots s ON s.id = a.slot_id and s.company_id = a.company_id
                WHERE a.company_id = :company_id and a.enrollment_id = :enrollment_id and a.program_id = :program_id
                      and a.cycle_number = :cycle_number and a.month_number <= :month_number
                      and a.assignment_kind IN ('Onboarding', 'Module', 'Assessment')
                      and a.assignment_status <> 'Cancelled'
                      and (s.id IS NULL or s.is_required = 1)
                ORDER BY a.id";
        $open = array();

        foreach (parent::select($sql, $where) as $row) {
            if (self::effective_status($row['assignment_status'], $row['correction_result']) !== 'Completed') {
                $open[] = (int) $row['id'];
            }
        }

        return $open;
    }

    /** Issues the certificate when its required work is done. Never issues twice. */
    private function evaluate_certificate(int $company_id, array $certificate): bool
    {
        if (!in_array($certificate['assignment_status'], array('Assigned', 'In Progress'), true)) {
            return false;
        }

        if ($this->certificate_for_assignment($company_id, (int) $certificate['id']) !== null) {
            return false;
        }

        if (count($this->certificate_blockers($company_id, $certificate)) > 0) {
            return false;
        }

        $now = TrainingModel::now();
        $data = array(
            'assignment_status' => 'Completed',
            'completed_at' => $now,
            'date_updated' => $now
        );
        $where = array(
            'id' => (int) $certificate['id'],
            'company_id' => $company_id
        );
        $changed = parent::update('training_assignments', $data, "id = :id and company_id = :company_id and assignment_kind = 'Certificate' and assignment_status IN ('Assigned', 'In Progress')", $where);

        if ($changed !== 1) {
            return false;
        }

        $program = $this->training->get_program((int) $certificate['program_id'], $company_id);
        $title = trim((string) ($program['title'] ?? ''));

        if ($title === '') {
            $title = trim($this->program_type_name($company_id, (int) ($program['program_type_id'] ?? 0)).' Training');
        }

        $certificate_id = 0;

        for ($try = 0; $try < 5 && $certificate_id === 0; $try++) {
            try {
                $certificate_id = (int) parent::insert('training_certificates', array(
                    'company_id' => $company_id,
                    'client_id' => (int) $certificate['client_id'],
                    'program_id' => (int) $certificate['program_id'],
                    'enrollment_id' => (int) $certificate['enrollment_id'],
                    'learner_id' => (int) $certificate['learner_id'],
                    'assignment_id' => (int) $certificate['id'],
                    'certificate_number' => self::new_certificate_number($now),
                    'certificate_title' => mb_substr($title, 0, 250),
                    'period_label' => self::period_label((int) $certificate['month_number'], (int) $certificate['cycle_number']),
                    'issued_at' => $now
                ));
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'uq_tcert_number') === false) {
                    throw $e;
                }
            }
        }

        parent::insert('training_completions', array(
            'company_id' => $company_id,
            'client_id' => (int) $certificate['client_id'],
            'assignment_id' => (int) $certificate['id'],
            'learner_id' => (int) $certificate['learner_id'],
            'module_version_id' => null,
            'entry_type' => 'Completion',
            'completion_result' => 'Completed',
            'score' => null,
            'created_by' => 0,
            'date_created' => $now
        ));
        $this->training->history($company_id, (int) $certificate['client_id'], 'certificate', $certificate_id, 'Issued', array(
            'assignment_id' => (int) $certificate['id'],
            'learner_id' => (int) $certificate['learner_id']
        ), 0);

        return true;
    }

    private function program_type_name(int $company_id, int $type_id): string
    {
        foreach ($this->training->program_types($company_id) as $type) {
            if ((int) $type['id'] === $type_id) {
                return (string) $type['type_name'];
            }
        }

        return '';
    }

    public static function new_certificate_number(string $now): string
    {
        return 'TC-'.date('Ymd', strtotime($now)).'-'.strtoupper(bin2hex(random_bytes(4)));
    }

    /** "Year 2" for a twelve-month certificate, otherwise the months it covers. */
    public static function period_label(int $month, int $cycle): string
    {
        if ($month === 12) {
            return 'Year '.max(1, $cycle);
        }

        $label = $month <= 1 ? 'Month 1' : 'Months 1 to '.$month;

        return $cycle > 1 ? $label.', Cycle '.$cycle : $label;
    }

    public function certificate_for_assignment(int $company_id, int $assignment_id)
    {
        $where = array(
            'company_id' => $company_id,
            'assignment_id' => $assignment_id
        );
        $sql = "SELECT * FROM training_certificates WHERE company_id = :company_id and assignment_id = :assignment_id";
        $rows = parent::select($sql, $where);

        return count($rows) > 0 ? $rows[0] : null;
    }

    /** One certificate with what the PDF shows, when it belongs to the firm. */
    public function get_certificate(int $company_id, int $certificate_id)
    {
        $where = array(
            'id' => $certificate_id,
            'company_id' => $company_id
        );
        $sql = "SELECT c.*, l.first_name, l.last_name, l.user_id AS learner_user_id, p.title AS program_title
                FROM training_certificates c
                JOIN training_learners l ON l.id = c.learner_id and l.company_id = c.company_id
                LEFT JOIN training_programs p ON p.id = c.program_id and p.company_id = c.company_id
                WHERE c.id = :id and c.company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Certificates of every learner record linked to this account. */
    public function certificates_for_user(int $company_id, int $user_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'user_id' => $user_id
        );
        $sql = "SELECT c.id, c.certificate_number, c.certificate_title, c.period_label, c.issued_at
                FROM training_certificates c
                JOIN training_learners l ON l.id = c.learner_id and l.company_id = c.company_id
                WHERE c.company_id = :company_id and l.user_id = :user_id
                ORDER BY c.issued_at DESC, c.id DESC";

        return parent::select($sql, $where);
    }

    /* ---------- Effective state ---------- */

    /** Stored status adjusted by the latest completion correction. */
    public static function effective_status(string $status, $correction_result): string
    {
        if ($status === 'Completed' && $correction_result === 'Voided') {
            return 'Voided';
        }

        return $status;
    }

    /** What a person sees: Completed, Voided, Cancelled, Overdue, In Progress or Assigned. */
    public static function display_status(string $effective, string $due_at, string $now): string
    {
        if (in_array($effective, array('Completed', 'Cancelled'), true)) {
            return $effective;
        }

        if ($due_at < $now) {
            return 'Overdue';
        }

        return $effective === 'Voided' ? 'Voided' : $effective;
    }

    /* ---------- Client results ---------- */

    public function client_programs(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT id, title, program_status, length_months, start_date
                FROM training_programs
                WHERE company_id = :company_id and client_id = :client_id and program_kind = 'Program' and deleted = 0
                ORDER BY title, id";

        return parent::select($sql, $where);
    }

    /** Assignments of a client's learners in range (by assigned date), with effective status. */
    private function scope_assignments(int $company_id, int $client_id, int $program_id, string $from, string $to): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'program_id' => $program_id,
            'program_any' => $program_id,
            'from' => $from.' 00:00:00',
            'to' => $to.' 23:59:59'
        );
        $sql = "SELECT a.id, a.program_id, a.learner_id, a.assignment_kind, a.calendar_month, a.month_number, a.assigned_at,
                       a.due_at, a.started_at, a.completed_at, a.assignment_status, a.best_score,
                       (SELECT c.completion_result FROM training_completions c
                         WHERE c.company_id = a.company_id and c.assignment_id = a.id and c.entry_type = 'Correction'
                         ORDER BY c.id DESC LIMIT 1) AS correction_result
                FROM training_assignments a
                JOIN training_learners l ON l.id = a.learner_id and l.company_id = a.company_id
                JOIN training_programs p ON p.id = a.program_id and p.company_id = a.company_id
                WHERE a.company_id = :company_id and l.client_id = :client_id and p.deleted = 0 and p.program_kind = 'Program'
                      and (a.program_id = :program_id or :program_any = 0)
                      and a.assignment_kind <> 'Certificate' and a.assignment_status <> 'Cancelled'
                      and a.assigned_at >= :from and a.assigned_at <= :to
                ORDER BY a.calendar_month, a.id";
        $rows = parent::select($sql, $where);
        $scores = $this->effective_best_scores($company_id, array_column($rows, 'id'));
        $now = TrainingModel::now();

        foreach ($rows as &$row) {
            $row['effective_status'] = self::effective_status($row['assignment_status'], $row['correction_result']);
            $row['display_status'] = self::display_status($row['effective_status'], (string) $row['due_at'], $now);
            $row['score'] = $scores[(int) $row['id']] ?? null;
        }

        return $rows;
    }

    /**
     * Best passing score per assignment, each attempt taken at its latest
     * correction. Returns assignment id => score (float).
     */
    public function effective_best_scores(int $company_id, array $assignment_ids): array
    {
        $out = array();
        $ids = array_values(array_filter(array_map('intval', $assignment_ids)));

        foreach (array_chunk($ids, 500) as $chunk) {
            $sql = "SELECT id, assignment_id, entry_type, corrects_id, score, passed
                    FROM training_quiz_attempts
                    WHERE company_id = :company_id and assignment_id IN (".implode(',', $chunk).")
                    ORDER BY id";
            $attempts = array();

            $where = array(
                'company_id' => $company_id
            );

            foreach (parent::select($sql, $where) as $row) {
                if ($row['entry_type'] === 'Attempt') {
                    $attempts[(int) $row['id']] = $row;
                } elseif (isset($attempts[(int) $row['corrects_id']])) {
                    $attempts[(int) $row['corrects_id']]['score'] = $row['score'];
                    $attempts[(int) $row['corrects_id']]['passed'] = $row['passed'];
                }
            }

            foreach ($attempts as $attempt) {
                if ((int) $attempt['passed'] !== 1) {
                    continue;
                }
                $assignment_id = (int) $attempt['assignment_id'];
                $score = (float) $attempt['score'];
                if (!isset($out[$assignment_id]) || $score > $out[$assignment_id]) {
                    $out[$assignment_id] = $score;
                }
            }
        }

        return $out;
    }

    /** Everything the results page shows for one client (0 = own team), one program or all, in a date range. */
    public function client_results(int $company_id, int $client_id, int $program_id, string $from, string $to): array
    {
        $programs = array();

        foreach ($this->client_programs($company_id, $client_id) as $program) {
            if ($program_id === 0 || (int) $program['id'] === $program_id) {
                $programs[(int) $program['id']] = array(
                    'id' => (int) $program['id'],
                    'title' => $program['title'],
                    'program_status' => $program['program_status'],
                    'learners' => array(),
                    'assigned' => 0,
                    'completed' => 0,
                    'overdue' => 0,
                    'score_total' => 0.0,
                    'score_count' => 0,
                    'months' => array()
                );
            }
        }

        $learners = array();

        foreach ($this->client_learners($company_id, $client_id) as $learner) {
            $learners[(int) $learner['id']] = array(
                'id' => (int) $learner['id'],
                'name' => trim($learner['first_name'].' '.$learner['last_name']),
                'email' => $learner['email'],
                'department' => $learner['department'],
                'learner_status' => $learner['learner_status'],
                'assigned' => 0,
                'completed' => 0,
                'overdue' => 0,
                'score_total' => 0.0,
                'score_count' => 0,
                'last_activity' => ''
            );
        }

        foreach ($this->scope_assignments($company_id, $client_id, $program_id, $from, $to) as $row) {
            $pid = (int) $row['program_id'];
            $lid = (int) $row['learner_id'];
            if (!isset($programs[$pid]) || !isset($learners[$lid])) {
                continue;
            }
            $done = $row['effective_status'] === 'Completed';
            $late = $row['display_status'] === 'Overdue';
            $month = (string) $row['calendar_month'];
            $program = &$programs[$pid];
            $program['learners'][$lid] = true;
            $program['assigned']++;
            $program['completed'] += $done ? 1 : 0;
            $program['overdue'] += $late ? 1 : 0;
            if (!isset($program['months'][$month])) {
                $program['months'][$month] = array(
                    'month' => $month,
                    'assigned' => 0,
                    'completed' => 0
                );
            }
            $program['months'][$month]['assigned']++;
            $program['months'][$month]['completed'] += $done ? 1 : 0;
            $learner = &$learners[$lid];
            $learner['assigned']++;
            $learner['completed'] += $done ? 1 : 0;
            $learner['overdue'] += $late ? 1 : 0;
            if ($done && $row['score'] !== null) {
                $program['score_total'] += $row['score'];
                $program['score_count']++;
                $learner['score_total'] += $row['score'];
                $learner['score_count']++;
            }
            foreach (array($row['started_at'], $row['completed_at']) as $stamp) {
                if ($stamp !== null && (string) $stamp > $learner['last_activity']) {
                    $learner['last_activity'] = (string) $stamp;
                }
            }
            unset($program, $learner);
        }

        $program_out = array();

        foreach ($programs as $program) {
            ksort($program['months']);
            $months = array();
            foreach ($program['months'] as $month) {
                $month['rate'] = self::rate($month['completed'], $month['assigned']);
                $months[] = $month;
            }
            $program_out[] = array(
                'id' => $program['id'],
                'title' => $program['title'],
                'program_status' => $program['program_status'],
                'learners' => count($program['learners']),
                'assigned' => $program['assigned'],
                'completed' => $program['completed'],
                'overdue' => $program['overdue'],
                'rate' => self::rate($program['completed'], $program['assigned']),
                'average_score' => $program['score_count'] > 0 ? round($program['score_total'] / $program['score_count'], 1) : null,
                'months' => $months
            );
        }

        $learner_out = array();

        foreach ($learners as $learner) {
            if ($learner['assigned'] === 0 && $learner['learner_status'] === 'Removed') {
                continue;
            }
            if ($learner['overdue'] > 0) {
                $state = 'Overdue';
            } elseif ($learner['assigned'] === 0) {
                $state = 'Nothing Assigned';
            } elseif ($learner['completed'] === $learner['assigned']) {
                $state = 'Up to Date';
            } else {
                $state = 'In Progress';
            }
            $learner['status'] = $state;
            $learner['rate'] = self::rate($learner['completed'], $learner['assigned']);
            $learner['average_score'] = $learner['score_count'] > 0 ? round($learner['score_total'] / $learner['score_count'], 1) : null;
            unset($learner['score_total'], $learner['score_count']);
            $learner_out[] = $learner;
        }

        usort($learner_out, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });

        return array(
            'programs' => $program_out,
            'learners' => $learner_out,
            'missed' => array_slice($this->most_missed($company_id, $client_id, $program_id, $from, $to), 0, 25),
            'certificates' => $this->client_certificates($company_id, $client_id, $program_id, $from, $to)
        );
    }

    public static function rate(int $done, int $total): int
    {
        return $total > 0 ? (int) round($done * 100 / $total) : 0;
    }

    public function client_learners(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT id, first_name, last_name, email, department, learner_status, manager_learner_id, is_manager
                FROM training_learners
                WHERE company_id = :company_id and client_id = :client_id
                ORDER BY last_name, first_name, id";

        return parent::select($sql, $where);
    }

    public function client_certificates(int $company_id, int $client_id, int $program_id, string $from, string $to): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'program_id' => $program_id,
            'program_any' => $program_id,
            'from' => $from.' 00:00:00',
            'to' => $to.' 23:59:59'
        );
        $sql = "SELECT c.id, c.certificate_number, c.certificate_title, c.period_label, c.issued_at, c.learner_id,
                       CONCAT(l.first_name, ' ', l.last_name) AS learner_name
                FROM training_certificates c
                JOIN training_learners l ON l.id = c.learner_id and l.company_id = c.company_id
                WHERE c.company_id = :company_id and l.client_id = :client_id
                      and (c.program_id = :program_id or :program_any = 0)
                      and c.issued_at >= :from and c.issued_at <= :to
                ORDER BY c.issued_at DESC, c.id DESC";

        return parent::select($sql, $where);
    }

    /**
     * Most missed questions: every quiz attempt (not corrections) in range,
     * scored against the version content it was taken on, grouped by module
     * version, quiz item and question. Sorted by wrong rate, then by count.
     */
    public function most_missed(int $company_id, int $client_id, int $program_id, string $from, string $to): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'program_id' => $program_id,
            'program_any' => $program_id,
            'from' => $from.' 00:00:00',
            'to' => $to.' 23:59:59'
        );
        $sql = "SELECT q.module_version_id, q.item_index, q.answers
                FROM training_quiz_attempts q
                JOIN training_assignments a ON a.id = q.assignment_id and a.company_id = q.company_id
                JOIN training_learners l ON l.id = q.learner_id and l.company_id = q.company_id
                WHERE q.company_id = :company_id and l.client_id = :client_id and q.entry_type = 'Attempt'
                      and (a.program_id = :program_id or :program_any = 0)
                      and q.date_created >= :from and q.date_created <= :to
                ORDER BY q.id";
        $versions = array();
        $groups = array();
        $merge = $this->training->merge_values($company_id, $client_id);

        foreach (parent::select($sql, $where) as $attempt) {
            $version_id = (int) $attempt['module_version_id'];
            if (!array_key_exists($version_id, $versions)) {
                $version = $this->training->get_version($version_id, $company_id);
                $module = $version === null ? null : TrainingPlayer::decode((string) $version['content']);
                $versions[$version_id] = $module === null ? null : array(
                    'module' => TrainingPlayer::fill($module, $merge),
                    'title' => (string) $version['title'],
                    'version_number' => (int) $version['version_number']
                );
            }
            $loaded = $versions[$version_id];
            $quiz = $loaded['module']['items'][(int) $attempt['item_index']] ?? null;
            $answers = json_decode((string) $attempt['answers'], true);
            if ($loaded === null || !is_array($quiz) || ($quiz['type'] ?? '') !== 'quiz' || !is_array($answers)) {
                continue;
            }
            foreach ($answers as $qi => $chosen) {
                $question = $quiz['questions'][(int) $qi] ?? null;
                if (!is_array($question) || !is_numeric($chosen)) {
                    continue;
                }
                $chosen = (int) $chosen;
                $right = null;
                foreach ($question['choices'] ?? array() as $ci => $choice) {
                    if (!empty($choice['correct'])) {
                        $right = (int) $ci;
                    }
                }
                $key = $version_id.':'.(int) $attempt['item_index'].':'.(int) $qi;
                if (!isset($groups[$key])) {
                    $groups[$key] = array(
                        'module_version_id' => $version_id,
                        'module_title' => $loaded['title'],
                        'version_number' => $loaded['version_number'],
                        'item_index' => (int) $attempt['item_index'],
                        'question_index' => (int) $qi,
                        'prompt' => (string) ($question['prompt'] ?? ''),
                        'correct_text' => $right === null ? '' : (string) ($question['choices'][$right]['text'] ?? ''),
                        'answered' => 0,
                        'wrong' => 0,
                        'wrong_choices' => array()
                    );
                }
                $groups[$key]['answered']++;
                if ($chosen !== $right) {
                    $groups[$key]['wrong']++;
                    $groups[$key]['wrong_choices'][$chosen] = ($groups[$key]['wrong_choices'][$chosen] ?? 0) + 1;
                }
            }
        }

        $out = array();

        foreach ($groups as $group) {
            if ($group['wrong'] === 0) {
                continue;
            }
            $top = null;
            foreach ($group['wrong_choices'] as $ci => $count) {
                if ($top === null || $count > $group['wrong_choices'][$top] || ($count === $group['wrong_choices'][$top] && $ci < $top)) {
                    $top = $ci;
                }
            }
            $question = $versions[$group['module_version_id']]['module']['items'][$group['item_index']]['questions'][$group['question_index']];
            $group['wrong_rate'] = self::rate($group['wrong'], $group['answered']);
            $group['top_wrong_text'] = (string) ($question['choices'][$top]['text'] ?? '');
            $group['top_wrong_count'] = $group['wrong_choices'][$top];
            unset($group['wrong_choices']);
            $out[] = $group;
        }

        usort($out, function ($a, $b) {
            return array($b['wrong'] / $b['answered'], $b['wrong'], $a['module_version_id'], $a['question_index'])
                <=> array($a['wrong'] / $a['answered'], $a['wrong'], $b['module_version_id'], $b['question_index']);
        });

        return $out;
    }

    /* ---------- One learner's records (for corrections) ---------- */

    public function learner_in_firm(int $company_id, int $learner_id)
    {
        $where = array(
            'id' => $learner_id,
            'company_id' => $company_id
        );
        $sql = "SELECT id, client_id, user_id, first_name, last_name, email, department, job_title, learner_status, is_manager, manager_learner_id
                FROM training_learners WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** Assignments, completions, quiz attempts and sign-offs of one learner, each with its effective state. */
    public function learner_records(int $company_id, int $learner_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'learner_id' => $learner_id
        );
        $sql = "SELECT a.id, a.assignment_kind, a.calendar_month, a.month_number, a.cycle_number, a.due_at, a.completed_at,
                       a.assignment_status, a.module_version_id, p.title AS program_title,
                       COALESCE(v.title, m.title, '') AS module_title, v.version_number,
                       (SELECT c.completion_result FROM training_completions c
                         WHERE c.company_id = a.company_id and c.assignment_id = a.id and c.entry_type = 'Correction'
                         ORDER BY c.id DESC LIMIT 1) AS correction_result
                FROM training_assignments a
                JOIN training_programs p ON p.id = a.program_id and p.company_id = a.company_id
                LEFT JOIN training_module_versions v ON v.id = a.module_version_id and v.company_id = a.company_id
                LEFT JOIN training_modules m ON m.id = a.module_id and m.company_id = a.company_id
                WHERE a.company_id = :company_id and a.learner_id = :learner_id
                ORDER BY a.assigned_at DESC, a.id DESC";
        $assignments = parent::select($sql, $where);
        $titles = array();
        $now = TrainingModel::now();

        foreach ($assignments as &$row) {
            $row['effective_status'] = self::effective_status($row['assignment_status'], $row['correction_result']);
            $row['display_status'] = self::display_status($row['effective_status'], (string) $row['due_at'], $now);
            $titles[(int) $row['id']] = $row['module_title'] !== '' ? $row['module_title'] : $row['assignment_kind'];
        }
        unset($row);

        $sql = "SELECT id, assignment_id, entry_type, completion_result, score, corrects_id, reason, date_created
                FROM training_completions
                WHERE company_id = :company_id and learner_id = :learner_id
                ORDER BY id";
        $completions = self::fold(parent::select($sql, $where), 'Completion', function (array $original, array $correction) {
            $original['state'] = $correction['completion_result'] === 'Voided' ? 'Voided' : 'Completed';
            return $original;
        }, function (array $row) {
            $row['state'] = 'Completed';
            return $row;
        });

        $sql = "SELECT id, assignment_id, item_index, attempt_number, entry_type, score, passing_score, passed, corrects_id, reason, date_created
                FROM training_quiz_attempts
                WHERE company_id = :company_id and learner_id = :learner_id
                ORDER BY id";
        $attempt_rows = parent::select($sql, $where);
        $attempts = self::fold($attempt_rows, 'Attempt', function (array $original, array $correction) {
            $original['effective_score'] = $correction['score'];
            $original['effective_passed'] = (int) $correction['passed'];
            return $original;
        }, function (array $row) {
            $row['effective_score'] = $row['score'];
            $row['effective_passed'] = (int) $row['passed'];
            return $row;
        });

        $sql = "SELECT id, assignment_id, item_index, signed_name, ip_address, entry_type, corrects_id, reason, date_created
                FROM training_signoffs
                WHERE company_id = :company_id and learner_id = :learner_id
                ORDER BY id";
        $signoffs = self::fold(parent::select($sql, $where), 'Signoff', function (array $original, array $correction) {
            $original['state'] = $correction['signed_name'] === '' ? 'Voided' : 'Signed';
            return $original;
        }, function (array $row) {
            $row['state'] = 'Signed';
            return $row;
        });

        $attempts = self::mark_allowable($assignments, $attempt_rows, $attempts);

        foreach (array(&$completions, &$attempts, &$signoffs) as &$list) {
            foreach ($list as &$row) {
                $row['training'] = $titles[(int) $row['assignment_id']] ?? '';
            }
            unset($row);
        }
        unset($list);

        $sql = "SELECT id, certificate_number, certificate_title, period_label, issued_at
                FROM training_certificates
                WHERE company_id = :company_id and learner_id = :learner_id
                ORDER BY issued_at DESC, id DESC";

        return array(
            'assignments' => $assignments,
            'completions' => $completions,
            'attempts' => $attempts,
            'signoffs' => $signoffs,
            'certificates' => parent::select($sql, $where)
        );
    }

    /**
     * Marks the latest attempt of each quiz that is not passed, on an open
     * assignment, as one a firm admin may allow another attempt after
     * (can_allow), and counts the extra attempts already allowed
     * (Correction rows that correct no attempt).
     */
    private static function mark_allowable(array $assignments, array $rows, array $attempts): array
    {
        $open = array();
        $grants = array();
        $passed = array();
        $latest = array();

        foreach ($assignments as $assignment) {
            $open[(int) $assignment['id']] = in_array($assignment['assignment_status'], array('Assigned', 'In Progress'), true);
        }

        foreach ($rows as $row) {
            if ($row['entry_type'] === 'Correction' && $row['corrects_id'] === null) {
                $key = (int) $row['assignment_id'].':'.(int) $row['item_index'];
                $grants[$key] = ($grants[$key] ?? 0) + 1;
            }
        }

        foreach ($attempts as $i => $attempt) {
            $key = (int) $attempt['assignment_id'].':'.(int) $attempt['item_index'];
            $passed[$key] = ($passed[$key] ?? false) || (int) $attempt['effective_passed'] === 1;
            if (!isset($latest[$key]) || (int) $attempt['attempt_number'] > (int) $attempts[$latest[$key]]['attempt_number']) {
                $latest[$key] = $i;
            }
        }

        foreach ($attempts as $i => $attempt) {
            $key = (int) $attempt['assignment_id'].':'.(int) $attempt['item_index'];
            $attempts[$i]['extra_attempts'] = $grants[$key] ?? 0;
            $attempts[$i]['can_allow'] = $latest[$key] === $i && !$passed[$key] && ($open[(int) $attempt['assignment_id']] ?? false);
        }

        return $attempts;
    }

    /**
     * Allows a learner one more attempt at a quiz they have not passed, on an
     * open assignment, by appending a Correction row. Returns array(error, id).
     */
    public function allow_quiz_attempt(int $company_id, int $assignment_id, int $item_index, string $reason, int $by): array
    {
        $assignment = $this->get_assignment($company_id, $assignment_id);

        if ($assignment === null) {
            return array('Record not found.', 0);
        }

        if (!in_array($assignment['assignment_status'], array('Assigned', 'In Progress'), true)) {
            return array('This training is no longer open, so no attempt can be added.', 0);
        }

        $version = $this->training->get_version((int) $assignment['module_version_id'], $company_id);
        $module = $version === null ? null : TrainingPlayer::decode((string) $version['content']);

        if ($module === null || ($module['items'][$item_index]['type'] ?? '') !== 'quiz') {
            return array('That quiz was not found.', 0);
        }

        $learners = new TrainingLearnersModel();
        $standing = $learners->quiz_standing($company_id, $assignment_id, $item_index);

        if ($standing['passed']) {
            return array('The learner has already passed this quiz.', 0);
        }

        return $learners->allow_quiz_attempt($company_id, $assignment, $item_index, $reason, $by);
    }

    /**
     * Originals in order, each carrying its corrections (oldest first) and the
     * state its latest correction gives it.
     */
    private static function fold(array $rows, string $original_type, callable $apply, callable $start): array
    {
        $out = array();

        foreach ($rows as $row) {
            if ($row['entry_type'] === $original_type) {
                $row = $start($row);
                $row['corrections'] = array();
                $out[(int) $row['id']] = $row;
            } elseif (isset($out[(int) $row['corrects_id']])) {
                $original = $apply($out[(int) $row['corrects_id']], $row);
                $original['corrections'][] = array(
                    'id' => (int) $row['id'],
                    'reason' => $row['reason'],
                    'date_created' => $row['date_created']
                );
                $out[(int) $row['corrects_id']] = $original;
            }
        }

        return array_values($out);
    }

    /* ---------- Corrections ---------- */

    private function original_row(string $table, string $type, int $company_id, int $id)
    {
        $where = array(
            'id' => $id,
            'company_id' => $company_id,
            'entry_type' => $type
        );
        $rows = parent::select("SELECT * FROM ".$table." WHERE id = :id and company_id = :company_id and entry_type = :entry_type", $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    private function latest_correction(string $table, int $company_id, int $id)
    {
        $where = array(
            'company_id' => $company_id,
            'corrects_id' => $id
        );
        $rows = parent::select("SELECT * FROM ".$table." WHERE company_id = :company_id and corrects_id = :corrects_id and entry_type = 'Correction' ORDER BY id DESC LIMIT 1", $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * Voids or reinstates a completion by appending a Correction row. Returns
     * array(error, correction_id).
     */
    public function correct_completion(int $company_id, int $completion_id, string $action, string $reason, int $by): array
    {
        $original = $this->original_row('training_completions', 'Completion', $company_id, $completion_id);

        if ($original === null) {
            return array('Record not found.', 0);
        }

        $latest = $this->latest_correction('training_completions', $company_id, $completion_id);
        $voided = $latest !== null && $latest['completion_result'] === 'Voided';

        if ($action === 'Void' && $voided) {
            return array('This completion is already voided.', 0);
        }

        if ($action === 'Reinstate' && !$voided) {
            return array('Only a voided completion can be reinstated.', 0);
        }

        $id = (int) parent::insert('training_completions', array(
            'company_id' => $company_id,
            'client_id' => (int) $original['client_id'],
            'assignment_id' => (int) $original['assignment_id'],
            'learner_id' => (int) $original['learner_id'],
            'module_version_id' => $original['module_version_id'],
            'entry_type' => 'Correction',
            'completion_result' => $action === 'Void' ? 'Voided' : 'Reinstated',
            'score' => $original['score'],
            'corrects_id' => $completion_id,
            'reason' => $reason,
            'created_by' => $by,
            'date_created' => TrainingModel::now()
        ));
        $this->training->history($company_id, (int) $original['client_id'], 'assignment', (int) $original['assignment_id'], $action === 'Void' ? 'Completion Voided' : 'Completion Reinstated', array(
            'completion_id' => $completion_id,
            'correction_id' => $id,
            'reason' => $reason
        ), $by);

        if ($action === 'Reinstate') {
            $this->on_assignment_completed($company_id, (int) $original['assignment_id']);
        }

        return array('', $id);
    }

    /** Sets a corrected score on a quiz attempt; pass or fail follows the attempt's passing score. */
    public function correct_quiz_attempt(int $company_id, int $attempt_id, float $score, string $reason, int $by): array
    {
        $original = $this->original_row('training_quiz_attempts', 'Attempt', $company_id, $attempt_id);

        if ($original === null) {
            return array('Record not found.', 0);
        }

        if ($score < 0 || $score > 100) {
            return array('Enter a score from 0 to 100.', 0);
        }

        $score = round($score, 2);
        $id = (int) parent::insert('training_quiz_attempts', array(
            'company_id' => $company_id,
            'assignment_id' => (int) $original['assignment_id'],
            'learner_id' => (int) $original['learner_id'],
            'module_version_id' => $original['module_version_id'],
            'item_index' => (int) $original['item_index'],
            'attempt_number' => (int) $original['attempt_number'],
            'question_order' => $original['question_order'],
            'answers' => $original['answers'],
            'correct_count' => (int) $original['correct_count'],
            'question_count' => (int) $original['question_count'],
            'score' => $score,
            'passing_score' => $original['passing_score'],
            'passed' => $score >= (float) $original['passing_score'] ? 1 : 0,
            'entry_type' => 'Correction',
            'corrects_id' => $attempt_id,
            'reason' => $reason,
            'created_by' => $by,
            'date_created' => TrainingModel::now()
        ));
        $assignment = $this->get_assignment($company_id, (int) $original['assignment_id']);
        $this->training->history($company_id, (int) ($assignment['client_id'] ?? 0), 'assignment', (int) $original['assignment_id'], 'Quiz Score Corrected', array(
            'attempt_id' => $attempt_id,
            'correction_id' => $id,
            'score' => $score,
            'reason' => $reason
        ), $by);

        if ($assignment !== null && $score >= (float) $original['passing_score']) {
            (new TrainingLearnersModel())->finish_after_quiz_pass($company_id, $assignment, (int) $original['item_index'], $by);
        }

        return array('', $id);
    }

    /** Voids a sign-off (signed name blank) or reinstates it (original name) by appending a Correction row. */
    public function correct_signoff(int $company_id, int $signoff_id, string $action, string $reason, int $by): array
    {
        $original = $this->original_row('training_signoffs', 'Signoff', $company_id, $signoff_id);

        if ($original === null) {
            return array('Record not found.', 0);
        }

        $latest = $this->latest_correction('training_signoffs', $company_id, $signoff_id);
        $voided = $latest !== null && $latest['signed_name'] === '';

        if ($action === 'Void' && $voided) {
            return array('This sign-off is already voided.', 0);
        }

        if ($action === 'Reinstate' && !$voided) {
            return array('Only a voided sign-off can be reinstated.', 0);
        }

        $id = (int) parent::insert('training_signoffs', array(
            'company_id' => $company_id,
            'assignment_id' => (int) $original['assignment_id'],
            'learner_id' => (int) $original['learner_id'],
            'module_version_id' => $original['module_version_id'],
            'item_index' => (int) $original['item_index'],
            'policy_text' => $original['policy_text'],
            'signed_name' => $action === 'Void' ? '' : $original['signed_name'],
            'ip_address' => $original['ip_address'],
            'entry_type' => 'Correction',
            'corrects_id' => $signoff_id,
            'reason' => $reason,
            'created_by' => $by,
            'date_created' => TrainingModel::now()
        ));
        $assignment = $this->get_assignment($company_id, (int) $original['assignment_id']);
        $this->training->history($company_id, (int) ($assignment['client_id'] ?? 0), 'assignment', (int) $original['assignment_id'], $action === 'Void' ? 'Sign-Off Voided' : 'Sign-Off Reinstated', array(
            'signoff_id' => $signoff_id,
            'correction_id' => $id,
            'reason' => $reason
        ), $by);

        return array('', $id);
    }

    /* ---------- Manager team view ---------- */

    /** Active manager learner records of this account. */
    public function manager_records(int $company_id, int $user_id): array
    {
        $out = array();

        foreach ($this->training->learners_for_user($user_id, $company_id) as $row) {
            if ($row['learner_status'] === 'Active' && (int) $row['is_manager'] === 1) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Direct reports of the account's manager records: learners in the same
     * firm and client whose manager_learner_id is one of those records, with
     * current, overdue and completed counts and last activity.
     */
    public function team(int $company_id, int $user_id): array
    {
        $out = array();
        $now = TrainingModel::now();

        foreach ($this->manager_records($company_id, $user_id) as $manager) {
            $where = array(
                'company_id' => $company_id,
                'client_id' => (int) $manager['client_id'],
                'manager_id' => (int) $manager['id']
            );
            $sql = "SELECT l.id, l.first_name, l.last_name, l.department, l.job_title, l.learner_status,
                           (SELECT MAX(pr.date_updated) FROM training_progress pr
                             WHERE pr.company_id = l.company_id and pr.learner_id = l.id) AS last_progress
                    FROM training_learners l
                    WHERE l.company_id = :company_id and l.client_id = :client_id and l.manager_learner_id = :manager_id
                          and l.learner_status <> 'Removed'
                    ORDER BY l.last_name, l.first_name, l.id";
            $people = parent::select($sql, $where);

            if (count($people) === 0) {
                continue;
            }

            $ids = array_map('intval', array_column($people, 'id'));
            $sql = "SELECT a.learner_id, a.assignment_status, a.due_at, a.started_at, a.completed_at,
                           (SELECT c.completion_result FROM training_completions c
                             WHERE c.company_id = a.company_id and c.assignment_id = a.id and c.entry_type = 'Correction'
                             ORDER BY c.id DESC LIMIT 1) AS correction_result
                    FROM training_assignments a
                    JOIN training_enrollments e ON e.id = a.enrollment_id and e.company_id = a.company_id
                    WHERE a.company_id = :company_id and a.client_id = :client_id
                          and a.learner_id IN (".implode(',', $ids).")
                          and a.assignment_kind <> 'Certificate' and a.assignment_status <> 'Cancelled'
                          and e.enrollment_status <> 'Removed'";
            $counts = array();

            $where = array(
                'company_id' => $company_id,
                'client_id' => (int) $manager['client_id']
            );

            foreach (parent::select($sql, $where) as $row) {
                $lid = (int) $row['learner_id'];
                if (!isset($counts[$lid])) {
                    $counts[$lid] = array(
                        'current' => 0,
                        'overdue' => 0,
                        'completed' => 0,
                        'last' => ''
                    );
                }
                $status = self::display_status(self::effective_status($row['assignment_status'], $row['correction_result']), (string) $row['due_at'], $now);
                if ($status === 'Completed') {
                    $counts[$lid]['completed']++;
                } elseif ($status === 'Overdue') {
                    $counts[$lid]['overdue']++;
                } else {
                    $counts[$lid]['current']++;
                }
                foreach (array($row['started_at'], $row['completed_at']) as $stamp) {
                    if ($stamp !== null && (string) $stamp > $counts[$lid]['last']) {
                        $counts[$lid]['last'] = (string) $stamp;
                    }
                }
            }

            foreach ($people as $person) {
                $lid = (int) $person['id'];
                $count = $counts[$lid] ?? array(
                    'current' => 0,
                    'overdue' => 0,
                    'completed' => 0,
                    'last' => ''
                );
                $last = max($count['last'], (string) $person['last_progress']);
                $out[] = array(
                    'id' => $lid,
                    'name' => trim($person['first_name'].' '.$person['last_name']),
                    'department' => (string) $person['department'],
                    'job_title' => (string) $person['job_title'],
                    'learner_status' => $person['learner_status'],
                    'current' => $count['current'],
                    'overdue' => $count['overdue'],
                    'completed' => $count['completed'],
                    'last_activity' => $last
                );
            }
        }

        return $out;
    }

    /* ---------- Exports ---------- */

    /**
     * Every record of one learner (learner_id > 0) or of every learner of a
     * client (client 0 = own team) in the date range, one section per record
     * type. Each record is in range by its own date: assignments by assigned
     * date, results and corrections by when they were written, certificates
     * by issue date. Returns section key => array(head, rows) with raw values.
     */
    public function export_sections(int $company_id, int $client_id, int $learner_id, string $from, string $to): array
    {
        $scope = $learner_id > 0 ? 'l.id = :scope_id' : 'l.client_id = :scope_id';
        $base = array(
            'company_id' => $company_id,
            'scope_id' => $learner_id > 0 ? $learner_id : $client_id,
            'from' => $from.' 00:00:00',
            'to' => $to.' 23:59:59'
        );
        $learner_cols = "l.id AS learner_id, CONCAT(l.first_name, ' ', l.last_name) AS learner_name, l.email AS learner_email";
        $sections = array();

        $sections['assignments'] = parent::select("SELECT a.id AS assignment_id, ".$learner_cols.", a.program_id, p.title AS program,
                       a.cycle_number AS cycle, a.month_number AS month, a.calendar_month, a.assignment_kind AS kind,
                       COALESCE(v.title, m.title, s.slot_title, '') AS module_title, a.module_version_id, v.version_number,
                       a.assigned_at, a.due_at, a.completed_at, a.assignment_status AS status,
                       (SELECT c.completion_result FROM training_completions c
                         WHERE c.company_id = a.company_id and c.assignment_id = a.id and c.entry_type = 'Correction'
                         ORDER BY c.id DESC LIMIT 1) AS latest_correction,
                       a.best_score
                FROM training_assignments a
                JOIN training_learners l ON l.id = a.learner_id and l.company_id = a.company_id
                JOIN training_programs p ON p.id = a.program_id and p.company_id = a.company_id
                LEFT JOIN training_module_versions v ON v.id = a.module_version_id and v.company_id = a.company_id
                LEFT JOIN training_modules m ON m.id = a.module_id and m.company_id = a.company_id
                LEFT JOIN training_program_slots s ON s.id = a.slot_id and s.company_id = a.company_id
                WHERE a.company_id = :company_id and ".$scope." and a.assigned_at >= :from and a.assigned_at <= :to
                ORDER BY a.id", $base);

        $sections['quiz_attempts'] = parent::select("SELECT q.id AS attempt_id, q.assignment_id, ".$learner_cols.",
                       q.module_version_id, v.version_number, v.title AS module_title, q.item_index, q.attempt_number,
                       q.entry_type, q.corrects_id, q.score, q.passing_score, q.passed, q.correct_count, q.question_count,
                       q.answers, q.question_order, q.reason, q.created_by, q.date_created
                FROM training_quiz_attempts q
                JOIN training_learners l ON l.id = q.learner_id and l.company_id = q.company_id
                LEFT JOIN training_module_versions v ON v.id = q.module_version_id and v.company_id = q.company_id
                WHERE q.company_id = :company_id and ".$scope." and q.date_created >= :from and q.date_created <= :to
                ORDER BY q.id", $base);

        $sections['exercise_results'] = parent::select("SELECT x.id AS result_id, x.assignment_id, ".$learner_cols.",
                       x.module_version_id, v.version_number, v.title AS module_title, x.item_index, x.exercise_type,
                       x.outcome, x.response, x.file_name, x.entry_type, x.corrects_id, x.reason, x.created_by, x.date_created
                FROM training_exercise_results x
                JOIN training_learners l ON l.id = x.learner_id and l.company_id = x.company_id
                LEFT JOIN training_module_versions v ON v.id = x.module_version_id and v.company_id = x.company_id
                WHERE x.company_id = :company_id and ".$scope." and x.date_created >= :from and x.date_created <= :to
                ORDER BY x.id", $base);

        $sections['signoffs'] = parent::select("SELECT so.id AS signoff_id, so.assignment_id, ".$learner_cols.",
                       so.module_version_id, v.version_number, v.title AS module_title, so.item_index, so.policy_text,
                       so.signed_name, so.ip_address, so.entry_type, so.corrects_id, so.reason, so.created_by, so.date_created
                FROM training_signoffs so
                JOIN training_learners l ON l.id = so.learner_id and l.company_id = so.company_id
                LEFT JOIN training_module_versions v ON v.id = so.module_version_id and v.company_id = so.company_id
                WHERE so.company_id = :company_id and ".$scope." and so.date_created >= :from and so.date_created <= :to
                ORDER BY so.id", $base);

        $sections['completions'] = parent::select("SELECT c.id AS completion_id, c.assignment_id, ".$learner_cols.",
                       c.module_version_id, v.version_number, c.entry_type, c.completion_result, c.score, c.corrects_id,
                       c.reason, c.created_by, c.date_created
                FROM training_completions c
                JOIN training_learners l ON l.id = c.learner_id and l.company_id = c.company_id
                LEFT JOIN training_module_versions v ON v.id = c.module_version_id and v.company_id = c.company_id
                WHERE c.company_id = :company_id and ".$scope." and c.date_created >= :from and c.date_created <= :to
                ORDER BY c.id", $base);

        $sections['certificates'] = parent::select("SELECT ce.id AS certificate_id, ce.certificate_number, ".$learner_cols.",
                       ce.program_id, p.title AS program, ce.assignment_id, ce.certificate_title, ce.period_label, ce.issued_at
                FROM training_certificates ce
                JOIN training_learners l ON l.id = ce.learner_id and l.company_id = ce.company_id
                LEFT JOIN training_programs p ON p.id = ce.program_id and p.company_id = ce.company_id
                WHERE ce.company_id = :company_id and ".$scope." and ce.issued_at >= :from and ce.issued_at <= :to
                ORDER BY ce.id", $base);

        $out = array();

        foreach ($sections as $key => $rows) {
            $out[$key] = array(
                'name' => self::EXPORT_SECTIONS[$key],
                'head' => self::export_head($key),
                'rows' => $rows
            );
        }

        return $out;
    }

    /** Column names of each export section, in output order. */
    const EXPORT_HEADS = array(
        'assignments' => array(
            'assignment_id',
            'learner_id',
            'learner_name',
            'learner_email',
            'program_id',
            'program',
            'cycle',
            'month',
            'calendar_month',
            'kind',
            'module_title',
            'module_version_id',
            'version_number',
            'assigned_at',
            'due_at',
            'completed_at',
            'status',
            'latest_correction',
            'best_score'
        ),
        'quiz_attempts' => array(
            'attempt_id',
            'assignment_id',
            'learner_id',
            'learner_name',
            'learner_email',
            'module_version_id',
            'version_number',
            'module_title',
            'item_index',
            'attempt_number',
            'entry_type',
            'corrects_id',
            'score',
            'passing_score',
            'passed',
            'correct_count',
            'question_count',
            'answers',
            'question_order',
            'reason',
            'created_by',
            'date_created'
        ),
        'exercise_results' => array(
            'result_id',
            'assignment_id',
            'learner_id',
            'learner_name',
            'learner_email',
            'module_version_id',
            'version_number',
            'module_title',
            'item_index',
            'exercise_type',
            'outcome',
            'response',
            'file_name',
            'entry_type',
            'corrects_id',
            'reason',
            'created_by',
            'date_created'
        ),
        'signoffs' => array(
            'signoff_id',
            'assignment_id',
            'learner_id',
            'learner_name',
            'learner_email',
            'module_version_id',
            'version_number',
            'module_title',
            'item_index',
            'policy_text',
            'signed_name',
            'ip_address',
            'entry_type',
            'corrects_id',
            'reason',
            'created_by',
            'date_created'
        ),
        'completions' => array(
            'completion_id',
            'assignment_id',
            'learner_id',
            'learner_name',
            'learner_email',
            'module_version_id',
            'version_number',
            'entry_type',
            'completion_result',
            'score',
            'corrects_id',
            'reason',
            'created_by',
            'date_created'
        ),
        'certificates' => array(
            'certificate_id',
            'certificate_number',
            'learner_id',
            'learner_name',
            'learner_email',
            'program_id',
            'program',
            'assignment_id',
            'certificate_title',
            'period_label',
            'issued_at'
        )
    );

    public static function export_head(string $section): array
    {
        return self::EXPORT_HEADS[$section];
    }
}
