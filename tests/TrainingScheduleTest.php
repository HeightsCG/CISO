<?php
require_once ROOT.'/tests/lib/TrainingTestKit.php';

/**
 * Scheduler, monthly email and program endings. Each run makes its own
 * dedicated test firms ("Schedule Test Firm ..."), so nothing here touches the
 * seeded firm or any row that existed before; at the end the firms are
 * marked deleted so the real worker skips them. The clock is always passed
 * in, so 40 months are simulated in seconds.
 *
 * The 40 month simulation: programs of 5, 12 and 36 months under each ending
 * (Extend, Start Another Program with Launch Automatically and with Wait for
 * Review, Repeat, End), each with a learner enrolled before the start and a
 * late joiner enrolled in month 7, plus a 12 month program lengthened to 15
 * after launch, a paused program, paused and removed learners, a learner in
 * two programs and a module republished mid-program. The worker runs four
 * times a month (once before Send Time, three times after).
 */
if (!class_exists('TrainingScheduleFixture')) {
    class TrainingScheduleFixture
    {
        const ZONE = 'America/New_York';

        const SIM_START = '2027-02-01';

        const SIM_MONTHS = 40;

        const RUN_TIMES = array(
            '01 08:00',
            '01 09:30',
            '10 14:00',
            '25 23:00'
        );

        private static $sim = null;

        public static $firms = array();

        private static $db = null;

        private static $pm = null;

        private static $lm = null;

        public static function pm(): TrainingProgramsModel
        {
            if (self::$pm === null) {
                self::$pm = new TrainingProgramsModel();
            }

            return self::$pm;
        }

        public static function lm(): TrainingLearnersModel
        {
            if (self::$lm === null) {
                self::$lm = new TrainingLearnersModel();
            }

            return self::$lm;
        }

        public static function db(): TrainingModel
        {
            if (self::$db === null) {
                self::$db = new TrainingModel();
            }

            return self::$db;
        }

        public static function admin_id(): int
        {
            $rows = self::db()->select("SELECT user_id FROM user_accounts WHERE u_name = 'training-admin'");

            return count($rows) === 1 ? (int) $rows[0]['user_id'] : 1;
        }

        public static function make_firm(string $label): int
        {
            $m = self::db();
            $now = TrainingModel::now();
            $id = (int) $m->insert('companies', array(
                'parent_company_id' => 0,
                'company_name' => 'Schedule Test Firm '.$label.' '.substr(bin2hex(random_bytes(4)), 0, 8),
                'timezone' => self::ZONE,
                'brand_color' => '#2A7F62',
                'stripe_requirements' => '',
                'logo_path' => '',
                'email_domain' => 'example.com',
                'created_by' => 0,
                'updated_by' => 0,
                'date_created' => $now,
                'date_updated' => $now,
                'deleted' => 0
            ));
            self::$firms[] = $id;
            $m->ensure_firm_defaults($id);
            foreach (array(
                'reporting_contact' => 'security@example.com',
                'emergency_contact' => '555-0100',
                'due_window_days' => 14,
                'renewal_notice_days' => 30,
                'send_day' => 1,
                'send_time' => '09:00'
            ) as $key => $value) {
                $m->write_setting($id, 'Firm', 0, $key, $value, 0);
            }

            return $id;
        }

        public static function make_client(int $firm, string $name): int
        {
            $m = self::db();
            $now = TrainingModel::now();
            $id = (int) $m->insert('companies', array(
                'parent_company_id' => $firm,
                'company_name' => $name,
                'timezone' => self::ZONE,
                'stripe_requirements' => '',
                'logo_path' => '',
                'email_domain' => 'example.com',
                'created_by' => 0,
                'updated_by' => 0,
                'date_created' => $now,
                'date_updated' => $now,
                'deleted' => 0
            ));
            $m->set_client_training_enabled($firm, $id, true, 0);

            return $id;
        }

        /** One onboarding module and $count monthly modules, all published. Returns array(onboarding_id, monthly ids). */
        public static function make_modules(int $firm, int $count): array
        {
            $m = self::db();
            $type = $m->program_type_by_name($firm, 'Security Awareness');
            $type_id = $type !== null ? (int) $type['id'] : 0;
            $make = function (string $key, string $title, string $role) use ($m, $firm, $type_id) {
                $now = TrainingModel::now();
                $content = array(
                    'key' => $key,
                    'title' => $title,
                    'module_role' => $role,
                    'level' => 'Foundational',
                    'topics' => array(),
                    'standards' => array(),
                    'summary' => 'Schedule test module.',
                    'items' => array(
                        array(
                            'type' => 'text',
                            'title' => 'Read This',
                            'body' => 'Schedule test content for '.$title.'.'
                        )
                    )
                );
                $id = (int) $m->insert('training_modules', array(
                    'company_id' => $firm,
                    'module_key' => $key,
                    'program_type_id' => $type_id,
                    'title' => $title,
                    'module_role' => $role,
                    'module_level' => 'Foundational',
                    'topics' => '[]',
                    'standards' => '[]',
                    'summary' => 'Schedule test module.',
                    'module_status' => 'Draft',
                    'review_status' => 'Reviewed',
                    'draft_content' => json_encode($content),
                    'draft_version_number' => 1,
                    'created_by' => 0,
                    'updated_by' => 0,
                    'date_created' => $now,
                    'date_updated' => $now,
                    'deleted' => 0
                ));
                $m->publish_module($firm, $id, 0, 'Schedule test set-up');
                return $id;
            };
            $onboarding = $make('sched-onboarding', 'Sched Onboarding', 'onboarding');
            $monthly = array();

            for ($i = 1; $i <= $count; $i++) {
                $monthly[] = $make(sprintf('sched-m%03d', $i), sprintf('Sched Module %03d', $i), 'monthly');
            }

            return array($onboarding, $monthly);
        }

        /** A launched program (Scheduled until its start date) with onboarding, one module a month and optional certificate. */
        public static function make_program(int $firm, int $client_id, string $title, int $length, string $start, string $ending, string $mode, int $onboarding, array $modules, bool $certificate = false): int
        {
            $pm = self::pm();
            $m = $pm->training();
            $type = $m->program_type_by_name($firm, 'Security Awareness');
            $id = $pm->create_program($firm, 0, array(
                'client_id' => $client_id,
                'title' => $title,
                'program_type_id' => $type !== null ? (int) $type['id'] : 0,
                'start_date' => $start,
                'length_months' => $length,
                'onboarding_enabled' => 1
            ));
            $pm->add_slot($firm, $id, 0, 'Module', $onboarding, null, 1);

            for ($month = 1; $month <= $length; $month++) {
                $pm->add_slot($firm, $id, $month, 'Module', $modules[$month - 1], null, 1);
            }

            if ($certificate) {
                $pm->add_slot($firm, $id, $length, 'Certificate', null, null, 1, 'Annual Certificate');
            }

            $m->write_setting($firm, 'Program', $id, 'when_program_ends', $ending, 0);
            $m->write_setting($firm, 'Program', $id, 'renewal_without_review', $mode, 0);
            $program = $m->get_program($id, $firm);
            $ready = $pm->readiness($firm, $program);

            if (!$ready['ready']) {
                throw new RuntimeException('Test program not ready: '.implode(' ', $ready['blockers']));
            }

            $pm->launch($firm, $program, 0);

            return $id;
        }

        public static function make_learner(int $firm, int $client_id, string $first, string $last): int
        {
            $now = TrainingModel::now();

            return (int) self::db()->insert('training_learners', array(
                'company_id' => $firm,
                'client_id' => $client_id,
                'first_name' => $first,
                'last_name' => $last,
                'email' => strtolower($first.'.'.$last).'.'.substr(bin2hex(random_bytes(3)), 0, 6).'@example.com',
                'learner_status' => 'Active',
                'learner_source' => 'Manual',
                'created_by' => 0,
                'updated_by' => 0,
                'date_created' => $now,
                'date_updated' => $now
            ));
        }

        public static function enroll(int $firm, int $program_id, array $learner_ids): void
        {
            list($error, $enrolled) = self::lm()->enroll($firm, $program_id, $learner_ids, 0);

            if ($error !== '' || $enrolled !== count($learner_ids)) {
                throw new RuntimeException('Enroll failed: '.$error);
            }
        }

        public static function moment(string $ym, string $day_time): DateTimeImmutable
        {
            return new DateTimeImmutable($ym.'-'.$day_time, new DateTimeZone(self::ZONE));
        }

        public static function month_at(int $k): string
        {
            return substr(TrainingScheduler::add_months(self::SIM_START, $k), 0, 7);
        }

        /** Steps a learner took: one entry per (enrollment, month number) in assignment order. */
        public static function steps(int $firm, int $learner_id): array
        {
            $sql = "SELECT calendar_month, program_id, enrollment_id, cycle_number, month_number, COUNT(*) AS n, MIN(id) AS first_id
                    FROM training_assignments
                    WHERE company_id = :company_id and learner_id = :learner_id
                    GROUP BY calendar_month, program_id, enrollment_id, cycle_number, month_number
                    ORDER BY first_id";

            return self::db()->select($sql, array(
                'company_id' => $firm,
                'learner_id' => $learner_id
            ));
        }

        public static function emails(int $firm, int $learner_id): array
        {
            $sql = "SELECT * FROM training_email_log WHERE company_id = :company_id and learner_id = :learner_id ORDER BY calendar_month, id";
            $out = array();

            foreach (self::db()->select($sql, array(
                'company_id' => $firm,
                'learner_id' => $learner_id
            )) as $row) {
                $out[$row['calendar_month']][] = $row;
            }

            return $out;
        }

        public static function assignment(int $firm, int $id)
        {
            $rows = self::db()->select('SELECT * FROM training_assignments WHERE id = :id and company_id = :company_id', array(
                'id' => $id,
                'company_id' => $firm
            ));

            return count($rows) === 1 ? $rows[0] : null;
        }

        /** Builds the simulation firm and runs all 40 months once; later tests read the result. */
        public static function sim(): array
        {
            if (self::$sim !== null) {
                return self::$sim;
            }

            $firm = self::make_firm('Sim');
            list($onboarding, $modules) = self::make_modules($firm, 80);
            $pm = self::pm();
            $tm = $pm->training();
            $scheduler = new TrainingScheduler();
            $programs = array();
            $learners = array();
            $endings = array(
                'Extend' => array('Extend', 'Launch Automatically'),
                'SAP Auto' => array('Start Another Program', 'Launch Automatically'),
                'SAP Wait' => array('Start Another Program', 'Wait for Review'),
                'Repeat' => array('Repeat', 'Launch Automatically'),
                'End' => array('End', 'Launch Automatically')
            );

            foreach (array(5, 12, 36) as $length) {
                foreach ($endings as $label => $ending) {
                    $key = $label.' '.$length;
                    $programs[$key] = self::make_program($firm, 0, 'Sched '.$key, $length, self::SIM_START, $ending[0], $ending[1], $onboarding, $modules, $length === 12);
                    $learners[$key.' A'] = self::make_learner($firm, 0, 'Ann', str_replace(' ', '', $key));
                    $learners[$key.' B'] = self::make_learner($firm, 0, 'Ben', str_replace(' ', '', $key));
                    self::enroll($firm, $programs[$key], array($learners[$key.' A']));
                }
            }

            $programs['Lengthened'] = self::make_program($firm, 0, 'Sched Lengthened', 12, self::SIM_START, 'End', 'Launch Automatically', $onboarding, $modules);
            $learners['Lengthened A'] = self::make_learner($firm, 0, 'Lena', 'Lengthened');
            self::enroll($firm, $programs['Lengthened'], array($learners['Lengthened A']));
            $programs['Paused Program'] = self::make_program($firm, 0, 'Sched Paused Program', 5, self::SIM_START, 'End', 'Launch Automatically', $onboarding, $modules);
            $learners['Paused Program A'] = self::make_learner($firm, 0, 'Pat', 'PausedProgram');
            self::enroll($firm, $programs['Paused Program'], array($learners['Paused Program A']));
            $learners['Paused'] = self::make_learner($firm, 0, 'Paula', 'Paused');
            $learners['Removed'] = self::make_learner($firm, 0, 'Rémy', 'Removed');
            self::enroll($firm, $programs['Repeat 12'], array($learners['Paused'], $learners['Removed']));
            $learners['Multi'] = self::make_learner($firm, 0, 'Max', 'Multi');
            self::enroll($firm, $programs['Extend 12'], array($learners['Multi']));
            self::enroll($firm, $programs['End 36'], array($learners['Multi']));
            $republished = $modules[0];
            $learner_model = self::lm();
            $runs = array();
            $attention = array();
            $sap_launches = array();

            for ($k = 0; $k < self::SIM_MONTHS; $k++) {
                $ym = self::month_at($k);
                $before = self::moment($ym, '01 07:00');

                if ($k === 6) {
                    foreach ($programs as $key => $program_id) {
                        if (isset($learners[$key.' B'])) {
                            self::enroll($firm, $program_id, array($learners[$key.' B']));
                        }
                    }
                }
                if ($k === 2) {
                    $learner_model->set_status($firm, $learners['Paused'], 'Paused', '', 0);
                    $learner_model->set_status($firm, $learners['Removed'], 'Removed', 'Left the company', 0);
                    $pm->change_status($firm, $tm->get_program($programs['Paused Program'], $firm), 'pause', 0);
                }
                if ($k === 3) {
                    $module = $tm->get_module($republished, $firm);
                    $content = json_decode($module['draft_content'], true);
                    $content['items'][0]['body'] = 'Edited and republished in month 4.';
                    $tm->update('training_modules', array(
                        'draft_content' => json_encode($content),
                        'date_updated' => TrainingModel::now()
                    ), 'id = :mid and company_id = :mco', array(
                        'mid' => $republished,
                        'mco' => $firm
                    ));
                    $tm->publish_module($firm, $republished, 0, 'Edited mid-program');
                }
                if ($k === 4) {
                    $pm->change_status($firm, $tm->get_program($programs['Paused Program'], $firm), 'resume', 0);
                    $pm->apply_length($firm, $tm->get_program($programs['Lengthened'], $firm), 15, 0);
                    foreach (array(13, 14, 15) as $month) {
                        $pm->add_slot($firm, $programs['Lengthened'], $month, 'Module', $modules[$month + 40], null, 1);
                    }
                }
                if ($k === 5) {
                    $learner_model->set_status($firm, $learners['Paused'], 'Active', '', 0);
                }

                foreach ($tm->select("SELECT id FROM training_programs WHERE company_id = :c and renewal_state = 'Waiting' and deleted = 0", array(
                    'c' => $firm
                )) as $row) {
                    $values = $tm->settings_values($firm, (int) $row['id']);
                    if ($values['when_program_ends'] === 'Start Another Program' && $values['renewal_without_review'] === 'Wait for Review') {
                        $error = $scheduler->start_renewal($firm, (int) $row['id'], self::admin_id(), $before);
                        $sap_launches[] = array(
                            'k' => $k,
                            'program_id' => (int) $row['id'],
                            'error' => $error
                        );
                    }
                }

                foreach (self::RUN_TIMES as $index => $time) {
                    $result = $scheduler->run_firm($firm, self::moment($ym, $time));
                    $runs[$k][$index] = $result;
                }

                $attention[$k] = $scheduler->needs_attention($firm, self::moment($ym, '25 23:30'));
            }

            self::$sim = array(
                'firm' => $firm,
                'programs' => $programs,
                'learners' => $learners,
                'modules' => $modules,
                'onboarding' => $onboarding,
                'republished' => $republished,
                'runs' => $runs,
                'attention' => $attention,
                'sap_launches' => $sap_launches
            );

            return self::$sim;
        }

        /** Month index (0 = Feb 2027) of a YYYY-MM. */
        public static function k_of(string $ym): int
        {
            list($y, $m) = array_map('intval', explode('-', $ym));

            return ($y * 12 + $m - 1) - (2027 * 12 + 1);
        }

        /** Step list as k => month_number, failing on two steps in one month. */
        public static function step_map(array $steps): array
        {
            $out = array();

            foreach ($steps as $step) {
                $k = self::k_of($step['calendar_month']);
                if (isset($out[$k])) {
                    throw new RuntimeException('Two steps in '.$step['calendar_month']);
                }
                $out[$k] = (int) $step['month_number'];
            }

            return $out;
        }

        /** Within each enrollment, month numbers run 0 (optional), 1, 2, ... with no gap or repeat. */
        public static function assert_consecutive(array $steps, string $label): void
        {
            $by_enrollment = array();

            foreach ($steps as $step) {
                $by_enrollment[(int) $step['enrollment_id']][] = (int) $step['month_number'];
            }

            foreach ($by_enrollment as $enrollment_id => $months) {
                $expect = $months[0] === 0 ? 0 : 1;
                foreach ($months as $m) {
                    Assert::same($expect, $m, $label.' enrollment '.$enrollment_id.' month order');
                    $expect++;
                }
            }
        }

        public static function retire(): void
        {
            $m = self::db();

            foreach (self::$firms as $firm) {
                $m->update('companies', array(
                    'deleted' => 1
                ), 'id = :id and parent_company_id = 0', array(
                    'id' => $firm
                ));
            }
        }
    }
}

