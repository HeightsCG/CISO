<?php
require_once ROOT.'/tests/lib/TrainingTestKit.php';

if (!class_exists('LearnersTestKit')) {
    /**
     * Fixtures for the learner tests: a published test module, a program for
     * client Alpha, Lee enrolled, and fresh assignments. Earlier runs' test
     * programs are archived and their open assignments cancelled (both
     * mutable), so Lee's My Training does not fill up. Nothing is deleted.
     */
    class LearnersTestKit
    {
        const HELPER = '/Users/danielglauber/ciso-training-build/thttp.py';

        public static function content(): array
        {
            return array(
                'key' => 'learners-test',
                'title' => 'Learners Test Module',
                'program_type' => 'Security Awareness',
                'module_role' => 'monthly',
                'topics' => array('phishing'),
                'level' => 'Foundational',
                'standards' => array(),
                'summary' => 'Test module.',
                'goal' => 'Spot a phishing email at {{COMPANY_NAME}}.',
                'estimated_minutes' => 10,
                'review_status' => 'Reviewed',
                'items' => array(
                    array('type' => 'lesson', 'title' => 'What Phishing Is', 'required' => true, 'body' => "Phishing at {{COMPANY_NAME}}.\n\n- Check the sender\n- Hover links"),
                    array('type' => 'lesson', 'title' => 'Reporting', 'required' => true, 'body' => 'Report to {{REPORTING_CONTACT}}.'),
                    array('type' => 'exercise', 'exercise_type' => 'checklist', 'title' => 'Checklist', 'required' => true, 'instructions' => 'Tick each.', 'data' => array('items' => array('One', 'Two'))),
                    array('type' => 'exercise', 'exercise_type' => 'sorting', 'title' => 'Sort', 'required' => true, 'instructions' => 'Sort.', 'data' => array('categories' => array('Safe', 'Suspicious'), 'cards' => array(
                        array('text' => 'Urgent wire', 'category' => 'Suspicious', 'explanation' => 'Pressure.'),
                        array('text' => 'Team lunch', 'category' => 'Safe', 'explanation' => 'Normal.')
                    ))),
                    array('type' => 'exercise', 'exercise_type' => 'choose_response', 'title' => 'Choose', 'required' => true, 'instructions' => 'Pick.', 'data' => array('scenario' => 'A call asks for a code.', 'options' => array(
                        array('text' => 'Give it', 'best' => false, 'feedback' => 'No.'),
                        array('text' => 'Hang up and report', 'best' => true, 'feedback' => 'Yes.')
                    ))),
                    array('type' => 'exercise', 'exercise_type' => 'branching', 'title' => 'Scenario', 'required' => true, 'instructions' => 'Walk it.', 'data' => array('start' => 'n1', 'nodes' => array(
                        'n1' => array('text' => 'An email arrives.', 'choices' => array(
                            array('text' => 'Click', 'next' => 'n3', 'feedback' => 'Risky.'),
                            array('text' => 'Report', 'next' => 'n2', 'feedback' => 'Good.')
                        )),
                        'n2' => array('text' => 'Reported.', 'end' => true, 'outcome' => 'good'),
                        'n3' => array('text' => 'Infected.', 'end' => true, 'outcome' => 'poor')
                    ))),
                    array('type' => 'exercise', 'exercise_type' => 'written', 'title' => 'Write', 'required' => true, 'instructions' => 'Explain.', 'data' => array('prompt' => 'Why report?', 'guidance' => 'Be brief.', 'min_words' => 5)),
                    array('type' => 'exercise', 'exercise_type' => 'upload', 'title' => 'Upload', 'required' => false, 'instructions' => 'Upload a screenshot.', 'data' => array('prompt' => 'Screenshot.', 'accept' => array('png', 'pdf'), 'max_mb' => 1)),
                    array('type' => 'quiz', 'title' => 'Knowledge Check', 'required' => true, 'questions' => array(
                        array('prompt' => 'Q1', 'choices' => array(array('text' => 'A', 'correct' => true), array('text' => 'B', 'correct' => false), array('text' => 'C', 'correct' => false)), 'explanation' => 'E1', 'lesson' => 1),
                        array('prompt' => 'Q2', 'choices' => array(array('text' => 'A', 'correct' => false), array('text' => 'B', 'correct' => true), array('text' => 'C', 'correct' => false)), 'explanation' => 'E2', 'lesson' => 2),
                        array('prompt' => 'Q3', 'choices' => array(array('text' => 'A', 'correct' => false), array('text' => 'B', 'correct' => false), array('text' => 'C', 'correct' => true)), 'explanation' => 'E3', 'lesson' => 1),
                        array('prompt' => 'Q4', 'choices' => array(array('text' => 'A', 'correct' => true), array('text' => 'B', 'correct' => false), array('text' => 'C', 'correct' => false), array('text' => 'D', 'correct' => false)), 'explanation' => 'E4', 'lesson' => 2)
                    )),
                    array('type' => 'signoff', 'title' => 'Acceptable Use', 'required' => true, 'policy_text' => 'I will follow the policy of {{COMPANY_NAME}}.')
                )
            );
        }

        public static function db(): TrainingModel
        {
            return new TrainingModel();
        }

        public static function one(string $sql, array $params)
        {
            $rows = self::db()->select($sql, $params);

            return count($rows) > 0 ? $rows[0] : null;
        }

        public static function count(string $sql, array $params): int
        {
            return (int) self::one($sql, $params)['n'];
        }

        public static function lee(): array
        {
            return self::one("SELECT * FROM training_learners WHERE company_id = :c and client_id = :cl and email = 'training-learner@example.com'", array(
                'c' => TrainingTestKit::firm_id(),
                'cl' => TrainingTestKit::client_id('Alpha')
            ));
        }

        /** Builds the module, program, enrollment and $count assignments. Returns ids. */
        public static function setup(int $count): array
        {
            $firm = TrainingTestKit::firm_id();
            $alpha = TrainingTestKit::client_id('Alpha');
            $m = self::db();
            $now = TrainingModel::now();
            $m->sql("UPDATE training_assignments SET assignment_status = 'Cancelled', date_updated = :now
                     WHERE company_id = :c and assignment_status <> 'Completed'
                       and program_id IN (SELECT id FROM training_programs WHERE company_id = :c2 and title = 'Learners Test Program')", array(
                'now' => $now,
                'c' => $firm,
                'c2' => $firm
            ));
            $m->sql("UPDATE training_programs SET program_status = 'Archived', date_updated = :now WHERE company_id = :c and title = 'Learners Test Program'", array(
                'now' => $now,
                'c' => $firm
            ));
            $lee = self::lee();
            $m->sql("UPDATE training_learners SET learner_status = 'Active', removed_at = NULL WHERE id = :id", array(
                'id' => (int) $lee['id']
            ));
            $content = self::content();
            $key = 'learners-test-'.bin2hex(random_bytes(4));
            $content['key'] = $key;
            $module_id = (int) $m->insert('training_modules', array(
                'company_id' => $firm,
                'module_key' => $key,
                'program_type_id' => 0,
                'title' => 'Learners Test Module',
                'module_role' => 'monthly',
                'module_level' => 'Foundational',
                'topics' => '["phishing"]',
                'standards' => '[]',
                'summary' => 'Test module.',
                'module_status' => 'Draft',
                'review_status' => 'Reviewed',
                'draft_content' => json_encode($content),
                'date_created' => $now,
                'date_updated' => $now
            ));
            $version_id = $m->publish_module($firm, $module_id, 0, 'learners test');
            $program_id = (int) $m->insert('training_programs', array(
                'company_id' => $firm,
                'client_id' => $alpha,
                'program_kind' => 'Program',
                'title' => 'Learners Test Program',
                'length_months' => 12,
                'program_status' => 'Active',
                'date_created' => $now,
                'date_updated' => $now
            ));
            $m->write_setting($firm, 'Program', $program_id, 'retake_limit', 1, 0);
            $m->write_setting($firm, 'Program', $program_id, 'passing_score', 75, 0);
            $model = new TrainingLearnersModel();
            $enrolled = $model->enroll($firm, $program_id, array((int) $lee['id']), 0);
            $enrollment = self::one('SELECT id FROM training_enrollments WHERE program_id = :p and learner_id = :l', array(
                'p' => $program_id,
                'l' => (int) $lee['id']
            ));
            $assignments = array();

            for ($i = 0; $i < $count; $i++) {
                $slot_id = (int) $m->insert('training_program_slots', array(
                    'company_id' => $firm,
                    'program_id' => $program_id,
                    'month_number' => $i + 1,
                    'slot_order' => 0,
                    'slot_kind' => 'Module',
                    'module_id' => $module_id,
                    'is_required' => 1,
                    'date_created' => $now,
                    'date_updated' => $now
                ));
                $assignments[] = (int) $m->insert('training_assignments', array(
                    'company_id' => $firm,
                    'client_id' => $alpha,
                    'program_id' => $program_id,
                    'enrollment_id' => (int) $enrollment['id'],
                    'learner_id' => (int) $lee['id'],
                    'slot_id' => $slot_id,
                    'module_id' => $module_id,
                    'module_version_id' => $version_id,
                    'assignment_kind' => 'Module',
                    'cycle_number' => 1,
                    'month_number' => $i + 1,
                    'calendar_month' => date('Y-m'),
                    'assigned_at' => $now,
                    'due_at' => date('Y-m-d H:i:s', strtotime('+30 days')),
                    'assignment_status' => 'Assigned',
                    'date_updated' => $now
                ));
            }

            return array(
                'firm' => $firm,
                'alpha' => $alpha,
                'module_id' => $module_id,
                'version_id' => $version_id,
                'program_id' => $program_id,
                'enrolled' => $enrolled,
                'learner_id' => (int) $lee['id'],
                'assignments' => $assignments
            );
        }

        public static function server_up(): bool
        {
            $socket = @fsockopen('localhost', 8093, $errno, $errstr, 1);

            if ($socket === false) {
                fwrite(STDERR, "SKIP (dev server on :8093 not running) learner HTTP tests\n");
                return false;
            }

            fclose($socket);

            return is_file(self::HELPER);
        }

        /** Runs a Python script with thttp.py importable; the script prints one JSON object. */
        public static function python(string $script, array $input): array
        {
            $dir = sys_get_temp_dir().'/learners-test-'.bin2hex(random_bytes(4));
            mkdir($dir, 0700);
            $file = $dir.'/drive.py';
            file_put_contents($file, "import sys, json\nsys.path.insert(0, '/Users/danielglauber/ciso-training-build')\nfrom thttp import Client\nINPUT = json.loads(open(sys.argv[1]).read())\nOUT = {}\n".$script."\nprint(json.dumps(OUT))\n");
            file_put_contents($dir.'/input.json', json_encode($input));
            $output = shell_exec('python3 '.escapeshellarg($file).' '.escapeshellarg($dir.'/input.json').' 2>&1');
            @unlink($file);
            @unlink($dir.'/input.json');
            @rmdir($dir);
            $result = json_decode(trim((string) $output), true);

            if (!is_array($result)) {
                throw new RuntimeException('python driver failed: '.substr((string) $output, -1500));
            }

            return $result;
        }

        public static function png(): string
        {
            $file = sys_get_temp_dir().'/learners-test-shot.png';
            file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

            return $file;
        }
    }
}

