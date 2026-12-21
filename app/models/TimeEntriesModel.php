<?php
class TimeEntriesModel extends Model {

    public function __construct(){
        parent::__construct();
    }

    /** One user's live time for the seven days from $week_start, with the names the grid shows. */
    public function get_week($company_id, $user_id, $week_start)
    {
        $where = array(
            'company_id' => $company_id,
            'user_id' => $user_id,
            'week_start' => $week_start,
            'week_end' => date('Y-m-d', strtotime($week_start.' +6 days'))
        );
        $sql = "SELECT
                    t.id,
                    t.client_id,
                    t.assessment_id,
                    t.entry_date,
                    t.minutes,
                    t.entry_notes,
                    t.invoice_id,
                    i.invoice_number,
                    c.company_name AS client_name,
                    a.assessment_name
                FROM
                    time_entries t
                    JOIN companies c ON c.id = t.client_id and c.parent_company_id = t.company_id and c.deleted = 0
                    LEFT JOIN assessments a ON a.id = t.assessment_id and a.deleted = 0
                    LEFT JOIN invoices i ON i.id = t.invoice_id
                WHERE
                    t.company_id = :company_id
                    and
                    t.user_id = :user_id
                    and
                    t.entry_date BETWEEN :week_start AND :week_end
                    and
                    t.deleted = 0
                ORDER BY
                    c.company_name,
                    a.assessment_name,
                    t.entry_date";
        return parent::select($sql, $where);
    }

    /** The live row for one cell of one user's grid, or no rows. */
    public function get_cell($company_id, $user_id, $client_id, $assessment_id, $entry_date)
    {
        $where = array(
            'company_id' => $company_id,
            'user_id' => $user_id,
            'client_id' => $client_id,
            'assessment_id' => $assessment_id,
            'entry_date' => $entry_date
        );
        $sql = "SELECT
                    t.id,
                    t.invoice_id
                FROM
                    time_entries t
                WHERE
                    t.company_id = :company_id
                    and
                    t.user_id = :user_id
                    and
                    t.client_id = :client_id
                    and
                    t.assessment_id = :assessment_id
                    and
                    t.entry_date = :entry_date
                    and
                    t.deleted = 0
                ORDER BY
                    t.id DESC
                LIMIT 1";
        return parent::select($sql, $where);
    }

    /** Minutes the user has on a day across every other cell, so one day cannot pass 24 hours. */
    public function day_minutes_excluding($company_id, $user_id, $entry_date, $exclude_id)
    {
        $where = array(
            'company_id' => $company_id,
            'user_id' => $user_id,
            'entry_date' => $entry_date,
            'exclude_id' => $exclude_id
        );
        $sql = "SELECT
                    IFNULL(SUM(t.minutes), 0) AS total
                FROM
                    time_entries t
                WHERE
                    t.company_id = :company_id
                    and
                    t.user_id = :user_id
                    and
                    t.entry_date = :entry_date
                    and
                    t.id <> :exclude_id
                    and
                    t.deleted = 0";
        $rows = parent::select($sql, $where);
        return (int) ($rows[0]['total'] ?? 0);
    }

    public function add_entry($company_id, $user_id, $client_id, $assessment_id, $entry_date, $minutes, $entry_notes, $bill_rate_cents)
    {
        $now = date('Y-m-d H:i:s');
        $data = array(
            'company_id' => $company_id,
            'user_id' => $user_id,
            'client_id' => $client_id,
            'assessment_id' => $assessment_id,
            'entry_date' => $entry_date,
            'minutes' => $minutes,
            'entry_notes' => $entry_notes,
            'bill_rate_cents' => $bill_rate_cents,
            'created_by' => $user_id,
            'updated_by' => $user_id,
            'date_created' => $now,
            'date_updated' => $now
        );
        return parent::insert('time_entries', $data);
    }

