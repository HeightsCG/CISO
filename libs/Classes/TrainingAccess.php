<?php
/**
 * Who may use Training. Roles are built in (user_roles) and never editable.
 * Firm staff (staff accounts) build modules and programs, run clients and see
 * results. Only a firm admin (role 1) changes the firm's Training settings
 * and connects or disconnects a client directory. Every query is still scoped
 * by the firm in Session company_id on the server.
 *
 * The people who take training never sign in: their emailed link carries a
 * token that opens one month's training (TrainingController::takeAction).
 */
class TrainingAccess
{
    const ADMIN_ROLE_ID = 1;

    const LEARNER_ROLE_ID = 4;

    public static function firm_id(): int
    {
        return (int) Session::get('company_id');
    }

    public static function user_id(): int
    {
        return (int) Session::get('user_id');
    }

    public static function is_staff(): bool
    {
        return Session::get('user_type') === 'staff'
            && (int) Session::get('role_id') !== self::LEARNER_ROLE_ID
            && self::firm_id() > 0
            && self::user_id() > 0;
    }

    public static function is_firm_admin(): bool
    {
        return self::is_staff() && (int) Session::get('role_id') === self::ADMIN_ROLE_ID;
    }

    /** JSON refusal for API actions; returns true when the caller is firm staff. */
    public static function api_staff(): bool
    {
        if (self::is_staff()) {
            return true;
        }

        echo json_encode(array(
            'success' => false,
            'message' => 'You do not have access to this.'
        ));

        return false;
    }

    /** JSON refusal for API actions; returns true when the caller is a firm admin. */
    public static function api_admin(): bool
    {
        if (self::is_firm_admin()) {
            return true;
        }

        echo json_encode(array(
            'success' => false,
            'message' => 'Only a firm admin can do this.'
        ));

        return false;
    }
}
