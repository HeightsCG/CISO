<?php
/**
 * The learner page behind the emailed link, and its Preview. A send is open
 * from when it is created until its due date (the Due Window). The page shows
 * the module title and video; the questions unlock once the video has played
 * to the end, each answer is checked once (no retakes) and shows whether it
 * was right with the explanation, and the last answer finishes the month.
 * Preview runs the same page for staff on a library module and saves nothing.
 */
class TrainingTake
{
    /** An open send for $token, or null when unknown, removed or past due. */
    public static function open_send(string $token)
    {
        if (!TrainingModel::schema_ready()) {
            return null;
        }

        $send = (new TrainingSendsModel())->by_token($token);

        if ($send === null || strtotime((string) $send['due_at']) <= time()) {
            return null;
        }

        return $send;
    }

    /** A module of the signed-in staff member's firm, for Preview, or null. */
    public static function preview_module(int $module_id)
    {
        if (!TrainingModel::schema_ready() || !TrainingAccess::is_staff()) {
            return null;
        }

        return (new TrainingLibraryModel())->get_module($module_id, TrainingAccess::firm_id());
    }

    /** Choices in a random order, each with its original index. */
    private static function shuffled(array $choices): array
    {
        $out = array();

        foreach ($choices as $index => $text) {
            $out[] = array(
                'index' => $index,
                'text' => $text
            );
        }

        shuffle($out);

        return $out;
    }

    /** Whether every current question has a saved answer on the send. */
    private static function all_answered(array $questions, array $answers): bool
    {
        $answered = array();

        foreach ($answers as $answer) {
            $answered[(int) $answer['question_number']] = true;
        }

        foreach ($questions as $question) {
            if (!isset($answered[(int) $question['question_number']])) {
                return false;
            }
        }

        return true;
    }

    /** Marks a send finished when its video is done and every current question is already answered. */
    public static function finish_if_answered(array $module, array $send): bool
    {
        if ($send['finished_at'] !== null) {
            return true;
        }

        if ($send['video_done_at'] === null) {
            return false;
        }

        $company_id = (int) $module['company_id'];
        $questions = (new TrainingLibraryModel())->questions((int) $module['id'], $company_id);
        $sends = new TrainingSendsModel();

        if (!self::all_answered($questions, $sends->answers((int) $send['id'], $company_id))) {
            return false;
        }

        $sends->mark_finished($company_id, (int) $send['id']);

        return true;
    }

    /**
     * Everything the page shows. $send is null for Preview. Answered
     * questions carry the answer, whether it was right and the explanation.
     */
    public static function payload(array $module, $send): array
    {
        $company_id = (int) $module['company_id'];
        $answered = array();
        $send_answers = array();

        if ($send !== null) {
            $send_answers = (new TrainingSendsModel())->answers((int) $send['id'], $company_id);
            foreach ($send_answers as $answer) {
                $answered[(int) $answer['question_number']] = $answer;
            }
        }

        $raw_questions = (new TrainingLibraryModel())->questions((int) $module['id'], $company_id);
        $questions = array();

        foreach ($raw_questions as $question) {
            $done = $answered[$question['question_number']] ?? null;
            $questions[] = array(
                'question_number' => $question['question_number'],
                'question_text' => $question['question_text'],
                'choices' => self::shuffled($question['choices']),
                'answered' => $done !== null,
                'chosen_text' => $done === null ? '' : $done['chosen_text'],
                'is_correct' => $done !== null && (int) $done['is_correct'] === 1,
                'explanation' => $done === null ? '' : $question['explanation']
            );
        }

        $finished = $send !== null && $send['finished_at'] !== null;

        if ($send !== null && !$finished && $send['video_done_at'] !== null && self::all_answered($raw_questions, $send_answers)) {
            (new TrainingSendsModel())->mark_finished($company_id, (int) $send['id']);
            $finished = true;
        }

        $video_key = (string) ($module['video_key'] ?? '');
        $client_id = $send === null ? 0 : (int) $send['client_id'];
        $pass_score = (int) (new TrainingModel())->settings($company_id, $client_id)['pass_score'];
        $assessment = $finished && $send !== null ? (new TrainingSendsModel())->assessment($company_id, (int) $send['id']) : null;
        $missed = array();

        foreach ($questions as $question) {
            if ($question['answered'] && !$question['is_correct']) {
                $missed[] = array(
                    'question_text' => $question['question_text'],
                    'explanation' => $question['explanation']
                );
            }
        }

        return array(
            'title' => $send === null ? (string) $module['title'] : (string) $send['module_title'],
            'module_details' => (string) $module['module_details'],
            'video_url' => $video_key === '' ? '' : ($send === null
                ? '/training/video/module/'.(int) $module['id'].'/v/'.substr(hash('sha256', $video_key), 0, 12)
                : '/training/video/token/'.$send['send_token']),
            'video_done' => $send !== null && $send['video_done_at'] !== null,
            'finished' => $finished,
            'due' => $send === null ? '' : date('F j, Y', strtotime((string) $send['due_at'])),
            'preview' => $send === null,
            'pass_score' => $pass_score,
            'assessment' => $assessment,
            'missed' => $missed,
            'questions' => $questions
        );
    }

    /**
     * Checks one answer. Returns array(error, result) where result has
     * is_correct, explanation and finished. Saves it unless Preview.
     */
    public static function answer(array $module, $send, int $question_number, int $choice_index): array
    {
        $company_id = (int) $module['company_id'];
        $questions = (new TrainingLibraryModel())->questions((int) $module['id'], $company_id);
        $question = null;

        foreach ($questions as $row) {
            if ($row['question_number'] === $question_number) {
                $question = $row;
            }
        }

        if ($question === null || !isset($question['choices'][$choice_index])) {
            return array('Choose an answer.', null);
        }

        $is_correct = $choice_index === $question['correct_choice'];
        $result = array(
            'is_correct' => $is_correct,
            'explanation' => (string) $question['explanation'],
            'finished' => false
        );

        if ($send === null) {
            return array('', $result);
        }

        if ($send['finished_at'] !== null) {
            return array('You have already finished this training.', null);
        }

        if ($send['video_done_at'] === null) {
            return array('Watch the video to the end first.', null);
        }

        $sends = new TrainingSendsModel();

        if (!$sends->add_answer($company_id, (int) $send['id'], (int) $question['id'], $question_number, (string) $question['question_text'], $question['choices'][$choice_index], $is_correct)) {
            return array('This question has already been answered.', null);
        }

        $saved = $sends->answers((int) $send['id'], $company_id);

        if (self::all_answered($questions, $saved)) {
            $sends->mark_finished($company_id, (int) $send['id']);
            $result['finished'] = true;
            $result['assessment'] = $sends->assessment($company_id, (int) $send['id']);
            $result['missed'] = self::missed_list($questions, $sends->answers((int) $send['id'], $company_id));
        }

        return array('', $result);
    }

    /** The wrong answers with the question and its explanation, for the results screen. */
    private static function missed_list(array $questions, array $answers): array
    {
        $by_number = array();

        foreach ($questions as $question) {
            $by_number[(int) $question['question_number']] = $question;
        }

        $missed = array();

        foreach ($answers as $answer) {
            if ((int) $answer['is_correct'] === 1) {
                continue;
            }

            $question = $by_number[(int) $answer['question_number']] ?? null;
            $missed[] = array(
                'question_text' => $question === null ? (string) $answer['question_text'] : (string) $question['question_text'],
                'explanation' => $question === null ? '' : (string) $question['explanation']
            );
        }

        return $missed;
    }
}
