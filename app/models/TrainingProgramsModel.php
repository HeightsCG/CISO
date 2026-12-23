<?php
/**
 * Programs: a name, a description and a numbered list of months (Month 1, Month 2, ...),
 * each pointing at a library module or empty. Month numbers are kept
 * 1..n with no gaps by every change. Every method is scoped by the firm.
 */
class TrainingProgramsModel extends Model
{
    /**
     * Program list: id, program_name, program_description, months,
     * unready_months (months that are empty or whose module is not published)
     * and clients_assigned (Active or Paused). A program is ready, and so
     * assignable, when months > 0 and unready_months = 0.
     */
    public function programs(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT p.id, p.program_name, p.program_description,
                       (SELECT COUNT(*) FROM training_program_months pm WHERE pm.program_id = p.id) AS months,
                       (SELECT COUNT(*) FROM training_program_months pm
                          LEFT JOIN training_modules m ON m.id = pm.module_id and m.company_id = pm.company_id
                          WHERE pm.program_id = p.id
                            AND (pm.module_id IS NULL OR m.id IS NULL OR m.module_status <> 'Published')) AS unready_months,
                       (SELECT COUNT(DISTINCT cp.client_id)
                          FROM training_client_programs cp
                          JOIN companies c ON c.id = cp.client_id and c.parent_company_id = p.company_id and c.deleted = 0
                         WHERE cp.program_id = p.id and cp.assignment_status IN ('Active', 'Paused')) AS clients_assigned
                FROM training_programs p
                WHERE p.company_id = :company_id
                ORDER BY p.program_name, p.id";

        return parent::select($sql, $where);
    }

    /** A program is ready when it has at least one month and every month holds a published module. */
    public function program_complete(int $company_id, int $program_id): bool
    {
        $where = array(
            'company_id' => $company_id,
            'program_a' => $program_id,
            'program_b' => $program_id,
            'program_c' => $program_id
        );
        $sql = "SELECT (SELECT COUNT(*) FROM training_program_months pm WHERE pm.program_id = :program_a) AS months,
                       (SELECT COUNT(*) FROM training_program_months pm
                          LEFT JOIN training_modules m ON m.id = pm.module_id and m.company_id = pm.company_id
                          WHERE pm.program_id = :program_b
                            AND (pm.module_id IS NULL OR m.id IS NULL OR m.module_status <> 'Published')) AS unready_months
                  FROM training_programs p
                 WHERE p.id = :program_c and p.company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 && (int) $rows[0]['months'] > 0 && (int) $rows[0]['unready_months'] === 0;
    }