    /** Changes an unbilled entry only; a billed one is left as the invoice shows it. */
    public function update_entry($entry_id, $company_id, $minutes, $entry_notes, $bill_rate_cents, $updated_by)
    {
        $where = array(
            'entry_id' => $entry_id,
            'company_id' => $company_id
        );
        $data = array(
            'minutes' => $minutes,
            'entry_notes' => $entry_notes,
            'bill_rate_cents' => $bill_rate_cents,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('time_entries', $data, 'id = :entry_id and company_id = :company_id and invoice_id IS NULL and deleted = 0', $where);
    }

    public function delete_entry($entry_id, $company_id, $updated_by)
    {
        $where = array(
            'entry_id' => $entry_id,
            'company_id' => $company_id
        );
        $data = array(
            'deleted' => 1,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('time_entries', $data, 'id = :entry_id and company_id = :company_id and invoice_id IS NULL and deleted = 0', $where);
    }

    public function delete_row_week($company_id, $user_id, $client_id, $assessment_id, $week_start, $updated_by)
    {
        $where = array(
            'company_id' => $company_id,
            'user_id' => $user_id,
            'client_id' => $client_id,
            'assessment_id' => $assessment_id,
            'week_start' => $week_start,
            'week_end' => date('Y-m-d', strtotime($week_start.' +6 days'))
        );
        $data = array(
            'deleted' => 1,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update(
            'time_entries',
            $data,
            'company_id = :company_id and user_id = :user_id and client_id = :client_id and assessment_id = :assessment_id and entry_date BETWEEN :week_start AND :week_end and invoice_id IS NULL and deleted = 0',
            $where
        );
    }

    public function count_billed_in_row_week($company_id, $user_id, $client_id, $assessment_id, $week_start)
    {
        $where = array(
            'company_id' => $company_id,
            'user_id' => $user_id,
            'client_id' => $client_id,
            'assessment_id' => $assessment_id,
            'week_start' => $week_start,
            'week_end' => date('Y-m-d', strtotime($week_start.' +6 days'))
        );
        $sql = "SELECT COUNT(*) AS total
                FROM
                    time_entries
                WHERE
                    company_id = :company_id
                    and
                    user_id = :user_id
                    and
                    client_id = :client_id
                    and
                    assessment_id = :assessment_id
                    and
                    entry_date BETWEEN :week_start AND :week_end
                    and
                    invoice_id IS NOT NULL
                    and
                    deleted = 0";
        $rows = parent::select($sql, $where);

        return (int) ($rows[0]['total'] ?? 0);
    }

    /** Every unbilled entry for a client, with who did it, on what, and the rates that apply today. */
    public function unbilled_for_client($company_id, $client_id)
    {
        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $sql = "SELECT
                    t.id,
                    t.user_id,
                    t.assessment_id,
                    t.entry_date,
                    t.minutes,
                    t.bill_rate_cents,
                    t.entry_notes,
                    TRIM(CONCAT(IFNULL(u.first_name, ''), ' ', IFNULL(u.last_name, ''))) AS user_name,
                    u.bill_rate_cents AS user_rate_cents,
                    c.client_bill_rate_cents AS client_rate_cents,
                    a.assessment_name
                FROM
                    time_entries t
                    LEFT JOIN user_accounts u ON u.user_id = t.user_id
                    LEFT JOIN companies c ON c.id = t.client_id
                    LEFT JOIN assessments a ON a.id = t.assessment_id and a.deleted = 0
                WHERE
                    t.company_id = :company_id
                    and
                    t.client_id = :client_id
                    and
                    t.invoice_id IS NULL
                    and
                    t.deleted = 0
                ORDER BY
                    t.entry_date,
                    user_name,
                    a.assessment_name";
        return parent::select($sql, $where);
    }

    /** Ties unbilled entries of one client to an invoice. Entries already billed or of another client are skipped. */
    public function mark_billed(array $entry_ids, $invoice_id, $company_id, $client_id, $updated_by)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $entry_ids), function ($id) {
            return $id > 0;
        })));

        if (count($ids) === 0) {
            return 0;
        }

        $where = array(
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $placeholders = array();

        foreach ($ids as $index => $id) {
            $placeholders[] = ':entry_'.$index;
            $where['entry_'.$index] = $id;
        }

        $data = array(
            'invoice_id' => $invoice_id,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('time_entries', $data, 'id IN ('.implode(', ', $placeholders).') and company_id = :company_id and client_id = :client_id and invoice_id IS NULL and deleted = 0', $where);
    }

    /**
     * On a re-saved draft, frees the time on it that the save no longer lists:
     * anything left over from another client, and, when the save names its
     * time entries, anything not among them. An empty list keeps this client's
     * time where it is, because the editor only sends ids when it was filled
     * from unbilled time.
     */
    public function release_unlisted($invoice_id, $company_id, $client_id, array $keep_entry_ids, $updated_by)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $keep_entry_ids), function ($id) {
            return $id > 0;
        })));

        $where = array(
            'released_invoice_id' => $invoice_id,
            'company_id' => $company_id,
            'client_id' => $client_id
        );
        $placeholders = array();

        foreach ($ids as $index => $id) {
            $placeholders[] = ':keep_'.$index;
            $where['keep_'.$index] = $id;
        }

        $unlisted = (count($placeholders) > 0 ? ' or id NOT IN ('.implode(', ', $placeholders).')' : '');

        $data = array(
            'invoice_id' => null,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('time_entries', $data, 'invoice_id = :released_invoice_id and company_id = :company_id and (client_id != :client_id'.$unlisted.')', $where);
    }

    /** Makes the time on an invoice unbilled again, when that invoice is deleted or voided. */
    public function release_invoice($invoice_id, $company_id, $updated_by)
    {
        $where = array(
            'released_invoice_id' => $invoice_id,
            'company_id' => $company_id
        );
        $data = array(
            'invoice_id' => null,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('time_entries', $data, 'invoice_id = :released_invoice_id and company_id = :company_id', $where);
    }

}
