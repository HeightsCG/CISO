<?php
/**
 * The Training section. Pages come from one trait per area so each area's
 * pages live in its own file. Learner pages (TrainingAccess::LEARNER_PAGES)
 * are open to any signed-in account and check the learner record themselves;
 * every other page is for firm staff only.
 */
class TrainingController extends Controller
{
    use TrainingPagesLibrary;
    use TrainingPagesPrograms;
    use TrainingPagesLearners;
    use TrainingPagesSchedule;
    use TrainingPagesDirectory;
    use TrainingPagesResults;

    public $protected = 1;

    public $training_model;

    public function __construct()
    {
        parent::__construct();
        $this->training_model = new TrainingModel();

        if (TrainingAccess::is_learner_page(Main::method_name())) {
            return;
        }

        if (!TrainingAccess::is_staff()) {
            Errors::access_denied();
            exit;
        }
    }

    /** Renders an access-denied page and returns false unless the caller has the permission. */
    private function page_allows(string $permission): bool
    {
        if (TrainingAccess::can($permission)) {
            return true;
        }

        Errors::access_denied();

        return false;
    }
}
