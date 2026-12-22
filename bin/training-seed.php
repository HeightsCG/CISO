<?php
/**
 * Creates a self-contained test firm for the Training section, with three
 * clients and one sign-in for each role, all on example.com. It only adds
 * rows, never changes or removes existing ones, and running it again reuses
 * what is already there. Refuses to run in production.
 *   APPLICATION_ENV=development php bin/training-seed.php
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

$env = (string) getenv('APPLICATION_ENV');

if ($env === '' || $env === 'production') {
    fwrite(STDERR, "Refusing to run: APPLICATION_ENV must be set and not production.\n");
    exit(2);
}

const SEED_PASSWORD = 'TrainTest2026x';
const FIRM_NAME = 'Example Training Firm';

$db = new Database();
$now = date('Y-m-d H:i:s');

$one = function (string $sql, array $params) use ($db) {
    $q = $db->prepare($sql);
    $q->execute($params);
    $row = $q->fetch(PDO::FETCH_ASSOC);

    return $row === false ? null : $row;
};

$insert = function (string $table, array $data) use ($db) {
    $cols = array_keys($data);
    $sql = 'INSERT INTO '.$table.' ('.implode(', ', $cols).') VALUES (:'.implode(', :', $cols).')';
    $q = $db->prepare($sql);
    $q->execute($data);

    return (int) $db->lastInsertId();
};

$company = function (string $name, int $parent) use ($one, $insert, $now) {
    $row = $one('SELECT id FROM companies WHERE company_name = :n and parent_company_id = :p and deleted = 0', array(
        'n' => $name,
        'p' => $parent
    ));

    if ($row !== null) {
        return (int) $row['id'];
    }

    return $insert('companies', array(
        'parent_company_id' => $parent,
        'company_name' => $name,
        'timezone' => 'America/New_York',
        'stripe_requirements' => '',
        'logo_path' => '',
        'email_domain' => 'example.com',
        'created_by' => 0,
        'updated_by' => 0,
        'date_created' => $now,
        'date_updated' => $now,
        'deleted' => 0
    ));
};

$user = function (string $username, int $company_id, int $role_id, string $type, string $first, string $last) use ($one, $insert, $now) {
    $email = $username.'@example.com';
    $row = $one('SELECT user_id FROM user_accounts WHERE u_name = :u', array(
        'u' => $username
    ));

    if ($row !== null) {
        return (int) $row['user_id'];
    }

    return $insert('user_accounts', array(
        'company_id' => $company_id,
        'role_id' => $role_id,
        'user_type' => $type,
        'u_name' => $username,
        'p_word' => password_hash(SEED_PASSWORD, PASSWORD_DEFAULT),
        'user_email' => $email,
        'first_name' => $first,
        'last_name' => $last,
        'reset_pw' => 0,
        'user_status' => 'Active',
        'global_admin' => 0,
        'created_by' => 0,
        'updated_by' => 0,
        'date_created' => $now,
        'date_updated' => $now,
        'deleted' => 0,
        'password_changed_at' => $now
    ));
};

$learner = function (int $firm, int $client, int $user_id, string $first, string $last, string $email, int $is_manager) use ($one, $insert, $now) {
    $row = $one('SELECT id FROM training_learners WHERE company_id = :c and client_id = :cl and email = :e', array(
        'c' => $firm,
        'cl' => $client,
        'e' => $email
    ));

    if ($row !== null) {
        return (int) $row['id'];
    }

    return $insert('training_learners', array(
        'company_id' => $firm,
        'client_id' => $client,
        'user_id' => $user_id > 0 ? $user_id : null,
        'first_name' => $first,
        'last_name' => $last,
        'email' => $email,
        'department' => 'Operations',
        'job_title' => $is_manager ? 'Operations Manager' : 'Coordinator',
        'is_manager' => $is_manager,
        'learner_source' => 'Manual',
        'learner_status' => 'Active',
        'created_by' => 0,
        'updated_by' => 0,
        'date_created' => $now,
        'date_updated' => $now
    ));
};

$firm = $company(FIRM_NAME, 0);
$alpha = $company('Example Client Alpha', $firm);
$beta = $company('Example Client Beta', $firm);
$gamma = $company('Example Client Gamma', $firm);

$accounts = array(
    array('training-admin', $firm, TrainingAccess::ADMIN_ROLE_ID, 'staff', 'Avery', 'Admin', 'Firm Admin'),
    array('training-staff', $firm, 2, 'staff', 'Sam', 'Staff', 'Firm Staff (Manager role)'),
    array('training-client', $alpha, TrainingAccess::CLIENT_ROLE_ID, 'portal', 'Casey', 'Client', 'Client portal user, Alpha'),
    array('training-learner', $firm, TrainingAccess::LEARNER_ROLE_ID, 'staff', 'Lee', 'Learner', 'Learner, Alpha'),
    array('training-manager', $firm, TrainingAccess::LEARNER_ROLE_ID, 'staff', 'Morgan', 'Manager', 'Learner and team manager, Alpha'),
    array('training-team', $firm, TrainingAccess::LEARNER_ROLE_ID, 'staff', 'Taylor', 'Team', 'Learner on the firm own team')
);

$ids = array();

foreach ($accounts as $a) {
    $ids[$a[0]] = $user($a[0], $a[1], $a[2], $a[3], $a[4], $a[5]);
}

$manager_learner = $learner($firm, $alpha, $ids['training-manager'], 'Morgan', 'Manager', 'training-manager@example.com', 1);
$learner_id = $learner($firm, $alpha, $ids['training-learner'], 'Lee', 'Learner', 'training-learner@example.com', 0);
$db->prepare('UPDATE training_learners SET manager_learner_id = :m WHERE id = :id and manager_learner_id IS NULL')->execute(array(
    'm' => $manager_learner,
    'id' => $learner_id
));
$learner($firm, 0, $ids['training-team'], 'Taylor', 'Team', 'training-team@example.com', 0);
$learner($firm, 0, $ids['training-admin'], 'Avery', 'Admin', 'training-admin@example.com', 0);

$model = new TrainingModel();
$model->ensure_firm_defaults($firm);

foreach (array($alpha, $beta, $gamma) as $client_id) {
    if (!$model->client_training_enabled($firm, $client_id)) {
        $model->set_client_training_enabled($firm, $client_id, true, 0);
    }
}

echo "Firm: ".FIRM_NAME." (id $firm). Clients: Alpha $alpha, Beta $beta, Gamma $gamma.\n";
echo "Password for every account: ".SEED_PASSWORD."\n";

foreach ($accounts as $a) {
    printf("  %-18s %s (user %d)\n", $a[0], $a[6], $ids[$a[0]]);
}
