<?php
/**
 * Program builder pages for TrainingController: the programs list
 * (indexAction), the templates list (templatesAction) and the builder for one
 * program or template (programAction /training/program/id/N). Data loads over
 * the training_program_* API actions.
 */
trait TrainingPagesPrograms
{
    public function indexAction()
    {
        if (!$this->page_allows('program.view')) {
            return;
        }

        $this->view->page_title = 'Training';
        $this->view->new_kind = 'Program';
        $this->view->can_edit = TrainingAccess::can('program.edit');
        $this->view->render();
    }

    public function templatesAction()
    {
        if (!$this->page_allows('program.view')) {
            return;
        }

        $this->view->page_title = 'Templates';
        $this->view->new_kind = 'Template';
        $this->view->can_edit = TrainingAccess::can('program.edit');
        $this->view->render();
    }

    public function programAction()
    {
        if (!$this->page_allows('program.view')) {
            return;
        }

        $program = $this->training_model->get_program((int) Main::get_param('id'), TrainingAccess::firm_id());

        if ($program === null) {
            Errors::page_not_found();
            return;
        }

        $this->view->page_title = $program['title'];
        $this->view->crumb_title = $program['title'];
        $this->view->program = $program;
        $this->view->can_edit = TrainingAccess::can('program.edit') && TrainingProgramsModel::is_editable($program);
        $this->view->can_launch = TrainingAccess::can('program.launch');
        $this->view->render();
    }
}
