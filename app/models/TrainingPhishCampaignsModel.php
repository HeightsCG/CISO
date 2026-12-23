<?php
/**
 * Phishing campaigns: a name and a numbered list of months, each pointing at a
 * phishing email template or empty, assigned to clients with a start month the
 * way Training programs are. One test goes out per month of an assignment.
 * Month numbers are kept 1..n with no gaps. Every method is scoped by the firm.
 */
class TrainingPhishCampaignsModel extends Model
{
    /** Tests of a removed month are numbered from here up, out of the campaign. */
    const REMOVED_MONTH = 1000000;

    /* ---------------------------------------------------------- campaigns */

    /**
     * Campaign list: id, campaign_name, campaign_description, months,
     * empty_months (months with no email, or whose email was deleted) and
     * clients_assigned (Active or Paused). A campaign is complete, and so
     * assignable, when months > 0 and empty_months = 0.
     */
    public function campaigns(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT c.id, c.campaign_name, c.campaign_description,
                       (SELECT COUNT(*) FROM training_phish_campaign_months cm WHERE cm.campaign_id = c.id) AS months,
                       (SELECT COUNT(*) FROM training_phish_campaign_months cm
                          WHERE cm.campaign_id = c.id
                            AND (cm.template_id IS NULL
                                 OR NOT EXISTS (SELECT 1 FROM training_phish_templates t
                                                 WHERE t.id = cm.template_id and t.deleted = 0))) AS empty_months,
                       (SELECT COUNT(DISTINCT a.client_id)
                          FROM training_phish_assignments a
                          JOIN companies co ON co.id = a.client_id and co.parent_company_id = c.company_id and co.deleted = 0
                         WHERE a.campaign_id = c.id and a.assignment_status IN ('Active', 'Paused')) AS clients_assigned
                FROM training_phish_campaigns c
                WHERE c.company_id = :company_id
                ORDER BY c.campaign_name, c.id";

        return parent::select($sql, $where);
    }

    /** A campaign is complete when it has at least one month and every month carries a live email. */
    public function campaign_complete(int $company_id, int $campaign_id): bool
    {
        $where = array(
            'company_id' => $company_id,
            'campaign_a' => $campaign_id,
            'campaign_b' => $campaign_id,
            'campaign_c' => $campaign_id
        );
        $sql = "SELECT (SELECT COUNT(*) FROM training_phish_campaign_months cm WHERE cm.campaign_id = :campaign_a) AS months,
                       (SELECT COUNT(*) FROM training_phish_campaign_months cm
                          WHERE cm.campaign_id = :campaign_b
                            AND (cm.template_id IS NULL
                                 OR NOT EXISTS (SELECT 1 FROM training_phish_templates t
                                                 WHERE t.id = cm.template_id and t.deleted = 0))) AS empty_months
                  FROM training_phish_campaigns c
                 WHERE c.id = :campaign_c and c.company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 && (int) $rows[0]['months'] > 0 && (int) $rows[0]['empty_months'] === 0;
    }

