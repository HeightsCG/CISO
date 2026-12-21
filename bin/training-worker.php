<?php
/**
 * Training schedule worker (TrainingScheduler). Command line only, with
 * APPLICATION_ENV set as for the web app. Safe to run every few minutes:
 * every step is keyed by calendar month, and a database lock stops two runs
 * overlapping (the second exits at once).
 *   php bin/training-worker.php                      run now for every firm
 *   php bin/training-worker.php --firm=ID            one firm only
 *   php bin/training-worker.php --now="YYYY-MM-DD HH:MM"
 *                                                    simulate that moment (server timezone)
 * A real-clock run (no --now) also syncs each Connected directory connection
 * once a day (TrainingDirectorySync); a failed sync is logged and never stops
 * the schedule. Simulated runs never sync.
 * Exit codes: 0 done, 1 not CLI, 2 bad environment or options, 3 another run
 * is going, 4 the run failed.
 */
if (php_sapi_name() !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
chdir($root);

if (is_file($root.'/vendor/autoload.php')) {
    require_once $root.'/vendor/autoload.php';
}

spl_autoload_register(function ($class) use ($root) {
    foreach (array(
        $root.'/app/models/'.$class.'.php',
        $root.'/app/'.$class.'.php',
        $root.'/libs/Classes/'.$class.'.php'
    ) as $source) {
        if (file_exists($source)) {
            require_once $source;
            return;
        }
    }
});

if ((string) getenv('APPLICATION_ENV') === '') {
    fwrite(STDERR, "[training-worker] APPLICATION_ENV is not set\n");
    exit(2);
}

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$config = Main::get_config();
date_default_timezone_set($config['global']['timezone'] ?? 'UTC');

$options = getopt('', array(
    'now:',
    'firm:'
));
$now = new DateTimeImmutable('now');

if (isset($options['now'])) {
    $given = DateTimeImmutable::createFromFormat('Y-m-d H:i', (string) $options['now']);
    if ($given === false || $given->format('Y-m-d H:i') !== (string) $options['now']) {
        fwrite(STDERR, "[training-worker] --now must look like \"2027-01-01 09:30\"\n");
        exit(2);
    }
    $now = $given;
}

$firm = 0;

if (isset($options['firm'])) {
    if (!ctype_digit((string) $options['firm']) || (int) $options['firm'] <= 0) {
        fwrite(STDERR, "[training-worker] --firm must be a firm id\n");
        exit(2);
    }
    $firm = (int) $options['firm'];
}

try {
    $result = (new TrainingScheduler())->run($now, $firm);
} catch (Throwable $e) {
    error_log('[training-worker] '.$e->getMessage().' at '.$e->getFile().':'.$e->getLine());
    fwrite(STDERR, "[training-worker] failed: ".$e->getMessage()."\n");
    exit(4);
}

if (!isset($options['now']) && $result['status'] !== 'locked' && class_exists('TrainingDirectorySync')) {
    $synced = 0;
    $day_start = (new DateTimeImmutable('today'))->format('Y-m-d H:i:s');

    try {
        $connections = (new TrainingScheduleModel())->connections_due($day_start);
    } catch (Throwable $e) {
        $connections = array();
        error_log('[training-worker] directory list failed: '.$e->getMessage());
    }

    $sync = count($connections) > 0 ? new TrainingDirectorySync() : null;

    foreach ($connections as $connection) {
        if ($firm > 0 && (int) $connection['company_id'] !== $firm) {
            continue;
        }
        try {
            $sync->run((int) $connection['company_id'], (int) $connection['id'], 0);
            $synced++;
        } catch (Throwable $e) {
            error_log('[training-worker] directory sync '.(int) $connection['id'].' failed: '.$e->getMessage());
        }
    }

    $result['directory_syncs'] = $synced;
}

echo '[training-worker] '.$now->format('Y-m-d H:i').' '.json_encode($result)."\n";
exit($result['status'] === 'locked' ? 3 : 0);
