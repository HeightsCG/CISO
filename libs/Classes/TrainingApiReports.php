<?php
/**
 * The Training reports, for ApiController. Firm staff only. Every action is
 * scoped to the caller's firm; the client filter only narrows within it. The
 * filters arrive as one JSON object and are normalized by TrainingReports.
 */
trait TrainingApiReports
{
    private function reports(): TrainingReports
    {
        return new TrainingReports();
    }

    private function report_filters(): array
    {
        $raw = $this->t_json('filters');

        return TrainingReports::normalize(is_array($raw) ? $raw : array());
    }

    /** The filter menus: clients, programs, modules, campaigns, people. */
    public function training_report_optionsAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if (!$this->t_ready()) {
            $this->t_ok('', array('options' => array('clients' => array(), 'programs' => array(), 'modules' => array(), 'campaigns' => array(), 'people' => array())));
            exit;
        }

        $this->t_ok('', array('options' => $this->reports()->options(TrainingAccess::firm_id())));
        exit;
    }

    /** All-clients view: firm totals plus one comparison row per client. */
    public function training_report_summaryAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if (!$this->t_ready()) {
            $this->t_ok('', array('firm' => null, 'clients' => array()));
            exit;
        }

        $summary = $this->reports()->summary(TrainingAccess::firm_id(), $this->report_filters(), date('Y-m-d H:i:s'));
        $this->t_ok('', $summary);
        exit;
    }

    /** Individual client view: stats, monthly trend, employee roster. */
    public function training_report_clientAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $filters = $this->report_filters();
        $client = $this->training_client_or_fail((int) $filters['client_id']);

        if ($client === null) {
            exit;
        }

        $view = $this->reports()->client_view(TrainingAccess::firm_id(), $filters, date('Y-m-d H:i:s'));
        $view['client'] = array('id' => (int) $client['id'], 'name' => (string) $client['company_name']);
        $this->t_ok('', $view);
        exit;
    }

    /** One person's training records, limited to those the filters match. */
    public function training_report_personAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $firm = TrainingAccess::firm_id();
        $person = $this->clients_model()->get_person($this->t_int('person_id'), $firm, (int) $client['id']);

        if ($person === null) {
            $this->t_fail('Person not found.');
            exit;
        }

        $ids = $this->reports()->person_send_ids($firm, (int) $person['id'], $this->report_filters());
        $this->t_ok('', array('months' => $this->person_months($firm, (int) $person['id'], $ids)));
        exit;
    }

    /** The filters and file name for an export; answers with an error and ends when the client is not the firm's. */
    private function report_export_scope(): array
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $filters = $this->report_filters();
        $name = 'all-clients';

        if ($filters['client_id'] > 0) {
            $client = $this->training_client_or_fail($filters['client_id']);

            if ($client === null) {
                exit;
            }

            $name = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string) $client['company_name']), '-'));
        }

        return array($filters, 'training-report-'.$name);
    }

    /** CSV export of the active view, respecting the filters. */
    public function training_report_export_csvAction()
    {
        list($filters, $name) = $this->report_export_scope();
        $rows = $this->reports()->csv_rows(TrainingAccess::firm_id(), $filters, date('Y-m-d H:i:s'));

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$name.'.csv"');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        foreach ($rows as $row) {
            fputcsv($out, array_map(array(self::class, 'csv_cell'), $row), ',', '"', '');
        }

        fclose($out);
        exit;
    }

    /** Stops a name that starts like a formula from running in a spreadsheet. */
    private static function csv_cell($value): string
    {
        $value = (string) $value;

        return $value !== '' && strpos("=+-@\t\r", $value[0]) !== false ? "'".$value : $value;
    }

    /** PDF export of the active view, respecting the filters; opens inline in a new tab. */
    public function training_report_export_pdfAction()
    {
        list($filters, $name) = $this->report_export_scope();
        $firm = TrainingAccess::firm_id();
        $now = date('Y-m-d H:i:s');
        $rows = (new CompaniesModel())->get_company($firm);
        $company = is_array($rows) && isset($rows[0]) ? $rows[0] : array();
        $reports = $this->reports();
        $scope = $reports->scope($firm, $filters);
        $pdf = $filters['client_id'] > 0
            ? TrainingReportPdf::client($reports->client_view($firm, $filters, $now), $scope, $company, $now)
            : TrainingReportPdf::summary($reports->summary($firm, $filters, $now), $scope, $company, $now);

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="'.$name.'.pdf"');
        header('Content-Length: '.strlen($pdf));
        header('X-Content-Type-Options: nosniff');

        echo $pdf;
        exit;
    }
}
