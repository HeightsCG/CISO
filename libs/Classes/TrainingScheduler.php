<?php
/**
 * The monthly training schedule. Called by bin/training-worker.php (cron)
 * and by the tests, always with the clock passed in, so a run can be
 * simulated at any moment.
 *
 * For each firm, in the firm's timezone:
 *  1. Scheduled programs whose start date has come become Active.
 *  2. Active programs inside their Renewal Notice window warn the firm and,
 *     for Extend and Start Another Program, prepare the next draft.
 *  3. Once a program's Send Day and Send Time have passed in a calendar month,
 *     each Active enrollment of an Active learner takes one step: onboarding
 *     first when it is on and not yet had, then month 1, 2, ... When the last
 *     month has been assigned and the next step comes due, the program's
 *     When Program Ends setting decides what happens.
 *  4. Programs that end (End, Start Another Program) and have nobody left
 *     become Completed.
 *  5. One email per learner per calendar month lists the month's new work and
 *     anything overdue (TrainingMailer).
 * Every step is keyed by calendar month, so running it again changes nothing.
 */
class TrainingScheduler
{
    private $training;

    private $programs;

    private $schedule;

    private $mailer;

    private $settings_cache = array();

    private $slot_cache = array();

    private $client_cache = array();

    private $counts = array();

    private $results = null;

    public function __construct()
    {
        $this->training = new TrainingModel();
        $this->programs = new TrainingProgramsModel();
        $this->schedule = new TrainingScheduleModel();
        $this->mailer = new TrainingMailer($this->training, $this->schedule);
    }

    /**
     * One worker run: takes the overlap lock, records the run in
     * training_job_runs and processes every firm (or one). When
     * $sync_directories is true, due directory connections are synced after
     * releasing the lock. Returns a summary with status 'locked' when another
     * run is still going.
     */
    public function run(DateTimeImmutable $now, int $only_firm = 0, bool $sync_directories = false): array
    {
        if (!$this->schedule->acquire_lock()) {
            return array(
                'status' => 'locked',
                'firms' => 0
            );
        }

        $this->schedule->close_stale_runs();
        $run_id = $this->schedule->start_run(($only_firm > 0 ? 'firm '.$only_firm : 'all').' at '.$now->format('c'));
        $totals = array(
            'status' => 'ok',
            'firms' => 0,
            'activated' => 0,
            'steps' => 0,
            'assignments' => 0,
            'skipped_slots' => 0,
            'emails' => 0,
            'completed' => 0
        );

        try {
            $firms = $only_firm > 0 ? array($only_firm) : $this->schedule->firms_with_programs();

            foreach ($firms as $company_id) {
                if ($this->training->get_firm($company_id) === null) {
                    continue;
                }
                $counts = $this->run_firm($company_id, $now);
                $totals['firms']++;
                foreach ($counts as $key => $value) {
                    $totals[$key] += $value;
                }
            }

            $this->schedule->finish_run($run_id, 'Finished', json_encode($totals));
        } catch (Throwable $e) {
            $this->schedule->finish_run($run_id, 'Failed', mb_substr($e->getMessage(), 0, 2000));
            $this->schedule->release_lock();
            throw $e;
        }

        $this->schedule->release_lock();

        if ($sync_directories && class_exists('TrainingDirectorySync')) {
            try {
                $totals['directory_syncs'] = $this->sync_directories($only_firm);
                $this->schedule->finish_run($run_id, 'Finished', json_encode($totals));
            } catch (Throwable $e) {
                $this->schedule->finish_run($run_id, 'Failed', mb_substr($e->getMessage(), 0, 2000));
                throw $e;
            }
        }

        return $totals;
    }

    private function sync_directories(int $only_firm): int
    {
        $synced = 0;
        $day_start = (new DateTimeImmutable('today'))->format('Y-m-d H:i:s');

        try {
            $connections = $this->schedule->connections_due($day_start);
        } catch (Throwable $e) {
            error_log('[training-worker] directory list failed: '.$e->getMessage());
            return 0;
        }

        $sync = count($connections) > 0 ? new TrainingDirectorySync() : null;

        foreach ($connections as $connection) {
            if ($only_firm > 0 && (int) $connection['company_id'] !== $only_firm) {
                continue;
            }
            try {
                $sync->run((int) $connection['company_id'], (int) $connection['id'], 0);
                $synced++;
            } catch (Throwable $e) {
                error_log('[training-worker] directory sync '.(int) $connection['id'].' failed: '.$e->getMessage());
            }
        }

        return $synced;
    }

