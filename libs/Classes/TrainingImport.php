<?php
/**
 * Reads a people CSV for Import CSV on the client page. The first row must
 * name the columns: Email, and either Name or First Name and Last Name
 * (any order, any case; other columns are ignored). Returns the people to
 * add and a line for each row that could not be used.
 */
class TrainingImport
{
    const MAX_ROWS = 5000;

    /** Returns array(error, people as list of array(name, email), skipped as list of strings). */
    public static function parse(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(array("\r\n", "\r"), "\n", $text));

        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        $lines = array_values(array_filter(explode("\n", $text), function ($line) {
            return trim($line) !== '';
        }));

        if (count($lines) < 2) {
            return array('The file needs a heading row and at least one person.', array(), array());
        }

        if (count($lines) > self::MAX_ROWS + 1) {
            return array('The file has more than '.self::MAX_ROWS.' people. Split it and import each part.', array(), array());
        }

        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $heading = array_map(function ($cell) {
            return strtolower(trim(preg_replace('/[^a-z ]+/i', ' ', (string) $cell)));
        }, str_getcsv($lines[0], $delimiter, '"', ''));
        $heading = array_map(function ($cell) {
            return preg_replace('/\s+/', ' ', $cell);
        }, $heading);
        $email_col = self::column($heading, array('email', 'email address', 'e mail'));
        $name_col = self::column($heading, array('name', 'full name'));
        $first_col = self::column($heading, array('first name', 'given name', 'first'));
        $last_col = self::column($heading, array('last name', 'surname', 'family name', 'last'));

        if ($email_col < 0 || ($name_col < 0 && $first_col < 0)) {
            return array('The first row must name the columns, with Name and Email.', array(), array());
        }

        $people = array();
        $skipped = array();
        $seen = array();

        for ($i = 1; $i < count($lines); $i++) {
            $cells = str_getcsv($lines[$i], $delimiter, '"', '');
            $email = strtolower(trim((string) ($cells[$email_col] ?? '')));
            $name = $name_col >= 0
                ? (string) ($cells[$name_col] ?? '')
                : trim((string) ($cells[$first_col] ?? '').' '.($last_col >= 0 ? (string) ($cells[$last_col] ?? '') : ''));
            $name = mb_substr(trim(preg_replace('/\s+/', ' ', $name)), 0, 250);

            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 255) {
                $skipped[] = 'Row '.($i + 1).': no valid email.';
                continue;
            }

            if ($name === '') {
                $skipped[] = 'Row '.($i + 1).': no name.';
                continue;
            }

            if (isset($seen[$email])) {
                $skipped[] = 'Row '.($i + 1).': '.$email.' is in the file twice.';
                continue;
            }

            $seen[$email] = true;
            $people[] = array(
                'name' => $name,
                'email' => $email
            );
        }

        return array('', $people, $skipped);
    }

    private static function column(array $heading, array $names): int
    {
        foreach ($heading as $index => $cell) {
            if (in_array($cell, $names, true)) {
                return $index;
            }
        }

        return -1;
    }
}
