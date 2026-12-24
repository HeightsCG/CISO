<?php
/**
 * Reporting queries for the Training section. Every query is scoped to the
 * firm (company_id) and, where asked, to one client. Rates are always computed
 * from the underlying eligible records: client rates are never averaged
 * together, and a scope with no records returns null so that no activity can be
 * told apart from zero performance.
 *
 * Training metrics read training_sends, which carries client_id directly, so a
 * send still counts for its client even when its program assignment was later
 * removed. Phishing metrics read training_phish_targets. Removed people and
 * deleted clients never count.
 */
class TrainingReportsModel extends Model
{
    /** True when a filter picks out particular training records rather than whole people. */
    private static function picks_training(array $filters): bool
    {
        return (int) $filters['module_id'] > 0 || (int) $filters['program_id'] > 0 || $filters['completion'] !== '' || $filters['assessment'] !== '';
    }

    /** The training filters on a sends alias. Placeholders carry $tag so one query can hold several copies. */
    private function send_filters(string $s, string $tag, array $filters, array &$where): string
    {
        $sql = '';

        if ((int) $filters['module_id'] > 0) {
            $where[$tag.'module_id'] = (int) $filters['module_id'];
            $sql .= " and ".$s.".module_id = :".$tag."module_id";
        }

        if ((int) $filters['program_id'] > 0) {
            $where[$tag.'program_id'] = (int) $filters['program_id'];
            $sql .= " and EXISTS (SELECT 1 FROM training_client_programs fcp WHERE fcp.id = ".$s.".client_program_id and fcp.company_id = ".$s.".company_id and fcp.program_id = :".$tag."program_id)";
        }

        if ($filters['month_from'] !== '') {
            $where[$tag.'month_from'] = $filters['month_from'];
            $sql .= " and ".$s.".calendar_month >= :".$tag."month_from";
        }

        if ($filters['month_to'] !== '') {
            $where[$tag.'month_to'] = $filters['month_to'];
            $sql .= " and ".$s.".calendar_month <= :".$tag."month_to";
        }

        if ($filters['completion'] === 'Finished') {
            $sql .= " and ".$s.".finished_at IS NOT NULL";
        } elseif ($filters['completion'] === 'Not Finished') {
            $sql .= " and ".$s.".finished_at IS NULL";
        }

        if ($filters['assessment'] !== '') {
            $where[$tag.'assessment'] = $filters['assessment'];
            $sql .= " and ".$s.".assessment_result = :".$tag."assessment";
        }

        return $sql;
    }

    /** The phishing filters on a targets alias. */
    private function target_filters(string $t, string $tag, array $filters, array &$where): string
    {
        $sql = " and ".$t.".delivered_at IS NOT NULL";

        if ((int) $filters['campaign_id'] > 0) {
            $where[$tag.'campaign_id'] = (int) $filters['campaign_id'];
            $sql .= " and EXISTS (SELECT 1 FROM training_phish_tests fts
                                  JOIN training_phish_assignments fpa ON fpa.id = fts.phish_assignment_id and fpa.company_id = fts.company_id
                                  WHERE fts.id = ".$t.".test_id and fts.company_id = ".$t.".company_id and fpa.campaign_id = :".$tag."campaign_id)";
        }

        if ($filters['month_from'] !== '') {
            $where[$tag.'month_from'] = $filters['month_from'].'-01 00:00:00';
            $sql .= " and ".$t.".delivered_at >= :".$tag."month_from";
        }

        if ($filters['month_to'] !== '') {
            $where[$tag.'month_to'] = self::month_end($filters['month_to']);
            $sql .= " and ".$t.".delivered_at <= :".$tag."month_to";
        }

