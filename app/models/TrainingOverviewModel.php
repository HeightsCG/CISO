<?php
/**
 * Firm-wide counts behind the figures on the Training tabs. Removed people and
 * deleted clients never count.
 */
class TrainingOverviewModel extends Model
{
    public function people(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT COUNT(*) AS people, COUNT(DISTINCT pe.client_id) AS clients
                FROM training_people pe
                JOIN companies c ON c.id = pe.client_id and c.parent_company_id = pe.company_id and c.deleted = 0
                WHERE pe.company_id = :company_id and pe.removed_at IS NULL";

        return array_map('intval', parent::select($sql, $where)[0]);
    }

    /** The latest month with training sent, as YYYY-MM, or ''. */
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

    public function month_progress(int $company_id, string $calendar_month): array
    {
        $where = array(
            'company_id' => $company_id,
            'calendar_month' => $calendar_month
        );
        $sql = "SELECT COUNT(*) AS sent, COALESCE(SUM(s.finished_at IS NOT NULL), 0) AS finished
                FROM training_sends s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                JOIN companies c ON c.id = s.client_id and c.parent_company_id = s.company_id and c.deleted = 0
                WHERE s.company_id = :company_id and s.calendar_month = :calendar_month";

        return array_map('intval', parent::select($sql, $where)[0]);
    }

    /** People with any unfinished training past its due date. */
    public function overdue_people(int $company_id, string $now): int
    {
        $where = array(
            'company_id' => $company_id,
            'now' => $now
        );
        $sql = "SELECT COUNT(DISTINCT s.person_id) AS overdue
                FROM training_sends s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                JOIN companies c ON c.id = s.client_id and c.parent_company_id = s.company_id and c.deleted = 0
                WHERE s.company_id = :company_id and s.finished_at IS NULL and s.due_at <= :now";

        return (int) parent::select($sql, $where)[0]['overdue'];
    }

    public function score(int $company_id, string $since): array
    {
        $where = array(
            'company_id' => $company_id,
            'since' => $since
        );
        $sql = "SELECT COALESCE(SUM(s.correct_count), 0) AS correct, COALESCE(SUM(s.question_count), 0) AS questions
                FROM training_sends s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                JOIN companies c ON c.id = s.client_id and c.parent_company_id = s.company_id and c.deleted = 0
                WHERE s.company_id = :company_id and s.finished_at >= :since and s.question_count > 0";

        return array_map('intval', parent::select($sql, $where)[0]);
    }

    public function phishing(int $company_id, string $since): array
    {
        $where = array(
            'company_id' => $company_id,
            'since' => $since
        );
        $sql = "SELECT COUNT(*) AS delivered, COALESCE(SUM(s.clicked_at IS NOT NULL), 0) AS clicked
                FROM training_phish_targets s
                JOIN training_people pe ON pe.id = s.person_id and pe.company_id = s.company_id and pe.removed_at IS NULL
                JOIN companies c ON c.id = s.client_id and c.parent_company_id = s.company_id and c.deleted = 0
                WHERE s.company_id = :company_id and s.delivered_at >= :since";

        return array_map('intval', parent::select($sql, $where)[0]);
    }
}
