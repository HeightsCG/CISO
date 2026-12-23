<?php
/**
 * Applies what the client popup says a client should be on: one training
 * program row or phishing campaign row at a time. Choosing nothing, another
 * program or another start month stops the current assignment: one that has
 * already sent something is Completed so its history stays, one that has not is
 * deleted. $month is the client's calendar month.
 */
class TrainingClientPlan
{
    private $clients;

    private $campaigns;

    public function __construct()
    {
        $this->clients = new TrainingClientsModel();
        $this->campaigns = new TrainingPhishCampaignsModel();
    }

    public function set_training(int $company_id, int $client_id, $assignment, int $program_id, string $start_month, bool $paused, string $month, int $by): void
    {
        $same = $assignment !== null && (int) $assignment['program_id'] === $program_id && (string) $assignment['start_month'] === $start_month;

        if ($assignment !== null && !$same) {
            if ($this->clients->has_sends($company_id, (int) $assignment['id'])) {
                $this->clients->complete($company_id, $assignment);
            } else {
                $this->clients->remove_assignment($company_id, (int) $assignment['id']);
            }
        }

        if ($program_id === 0) {
            return;
        }

        if (!$same) {
            $id = $this->clients->assign($company_id, $client_id, $program_id, $start_month, $by);
            $assignment = $this->clients->get_assignment($id, $company_id, $client_id);
        }

        $this->set_paused($this->clients, $company_id, $assignment, $paused, $month);
    }

    public function set_phishing(int $company_id, int $client_id, $assignment, int $campaign_id, string $start_month, int $send_day, bool $paused, string $month, int $by): void
    {
        $same = $assignment !== null && (int) $assignment['campaign_id'] === $campaign_id && (string) $assignment['start_month'] === $start_month;

        if ($assignment !== null && !$same) {
            if (count((new TrainingPhishModel())->assignment_tests($company_id, (int) $assignment['id'])) > 0) {
                $this->campaigns->complete($company_id, $assignment);
            } else {
                $this->campaigns->remove_assignment($company_id, (int) $assignment['id']);
            }
        }

        if ($campaign_id === 0) {
            return;
        }

        if (!$same) {
            $id = $this->campaigns->assign($company_id, $client_id, $campaign_id, $start_month, $send_day, $by);
            $assignment = $this->campaigns->get_assignment($id, $company_id, $client_id);
        } elseif ((int) $assignment['send_day'] !== $send_day) {
            $this->campaigns->set_send_day($company_id, (int) $assignment['id'], $send_day);
        }

        $this->set_paused($this->campaigns, $company_id, $assignment, $paused, $month);
    }

    /** Off keeps the place of a program that has sent something, so on carries on from there; one that has not is deleted. */
    public function turn_off_training(int $company_id, $assignment, string $month): void
    {
        if ($assignment === null) {
            return;
        }

        if ($this->clients->has_sends($company_id, (int) $assignment['id'])) {
            $this->set_paused($this->clients, $company_id, $assignment, true, $month);
        } else {
            $this->clients->remove_assignment($company_id, (int) $assignment['id']);
        }
    }

    public function turn_off_phishing(int $company_id, $assignment, string $month): void
    {
        if ($assignment === null) {
            return;
        }

        if (count((new TrainingPhishModel())->assignment_tests($company_id, (int) $assignment['id'])) > 0) {
            $this->set_paused($this->campaigns, $company_id, $assignment, true, $month);
        } else {
            $this->campaigns->remove_assignment($company_id, (int) $assignment['id']);
        }
    }

    private function set_paused($model, int $company_id, array $assignment, bool $paused, string $month): void
    {
        if ($paused && $assignment['assignment_status'] === 'Active') {
            $model->pause($company_id, $assignment, $month);
        }

        if (!$paused && $assignment['assignment_status'] === 'Paused') {
            $model->resume($company_id, $assignment, $month);
        }
    }
}
