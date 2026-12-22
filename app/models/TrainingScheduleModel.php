<?php
/**
 * Queries for the monthly scheduler, the email log and the Needs Attention
 * list. Every method takes the firm id and scopes by it. Assignment rows and
 * the enrollment step that made them are written in one transaction on this
 * model's connection, so a crash never leaves a half-assigned month.
 */
class TrainingScheduleModel extends Model
{
    const JOB_NAME = 'training-worker';

    const LOCK_NAME = 'ciso_training_worker';

    const STALE_MINUTES = 60;

    public function __construct()
    {
        parent::__construct();
    }

    /* ---------- Overlap lock ---------- */

    /** Takes the worker lock on this connection. False when another run holds it. */
    public function acquire_lock(): bool
    {
        $rows = parent::select("SELECT GET_LOCK('".self::LOCK_NAME."', 0) AS got");

        return count($rows) === 1 && (int) $rows[0]['got'] === 1;
    }

    public function release_lock(): void
    {
        parent::select("SELECT RELEASE_LOCK('".self::LOCK_NAME."') AS released");
    }

    /** Runs left Running by a process that died are closed as Failed. */
    public function close_stale_runs(): void
    {
        $data = array(
            'run_status' => 'Failed',
            'summary' => 'Closed: the run stopped without finishing.',
            'finished_at' => TrainingModel::now()
        );
        $where = array(
            'job_name' => self::JOB_NAME
        );
        parent::update('training_job_runs', $data, "job_name = :job_name and run_status = 'Running'", $where);
    }

    public function start_run(string $run_key): int
    {
        $data = array(
            'job_name' => self::JOB_NAME,
            'run_key' => mb_substr($run_key, 0, 120),
            'run_status' => 'Running',
            'summary' => '',
            'started_at' => TrainingModel::now()
        );

        return (int) parent::insert('training_job_runs', $data);
    }

    public function finish_run(int $run_id, string $status, string $summary): void
    {
        $data = array(
            'run_status' => $status,
            'summary' => $summary,
            'finished_at' => TrainingModel::now()
        );
        $where = array(
            'id' => $run_id
        );
        parent::update('training_job_runs', $data, 'id = :id', $where);
    }

    /** Connected or previously connected (Error) directory connections not yet synced on the given day (Y-m-d, as stored). */
    public function connections_due(string $day_start): array
    {
        $where = array(
            'day_start' => $day_start
        );
        $sql = "SELECT d.id, d.company_id
                FROM training_directory_connections d
                JOIN companies c ON c.id = d.company_id and c.parent_company_id = 0 and c.deleted = 0
                WHERE d.deleted = 0 and d.connection_status IN ('Connected', 'Error')
                      and d.consented_tenant IS NOT NULL and d.consented_tenant <> ''
                      and (d.last_sync_at IS NULL or d.last_sync_at < :day_start)
                ORDER BY d.company_id, d.id";

        return parent::select($sql, $where);
    }

    /* ---------- Firms and programs ---------- */

    /** Firms with a program that may need work. */
    public function firms_with_programs(): array
    {
        $sql = "SELECT DISTINCT p.company_id
                FROM training_programs p
                JOIN companies c ON c.id = p.company_id and c.parent_company_id = 0 and c.deleted = 0
                WHERE p.program_kind = 'Program' and p.deleted = 0 and p.program_status IN ('Scheduled', 'Active')
                ORDER BY p.company_id";

        return array_map('intval', array_column(parent::select($sql), 'company_id'));
    }

    public function programs_with_status(int $company_id, array $statuses): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $in = array();

        foreach (array_values($statuses) as $i => $status) {
            $where['status_'.$i] = $status;
            $in[] = ':status_'.$i;
        }

        $sql = "SELECT * FROM training_programs
                WHERE company_id = :company_id and program_kind = 'Program' and deleted = 0
                      and program_status IN (".implode(', ', $in).")
                ORDER BY start_date, id";