return array(
    'player strips every answer from what the browser sees' => function () {
        $module = LearnersTestKit::content();
        $json = json_encode(TrainingPlayer::client_items($module));
        foreach (array('"correct"', '"best"', '"category"', '"explanation"', '"outcome"', '"feedback"', '"next"') as $secret) {
            Assert::true(strpos($json, $secret) === false, 'client items leak '.$secret);
        }
        $order = TrainingPlayer::shuffle_order($module['items'][8]);
        $questions = json_encode(TrainingPlayer::client_questions($module['items'][8], $order));
        Assert::true(strpos($questions, 'correct') === false && strpos($questions, 'E1') === false, 'questions leak answers');
    },
    'quiz order shuffles and stays a full permutation' => function () {
        $quiz = LearnersTestKit::content()['items'][8];
        $seen = array();
        for ($i = 0; $i < 30; $i++) {
            $order = TrainingPlayer::shuffle_order($quiz);
            Assert::true(TrainingPlayer::valid_order($quiz, $order), 'order is a permutation');
            $seen[json_encode($order)] = true;
        }
        Assert::true(count($seen) > 1, 'two attempts differ in order at least sometimes');
        Assert::true(!TrainingPlayer::valid_order($quiz, array(array('q' => 0, 'c' => array(0, 1, 2)))), 'partial order rejected');
    },
    'quiz scored on the server with related lessons for misses' => function () {
        $module = LearnersTestKit::content();
        $quiz = $module['items'][8];
        $positions = TrainingPlayer::lesson_positions($module);
        $right = TrainingPlayer::score_quiz($quiz, array('0' => 0, '1' => 1, '2' => 2, '3' => 0), 75, $positions, $module);
        Assert::same(100.0, (float) $right['score'], 'all right');
        Assert::true($right['passed'], 'passes');
        $wrong = TrainingPlayer::score_quiz($quiz, array('0' => 1, '1' => 0, '2' => 2, '3' => 0), 75, $positions, $module);
        Assert::same(50.0, (float) $wrong['score'], 'half');
        Assert::true(!$wrong['passed'], 'fails');
        Assert::same(array(0, 1), array_column($wrong['lessons'], 'index'), 'both lessons to review');
        Assert::same(null, TrainingPlayer::score_quiz($quiz, array('0' => 0), 75, $positions, $module), 'unanswered refused');
        Assert::same(null, TrainingPlayer::score_quiz($quiz, array('0' => 9, '1' => 0, '2' => 0, '3' => 0), 75, $positions, $module), 'unknown choice refused');
    },
    'exercises are checked on the server' => function () {
        $items = LearnersTestKit::content()['items'];
        Assert::true(TrainingPlayer::check_exercise($items[2], array('checked' => array(0)))[0] !== '', 'checklist needs every tick');
        Assert::true(TrainingPlayer::check_exercise($items[2], array('checked' => array(0, 1)))[1], 'checklist done');
        $sort = TrainingPlayer::check_exercise($items[3], array('answers' => array('Safe', 'Safe')));
        Assert::same('1 of 2 Correct', $sort[2], 'sorting scored');
        Assert::true(TrainingPlayer::check_exercise($items[3], array('answers' => array('Safe', 'Nope')))[0] !== '', 'unknown category refused');
        Assert::true(TrainingPlayer::check_exercise($items[4], array('choice' => 1))[3]['best'], 'best response');
        $mid = TrainingPlayer::check_exercise($items[5], array('path' => array(0)));
        Assert::true($mid[1] && $mid[2] === 'Poor Outcome', 'branch poor end');
        Assert::true(TrainingPlayer::check_exercise($items[5], array('path' => array(5)))[0] !== '', 'bad branch refused');
        Assert::true(TrainingPlayer::check_exercise($items[6], array('text' => 'too short'))[0] !== '', 'min words');
        Assert::true(TrainingPlayer::check_exercise($items[6], array('text' => 'one two three four five six'))[1], 'written ok');
    },
    'csv output guard and parsing' => function () {
        Assert::same("'=HYPERLINK(1)", TrainingLearnersModel::csv_safe('=HYPERLINK(1)'), 'formula guarded');
        Assert::same("'@x", TrainingLearnersModel::csv_safe('@x'), 'at guarded');
        Assert::same('plain', TrainingLearnersModel::csv_safe('plain'), 'plain kept');
        list($error, $rows) = TrainingLearnersModel::parse_csv("first_name,last_name,email\nA,B,a@example.com\n\n");
        Assert::same('', $error, 'parsed');
        Assert::same(1, count($rows), 'blank lines skipped');
        Assert::true(TrainingLearnersModel::parse_csv("name,mail\nA,B")[0] !== '', 'bad header refused');
    },
    'learners added by hand link or create accounts and refuse other firms' => function () {
        if (!TrainingTestKit::db_ready('learners by hand')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $alpha = TrainingTestKit::client_id('Alpha');
        $beta = TrainingTestKit::client_id('Beta');
        $model = new TrainingLearnersModel();
        $email = 'lt-hand-'.bin2hex(random_bytes(3)).'@example.com';
        $fields = array('first_name' => 'Hand', 'last_name' => 'Added', 'email' => $email, 'department' => 'Finance', 'job_title' => 'Clerk', 'manager_learner_id' => 0, 'is_manager' => false);
        list($error, $id, $invite, $created) = $model->save_learner($firm, $alpha, 0, $fields, 'Manual', 0);
        Assert::same('', $error, 'added');
        Assert::true($created && strlen($invite) === 64, 'new account gets an invite token');
        $account = LearnersTestKit::one('SELECT user_id, role_id, user_type, company_id, reset_pw, reset_token FROM user_accounts WHERE u_name = :u', array('u' => $email));
        Assert::same(TrainingAccess::LEARNER_ROLE_ID, (int) $account['role_id'], 'learner role');
        Assert::same('staff', $account['user_type'], 'staff type');
        Assert::same($firm, (int) $account['company_id'], 'firm account');
        Assert::same(1, (int) $account['reset_pw'], 'must set password');
        Assert::same(hash('sha256', $invite), $account['reset_token'], 'token stored hashed');
        Assert::true(LearnersTestKit::count("SELECT COUNT(*) n FROM training_history WHERE entity_type = 'learner' and entity_id = :id and history_action = 'Invite Created'", array('id' => $id)) === 1, 'invite recorded');
        list($error, $again) = $model->save_learner($firm, $alpha, 0, $fields, 'Manual', 0);
        Assert::same($id, $again, 'same email updates, not duplicates');
        list($error, $portal_id) = $model->save_learner($firm, $alpha, 0, array_merge($fields, array('email' => 'training-client@example.com', 'first_name' => 'Casey', 'last_name' => 'Client')), 'Manual', 0);
        Assert::same('', $error, 'portal contact of same client linked');
        $client_user = LearnersTestKit::one("SELECT user_id FROM user_accounts WHERE u_name = 'training-client'", array());
        Assert::same((int) $client_user['user_id'], (int) $model->get_learner($portal_id, $firm)['user_id'], 'linked to portal account');
        list($error) = $model->save_learner($firm, $beta, 0, array_merge($fields, array('email' => 'training-client@example.com')), 'Manual', 0);
        Assert::true(strpos($error, 'different client') !== false, 'portal contact of another client refused');
        $outsider = LearnersTestKit::one('SELECT user_email FROM user_accounts WHERE deleted = 0 and user_type = :t and company_id <> :c and user_email <> :e LIMIT 1', array('t' => 'staff', 'c' => $firm, 'e' => ''));
        if ($outsider !== null) {
            list($error) = $model->save_learner($firm, $alpha, 0, array_merge($fields, array('email' => $outsider['user_email'])), 'Manual', 0);
            Assert::true(strpos($error, 'outside your firm') !== false, 'other firm refused: '.$error);
        }
        Assert::same(null, $model->get_learner($id, $firm + 100000), 'another firm cannot read the learner');
        Assert::same(0, count($model->list_learners($firm + 100000, $alpha)), 'another firm lists nothing');
    },
    'a new set-password link after the password is set needs a firm admin and a reason' => function () {
        if (!TrainingTestKit::db_ready('learner invite guard')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $alpha = TrainingTestKit::client_id('Alpha');
        $model = new TrainingLearnersModel();
        $email = 'lt-invite-'.bin2hex(random_bytes(3)).'@example.com';
        $fields = array('first_name' => 'Ivy', 'last_name' => 'Invite', 'email' => $email, 'department' => '', 'job_title' => '', 'manager_learner_id' => 0, 'is_manager' => false);
        list($error, $id) = $model->save_learner($firm, $alpha, 0, $fields, 'Manual', 0);
        Assert::same('', $error, 'added');
        list($error, $raw) = $model->new_invite($firm, $id, false, '', 0);
        Assert::true($error === '' && strlen($raw) === 64, 'staff may resend while the password is not set');
        $user_id = (int) $model->get_learner($id, $firm)['user_id'];
        LearnersTestKit::db()->update('user_accounts', array('reset_pw' => 0, 'reset_token' => null), 'user_id = :uid', array('uid' => $user_id));

        list($error, $raw) = $model->new_invite($firm, $id, false, 'Lost access', 0);
        Assert::true($error !== '' && $raw === '', 'staff refused once a password is set');
        Assert::same(null, LearnersTestKit::one('SELECT reset_token FROM user_accounts WHERE user_id = :u', array('u' => $user_id))['reset_token'], 'no token issued');
        Assert::same('', $model->issue_invite_token($firm, $user_id, false, 0), 'model refuses a token for a set password');
        list($error) = $model->new_invite($firm, $id, true, '  ', 0);
        Assert::true(strpos($error, 'reason') !== false, 'admin needs a reason');
        list($error, $raw) = $model->new_invite($firm, $id, true, 'Learner lost their phone', 0);
        Assert::true($error === '' && strlen($raw) === 64, 'admin with a reason gets a link');
        $history = LearnersTestKit::one("SELECT details FROM training_history WHERE entity_type = 'learner' and entity_id = :id and history_action = 'Invite Created' ORDER BY id DESC LIMIT 1", array('id' => $id));
        $details = json_decode($history['details'], true);
        Assert::same('Learner lost their phone', $details['reason'] ?? '', 'reason kept in history');
        Assert::true(strpos($history['details'], $raw) === false, 'token not in history');

        list($error, $url) = (new TrainingMailer())->invite($firm, $id, true, 'Second request', 0);
        Assert::same('', $error, 'mailer invite');
        $mail = LearnersTestKit::one("SELECT details FROM training_history WHERE entity_type = 'learner' and entity_id = :id and history_action LIKE 'Invite Email%' ORDER BY id DESC LIMIT 1", array('id' => $id));
        Assert::true(strpos($mail['details'], '/account/reset/token/') === false && strpos($mail['details'], '"body"') === false, 'invite email history holds no body or link');
        Assert::same('[Set Password Link]', TrainingMailer::redact($url, $url), 'redact replaces the link');
    },
    'csv preview writes nothing, flags rows, and re-import updates' => function () {
        if (!TrainingTestKit::db_ready('csv import')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $gamma = TrainingTestKit::client_id('Gamma');
        $model = new TrainingLearnersModel();
        $tag = bin2hex(random_bytes(3));
        $csv = "first_name,last_name,email,department,job_title,manager_email,is_manager\n"
            ."Mia,Boss,lt-boss-$tag@example.com,Ops,Lead,,yes\n"
            ."Ned,Worker,lt-work-$tag@example.com,Ops,Clerk,lt-boss-$tag@example.com,\n"
            ."Bad,Email,not-an-email,Ops,Clerk,,\n"
            .",Missing,,Ops,Clerk,,\n"
            ."Dup,Row,lt-work-$tag@example.com,Ops,Clerk,,\n"
            ."Odd,Manager,lt-odd-$tag@example.com,Ops,Clerk,nobody-$tag@example.com,\n";
        list($error, $rows) = TrainingLearnersModel::parse_csv($csv);
        Assert::same('', $error, 'parsed');
        $before = LearnersTestKit::count('SELECT COUNT(*) n FROM training_learners WHERE company_id = :c', array('c' => $firm));
        $users_before = LearnersTestKit::count('SELECT COUNT(*) n FROM user_accounts', array());
        $preview = $model->preview_csv($firm, $gamma, $rows);
        Assert::same($before, LearnersTestKit::count('SELECT COUNT(*) n FROM training_learners WHERE company_id = :c', array('c' => $firm)), 'preview wrote no learners');
        Assert::same($users_before, LearnersTestKit::count('SELECT COUNT(*) n FROM user_accounts', array()), 'preview wrote no accounts');
        Assert::same(array('Add', 'Add', 'Skip', 'Skip', 'Skip', 'Skip'), array_column($preview, 'action'), 'actions');
        Assert::true(strpos(implode(' ', $preview[2]['errors']), 'not valid') !== false, 'invalid email');
        Assert::true(strpos(implode(' ', $preview[3]['errors']), 'missing') !== false, 'missing email');
        Assert::true(strpos(implode(' ', $preview[4]['errors']), 'Duplicate') !== false, 'duplicate in file');
        Assert::true(strpos(implode(' ', $preview[5]['errors']), 'Manager') !== false, 'bad manager');
        $result = $model->apply_csv($firm, $gamma, $rows, 0);
        Assert::same(2, $result['added'], 'two added');
        Assert::same(4, $result['skipped'], 'four skipped');
        Assert::same(2, count($result['invites']), 'invite links for new accounts');
        $boss = $model->learner_by_email($firm, $gamma, "lt-boss-$tag@example.com");
        $worker = $model->learner_by_email($firm, $gamma, "lt-work-$tag@example.com");
        Assert::same(1, (int) $boss['is_manager'], 'is_manager read');
        Assert::same((int) $boss['id'], (int) $worker['manager_learner_id'], 'manager linked');
        $again = $model->preview_csv($firm, $gamma, $rows);
        Assert::same('Update', $again[0]['action'], 'existing will update');
        $rows[0]['department'] = 'Finance';
        $second = $model->apply_csv($firm, $gamma, $rows, 0);
        Assert::same(0, $second['added'], 're-import adds nobody');
        Assert::same(2, $second['updated'], 're-import updates');
        Assert::same(1, LearnersTestKit::count('SELECT COUNT(*) n FROM training_learners WHERE company_id = :c and email = :e', array('c' => $firm, 'e' => "lt-boss-$tag@example.com")), 'no duplicate');
        Assert::same('Finance', $model->learner_by_email($firm, $gamma, "lt-boss-$tag@example.com")['department'], 'updated value');
    },
    'pause, resume and remove keep records and follow the account' => function () {
        if (!TrainingTestKit::db_ready('status')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $alpha = TrainingTestKit::client_id('Alpha');
        $model = new TrainingLearnersModel();
        $email = 'lt-status-'.bin2hex(random_bytes(3)).'@example.com';
        list($error, $id) = $model->save_learner($firm, $alpha, 0, array('first_name' => 'Sta', 'last_name' => 'Tus', 'email' => $email, 'department' => '', 'job_title' => '', 'manager_learner_id' => 0, 'is_manager' => false), 'Manual', 0);
        Assert::same('', $model->set_status($firm, $id, 'Paused', '', 0), 'paused');
        Assert::same('', $model->set_status($firm, $id, 'Removed', 'Left the company', 0), 'removed');
        $row = $model->get_learner($id, $firm);
        Assert::same('Removed', $row['learner_status'], 'record kept as Removed');
        Assert::same('Disabled', $row['account_status'], 'learner account disabled');
        Assert::same('', $model->set_status($firm, $id, 'Active', '', 0), 'resumed');
        Assert::same('Active', $model->get_learner($id, $firm)['account_status'], 'account back on');
        Assert::true($model->set_status($firm, $id, 'Gone', '', 0) !== '', 'bad status refused');
    },
    'enrollment checks the program client and matches tracks' => function () {
        if (!TrainingTestKit::db_ready('enroll')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $alpha = TrainingTestKit::client_id('Alpha');
        $beta = TrainingTestKit::client_id('Beta');
        $m = new TrainingModel();
        $model = new TrainingLearnersModel();
        $now = TrainingModel::now();
        $program = (int) $m->insert('training_programs', array('company_id' => $firm, 'client_id' => $beta, 'program_kind' => 'Program', 'title' => 'Learners Enroll Test', 'length_months' => 3, 'program_status' => 'Draft', 'date_created' => $now, 'date_updated' => $now));
        $track = (int) $m->insert('training_tracks', array('company_id' => $firm, 'program_id' => $program, 'track_name' => 'Finance', 'match_departments' => 'Accounts, Finance', 'match_job_titles' => '', 'date_created' => $now));
        list($error, $id) = $model->save_learner($firm, $beta, 0, array('first_name' => 'En', 'last_name' => 'Rol', 'email' => 'lt-enroll-'.bin2hex(random_bytes(3)).'@example.com', 'department' => 'finance', 'job_title' => '', 'manager_learner_id' => 0, 'is_manager' => false), 'Manual', 0);
        $lee = LearnersTestKit::lee();
        $result = $model->enroll($firm, $program, array($id, (int) $lee['id']), 0);
        Assert::same(array('', 1, 0, 1), $result, 'Beta learner enrolled, Alpha learner refused');
        $row = LearnersTestKit::one('SELECT * FROM training_enrollments WHERE program_id = :p and learner_id = :l', array('p' => $program, 'l' => $id));
        Assert::same(1, (int) $row['cycle_number'], 'cycle 1');
        Assert::same(1, (int) $row['next_month_number'], 'next month 1');
        Assert::same(date('Y-m-d'), $row['enrolled_on'], 'enrolled today');
        Assert::same($track, (int) $row['track_id'], 'track matched by department');
        Assert::same(array('', 0, 1, 0), $model->enroll($firm, $program, array($id), 0), 'no double enrollment');
        Assert::same('Program not found.', $model->enroll($firm + 100000, $program, array($id), 0)[0], 'other firm refused');
    },
    'a learner completes a module at phone width and every result is saved' => function () {
        if (!TrainingTestKit::db_ready('player end to end') || !LearnersTestKit::server_up()) {
            return;
        }
        $fx = LearnersTestKit::setup(2);
        Assert::same(array('', 1, 0, 0), $fx['enrolled'], 'Lee enrolled through the model');
        list($a, $b) = $fx['assignments'];
        $right = array('0' => 0, '1' => 1, '2' => 2, '3' => 0);
        $wrong = array('0' => 1, '1' => 0, '2' => 0, '3' => 1);
        $out = LearnersTestKit::python(<<<'PY'
import re
a = INPUT['a']; b = INPUT['b']
lee = Client('training-learner')
def data(html):
    m = re.search(r'<script type="application/json" id="player_data">(.*?)</script>', html, re.S)
    return json.loads(m.group(1)) if m else None
s, html = lee.get('/training/take/id/%d' % a)
OUT['take_status'] = s
OUT['viewport'] = 'name="viewport" content="width=device-width' in html
OUT['css_linked'] = '/css/training-learners.css' in html
OUT['leak'] = any(x in html for x in ['"correct"', '"best"', '"explanation"', '"category"'])
OUT['start_before'] = data(html)['start']
def call(action, item, **kw):
    d = {'assignment_id': a, 'item_index': item}; d.update(kw)
    return lee.api(action, d)
OUT['p0'] = call('learn_progress', 0)
s, html = lee.get('/training/take/id/%d' % a)
OUT['start_after'] = data(html)['start']
OUT['merge_filled'] = 'Example Client Alpha' in html and '{{COMPANY_NAME}}' not in html
OUT['check_bad'] = call('learn_exercise', 2, response=json.dumps({'checked': [0]}))
OUT['check_ok'] = call('learn_exercise', 2, response=json.dumps({'checked': [0, 1]}))
OUT['sort'] = call('learn_exercise', 3, response=json.dumps({'answers': {'0': 'Suspicious', '1': 'Safe'}}))
OUT['choose'] = call('learn_exercise', 4, response=json.dumps({'choice': 1}))
OUT['branch_mid'] = call('learn_exercise', 5, response=json.dumps({'path': [1]}))
OUT['written_short'] = call('learn_exercise', 6, response=json.dumps({'text': 'too short'}))
OUT['written'] = call('learn_exercise', 6, response=json.dumps({'text': 'I report so the team can act fast.'}))
OUT['upload_bad'] = lee.upload('learn_upload', {'assignment_id': a, 'item_index': 7}, 'upload_file', INPUT['png'], 'shot.exe')
OUT['upload'] = lee.upload('learn_upload', {'assignment_id': a, 'item_index': 7}, 'upload_file', INPUT['png'], 'shot.png')
q1 = call('learn_quiz_start', 8)
OUT['q1'] = q1
OUT['q1_again'] = call('learn_quiz_start', 8)
OUT['fail'] = call('learn_quiz_submit', 8, answers=json.dumps(INPUT['wrong']))
OUT['blocked'] = call('learn_quiz_start', 8)
OUT['review0'] = call('learn_progress', 0)
OUT['review1'] = call('learn_progress', 1)
OUT['q2'] = call('learn_quiz_start', 8)
OUT['pass'] = call('learn_quiz_submit', 8, answers=json.dumps(INPUT['right']))
OUT['sign_bad'] = call('learn_signoff', 9, signed_name='Lee Learner')
OUT['sign'] = call('learn_signoff', 9, signed_name='Lee Learner', agreed='1')
OUT['after_done'] = call('learn_progress', 1)
s, html = lee.get('/training/take/id/%d' % a)
OUT['readonly_mode'] = data(html)['mode']
s, html = lee.get('/training/my')
OUT['my_status'] = s
OUT['my_lists_past'] = 'Past' in html and ('/training/take/id/%d' % a) in html
def callb(action, item, **kw):
    d = {'assignment_id': b, 'item_index': item}; d.update(kw)
    return lee.api(action, d)
callb('learn_quiz_start', 8)
OUT['b_fail1'] = callb('learn_quiz_submit', 8, answers=json.dumps(INPUT['wrong']))
callb('learn_progress', 0); callb('learn_progress', 1)
callb('learn_quiz_start', 8)
OUT['b_fail2'] = callb('learn_quiz_submit', 8, answers=json.dumps(INPUT['wrong']))
OUT['b_start3'] = callb('learn_quiz_start', 8)
mgr = Client('training-manager')
s, html = mgr.get('/training/take/id/%d' % b)
OUT['mgr_take'] = s
OUT['mgr_post'] = mgr.api('learn_progress', {'assignment_id': b, 'item_index': 0})
OUT['mgr_quiz'] = mgr.api('learn_quiz_submit', {'assignment_id': b, 'item_index': 8, 'answers': json.dumps(INPUT['right'])})
OUT['lee_staff_api'] = lee.api('training_learners_list', {'client_id': INPUT['alpha']})
OUT['lee_staff_save'] = lee.api('training_learners_save', {'client_id': INPUT['alpha'], 'first_name': 'X', 'last_name': 'Y', 'email': 'x@example.com'})
s, html = lee.get('/training/learners')
OUT['lee_learners_page'] = s
s, html = lee.get('/training/take/preview/module/%d/program/%d' % (INPUT['module'], INPUT['program']))
OUT['lee_preview'] = s
adm = Client('training-admin')
s, html = adm.get('/training/take/preview/module/%d/program/%d' % (INPUT['module'], INPUT['program']))
OUT['adm_preview'] = s
OUT['adm_preview_mode'] = data(html)['mode'] if s == 200 else ''
OUT['adm_owner_post'] = adm.api('learn_progress', {'assignment_id': b, 'item_index': 0})
pv = {'preview': '1', 'module_id': INPUT['module'], 'program_id': INPUT['program']}
pq = dict(pv); pq['item_index'] = 8
OUT['pv_start'] = adm.api('learn_quiz_start', pq)
pq['answers'] = json.dumps(INPUT['right'])
OUT['pv_submit'] = adm.api('learn_quiz_submit', pq)
ps = dict(pv); ps.update({'item_index': 9, 'signed_name': 'Avery Admin', 'agreed': '1'})
OUT['pv_sign'] = adm.api('learn_signoff', ps)
for page in ['/training/learners', '/training/learner/id/%d' % INPUT['learner'], '/training/my']:
    s, html = adm.get(page)
    OUT.setdefault('pages', {})[page] = [s, ('Warning' in html or 'Notice' in html or 'Fatal error' in html)]
client = Client('training-client')
s, html = client.get('/training/my')
OUT['client_my'] = s
PY
        , array(
            'a' => $a,
            'b' => $b,
            'alpha' => $fx['alpha'],
            'module' => $fx['module_id'],
            'program' => $fx['program_id'],
            'learner' => $fx['learner_id'],
            'right' => $right,
            'wrong' => $wrong,
            'png' => LearnersTestKit::png()
        ));

        Assert::same(200, $out['take_status'], 'take page opens');
        Assert::true($out['viewport'], 'viewport meta for phones');
        Assert::true($out['css_linked'], 'learner css linked');
        $css = file_get_contents(ROOT.'/public/css/training-learners.css');
        Assert::true(preg_match('/@media \(max-width: (\d+)px\)/', $css, $m) === 1 && (int) $m[1] >= 390, 'narrow-screen rule in css');
        Assert::true(!$out['leak'], 'no answers in the page');
        Assert::same(0, $out['start_before'], 'starts at first step');
        Assert::true($out['p0']['success'] && $out['p0']['item_state'] === 'Done', 'lesson progress saved');
        Assert::same(1, $out['start_after'], 'resumes at the next step');
        Assert::true($out['merge_filled'], 'merge fields filled from the client');
        Assert::true(!$out['check_bad']['success'], 'incomplete checklist refused');
        Assert::true($out['check_ok']['success'] && $out['check_ok']['done'], 'checklist done');
        Assert::same('All Correct', $out['sort']['outcome'], 'sorting all correct');
        Assert::true($out['choose']['feedback']['best'], 'choose best response');
        Assert::true($out['branch_mid']['done'] && $out['branch_mid']['feedback']['good'], 'branching reached a good end');
        Assert::true(!$out['written_short']['success'], 'min words enforced');
        Assert::true($out['written']['success'], 'written saved');
        Assert::true(!$out['upload_bad']['success'], 'wrong file type refused');
        Assert::true($out['upload']['success'], 'upload stored: '.json_encode($out['upload']));
        Assert::same(4, count($out['q1']['questions']), 'four questions');
        Assert::true(strpos(json_encode($out['q1']), 'correct') === false, 'no correct flags sent');
        Assert::same($out['q1']['questions'], $out['q1_again']['questions'], 'open attempt keeps its order');
        Assert::true($out['fail']['success'] && !$out['fail']['passed'], 'failing attempt scored');
        Assert::same(array(0, 1), array_column($out['fail']['lessons'], 'index'), 'related lessons shown');
        Assert::true(isset($out['fail']['questions'][0]['explanation']), 'explanations after submit');
        Assert::true(!$out['blocked']['success'], 'retake blocked until lessons reviewed');
        Assert::true($out['q2']['success'], 'retake allowed after review');
        Assert::true($out['pass']['passed'] && !$out['pass']['completed'], 'pass, signoff still needed');
        Assert::true(!$out['sign_bad']['success'], 'checkbox required');
        Assert::true($out['sign']['success'] && $out['sign']['completed'], 'signoff completes the assignment');
        Assert::true(!$out['after_done']['success'], 'completed assignment is read only');
        Assert::same('readonly', $out['readonly_mode'], 'opens read only');
        Assert::same(200, $out['my_status'], 'my training opens');
        Assert::true($out['my_lists_past'], 'completed shows under Past');

        $firm = $fx['firm'];
        $p = array('a' => $a);
        Assert::true(LearnersTestKit::count('SELECT COUNT(*) n FROM training_progress WHERE assignment_id = :a', $p) >= 9, 'progress rows saved');
        $attempts = LearnersTestKit::db()->select('SELECT * FROM training_quiz_attempts WHERE assignment_id = :a ORDER BY attempt_number', $p);
        Assert::same(2, count($attempts), 'two quiz attempts');
        Assert::same(array(0, 1), array(0 + (int) $attempts[0]['passed'], (int) $attempts[1]['passed']), 'fail then pass');
        $quiz = LearnersTestKit::content()['items'][8];
        foreach ($attempts as $attempt) {
            Assert::true(TrainingPlayer::valid_order($quiz, json_decode($attempt['question_order'], true)), 'stored order is a permutation');
        }
        Assert::same(6, LearnersTestKit::count('SELECT COUNT(*) n FROM training_exercise_results WHERE assignment_id = :a', $p), 'every exercise result appended');
        $upload = LearnersTestKit::one("SELECT file_key, file_name FROM training_exercise_results WHERE assignment_id = :a and exercise_type = 'upload'", $p);
        Assert::true(strpos($upload['file_key'], 'training/'.$firm.'/'.$fx['learner_id'].'/') === 0 && substr($upload['file_key'], -4) === '.png', 'upload key shape');
        Assert::true(strpos(realpath(dirname(ROOT).'/training-private/'.$upload['file_key']) ?: '', '/public/') === false, 'upload stored outside public');
        Assert::same(1, LearnersTestKit::count('SELECT COUNT(*) n FROM training_signoffs WHERE assignment_id = :a', $p), 'signoff appended');
        $signoff = LearnersTestKit::one('SELECT * FROM training_signoffs WHERE assignment_id = :a', $p);
        Assert::true($signoff['ip_address'] !== '' && $signoff['signed_name'] === 'Lee Learner', 'signoff name and ip');
        Assert::same(1, LearnersTestKit::count("SELECT COUNT(*) n FROM training_completions WHERE assignment_id = :a and entry_type = 'Completion'", $p), 'completion written once');
        $row = LearnersTestKit::one('SELECT assignment_status, completed_at, best_score FROM training_assignments WHERE id = :a', $p);
        Assert::same('Completed', $row['assignment_status'], 'assignment completed');
        Assert::same(100.0, (float) $row['best_score'], 'best passing score');
        Assert::same(100.0, (float) LearnersTestKit::one('SELECT score FROM training_completions WHERE assignment_id = :a', $p)['score'], 'completion score');

        Assert::true(!$out['b_fail1']['passed'] && !$out['b_fail1']['exhausted'], 'first fail leaves one retake');
        Assert::true($out['b_fail2']['exhausted'], 'retake limit reached');
        Assert::true(strpos($out['b_fail2']['contact_message'], 'contact') !== false, 'contact message shown');
        Assert::true(!$out['b_start3']['success'], 'no attempt past the limit');
        Assert::same(2, LearnersTestKit::count('SELECT COUNT(*) n FROM training_quiz_attempts WHERE assignment_id = :b', array('b' => $b)), 'only two attempts stored');
        Assert::same('In Progress', LearnersTestKit::one('SELECT assignment_status FROM training_assignments WHERE id = :b', array('b' => $b))['assignment_status'], 'left incomplete');

        Assert::same(404, $out['mgr_take'], 'manager cannot open Lee assignment');
        Assert::true(!$out['mgr_post']['success'] && !$out['mgr_quiz']['success'], 'manager cannot post to Lee assignment');
        Assert::true(empty($out['lee_staff_api']['success']) && empty($out['lee_staff_save']['success']), 'learner cannot call staff actions');
        Assert::same(403, $out['lee_learners_page'], 'learner cannot open staff page');
        Assert::same(403, $out['lee_preview'], 'learner cannot preview');
        Assert::same(200, $out['adm_preview'], 'staff preview opens');
        Assert::same('preview', $out['adm_preview_mode'], 'preview mode');
        Assert::true(!$out['adm_owner_post']['success'], 'staff cannot post to a learner assignment');
        Assert::same(4, count($out['pv_start']['questions']), 'preview quiz starts');
        Assert::true($out['pv_submit']['passed'], 'preview scored on the server');
        Assert::true($out['pv_sign']['success'], 'preview sign works');
        Assert::same(0, LearnersTestKit::count("SELECT COUNT(*) n FROM training_signoffs WHERE signed_name = 'Avery Admin'", array()), 'preview wrote nothing');
        foreach ($out['pages'] as $page => $result) {
            Assert::same(200, $result[0], $page.' status');
            Assert::true(!$result[1], $page.' has no PHP warnings');
        }
        Assert::same(200, $out['client_my'], 'portal client contact opens My Training');
    }
);
