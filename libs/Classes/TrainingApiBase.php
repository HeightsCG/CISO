<?php
/**
 * Helpers shared by the training API traits mixed into ApiController. Each
 * area of the training section owns one trait (TrainingApiLibrary, ...), so
 * its actions live in its own file. Action names: training_<area>_* for firm
 * staff, learn_* for learners (the only prefix a learner account may call).
 */
trait TrainingApiBase
{
    private $training_model_instance = null;

    private function training_model(): TrainingModel
    {
        if ($this->training_model_instance === null) {
            $this->training_model_instance = new TrainingModel();
        }

        return $this->training_model_instance;
    }

    /** A posted scalar, entity-decoded and trimmed. */
    private function t_input(string $key): string
    {
        if (!isset($this->post[$key]) || is_array($this->post[$key])) {
            return '';
        }

        return trim(html_entity_decode((string) $this->post[$key], ENT_QUOTES, 'UTF-8'));
    }

    private function t_int(string $key): int
    {
        $value = $this->t_input($key);

        return ctype_digit($value) ? (int) $value : 0;
    }

    /** A posted JSON string decoded to an array, or null when it is not valid JSON. */
    private function t_json_input(string $key)
    {
        $raw = $this->t_input($key);

        if ($raw === '') {
            return null;
        }

        $value = json_decode($raw, true);

        return is_array($value) ? $value : null;
    }

    private function t_fail(string $message): void
    {
        echo json_encode(array(
            'success' => false,
            'message' => $message
        ));
    }

    private function t_ok(string $message, array $extra = array()): void
    {
        echo json_encode(array_merge(array(
            'success' => true,
            'message' => $message
        ), $extra));
    }

    /** The client row when the caller's firm owns it (0 = own team); refuses otherwise. */
    private function t_client_or_fail(int $client_id)
    {
        $client = $this->training_model()->get_client($client_id, TrainingAccess::firm_id());

        if ($client === null) {
            $this->t_fail('Client not found.');
        }

        return $client;
    }

    /** The program or template when the caller's firm owns it; refuses otherwise. */
    private function t_program_or_fail(int $program_id)
    {
        $program = $this->training_model()->get_program($program_id, TrainingAccess::firm_id());

        if ($program === null) {
            $this->t_fail('Program not found.');
        }

        return $program;
    }
}
