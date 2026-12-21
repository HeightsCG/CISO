<?php
/**
 * Directory sync page for TrainingController (directoryAction). Staff may
 * view it; changes need directory.manage (firm admin), checked again by every
 * API action. It is also the admin consent redirect address for Microsoft:
 * the page never reads the query string Microsoft adds; the firm confirms
 * approval with Check Connection instead.
 */
trait TrainingPagesDirectory
{
    public function directoryAction()
    {
        if (!$this->page_allows('learners.manage')) {
            return;
        }

        $learners = new TrainingLearnersModel();
        $this->view->clients = $learners->client_choices(TrainingAccess::firm_id());
        $this->view->can_manage = TrainingAccess::can('directory.manage');
        $this->view->crypto_ready = TrainingCrypto::configured();
        $this->view->ms_ready = TrainingDirectorySync::ms_configured();
        $this->view->google_ready = TrainingDirectorySync::google_configured();
        $this->view->render();
    }
}