        return parent::select($sql, $where);
    }

    /** The newest renewal draft or program made from this one. */
    public function renewal_of(int $company_id, int $program_id)
    {
        $where = array(
            'company_id' => $company_id,
            'previous_program_id' => $program_id
        );
        $sql = "SELECT * FROM training_programs
                WHERE company_id = :company_id and previous_program_id = :previous_program_id
                      and program_kind = 'Program' and deleted = 0
                ORDER BY id DESC LIMIT 1";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function set_renewal_state(int $company_id, int $program_id, string $state, string $note): void
    {
        $data = array(
            'renewal_state' => $state,
            'renewal_note' => mb_substr($note, 0, 1000),
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $program_id,
            'company_id' => $company_id
        );
        parent::update('training_programs', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function set_program_status(int $company_id, int $program_id, string $status): void
    {
        $data = array(
            'program_status' => $status,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $program_id,
            'company_id' => $company_id
        );
        parent::update('training_programs', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** The newest history row of one action on one entity, or null. */
    public function latest_history(int $company_id, string $entity_type, int $entity_id, string $action)
    {
        $where = array(
            'company_id' => $company_id,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'history_action' => $action
        );
        $sql = "SELECT * FROM training_history
                WHERE company_id = :company_id and entity_type = :entity_type and entity_id = :entity_id and history_action = :history_action
                ORDER BY id DESC LIMIT 1";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** The oldest history row of one action on one entity, or null. */
    public function first_history(int $company_id, string $entity_type, int $entity_id, string $action)
    {
        $where = array(
            'company_id' => $company_id,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'history_action' => $action
        );
        $sql = "SELECT * FROM training_history
                WHERE company_id = :company_id and entity_type = :entity_type and entity_id = :entity_id and history_action = :history_action
                ORDER BY id ASC LIMIT 1";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /* ---------- Enrollments ---------- */

    /** Active enrollments of one program with their learner's status. */
    public function program_enrollments(int $company_id, int $program_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT e.*, l.learner_status, l.department, l.job_title
                FROM training_enrollments e
                JOIN training_learners l ON l.id = e.learner_id and l.company_id = e.company_id
                WHERE e.company_id = :company_id and e.program_id = :program_id and e.enrollment_status = 'Active'
                ORDER BY e.id";

        return parent::select($sql, $where);
    }

    public function get_enrollment(int $company_id, int $enrollment_id)
    {
        $where = array(
            'id' => $enrollment_id,
            'company_id' => $company_id
        );
        $sql = "SELECT e.*, l.learner_status, l.department, l.job_title
                FROM training_enrollments e
                JOIN training_learners l ON l.id = e.learner_id and l.company_id = e.company_id
                WHERE e.id = :id and e.company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function open_enrollment_count(int $company_id, int $program_id): int
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT COUNT(*) AS n FROM training_enrollments
                WHERE company_id = :company_id and program_id = :program_id and enrollment_status IN ('Active', 'Paused')";

        return (int) parent::select($sql, $where)[0]['n'];
    }

    public function update_enrollment(int $company_id, int $enrollment_id, array $changes): void
    {
        $changes['date_updated'] = TrainingModel::now();
        $where = array(
            'enrollment_ref' => $enrollment_id,
            'enrollment_company' => $company_id
        );
        parent::update('training_enrollments', $changes, 'id = :enrollment_ref and company_id = :enrollment_company', $where);
    }

    /** A new enrollment row for a renewal or a repeat cycle. Returns its id. */
    public function add_enrollment(int $company_id, int $client_id, int $program_id, int $learner_id, $track_id, int $cycle, string $enrolled_on, $onboarding_at): int
    {
        $now = TrainingModel::now();
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'program_id' => $program_id,
            'learner_id' => $learner_id,
            'track_id' => $track_id,
            'cycle_number' => $cycle,
            'enrolled_on' => $enrolled_on,
            'onboarding_assigned_at' => $onboarding_at,
            'next_month_number' => 1,
            'enrollment_status' => 'Active',
            'end_action_taken' => '',
            'date_created' => $now,
            'date_updated' => $now
        );

        return (int) parent::insert('training_enrollments', $data);
    }

    public function max_cycle(int $company_id, int $program_id, int $learner_id): int
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id,
            'learner_id' => $learner_id
        );
        $sql = "SELECT COALESCE(MAX(cycle_number), 0) AS n FROM training_enrollments
                WHERE company_id = :company_id and program_id = :program_id and learner_id = :learner_id";

        return (int) parent::select($sql, $where)[0]['n'];
    }

    public function open_enrollment_in(int $company_id, int $program_id, int $learner_id)
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id,
            'learner_id' => $learner_id
        );
        $sql = "SELECT * FROM training_enrollments
                WHERE company_id = :company_id and program_id = :program_id and learner_id = :learner_id
                      and enrollment_status IN ('Active', 'Paused')
                ORDER BY id DESC LIMIT 1";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /* ---------- Assignments ---------- */

    /**
     * Inserts the month's assignment rows and moves the enrollment on, in one
     * transaction. $rows are complete training_assignments rows. A row that
     * already exists (same enrollment, slot and kind) is skipped. Returns the
     * new assignment ids keyed by the index of their row in $rows.
     */
    public function assign_step(int $company_id, int $enrollment_id, array $rows, array $enrollment_changes): array
    {
        $ids = array();
        $this->db->beginTransaction();

        try {
            foreach ($rows as $index => $row) {
                try {
                    $ids[$index] = (int) parent::insert('training_assignments', $row);
                } catch (PDOException $e) {
                    if ((string) $e->getCode() !== '23000') {
                        throw $e;
                    }
                }
            }
            $this->update_enrollment($company_id, $enrollment_id, $enrollment_changes);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $ids;
    }

    /* ---------- Monthly email ---------- */

    /** Learners of the firm who are Active and have an Active enrollment in an Active program. */
    public function email_candidates(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT DISTINCT l.*
                FROM training_learners l
                JOIN training_enrollments e ON e.learner_id = l.id and e.company_id = l.company_id and e.enrollment_status = 'Active'
                JOIN training_programs p ON p.id = e.program_id and p.company_id = e.company_id and p.program_status = 'Active' and p.deleted = 0
                WHERE l.company_id = :company_id and l.learner_status = 'Active'
                ORDER BY l.id";

        return parent::select($sql, $where);
    }

    /** The learner's Active programs through Active enrollments, earliest start first. */
    public function learner_active_programs(int $company_id, int $learner_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'learner_id' => $learner_id
        );
        $sql = "SELECT DISTINCT p.*
                FROM training_enrollments e
                JOIN training_programs p ON p.id = e.program_id and p.company_id = e.company_id and p.program_status = 'Active' and p.deleted = 0
                WHERE e.company_id = :company_id and e.learner_id = :learner_id and e.enrollment_status = 'Active'
                ORDER BY p.start_date, p.id";

        return parent::select($sql, $where);
    }

    /**
     * Open work for the email: this month's new assignments and earlier ones
     * still not done after their due date, from Active enrollments of Active programs.
     */
    public function email_items(int $company_id, int $learner_id, string $calendar_month, string $now): array
    {
        $where = array(
            'company_id' => $company_id,
            'learner_id' => $learner_id,
            'month_new' => $calendar_month,
            'month_old' => $calendar_month,
            'due_before' => $now
        );
        $sql = "SELECT a.id, a.program_id, a.assignment_kind, a.calendar_month, a.month_number, a.cycle_number, a.due_at, a.assignment_status,
                       a.module_version_id, COALESCE(v.title, s.slot_title, '') AS item_title, s.slot_title, p.title AS program_title,
                       CASE WHEN a.calendar_month = :month_new THEN 1 ELSE 0 END AS is_new
                FROM training_assignments a
                JOIN training_enrollments e ON e.id = a.enrollment_id and e.company_id = a.company_id and e.enrollment_status = 'Active'
                JOIN training_programs p ON p.id = a.program_id and p.company_id = a.company_id and p.program_status = 'Active' and p.deleted = 0
                LEFT JOIN training_module_versions v ON v.id = a.module_version_id and v.company_id = a.company_id
                LEFT JOIN training_program_slots s ON s.id = a.slot_id and s.company_id = a.company_id
                WHERE a.company_id = :company_id and a.learner_id = :learner_id
                      and a.assignment_status IN ('Assigned', 'In Progress')
                      and (a.calendar_month = :month_old or a.due_at < :due_before)
                ORDER BY a.due_at, a.id";

        return parent::select($sql, $where);
    }

    /** Inserts the log row. Returns its id, or 0 when this learner already has one for the month. */
    public function insert_email_log(array $row): int
    {
        try {
            return (int) parent::insert('training_email_log', $row);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                return 0;
            }
            throw $e;
        }
    }

    public function has_email_log(int $company_id, int $learner_id, string $calendar_month): bool
    {
        $where = array(
            'company_id' => $company_id,
            'learner_id' => $learner_id,
            'calendar_month' => $calendar_month
        );
        $sql = "SELECT id FROM training_email_log WHERE company_id = :company_id and learner_id = :learner_id and calendar_month = :calendar_month";

        return count(parent::select($sql, $where)) > 0;
    }

    /** Whether a Learner-role sign-in of this firm has never had its password set. */
    public function account_needs_password(int $company_id, int $user_id): bool
    {
        $where = array(
            'user_id' => $user_id,
            'company_id' => $company_id,
            'role_id' => TrainingAccess::LEARNER_ROLE_ID
        );
        $sql = "SELECT reset_pw FROM user_accounts
                WHERE user_id = :user_id and company_id = :company_id and role_id = :role_id and user_type = 'staff' and deleted = 0";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 && (int) $rows[0]['reset_pw'] === 1;
    }

    public function set_delivery(int $company_id, int $log_id, string $status, string $note): void
    {
        $data = array(
            'delivery_status' => $status,
            'delivery_note' => mb_substr($note, 0, 500)
        );
        $where = array(
            'id' => $log_id,
            'company_id' => $company_id
        );
        parent::update('training_email_log', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** The email log for the firm, newest first, optionally for one client and month. */
    public function email_log(int $company_id, $client_id, string $calendar_month, int $limit = 1000): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $filter = '';

        if ($client_id !== null) {
            $where['client_id'] = (int) $client_id;
            $filter .= ' and g.client_id = :client_id';
        }

        if ($calendar_month !== '') {
            $where['calendar_month'] = $calendar_month;
            $filter .= ' and g.calendar_month = :calendar_month';
        }

        $sql = "SELECT g.id, g.client_id, g.learner_id, g.calendar_month, g.to_email, g.subject, g.delivery_status, g.date_created,
                       l.first_name, l.last_name,
                       CASE WHEN g.client_id = 0 THEN 'Own Team' ELSE c.company_name END AS client_name
                FROM training_email_log g
                LEFT JOIN training_learners l ON l.id = g.learner_id and l.company_id = g.company_id
                LEFT JOIN companies c ON c.id = g.client_id and c.parent_company_id = g.company_id
                WHERE g.company_id = :company_id".$filter."
                ORDER BY g.calendar_month DESC, g.id DESC
                LIMIT ".max(1, min(5000, $limit));

        return parent::select($sql, $where);
    }

    public function email_months(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT DISTINCT calendar_month FROM training_email_log WHERE company_id = :company_id ORDER BY calendar_month DESC";

        return array_column(parent::select($sql, $where), 'calendar_month');
    }

    public function get_email(int $company_id, int $log_id)
    {
        $where = array(
            'id' => $log_id,
            'company_id' => $company_id
        );
        $sql = "SELECT g.*, l.first_name, l.last_name
                FROM training_email_log g
                LEFT JOIN training_learners l ON l.id = g.learner_id and l.company_id = g.company_id
                WHERE g.id = :id and g.company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /* ---------- Needs Attention ---------- */

    public function waiting_learner_count(int $company_id, int $program_id): int
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT COUNT(*) AS n FROM training_enrollments
                WHERE company_id = :company_id and program_id = :program_id and enrollment_status = 'Active' and end_action_taken = 'Waiting'";

        return (int) parent::select($sql, $where)[0]['n'];
    }

    /** Lowest month still to come for the program's open enrollments; null when nobody is enrolled. */
    public function lowest_upcoming_month(int $company_id, int $program_id)
    {
        $where = array(
            'company_id' => $company_id,
            'program_id' => $program_id
        );
        $sql = "SELECT MIN(CASE WHEN p.onboarding_enabled = 1 and e.onboarding_assigned_at IS NULL THEN 0 ELSE e.next_month_number END) AS m
                FROM training_enrollments e
                JOIN training_programs p ON p.id = e.program_id and p.company_id = e.company_id
                WHERE e.company_id = :company_id and e.program_id = :program_id and e.enrollment_status IN ('Active', 'Paused')";
        $rows = parent::select($sql, $where);

        return $rows[0]['m'] === null ? null : (int) $rows[0]['m'];
    }

    /** Slot skips logged for this program in one calendar month. */
    public function skipped_slots(int $company_id, int $program_id, string $calendar_month): array
    {
        $where = array(
            'company_id' => $company_id,
            'entity_id' => $program_id,
            'marker' => '%"calendar_month":"'.$calendar_month.'"%'
        );
        $sql = "SELECT details FROM training_history
                WHERE company_id = :company_id and entity_type = 'program' and entity_id = :entity_id
                      and history_action = 'Slot Skipped' and details LIKE :marker
                ORDER BY id DESC";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $details = json_decode((string) $row['details'], true);
            if (is_array($details)) {
                $out[] = $details;
            }
        }

        return $out;
    }

    public function has_history_marker(int $company_id, int $program_id, string $action, string $marker): bool
    {
        $where = array(
            'company_id' => $company_id,
            'entity_id' => $program_id,
            'history_action' => $action,
            'marker' => '%'.$marker.'%'
        );
        $sql = "SELECT id FROM training_history
                WHERE company_id = :company_id and entity_type = 'program' and entity_id = :entity_id
                      and history_action = :history_action and details LIKE :marker
                LIMIT 1";

        return count(parent::select($sql, $where)) > 0;
    }
}
