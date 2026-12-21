<?php

/** Format checks for contact details. */
class EmailRules
{
    public static function is_valid_format($email): bool
    {
        return filter_var((string) $email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** International format: a leading + and country code, 8 to 15 digits in all. */
    public static function is_phone($phone): bool
    {
        $phone = trim((string) $phone);

        if (!preg_match('/^\+[0-9][0-9 ().\-]*$/', $phone)) {
            return false;
        }

        $digits = strlen(preg_replace('/\D/', '', $phone));

        return $digits >= 8 && $digits <= 15;
    }
}
