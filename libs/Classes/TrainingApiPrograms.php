<?php
/**
 * Program builder, templates, launch and client on/off API actions
 * (training_program_*, training_template_*, training_client_*). Reads need
 * program.view, changes program.edit, launch and status changes
 * program.launch, the client switch client.toggle. A month with assignments
 * is locked and every change to it is refused here.
 */
trait TrainingApiPrograms
{
    private $tp_model_instance = null;

    private function tp_model(): TrainingProgramsModel
    {
        if ($this->tp_model_instance === null) {
            $this->tp_model_instance = new TrainingProgramsModel();
        }

        return $this->tp_model_instance;
    }

    /** The program when the firm owns it and it may still change; refuses otherwise. */
    private function tp_editable_program(int $program_id)
    {
        $program = $this->t_program_or_fail($program_id);

        if ($program === null) {
            return null;
        }

        if (!TrainingProgramsModel::is_editable($program)) {
            $this->t_fail('This program is '.strtolower($program['program_status']).' and can no longer change.');
            return null;
        }

        return $program;
    }

    /** The slot and its program when both belong to the firm; refuses otherwise. */
    private function tp_slot_or_fail(int $slot_id)
    {
        $slot = $this->tp_model()->get_slot(TrainingAccess::firm_id(), $slot_id);

        if ($slot === null) {
            $this->t_fail('Slot not found.');
            return null;
        }

        $program = $this->tp_editable_program((int) $slot['program_id']);

        if ($program === null) {
            return null;
        }

        return array(
            $slot,
            $program
        );
    }

    private function tp_month_ok(array $program, int $month): bool
    {
        $problem = $this->tp_model()->month_problem(TrainingAccess::firm_id(), $program, $month);

        if ($problem !== '') {
            $this->t_fail($problem);
            return false;
        }

        return true;
    }

    /** Track id from the post: null for everyone, false when it is not this program's track. */
    private function tp_track_input(int $program_id)
    {
        $track_id = $this->t_int('track_id');

        if ($track_id === 0) {
            return null;
        }

        if ($this->tp_model()->get_track(TrainingAccess::firm_id(), $program_id, $track_id) === null) {
            $this->t_fail('Track not found.');
            return false;
        }

        return $track_id;
    }

    private function tp_history(array $program, string $action, $details): void
    {
        $this->training_model()->history(TrainingAccess::firm_id(), (int) $program['client_id'], 'program', (int) $program['id'], $action, $details, TrainingAccess::user_id());
    }

    private function tp_type_ok(int $type_id): bool
    {
        foreach ($this->training_model()->program_types(TrainingAccess::firm_id()) as $type) {
            if ((int) $type['id'] === $type_id) {
                return true;
            }
        }

        return false;
    }

    public function training_program_listAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $kind = $this->t_input('kind') === 'Template' ? 'Template' : 'Program';

