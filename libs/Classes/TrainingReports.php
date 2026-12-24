<?php
/**
 * Assembles the Training reports from TrainingReportsModel. Holds the metric
 * definitions in one place so every view agrees:
 *
 *   Completion rate  = finished sends / sends in scope
 *   Assessment pass  = sends marked Passed / sends with an assessment result
 *   Average score    = total correct answers / total questions answered
 *   Overdue          = people with an unfinished send past its due date
 *   Phishing clicks  = targets clicked / targets delivered
 *
 * A rate over no eligible records is null, not zero, so the views can show
 * "No activity" rather than imply a failing score. Firm and per-client figures
 * are each summed from their own records; client percentages are never averaged
 * together.
 */
class TrainingReports
{
    const MAX_MONTHS = 60;

    private $model;

    public function __construct()
    {
        $this->model = new TrainingReportsModel();
    }

    /** Canonical filters from the posted values, each validated. */
    public static function normalize(array $raw): array
    {
        $from = self::as_month($raw, 'month_from');
        $to = self::as_month($raw, 'month_to');

        if ($from !== '' && $to !== '' && $from > $to) {
            list($from, $to) = array($to, $from);
        }

        return array(
            'client_id' => self::as_int($raw, 'client_id'),
            'program_id' => self::as_int($raw, 'program_id'),
            'module_id' => self::as_int($raw, 'module_id'),
            'campaign_id' => self::as_int($raw, 'campaign_id'),
            'person_id' => self::as_int($raw, 'person_id'),
            'month_from' => $from,
            'month_to' => $to,
            'completion' => self::as_enum($raw, 'completion', array('Finished', 'Not Finished')),
            'assessment' => self::as_enum($raw, 'assessment', array('Passed', 'Failed'))
        );
    }

    private static function as_int(array $raw, string $key): int
    {
        return isset($raw[$key]) && ctype_digit((string) $raw[$key]) ? (int) $raw[$key] : 0;
    }

