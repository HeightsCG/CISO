<?php
/**
 * Shared set-up for Training tests. Loads app classes on demand. Tests that
 * need the database call TrainingTestKit::db_ready() and return early (count
 * as passed, printing a skip note) when APPLICATION_ENV is not set or is
 * production, so the suite still runs where there is no development database.
 * Database tests only use the seeded test firm (bin/training-seed.php).
 */
if (!defined('TRAINING_TEST_KIT')) {
    define('TRAINING_TEST_KIT', 1);
    ini_set('memory_limit', '512M');

    spl_autoload_register(function ($class) {
        foreach (array(
            ROOT.'/app/models/'.$class.'.php',
            ROOT.'/app/controllers/'.$class.'.php',
            ROOT.'/app/'.$class.'.php',
            ROOT.'/libs/Classes/'.$class.'.php'
        ) as $source) {
            if (file_exists($source)) {
                require_once $source;
                return;
            }
        }
    });

    if (is_file(ROOT.'/vendor/autoload.php')) {
        require_once ROOT.'/vendor/autoload.php';
    }
}

class TrainingTestKit
{
    const FIRM_NAME = 'Example Training Firm';

    private static $skipped = array();

    /** True when the dev site answers. */
    public static function site_up(): bool
    {
        $parts = parse_url(Main::get_base_domain());
        $host = (string) ($parts['host'] ?? '');

        if ($host === '') {
            return false;
        }

        try {
            $socket = @fsockopen($host, (int) ($parts['port'] ?? 80), $errno, $errstr, 1);
        } catch (Throwable $e) {
            return false;
        }

        if ($socket === false) {
            return false;
        }

        fclose($socket);

        return true;
    }

    public static function db_ready(string $test): bool
    {
        $env = (string) getenv('APPLICATION_ENV');

        if ($env === '' || $env === 'production') {
            if (!isset(self::$skipped[$test])) {
                self::$skipped[$test] = true;
                fwrite(STDERR, "SKIP (no development database) ".$test."\n");
            }
            return false;
        }

        return true;
    }

    public static function firm_id(): int
    {
        $db = new Database();
        $q = $db->prepare('SELECT id FROM companies WHERE company_name = :n and parent_company_id = 0 and deleted = 0');
        $q->execute(array(
            'n' => self::FIRM_NAME
        ));
        $id = (int) $q->fetchColumn();

        if ($id === 0) {
            throw new RuntimeException('Run APPLICATION_ENV=development php bin/training-seed.php first.');
        }

        return $id;
    }

    public static function client_id(string $suffix): int
    {
        $db = new Database();
        $q = $db->prepare('SELECT id FROM companies WHERE company_name = :n and parent_company_id = :p and deleted = 0');
        $q->execute(array(
            'n' => 'Example Client '.$suffix,
            'p' => self::firm_id()
        ));

        return (int) $q->fetchColumn();
    }
}
