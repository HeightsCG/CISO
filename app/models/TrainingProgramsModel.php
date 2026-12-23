<?php
/**
 * Programs: a name and a numbered list of months (Month 1, Month 2, ...),
 * each pointing at a library module or empty. Month numbers are kept
 * 1..n with no gaps by every change. Every method is scoped by the firm.
 */
class TrainingProgramsModel extends Model
{
    /** Program list: id, program_name, months, clients_assigned (Active or Paused). */
    public function programs(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT p.id, p.program_name,
                       (SELECT COUNT(*) FROM training_program_months pm WHERE pm.program_id = p.id) AS months,
                       (SELECT COUNT(DISTINCT cp.client_id)
                          FROM training_client_programs cp
                          JOIN companies c ON c.id = cp.client_id and c.parent_company_id = p.company_id and c.deleted = 0
                         WHERE cp.program_id = p.id and cp.assignment_status IN ('Active', 'Paused')) AS clients_assigned
                FROM training_programs p
                WHERE p.company_id = :company_id
                ORDER BY p.program_name, p.id";

        return parent::select($sql, $where);
    }

    public function get_program(int $program_id, int $company_id)
    {
        $where = array(
            'id' => $program_id,
            'company_id' => $company_id
        );
        $sql = "SELECT id, company_id, program_name FROM training_programs WHERE id = :id and company_id = :company_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function create_program(int $company_id, string $program_name, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'program_name' => $program_name,
            'created_by' => $by,
            'updated_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_programs', $data);
    }

    public function rename_program(int $company_id, int $program_id, string $program_name, int $by): void
    {
        $data = array(
            'program_name' => $program_name,
            'updated_by' => $by,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $program_id,
            'company_id' => $company_id
        );
        parent::update('training_programs', $data, 'id = :id and company_id = :company_id', $where);
    }

    /** How many client assignments use the program, in any status. */
    public function assignment_count(int $program_id, int $company_id): int
    {
        $sql = "SELECT COUNT(*) AS assignments FROM training_client_programs WHERE program_id = :program_id and company_id = :company_id";
        $where = array(
            'program_id' => $program_id,
            'company_id' => $company_id
        );
        $rows = parent::select($sql, $where);

        return (int) ($rows[0]['assignments'] ?? 0);
    }

    /** Deletes the program and its months. */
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

    public function remove_month(int $company_id, int $program_id, int $month_id): void
    {
        if ($this->assignment_count($program_id, $company_id) > 0) {
            return;
        }

        $where = array(
            'id' => $month_id,
            'program_id' => $program_id,
            'company_id' => $company_id
        );
        parent::delete('training_program_months', 'id = :id and program_id = :program_id and company_id = :company_id', 1, $where);
        $this->renumber($company_id, $program_id, array());
    }

    /**
     * Numbers the months 1..n. $order lists month ids in their new order;
     * months not listed follow in their current order.
     */
    public function renumber(int $company_id, int $program_id, array $order): void
    {
        if ($this->assignment_count($program_id, $company_id) > 0) {
            return;
        }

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