    private static function as_month(array $raw, string $key): string
    {
        $value = isset($raw[$key]) ? (string) $raw[$key] : '';

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $value) === 1 ? $value : '';
    }

    private static function as_enum(array $raw, string $key, array $allowed): string
    {
        $value = isset($raw[$key]) ? (string) $raw[$key] : '';

        return in_array($value, $allowed, true) ? $value : '';
    }

    /** The default reporting window: the previous 12 months including the current one. */
    public static function default_range(string $now): array
    {
        $end = substr($now, 0, 7);
        $start = date('Y-m', strtotime(substr($now, 0, 7).'-01 -11 months'));

        return array($start, $end);
    }

    /** rate as a whole percent, or null when nothing is eligible. */
    public static function rate(int $numerator, int $denominator)
    {
        if ($denominator <= 0) {
            return null;
        }

        return (int) round($numerator / $denominator * 100);
    }

    /** The YYYY-MM months from $from to $to inclusive; past the cap the most recent months are kept. */
    public static function months(string $from, string $to): array
    {
        $out = array();
        $cursor = strtotime($from.'-01');
        $end = strtotime($to.'-01');

        if ($cursor === false || $end === false || $cursor > $end) {
            return $out;
        }

        while ($cursor <= $end) {
            $out[] = date('Y-m', $cursor);
            $cursor = strtotime('+1 month', $cursor);
        }

        return array_slice($out, -self::MAX_MONTHS);
    }

    private static function client_metrics(array $training, array $phish, int $people): array
    {
        return array(
            'people' => $people,
            'sent' => (int) $training['sent'],
            'finished' => (int) $training['finished'],
            'completion_rate' => self::rate((int) $training['finished'], (int) $training['sent']),
            'assessed' => (int) $training['assessed'],
            'passed' => (int) $training['passed'],
            'pass_rate' => self::rate((int) $training['passed'], (int) $training['assessed']),
            'avg_score' => self::rate((int) $training['correct'], (int) $training['questions']),
            'overdue_people' => (int) $training['overdue_people'],
            'phish_delivered' => (int) $phish['delivered'],
            'phish_clicked' => (int) $phish['clicked'],
            'phish_click_rate' => self::rate((int) $phish['clicked'], (int) $phish['delivered'])
        );
    }

    private static function empty_training(): array
    {
        return array('sent' => 0, 'finished' => 0, 'assessed' => 0, 'passed' => 0, 'correct' => 0, 'questions' => 0, 'overdue_people' => 0);
    }

    private static function empty_phish(): array
    {
        return array('delivered' => 0, 'clicked' => 0);
    }

    /** All-clients view: firm totals plus one comparison row per client. */
    public function summary(int $company_id, array $filters, string $now): array
    {
        $training = $this->model->training_totals($company_id, $filters, $now);
        $phish = $this->model->phishing_totals($company_id, $filters);
        $people = $this->model->people_count($company_id, $filters);
        $firm = self::client_metrics($training, $phish, $people);

        $byTraining = $this->model->training_by_client($company_id, $filters, $now);
        $byPhish = $this->model->phishing_by_client($company_id, $filters);
        $byPeople = $this->model->people_by_client($company_id, $filters);
        $rows = array();

        foreach ((new TrainingModel())->clients($company_id) as $client) {
            $id = (int) $client['id'];
            $t = isset($byTraining[$id]) ? $byTraining[$id] : self::empty_training();
            $p = isset($byPhish[$id]) ? $byPhish[$id] : self::empty_phish();
            $metrics = self::client_metrics($t, $p, isset($byPeople[$id]) ? $byPeople[$id] : 0);
            $metrics['client_id'] = $id;
            $metrics['client_name'] = (string) $client['company_name'];
            $metrics['has_activity'] = $metrics['sent'] > 0 || $metrics['phish_delivered'] > 0;
            $rows[] = $metrics;
        }

        return array(
            'firm' => $firm,
            'clients' => $rows
        );
    }

    /** Individual client view: stats, the monthly trend series, and the employee roster. */
    public function client_view(int $company_id, array $filters, string $now): array
    {
        $training = $this->model->training_totals($company_id, $filters, $now);
        $phish = $this->model->phishing_totals($company_id, $filters);
        $people = $this->model->people_count($company_id, $filters);
        $stats = self::client_metrics($training, $phish, $people);

        return array(
            'stats' => $stats,
            'trend' => $this->trend($company_id, $filters, $now),
            'employees' => $this->employees($company_id, $filters, $now)
        );
    }

    /** The monthly series across the active window (a month with no records has null rates, never a zero). */
    public function trend(int $company_id, array $filters, string $now): array
    {
        $from = $filters['month_from'];
        $to = $filters['month_to'];

        if ($from === '' || $to === '') {
            list($first, $last) = $this->model->month_bounds($company_id, $filters);
            $current = substr($now, 0, 7);
            $to = $to === '' ? max($current, $last) : $to;
            $from = $from === '' ? ($first === '' ? min($to, self::default_range($now)[0]) : $first) : $from;
        }

        $byMonth = $this->model->training_by_month($company_id, $filters, $now);
        $phishMonth = $this->model->phishing_by_month($company_id, $filters);
        $series = array();

        foreach (self::months($from, $to) as $month) {
            $t = isset($byMonth[$month]) ? $byMonth[$month] : null;
            $p = isset($phishMonth[$month]) ? $phishMonth[$month] : null;
            $sent = $t === null ? 0 : (int) $t['sent'];
            $assessed = $t === null ? 0 : (int) $t['assessed'];
            $delivered = $p === null ? 0 : (int) $p['delivered'];
            $series[] = array(
                'month' => $month,
                'label' => date('M Y', strtotime($month.'-01')),
                'sent' => $sent,
                'finished' => $t === null ? 0 : (int) $t['finished'],
                'completion_rate' => self::rate($t === null ? 0 : (int) $t['finished'], $sent),
                'passed' => $t === null ? 0 : (int) $t['passed'],
                'failed' => $t === null ? 0 : (int) $t['failed'],
                'pass_rate' => self::rate($t === null ? 0 : (int) $t['passed'], $assessed),
                'avg_score' => self::rate($t === null ? 0 : (int) $t['correct'], $t === null ? 0 : (int) $t['questions']),
                'overdue_people' => $sent === 0 ? null : (int) $t['overdue_people'],
                'phish_delivered' => $delivered,
                'phish_clicked' => $p === null ? 0 : (int) $p['clicked'],
                'phish_click_rate' => self::rate($p === null ? 0 : (int) $p['clicked'], $delivered)
            );
        }

        return $series;
    }

    /** One row per person in scope: assigned, finished, score, pass/fail, overdue, phishing. */
    public function employees(int $company_id, array $filters, string $now): array
    {
        $clicks = $this->model->phishing_clicks_by_person($company_id, $filters);
        $rows = array();

        foreach ($this->model->employee_rows($company_id, $filters, $now) as $row) {
            $id = (int) $row['person_id'];
            $sent = (int) $row['sent'];
            $assessed = (int) $row['assessed'];
            $click = isset($clicks[$id]) ? $clicks[$id] : self::empty_phish();
            $rows[] = array(
                'person_id' => $id,
                'person_name' => (string) $row['person_name'],
                'email' => (string) $row['email'],
                'client_id' => (int) $row['client_id'],
                'client_name' => (string) $row['client_name'],
                'assigned' => $sent,
                'finished' => (int) $row['finished'],
                'completion_rate' => self::rate((int) $row['finished'], $sent),
                'assessed' => $assessed,
                'passed' => (int) $row['passed'],
                'pass_rate' => self::rate((int) $row['passed'], $assessed),
                'avg_score' => self::rate((int) $row['correct'], (int) $row['questions']),
                'overdue' => (int) $row['overdue'],
                'last_finished' => $row['last_finished'] === null ? '' : date('M j, Y', strtotime((string) $row['last_finished'])),
                'phish_delivered' => (int) $click['delivered'],
                'phish_clicked' => (int) $click['clicked'],
                'phish_click_rate' => self::rate((int) $click['clicked'], (int) $click['delivered'])
            );
        }

        return $rows;
    }

    /** The clients, programs, modules, campaigns and people that drive the filter menus. */
    public function options(int $company_id): array
    {
        return array(
            'clients' => array_map(function ($r) {
                return array('id' => (int) $r['id'], 'name' => (string) $r['company_name']);
            }, (new TrainingModel())->clients($company_id)),
            'programs' => array_map(function ($r) {
                return array('id' => (int) $r['id'], 'name' => (string) $r['program_name']);
            }, $this->model->programs($company_id)),
            'modules' => array_map(function ($r) {
                return array('id' => (int) $r['id'], 'name' => (string) $r['module_title']);
            }, $this->model->modules($company_id)),
            'campaigns' => array_map(function ($r) {
                return array('id' => (int) $r['id'], 'name' => (string) $r['campaign_name']);
            }, $this->model->campaigns($company_id)),
            'people' => array_map(function ($r) {
                return array('id' => (int) $r['id'], 'name' => (string) $r['person_name'], 'client_id' => (int) $r['client_id']);
            }, $this->model->people($company_id, 0))
        );
    }

    /** The ids of one person's training records that pass the filters. */
    public function person_send_ids(int $company_id, int $person_id, array $filters): array
    {
        $filters['person_id'] = $person_id;

        return $this->model->send_ids($company_id, $filters);
    }

    /** "55%" or "No activity" for a rate that may be null. */
    public static function show_rate($rate): string
    {
        return $rate === null ? 'No activity' : $rate.'%';
    }

    /** Why a pass rate or score is missing: nothing sent, sent but nobody finished, or finished without a recorded result. */
    public static function no_result(int $sent, int $finished): string
    {
        if ($sent === 0) {
            return 'No activity';
        }

        return $finished === 0 ? 'Not taken' : 'Not recorded';
    }

    /** "82%", or the reason there is no pass rate or score. */
    public static function show_result($rate, int $sent, int $finished): string
    {
        return $rate === null ? self::no_result($sent, $finished) : $rate.'%';
    }

    /** "2 passed, 1 failed", or the reason nothing was assessed. */
    public static function show_assessment(int $assessed, int $passed, int $sent, int $finished): string
    {
        $parts = array();

        if ($passed > 0) {
            $parts[] = $passed.' passed';
        }

        if ($assessed > $passed) {
            $parts[] = ($assessed - $passed).' failed';
        }

        return $parts === array() ? self::no_result($sent, $finished) : implode(', ', $parts);
    }

    /** "Jan 2026 to Dec 2026", or "All time". */
    public static function show_period(array $filters): string
    {
        $from = $filters['month_from'] === '' ? '' : date('M Y', strtotime($filters['month_from'].'-01'));
        $to = $filters['month_to'] === '' ? '' : date('M Y', strtotime($filters['month_to'].'-01'));

        if ($from === '' && $to === '') {
            return 'All time';
        }

        if ($from === '') {
            return 'Through '.$to;
        }

        if ($to === '') {
            return 'From '.$from;
        }

        return $from === $to ? $from : $from.' to '.$to;
    }

    /** What an export covers, as label and value pairs: client, period and every active filter by name. */
    public function scope(int $company_id, array $filters): array
    {
        $options = $this->options($company_id);
        $scope = array(
            array('Client', $filters['client_id'] === 0 ? 'All Clients' : self::name_of($options['clients'], $filters['client_id'])),
            array('Period', self::show_period($filters))
        );

        foreach (array('program' => 'Program', 'module' => 'Module', 'campaign' => 'Campaign') as $key => $label) {
            if ($filters[$key.'_id'] > 0) {
                $scope[] = array($label, self::name_of($options[$key.'s'], $filters[$key.'_id']));
            }
        }

        if ($filters['person_id'] > 0) {
            $scope[] = array('Employee', self::name_of($options['people'], $filters['person_id']));
        }

        if ($filters['completion'] !== '') {
            $scope[] = array('Completion', $filters['completion'] === 'Finished' ? 'Completed' : 'Not completed');
        }

        if ($filters['assessment'] !== '') {
            $scope[] = array('Assessment', $filters['assessment']);
        }

        return $scope;
    }

    private static function name_of(array $items, int $id): string
    {
        foreach ($items as $item) {
            if ($item['id'] === $id) {
                return $item['name'];
            }
        }

        return 'Not found';
    }

    /** The headline figures as label and value pairs, shared by both exports. */
    public static function figures(array $m): array
    {
        return array(
            array('Employees', (string) $m['people']),
            array('Training completed', self::show_rate($m['completion_rate']).($m['sent'] > 0 ? ' ('.$m['finished'].' of '.$m['sent'].')' : '')),
            array('Assessment pass rate', self::show_result($m['pass_rate'], $m['sent'], $m['finished']).($m['assessed'] > 0 ? ' ('.$m['passed'].' of '.$m['assessed'].')' : '')),
            array('Average score', self::show_result($m['avg_score'], $m['sent'], $m['finished'])),
            array('Overdue people', (string) $m['overdue_people']),
            array('Phishing click rate', self::show_rate($m['phish_click_rate']).($m['phish_delivered'] > 0 ? ' ('.$m['phish_clicked'].' of '.$m['phish_delivered'].')' : ''))
        );
    }

    /** The rows of the CSV export, from the same figures the page shows. */
    public function csv_rows(int $company_id, array $filters, string $now): array
    {
        $rows = $this->scope($company_id, $filters);
        $rows[] = array();

        if ($filters['client_id'] === 0) {
            $summary = $this->summary($company_id, $filters, $now);
            $rows = array_merge($rows, self::figures($summary['firm']));
            $rows[] = array();
            $rows[] = array('Client', 'Employees', 'Training completion', 'Assessment pass rate', 'Average score', 'Overdue people', 'Phishing click rate');

            foreach ($summary['clients'] as $c) {
                $rows[] = array($c['client_name'], $c['people'], self::show_rate($c['completion_rate']), self::show_result($c['pass_rate'], $c['sent'], $c['finished']), self::show_result($c['avg_score'], $c['sent'], $c['finished']), $c['overdue_people'], self::show_rate($c['phish_click_rate']));
            }

            return $rows;
        }

        $view = $this->client_view($company_id, $filters, $now);
        $rows = array_merge($rows, self::figures($view['stats']));
        $rows[] = array();
        $rows[] = array('Month', 'Training completion', 'Assessment pass rate', 'Average score', 'Overdue people', 'Phishing click rate');

        foreach ($view['trend'] as $t) {
            $rows[] = array($t['label'], self::show_rate($t['completion_rate']), self::show_result($t['pass_rate'], $t['sent'], $t['finished']), self::show_result($t['avg_score'], $t['sent'], $t['finished']), $t['overdue_people'] === null ? 'No activity' : $t['overdue_people'], self::show_rate($t['phish_click_rate']));
        }

        $rows[] = array();
        $rows[] = array('Employee', 'Email', 'Assigned', 'Completed', 'Completion', 'Assessment', 'Average score', 'Overdue', 'Last completed', 'Phishing delivered', 'Phishing clicked');

        foreach ($view['employees'] as $e) {
            $rows[] = array($e['person_name'], $e['email'], $e['assigned'], $e['finished'], self::show_rate($e['completion_rate']), self::show_assessment($e['assessed'], $e['passed'], $e['assigned'], $e['finished']), $e['avg_score'] === null ? '' : $e['avg_score'].'%', $e['overdue'], $e['last_finished'], $e['phish_delivered'], $e['phish_clicked']);
        }

        return $rows;
    }
}