    public function get_campaign(int $campaign_id, int $company_id)
    {
        $where = array(
            'id' => $campaign_id,
            'company_id' => $company_id
        );
        $sql = "SELECT id, company_id, campaign_name, campaign_description FROM training_phish_campaigns WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function create_campaign(int $company_id, string $campaign_name, string $campaign_description, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'campaign_name' => $campaign_name,
            'campaign_description' => $campaign_description,
            'created_by' => $by,
            'updated_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_phish_campaigns', $data);
    }

    public function save_campaign(int $company_id, int $campaign_id, string $campaign_name, string $campaign_description, int $by): void
    {
        $data = array(
            'campaign_name' => $campaign_name,
            'campaign_description' => $campaign_description,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $campaign_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_campaigns', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** Deletes the campaign and its months. Clients on it stop getting tests; tests already sent keep working. */
    public function delete_campaign(int $company_id, int $campaign_id): void
    {
        $where = array(
            'campaign_id' => $campaign_id,
            'company_id' => $company_id
        );
        parent::delete_all('training_phish_campaign_months', 'campaign_id = :campaign_id and company_id = :company_id', $where);

        $where = array(
            'id' => $campaign_id,
            'company_id' => $company_id
        );
        parent::delete('training_phish_campaigns', 'id = :id and company_id = :company_id', 1, $where);
    }

    /* ------------------------------------------------------------- months */

    /** Months in order: id, month_number, template_id (0 when empty), template_name. */
    public function months(int $campaign_id, int $company_id): array
    {
        $where = array(
            'campaign_id' => $campaign_id,
            'company_id' => $company_id
        );
        $sql = "SELECT cm.id, cm.month_number, cm.template_id, t.template_name
                FROM training_phish_campaign_months cm
                LEFT JOIN training_phish_templates t ON t.id = cm.template_id and t.company_id = cm.company_id and t.deleted = 0
                WHERE cm.campaign_id = :campaign_id and cm.company_id = :company_id
                ORDER BY cm.month_number, cm.id";
        $rows = parent::select($sql, $where);

        foreach ($rows as $i => $row) {
            $rows[$i]['id'] = (int) $row['id'];
            $rows[$i]['month_number'] = (int) $row['month_number'];
            $rows[$i]['template_id'] = $row['template_name'] === null ? 0 : (int) $row['template_id'];
            $rows[$i]['template_name'] = (string) ($row['template_name'] ?? '');
        }

        return $rows;
    }

    /** The month row with this id in the campaign, or null. */
    public function get_month(int $month_id, int $campaign_id, int $company_id)
    {
        foreach ($this->months($campaign_id, $company_id) as $month) {
            if ($month['id'] === $month_id) {
                return $month;
            }
        }

        return null;
    }

    /** The template id for this month number, or 0 when it is empty or missing. */
    public function template_for_month(int $campaign_id, int $month_number, int $company_id): int
    {
        foreach ($this->months($campaign_id, $company_id) as $month) {
            if ($month['month_number'] === $month_number) {
                return $month['template_id'];
            }
        }

        return 0;
    }

    public function add_month(int $company_id, int $campaign_id): int
    {
        $data = array(
            'company_id' => $company_id,
            'campaign_id' => $campaign_id,
            'month_number' => count($this->months($campaign_id, $company_id)) + 1,
            'template_id' => null,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_phish_campaign_months', $data);
    }

    /** Sets a month's phishing email, or empties the month when $template_id is 0. */
    public function set_month_template(int $company_id, int $campaign_id, int $month_id, int $template_id): void
    {
        $data = array(
            'template_id' => $template_id > 0 ? $template_id : null,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $month_id,
            'campaign_id' => $campaign_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_campaign_months', $data, 'id = :id and campaign_id = :campaign_id and company_id = :company_id', $where);
    }

    /** Removes a month; the months after it move up, and clients on the campaign carry on without skipping one. */
    public function remove_month(int $company_id, int $campaign_id, int $month_id): void
    {
        $month = $this->get_month($month_id, $campaign_id, $company_id);

        if ($month === null) {
            return;
        }

        $this->db->beginTransaction();

        try {
            $where = array(
                'campaign_id' => $campaign_id,
                'company_id' => $company_id
            );
            $sql = "SELECT * FROM training_phish_assignments
                    WHERE campaign_id = :campaign_id and company_id = :company_id and assignment_status IN ('Active', 'Paused')";

            foreach (parent::select($sql, $where) as $assignment) {
                $this->close_gap($company_id, $assignment, $month['month_number']);
            }

            $where = array(
                'id' => $month_id,
                'campaign_id' => $campaign_id,
                'company_id' => $company_id
            );
            parent::delete('training_phish_campaign_months', 'id = :id and campaign_id = :campaign_id and company_id = :company_id', 1, $where);
            $this->renumber($company_id, $campaign_id, array());
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Moves a client that is past month $removed, or was sent it, back one
     * number along with its tests, so its next month is still its next month.
     * The removed month's test takes the number before it when that is free and
     * it is the current month, so no second test goes out in its place;
     * otherwise it leaves the numbering and stays as history.
     */
    private function close_gap(int $company_id, array $assignment, int $removed): void
    {
        $zone = (new TrainingModel())->client_zone((int) $assignment['client_id'], $company_id);
        $current = TrainingClientsModel::current_month($assignment, (new DateTimeImmutable('now', $zone))->format('Y-m'));
        $tests = array();

        foreach ((new TrainingPhishModel())->assignment_tests($company_id, (int) $assignment['id']) as $test) {
            $tests[(int) $test['month_number']] = (int) $test['id'];
        }

        if ($current < $removed || ($current === $removed && !isset($tests[$removed]))) {
            return;
        }

        ksort($tests);

        if (isset($tests[$removed])) {
            $takes_before = $current === $removed && $removed > 1 && !isset($tests[$removed - 1]);
            $this->number_test($company_id, $tests[$removed], $takes_before ? $removed - 1 : self::REMOVED_MONTH + $tests[$removed]);
        }

        foreach ($tests as $number => $test_id) {
            if ($number > $removed && $number < self::REMOVED_MONTH) {
                $this->number_test($company_id, $test_id, $number - 1);
            }
        }

        $this->update_assignment($company_id, (int) $assignment['id'], (string) $assignment['assignment_status'], $assignment['paused_month'], (int) $assignment['paused_months'] + 1, null);
    }

    private function number_test(int $company_id, int $test_id, int $month_number): void
    {
        $data = array(
            'month_number' => $month_number
        );
        $where = array(
            'id' => $test_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_tests', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** Numbers the months 1..n. $order lists month ids in their new order; months not listed follow in their current order. */
    public function renumber(int $company_id, int $campaign_id, array $order): void
    {
        $known = array_column($this->months($campaign_id, $company_id), 'id');
        $ids = array_values(array_unique(array_merge(array_intersect(array_map('intval', $order), $known), $known)));

        foreach ($ids as $index => $id) {
            $data = array(
                'month_number' => $index + 1,
                'date_updated' => TrainingModel::now()
            );
            $where = array(
                'id' => $id,
                'company_id' => $company_id
            );
            parent::update('training_phish_campaign_months', $data, 'id = :id and company_id = :company_id', $where);
        }
    }

    /* -------------------------------------------------------- assignments */

    /** A client's campaigns with name and month count, oldest first. */
    public function assignments(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT a.*, c.campaign_name,
                       (SELECT COUNT(*) FROM training_phish_campaign_months cm WHERE cm.campaign_id = a.campaign_id) AS campaign_months
                FROM training_phish_assignments a
                JOIN training_phish_campaigns c ON c.id = a.campaign_id and c.company_id = a.company_id
                WHERE a.company_id = :company_id and a.client_id = :client_id
                ORDER BY a.start_month, a.id";

        return parent::select($sql, $where);
    }

    /** Every Active assignment on a live client, of one firm or of all firms ($company_id 0). */
    public function active_assignments(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'any_firm' => $company_id
        );
        $sql = "SELECT a.*, c.campaign_name,
                       (SELECT COUNT(*) FROM training_phish_campaign_months cm WHERE cm.campaign_id = a.campaign_id) AS campaign_months
                FROM training_phish_assignments a
                JOIN training_phish_campaigns c ON c.id = a.campaign_id and c.company_id = a.company_id
                JOIN companies co ON co.id = a.client_id and co.parent_company_id = a.company_id and co.deleted = 0
                WHERE a.assignment_status = 'Active' and (:any_firm = 0 or a.company_id = :company_id)
                ORDER BY a.company_id, a.id";

        return parent::select($sql, $where);
    }

    public function get_assignment(int $assignment_id, int $company_id, int $client_id)
    {
        foreach ($this->assignments($company_id, $client_id) as $row) {
            if ((int) $row['id'] === $assignment_id) {
                return $row;
            }
        }

        return null;
    }

    public function assign(int $company_id, int $client_id, int $campaign_id, string $start_month, int $send_day, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'campaign_id' => $campaign_id,
            'start_month' => $start_month,
            'send_day' => max(1, min(28, $send_day)),
            'assignment_status' => 'Active',
            'paused_month' => null,
            'paused_months' => 0,
            'completed_at' => null,
            'created_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_phish_assignments', $data);
    }

    private function update_assignment(int $company_id, int $assignment_id, string $assignment_status, $paused_month, int $paused_months, $completed_at): void
    {
        $data = array(
            'assignment_status' => $assignment_status,
            'paused_month' => $paused_month,
            'paused_months' => $paused_months,
            'completed_at' => $completed_at,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $assignment_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_assignments', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function set_send_day(int $company_id, int $assignment_id, int $send_day): void
    {
        $data = array(
            'send_day' => max(1, min(28, $send_day)),
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $assignment_id,
            'company_id' => $company_id
        );
        parent::update('training_phish_assignments', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function pause(int $company_id, array $assignment, string $month): void
    {
        $this->update_assignment($company_id, (int) $assignment['id'], 'Paused', $month, (int) $assignment['paused_months'], null);
    }

    public function resume(int $company_id, array $assignment, string $month): void
    {
        $from = max((string) $assignment['start_month'], (string) $assignment['paused_month']);
        $paused = (int) $assignment['paused_months'] + max(0, TrainingClientsModel::months_between($from, $month));
        $this->update_assignment($company_id, (int) $assignment['id'], 'Active', null, $paused, null);
    }

    public function complete(int $company_id, array $assignment): void
    {
        $this->update_assignment($company_id, (int) $assignment['id'], 'Completed', null, (int) $assignment['paused_months'], TrainingModel::now());
    }

    /** Deletes an assignment with its tests and their results. */
    public function remove_assignment(int $company_id, int $assignment_id): void
    {
        $where = array(
            'company_id' => $company_id,
            'test_company_id' => $company_id,
            'phish_assignment_id' => $assignment_id
        );
        parent::delete_all('training_phish_targets', 'company_id = :company_id and test_id IN (SELECT id FROM training_phish_tests WHERE company_id = :test_company_id and phish_assignment_id = :phish_assignment_id)', $where);

        $where = array(
            'company_id' => $company_id,
            'phish_assignment_id' => $assignment_id
        );
        parent::delete_all('training_phish_tests', 'company_id = :company_id and phish_assignment_id = :phish_assignment_id', $where);

        $where = array(
            'id' => $assignment_id,
            'company_id' => $company_id
        );
        parent::delete('training_phish_assignments', 'id = :id and company_id = :company_id', 1, $where);
    }
}
