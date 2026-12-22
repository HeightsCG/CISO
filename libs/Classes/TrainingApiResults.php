<?php
/**
 * Results API actions: client results (training_results_load), one learner's
 * records (training_results_learner), record corrections
 * (training_results_correct, admin only) and the manager team view
 * (learn_team_load, the manager's direct reports only).
 */
trait TrainingApiResults
{
    private $results_model_instance = null;

    private function results_model(): TrainingResultsModel
    {
        if ($this->results_model_instance === null) {
            $this->results_model_instance = new TrainingResultsModel();
        }

        return $this->results_model_instance;
    }

    public function training_results_loadAction()
    {
        if (!TrainingAccess::api_allows('results.view')) {
            return;
        }

        $firm = TrainingAccess::firm_id();
        $client_id = $this->t_int('client_id');
        $program_id = $this->t_int('program_id');
        $from = TrainingExport::valid_date($this->t_input('from'));
        $to = TrainingExport::valid_date($this->t_input('to'));

        if ($this->t_client_or_fail($client_id) === null) {
            return;
        }

        if ($from === null || $to === null || $from > $to) {
            $this->t_fail('Choose a valid date range.');
            return;
        }

        $programs = $this->results_model()->client_programs($firm, $client_id);

        if ($program_id > 0 && !in_array($program_id, array_map('intval', array_column($programs, 'id')), true)) {
            $this->t_fail('Program not found.');
            return;
        }

        $choices = array();

        foreach ($programs as $program) {
            $choices[] = array(
                'id' => (int) $program['id'],
                'title' => $program['title']
            );
        }

        $this->t_ok('', array_merge(array(
            'program_choices' => $choices
        ), $this->results_model()->client_results($firm, $client_id, $program_id, $from, $to)));
    }

    public function training_results_learnerAction()
    {
        if (!TrainingAccess::api_allows('results.view')) {
            return;
        }

        $firm = TrainingAccess::firm_id();
        $learner = $this->results_model()->learner_in_firm($firm, $this->t_int('learner_id'));

        if ($learner === null) {
            $this->t_fail('Learner not found.');
            return;
        }

        $this->t_ok('', array(
            'learner' => array(
                'id' => (int) $learner['id'],
                'client_id' => (int) $learner['client_id'],
                'name' => trim($learner['first_name'].' '.$learner['last_name']),
                'email' => $learner['email']
            ),
            'records' => $this->results_model()->learner_records($firm, (int) $learner['id']),
            'can_correct' => TrainingAccess::can('records.correct')
        ));
    }

    public function training_results_correctAction()
    {
        if (!TrainingAccess::api_allows('records.correct')) {
            return;
        }

        $firm = TrainingAccess::firm_id();
        $type = $this->t_input('record_type');
        $record_id = $this->t_int('record_id');
        $action = $this->t_input('correction');
        $reason = $this->t_input('reason');

        if ($reason === '') {
            $this->t_fail('Enter the reason for this correction.');
            return;
        }

        if (mb_strlen($reason) > 1000) {
            $this->t_fail('Keep the reason under 1,000 characters.');
            return;
        }

        if ($type === 'completion' && in_array($action, array('Void', 'Reinstate'), true)) {
            $result = $this->results_model()->correct_completion($firm, $record_id, $action, $reason, TrainingAccess::user_id());
        } elseif ($type === 'signoff' && in_array($action, array('Void', 'Reinstate'), true)) {
            $result = $this->results_model()->correct_signoff($firm, $record_id, $action, $reason, TrainingAccess::user_id());
        } elseif ($type === 'quiz' && $action === 'Score') {
            $score = $this->t_input('score');
            if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $score)) {
                $this->t_fail('Enter a score from 0 to 100.');
                return;
            }
            $result = $this->results_model()->correct_quiz_attempt($firm, $record_id, (float) $score, $reason, TrainingAccess::user_id());
        } else {
            $this->t_fail('Choose a correction.');
            return;
        }

        if ($result[0] !== '') {
            $this->t_fail($result[0]);
            return;
        }

        $this->t_ok('Correction recorded.', array(
            'correction_id' => $result[1]
        ));
    }

    /** Grants one more attempt at a quiz the learner has not passed (a Correction row with the reason). */
    public function training_results_allow_attemptAction()
    {
        if (!TrainingAccess::api_allows('records.correct')) {
            return;
        }

        $reason = $this->t_input('reason');

        if ($reason === '') {
            $this->t_fail('Enter the reason for allowing another attempt.');
            return;
        }

        if (mb_strlen($reason) > 1000) {
            $this->t_fail('Keep the reason under 1,000 characters.');
            return;
        }

        $result = $this->results_model()->allow_quiz_attempt(TrainingAccess::firm_id(), $this->t_int('assignment_id'), $this->t_int('item_index'), $reason, TrainingAccess::user_id());

        if ($result[0] !== '') {
            $this->t_fail($result[0]);
            return;
        }

        $this->t_ok('Another attempt allowed.', array(
            'correction_id' => $result[1]
        ));
    }

    public function learn_team_loadAction()
    {
        $firm = TrainingAccess::firm_id();
        $user_id = TrainingAccess::user_id();

        if (count($this->results_model()->manager_records($firm, $user_id)) === 0) {
            $this->t_fail('You do not have access to this.');
            return;
        }

        $this->t_ok('', array(
            'team' => $this->results_model()->team($firm, $user_id)
        ));
    }
}
