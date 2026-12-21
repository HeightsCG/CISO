<?php
/**
 * Results pages for TrainingController: client results for staff
 * (resultsAction), the record export (exportAction, a file response), the
 * certificate list and PDF (certificateAction) and the manager team view
 * (teamAction). certificateAction and teamAction are learner pages, open to
 * any signed-in account, so they check ownership themselves.
 */
trait TrainingPagesResults
{
    private $results_page_model = null;

    private function results_pages_model(): TrainingResultsModel
    {
        if ($this->results_page_model === null) {
            $this->results_page_model = new TrainingResultsModel();
        }

        return $this->results_page_model;
    }

    public function resultsAction()
    {
        if (!$this->page_allows('results.view')) {
            return;
        }

        $learners = new TrainingLearnersModel();
        $clients = $learners->client_choices(TrainingAccess::firm_id());
        $wanted = (int) Main::get_param('client');
        $selected = 0;

        foreach ($clients as $client) {
            if ($client['id'] === $wanted) {
                $selected = $wanted;
            }
        }

        $this->view->clients = $clients;
        $this->view->client_id = $selected;
        $this->view->date_from = date('Y-m-d', strtotime('-12 months'));
        $this->view->date_to = date('Y-m-d');
        $this->view->can_correct = TrainingAccess::can('records.correct');
        $this->view->render();
    }

    /**
     * GET /training/export/client/<id>/from/<Y-m-d>/to/<Y-m-d>/format/<csv|xlsx>
     * or with learner/<id> in place of client/<id>. Client 0 is the own team.
     */
    public function exportAction()
    {
        if (!$this->page_allows('results.view')) {
            return;
        }

        $firm = TrainingAccess::firm_id();
        $model = $this->results_pages_model();
        $from = TrainingExport::valid_date(Main::get_param('from'));
        $to = TrainingExport::valid_date(Main::get_param('to'));
        $format = (string) Main::get_param('format');
        $learner_id = (int) Main::get_param('learner');
        $client_param = Main::get_param('client');

        if ($from === null || $to === null || $from > $to || !in_array($format, array('csv', 'xlsx'), true)) {
            Errors::page_not_found();
            return;
        }

        if ($learner_id > 0) {
            $learner = $model->learner_in_firm($firm, $learner_id);
            if ($learner === null) {
                Errors::page_not_found();
                return;
            }
            $client_id = (int) $learner['client_id'];
            $label = $learner['first_name'].' '.$learner['last_name'];
        } else {
            if ($client_param === 0 || !ctype_digit((string) $client_param)) {
                Errors::page_not_found();
                return;
            }
            $client_id = (int) $client_param;
            $client = $this->training_model->get_client($client_id, $firm);
            if ($client === null) {
                Errors::page_not_found();
                return;
            }
            $label = $client_id === 0 ? 'own-team' : (string) $client['company_name'];
        }

        $sections = $model->export_sections($firm, $client_id, $learner_id, $from, $to);
        $name = 'training-records-'.TrainingExport::slug($label).'-'.$from.'-to-'.$to;

        if ($format === 'csv') {
            $bytes = TrainingExport::csv_zip($sections);
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="'.$name.'.zip"');
        } else {
            $firm_row = $this->training_model->get_firm($firm);
            $bytes = TrainingExport::xlsx($sections, ReportRenderer::brand($firm_row ?? array()));
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$name.'.xlsx"');
        }

        header('Content-Length: '.strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');

        echo $bytes;
    }

    /**
     * Without an id: the signed-in account's own certificates. With an id:
     * the certificate PDF, inline, for the learner it belongs to or for staff
     * of the firm that issued it. Anyone else gets not found.
     */
    public function certificateAction()
    {
        $firm = TrainingAccess::firm_id();
        $model = $this->results_pages_model();
        $certificate_id = (int) Main::get_param('id');

        if ($certificate_id <= 0) {
            $this->view->certificates = $model->certificates_for_user($firm, TrainingAccess::user_id());
            $this->view->render();
            return;
        }

        $certificate = $model->get_certificate($firm, $certificate_id);
        $allowed = $certificate !== null && (
            TrainingAccess::is_staff()
            || ((int) $certificate['learner_user_id'] > 0 && (int) $certificate['learner_user_id'] === TrainingAccess::user_id())
        );

        if (!$allowed) {
            Errors::page_not_found();
            return;
        }

        $firm_row = $this->training_model->get_firm($firm) ?? array();
        $client = $this->training_model->get_client((int) $certificate['client_id'], $firm);
        $pdf = TrainingCertificatePdf::render($certificate, $firm_row, (string) ($client['company_name'] ?? ''));
        $filename = preg_replace('/[^A-Za-z0-9\-]/', '', (string) $certificate['certificate_number']);

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="'.($filename === '' ? 'certificate' : $filename).'.pdf"');
        header('Content-Length: '.strlen($pdf));
        header('X-Content-Type-Options: nosniff');

        echo $pdf;
    }

    /** A manager's direct reports, read only. Loaded by learn_team_load. */
    public function teamAction()
    {
        if (count($this->results_pages_model()->manager_records(TrainingAccess::firm_id(), TrainingAccess::user_id())) === 0) {
            Errors::access_denied();
            return;
        }

        $this->view->render();
    }
}