        return $sql;
    }

    /** Keeps only people with a training record that passes the training filters. */
    private function has_matching_send(string $person, string $company, array $filters, array &$where): string
    {
        if (!self::picks_training($filters)) {
            return '';
        }

        return " and EXISTS (SELECT 1 FROM training_sends fs WHERE fs.person_id = ".$person." and fs.company_id = ".$company
            .$this->send_filters('fs', 'fs_', $filters, $where).")";
    }

    /** Keeps only people who were sent the chosen phishing campaign. */
    private function has_matching_target(string $person, string $company, array $filters, array &$where): string
    {
        if ((int) $filters['campaign_id'] === 0) {
            return '';
        }

        return " and EXISTS (SELECT 1 FROM training_phish_targets ft WHERE ft.person_id = ".$person." and ft.company_id = ".$company
            .$this->target_filters('ft', 'ft_', $filters, $where).")";
    }

    /** The shared WHERE for a training-sends query. */
    private function sends_where(int $company_id, array $filters): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = " WHERE s.company_id = :company_id";

        if ((int) $filters['client_id'] > 0) {
            $where['client_id'] = (int) $filters['client_id'];
            $sql .= " and s.client_id = :client_id";
        }

        if ((int) $filters['person_id'] > 0) {
            $where['person_id'] = (int) $filters['person_id'];
            $sql .= " and s.person_id = :person_id";
        }

        $sql .= $this->send_filters('s', 's_', $filters, $where);
        $sql .= $this->has_matching_target('s.person_id', 's.company_id', $filters, $where);

        return array($sql, $where);
    }

    /** The FROM + firm join shared by every sends query. */
    private function sends_from(): string
    {
        return " FROM training_sends s
                 JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                 JOIN companies c ON c.id = s.client_id and c.parent_company_id = s.company_id and c.deleted = 0";
    }

    /** The shared WHERE for a phishing-targets query. */
    private function phish_where(int $company_id, array $filters): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = " WHERE t.company_id = :company_id";

        if ((int) $filters['client_id'] > 0) {
            $where['client_id'] = (int) $filters['client_id'];
            $sql .= " and t.client_id = :client_id";
        }

        if ((int) $filters['person_id'] > 0) {
            $where['person_id'] = (int) $filters['person_id'];
            $sql .= " and t.person_id = :person_id";
        }

        $sql .= $this->target_filters('t', 't_', $filters, $where);
        $sql .= $this->has_matching_send('t.person_id', 't.company_id', $filters, $where);

        return array($sql, $where);
    }

    private function phish_from(): string
    {
        return " FROM training_phish_targets t
                 JOIN training_people pe ON pe.id = t.person_id and pe.company_id = t.company_id and pe.removed_at IS NULL
                 JOIN companies c ON c.id = t.client_id and c.parent_company_id = t.company_id and c.deleted = 0";
    }

    /** The shared WHERE for a people query: live people who pass every active filter. */
    private function people_where(int $company_id, array $filters): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = " WHERE pe.company_id = :company_id and pe.removed_at IS NULL";

        if ((int) $filters['client_id'] > 0) {
            $where['client_id'] = (int) $filters['client_id'];
            $sql .= " and pe.client_id = :client_id";
        }

        if ((int) $filters['person_id'] > 0) {
            $where['person_id'] = (int) $filters['person_id'];
            $sql .= " and pe.id = :person_id";
        }

        $sql .= $this->has_matching_send('pe.id', 'pe.company_id', $filters, $where);
        $sql .= $this->has_matching_target('pe.id', 'pe.company_id', $filters, $where);

        return array($sql, $where);
    }

    /** Last second of a YYYY-MM month, for an inclusive datetime upper bound. */
    private static function month_end(string $month): string
    {
        $start = strtotime($month.'-01 00:00:00');

        return date('Y-m-t 23:59:59', $start === false ? time() : $start);
    }

    /** One training-metrics row (sent, finished, assessed, passed, correct, questions, overdue people) for the scope. */
    public function training_totals(int $company_id, array $filters, string $now): array
    {
        list($whereSql, $where) = $this->sends_where($company_id, $filters);
        $where['now'] = $now;
        $sql = "SELECT
                    COUNT(*) AS sent,
                    COALESCE(SUM(s.finished_at IS NOT NULL), 0) AS finished,
                    COALESCE(SUM(s.assessment_result IS NOT NULL), 0) AS assessed,
                    COALESCE(SUM(s.assessment_result = 'Passed'), 0) AS passed,
                    COALESCE(SUM(CASE WHEN s.question_count > 0 THEN s.correct_count ELSE 0 END), 0) AS correct,
                    COALESCE(SUM(CASE WHEN s.question_count > 0 THEN s.question_count ELSE 0 END), 0) AS questions,
                    COUNT(DISTINCT CASE WHEN s.finished_at IS NULL and s.due_at <= :now THEN s.person_id END) AS overdue_people"
                .$this->sends_from().$whereSql;

        return array_map('intval', parent::select($sql, $where)[0]);
    }

    /** Phishing totals (delivered, opened, clicked) for the scope. */
    public function phishing_totals(int $company_id, array $filters): array
    {
        list($whereSql, $where) = $this->phish_where($company_id, $filters);
        $sql = "SELECT
                    COUNT(*) AS delivered,
                    COALESCE(SUM(t.opened_at IS NOT NULL), 0) AS opened,
                    COALESCE(SUM(t.clicked_at IS NOT NULL), 0) AS clicked"
                .$this->phish_from().$whereSql;

        return array_map('intval', parent::select($sql, $where)[0]);
    }

    /** People who pass every active filter. */
    public function people_count(int $company_id, array $filters): int
    {
        return array_sum($this->people_by_client($company_id, $filters));
    }

    /** Training totals grouped by client, keyed by client id. */
    public function training_by_client(int $company_id, array $filters, string $now): array
    {
        list($whereSql, $where) = $this->sends_where($company_id, $filters);
        $where['now'] = $now;
        $sql = "SELECT s.client_id,
                    COUNT(*) AS sent,
                    COALESCE(SUM(s.finished_at IS NOT NULL), 0) AS finished,
                    COALESCE(SUM(s.assessment_result IS NOT NULL), 0) AS assessed,
                    COALESCE(SUM(s.assessment_result = 'Passed'), 0) AS passed,
                    COALESCE(SUM(CASE WHEN s.question_count > 0 THEN s.correct_count ELSE 0 END), 0) AS correct,
                    COALESCE(SUM(CASE WHEN s.question_count > 0 THEN s.question_count ELSE 0 END), 0) AS questions,
                    COUNT(DISTINCT CASE WHEN s.finished_at IS NULL and s.due_at <= :now THEN s.person_id END) AS overdue_people"
                .$this->sends_from().$whereSql
                ." GROUP BY s.client_id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(int) $row['client_id']] = array_map('intval', $row);
        }

        return $out;
    }

    /** Phishing totals grouped by client, keyed by client id. */
    public function phishing_by_client(int $company_id, array $filters): array
    {
        list($whereSql, $where) = $this->phish_where($company_id, $filters);
        $sql = "SELECT t.client_id,
                    COUNT(*) AS delivered,
                    COALESCE(SUM(t.clicked_at IS NOT NULL), 0) AS clicked"
                .$this->phish_from().$whereSql
                ." GROUP BY t.client_id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(int) $row['client_id']] = array_map('intval', $row);
        }

        return $out;
    }

    /** People who pass every active filter, counted per client and keyed by client id. */
    public function people_by_client(int $company_id, array $filters): array
    {
        list($whereSql, $where) = $this->people_where($company_id, $filters);
        $sql = "SELECT pe.client_id, COUNT(*) AS people
                FROM training_people pe
                JOIN companies c ON c.id = pe.client_id and c.parent_company_id = pe.company_id and c.deleted = 0"
                .$whereSql
                ." GROUP BY pe.client_id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(int) $row['client_id']] = (int) $row['people'];
        }

        return $out;
    }

    /** First and last YYYY-MM holding a matching training or phishing record, or two empty strings. */
    public function month_bounds(int $company_id, array $filters): array
    {
        list($whereSql, $where) = $this->sends_where($company_id, $filters);
        $sends = parent::select("SELECT MIN(s.calendar_month) AS first_month, MAX(s.calendar_month) AS last_month".$this->sends_from().$whereSql, $where)[0];
        list($whereSql, $where) = $this->phish_where($company_id, $filters);
        $phish = parent::select("SELECT DATE_FORMAT(MIN(t.delivered_at), '%Y-%m') AS first_month, DATE_FORMAT(MAX(t.delivered_at), '%Y-%m') AS last_month".$this->phish_from().$whereSql, $where)[0];
        $months = array_filter(array($sends['first_month'], $sends['last_month'], $phish['first_month'], $phish['last_month']));

        return $months === array() ? array('', '') : array(min($months), max($months));
    }

    /** The ids of the training records that pass every active filter. */
    public function send_ids(int $company_id, array $filters): array
    {
        list($whereSql, $where) = $this->sends_where($company_id, $filters);

        return array_map('intval', array_column(parent::select("SELECT s.id".$this->sends_from().$whereSql, $where), 'id'));
    }

    /** Training totals grouped by calendar month for the scope, keyed by YYYY-MM. */
    public function training_by_month(int $company_id, array $filters, string $now): array
    {
        list($whereSql, $where) = $this->sends_where($company_id, $filters);
        $where['now'] = $now;
        $sql = "SELECT s.calendar_month,
                    COUNT(*) AS sent,
                    COALESCE(SUM(s.finished_at IS NOT NULL), 0) AS finished,
                    COALESCE(SUM(s.assessment_result IS NOT NULL), 0) AS assessed,
                    COALESCE(SUM(s.assessment_result = 'Passed'), 0) AS passed,
                    COALESCE(SUM(s.assessment_result = 'Failed'), 0) AS failed,
                    COALESCE(SUM(CASE WHEN s.question_count > 0 THEN s.correct_count ELSE 0 END), 0) AS correct,
                    COALESCE(SUM(CASE WHEN s.question_count > 0 THEN s.question_count ELSE 0 END), 0) AS questions,
                    COUNT(DISTINCT CASE WHEN s.finished_at IS NULL and s.due_at <= :now THEN s.person_id END) AS overdue_people"
                .$this->sends_from().$whereSql
                ." GROUP BY s.calendar_month";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(string) $row['calendar_month']] = $row;
        }

        return $out;
    }

    /** Phishing totals grouped by delivery month for the scope, keyed by YYYY-MM. */
    public function phishing_by_month(int $company_id, array $filters): array
    {
        list($whereSql, $where) = $this->phish_where($company_id, $filters);
        $sql = "SELECT DATE_FORMAT(t.delivered_at, '%Y-%m') AS ym,
                    COUNT(*) AS delivered,
                    COALESCE(SUM(t.clicked_at IS NOT NULL), 0) AS clicked"
                .$this->phish_from().$whereSql
                ." GROUP BY ym";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(string) $row['ym']] = $row;
        }

        return $out;
    }

    /** One row per person in the scope with their training roll-up and phishing outcomes. */
    public function employee_rows(int $company_id, array $filters, string $now): array
    {
        list($whereSql, $where) = $this->people_where($company_id, $filters);
        $where['now'] = $now;
        $sql = "SELECT pe.id AS person_id, pe.person_name, pe.email, pe.client_id, c.company_name AS client_name,
                    COUNT(s.id) AS sent,
                    COALESCE(SUM(s.finished_at IS NOT NULL), 0) AS finished,
                    COALESCE(SUM(s.assessment_result IS NOT NULL), 0) AS assessed,
                    COALESCE(SUM(s.assessment_result = 'Passed'), 0) AS passed,
                    COALESCE(SUM(CASE WHEN s.question_count > 0 THEN s.correct_count ELSE 0 END), 0) AS correct,
                    COALESCE(SUM(CASE WHEN s.question_count > 0 THEN s.question_count ELSE 0 END), 0) AS questions,
                    COALESCE(SUM(s.finished_at IS NULL and s.due_at <= :now), 0) AS overdue,
                    MAX(s.finished_at) AS last_finished"
                ." FROM training_people pe
                   JOIN companies c ON c.id = pe.client_id and c.parent_company_id = pe.company_id and c.deleted = 0
                   LEFT JOIN training_sends s ON s.person_id = pe.id and s.company_id = pe.company_id"
                .$this->send_filters('s', 's_', $filters, $where)
                .$whereSql
                ." GROUP BY pe.id, pe.person_name, pe.email, pe.client_id, c.company_name
                   ORDER BY c.company_name, pe.person_name";

        return parent::select($sql, $where);
    }

    /** Clicked phishing targets per person for the scope, keyed by person id. */
    public function phishing_clicks_by_person(int $company_id, array $filters): array
    {
        list($whereSql, $where) = $this->phish_where($company_id, $filters);
        $sql = "SELECT t.person_id,
                    COUNT(*) AS delivered,
                    COALESCE(SUM(t.clicked_at IS NOT NULL), 0) AS clicked"
                .$this->phish_from().$whereSql
                ." GROUP BY t.person_id";
        $out = array();

        foreach (parent::select($sql, $where) as $row) {
            $out[(int) $row['person_id']] = array_map('intval', $row);
        }

        return $out;
    }

    /** Programs of the firm for the program filter, id => name. */
    public function programs(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT id, program_name FROM training_programs WHERE company_id = :company_id ORDER BY program_name";

        return parent::select($sql, $where);
    }

    /** Modules of the firm for the module filter, id => title. */
    public function modules(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT id, title AS module_title FROM training_modules WHERE company_id = :company_id ORDER BY title";

        return parent::select($sql, $where);
    }

    /** Phishing campaigns of the firm for the campaign filter, id => name. */
    public function campaigns(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT id, campaign_name FROM training_phish_campaigns WHERE company_id = :company_id ORDER BY campaign_name";

        return parent::select($sql, $where);
    }

    /** People of the firm for the employee filter (one client when set), id, name, client. */
    public function people(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT pe.id, pe.person_name, pe.client_id
                FROM training_people pe
                JOIN companies c ON c.id = pe.client_id and c.parent_company_id = pe.company_id and c.deleted = 0
                WHERE pe.company_id = :company_id and pe.removed_at IS NULL";

        if ($client_id > 0) {
            $where['client_id'] = $client_id;
            $sql .= " and pe.client_id = :client_id";
        }

        $sql .= " ORDER BY pe.person_name";

        return parent::select($sql, $where);
    }
}