    /** Processes one firm at one moment. Returns counts of what was done. */
    public function run_firm(int $company_id, DateTimeImmutable $now): array
    {
        $this->settings_cache = array();
        $this->slot_cache = array();
        $this->client_cache = array();
        $this->counts = array(
            'activated' => 0,
            'steps' => 0,
            'assignments' => 0,
            'skipped_slots' => 0,
            'emails' => 0,
            'completed' => 0
        );
        $local = $now->setTimezone(new DateTimeZone($this->training->firm_timezone($company_id)));
        $month = $local->format('Y-m');

        foreach ($this->schedule->programs_with_status($company_id, array('Scheduled')) as $program) {
            if (!$this->client_on($company_id, (int) $program['client_id'])) {
                continue;
            }
            $this->activate_if_started($company_id, $program, $local);
        }

        foreach ($this->schedule->programs_with_status($company_id, array('Active')) as $program) {
            if (!$this->client_on($company_id, (int) $program['client_id'])) {
                continue;
            }
            $this->renewal_notice($company_id, $program, $local);
        }

        foreach ($this->schedule->programs_with_status($company_id, array('Active')) as $program) {
            if (!$this->client_on($company_id, (int) $program['client_id']) || !$this->run_due($company_id, $program, $local)) {
                continue;
            }
            foreach ($this->schedule->program_enrollments($company_id, (int) $program['id']) as $enrollment) {
                if ($enrollment['learner_status'] !== 'Active' || $enrollment['last_assigned_calendar_month'] === $month) {
                    continue;
                }
                $this->advance($company_id, $enrollment, $program, $local);
            }
        }

        foreach ($this->schedule->programs_with_status($company_id, array('Active')) as $program) {
            $this->complete_if_finished($company_id, $program, $local);
        }

        $this->send_emails($company_id, $local);

        return $this->counts;
    }

    /**
     * Whether training is on for the client (the firm's own team always is).
     * With it off, nothing new is assigned and no email is sent; work already
     * assigned stays viewable.
     */
    private function client_on(int $company_id, int $client_id): bool
    {
        if ($client_id <= 0) {
            return true;
        }

        if (!isset($this->client_cache[$client_id])) {
            $this->client_cache[$client_id] = $this->training->client_training_enabled($company_id, $client_id);
        }

        return $this->client_cache[$client_id];
    }

    /* ---------- Clock helpers ---------- */

    /** A firm-local moment as the app stores datetimes (PHP default timezone). */
    public static function db_time(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /** Adds whole months to a Y-m-d date, keeping the day where the month allows. */
    public static function add_months(string $date, int $months): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new InvalidArgumentException('Not a date: '.$date);
        }

        list($y, $m, $d) = array_map('intval', explode('-', $date));
        $index = $y * 12 + ($m - 1) + $months;
        $year = intdiv($index, 12);
        $mon = $index % 12 + 1;
        $last = (int) date('t', mktime(12, 0, 0, $mon, 1, $year));

