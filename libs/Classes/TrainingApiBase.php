<?php
/**
 * Helpers shared by the Training API traits mixed into ApiController. Each
 * area owns one trait (TrainingApiLibrary, TrainingApiPrograms, ...).
 * Staff actions are named training_*; the emailed training page calls the
 * training_take_* actions, which are public and checked by their token.
 */
trait TrainingApiBase
{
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
    private function t_json(string $key)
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

    /** Whether the database has the Training tables; until it does, lists come back empty. */
    private function t_ready(): bool
    {
        return TrainingModel::schema_ready();
    }
}
