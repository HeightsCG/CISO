<?php
/**
 * Training settings and Program Types (training_settings_*, training_type_*).
 * Firm level needs settings.manage (firm admin). Template and Program level
 * overrides are part of building a program and need program.edit.
 */
trait TrainingApiSettings
{
    public function training_settings_loadAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $scope = $this->t_input('scope');
        $program_id = $this->t_int('program_id');

        if (!in_array($scope, array('Firm', 'Template', 'Program'), true)) {
            $scope = 'Firm';
        }

        if ($scope !== 'Firm') {
            $program = $this->t_program_or_fail($program_id);
            if ($program === null) {
                return;
            }
        } else {
            $program_id = 0;
        }

        $model = $this->training_model();
        $resolved = $model->resolve_settings($company_id, $program_id);
        $own = $scope === 'Firm' ? array() : $model->settings_at($company_id, $scope, $program_id);
        $definitions = array();

        foreach (TrainingSettings::definitions() as $key => $def) {
            $definitions[] = array(
                'key' => $key,
                'label' => $def['label'],
                'type' => $def['type'],
                'min' => $def['min'] ?? null,
                'max' => $def['max'] ?? null,
                'suffix' => $def['suffix'] ?? '',
                'choices' => $def['choices'] ?? array(),
                'value' => $resolved[$key]['value'],
                'level' => $resolved[$key]['level'],
                'overridden' => array_key_exists($key, $own)
            );
        }

        $this->t_ok('ok', array(
            'scope' => $scope,
            'settings' => $definitions,
            'program_types' => $model->program_types($company_id),
            'can_manage_firm' => TrainingAccess::can('settings.manage')
        ));
    }

    public function training_settings_saveAction()
    {
        $company_id = TrainingAccess::firm_id();
        $scope = $this->t_input('scope');
        $program_id = $this->t_int('program_id');
        $values = $this->t_json_input('values');
        $cleared = $this->t_json_input('cleared');

        if (!in_array($scope, array('Firm', 'Template', 'Program'), true)) {
            $this->t_fail('Choose where these settings apply.');
            return;
        }

        if (!TrainingAccess::api_allows($scope === 'Firm' ? 'settings.manage' : 'program.edit')) {
            return;
        }

        $scope_id = 0;

        if ($scope !== 'Firm') {
            $program = $this->t_program_or_fail($program_id);
            if ($program === null) {
                return;
            }
            if (($scope === 'Template') !== ($program['program_kind'] === 'Template')) {
                $this->t_fail('These settings do not match this program.');
                return;
            }
            $scope_id = (int) $program['id'];
        }

        if (!is_array($values)) {
            $values = array();
        }

        if (!is_array($cleared)) {
            $cleared = array();
        }

        $clean = array();
        $errors = array();

        foreach ($values as $key => $value) {
            $check = TrainingSettings::validate((string) $key, $value);
            if ($check[0]) {
                $clean[$key] = $check[1];
            } else {
                $errors[$key] = $check[1];
            }
        }

        if (count($errors) > 0) {
            echo json_encode(array(
                'success' => false,
                'message' => reset($errors),
                'errors' => $errors
            ));
            return;
        }

        $model = $this->training_model();
        $user_id = TrainingAccess::user_id();
        $model->ensure_firm_defaults($company_id);
        $before = $model->settings_at($company_id, $scope, $scope_id);

        foreach ($clean as $key => $value) {
            $model->write_setting($company_id, $scope, $scope_id, $key, $value, $user_id);
        }

        if ($scope !== 'Firm') {
            foreach ($cleared as $key) {
                if (isset(TrainingSettings::definitions()[$key])) {
                    $model->clear_setting($company_id, $scope, $scope_id, (string) $key);
                }
            }
        }

        $changes = array();

        foreach ($clean as $key => $value) {
            if (!array_key_exists($key, $before) || $before[$key] !== $value) {
                $changes[$key] = array(
                    'from' => $before[$key] ?? null,
                    'to' => $value
                );
            }
        }

        if (count($changes) > 0 || count($cleared) > 0) {
            $model->history($company_id, (int) ($program['client_id'] ?? 0), strtolower($scope).'_settings', $scope_id, 'Settings Changed', array(
                'changed' => $changes,
                'cleared' => array_values($cleared)
            ), $user_id);
        }

        $this->t_ok('Settings saved');
    }

    public function training_type_saveAction()
    {
        if (!TrainingAccess::api_allows('settings.manage')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $type_id = $this->t_int('type_id');
        $name = $this->t_input('type_name');
        $description = $this->t_input('type_description');

        if ($name === '' || mb_strlen($name) > 120) {
            $this->t_fail('Enter a name of up to 120 characters.');
            return;
        }

        if (mb_strlen($description) > 500) {
            $this->t_fail('The description is too long.');
            return;
        }

        $model = $this->training_model();
        $existing = $model->program_type_by_name($company_id, $name);

        if ($existing !== null && (int) $existing['id'] !== $type_id) {
            $this->t_fail('A program type with this name already exists.');
            return;
        }

        if ($type_id > 0) {
            $found = false;
            foreach ($model->program_types($company_id) as $type) {
                if ((int) $type['id'] === $type_id) {
                    $found = true;
                }
            }
            if (!$found) {
                $this->t_fail('Program type not found.');
                return;
            }
        }

        $saved_id = $model->save_program_type($company_id, $type_id, $name, $description, TrainingAccess::user_id());
        $model->history($company_id, 0, 'program_type', $saved_id, $type_id > 0 ? 'Program Type Renamed' : 'Program Type Added', array(
            'name' => $name
        ), TrainingAccess::user_id());

        $this->t_ok('Program type saved', array(
            'type_id' => $saved_id
        ));
    }

    public function training_type_removeAction()
    {
        if (!TrainingAccess::api_allows('settings.manage')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $type_id = $this->t_int('type_id');
        $model = $this->training_model();
        $found = false;

        foreach ($model->program_types($company_id) as $type) {
            if ((int) $type['id'] === $type_id) {
                $found = true;
            }
        }

        if (!$found) {
            $this->t_fail('Program type not found.');
            return;
        }

        if ($model->program_type_in_use($company_id, $type_id)) {
            $this->t_fail('This program type is used by modules or programs, so it cannot be removed.');
            return;
        }

        $model->remove_program_type($company_id, $type_id, TrainingAccess::user_id());
        $model->history($company_id, 0, 'program_type', $type_id, 'Program Type Removed', '', TrainingAccess::user_id());
        $this->t_ok('Program type removed');
    }
}
