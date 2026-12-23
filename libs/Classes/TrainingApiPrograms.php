<?php
/**
 * Program actions for ApiController: the program list and the program page
 * (a numbered list of months, each with a library module or empty). Firm
 * staff only; every program, month and module is looked up in the caller's firm.
 */
trait TrainingApiPrograms
{
    private $training_programs_model = null;

    private function programs_model(): TrainingProgramsModel
    {
        if ($this->training_programs_model === null) {
            $this->training_programs_model = new TrainingProgramsModel();
        }

        return $this->training_programs_model;
    }

    /** The program when the caller's firm owns it; refuses otherwise. */
    private function program_or_fail(int $program_id)
    {
        $program = $program_id > 0 ? $this->programs_model()->get_program($program_id, TrainingAccess::firm_id()) : null;

        if ($program === null) {
            $this->t_fail('Program not found.');
        }

        return $program;
    }

    /** The month when it belongs to the program; refuses otherwise. */
    private function program_month_or_fail(int $program_id, int $month_id)
    {
        $month = $this->programs_model()->get_month($month_id, $program_id, TrainingAccess::firm_id());

        if ($month === null) {
            $this->t_fail('Month not found.');
        }

        return $month;
    }

    private function program_months_payload(int $program_id): array
    {
        $months = array();

        foreach ($this->programs_model()->months($program_id, TrainingAccess::firm_id()) as $month) {
            $months[] = array(
                'id' => $month['id'],
                'month_number' => $month['month_number'],
                'module_id' => $month['module_id'],
                'module_title' => $month['module_title'],
                'module_status' => $month['module_status']
            );
        }

        return $months;
    }

    private static function program_error(string $name, string $description): string
    {
        if ($name === '') {
            return 'Enter a name.';
        }

        if (mb_strlen($name) > 200) {
            return 'The name is too long.';
        }

        if (mb_strlen($description) > 1000) {
            return 'The description is too long.';
        }

        return '';
    }

    public function training_programs_listAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        if (!$this->t_ready()) {
            $this->t_ok('', array(
                'programs' => array()
            ));
            exit;
        }

        $programs = array();

        foreach ($this->programs_model()->programs(TrainingAccess::firm_id()) as $row) {
            $programs[] = array(
                'id' => (int) $row['id'],
                'program_name' => $row['program_name'],
                'program_description' => $row['program_description'],
                'months' => (int) $row['months'],
                'unready_months' => (int) $row['unready_months'],
                'complete' => (int) $row['months'] > 0 && (int) $row['unready_months'] === 0,
                'clients_assigned' => (int) $row['clients_assigned']
            );
        }

        $this->t_ok('', array(
            'programs' => $programs
        ));
        exit;
    }

    public function training_programs_createAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $name = preg_replace('/\s+/', ' ', $this->t_input('program_name'));
        $description = preg_replace('/\s+/', ' ', $this->t_input('program_description'));
        $error = self::program_error($name, $description);

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $id = $this->programs_model()->create_program(TrainingAccess::firm_id(), $name, $description, TrainingAccess::user_id());

        $this->t_ok('Program created.', array(
            'program_id' => $id
        ));
        exit;
    }

    /** The program page: name, months, and the library modules a month can use. */
    public function training_programs_loadAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $program = $this->program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            exit;
        }

        $modules = array();

        foreach ((new TrainingLibraryModel())->modules(TrainingAccess::firm_id()) as $row) {
            $modules[] = array(
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'module_status' => $row['module_status']
            );
        }

        $this->t_ok('', array(
            'program' => array(
                'id' => (int) $program['id'],
                'program_name' => $program['program_name'],
                'program_description' => $program['program_description']
            ),
            'months' => $this->program_months_payload((int) $program['id']),
            'modules' => $modules
        ));
        exit;
    }

    public function training_programs_saveAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $program = $this->program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            exit;
        }

        $name = preg_replace('/\s+/', ' ', $this->t_input('program_name'));
        $description = preg_replace('/\s+/', ' ', $this->t_input('program_description'));
        $error = self::program_error($name, $description);

        if ($error !== '') {
            $this->t_fail($error);
            exit;
        }

        $this->programs_model()->save_program(TrainingAccess::firm_id(), (int) $program['id'], $name, $description, TrainingAccess::user_id());

        $this->t_ok('Program saved.');
        exit;
    }

    /** Deletes a program. */
    public function training_programs_deleteAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $program = $this->program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            exit;
        }

        $this->programs_model()->delete_program(TrainingAccess::firm_id(), (int) $program['id']);

        $this->t_ok('Program deleted.');
        exit;
    }

    /** Picks or swaps a month's module. */
    public function training_programs_set_moduleAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $program = $this->program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            exit;
        }

        $month = $this->program_month_or_fail((int) $program['id'], $this->t_int('month_id'));

        if ($month === null) {
            exit;
        }

        $module = (new TrainingLibraryModel())->get_module($this->t_int('module_id'), TrainingAccess::firm_id());

        if ($module === null) {
            $this->t_fail('Choose a module.');
            exit;
        }

        $this->programs_model()->set_month_module(TrainingAccess::firm_id(), (int) $program['id'], $month['id'], (int) $module['id']);

        $this->t_ok('Month '.$month['month_number'].' saved.', array(
            'months' => $this->program_months_payload((int) $program['id'])
        ));
        exit;
    }

    public function training_programs_remove_moduleAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $program = $this->program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            exit;
        }

        $month = $this->program_month_or_fail((int) $program['id'], $this->t_int('month_id'));

        if ($month === null) {
            exit;
        }

        $this->programs_model()->set_month_module(TrainingAccess::firm_id(), (int) $program['id'], $month['id'], 0);

        $this->t_ok('Module removed from Month '.$month['month_number'].'.', array(
            'months' => $this->program_months_payload((int) $program['id'])
        ));
        exit;
    }

    public function training_programs_add_monthAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $program = $this->program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            exit;
        }

        $this->programs_model()->add_month(TrainingAccess::firm_id(), (int) $program['id']);

        $this->t_ok('Month added.', array(
            'months' => $this->program_months_payload((int) $program['id'])
        ));
        exit;
    }

    public function training_programs_remove_monthAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $program = $this->program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            exit;
        }

        $month = $this->program_month_or_fail((int) $program['id'], $this->t_int('month_id'));

        if ($month === null) {
            exit;
        }

        $this->programs_model()->remove_month(TrainingAccess::firm_id(), (int) $program['id'], $month['id']);

        $this->t_ok('Month removed.', array(
            'months' => $this->program_months_payload((int) $program['id'])
        ));
        exit;
    }

    /** Reorders after a drag: month_ids is a JSON list of every month id in the new order. */
    public function training_programs_reorderAction()
    {
        if (!TrainingAccess::api_staff()) {
            exit;
        }

        $program = $this->program_or_fail($this->t_int('program_id'));

        if ($program === null) {
            exit;
        }

        $order = $this->t_json('month_ids');
        $current = array_column($this->programs_model()->months((int) $program['id'], TrainingAccess::firm_id()), 'id');

        if (!is_array($order) || count($order) !== count($current) || count(array_diff($current, array_map('intval', $order))) > 0) {
            $this->t_fail('The months changed while you were moving them. Reload the page and try again.');
            exit;
        }

        $this->programs_model()->renumber(TrainingAccess::firm_id(), (int) $program['id'], array_map('intval', $order));

        $this->t_ok('Months reordered.', array(
            'months' => $this->program_months_payload((int) $program['id'])
        ));
        exit;
    }
}
