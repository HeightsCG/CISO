<?php
/**
 * Directory sync page for TrainingController (directoryAction). Staff may
 * view it; changes need directory.manage (firm admin), checked again by every
 * API action.
 *
 * It is also the Microsoft admin consent redirect address. Microsoft returns
 * the result only as query string values (admin_consent, tenant, state, or
 * error) on a GET redirect that we cannot change to a POST or a path segment,
 * so this one callback reads $_SERVER['QUERY_STRING'] with parse_str. It
 * never uses $_GET, reads nothing else from the query string, and only a
 * signed-in firm admin's session can record the result: the state must match
 * the state token of one of this firm's Microsoft connections, and the
 * recorded tenant is what Check and Sync require before reading a directory.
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
        $this->view->consent_notice = $this->directory_consent_callback();
        $this->view->render();
    }

    /** Handles the Microsoft admin consent redirect. Returns array(kind, message); kind '' when there is none. */
    private function directory_consent_callback(): array
    {
        $query = array();
        parse_str((string) ($_SERVER['QUERY_STRING'] ?? ''), $query);
        $state = is_string($query['state'] ?? null) ? $query['state'] : '';

        if ($state === '') {
            return array('', '');
        }

        if (!TrainingAccess::can('directory.manage')) {
            return array('error', 'Only a firm admin can record a directory approval.');
        }

        if (is_string($query['error'] ?? null) && $query['error'] !== '') {
            return array('error', 'The client administrator did not approve the connection.');
        }

        if (!is_string($query['admin_consent'] ?? null) || strtolower($query['admin_consent']) !== 'true') {
            return array('error', 'The client administrator did not approve the connection.');
        }

        $tenant = is_string($query['tenant'] ?? null) ? $query['tenant'] : '';
        $model = new TrainingDirectoryModel();
        list($error) = $model->record_consent(TrainingAccess::firm_id(), $state, $tenant, TrainingAccess::user_id());

        if ($error !== '') {
            return array('error', $error);
        }

        return array('success', 'Approval recorded. Check the connection to finish.');
    }
}
