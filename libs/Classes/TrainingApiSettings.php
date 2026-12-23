<?php
/**
 * A client's Training settings for ApiController: Send Day, Send Time, Due
 * Window, Email Subject and Email Message, plus the client's directory
 * connection. Subject and message travel in display form, with fields as
 * [Plain Name], never {{TAGS}}. Staff may read; only a firm admin saves.
 */
trait TrainingApiSettings
{
    private static function settings_choices(): array
    {
        $days = array();

        for ($day = 1; $day <= 28; $day++) {
            $days[] = array(
                'value' => (string) $day,
                'label' => (new DateTimeImmutable('2001-01-'.sprintf('%02d', $day)))->format('jS')
            );
        }

        $times = array();

        foreach (TrainingSettings::send_times() as $value => $label) {
            $times[] = array(
                'value' => $value,
                'label' => $label
            );
        }

        return array(
            'send_days' => $days,
            'send_times' => $times,
            'merge_fields' => TrainingSettings::merge_field_list()
        );
    }

    private static function settings_display(array $values): array
    {
        return array(
            'send_day' => (string) (int) $values['send_day'],
            'send_time' => (string) $values['send_time'],
            'due_window_days' => (string) (int) $values['due_window_days'],
            'email_subject' => TrainingSettings::to_display((string) $values['email_subject']),
            'email_message' => TrainingSettings::to_display((string) $values['email_message']),
            'pass_score' => (string) (int) $values['pass_score']
        );
    }

    public function training_settings_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        $values = (new TrainingModel())->settings(TrainingAccess::firm_id(), (int) $client['id']);

        $this->t_ok('', array_merge(self::settings_choices(), array(
            'settings' => self::settings_display($values),
            'directory' => $this->client_directory_payload((int) $client['id']),
            'can_edit' => TrainingAccess::is_firm_admin()
        )));
        exit;
    }

    public function training_settings_saveAction()
    {
        if (!TrainingAccess::api_admin()) {
            exit;
        }

        $client = $this->training_client_or_fail($this->t_int('client_id'));

        if ($client === null) {
            exit;
        }

        list($error, $clean) = TrainingSettings::validate($this->t_input('send_day'), $this->t_input('send_time'), $this->t_input('due_window_days'), $this->t_input('email_subject'), $this->t_input('email_message'), $this->t_input('pass_score'));

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        (new TrainingModel())->save_settings(TrainingAccess::firm_id(), (int) $client['id'], $clean['send_day'], $clean['send_time'], $clean['due_window_days'], $clean['email_subject'], $clean['email_message'], $clean['pass_score'], TrainingAccess::user_id());

        $this->t_ok('Settings saved.', array(
            'settings' => self::settings_display($clean)
        ));
        exit;
    }
}