    public function get_program(int $program_id, int $company_id)
    {
        $where = array(
            'id' => $program_id,
            'company_id' => $company_id
        );
        $sql = "SELECT id, company_id, program_name, program_description FROM training_programs WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function create_program(int $company_id, string $program_name, string $program_description, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'program_name' => $program_name,
            'program_description' => $program_description,
            'created_by' => $by,
            'updated_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_programs', $data);
    }

    public function save_program(int $company_id, int $program_id, string $program_name, string $program_description, int $by): void
    {
        $data = array(
            'program_name' => $program_name,
            'program_description' => $program_description,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $program_id,
            'company_id' => $company_id
        );
        parent::update('training_programs', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** Active or Paused assignments of the program on live clients. */
    private function running_assignments(int $program_id, int $company_id): array
    {
        $where = array(
            'program_id' => $program_id,
            'company_id' => $company_id
        );
        $sql = "SELECT cp.*
                FROM training_client_programs cp
                JOIN companies c ON c.id = cp.client_id and c.parent_company_id = cp.company_id and c.deleted = 0
                WHERE cp.program_id = :program_id and cp.company_id = :company_id and cp.assignment_status IN ('Active', 'Paused')";

        return parent::select($sql, $where);
    }

    /** Deletes the program and its months. Clients on it stop getting it; what people already did stays in their history. */
    public function delete_program(int $company_id, int $program_id): void
    {
        $where = array(
            'program_id' => $program_id,
            'company_id' => $company_id
        );
        parent::delete_all('training_program_months', 'program_id = :program_id and company_id = :company_id', $where);

        $where = array(
            'id' => $program_id,
            'company_id' => $company_id
        );
        parent::delete('training_programs', 'id = :id and company_id = :company_id', 1, $where);
    }

    /** Months in order: id, month_number, module_id (0 when empty), module_title, module_status. */
    public function months(int $program_id, int $company_id): array
    {
        $where = array(
            'program_id' => $program_id,
            'company_id' => $company_id
        );
        $sql = "SELECT pm.id, pm.month_number, pm.module_id, m.title AS module_title, m.module_status
                FROM training_program_months pm
                LEFT JOIN training_modules m ON m.id = pm.module_id and m.company_id = pm.company_id
                WHERE pm.program_id = :program_id and pm.company_id = :company_id
                ORDER BY pm.month_number, pm.id";
        $rows = parent::select($sql, $where);

        foreach ($rows as $i => $row) {
            $rows[$i]['id'] = (int) $row['id'];
            $rows[$i]['month_number'] = (int) $row['month_number'];
            $rows[$i]['module_id'] = $row['module_title'] === null ? 0 : (int) $row['module_id'];
            $rows[$i]['module_title'] = (string) ($row['module_title'] ?? '');
            $rows[$i]['module_status'] = (string) ($row['module_status'] ?? '');
        }

        return $rows;
    }

    public function month_count(int $program_id, int $company_id): int
    {
        return count($this->months($program_id, $company_id));
    }

    /** The month row with this id in the program, or null. */
    public function get_month(int $month_id, int $program_id, int $company_id)
    {
        foreach ($this->months($program_id, $company_id) as $month) {
            if ($month['id'] === $month_id) {
                return $month;
            }
        }

        return null;
    }

    /** The filled month with this number, or null when it is empty or missing. */
    public function module_for_month(int $program_id, int $month_number, int $company_id)
    {
        foreach ($this->months($program_id, $company_id) as $month) {
            if ($month['month_number'] === $month_number) {
                return $month['module_id'] > 0 ? $month : null;
            }
        }

        return null;
    }

    public function add_month(int $company_id, int $program_id): int
    {
        $data = array(
            'company_id' => $company_id,
            'program_id' => $program_id,
            'month_number' => $this->month_count($program_id, $company_id) + 1,
            'module_id' => null,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_program_months', $data);
    }

    /** Sets a month's module, or empties the month when $module_id is 0. */
    public function set_month_module(int $company_id, int $program_id, int $month_id, int $module_id): void
    {
        $data = array(
            'module_id' => $module_id > 0 ? $module_id : null,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $month_id,
            'program_id' => $program_id,
            'company_id' => $company_id
        );
        parent::update('training_program_months', $data, 'id = :id and program_id = :program_id and company_id = :company_id', $where);
    }

    /** Removes a month; the months after it move up, and clients on the program carry on without skipping one. */
    public function remove_month(int $company_id, int $program_id, int $month_id): void
    {
        $month = $this->get_month($month_id, $program_id, $company_id);

        if ($month === null) {
            return;
        }

        $this->db->beginTransaction();

        try {
            foreach ($this->running_assignments($program_id, $company_id) as $assignment) {
                $this->close_gap($company_id, $assignment, $month['month_number']);
            }

            $where = array(
                'id' => $month_id,
                'program_id' => $program_id,
                'company_id' => $company_id
            );
            parent::delete('training_program_months', 'id = :id and program_id = :program_id and company_id = :company_id', 1, $where);
            $this->renumber($company_id, $program_id, array());
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Moves a client that is past month $removed, or was sent it, back one
     * number along with its sends, so its next month is still its next
     * month. A send of the removed month takes the number before it when
     * that is free and it is the client's current month, so the earlier
     * month is not sent in its place; otherwise it leaves the numbering
     * (REMOVED_MONTH and up) and stays as history.
     */
    private function close_gap(int $company_id, array $assignment, int $removed): void
    {
        $zone = (new TrainingModel())->client_zone((int) $assignment['client_id'], $company_id);
        $current = TrainingClientsModel::current_month($assignment, (new DateTimeImmutable('now', $zone))->format('Y-m'));
        $where = array(
            'company_id' => $company_id,
            'client_program_id' => (int) $assignment['id'],
            'removed' => $removed,
            'top' => TrainingSendsModel::REMOVED_MONTH
        );
        $sql = "SELECT id, person_id, month_number FROM training_sends
                WHERE company_id = :company_id and client_program_id = :client_program_id and month_number >= :removed - 1 and month_number < :top
                ORDER BY month_number, id";
        $before = array();
        $moves = array();
        $sent = false;

        foreach (parent::select($sql, $where) as $send) {
            $number = (int) $send['month_number'];

            if ($number < $removed) {
                $before[(int) $send['person_id']] = true;
            } elseif ($number > $removed) {
                $moves[(int) $send['id']] = $number - 1;
            } else {
                $sent = true;
                $takes_before = $current === $removed && $removed > 1 && !isset($before[(int) $send['person_id']]);
                $moves[(int) $send['id']] = $takes_before ? $removed - 1 : TrainingSendsModel::REMOVED_MONTH + (int) $send['id'];
            }
        }

        if ($current < $removed || ($current === $removed && !$sent)) {
            return;
        }

        foreach ($moves as $send_id => $number) {
            $data = array(
                'month_number' => $number
            );
            $where = array(
                'id' => $send_id,
                'company_id' => $company_id
            );
            parent::update('training_sends', $data, 'id = :id and company_id = :company_id', $where);
        }

        $data = array(
            'paused_months' => (int) $assignment['paused_months'] + 1,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => (int) $assignment['id'],
            'company_id' => $company_id
        );
        parent::update('training_client_programs', $data, 'id = :id and company_id = :company_id', $where);
    }

    /**
     * Numbers the months 1..n. $order lists month ids in their new order;
     * months not listed follow in their current order.
     */
    public function renumber(int $company_id, int $program_id, array $order): void
    {
        $known = array_column($this->months($program_id, $company_id), 'id');
        $ids = array();

        foreach ($order as $id) {
            if (in_array((int) $id, $known, true) && !in_array((int) $id, $ids, true)) {
                $ids[] = (int) $id;
            }
        }

        foreach ($known as $id) {
            if (!in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        foreach ($ids as $index => $id) {
            $data = array(
                'month_number' => $index + 1,
                'date_updated' => TrainingModel::now()
            );
            $where = array(
                'id' => $id,
                'company_id' => $company_id
            );
            parent::update('training_program_months', $data, 'id = :id and company_id = :company_id', $where);
        }
    }
}
