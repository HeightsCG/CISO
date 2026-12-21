<?php
class ClientsModel extends Model {

    public function __construct(){
        parent::__construct();
    }

    /** Every live client of every company, for the global user list. */
    public function all_clients()
    {
        $sql = "SELECT
                    c.id,
                    c.parent_company_id AS company_id,
                    c.company_name
                FROM
                    companies c
                WHERE
                    c.parent_company_id > 0
                    and
                    c.deleted = 0
                ORDER BY
                    c.company_name";
        return parent::select($sql);
    }

    public function load_clients($company_id)
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT
                    c.id,
                    c.company_name,
                    c.contact_name,
                    c.contact_title,
                    c.contact_email,
                    c.contact_phone,
                    c.country,
                    c.billing_name,
                    c.billing_title,
                    c.billing_email,
                    c.billing_phone,
                    c.address_1,
                    c.address_2,
                    c.city,
                    c.state,
                    c.postal_code,
                    c.date_created,
                    c.date_updated,
                    DATE_FORMAT(c.date_created, df.sql_format) AS date_created_display,
                    DATE_FORMAT(c.date_updated, df.sql_format) AS date_updated_display,
                    (SELECT COUNT(*)
                        FROM assessments a
                        WHERE a.client_id = c.id
                        and a.company_id = c.parent_company_id
                        and a.assessment_status <> 'Complete'
                        and (a.end_date is null or a.end_date >= CURDATE())
                        and a.deleted = 0) AS open_assessment_count,
                    (SELECT COUNT(*)
                        FROM assessments a
                        WHERE a.client_id = c.id
                        and a.company_id = c.parent_company_id
                        and a.deleted = 0) AS assessment_count
                FROM
                    companies c
                    JOIN companies co ON co.id = c.parent_company_id
                    JOIN date_formats df ON df.id = co.date_format_id
                WHERE
                    c.parent_company_id = :company_id
                    and
                    c.deleted = 0
                ORDER BY
                    c.date_created DESC,
                    c.id DESC";
        return parent::select($sql, $where);
    }

    /** How many clients this company already has, for the plan gate. */
    public function count_clients($company_id)
    {
        $where = array(
            'company_id' => $company_id
        );
        $sql = "SELECT COUNT(*) AS total FROM companies WHERE parent_company_id = :company_id and deleted = 0";
        $rows = parent::select($sql, $where);

        return (int) ($rows[0]['total'] ?? 0);
    }

    public function get_client($client_id, $company_id)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $sql = "SELECT
                    c.*,
                    c.parent_company_id AS company_id,
                    DATE_FORMAT(c.date_created, df.sql_format) AS date_created_display,
                    DATE_FORMAT(c.date_updated, df.sql_format) AS date_updated_display
                FROM
                    companies c
                    JOIN companies co ON co.id = c.parent_company_id
                    JOIN date_formats df ON df.id = co.date_format_id
                WHERE
                    c.id = :id
                    and
                    c.parent_company_id = :company_id
                    and
                    c.deleted = 0";
        return parent::select($sql, $where);
    }

    /** The hourly rate used for this client's time instead of each user's own; null clears it. */
    public function set_bill_rate($client_id, $company_id, $client_bill_rate_cents)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'client_bill_rate_cents' => $client_bill_rate_cents,
            'updated_by' => Session::get('user_id'),
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id and deleted = 0', $where);
    }

    public function add_client(
        $company_id,
        $company_name,
        $contact_name,
        $contact_title,
        $contact_email,
        $contact_phone,
        $address_1,
        $address_2,
        $city,
        $state,
        $postal_code,
        $country,
        $billing_name,
        $billing_title,
        $billing_email,
        $billing_phone,
        $created_by
    )
    {
        $data = array(
            'parent_company_id' => $company_id,
            'company_name' => $company_name,
            'contact_name' => $contact_name,
            'contact_title' => $contact_title,
            'contact_email' => $contact_email,
            'contact_phone' => $contact_phone,
            'address_1' => $address_1,
            'address_2' => $address_2,
            'city' => $city,
            'state' => $state,
            'postal_code' => $postal_code,
            'country' => $country,
            'billing_name' => $billing_name,
            'billing_title' => $billing_title,
            'billing_email' => $billing_email,
            'billing_phone' => $billing_phone,
            'stripe_requirements' => '',
            'logo_path' => '',
            'email_domain' => '',
            'created_by' => $created_by,
            'updated_by' => $created_by,
            'date_created' => date('Y-m-d H:i:s'),
            'date_updated' => date('Y-m-d H:i:s'),
            'deleted' => 0
        );
        return parent::insert('companies', $data);
    }

    public function update_client(
        $client_id,
        $company_id,
        $company_name,
        $contact_name,
        $contact_title,
        $contact_email,
        $contact_phone,
        $address_1,
        $address_2,
        $city,
        $state,
        $postal_code,
        $country,
        $billing_name,
        $billing_title,
        $billing_email,
        $billing_phone,
        $updated_by
    )
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'company_name' => $company_name,
            'contact_name' => $contact_name,
            'contact_title' => $contact_title,
            'contact_email' => $contact_email,
            'contact_phone' => $contact_phone,
            'address_1' => $address_1,
            'address_2' => $address_2,
            'city' => $city,
            'state' => $state,
            'postal_code' => $postal_code,
            'country' => $country,
            'billing_name' => $billing_name,
            'billing_title' => $billing_title,
            'billing_email' => $billing_email,
            'billing_phone' => $billing_phone,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id', $where);
    }

    public function update_company_name($client_id, $company_id, $company_name, $updated_by)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'company_name' => $company_name,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );

        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id', $where);
    }

    public function update_address($client_id, $company_id, $address_1, $address_2, $city, $state, $postal_code, $country, $updated_by)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'address_1' => $address_1,
            'address_2' => $address_2,
            'city' => $city,
            'state' => $state,
            'postal_code' => $postal_code,
            'country' => $country,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );

        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id', $where);
    }

    public function update_primary_contact($client_id, $company_id, $contact_name, $contact_title, $contact_email, $contact_phone, $updated_by)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'contact_name' => $contact_name,
            'contact_title' => $contact_title,
            'contact_email' => $contact_email,
            'contact_phone' => $contact_phone,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );

        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id', $where);
    }

    public function update_billing_contact($client_id, $company_id, $billing_name, $billing_title, $billing_email, $billing_phone, $updated_by)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'billing_name' => $billing_name,
            'billing_title' => $billing_title,
            'billing_email' => $billing_email,
            'billing_phone' => $billing_phone,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );

        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id', $where);
    }

    /**
     * Claim the Stripe customer for this client, inside its company's connected
     * account. Conditional on the column still being empty so two staff sending at
     * the same moment cannot mint two customers for one client.
     */
    public function set_stripe_customer($client_id, $company_id, $stripe_customer_id, $stripe_livemode)
    {
        $where = array(
            'id'         => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'stripe_customer_id' => $stripe_customer_id,
            'stripe_livemode'    => $stripe_livemode,
            'date_updated'       => date('Y-m-d H:i:s')
        );
        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id and stripe_customer_id is null', $where);
    }

    /**
     * Remember where invoices for this client go. Written when someone changes
     * the recipient while sending, so the next invoice defaults to the address
     * that actually worked rather than the one that did not.
     */
    public function set_billing_contact($client_id, $company_id, $billing_name, $billing_email, $updated_by)
    {
        $where = array(
            'id'         => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'billing_name'  => $billing_name,
            'billing_email' => $billing_email,
            'updated_by'    => $updated_by,
            'date_updated'  => date('Y-m-d H:i:s')
        );

        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id', $where);
    }

    public function delete_client($client_id, $company_id, $updated_by)
    {
        $where = array(
            'id' => $client_id,
            'company_id' => $company_id
        );
        $data = array(
            'deleted' => 1,
            'updated_by' => $updated_by,
            'date_updated' => date('Y-m-d H:i:s')
        );
        return parent::update('companies', $data, 'id = :id and parent_company_id = :company_id', $where);
    }

}
