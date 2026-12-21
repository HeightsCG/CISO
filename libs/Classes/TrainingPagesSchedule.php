<?php
/**
 * Schedule pages for TrainingController: the email log (emailsAction,
 * /training/emails), where staff filter by client and month and open any
 * message to see exactly what was, or would have been, sent.
 */
trait TrainingPagesSchedule
{
    public function emailsAction()
    {
        if (!$this->page_allows('program.view')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $months = array();

        foreach ((new TrainingScheduleModel())->email_months($company_id) as $month) {
            $moment = DateTime::createFromFormat('!Y-m', (string) $month);
            $months[] = array(
                'value' => (string) $month,
                'label' => $moment === false ? (string) $month : $moment->format('F Y')
            );
        }

        $this->view->page_title = 'Email Log';
        $this->view->clients = (new TrainingLearnersModel())->client_choices($company_id);
        $this->view->months = $months;
        $this->view->email_live = TrainingMailer::live_enabled();
        $this->view->render();
    }
}
