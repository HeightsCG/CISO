<?php
/**
 * The learner page's two actions for ApiController. Both are public: the
 * emailed token is the only key. With preview_module_id instead of a token,
 * a signed-in staff member previews a module and nothing is saved.
 */
trait TrainingApiTake
{
    /** Returns array(module, send) for the posted token or preview, or refuses. */
    private function take_target(): array
    {
        $preview_id = $this->t_int('preview_module_id');

        if ($preview_id > 0) {
            $module = TrainingTake::preview_module($preview_id);

            if ($module === null) {
                $this->t_fail('This preview is not available.');
                return array(null, null);
            }

            return array($module, null);
        }

        $send = TrainingTake::open_send($this->t_input('token'));
        $module = $send === null ? null : (new TrainingLibraryModel())->get_module((int) $send['module_id'], (int) $send['company_id']);

        if ($send === null || $module === null) {
            $this->t_fail('This training link has expired.');
            return array(null, null);
        }

        return array($module, $send);
    }

    /** The video played to the end: unlocks the questions. */
    public function training_take_video_doneAction()
    {
        list($module, $send) = $this->take_target();

        if ($module === null) {
            exit;
        }

        if ($send !== null) {
            (new TrainingSendsModel())->mark_video_done((int) $send['company_id'], (int) $send['id']);
            $send['video_done_at'] = TrainingModel::now();
            TrainingTake::finish_if_answered($module, $send);
        }

        $this->t_ok('');
        exit;
    }

    /** One answer: question_number and choice_index (the choice's original index). */
    public function training_take_answerAction()
    {
        list($module, $send) = $this->take_target();

        if ($module === null) {
            exit;
        }

        list($error, $result) = TrainingTake::answer($module, $send, $this->t_int('question_number'), $this->t_int('choice_index'));

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $this->t_ok('', $result);
        exit;
    }
}
