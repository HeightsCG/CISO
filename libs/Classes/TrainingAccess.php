<?php
/**
 * Who may do what in Training. Roles are built in (user_roles) and never
 * editable. Every training page and API action asks this class, and every
 * query is still scoped by the firm in Session company_id on the server.
 *
 * Firm Admin (staff, role 1): everything.
 * Firm Staff (staff, any other role but Learner): build and run, but not
 *   publish, launch, change firm settings, connect directories or correct records.
 * Learner (role 4, staff or portal account): only their own training, plus
 *   their team's results when marked as a manager.
 * Client (portal, role 3): may also hold a learner record and take training.
 */
class TrainingAccess
{
    const ADMIN_ROLE_ID = 1;

    const CLIENT_ROLE_ID = 3;

    const LEARNER_ROLE_ID = 4;

    /** Training pages a learner may open. */
    const LEARNER_PAGES = array(
        'myAction',
        'takeAction',
        'certificateAction',
        'teamAction'
    );

    /** API actions a learner may call start with this prefix. */
    const LEARNER_API_PREFIX = 'learn_';

    const STAFF_PERMISSIONS = array(
        'library.view',
        'library.edit',
        'program.view',
        'program.edit',
        'learners.manage',
        'results.view'
    );

    const ADMIN_PERMISSIONS = array(
        'library.publish',
        'program.launch',
        'settings.manage',
        'directory.manage',
        'records.correct',
        'client.toggle'
    );

    public static function firm_id(): int
    {
        return (int) Session::get('company_id');
    }

    public static function user_id(): int
    {
        return (int) Session::get('user_id');
    }

    public static function is_learner_role(): bool
    {
        return (int) Session::get('role_id') === self::LEARNER_ROLE_ID;
    }

    public static function is_staff(): bool
    {
        return Session::get('user_type') === 'staff'
            && !self::is_learner_role()
            && self::firm_id() > 0;
    }

    public static function is_firm_admin(): bool
    {
        return self::is_staff() && (int) Session::get('role_id') === self::ADMIN_ROLE_ID;
    }

    public static function can(string $permission): bool
    {
        if (in_array($permission, self::STAFF_PERMISSIONS, true)) {
            return self::is_staff();
        }

        if (in_array($permission, self::ADMIN_PERMISSIONS, true)) {
            return self::is_firm_admin();
        }

        return false;
    }

    private static $learner_record = null;

    /** Whether the signed-in account is linked to an active learner record in its firm. */
    public static function has_learner_record(): bool
    {
        if (self::$learner_record === null) {
            self::$learner_record = false;
            if (self::user_id() > 0 && self::firm_id() > 0) {
                $model = new TrainingModel();
                foreach ($model->learners_for_user(self::user_id(), self::firm_id()) as $learner) {
                    if ($learner['learner_status'] !== 'Removed') {
                        self::$learner_record = true;
                    }
                }
            }
        }

        return self::$learner_record;
    }

    public static function is_learner_page(string $method): bool
    {
        return in_array($method, self::LEARNER_PAGES, true);
    }

    public static function is_learner_api(string $method): bool
    {
        return strpos($method, self::LEARNER_API_PREFIX) === 0;
    }

    /** JSON refusal for API actions; returns true when allowed. */
    public static function api_allows(string $permission): bool
    {
        if (self::can($permission)) {
            return true;
        }

        echo json_encode(array(
            'success' => false,
            'message' => 'You do not have access to this.'
        ));

        return false;
    }
}