        $this->t_ok('ok', array(
            'programs' => $this->tp_model()->list_programs($company_id, $kind),
            'clients' => $this->tp_model()->program_clients($company_id, false),
            'statuses' => TrainingProgramsModel::STATUSES
        ));
    }

    public function training_program_optionsAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->tp_model();
        $programs = array();

        foreach ($model->list_programs($company_id, 'Program') as $p) {
            $programs[] = array(
                'id' => (int) $p['id'],
                'title' => $p['title'],
                'client_name' => $p['client_name'],
                'length_months' => (int) $p['length_months'],
                'type_id' => 0
            );
        }

        $templates = array();

        foreach ($model->list_programs($company_id, 'Template') as $p) {
            if ($p['program_status'] === 'Archived') {
                continue;
            }
            $templates[] = array(
                'id' => (int) $p['id'],
                'title' => $p['title'],
                'length_months' => (int) $p['length_months']
            );
        }

        $this->t_ok('ok', array(
            'clients' => $model->program_clients($company_id, true),
            'types' => $this->training_model()->program_types($company_id),
            'templates' => $templates,
            'programs' => $programs,
            'max_length' => TrainingProgramsModel::MAX_LENGTH,
            'today' => $model->today($company_id)
        ));
    }

    public function training_program_createAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $user_id = TrainingAccess::user_id();
        $model = $this->tp_model();
        $kind = $this->t_input('kind') === 'Template' ? 'Template' : 'Program';
        $mode = $this->t_input('mode');
        $title = $this->t_input('title');
        $length = $this->t_int('length_months');
        $type_id = $this->t_int('type_id');
        $client_id = $kind === 'Template' ? 0 : $this->t_int('client_id');
        $start_date = $kind === 'Template' ? null : $this->t_input('start_date');

        if (!in_array($mode, array('blank', 'template', 'program'), true)) {
            $this->t_fail('Choose how to start.');
            return;
        }

        if ($title === '' || mb_strlen($title) > 200) {
            $this->t_fail('Enter a title of up to 200 characters.');
            return;
        }

        if ($length < 1 || $length > TrainingProgramsModel::MAX_LENGTH) {
            $this->t_fail('Length must be a whole number of months from 1 to '.TrainingProgramsModel::MAX_LENGTH.'.');
            return;
        }

        if (!$this->tp_type_ok($type_id)) {
            $this->t_fail('Choose a program type.');
            return;
        }

        if ($kind === 'Program') {
            if ($this->t_client_or_fail($client_id) === null) {
                return;
            }
            if ($client_id > 0 && !$this->training_model()->client_training_enabled($company_id, $client_id)) {
                $this->t_fail('Training is turned off for this client.');
                return;
            }
            if (!TrainingProgramsModel::valid_date((string) $start_date)) {
                $this->t_fail('Choose a start date.');
                return;
            }
        }

        $source = null;

        if ($mode !== 'blank') {
            $source = $this->t_program_or_fail($this->t_int('source_id'));
            if ($source === null) {
                return;
            }
            if ($source['program_kind'] !== ($mode === 'template' ? 'Template' : 'Program')) {
                $this->t_fail($mode === 'template' ? 'Choose a template.' : 'Choose a program.');
                return;
            }
        }

        $program_id = $model->create_program($company_id, $user_id, array(
            'program_kind' => $kind,
            'client_id' => $client_id,
            'title' => $title,
            'program_type_id' => $type_id,
            'start_date' => $start_date,
            'length_months' => $length,
            'onboarding_enabled' => $source !== null ? (int) $source['onboarding_enabled'] : 1,
            'source_program_id' => $source !== null ? (int) $source['id'] : null
        ));
        $program = $this->training_model()->get_program($program_id, $company_id);

        if ($source !== null) {
            $model->copy_structure($company_id, $source, $program, $user_id);
        }

        $this->tp_history($program, $kind === 'Template' ? 'Template Created' : 'Program Created', array(
            'mode' => $mode,
            'source_id' => $source !== null ? (int) $source['id'] : 0,
            'length_months' => $length
        ));

        $this->t_ok($kind === 'Template' ? 'Template created' : 'Program created', array(
            'program_id' => $program_id
        ));
    }

    public function training_program_loadAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $program = $this->t_program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->tp_model();
        $slots = $model->get_slots($company_id, (int) $program['id']);
        $client = $this->training_model()->get_client((int) $program['client_id'], $company_id);
        $topics = array();
        $type_topics = array();
        $standards = array();

        foreach ($model->library_modules($company_id) as $module) {
            foreach ($module['topics'] as $t) {
                $topics[$t] = true;
                if ((int) $module['program_type_id'] === (int) $program['program_type_id']) {
                    $type_topics[$t] = true;
                }
            }
            foreach ($module['standards'] as $s) {
                $standards[$s] = true;
            }
        }

        ksort($topics);
        ksort($type_topics);
        ksort($standards);
        $program['client_name'] = (int) $program['client_id'] === 0 ? 'Own Team' : (string) ($client['company_name'] ?? '');

        $this->t_ok('ok', array(
            'program' => $program,
            'slots' => $slots,
            'tracks' => $model->tracks($company_id, (int) $program['id']),
            'assigned_months' => $model->assigned_months($company_id, (int) $program['id']),
            'gaps' => $model->gaps($company_id, $program, $slots),
            'enrolled' => $model->enrolled_count($company_id, (int) $program['id']),
            'launched' => TrainingProgramsModel::is_launched($program),
            'editable' => TrainingProgramsModel::is_editable($program) && TrainingAccess::can('program.edit'),
            'can_launch' => TrainingAccess::can('program.launch'),
            'types' => $this->training_model()->program_types($company_id),
            'topics' => array_keys($topics),
            'type_topics' => array_keys($type_topics),
            'standards' => array_keys($standards),
            'today' => $model->today($company_id)
        ));
    }

    public function training_program_saveAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $title = $this->t_input('title');
        $type_id = $this->t_int('type_id');
        $onboarding = $this->t_input('onboarding_enabled') === '1' ? 1 : 0;
        $changes = array();

        if ($title === '' || mb_strlen($title) > 200) {
            $this->t_fail('Enter a title of up to 200 characters.');
            return;
        }

        if (!$this->tp_type_ok($type_id)) {
            $this->t_fail('Choose a program type.');
            return;
        }

        $changes['title'] = $title;
        $changes['program_type_id'] = $type_id;

        if ($onboarding !== (int) $program['onboarding_enabled']) {
            if ($this->tp_model()->month_locked($company_id, (int) $program['id'], 0)) {
                $this->t_fail('Onboarding has already been assigned, so it cannot be turned off.');
                return;
            }
            $changes['onboarding_enabled'] = $onboarding;
        }

        if ($program['program_kind'] === 'Program' && $program['program_status'] === 'Draft') {
            $start_date = $this->t_input('start_date');
            if (!TrainingProgramsModel::valid_date($start_date)) {
                $this->t_fail('Choose a start date.');
                return;
            }
            $changes['start_date'] = $start_date;
            $client_id = $this->t_int('client_id');
            if ($client_id !== (int) $program['client_id']) {
                if ($this->t_client_or_fail($client_id) === null) {
                    return;
                }
                if ($client_id > 0 && !$this->training_model()->client_training_enabled($company_id, $client_id)) {
                    $this->t_fail('Training is turned off for this client.');
                    return;
                }
                $changes['client_id'] = $client_id;
            }
        }

        $before = array();

        foreach ($changes as $key => $value) {
            if ((string) $program[$key] !== (string) $value) {
                $before[$key] = array(
                    'from' => $program[$key],
                    'to' => $value
                );
            }
        }

        $this->tp_model()->update_program($company_id, (int) $program['id'], $changes, TrainingAccess::user_id());

        if (count($before) > 0) {
            $this->tp_history($program, 'Details Changed', $before);
        }

        $this->t_ok('Program saved');
    }

    public function training_program_libraryAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $program = $this->t_program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->tp_model();
        $kind = $this->t_input('slot_kind') === 'Assessment' ? 'Assessment' : 'Module';
        $used = array();

        foreach ($model->get_slots($company_id, (int) $program['id']) as $slot) {
            if ($slot['module_id'] !== null) {
                $used[(int) $slot['origin_id']] = true;
            }
        }

        $out = array();

        foreach ($model->library_modules($company_id, array(
            'search' => $this->t_input('search'),
            'type_id' => $this->t_int('type_id'),
            'topic' => $this->t_input('topic'),
            'standard' => $this->t_input('standard'),
            'level' => $this->t_input('level')
        )) as $module) {
            if (($kind === 'Assessment') !== ($module['module_role'] === 'assessment')) {
                continue;
            }
            $module['in_program'] = isset($used[(int) $module['id']]);
            $module['allowed'] = $model->module_problem($program, $module, $kind) === '';
            unset($module['summary']);
            $out[] = $module;
        }

        $this->t_ok('ok', array(
            'modules' => $out
        ));
    }

    public function training_program_slot_addAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $month = $this->t_int('month');
        $kind = $this->t_input('slot_kind');

        if (!in_array($kind, TrainingProgramsModel::SLOT_KINDS, true)) {
            $this->t_fail('Choose what to add.');
            return;
        }

        if (!$this->tp_month_ok($program, $month)) {
            return;
        }

        $track_id = $this->tp_track_input((int) $program['id']);

        if ($track_id === false) {
            return;
        }

        $module_id = null;
        $title = '';

        if ($kind === 'Certificate') {
            $title = 'Certificate';
        } else {
            $module = $this->tp_model()->usable_module($company_id, $this->t_int('module_id'), (int) $program['id']);
            if ($module === null) {
                $this->t_fail('Module not found.');
                return;
            }
            $problem = $this->tp_model()->module_problem($program, $module, $kind);
            if ($problem !== '') {
                $this->t_fail($problem);
                return;
            }
            $module_id = (int) $module['id'];
            $title = $module['title'];
        }

        $required = $this->t_input('is_required') === '0' ? 0 : 1;
        $slot_id = $this->tp_model()->add_slot($company_id, (int) $program['id'], $month, $kind, $module_id, $track_id, $required, $kind === 'Certificate' ? 'Certificate' : '');
        $this->tp_history($program, 'Slot Added', array(
            'slot_id' => $slot_id,
            'month' => $month,
            'kind' => $kind,
            'module_id' => $module_id,
            'title' => $title
        ));

        $this->t_ok('Added to '.($month === 0 ? 'Onboarding' : 'Month '.$month), array(
            'slot_id' => $slot_id
        ));
    }

    public function training_program_slot_updateAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $found = $this->tp_slot_or_fail($this->t_int('slot_id'));

        if ($found === null) {
            return;
        }

        list($slot, $program) = $found;
        $company_id = TrainingAccess::firm_id();

        if (!$this->tp_month_ok($program, (int) $slot['month_number'])) {
            return;
        }

        $changes = array();
        $details = array(
            'slot_id' => (int) $slot['id'],
            'month' => (int) $slot['month_number']
        );

        if (isset($this->post['is_required'])) {
            $changes['is_required'] = $this->t_input('is_required') === '0' ? 0 : 1;
        }

        if (isset($this->post['track_id'])) {
            $track_id = $this->tp_track_input((int) $program['id']);
            if ($track_id === false) {
                return;
            }
            $changes['track_id'] = $track_id;
        }

        $module_id = $this->t_int('module_id');

        if ($module_id > 0 && $slot['slot_kind'] !== 'Certificate') {
            $module = $this->tp_model()->usable_module($company_id, $module_id, (int) $program['id']);
            if ($module === null) {
                $this->t_fail('Module not found.');
                return;
            }
            $problem = $this->tp_model()->module_problem($program, $module, $slot['slot_kind']);
            if ($problem !== '') {
                $this->t_fail($problem);
                return;
            }
            $changes['module_id'] = $module_id;
            $details['swapped_from'] = $slot['module_id'] === null ? null : (int) $slot['module_id'];
            $details['swapped_to'] = $module_id;
        }

        if (count($changes) === 0) {
            $this->t_ok('Nothing changed');
            return;
        }

        $this->tp_model()->update_slot($company_id, (int) $slot['id'], $changes);
        $this->tp_history($program, isset($changes['module_id']) ? 'Module Swapped' : 'Slot Changed', array_merge($details, $changes));
        $this->t_ok(isset($changes['module_id']) ? 'Module swapped' : 'Slot saved');
    }

    public function training_program_slot_removeAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $found = $this->tp_slot_or_fail($this->t_int('slot_id'));

        if ($found === null) {
            return;
        }

        list($slot, $program) = $found;

        if (!$this->tp_month_ok($program, (int) $slot['month_number'])) {
            return;
        }

        $this->tp_model()->update_slot(TrainingAccess::firm_id(), (int) $slot['id'], array(
            'deleted' => 1
        ));
        $this->tp_history($program, 'Slot Removed', array(
            'slot_id' => (int) $slot['id'],
            'month' => (int) $slot['month_number'],
            'kind' => $slot['slot_kind'],
            'module_id' => $slot['module_id']
        ));
        $this->t_ok('Removed');
    }

    /** Sets the order of one month; slots listed from another month move into it. */
    public function training_program_slot_orderAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $month = $this->t_int('month');
        $ids = $this->t_json_input('slot_ids');

        if (!is_array($ids) || count($ids) === 0 || count($ids) > 200) {
            $this->t_fail('Nothing to order.');
            return;
        }

        if (!$this->tp_month_ok($program, $month)) {
            return;
        }

        $clean = array();
        $moved = array();

        foreach ($ids as $id) {
            $slot = $this->tp_model()->get_slot($company_id, (int) $id);
            if ($slot === null || (int) $slot['program_id'] !== (int) $program['id'] || in_array((int) $slot['id'], $clean, true)) {
                $this->t_fail('Slot not found.');
                return;
            }
            if ((int) $slot['month_number'] !== $month) {
                if (!$this->tp_month_ok($program, (int) $slot['month_number'])) {
                    return;
                }
                $moved[] = array(
                    'slot_id' => (int) $slot['id'],
                    'from' => (int) $slot['month_number'],
                    'to' => $month
                );
            }
            $clean[] = (int) $slot['id'];
        }

        $this->tp_model()->order_month($company_id, $month, $clean);
        $this->tp_history($program, count($moved) > 0 ? 'Slot Moved' : 'Month Reordered', array(
            'month' => $month,
            'order' => $clean,
            'moved' => $moved
        ));
        $this->t_ok(count($moved) > 0 ? 'Moved to '.($month === 0 ? 'Onboarding' : 'Month '.$month) : 'Order saved');
    }

    public function training_program_module_writeAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        if (TrainingProgramsModel::is_launched($program)) {
            $this->t_fail('Only published modules can be added to a launched program. Write the module in the library and publish it first.');
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $month = $this->t_int('month');
        $kind = $this->t_input('slot_kind') === 'Assessment' ? 'Assessment' : 'Module';
        $title = $this->t_input('title');
        $topic = strtolower($this->t_input('topic'));

        if ($title === '' || mb_strlen($title) > 150) {
            $this->t_fail('Enter a title of up to 150 characters.');
            return;
        }

        if ($topic === '' || mb_strlen($topic) > 60) {
            $this->t_fail('Choose a topic.');
            return;
        }

        if (!$this->tp_month_ok($program, $month)) {
            return;
        }

        $role = $kind === 'Assessment' ? 'assessment' : ($month === 0 ? 'onboarding' : 'monthly');

        try {
            $module_id = $this->tp_model()->write_module($company_id, $program, $title, $role, $topic, TrainingAccess::user_id());
        } catch (RuntimeException $e) {
            $this->t_fail($e->getMessage());
            return;
        }

        $slot_id = $this->tp_model()->add_slot($company_id, (int) $program['id'], $month, $kind, $module_id, null, 1);
        $this->tp_history($program, 'Module Written', array(
            'module_id' => $module_id,
            'slot_id' => $slot_id,
            'month' => $month,
            'title' => $title
        ));
        $this->t_ok('Module created', array(
            'module_id' => $module_id,
            'slot_id' => $slot_id
        ));
    }

    /** Copies the slot's library module into a copy owned by this program and swaps the slot to it. */
    public function training_program_customizeAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $found = $this->tp_slot_or_fail($this->t_int('slot_id'));

        if ($found === null) {
            return;
        }

        list($slot, $program) = $found;
        $company_id = TrainingAccess::firm_id();

        if ($slot['module_id'] === null) {
            $this->t_fail('This slot has no module to customize.');
            return;
        }

        if (!$this->tp_month_ok($program, (int) $slot['month_number'])) {
            return;
        }

        $module = $this->training_model()->get_module((int) $slot['module_id'], $company_id);

        if ($module === null) {
            $this->t_fail('Module not found.');
            return;
        }

        if ($module['client_program_id'] !== null && (int) $module['client_program_id'] === (int) $program['id']) {
            $this->t_ok('Already customized', array(
                'module_id' => (int) $module['id']
            ));
            return;
        }

        $copy_id = $this->tp_model()->copy_module($company_id, (int) $module['id'], (int) $program['id'], TrainingAccess::user_id());
        $this->tp_model()->update_slot($company_id, (int) $slot['id'], array(
            'module_id' => $copy_id
        ));
        $this->tp_history($program, 'Module Customized', array(
            'slot_id' => (int) $slot['id'],
            'from_module_id' => (int) $module['id'],
            'copy_module_id' => $copy_id
        ));
        $this->t_ok('Customized copy created', array(
            'module_id' => $copy_id
        ));
    }

    /** Adds a certificate or an assessment at months 12, 24, 36 and so on. */
    public function training_program_yearlyAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->tp_model();
        $kind = $this->t_input('slot_kind') === 'Assessment' ? 'Assessment' : 'Certificate';
        $module_id = null;

        if ((int) $program['length_months'] < 12) {
            $this->t_fail('The program is shorter than a year.');
            return;
        }

        if ($kind === 'Assessment') {
            $module = $model->usable_module($company_id, $this->t_int('module_id'), (int) $program['id']);
            if ($module === null) {
                $this->t_fail('Choose an assessment module.');
                return;
            }
            $problem = $model->module_problem($program, $module, 'Assessment');
            if ($problem !== '') {
                $this->t_fail($problem);
                return;
            }
            $module_id = (int) $module['id'];
        }

        $slots = $model->get_slots($company_id, (int) $program['id']);
        $locked = $model->assigned_months($company_id, (int) $program['id']);
        $added = array();
        $skipped = array();

        for ($month = 12; $month <= (int) $program['length_months']; $month += 12) {
            $exists = false;
            foreach ($slots as $slot) {
                if ((int) $slot['month_number'] === $month && $slot['slot_kind'] === $kind && ($kind === 'Certificate' || (int) $slot['module_id'] === $module_id)) {
                    $exists = true;
                }
            }
            if ($exists || in_array($month, $locked, true)) {
                $skipped[] = $month;
                continue;
            }
            $model->add_slot($company_id, (int) $program['id'], $month, $kind, $module_id, null, 1, $kind === 'Certificate' ? 'Certificate' : '');
            $added[] = $month;
        }

        $this->tp_history($program, 'Yearly '.$kind.' Added', array(
            'months' => $added,
            'module_id' => $module_id
        ));
        $this->t_ok(count($added) === 0 ? 'Every year already has one' : 'Added at month '.implode(', ', $added), array(
            'added' => $added,
            'skipped' => $skipped
        ));
    }

    public function training_program_fill_suggestAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $result = $this->tp_model()->fill_suggestions(TrainingAccess::firm_id(), $program);
        $candidates = array();

        foreach ($result['candidates'] as $m) {
            $candidates[] = array(
                'id' => (int) $m['id'],
                'title' => $m['title'],
                'module_status' => $m['module_status'],
                'topics' => $m['topics']
            );
        }

        $this->t_ok('ok', array(
            'suggestions' => $result['suggestions'],
            'candidates' => $candidates
        ));
    }

    public function training_program_fill_applyAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->tp_model();
        $picks = $this->t_json_input('picks');

        if (!is_array($picks)) {
            $this->t_fail('Nothing to add.');
            return;
        }

        $slots = $model->get_slots($company_id, (int) $program['id']);
        $filled = array();
        $used = array();

        foreach ($slots as $slot) {
            $filled[(int) $slot['month_number']] = true;
            if ($slot['module_id'] !== null) {
                $used[(int) $slot['origin_id']] = true;
            }
        }

        $plan = array();

        foreach ($picks as $pick) {
            $month = (int) ($pick['month'] ?? -1);
            $module_id = (int) ($pick['module_id'] ?? 0);
            if ($module_id === 0) {
                continue;
            }
            if ($month < 1 || isset($filled[$month])) {
                $this->t_fail('Month '.$month.' is not empty.');
                return;
            }
            if (!$this->tp_month_ok($program, $month)) {
                return;
            }
            $module = $model->usable_module($company_id, $module_id, (int) $program['id']);
            if ($module === null || $module['client_program_id'] !== null) {
                $this->t_fail('Module not found.');
                return;
            }
            $problem = $model->module_problem($program, $module, 'Module');
            if ($problem !== '') {
                $this->t_fail($problem);
                return;
            }
            if (isset($used[$module_id])) {
                $this->t_fail($module['title'].' is already in this program.');
                return;
            }
            $used[$module_id] = true;
            $filled[$month] = true;
            $plan[] = array(
                'month' => $month,
                'module_id' => $module_id
            );
        }

        foreach ($plan as $p) {
            $model->add_slot($company_id, (int) $program['id'], $p['month'], 'Module', $p['module_id'], null, 1);
        }

        $this->tp_history($program, 'Empty Months Filled', array(
            'added' => $plan
        ));
        $this->t_ok(count($plan) === 1 ? '1 month filled' : count($plan).' months filled', array(
            'added' => count($plan)
        ));
    }

    /** Changes the length. A shorter length first returns what would be removed; confirm=1 applies it. */
    public function training_program_lengthAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->tp_model();
        $length = $this->t_int('length_months');

        if ($length < 1 || $length > TrainingProgramsModel::MAX_LENGTH) {
            $this->t_fail('Length must be a whole number of months from 1 to '.TrainingProgramsModel::MAX_LENGTH.'.');
            return;
        }

        $assigned = $model->assigned_months($company_id, (int) $program['id']);
        $highest = count($assigned) > 0 ? max($assigned) : 0;

        if ($length < $highest) {
            $this->t_fail('Month '.$highest.' has already been assigned, so the program cannot be shorter than '.$highest.' months.');
            return;
        }

        if ($length === (int) $program['length_months']) {
            $this->t_ok('Nothing changed', array(
                'removed' => array()
            ));
            return;
        }

        $removed = $model->removed_by_length($company_id, (int) $program['id'], $length);

        if ($length < (int) $program['length_months'] && $this->t_input('confirm') !== '1') {
            $this->t_ok('Confirm the change', array(
                'needs_confirm' => true,
                'removed_months' => range($length + 1, (int) $program['length_months']),
                'removed' => $removed
            ));
            return;
        }

        $model->apply_length($company_id, $program, $length, TrainingAccess::user_id());
        $this->t_ok('Length changed to '.$length.' '.($length === 1 ? 'month' : 'months'), array(
            'removed' => $removed
        ));
    }

    public function training_program_track_saveAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $track_id = $this->t_int('track_id');
        $name = $this->t_input('track_name');
        $departments = $this->t_input('match_departments');
        $titles = $this->t_input('match_job_titles');

        if ($name === '' || mb_strlen($name) > 120) {
            $this->t_fail('Enter a track name of up to 120 characters.');
            return;
        }

        if (TrainingProgramsModel::clean_list($departments) === '' && TrainingProgramsModel::clean_list($titles) === '') {
            $this->t_fail('Enter at least one department or job title to match.');
            return;
        }

        if ($track_id > 0 && $this->tp_model()->get_track($company_id, (int) $program['id'], $track_id) === null) {
            $this->t_fail('Track not found.');
            return;
        }

        $saved = $this->tp_model()->save_track($company_id, (int) $program['id'], $track_id, $name, $departments, $titles);
        $this->tp_history($program, $track_id > 0 ? 'Track Changed' : 'Track Added', array(
            'track_id' => $saved,
            'name' => $name
        ));
        $this->t_ok('Track saved', array(
            'track_id' => $saved
        ));
    }

    public function training_program_track_removeAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->tp_editable_program($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $track_id = $this->t_int('track_id');

        if ($this->tp_model()->get_track($company_id, (int) $program['id'], $track_id) === null) {
            $this->t_fail('Track not found.');
            return;
        }

        foreach ($this->tp_model()->get_slots($company_id, (int) $program['id']) as $slot) {
            if ((int) $slot['track_id'] === $track_id && $this->tp_model()->month_locked($company_id, (int) $program['id'], (int) $slot['month_number'])) {
                $this->t_fail('This track is used in an assigned month, so it cannot be removed.');
                return;
            }
        }

        $this->tp_model()->remove_track($company_id, (int) $program['id'], $track_id);
        $this->tp_history($program, 'Track Removed', array(
            'track_id' => $track_id
        ));
        $this->t_ok('Track removed');
    }

    public function training_program_readinessAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $program = $this->t_program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        if ($program['program_kind'] !== 'Program') {
            $this->t_fail('Templates are not launched.');
            return;
        }

        $this->t_ok('ok', array_merge($this->tp_model()->readiness(TrainingAccess::firm_id(), $program), array(
            'today' => $this->tp_model()->today(TrainingAccess::firm_id())
        )));
    }

    /** Launch assigns and emails nothing; the scheduler does that from the start date. */
    public function training_program_launchAction()
    {
        if (!TrainingAccess::api_allows('program.launch')) {
            return;
        }

        $program = $this->t_program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        if ($program['program_kind'] !== 'Program' || $program['program_status'] !== 'Draft') {
            $this->t_fail('Only a draft program can be launched.');
            return;
        }

        if ($this->t_input('confirm') !== '1') {
            $this->t_fail('Confirm the launch.');
            return;
        }

        $readiness = $this->tp_model()->readiness(TrainingAccess::firm_id(), $program);

        if (!$readiness['ready']) {
            echo json_encode(array(
                'success' => false,
                'message' => 'Fix the problems listed before launching.',
                'blockers' => $readiness['blockers'],
                'warnings' => $readiness['warnings']
            ));
            return;
        }

        $status = $this->tp_model()->launch(TrainingAccess::firm_id(), $program, TrainingAccess::user_id());
        $this->t_ok($status === 'Scheduled' ? 'Program scheduled' : 'Program launched', array(
            'program_status' => $status
        ));
    }

    public function training_program_statusAction()
    {
        if (!TrainingAccess::api_allows('program.launch')) {
            return;
        }

        $program = $this->t_program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $action = $this->t_input('status_action');

        if (!in_array($action, array('pause', 'resume', 'archive'), true)) {
            $this->t_fail('Choose an action.');
            return;
        }

        if ($action !== 'archive' && $program['program_kind'] !== 'Program') {
            $this->t_fail('Templates cannot be paused.');
            return;
        }

        $status = $this->tp_model()->change_status(TrainingAccess::firm_id(), $program, $action, TrainingAccess::user_id());

        if ($status === '') {
            $this->t_fail('This program is '.strtolower($program['program_status']).', so that cannot be done.');
            return;
        }

        $this->t_ok(array(
            'pause' => 'Program paused',
            'resume' => 'Program resumed',
            'archive' => 'Archived'
        )[$action], array(
            'program_status' => $status
        ));
    }

    public function training_template_create_fromAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $program = $this->t_program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            return;
        }

        $title = $this->t_input('title');

        if ($title === '' || mb_strlen($title) > 200) {
            $this->t_fail('Enter a title of up to 200 characters.');
            return;
        }

        $template_id = $this->tp_model()->save_as_template(TrainingAccess::firm_id(), $program, $title, TrainingAccess::user_id());
        $this->tp_history($program, 'Saved as Template', array(
            'template_id' => $template_id
        ));
        $this->t_ok('Template saved', array(
            'program_id' => $template_id
        ));
    }

    public function training_template_samplesAction()
    {
        if (!TrainingAccess::api_allows('program.edit')) {
            return;
        }

        $result = $this->tp_model()->add_sample_templates(TrainingAccess::firm_id(), TrainingAccess::user_id());
        $count = count($result['added']);

        if ($count === 0 && count($result['skipped']) > 0) {
            $this->t_fail(implode(' ', $result['skipped']));
            return;
        }

        $this->t_ok($count === 0 ? 'The sample templates are already here' : ($count === 1 ? '1 template added' : $count.' templates added'), $result);
    }

    public function training_client_programsAction()
    {
        if (!TrainingAccess::api_allows('program.view')) {
            return;
        }

        $client_id = $this->t_int('client_id');

        if ($client_id === 0 || $this->t_client_or_fail($client_id) === null) {
            if ($client_id === 0) {
                $this->t_fail('Client not found.');
            }
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $this->t_ok('ok', array(
            'programs' => $this->tp_model()->client_programs($company_id, $client_id),
            'training_enabled' => $this->training_model()->client_training_enabled($company_id, $client_id),
            'can_toggle' => TrainingAccess::can('client.toggle')
        ));
    }

    public function training_client_toggleAction()
    {
        if (!TrainingAccess::api_allows('client.toggle')) {
            return;
        }

        $client_id = $this->t_int('client_id');

        if ($client_id === 0 || $this->t_client_or_fail($client_id) === null) {
            if ($client_id === 0) {
                $this->t_fail('Client not found.');
            }
            return;
        }

        $enabled = $this->t_input('enabled') === '1';
        $this->training_model()->set_client_training_enabled(TrainingAccess::firm_id(), $client_id, $enabled, TrainingAccess::user_id());
        $this->t_ok($enabled ? 'Training turned on' : 'Training turned off', array(
            'training_enabled' => $enabled
        ));
    }
}