$ready = function (string $name): bool {
    return TrainingTestKit::db_ready($name);
};

return array(
    'add_months keeps the day where the month allows' => function () {
        Assert::same('2027-02-28', TrainingScheduler::add_months('2027-01-31', 1), 'line 467');
        Assert::same('2028-01-15', TrainingScheduler::add_months('2027-01-15', 12), 'line 468');
        Assert::same('2030-02-01', TrainingScheduler::add_months('2027-02-01', 36), 'line 469');
    },

    'nothing is live: email stays logged outside production' => function () {
        Assert::true(TrainingMailer::live_enabled() === false, 'live email must be off here');
    },

    'monthly run waits for send day and time in the firm timezone, runs once per month' => function () use ($ready) {
        if (!$ready('schedule basics')) {
            return;
        }
        $firm = TrainingScheduleFixture::make_firm('Basics');
        $tm = TrainingScheduleFixture::db();
        $tm->write_setting($firm, 'Firm', 0, 'send_day', 3, 0);
        $tm->write_setting($firm, 'Firm', 0, 'send_time', '10:15', 0);
        list($onboarding, $modules) = TrainingScheduleFixture::make_modules($firm, 4);
        $client = TrainingScheduleFixture::make_client($firm, 'Schedule Client Basics');
        $program = TrainingScheduleFixture::make_program($firm, $client, 'Sched Basics', 3, '2027-02-01', 'End', 'Launch Automatically', $onboarding, $modules);
        $a = TrainingScheduleFixture::make_learner($firm, $client, 'Alex', 'Basics');
        $b = TrainingScheduleFixture::make_learner($firm, $client, 'Blair', 'Basics');
        TrainingScheduleFixture::enroll($firm, $program, array($a, $b));
        $s = new TrainingScheduler();
        $zone = new DateTimeZone('America/New_York');

        $r = $s->run_firm($firm, new DateTimeImmutable('2027-02-03 10:14', $zone));
        Assert::same(0, $r['steps'], 'before send time nothing is assigned');
        Assert::same(1, $r['activated'], 'program activates on its start date');
        $r = $s->run_firm($firm, new DateTimeImmutable('2027-02-03 15:14', new DateTimeZone('UTC')));
        Assert::same(0, $r['steps'], '15:14 UTC is 10:14 in New York, still before Send Time');
        $r = $s->run_firm($firm, new DateTimeImmutable('2027-02-03 10:16', $zone));
        Assert::same(2, $r['steps'], 'due after Send Day and Send Time');
        $r = $s->run_firm($firm, new DateTimeImmutable('2027-02-03 10:17', $zone));
        Assert::same(0, $r['steps'], 'already done this month');

        $r = $s->run_firm($firm, new DateTimeImmutable('2027-03-20 09:00', $zone));
        Assert::same(2, $r['steps'], 'a late run in the month catches up');
        Assert::same(2, $r['emails'], 'one email each');
        for ($i = 0; $i < 3; $i++) {
            $r = $s->run_firm($firm, new DateTimeImmutable('2027-03-2'.$i.' 11:00', $zone));
            Assert::same(0, $r['steps'] + $r['emails'] + $r['assignments'], 'repeat runs change nothing');
        }
        $log = $tm->select('SELECT calendar_month, COUNT(*) AS n FROM training_email_log WHERE company_id = :c GROUP BY calendar_month ORDER BY calendar_month', array(
            'c' => $firm
        ));
        Assert::same(2, count($log), 'two months logged');
        Assert::same(2, (int) $log[0]['n'], 'line 514');
        Assert::same(2, (int) $log[1]['n'], 'line 515');
        $email = $tm->select('SELECT * FROM training_email_log WHERE company_id = :c and learner_id = :l ORDER BY id LIMIT 1', array(
            'c' => $firm,
            'l' => $a
        ))[0];
        Assert::same('Logged', $email['delivery_status'], 'line 520');
        Assert::same('Your February Training Is Ready', $email['subject'], 'line 521');
        Assert::true(strpos($email['body'], 'Hello Alex') !== false, 'first name filled');
        Assert::true(strpos($email['body'], '{{') === false, 'no placeholder left');
        Assert::true(strpos($email['body'], '#2A7F62') !== false, 'firm brand colour used');
    },

    'only one worker runs at a time' => function () use ($ready) {
        if (!$ready('schedule lock')) {
            return;
        }
        $holder = new TrainingScheduleModel();
        Assert::true($holder->acquire_lock(), 'first lock');
        $result = (new TrainingScheduler())->run(new DateTimeImmutable('2027-02-01 10:00'), 999999999);
        Assert::same('locked', $result['status'], 'second run refuses while the first holds the lock');
        $holder->release_lock();
        $result = (new TrainingScheduler())->run(new DateTimeImmutable('2027-02-01 10:00'), 999999999);
        Assert::same('ok', $result['status'], 'line 537');
    },

    'worker command line runs one firm at a simulated time' => function () use ($ready) {
        if (!$ready('schedule cli')) {
            return;
        }
        $firm = TrainingScheduleFixture::make_firm('Cli');
        list($onboarding, $modules) = TrainingScheduleFixture::make_modules($firm, 3);
        $program = TrainingScheduleFixture::make_program($firm, 0, 'Sched Cli', 2, '2027-05-01', 'End', 'Launch Automatically', $onboarding, $modules);
        $a = TrainingScheduleFixture::make_learner($firm, 0, 'Casey', 'Cli');
        TrainingScheduleFixture::enroll($firm, $program, array($a));
        $cmd = 'cd '.escapeshellarg(ROOT).' && APPLICATION_ENV='.escapeshellarg((string) getenv('APPLICATION_ENV')).' php bin/training-worker.php --now='.escapeshellarg('2027-05-01 18:00').' --firm='.$firm.' 2>&1';
        exec($cmd, $out, $code);
        Assert::same(0, $code, 'exit code: '.implode("\n", $out));
        Assert::true(strpos(implode("\n", $out), '"steps":1') !== false, 'one step: '.implode("\n", $out));
        $steps = TrainingScheduleFixture::steps($firm, $a);
        Assert::same(1, count($steps), 'line 554');
        Assert::same(0, (int) $steps[0]['month_number'], 'onboarding first');
        exec($cmd, $out2, $code2);
        Assert::same(0, $code2, 'line 557');
        Assert::same(1, count(TrainingScheduleFixture::steps($firm, $a)), 'running again adds nothing');
        exec('cd '.escapeshellarg(ROOT).' && APPLICATION_ENV='.escapeshellarg((string) getenv('APPLICATION_ENV')).' php bin/training-worker.php --now='.escapeshellarg('May 1').' 2>&1', $out3, $code3);
        Assert::same(2, $code3, 'a bad --now is refused');
        $runs = TrainingScheduleFixture::db()->select("SELECT run_status FROM training_job_runs WHERE job_name = 'training-worker' and run_key LIKE :k ORDER BY id DESC LIMIT 1", array(
            'k' => 'firm '.$firm.' %'
        ));
        Assert::same('Finished', $runs[0]['run_status'], 'run recorded');
    },

    'unpublished module is skipped, logged and shown in Needs Attention' => function () use ($ready) {
        if (!$ready('schedule unpublished')) {
            return;
        }
        $firm = TrainingScheduleFixture::make_firm('Unpublished');
        list($onboarding, $modules) = TrainingScheduleFixture::make_modules($firm, 4);
        $program = TrainingScheduleFixture::make_program($firm, 0, 'Sched Unpublished', 3, '2027-02-01', 'End', 'Launch Automatically', $onboarding, $modules);
        $a = TrainingScheduleFixture::make_learner($firm, 0, 'Uma', 'Unpublished');
        TrainingScheduleFixture::enroll($firm, $program, array($a));
        $tm = TrainingScheduleFixture::db();
        $s = new TrainingScheduler();
        $zone = new DateTimeZone('America/New_York');
        $s->run_firm($firm, new DateTimeImmutable('2027-02-01 10:00', $zone));
        $tm->update('training_modules', array(
            'module_status' => 'Draft'
        ), 'id = :id and company_id = :c', array(
            'id' => $modules[1],
            'c' => $firm
        ));
        $s->run_firm($firm, new DateTimeImmutable('2027-03-01 10:00', $zone));
        $items = $s->needs_attention($firm, new DateTimeImmutable('2027-03-02 10:00', $zone));
        $kinds = array_column($items, 'kind');
        Assert::true(in_array('unpublished', $kinds, true), 'upcoming unpublished month shows');
        $r = $s->run_firm($firm, new DateTimeImmutable('2027-04-01 10:00', $zone));
        Assert::same(1, $r['skipped_slots'], 'slot skipped');
        Assert::same(1, $r['steps'], 'the month still counts and nothing blocks');
        $steps = TrainingScheduleFixture::steps($firm, $a);
        Assert::same(2, count($steps), 'no assignment for the skipped month');
        $history = $tm->select("SELECT details FROM training_history WHERE company_id = :c and entity_id = :p and history_action = 'Slot Skipped'", array(
            'c' => $firm,
            'p' => $program
        ));
        Assert::same(1, count($history), 'skip written to history once');
        $items = $s->needs_attention($firm, new DateTimeImmutable('2027-04-02 10:00', $zone));
        Assert::true(in_array('unpublished', array_column($items, 'kind'), true), 'skipped month shows this month');
        $s->run_firm($firm, new DateTimeImmutable('2027-05-01 10:00', $zone));
        Assert::same(3, count(TrainingScheduleFixture::steps($firm, $a)), 'month 3 assigned after the skip');
    },

    'an Active program without a start date is left alone' => function () use ($ready) {
        if (!$ready('schedule no start')) {
            return;
        }
        $firm = TrainingScheduleFixture::make_firm('NoStart');
        $pm = TrainingScheduleFixture::pm();
        $id = $pm->create_program($firm, 0, array(
            'client_id' => 0,
            'title' => 'Sched No Start',
            'length_months' => 3
        ));
        $tm = TrainingScheduleFixture::db();
        $tm->write_setting($firm, 'Program', $id, 'when_program_ends', 'End', 0);
        $pm->update_program($firm, $id, array(
            'program_status' => 'Active'
        ), 0);
        $r = (new TrainingScheduler())->run_firm($firm, new DateTimeImmutable('2027-06-01 12:00'));
        Assert::same(0, $r['completed'], 'not completed');
        Assert::same('Active', $tm->get_program($id, $firm)['program_status'], 'still Active');
        Assert::same(0, count((new TrainingScheduler())->needs_attention($firm, new DateTimeImmutable('2027-06-01 12:00'))), 'nothing to attend to');
    },

    'simulation: three runs a month add nothing after the first, one email per learner per month' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        foreach ($sim['runs'] as $k => $runs) {
            Assert::same(0, $runs[0]['steps'] + $runs[0]['emails'], 'before Send Time nothing happens, month '.$k);
            Assert::true($runs[1]['steps'] > 0 && $runs[1]['emails'] > 0, 'first run after Send Time does the month, month '.$k);
            foreach (array(2, 3) as $i) {
                Assert::same(0, $runs[$i]['steps'] + $runs[$i]['emails'] + $runs[$i]['assignments'], 'run '.$i.' of month '.$k.' adds nothing');
            }
        }
        $m = TrainingScheduleFixture::db();
        $dupes = $m->select('SELECT learner_id, calendar_month, COUNT(*) AS n FROM training_email_log WHERE company_id = :c GROUP BY learner_id, calendar_month HAVING n > 1', array(
            'c' => $sim['firm']
        ));
        Assert::same(0, count($dupes), 'never two emails for one learner in one month');
        $emails = TrainingScheduleFixture::emails($sim['firm'], $sim['learners']['Extend 12 A']);
        Assert::same(40, count($emails), 'a learner active all 40 months gets exactly 40 emails');
        $statuses = $m->select('SELECT DISTINCT delivery_status FROM training_email_log WHERE company_id = :c', array(
            'c' => $sim['firm']
        ));
        Assert::same(1, count($statuses), 'line 628');
        Assert::same('Logged', $statuses[0]['delivery_status'], 'nothing delivered');
    },

    'simulation: Extend keeps every learner going for 5, 12 and 36 month programs' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $tm = TrainingScheduleFixture::db();
        foreach (array(5, 12, 36) as $length) {
            $a = TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['Extend '.$length.' A']);
            $map = TrainingScheduleFixture::step_map($a);
            Assert::same(40, count($map), 'Extend '.$length.' A: a step every month');
            foreach ($map as $k => $month) {
                Assert::same($k, $month, 'Extend '.$length.' A month '.$k);
            }
            Assert::same(1, count(array_unique(array_column($a, 'enrollment_id'))), 'one enrollment');
            $b = TrainingScheduleFixture::step_map(TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['Extend '.$length.' B']));
            Assert::same(34, count($b), 'late joiner from month 7 every month');
            foreach ($b as $k => $month) {
                Assert::same($k - 6, $month, 'Extend '.$length.' B starts at onboarding in month 7');
            }
            $program = $tm->get_program($sim['programs']['Extend '.$length], $sim['firm']);
            Assert::true((int) $program['length_months'] >= 40, 'Extend '.$length.' grew to '.$program['length_months']);
            Assert::same(0, (int) $program['length_months'] % $length, 'grows by its own length');
            $origins = $tm->select('SELECT COUNT(*) AS n, COUNT(DISTINCT module_id) AS d FROM training_program_slots WHERE program_id = :p and company_id = :c and deleted = 0 and month_number > 0 and slot_kind = :k', array(
                'p' => $program['id'],
                'c' => $sim['firm'],
                'k' => 'Module'
            ))[0];
            Assert::same((int) $origins['n'], (int) $origins['d'], 'extension months never repeat a module');
        }
    },

    'simulation: Start Another Program with Launch Automatically moves learners without a gap' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $tm = TrainingScheduleFixture::db();
        foreach (array(5, 12, 36) as $length) {
            $steps = TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['SAP Auto '.$length.' A']);
            $map = TrainingScheduleFixture::step_map($steps);
            Assert::same(40, count($map), 'SAP Auto '.$length.': a step every month');
            foreach ($map as $k => $month) {
                Assert::same($k === 0 ? 0 : (($k - 1) % $length) + 1, $month, 'SAP Auto '.$length.' month '.$k);
            }
            $programs = array_values(array_unique(array_column($steps, 'program_id')));
            Assert::same((int) floor(38 / $length) + 1, count($programs), 'SAP Auto '.$length.' program count');
            for ($i = 1; $i < count($programs); $i++) {
                $p = $tm->get_program((int) $programs[$i], $sim['firm']);
                Assert::same((int) $programs[$i - 1], (int) $p['previous_program_id'], 'renewal chain');
                $prev = $tm->get_program((int) $programs[$i - 1], $sim['firm']);
                Assert::same('Launched', $prev['renewal_state'], 'renewed program marked Launched');
            }
            $first = $tm->get_program($sim['programs']['SAP Auto '.$length], $sim['firm']);
            if ($length < 36) {
                Assert::same('Completed', $first['program_status'], 'finished program completes');
            }
            $b = TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['SAP Auto '.$length.' B']);
            TrainingScheduleFixture::step_map($b);
            TrainingScheduleFixture::assert_consecutive($b, 'SAP Auto '.$length.' B');
            Assert::same(34, count($b), 'late joiner never waits');
            Assert::same(0, (int) $b[0]['month_number'], 'late joiner starts at onboarding');
        }
    },

    'simulation: Start Another Program with Wait for Review waits until launched, with Needs Attention' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $tm = TrainingScheduleFixture::db();
        foreach (array(5, 12, 36) as $length) {
            $steps = TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['SAP Wait '.$length.' A']);
            $map = TrainingScheduleFixture::step_map($steps);
            TrainingScheduleFixture::assert_consecutive($steps, 'SAP Wait '.$length.' A');
            $gaps = array();
            for ($k = 0; $k <= max(array_keys($map)); $k++) {
                if (!isset($map[$k])) {
                    $gaps[] = $k;
                }
            }
            Assert::true(count($gaps) >= 1, 'SAP Wait '.$length.' waited at least once');
            $programs = array_values(array_unique(array_column($steps, 'program_id')));
            Assert::true(count($programs) >= 2, 'moved on once launched');
            foreach ($gaps as $g) {
                Assert::true(!in_array($g - 1, $gaps, true), 'each wait lasts one month (launched the next month), month '.$g);
                $waiting = array_filter($sim['attention'][$g], function ($item) {
                    return $item['kind'] === 'waiting';
                });
                Assert::true(count($waiting) > 0, 'Needs Attention shows the waiting renewal in month '.$g);
                $emails = TrainingScheduleFixture::emails($sim['firm'], $sim['learners']['SAP Wait '.$length.' A']);
                $month = TrainingScheduleFixture::month_at($g);
                Assert::true(isset($emails[$month]), 'waiting learner still hears about overdue work in '.$month);
                foreach (json_decode($emails[$month][0]['assignment_ids'], true) as $id) {
                    Assert::true(TrainingScheduleFixture::assignment($sim['firm'], (int) $id)['calendar_month'] < $month, 'only overdue items while waiting');
                }
            }
            $first = $tm->get_program((int) $programs[1], $sim['firm']);
            Assert::same((int) $programs[0], (int) $first['previous_program_id'], 'line 729');
            $b = TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['SAP Wait '.$length.' B']);
            TrainingScheduleFixture::step_map($b);
            TrainingScheduleFixture::assert_consecutive($b, 'SAP Wait '.$length.' B');
            Assert::same(6, TrainingScheduleFixture::k_of($b[0]['calendar_month']), 'late joiner starts in month 7');
        }
        foreach ($sim['sap_launches'] as $launch) {
            Assert::same('', $launch['error'], 'review launch worked');
        }
    },

    'simulation: Repeat starts a new cycle with separate records' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $tm = TrainingScheduleFixture::db();
        foreach (array(5, 12, 36) as $length) {
            $steps = TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['Repeat '.$length.' A']);
            $map = TrainingScheduleFixture::step_map($steps);
            Assert::same(40, count($map), 'Repeat '.$length.': a step every month');
            foreach ($steps as $step) {
                $k = TrainingScheduleFixture::k_of($step['calendar_month']);
                Assert::same($k === 0 ? 0 : (($k - 1) % $length) + 1, (int) $step['month_number'], 'Repeat '.$length.' month '.$k);
                Assert::same($k === 0 ? 1 : (int) floor(($k - 1) / $length) + 1, (int) $step['cycle_number'], 'Repeat '.$length.' cycle at '.$k);
            }
            $cycles = $tm->select('SELECT cycle_number, enrollment_status FROM training_enrollments WHERE company_id = :c and learner_id = :l ORDER BY cycle_number', array(
                'c' => $sim['firm'],
                'l' => $sim['learners']['Repeat '.$length.' A']
            ));
            Assert::same((int) floor(38 / $length) + 1, count($cycles), 'one enrollment per cycle');
            foreach ($cycles as $i => $cycle) {
                Assert::same($i === count($cycles) - 1 ? 'Active' : 'Completed', $cycle['enrollment_status'], 'old cycles completed');
            }
            Assert::same(1, count(array_filter($steps, function ($s) {
                return (int) $s['month_number'] === 0;
            })), 'onboarding only once');
            Assert::same(1, count(array_unique(array_column($steps, 'program_id'))), 'same program');
        }
    },

    'simulation: End completes learners and the program, late joiners finish their own months' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $tm = TrainingScheduleFixture::db();
        foreach (array(5, 12, 36) as $length) {
            $a = TrainingScheduleFixture::step_map(TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['End '.$length.' A']));
            Assert::same(range(0, min($length, 39)), array_values($a), 'End '.$length.' A takes onboarding and every month once');
            Assert::same(range(0, min($length, 39)), array_keys($a), 'End '.$length.' A one a month from the start');
            $emails = TrainingScheduleFixture::emails($sim['firm'], $sim['learners']['End '.$length.' A']);
            foreach (array_keys($emails) as $month) {
                Assert::true(TrainingScheduleFixture::k_of($month) <= $length, 'no email after the end, '.$month);
            }
            $b = TrainingScheduleFixture::step_map(TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['End '.$length.' B']));
            Assert::same(range(0, min($length, 33)), array_values($b), 'End '.$length.' B late joiner');
            Assert::same(6, min(array_keys($b)), 'late joiner starts in month 7');
            $program = $tm->get_program($sim['programs']['End '.$length], $sim['firm']);
            Assert::same($length < 36 ? 'Completed' : 'Active', $program['program_status'], 'End '.$length.' program status');
            $enrollment = $tm->select('SELECT enrollment_status, end_action_taken FROM training_enrollments WHERE company_id = :c and learner_id = :l', array(
                'c' => $sim['firm'],
                'l' => $sim['learners']['End '.$length.' A']
            ));
            Assert::same(1, count($enrollment), 'line 793');
            Assert::same($length < 39 ? 'Completed' : 'Active', $enrollment[0]['enrollment_status'], 'line 794');
        }
    },

    'simulation: a program lengthened after launch keeps learners going to the new end' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $a = TrainingScheduleFixture::step_map(TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['Lengthened A']));
        Assert::same(range(0, 15), array_values($a), 'months 0 to 15');
        Assert::same(range(0, 15), array_keys($a), 'one a month');
    },

    'simulation: paused and removed learners and paused programs get nothing' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $paused = TrainingScheduleFixture::step_map(TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['Paused']));
        foreach (array(2, 3, 4) as $k) {
            Assert::true(!isset($paused[$k]), 'no step while paused, month '.$k);
        }
        Assert::same(1, $paused[1], 'line 817');
        Assert::same(2, $paused[5], 'continues where it stopped');
        $emails = TrainingScheduleFixture::emails($sim['firm'], $sim['learners']['Paused']);
        foreach (array(2, 3, 4) as $k) {
            Assert::true(!isset($emails[TrainingScheduleFixture::month_at($k)]), 'no email while paused, month '.$k);
        }
        $removed = TrainingScheduleFixture::step_map(TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['Removed']));
        Assert::same(array(0, 1), array_keys($removed), 'nothing after removal');
        Assert::same(array('2027-02', '2027-03'), array_keys(TrainingScheduleFixture::emails($sim['firm'], $sim['learners']['Removed'])), 'no email after removal');
        $program = TrainingScheduleFixture::step_map(TrainingScheduleFixture::steps($sim['firm'], $sim['learners']['Paused Program A']));
        Assert::true(!isset($program[2]) && !isset($program[3]), 'paused program assigns nothing');
        Assert::same(2, $program[4], 'resumed program continues');
    },

    'simulation: a republished module never changes versions already assigned' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $tm = TrainingScheduleFixture::db();
        $rows = $tm->select('SELECT a.calendar_month, a.module_version_id, v.version_number FROM training_assignments a JOIN training_module_versions v ON v.id = a.module_version_id WHERE a.company_id = :c and a.module_id = :m ORDER BY a.id', array(
            'c' => $sim['firm'],
            'm' => $sim['republished']
        ));
        Assert::true(count($rows) > 10, 'module was assigned many times');
        $versions = array();
        foreach ($rows as $row) {
            $expect = $row['calendar_month'] < '2027-05' ? 1 : 2;
            Assert::same($expect, (int) $row['version_number'], 'version for '.$row['calendar_month']);
            $versions[(int) $row['module_version_id']] = true;
        }
        Assert::same(2, count($versions), 'two versions in use side by side');
    },

    'simulation: overdue work stays open, appears in the next email and in the app, and does not block' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $learner = $sim['learners']['End 12 A'];
        $emails = TrainingScheduleFixture::emails($sim['firm'], $learner);
        $april = json_decode($emails['2027-04'][0]['assignment_ids'], true);
        $months = array();
        foreach ($april as $id) {
            $months[TrainingScheduleFixture::assignment($sim['firm'], (int) $id)['calendar_month']] = true;
        }
        Assert::same(array('2027-02', '2027-03', '2027-04'), array_keys($months), 'April email lists February and March as overdue');
        Assert::true(strpos($emails['2027-04'][0]['body'], 'Overdue since') !== false, 'overdue marked in the email');
        $listed = TrainingScheduleFixture::lm()->learner_assignments($sim['firm'], $learner);
        $open = array_filter($listed, function ($row) {
            return $row['calendar_month'] === '2027-02' && $row['assignment_status'] === 'Assigned' && $row['due_at'] < '2027-04-01';
        });
        Assert::true(count($open) > 0, 'February work still open in the learner record after its due date');
    },

    'simulation: one email covers all of a learner\'s programs and every link opens the right assignment' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $emails = TrainingScheduleFixture::emails($sim['firm'], $sim['learners']['Multi']);
        Assert::same(40, count($emails), 'one a month');
        $first = $emails['2027-02'][0];
        $programs = array();
        foreach (json_decode($first['assignment_ids'], true) as $id) {
            $row = TrainingScheduleFixture::assignment($sim['firm'], (int) $id);
            Assert::same($sim['learners']['Multi'], (int) $row['learner_id'], 'line 883');
            $programs[(int) $row['program_id']] = true;
        }
        Assert::same(2, count($programs), 'both programs in one email');
        $m = TrainingScheduleFixture::db();
        $checked = 0;
        foreach ($m->select('SELECT * FROM training_email_log WHERE company_id = :c ORDER BY id', array(
            'c' => $sim['firm']
        )) as $email) {
            preg_match_all('#/training/take/id/(\d+)#', $email['body'], $found);
            $links = array_map('intval', $found[1]);
            $expected = array();
            foreach (json_decode($email['assignment_ids'], true) as $id) {
                $row = TrainingScheduleFixture::assignment($sim['firm'], (int) $id);
                Assert::same((int) $email['learner_id'], (int) $row['learner_id'], 'item belongs to the learner');
                if ($row['assignment_kind'] !== 'Certificate') {
                    $expected[] = (int) $id;
                }
            }
            sort($links);
            sort($expected);
            Assert::same($expected, $links, 'links match the listed assignments');
            Assert::true(strpos($email['body'], TrainingMailer::app_url().'/training/take/id/') !== false || count($expected) === 0, 'absolute links to the app');
            $checked++;
        }
        Assert::true($checked > 500, 'checked '.$checked.' emails');
    },

    'simulation: certificate slots create certificate assignments' => function () use ($ready) {
        if (!$ready('schedule sim')) {
            return;
        }
        $sim = TrainingScheduleFixture::sim();
        $rows = TrainingScheduleFixture::db()->select("SELECT month_number, module_version_id FROM training_assignments WHERE company_id = :c and learner_id = :l and assignment_kind = 'Certificate'", array(
            'c' => $sim['firm'],
            'l' => $sim['learners']['End 12 A']
        ));
        Assert::same(1, count($rows), 'line 920');
        Assert::same(12, (int) $rows[0]['month_number'], 'line 921');
    },

    'turning a client off stops new work and email; existing work stays; stored email has no password link' => function () use ($ready) {
        if (!$ready('schedule client off')) {
            return;
        }
        $firm = TrainingScheduleFixture::make_firm('Client Off');
        $tm = TrainingScheduleFixture::db();
        list($onboarding, $modules) = TrainingScheduleFixture::make_modules($firm, 4);
        $client = TrainingScheduleFixture::make_client($firm, 'Schedule Client Off');
        $program = TrainingScheduleFixture::make_program($firm, $client, 'Sched Client Off', 3, '2027-02-01', 'End', 'Launch Automatically', $onboarding, $modules);
        list($error, $a) = TrainingScheduleFixture::lm()->save_learner($firm, $client, 0, array(
            'first_name' => 'Casey',
            'last_name' => 'Off',
            'email' => 'casey.off.'.bin2hex(random_bytes(3)).'@example.com',
            'department' => '',
            'job_title' => '',
            'manager_learner_id' => 0,
            'is_manager' => false
        ), 'Manual', 0);
        Assert::same('', $error, 'learner with a sign-in made');
        TrainingScheduleFixture::enroll($firm, $program, array($a));
        $s = new TrainingScheduler();
        $zone = new DateTimeZone('America/New_York');

        $r = $s->run_firm($firm, new DateTimeImmutable('2027-02-02 12:00', $zone));
        Assert::same(1, $r['steps'], 'client on: month assigned');
        Assert::same(1, $r['emails'], 'client on: email logged');
        $email = $tm->select('SELECT body FROM training_email_log WHERE company_id = :c and learner_id = :l', array(
            'c' => $firm,
            'l' => $a
        ))[0];
        Assert::true(strpos($email['body'], '[Set Password Link]') !== false, 'stored email names the link');
        Assert::true(strpos($email['body'], '/account/reset/token/') === false, 'stored email holds no set-password token');
        $before = count(TrainingScheduleFixture::steps($firm, $a));

        $tm->set_client_training_enabled($firm, $client, false, 0);
        $r = $s->run_firm($firm, new DateTimeImmutable('2027-03-02 12:00', $zone));
        Assert::same(0, $r['steps'] + $r['assignments'] + $r['emails'], 'client off: nothing new, no email');
        Assert::same($before, count(TrainingScheduleFixture::steps($firm, $a)), 'existing work kept');
        Assert::true(!isset(TrainingScheduleFixture::emails($firm, $a)['2027-03']), 'no March email');

        $tm->set_client_training_enabled($firm, $client, true, 0);
        $r = $s->run_firm($firm, new DateTimeImmutable('2027-03-03 12:00', $zone));
        Assert::same(1, $r['steps'], 'client on again: continues');
    },

    'test firms are retired so the real worker skips them' => function () use ($ready) {
        if (!$ready('schedule retire')) {
            return;
        }
        TrainingScheduleFixture::retire();
        $firms = (new TrainingScheduleModel())->firms_with_programs();
        foreach (TrainingScheduleFixture::$firms as $firm) {
            Assert::true(!in_array($firm, $firms, true), 'firm '.$firm.' skipped');
        }
    }
);
