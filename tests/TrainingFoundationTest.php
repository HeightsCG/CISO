<?php
require_once ROOT.'/tests/lib/TrainingTestKit.php';

return array(
    'settings validate whole numbers within range' => function () {
        Assert::same(array(true, 85), TrainingSettings::validate('passing_score', '85'), 'valid score');
        Assert::same(false, TrainingSettings::validate('passing_score', '185')[0], 'over range');
        Assert::same(false, TrainingSettings::validate('passing_score', '8.5')[0], 'not whole');
        Assert::same(false, TrainingSettings::validate('nope', '1')[0], 'unknown key');
    },
    'settings validate choices, times and lists' => function () {
        Assert::same(true, TrainingSettings::validate('when_program_ends', 'Repeat')[0], 'ending');
        Assert::same(false, TrainingSettings::validate('when_program_ends', 'Forever')[0], 'bad ending');
        Assert::same(true, TrainingSettings::validate('send_time', '09:30')[0], 'time');
        Assert::same(false, TrainingSettings::validate('send_time', '25:00')[0], 'bad time');
        Assert::same(array(true, array('A', 'B')), TrainingSettings::validate('policies', "A\n\nB\nA"), 'list trimmed and unique');
    },
    'every setting named in the brief has a definition and a starting value' => function () {
        $keys = array('passing_score', 'due_window_days', 'retake_limit', 'reporting_contact', 'emergency_contact', 'standards', 'record_retention_months', 'policies', 'email_subject', 'email_message', 'send_day', 'send_time', 'when_program_ends', 'renewal_notice_days', 'renewal_without_review', 'removal_review_limit');
        $defs = TrainingSettings::definitions();
        foreach ($keys as $key) {
            Assert::true(isset($defs[$key]), 'missing '.$key);
            Assert::true(TrainingSettings::validate($key, $defs[$key]['default'])[0], 'default invalid '.$key);
        }
    },
    'merge fields fill known values and flag empty ones' => function () {
        $out = TrainingModel::fill_merge_fields('Tell {{REPORTING_CONTACT}} at {{COMPANY_NAME}} {{OTHER}}', array(
            'REPORTING_CONTACT' => '',
            'COMPANY_NAME' => 'Acme'
        ));
        Assert::same('Tell [Reporting Contact Not Set] at Acme {{OTHER}}', $out[0], 'filled');
        Assert::same(array('REPORTING_CONTACT'), $out[1], 'missing list');
    },
    'learner role is confined to learner pages and learn_ actions' => function () {
        Assert::true(TrainingAccess::is_learner_page('myAction'), 'my');
        Assert::true(!TrainingAccess::is_learner_page('libraryAction'), 'library');
        Assert::true(TrainingAccess::is_learner_api('learn_save_progressAction'), 'learn_');
        Assert::true(!TrainingAccess::is_learner_api('training_settings_saveAction'), 'training_');
        $src = file_get_contents(ROOT.'/app/Bootstrap.php');
        Assert::true(strpos($src, '$this->enforce_learner_scope($c, $m);') !== false, 'gate is called');
    },
    'learners are not counted as seats nor listed as staff' => function () {
        $src = file_get_contents(ROOT.'/app/models/UsersModel.php');
        Assert::same(3, substr_count($src, 'TrainingAccess::LEARNER_ROLE_ID'), 'three exclusions');
    },
    'migration only adds' => function () {
        if (!is_file(ROOT.'/sql/2026-12-21-training.sql')) {
            return;
        }
        $sql = file_get_contents(ROOT.'/sql/2026-12-21-training.sql');
        $code = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*(\r?\n|$)/', $code) as $statement) {
            Assert::true(!preg_match('/^\s*(DROP|TRUNCATE|RENAME|ALTER|DELETE|UPDATE|REPLACE)\b/i', $statement), 'destructive statement: '.substr(trim($statement), 0, 60));
        }
    },
    'later training migrations only change training tables' => function () {
        foreach (glob(ROOT.'/sql/2026-12-21-training-*.sql') as $file) {
            $code = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
            foreach (preg_split('/;\s*(\r?\n|$)/', $code) as $statement) {
                if (trim($statement) === '') {
                    continue;
                }
                Assert::true((bool) preg_match('/^\s*(ALTER TABLE|UPDATE|CREATE TABLE IF NOT EXISTS)\s+training_/i', $statement), basename($file).': '.substr(trim($statement), 0, 60));
            }
        }
    },
    'encryption round trip when configured' => function () {
        if (!TrainingTestKit::db_ready('encryption round trip') || !TrainingCrypto::configured()) {
            return;
        }
        $stored = TrainingCrypto::encrypt('secret-token');
        Assert::true(strpos($stored, 'secret-token') === false, 'not plain');
        Assert::same('secret-token', TrainingCrypto::decrypt($stored), 'round trip');
    },
    'settings resolve firm then template then program' => function () {
        if (!TrainingTestKit::db_ready('settings resolve')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $m = new TrainingModel();
        $now = TrainingModel::now();
        $tpl = (int) $m->insert('training_programs', array(
            'company_id' => $firm,
            'client_id' => 0,
            'program_kind' => 'Template',
            'title' => 'Settings Test Template',
            'length_months' => 3,
            'date_created' => $now,
            'date_updated' => $now
        ));
        $prog = (int) $m->insert('training_programs', array(
            'company_id' => $firm,
            'client_id' => TrainingTestKit::client_id('Gamma'),
            'program_kind' => 'Program',
            'title' => 'Settings Test Program',
            'length_months' => 3,
            'source_program_id' => $tpl,
            'date_created' => $now,
            'date_updated' => $now
        ));
        $m->write_setting($firm, 'Template', $tpl, 'retake_limit', 7, 0);
        $m->write_setting($firm, 'Program', $prog, 'due_window_days', 9, 0);
        $r = $m->resolve_settings($firm, $prog);
        Assert::same(7, $r['retake_limit']['value'], 'template value');
        Assert::same('Template', $r['retake_limit']['level'], 'template level');
        Assert::same(9, $r['due_window_days']['value'], 'program value');
        Assert::same('Firm', $r['passing_score']['level'], 'firm level');
        Assert::same(null, $m->get_program($prog, $firm + 999999), 'other firm cannot read');
        $m->update('training_programs', array('deleted' => 1), 'id in (:a, :b)', array('a' => $tpl, 'b' => $prog));
    }
);
