<?php
/**
 * A client's Training: the programs assigned to it and its people. Every
 * method is scoped by the firm and the client.
 *
 * An assignment starts at Month 1 in its start month (YYYY-MM). Its current
 * month counts calendar months from there, less the months it spent paused,
 * and stands still while it is paused. People share the client's current
 * month, so a person added mid-program starts at that month.
 */
class TrainingClientsModel extends Model
{
    /** Whole calendar months from $from to $to, both YYYY-MM. */
    public static function months_between(string $from, string $to): int
    {
        list($fy, $fm) = array_map('intval', explode('-', $from));
        list($ty, $tm) = array_map('intval', explode('-', $to));

        return ($ty - $fy) * 12 + ($tm - $fm);
    }

    /** The program month an assignment is on in calendar month $month (YYYY-MM); 0 before it starts. */
    public static function current_month(array $assignment, string $month): int
    {
        $at = $assignment['assignment_status'] === 'Paused' && (string) ($assignment['paused_month'] ?? '') !== '' ? (string) $assignment['paused_month'] : $month;
        $number = self::months_between((string) $assignment['start_month'], $at) + 1 - (int) $assignment['paused_months'];

        return max(0, $number);
    }

    public static function valid_month(string $month): bool
    {
        return preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month) === 1;
    }

    /** Assignments with program name and month count, oldest first. */
    public function assignments(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT cp.*, p.program_name,
                       (SELECT COUNT(*) FROM training_program_months pm WHERE pm.program_id = cp.program_id) AS program_months
                FROM training_client_programs cp
                JOIN training_programs p ON p.id = cp.program_id and p.company_id = cp.company_id
                WHERE cp.company_id = :company_id and cp.client_id = :client_id
                ORDER BY cp.start_month, cp.id";

        return parent::select($sql, $where);
    }

    /** Every Active assignment on a live client, of one firm or of all firms ($company_id 0). */
    public function active_assignments(int $company_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'any_firm' => $company_id
        );
        $sql = "SELECT cp.*, p.program_name,
                       (SELECT COUNT(*) FROM training_program_months pm WHERE pm.program_id = cp.program_id) AS program_months
                FROM training_client_programs cp
                JOIN training_programs p ON p.id = cp.program_id and p.company_id = cp.company_id
                JOIN companies c ON c.id = cp.client_id and c.parent_company_id = cp.company_id and c.deleted = 0
                WHERE cp.assignment_status = 'Active' and (:any_firm = 0 or cp.company_id = :company_id)
                ORDER BY cp.company_id, cp.id";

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

    public function assign(int $company_id, int $client_id, int $program_id, string $start_month, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'program_id' => $program_id,
            'start_month' => $start_month,
            'assignment_status' => 'Active',
            'paused_month' => null,
            'paused_months' => 0,
            'completed_at' => null,
            'created_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_client_programs', $data);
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
        parent::update('training_client_programs', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function pause(int $company_id, array $assignment, string $month): void
    {
        $this->update_assignment($company_id, (int) $assignment['id'], 'Paused', $month, (int) $assignment['paused_months'], null);
    }

    public function resume(int $company_id, array $assignment, string $month): void
    {
        $paused = (int) $assignment['paused_months'];
        $paused_month = (string) ($assignment['paused_month'] ?? '');

        if ($paused_month !== '') {
            $start = (string) ($assignment['start_month'] ?? '');
            $from = ($start !== '' && $paused_month < $start) ? $start : $paused_month;
            $paused += max(0, self::months_between($from, $month));
        }

        $this->update_assignment($company_id, (int) $assignment['id'], 'Active', null, $paused, null);
    }

    /** Whether any training has gone out for this assignment. */
    public function has_sends(int $company_id, int $assignment_id): bool
    {
        $where = array(
            'company_id' => $company_id,
            'client_program_id' => $assignment_id
        );

        return count(parent::select("SELECT id FROM training_sends WHERE company_id = :company_id and client_program_id = :client_program_id LIMIT 1", $where)) === 1;
    }

    /** Deletes an assignment with its sends and their answers. */
    public function remove_assignment(int $company_id, int $assignment_id): void
    {
        $where = array(
            'company_id' => $company_id,
            'send_company_id' => $company_id,
            'client_program_id' => $assignment_id
        );
        parent::delete_all('training_answers', 'company_id = :company_id and send_id IN (SELECT id FROM training_sends WHERE company_id = :send_company_id and client_program_id = :client_program_id)', $where);

        $where = array(
            'company_id' => $company_id,
            'client_program_id' => $assignment_id
        );
        parent::delete_all('training_sends', 'company_id = :company_id and client_program_id = :client_program_id', $where);

        $where = array(
            'id' => $assignment_id,
            'company_id' => $company_id
        );
        parent::delete('training_client_programs', 'id = :id and company_id = :company_id', 1, $where);
    }

    public function complete(int $company_id, array $assignment): void
    {
        $this->update_assignment($company_id, (int) $assignment['id'], 'Completed', null, (int) $assignment['paused_months'], TrainingModel::now());
    }

    /** Live people of the client, by name. */
    public function people(int $company_id, int $client_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT id, person_name, email, person_source, directory_connection_id, directory_id, date_created
                FROM training_people
                WHERE company_id = :company_id and client_id = :client_id and removed_at IS NULL
                ORDER BY person_name, email";

        return parent::select($sql, $where);
    }

    /** A person of the client, removed or not. */
    public function get_person(int $person_id, int $company_id, int $client_id)
    {
        $where = array(
            'id' => $person_id,
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT * FROM training_people WHERE id = :id and company_id = :company_id and client_id = :client_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function person_by_email(int $company_id, int $client_id, string $email)
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'email' => $email
        );
        $sql = "SELECT * FROM training_people WHERE company_id = :company_id and client_id = :client_id and email = :email";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    public function person_by_directory_id(int $company_id, int $client_id, string $directory_id)
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'directory_id' => $directory_id
        );
        $sql = "SELECT * FROM training_people WHERE company_id = :company_id and client_id = :client_id and directory_id = :directory_id";
        $rows = parent::select($sql, $where);

        return count($rows) === 1 ? $rows[0] : null;
    }

    /** People added by one directory connection, live or removed. */
    public function directory_people(int $company_id, int $connection_id): array
    {
        $where = array(
            'company_id' => $company_id,
            'connection_id' => $connection_id
        );
        $sql = "SELECT * FROM training_people WHERE company_id = :company_id and directory_connection_id = :connection_id";

        return parent::select($sql, $where);
    }

    public function add_person(int $company_id, int $client_id, string $person_name, string $email, string $person_source, $directory_connection_id, $directory_id, int $by): int
    {
        $data = array(
            'company_id' => $company_id,
            'client_id' => $client_id,
            'person_name' => $person_name,
            'email' => $email,
            'person_source' => $person_source,
            'directory_connection_id' => $directory_connection_id,
            'directory_id' => $directory_id,
            'removed_at' => null,
            'created_by' => $by,
            'date_created' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );

        return (int) parent::insert('training_people', $data);
    }

    /** Updates a person and makes them live again. */
    public function update_person(int $company_id, int $person_id, string $person_name, string $email, string $person_source, $directory_connection_id, $directory_id): void
    {
        $data = array(
            'person_name' => $person_name,
            'email' => $email,
            'person_source' => $person_source,
            'directory_connection_id' => $directory_connection_id,
            'directory_id' => $directory_id,
            'removed_at' => null,
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $person_id,
            'company_id' => $company_id
        );
        parent::update('training_people', $data, 'id = :id and company_id = :company_id', $where);
    }

    public function remove_person(int $company_id, int $person_id): void
    {
        $data = array(
            'removed_at' => TrainingModel::now(),
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'id' => $person_id,
            'company_id' => $company_id
        );
        parent::update('training_people', $data, 'id = :id and company_id = :company_id and removed_at IS NULL', $where);
    }

    /** Adds a person, or brings back a removed one with the same email. Returns array(error, person id). */
    public function add_or_return(int $company_id, int $client_id, string $person_name, string $email, string $person_source, int $by): array
    {
        $existing = $this->person_by_email($company_id, $client_id, $email);

        if ($existing !== null && $existing['removed_at'] === null) {
            return array($email.' is already on the list.', (int) $existing['id']);
        }

        if ($existing !== null) {
            $this->update_person($company_id, (int) $existing['id'], $person_name, $email, $person_source, null, null);

            return array('', (int) $existing['id']);
        }

        return array('', $this->add_person($company_id, $client_id, $person_name, $email, $person_source, null, null, $by));
    }

    /** People of a disconnected directory stay, managed by hand from now on. */
    public function release_directory_people(int $company_id, int $connection_id): void
    {
        $data = array(
            'directory_connection_id' => null,
            'person_source' => 'Manual',
            'date_updated' => TrainingModel::now()
        );
        $where = array(
            'company_id' => $company_id,
            'connection_id' => $connection_id
        );
        parent::update('training_people', $data, 'company_id = :company_id and directory_connection_id = :connection_id', $where);
    }
}
