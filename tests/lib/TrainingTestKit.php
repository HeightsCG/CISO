<?php
/**
 * Shared set-up for Training tests. Loads app classes on demand. Database
 * tests call TrainingTestKit::db_ready() and return early (counted as
 * passed, with a skip note) when APPLICATION_ENV is not set or is
 * production, or when the database does not have the Training tables yet.
 * Each database test makes its own firm and client with fake example.com
 * people and removes all of it afterwards (TrainingTestKit::cleanup).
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
    private static $skipped = array();

    private static $firms = array();

    public static function db_ready(string $test): bool
    {
        $env = (string) getenv('APPLICATION_ENV');
        $reason = '';

        if ($env === '' || $env === 'production') {
            $reason = 'no development database';
        } elseif (!TrainingModel::schema_ready()) {
            $reason = 'Training tables not installed';
        }

        if ($reason === '') {
            return true;
        }

        if (!isset(self::$skipped[$test])) {
            self::$skipped[$test] = true;
            fwrite(STDERR, 'SKIP ('.$reason.') '.$test."\n");
        }

        return false;
    }

    private static function db(): Database
    {
        return new Database();
    }

    private static function new_company(string $name, int $parent): int
    {
        $db = self::db();
        $q = $db->prepare("INSERT INTO companies (company_name, parent_company_id, email_domain, logo_path, stripe_requirements, created_by, updated_by, date_created, date_updated, deleted)
                           VALUES (:n, :p, '', '', '', 0, 0, NOW(), NOW(), 0)");
        $q->execute(array(
            'n' => $name,
            'p' => $parent
        ));

        return (int) $db->lastInsertId();
    }

    /** A new test firm with one client. Returns array(firm id, client id). */
    public static function firm_with_client(): array
    {
        $tag = bin2hex(random_bytes(4));
        $firm = self::new_company('Example Training Test Firm '.$tag, 0);
        $client = self::new_company('Example Training Test Client '.$tag, $firm);
        self::$firms[] = $firm;

        return array($firm, $client);
    }

    /** A Published module with a stored video and two questions. */
    public static function published_module(int $firm, string $title): int
    {
        $library = new TrainingLibraryModel();
        $module_id = $library->create_module($firm, $title, '', 0);
        $library->save_question($firm, $module_id, 1, 'What do you do with a strange link?', array(
            'Report it',
            'Click it'
        ), 0, 'Reporting stops the attack early.');
        $library->save_question($firm, $module_id, 2, 'Who may ask for your password?', array(
            'Anyone from IT',
            'Nobody'
        ), 1, 'Nobody ever needs your password.');
        $library->set_video($firm, $module_id, 'training/'.$firm.'/videos/test-'.$module_id.'.mp4', 'test.mp4', 'video/mp4', 1024, 0);
        $library->set_status($firm, $module_id, 'Published', 0);

        return $module_id;
    }

    /** Removes every row the tests made. */
    public static function cleanup(): void
    {
        $db = self::db();

        foreach (self::$firms as $firm) {
            foreach (array(
                'training_answers',
                'training_email_log',
                'training_phish_targets',
                'training_phish_tests',
                'training_phish_assignments',
                'training_phish_campaign_months',
                'training_phish_campaigns',
                'training_phish_templates',
                'training_sends',
                'training_people',
                'training_directory_connections',
                'training_client_programs',
                'training_program_months',
                'training_programs',
                'training_questions',
                'training_modules',
                'training_settings'
            ) as $table) {
                try {
                    $db->prepare('DELETE FROM '.$table.' WHERE company_id = :f')->execute(array(
                        'f' => $firm
                    ));
                } catch (Throwable $e) {
                    continue;
                }
            }
            $db->prepare('DELETE FROM companies WHERE id = :f or parent_company_id = :p')->execute(array(
                'f' => $firm,
                'p' => $firm
            ));
        }

        self::$firms = array();
    }
}