        return sprintf('%04d-%02d-%02d', $year, $mon, min($d, $last));
    }

    public function settings(int $company_id, int $program_id): array
    {
        if (!isset($this->settings_cache[$program_id])) {
            $this->settings_cache[$program_id] = $this->training->settings_values($company_id, $program_id);
        }

        return $this->settings_cache[$program_id];
    }

    /** When this calendar month's run for the program comes due, firm-local. */
    public function send_moment(int $company_id, array $program, DateTimeImmutable $local): DateTimeImmutable
    {
        $settings = $this->settings($company_id, (int) $program['id']);
        $day = max(1, min(28, (int) ($settings['send_day'] ?? 1)));
        $time = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($settings['send_time'] ?? '')) ? (string) $settings['send_time'] : '09:00';

        return new DateTimeImmutable($local->format('Y-m-').sprintf('%02d', $day).' '.$time.':00', $local->getTimezone());
    }

    /** Whether the program has a real start date; programs without one are never scheduled. */
    public static function has_start(array $program): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($program['start_date'] ?? '')) === 1;
    }

    public function run_due(int $company_id, array $program, DateTimeImmutable $local): bool
    {
        if ($program['program_status'] !== 'Active' || !self::has_start($program)) {
            return false;
        }

        if ($local->format('Y-m') < substr((string) $program['start_date'], 0, 7)) {
            return false;
        }

        return $local >= $this->send_moment($company_id, $program, $local);
    }

    /* ---------- Program status ---------- */

    private function activate_if_started(int $company_id, array $program, DateTimeImmutable $local): bool
    {
        if ($program['program_status'] !== 'Scheduled' || !self::has_start($program) || $program['start_date'] > $local->format('Y-m-d')) {
            return false;
        }

        $this->schedule->set_program_status($company_id, (int) $program['id'], 'Active');
        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Started', array(
            'start_date' => $program['start_date']
        ), 0);
        $this->counts['activated']++;

        return true;
    }

    private function complete_if_finished(int $company_id, array $program, DateTimeImmutable $local): void
    {
        if (!self::has_start($program)) {
            return;
        }

        $ending = (string) ($this->settings($company_id, (int) $program['id'])['when_program_ends'] ?? '');

        if (!in_array($ending, array('End', 'Start Another Program'), true)) {
            return;
        }

        if ($local->format('Y-m-d') < $this->end_date($company_id, $program)) {
            return;
        }

        if ($this->schedule->open_enrollment_count($company_id, (int) $program['id']) > 0) {
            return;
        }

        $this->schedule->set_program_status($company_id, (int) $program['id'], 'Completed');
        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Completed', array(
            'ending' => $ending,
            'end_date' => $this->end_date($company_id, $program)
        ), 0);
        $this->counts['completed']++;
    }

    /* ---------- Length, end date and extensions ---------- */

    /** The extension prepared and not yet started, or null. Holds from_length and to_length. */
    public function pending_extension(int $company_id, array $program)
    {
        $prepared = $this->schedule->latest_history($company_id, 'program', (int) $program['id'], 'Extension Prepared');

        if ($prepared === null) {
            return null;
        }

        $details = json_decode((string) $prepared['details'], true);

        if (!is_array($details) || (int) ($details['to_length'] ?? 0) !== (int) $program['length_months']) {
            return null;
        }

        $activated = $this->schedule->latest_history($company_id, 'program', (int) $program['id'], 'Extension Activated');

        if ($activated !== null && (int) $activated['id'] > (int) $prepared['id']) {
            return null;
        }

        return $details;
    }

    /** Months learners may be assigned: the length, less any extension still waiting. */
    public function end_length(int $company_id, array $program): int
    {
        $pending = $this->pending_extension($company_id, $program);

        return $pending !== null ? (int) $pending['from_length'] : (int) $program['length_months'];
    }

    public function end_date(int $company_id, array $program): string
    {
        return self::add_months((string) $program['start_date'], $this->end_length($company_id, $program));
    }

    /** Renewal Notice: warn once per end date and prepare the next draft. */
    private function renewal_notice(int $company_id, array $program, DateTimeImmutable $local): void
    {
        if (!self::has_start($program)) {
            return;
        }

        $settings = $this->settings($company_id, (int) $program['id']);
        $ending = (string) ($settings['when_program_ends'] ?? '');
        $end_date = $this->end_date($company_id, $program);
        $notice_days = max(0, (int) ($settings['renewal_notice_days'] ?? 0));
        $notice_from = (new DateTimeImmutable($end_date, $local->getTimezone()))->modify('-'.$notice_days.' days')->format('Y-m-d');

        if ($ending === 'Start Another Program') {
            $this->sync_renewal_state($company_id, $program);
        }

        if ($local->format('Y-m-d') < $notice_from) {
            return;
        }

        if (!$this->schedule->has_history_marker($company_id, (int) $program['id'], 'Renewal Notice', '"end_date":"'.$end_date.'"')) {
            $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Renewal Notice', array(
                'end_date' => $end_date,
                'ending' => $ending
            ), 0);
        }

        if ($ending === 'Extend' && $this->pending_extension($company_id, $program) === null && (int) $program['length_months'] < TrainingProgramsModel::MAX_LENGTH) {
            $this->prepare_extension($company_id, $program);
        }

        if ($ending === 'Start Another Program' && $this->schedule->renewal_of($company_id, (int) $program['id']) === null) {
            $this->prepare_renewal_program($company_id, $program);
        }
    }

    /** A renewal launched by hand marks the program it renews as Launched. */
    private function sync_renewal_state(int $company_id, array $program): void
    {
        $renewal = $this->schedule->renewal_of($company_id, (int) $program['id']);

        if ($renewal !== null && $renewal['program_status'] !== 'Draft' && $program['renewal_state'] !== 'Launched') {
            $this->schedule->set_renewal_state($company_id, (int) $program['id'], 'Launched', '');
        }
    }

    /**
     * Extend: appends the program's original length in new months (B's length
     * change), fills them with library modules not yet used (B's fill
     * suggestions), and leaves them waiting for review.
     */
    public function prepare_extension(int $company_id, array $program): array
    {
        $first = $this->schedule->first_history($company_id, 'program', (int) $program['id'], 'Extension Prepared');
        $first_details = $first !== null ? json_decode((string) $first['details'], true) : null;
        $from = (int) $program['length_months'];
        $by = is_array($first_details) && (int) ($first_details['from_length'] ?? 0) > 0 ? (int) $first_details['from_length'] : $from;
        $to = min(TrainingProgramsModel::MAX_LENGTH, $from + $by);
        $this->programs->apply_length($company_id, $program, $to, 0);
        $program = $this->training->get_program((int) $program['id'], $company_id);
        $added = array();
        $unfilled = array();

        foreach ($this->programs->fill_suggestions($company_id, $program)['suggestions'] as $pick) {
            if ((int) $pick['month'] <= $from) {
                continue;
            }
            if ((int) $pick['module_id'] === 0) {
                $unfilled[] = (int) $pick['month'];
                continue;
            }
            $this->programs->add_slot($company_id, (int) $program['id'], (int) $pick['month'], 'Module', (int) $pick['module_id'], null, 1);
            $added[] = array(
                'month' => (int) $pick['month'],
                'module_id' => (int) $pick['module_id'],
                'title' => (string) $pick['title']
            );
        }

        unset($this->slot_cache[(int) $program['id']]);
        $note = 'Months '.($from + 1).' to '.$to.' were added automatically and have not been reviewed.';

        if (count($unfilled) > 0) {
            $note .= ' '.(count($unfilled) === 1 ? 'Month '.$unfilled[0].' has' : 'Months '.implode(', ', $unfilled).' have').' no module yet.';
        }

        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Extension Prepared', array(
            'from_length' => $from,
            'to_length' => $to,
            'added' => $added,
            'unfilled' => $unfilled,
            'reviewed' => false
        ), 0);
        $this->schedule->set_renewal_state($company_id, (int) $program['id'], 'Prepared', $note);

        return array(
            'from_length' => $from,
            'to_length' => $to
        );
    }

    /** Start Another Program: a Draft copy of this program (B's copy), starting when it ends. */
    public function prepare_renewal_program(int $company_id, array $program): array
    {
        $existing = $this->schedule->renewal_of($company_id, (int) $program['id']);

        if ($existing !== null) {
            return $existing;
        }

        $start = $this->end_date($company_id, $program);
        $base = preg_replace('/ \(From [A-Z][a-z]{2} \d{4}\)$/', '', (string) $program['title']);
        $title = mb_substr($base, 0, 180).' (From '.date('M Y', strtotime($start)).')';
        $renewal_id = $this->programs->create_program($company_id, 0, array(
            'program_kind' => 'Program',
            'client_id' => (int) $program['client_id'],
            'title' => $title,
            'program_type_id' => (int) $program['program_type_id'],
            'start_date' => $start,
            'length_months' => (int) $program['length_months'],
            'onboarding_enabled' => (int) $program['onboarding_enabled'],
            'source_program_id' => (int) $program['id']
        ));
        $renewal = $this->training->get_program($renewal_id, $company_id);
        $this->programs->copy_structure($company_id, $program, $renewal, 0);
        $this->programs->update_program($company_id, $renewal_id, array(
            'previous_program_id' => (int) $program['id']
        ), 0);
        $this->training->history($company_id, (int) $program['client_id'], 'program', $renewal_id, 'Renewal Draft Prepared', array(
            'previous_program_id' => (int) $program['id'],
            'start_date' => $start
        ), 0);
        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Renewal Prepared', array(
            'renewal_program_id' => $renewal_id,
            'start_date' => $start
        ), 0);
        $this->schedule->set_renewal_state($company_id, (int) $program['id'], 'Prepared', 'A renewal draft, '.$title.', was prepared to start '.date('F j, Y', strtotime($start)).'. Review it before then.');
        unset($this->settings_cache[$renewal_id]);

        return $this->training->get_program($renewal_id, $company_id);
    }

    /** Readiness blockers as one sentence, for renewal notes. */
    private static function blocker_text(array $readiness): string
    {
        $blockers = array_slice($readiness['blockers'], 0, 5);
        $more = count($readiness['blockers']) - count($blockers);

        return implode(' ', $blockers).($more > 0 ? ' And '.$more.' more.' : '');
    }

    private function mark_waiting(int $company_id, array $program, string $note): void
    {
        if ($program['renewal_state'] === 'Waiting' && $program['renewal_note'] === $note) {
            return;
        }

        $this->schedule->set_renewal_state($company_id, (int) $program['id'], 'Waiting', $note);
        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Renewal Waiting', array(
            'note' => $note
        ), 0);
    }

    /**
     * Starts the waiting extension when it may start now. Automatic only with
     * Launch Automatically and a passing readiness check; $by > 0 is a person
     * approving it. Returns '' when started, otherwise why not.
     */
    public function start_extension(int $company_id, array $program, int $by): string
    {
        $pending = $this->pending_extension($company_id, $program);

        if ($pending === null) {
            return 'No extension is waiting.';
        }

        $mode = (string) ($this->settings($company_id, (int) $program['id'])['renewal_without_review'] ?? 'Wait for Review');
        $readiness = $this->programs->readiness($company_id, $program);

        if (!$readiness['ready']) {
            $this->mark_waiting($company_id, $program, 'The extension cannot start yet. '.self::blocker_text($readiness));
            return 'The extension cannot start yet. '.self::blocker_text($readiness);
        }

        if ($by === 0 && $mode !== 'Launch Automatically') {
            $this->mark_waiting($company_id, $program, 'Months '.((int) $pending['from_length'] + 1).' to '.(int) $pending['to_length'].' are waiting for review before learners continue.');
            return 'Waiting for review.';
        }

        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Extension Activated', array(
            'from_length' => (int) $pending['from_length'],
            'to_length' => (int) $pending['to_length'],
            'automatic' => $by === 0
        ), $by);
        $this->schedule->set_renewal_state($company_id, (int) $program['id'], 'Launched', '');

        return '';
    }

    /**
     * The renewal program learners move into, once it is Active. Launches the
     * draft automatically only with Launch Automatically and a passing
     * readiness check. Returns null while learners must wait.
     */
    private function active_renewal(int $company_id, array $program, DateTimeImmutable $local)
    {
        $renewal = $this->schedule->renewal_of($company_id, (int) $program['id']);

        if ($renewal === null) {
            $renewal = $this->prepare_renewal_program($company_id, $program);
            $program = $this->training->get_program((int) $program['id'], $company_id);
        }

        for ($hop = 0; $hop < 50 && $renewal['program_status'] === 'Completed'; $hop++) {
            $later = $this->schedule->renewal_of($company_id, (int) $renewal['id']);
            if ($later === null) {
                break;
            }
            $renewal = $later;
        }

        if ($renewal['program_status'] === 'Draft') {
            $mode = (string) ($this->settings($company_id, (int) $program['id'])['renewal_without_review'] ?? 'Wait for Review');
            $readiness = $this->programs->readiness($company_id, $renewal);
            if (!$readiness['ready']) {
                $this->mark_waiting($company_id, $program, $renewal['title'].' cannot launch yet. '.self::blocker_text($readiness));
                return null;
            }
            if ($mode !== 'Launch Automatically') {
                $this->mark_waiting($company_id, $program, $renewal['title'].' is waiting for review. Learners who finished wait until it is launched.');
                return null;
            }
            $this->programs->launch($company_id, $renewal, 0);
            $renewal = $this->training->get_program((int) $renewal['id'], $company_id);
        }

        if ($renewal['program_status'] === 'Scheduled' && $this->activate_if_started($company_id, $renewal, $local)) {
            $renewal = $this->training->get_program((int) $renewal['id'], $company_id);
        }

        if ($renewal['program_status'] !== 'Active') {
            $why = $renewal['program_status'] === 'Scheduled'
                ? $renewal['title'].' starts '.date('F j, Y', strtotime((string) $renewal['start_date'])).'. Learners who finished wait until then.'
                : $renewal['title'].' is '.strtolower((string) $renewal['program_status']).'. Learners who finished are waiting.';
            $this->mark_waiting($company_id, $program, $why);
            return null;
        }

        if ($program['renewal_state'] !== 'Launched') {
            $this->schedule->set_renewal_state($company_id, (int) $program['id'], 'Launched', '');
        }

        return $renewal;
    }

    /* ---------- One learner's monthly step ---------- */

    private function slots(int $company_id, int $program_id): array
    {
        if (!isset($this->slot_cache[$program_id])) {
            $this->slot_cache[$program_id] = $this->programs->get_slots($company_id, $program_id);
        }

        return $this->slot_cache[$program_id];
    }

    private function month_slots(int $company_id, int $program_id, int $month, $track_id): array
    {
        $out = array();

        foreach ($this->slots($company_id, $program_id) as $slot) {
            if ((int) $slot['month_number'] !== $month) {
                continue;
            }
            if ($slot['track_id'] !== null && ($track_id === null || (int) $slot['track_id'] !== (int) $track_id)) {
                continue;
            }
            $out[] = $slot;
        }

        return $out;
    }

    /**
     * Takes this calendar month's step for one enrollment. An ending may
     * start a new enrollment (Repeat, Start Another Program) whose first
     * step is taken in the same run.
     */
    private function advance(int $company_id, array $enrollment, array $program, DateTimeImmutable $local): void
    {
        $month = $local->format('Y-m');
        $program = $this->training->get_program((int) $program['id'], $company_id) ?? $program;

        for ($guard = 0; $guard < 3; $guard++) {
            if (!$this->run_due($company_id, $program, $local) || $enrollment['last_assigned_calendar_month'] === $month) {
                return;
            }

            $program_id = (int) $program['id'];
            $track_id = $enrollment['track_id'] === null ? null : (int) $enrollment['track_id'];

            if ((int) $program['onboarding_enabled'] === 1 && $enrollment['onboarding_assigned_at'] === null) {
                $slots = $this->month_slots($company_id, $program_id, 0, $track_id);
                if (count($slots) > 0) {
                    $this->assign($company_id, $enrollment, $program, 0, $slots, $local, array(
                        'onboarding_assigned_at' => self::db_time($local),
                        'last_assigned_calendar_month' => $month,
                        'end_action_taken' => ''
                    ));
                    return;
                }
            }

            $next = (int) $enrollment['next_month_number'];

            if ($next <= $this->end_length($company_id, $program)) {
                $this->assign($company_id, $enrollment, $program, $next, $this->month_slots($company_id, $program_id, $next, $track_id), $local, array(
                    'next_month_number' => $next + 1,
                    'last_assigned_calendar_month' => $month,
                    'end_action_taken' => ''
                ));
                return;
            }

            $ending = (string) ($this->settings($company_id, $program_id)['when_program_ends'] ?? '');
            $now = self::db_time($local);

            if ($ending === 'End') {
                $this->finish_enrollment($company_id, $enrollment, $program, 'End', $now);
                return;
            }

            if ($ending === 'Repeat') {
                $this->finish_enrollment($company_id, $enrollment, $program, 'Repeat', $now);
                $cycle = $this->schedule->max_cycle($company_id, $program_id, (int) $enrollment['learner_id']) + 1;
                $new_id = $this->schedule->add_enrollment($company_id, (int) $program['client_id'], $program_id, (int) $enrollment['learner_id'], $enrollment['track_id'], $cycle, $local->format('Y-m-d'), $enrollment['onboarding_assigned_at'] ?? $now);
                $this->training->history($company_id, (int) $program['client_id'], 'learner', (int) $enrollment['learner_id'], 'Cycle Started', array(
                    'program_id' => $program_id,
                    'enrollment_id' => $new_id,
                    'cycle_number' => $cycle
                ), 0);
                $enrollment = $this->schedule->get_enrollment($company_id, $new_id);
                continue;
            }

            if ($ending === 'Extend') {
                if ($this->pending_extension($company_id, $program) === null) {
                    $this->prepare_extension($company_id, $program);
                    $program = $this->training->get_program($program_id, $company_id);
                }
                if ($this->start_extension($company_id, $program, 0) !== '') {
                    $this->wait_enrollment($company_id, $enrollment, $program);
                    return;
                }
                $program = $this->training->get_program($program_id, $company_id);
                continue;
            }

            if ($ending === 'Start Another Program') {
                $renewal = $this->active_renewal($company_id, $program, $local);
                if ($renewal === null) {
                    $this->wait_enrollment($company_id, $enrollment, $program);
                    return;
                }
                $enrollment = $this->move_to_renewal($company_id, $enrollment, $program, $renewal, $local);
                $program = $renewal;
                continue;
            }

            $this->wait_enrollment($company_id, $enrollment, $program);
            return;
        }
    }

    private function finish_enrollment(int $company_id, array $enrollment, array $program, string $action, string $now): void
    {
        $this->schedule->update_enrollment($company_id, (int) $enrollment['id'], array(
            'enrollment_status' => 'Completed',
            'completed_at' => $now,
            'end_action_taken' => $action
        ));
        $this->training->history($company_id, (int) $program['client_id'], 'learner', (int) $enrollment['learner_id'], 'Program Finished', array(
            'program_id' => (int) $program['id'],
            'enrollment_id' => (int) $enrollment['id'],
            'cycle_number' => (int) $enrollment['cycle_number'],
            'ending' => $action
        ), 0);
    }

    private function wait_enrollment(int $company_id, array $enrollment, array $program): void
    {
        if ($enrollment['end_action_taken'] === 'Waiting') {
            return;
        }

        $this->schedule->update_enrollment($company_id, (int) $enrollment['id'], array(
            'end_action_taken' => 'Waiting'
        ));
        $this->training->history($company_id, (int) $program['client_id'], 'learner', (int) $enrollment['learner_id'], 'Waiting for Renewal', array(
            'program_id' => (int) $program['id'],
            'enrollment_id' => (int) $enrollment['id']
        ), 0);
    }

    /** Completes the old enrollment and enrolls the learner in the renewal; onboarding is not repeated. */
    private function move_to_renewal(int $company_id, array $enrollment, array $program, array $renewal, DateTimeImmutable $local): array
    {
        $learner_id = (int) $enrollment['learner_id'];
        $now = self::db_time($local);
        $this->finish_enrollment($company_id, $enrollment, $program, 'Start Another Program', $now);
        $existing = $this->schedule->open_enrollment_in($company_id, (int) $renewal['id'], $learner_id);

        if ($existing !== null) {
            return $this->schedule->get_enrollment($company_id, (int) $existing['id']);
        }

        $track_id = TrainingLearnersModel::match_track($this->programs->tracks($company_id, (int) $renewal['id']), (string) $enrollment['department'], (string) $enrollment['job_title']);
        $cycle = $this->schedule->max_cycle($company_id, (int) $renewal['id'], $learner_id) + 1;
        $new_id = $this->schedule->add_enrollment($company_id, (int) $renewal['client_id'], (int) $renewal['id'], $learner_id, $track_id, $cycle, $local->format('Y-m-d'), $enrollment['onboarding_assigned_at'] ?? $now);
        $this->training->history($company_id, (int) $renewal['client_id'], 'learner', $learner_id, 'Enrolled', array(
            'program_id' => (int) $renewal['id'],
            'enrollment_id' => $new_id,
            'track_id' => $track_id,
            'renewal_of' => (int) $program['id']
        ), 0);

        return $this->schedule->get_enrollment($company_id, $new_id);
    }

    /**
     * Writes one month's assignments. Each takes the module's published
     * version at this moment; a slot whose module is not published is skipped
     * and logged. Certificate slots tell the results area the certificate is due.
     */
    private function assign(int $company_id, array $enrollment, array $program, int $month_number, array $slots, DateTimeImmutable $local, array $changes): void
    {
        $settings = $this->settings($company_id, (int) $program['id']);
        $due_days = max(1, (int) ($settings['due_window_days'] ?? 30));
        $assigned_at = self::db_time($local);
        $due_at = self::db_time($local->modify('+'.$due_days.' days'));
        $calendar_month = $local->format('Y-m');
        $rows = array();

        foreach ($slots as $slot) {
            $version_id = null;
            if ($slot['slot_kind'] !== 'Certificate') {
                if ($slot['module_id'] === null || $slot['module_status'] !== 'Published' || empty($slot['published_version_id'])) {
                    $this->log_skip($company_id, $program, $slot, $calendar_month);
                    continue;
                }
                $version_id = (int) $slot['published_version_id'];
            }
            if ($slot['slot_kind'] === 'Certificate') {
                $kind = 'Certificate';
            } elseif ($slot['slot_kind'] === 'Assessment') {
                $kind = 'Assessment';
            } else {
                $kind = $month_number === 0 ? 'Onboarding' : 'Module';
            }
            $rows[] = array(
                'company_id' => $company_id,
                'client_id' => (int) $enrollment['client_id'],
                'program_id' => (int) $program['id'],
                'enrollment_id' => (int) $enrollment['id'],
                'learner_id' => (int) $enrollment['learner_id'],
                'slot_id' => (int) $slot['id'],
                'module_id' => $slot['module_id'] === null ? null : (int) $slot['module_id'],
                'module_version_id' => $version_id,
                'assignment_kind' => $kind,
                'cycle_number' => (int) $enrollment['cycle_number'],
                'month_number' => $month_number,
                'calendar_month' => $calendar_month,
                'assigned_at' => $assigned_at,
                'due_at' => $due_at,
                'assignment_status' => 'Assigned',
                'date_updated' => $assigned_at
            );
        }

        $ids = $this->schedule->assign_step($company_id, (int) $enrollment['id'], $rows, $changes);
        $this->counts['steps']++;
        $this->counts['assignments'] += count($ids);
        $this->training->history($company_id, (int) $enrollment['client_id'], 'learner', (int) $enrollment['learner_id'], 'Month Assigned', array(
            'program_id' => (int) $program['id'],
            'enrollment_id' => (int) $enrollment['id'],
            'cycle_number' => (int) $enrollment['cycle_number'],
            'month_number' => $month_number,
            'calendar_month' => $calendar_month,
            'assignment_ids' => array_values($ids)
        ), 0);

        foreach ($ids as $index => $assignment_id) {
            if ($rows[$index]['assignment_kind'] === 'Certificate' && class_exists('TrainingResultsModel') && method_exists('TrainingResultsModel', 'on_certificate_due')) {
                if ($this->results === null) {
                    $this->results = new TrainingResultsModel();
                }
                $this->results->on_certificate_due($company_id, (int) $assignment_id);
            }
        }
    }

    private function log_skip(int $company_id, array $program, array $slot, string $calendar_month): void
    {
        $this->counts['skipped_slots']++;
        $marker = '"slot_id":'.(int) $slot['id'].',"calendar_month":"'.$calendar_month.'"';

        if ($this->schedule->has_history_marker($company_id, (int) $program['id'], 'Slot Skipped', $marker)) {
            return;
        }

        $this->training->history($company_id, (int) $program['client_id'], 'program', (int) $program['id'], 'Slot Skipped', array(
            'slot_id' => (int) $slot['id'],
            'calendar_month' => $calendar_month,
            'month_number' => (int) $slot['month_number'],
            'module_id' => $slot['module_id'] === null ? 0 : (int) $slot['module_id'],
            'module_title' => (string) ($slot['module_title'] ?? ''),
            'reason' => 'The module is not published.'
        ), 0);
    }

    /* ---------- Monthly email ---------- */

    /**
     * One email per learner per calendar month, once every Active program the
     * learner is in has reached its send moment this month. Learners with
     * nothing new and nothing overdue get none.
     */
    private function send_emails(int $company_id, DateTimeImmutable $local): void
    {
        $month = $local->format('Y-m');
        $now = self::db_time($local);

        foreach ($this->schedule->email_candidates($company_id) as $learner) {
            if (!$this->client_on($company_id, (int) $learner['client_id'])) {
                continue;
            }
            if ($this->schedule->has_email_log($company_id, (int) $learner['id'], $month)) {
                continue;
            }
            $programs = $this->schedule->learner_active_programs($company_id, (int) $learner['id']);
            $due = count($programs) > 0;
            foreach ($programs as $program) {
                if (!$this->run_due($company_id, $program, $local)) {
                    $due = false;
                }
            }
            if (!$due) {
                continue;
            }
            $items = $this->schedule->email_items($company_id, (int) $learner['id'], $month, $now);
            if (count($items) === 0) {
                continue;
            }
            if ($this->mailer->monthly($company_id, $learner, $month, $items, $programs[0], $local) > 0) {
                $this->counts['emails']++;
            }
        }
    }

    /* ---------- Needs Attention ---------- */

    /**
     * What the firm should look at: renewals waiting, programs with
     * unpublished modules still to come (or skipped this month), and programs
     * inside their Renewal Notice window.
     */
    public function needs_attention(int $company_id, DateTimeImmutable $now): array
    {
        $this->settings_cache = array();
        $this->slot_cache = array();
        $local = $now->setTimezone(new DateTimeZone($this->training->firm_timezone($company_id)));
        $today = $local->format('Y-m-d');
        $items = array();

        foreach ($this->schedule->programs_with_status($company_id, array('Scheduled', 'Active', 'Paused')) as $program) {
            $program_id = (int) $program['id'];
            $client = $this->training->get_client((int) $program['client_id'], $company_id);
            $base = array(
                'program_id' => $program_id,
                'program_title' => $program['title'],
                'client_name' => (int) $program['client_id'] === 0 ? 'Own Team' : (string) ($client['company_name'] ?? '')
            );
            $settings = $this->settings($company_id, $program_id);
            $ending = (string) ($settings['when_program_ends'] ?? '');

            if ($program['renewal_state'] === 'Waiting') {
                $waiting = $this->schedule->waiting_learner_count($company_id, $program_id);
                $items[] = array_merge($base, array(
                    'kind' => 'waiting',
                    'message' => trim($program['renewal_note'].($waiting > 0 ? ' '.$waiting.' '.($waiting === 1 ? 'learner is' : 'learners are').' waiting.' : '')),
                    'can_start' => in_array($ending, array('Extend', 'Start Another Program'), true)
                ));
            }

            $upcoming = $this->schedule->lowest_upcoming_month($company_id, $program_id);
            $unpublished = array();

            foreach ($this->slots($company_id, $program_id) as $slot) {
                if ($slot['slot_kind'] === 'Certificate' || ($upcoming !== null && (int) $slot['month_number'] < $upcoming)) {
                    continue;
                }
                if ($slot['module_id'] === null || $slot['module_status'] !== 'Published' || empty($slot['published_version_id'])) {
                    $label = (int) $slot['month_number'] === 0 ? 'Onboarding' : 'Month '.(int) $slot['month_number'];
                    $unpublished[$label] = true;
                }
            }

            foreach ($this->schedule->skipped_slots($company_id, $program_id, $local->format('Y-m')) as $skip) {
                $unpublished[((int) ($skip['month_number'] ?? 0) === 0 ? 'Onboarding' : 'Month '.(int) $skip['month_number'])] = true;
            }

            if (count($unpublished) > 0) {
                $labels = array_keys($unpublished);
                $items[] = array_merge($base, array(
                    'kind' => 'unpublished',
                    'message' => (count($labels) === 1 ? $labels[0].' has' : implode(', ', $labels).' have').' a module that is not published. Learners skip it until it is.',
                    'can_start' => false
                ));
            }

            if ($program['program_status'] === 'Active' && self::has_start($program)) {
                $end_date = $this->end_date($company_id, $program);
                $notice_days = max(0, (int) ($settings['renewal_notice_days'] ?? 0));
                $notice_from = (new DateTimeImmutable($end_date, $local->getTimezone()))->modify('-'.$notice_days.' days')->format('Y-m-d');
                if ($today >= $notice_from && $today < $end_date && $program['renewal_state'] !== 'Waiting') {
                    $message = 'Ends '.date('F j, Y', strtotime($end_date)).'. When it ends: '.$ending.'.';
                    if (in_array($program['renewal_state'], array('Prepared'), true) && $program['renewal_note'] !== '') {
                        $message .= ' '.$program['renewal_note'];
                    }
                    $renewal = $ending === 'Start Another Program' ? $this->schedule->renewal_of($company_id, $program_id) : null;
                    $items[] = array_merge($base, array(
                        'kind' => 'ending',
                        'message' => $message,
                        'can_start' => false,
                        'renewal_program_id' => $renewal !== null ? (int) $renewal['id'] : 0
                    ));
                }
            }
        }

        return $items;
    }

    /**
     * A person starting a waiting renewal: the extension for Extend, or the
     * renewal draft's launch for Start Another Program. Both must pass the
     * readiness check. Returns '' on success, otherwise why not.
     */
    public function start_renewal(int $company_id, int $program_id, int $by, DateTimeImmutable $now): string
    {
        $this->settings_cache = array();
        $program = $this->training->get_program($program_id, $company_id);

        if ($program === null || $program['program_kind'] !== 'Program') {
            return 'Program not found.';
        }

        $ending = (string) ($this->settings($company_id, $program_id)['when_program_ends'] ?? '');

        if ($ending === 'Extend') {
            return $this->start_extension($company_id, $program, $by);
        }

        if ($ending !== 'Start Another Program') {
            return 'This program does not renew.';
        }

        $renewal = $this->schedule->renewal_of($company_id, $program_id);

        if ($renewal === null) {
            return 'No renewal has been prepared yet.';
        }

        if ($renewal['program_status'] !== 'Draft') {
            $this->sync_renewal_state($company_id, $program);
            return '';
        }

        $readiness = $this->programs->readiness($company_id, $renewal);

        if (!$readiness['ready']) {
            return $renewal['title'].' cannot launch yet. '.self::blocker_text($readiness);
        }

        $this->programs->launch($company_id, $renewal, $by);
        $this->schedule->set_renewal_state($company_id, $program_id, 'Launched', '');

        return '';
    }
}
