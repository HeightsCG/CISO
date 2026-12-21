<?php
require_once ROOT.'/tests/lib/TrainingTestKit.php';

/**
 * Program builder tests on the seeded test firm. Builds three programs for
 * three clients from the same library (12 months for Alpha, 36 for Beta, 5 for
 * Gamma) and proves that changing one changes nothing else. Library modules
 * missing from the firm are added from libs/data by key (the library importer
 * matches the same keys later, so nothing is duplicated). Programs made here
 * are titled "TP Test ..." and soft deleted by the next run.
 */
if (!class_exists('TrainingProgramsFixture')) {
    class TrainingProgramsFixture
    {
        private static $state = null;

        public static function user_id(): int
        {
            $m = new TrainingModel();
            $rows = $m->select("SELECT user_id FROM user_accounts WHERE u_name = 'training-admin'");

            return count($rows) === 1 ? (int) $rows[0]['user_id'] : 0;
        }

        /** Adds any library module from the content files that the firm does not have, and publishes it. */
        public static function ensure_library(int $firm, int $user_id): void
        {
            $m = new TrainingModel();
            $model = new TrainingProgramsModel();
            $m->ensure_firm_defaults($firm);
            $type = $m->program_type_by_name($firm, 'Security Awareness');
            $type_id = $type !== null ? (int) $type['id'] : $m->save_program_type($firm, 0, 'Security Awareness', '', $user_id);

            foreach (array('training-core.json', 'training-modules-g.json', 'training-modules-h.json') as $file) {
                $doc = json_decode(file_get_contents(ROOT.'/libs/data/'.$file), true);
                foreach ($doc['modules'] as $module) {
                    $row = $model->module_by_key($firm, $module['key']);
                    if ($row === null) {
                        $now = TrainingModel::now();
                        $id = (int) $m->insert('training_modules', array(
                            'company_id' => $firm,
                            'module_key' => $module['key'],
                            'program_type_id' => $type_id,
                            'title' => $module['title'],
                            'module_role' => $module['module_role'],
                            'module_level' => $module['level'],
                            'topics' => json_encode($module['topics']),
                            'standards' => json_encode($module['standards']),
                            'summary' => mb_substr((string) $module['summary'], 0, 1000),
                            'module_status' => 'Draft',
                            'review_status' => $module['review_status'] ?? 'Needs Review',
                            'draft_content' => json_encode($module, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                            'draft_version_number' => 1,
                            'created_by' => $user_id,
                            'updated_by' => $user_id,
                            'date_created' => $now,
                            'date_updated' => $now,
                            'deleted' => 0
                        ));
                        $row = $m->get_module($id, $firm);
                    }
                    if ($row['module_status'] !== 'Published') {
                        $m->publish_module($firm, (int) $row['id'], $user_id, 'Test library set-up');
                    }
                }
            }
        }

        public static function template_id(int $firm, string $key): int
        {
            $row = (new TrainingProgramsModel())->template_by_key($firm, $key);

            return $row === null ? 0 : (int) $row['id'];
        }

        public static function state(): array
        {
            if (self::$state !== null) {
                return self::$state;
            }

            $firm = TrainingTestKit::firm_id();
            $user = self::user_id();
            $m = new TrainingModel();
            $model = new TrainingProgramsModel();

            $m->update('training_programs', array(
                'deleted' => 1,
                'program_status' => 'Archived'
            ), "company_id = :c and title LIKE 'TP Test %' and deleted = 0", array(
                'c' => $firm
            ));

            self::ensure_library($firm, $user);
            $model->add_sample_templates($firm, $user);
            $t12 = self::template_id($firm, 'security-awareness-12');
            $t36 = self::template_id($firm, 'security-awareness-36');
            $type = $m->program_type_by_name($firm, 'Security Awareness');
            $start = date('Y-m-d', strtotime('+40 days'));
            $make = function (string $title, int $client, int $length, int $source) use ($firm, $user, $model, $m, $type, $start) {
                $id = $model->create_program($firm, $user, array(
                    'program_kind' => 'Program',
                    'client_id' => $client,
                    'title' => $title,
                    'program_type_id' => (int) $type['id'],
                    'start_date' => $start,
                    'length_months' => $length,
                    'onboarding_enabled' => $source > 0 ? 1 : 0,
                    'source_program_id' => $source > 0 ? $source : null
                ));
                if ($source > 0) {
                    $model->copy_structure($firm, $m->get_program($source, $firm), $m->get_program($id, $firm), $user);
                }
                return $id;
            };

            $alpha = $make('TP Test Alpha 12', TrainingTestKit::client_id('Alpha'), 12, $t12);
            $beta = $make('TP Test Beta 36', TrainingTestKit::client_id('Beta'), 36, $t36);
            $gamma = $make('TP Test Gamma 5', TrainingTestKit::client_id('Gamma'), 5, 0);
            $fill = $model->fill_suggestions($firm, $m->get_program($gamma, $firm));

            foreach ($fill['suggestions'] as $s) {
                if ($s['module_id'] > 0) {
                    $model->add_slot($firm, $gamma, $s['month'], 'Module', $s['module_id'], null, 1);
                }
            }

            self::$state = array(
                'firm' => $firm,
                'user' => $user,
                'alpha' => $alpha,
                'beta' => $beta,
                'gamma' => $gamma,
                't12' => $t12,
                't36' => $t36
            );

            return self::$state;
        }

        public static function module_ids(int $firm, int $program_id): array
        {
            $out = array();

            foreach ((new TrainingProgramsModel())->get_slots($firm, $program_id) as $slot) {
                if ($slot['module_id'] !== null) {
                    $out[(int) $slot['month_number'].':'.(int) $slot['slot_order']] = (int) $slot['module_id'];
                }
            }

            return $out;
        }
    }
}

return array(
    'list fields read JSON and comma lists' => function () {
        Assert::same(array('a', 'b'), TrainingProgramsModel::list_field('["a","b"]'), 'json');
        Assert::same(array('a', 'b'), TrainingProgramsModel::list_field('a, b'), 'comma');
        Assert::same(array(), TrainingProgramsModel::list_field(''), 'empty');
        Assert::same('Sales, finance', TrainingProgramsModel::clean_list("Sales\nfinance, Sales\n Finance"), 'unique list');
    },
    'a module written in place is a valid module' => function () {
        $content = TrainingProgramsModel::starter_content('program-9-test', 'Test', 'Security Awareness', 'assessment', 'phishing');
        Assert::same(array(), TrainingProgramsModel::basic_module_check($content), 'valid');
        Assert::same('quiz', $content['items'][1]['type'], 'assessment has a quiz');
    },
    'sample templates cover the core topics every year with yearly certificates' => function () {
        $doc = json_decode(file_get_contents(ROOT.'/libs/data/training-templates.json'), true);
        $topics = array();
        foreach (array('training-core.json', 'training-modules-g.json', 'training-modules-h.json') as $file) {
            foreach (json_decode(file_get_contents(ROOT.'/libs/data/'.$file), true)['modules'] as $module) {
                $topics[$module['key']] = $module['topics'];
            }
        }
        $found = array();
        foreach ($doc['documents'] as $d) {
            Assert::same('program', $d['kind'], 'program form');
            $p = $d['program'];
            $found[$p['key']] = $p;
            Assert::same('core-onboarding', $p['onboarding_module'], 'onboarding');
            $years = (int) ceil($p['length_months'] / 12);
            $keys_seen = array();
            for ($y = 1; $y <= $years; $y++) {
                $covered = array();
                foreach ($p['months'] as $month) {
                    if ($month['month'] > ($y - 1) * 12 && $month['month'] <= $y * 12) {
                        foreach ($month['modules'] as $key) {
                            Assert::true(isset($topics[$key]), 'unknown module '.$key);
                            Assert::true(!in_array($key, $keys_seen, true), 'repeated '.$key);
                            $keys_seen[] = $key;
                            $covered = array_merge($covered, $topics[$key]);
                        }
                    }
                }
                foreach (TrainingProgramsModel::CORE_TOPICS as $topic) {
                    Assert::true(in_array($topic, $covered, true), $p['key'].' year '.$y.' misses '.$topic);
                }
                $cert = array_values(array_filter($p['months'], function ($m) use ($y) {
                    return $m['month'] === $y * 12;
                }));
                Assert::true(!empty($cert[0]['certificate']), $p['key'].' certificate at month '.($y * 12));
            }
        }
        Assert::same(12, $found['security-awareness-12']['length_months'], '12');
        Assert::same(36, $found['security-awareness-36']['length_months'], '36');
        $g = array_column(json_decode(file_get_contents(ROOT.'/libs/data/training-modules-g.json'), true)['modules'], 'key');
        $h = array_column(json_decode(file_get_contents(ROOT.'/libs/data/training-modules-h.json'), true)['modules'], 'key');
        $y2 = array();
        $y3 = array();
        foreach ($found['security-awareness-36']['months'] as $month) {
            if ($month['month'] > 12 && $month['month'] <= 24) {
                $y2 = array_merge($y2, $month['modules']);
            } elseif ($month['month'] > 24) {
                $y3 = array_merge($y3, $month['modules']);
            }
        }
        sort($g);
        sort($h);
        sort($y2);
        sort($y3);
        Assert::same($g, $y2, 'year two is set G');
        Assert::same($h, $y3, 'year three is set H');
    },
    'sample templates are created in the firm with certificates at months 12, 24, 36' => function () {
        if (!TrainingTestKit::db_ready('sample templates')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $model = new TrainingProgramsModel();
        Assert::true($s['t12'] > 0 && $s['t36'] > 0, 'both templates exist');
        $slots = $model->get_slots($s['firm'], $s['t36']);
        $certs = array();
        foreach ($slots as $slot) {
            if ($slot['slot_kind'] === 'Certificate') {
                $certs[] = (int) $slot['month_number'];
            }
        }
        Assert::same(array(12, 24, 36), $certs, 'certificates');
        $years = array();
        foreach ($slots as $slot) {
            if ((int) $slot['month_number'] > 0) {
                $y = (int) ceil($slot['month_number'] / 12);
                $years[$y] = array_merge($years[$y] ?? array(), $slot['topics']);
            }
        }
        foreach ($years as $y => $topics) {
            foreach (TrainingProgramsModel::CORE_TOPICS as $topic) {
                Assert::true(in_array($topic, $topics, true), 'year '.$y.' misses '.$topic);
            }
        }
        $again = $model->add_sample_templates($s['firm'], $s['user']);
        Assert::same(array(), $again['added'], 'adding again adds nothing');
    },
    'three programs for three clients are built from the same library with different content' => function () {
        if (!TrainingTestKit::db_ready('three programs')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $m = new TrainingModel();
        $model = new TrainingProgramsModel();
        Assert::same(12, (int) $m->get_program($s['alpha'], $s['firm'])['length_months'], 'alpha 12');
        Assert::same(36, (int) $m->get_program($s['beta'], $s['firm'])['length_months'], 'beta 36');
        Assert::same(5, (int) $m->get_program($s['gamma'], $s['firm'])['length_months'], 'gamma 5');
        $sets = array();
        foreach (array('alpha', 'beta', 'gamma') as $name) {
            $program = $m->get_program($s[$name], $s['firm']);
            $gaps = $model->gaps($s['firm'], $program);
            Assert::same(array(), $gaps['empty_months'], $name.' has no empty months');
            Assert::same(array(), $gaps['repeated'], $name.' repeats nothing');
            $ids = array_values(TrainingProgramsFixture::module_ids($s['firm'], $s[$name]));
            foreach ($ids as $id) {
                $module = $m->get_module($id, $s['firm']);
                Assert::true($module['client_program_id'] === null, $name.' uses library modules');
            }
            sort($ids);
            $sets[$name] = $ids;
        }
        Assert::true($sets['alpha'] !== $sets['beta'] && $sets['beta'] !== $sets['gamma'] && $sets['alpha'] !== $sets['gamma'], 'different content');
        Assert::same(37, count($sets['beta']), 'beta has onboarding plus 36 months');
    },
    'customizing a module for Alpha changes nothing in the library or in Beta and Gamma' => function () {
        if (!TrainingTestKit::db_ready('customize')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $m = new TrainingModel();
        $model = new TrainingProgramsModel();
        $slot = null;
        foreach ($model->get_slots($s['firm'], $s['alpha']) as $row) {
            if ((int) $row['month_number'] === 1) {
                $slot = $row;
            }
        }
        $library_id = (int) $slot['module_id'];
        $library_before = $m->get_module($library_id, $s['firm']);
        $beta_before = TrainingProgramsFixture::module_ids($s['firm'], $s['beta']);
        $gamma_before = TrainingProgramsFixture::module_ids($s['firm'], $s['gamma']);
        Assert::true(in_array($library_id, $beta_before, true), 'beta uses the same library module');

        $copy_id = $model->copy_module($s['firm'], $library_id, $s['alpha'], $s['user']);
        $model->update_slot($s['firm'], (int) $slot['id'], array(
            'module_id' => $copy_id
        ));
        $copy = $m->get_module($copy_id, $s['firm']);
        Assert::same($s['alpha'], (int) $copy['client_program_id'], 'copy owned by alpha');
        Assert::same($library_id, (int) $copy['copied_from_module_id'], 'copy remembers its origin');
        Assert::same('Published', $copy['module_status'], 'copy of a published module is published');

        $content = json_decode($copy['draft_content'], true);
        $content['title'] = 'Recognizing Phishing at Alpha';
        $m->update('training_modules', array(
            'draft_content' => json_encode($content),
            'title' => $content['title']
        ), 'id = :id and company_id = :c', array(
            'id' => $copy_id,
            'c' => $s['firm']
        ));

        $library_after = $m->get_module($library_id, $s['firm']);
        Assert::same($library_before['draft_content'], $library_after['draft_content'], 'library content unchanged');
        Assert::same($library_before['title'], $library_after['title'], 'library title unchanged');
        Assert::same($library_before['published_version_id'], $library_after['published_version_id'], 'library version unchanged');
        Assert::same($beta_before, TrainingProgramsFixture::module_ids($s['firm'], $s['beta']), 'beta unchanged');
        Assert::same($gamma_before, TrainingProgramsFixture::module_ids($s['firm'], $s['gamma']), 'gamma unchanged');
        $library = array_column($model->library_modules($s['firm']), 'id');
        Assert::true(!in_array((string) $copy_id, array_map('strval', $library), true), 'copy is not in the library list');
        Assert::true($model->usable_module($s['firm'], $copy_id, $s['beta']) === null, 'beta cannot use alpha copy');

        $tpl = $model->save_as_template($s['firm'], $m->get_program($s['alpha'], $s['firm']), 'TP Test Alpha Template', $s['user']);
        $tpl_ids = TrainingProgramsFixture::module_ids($s['firm'], $tpl);
        $tpl_month1 = $m->get_module($tpl_ids['1:1'], $s['firm']);
        Assert::same($tpl, (int) $tpl_month1['client_program_id'], 'template owns its copy');
        Assert::true((int) $tpl_month1['id'] !== $copy_id, 'template copy is a new row');
        Assert::same($library_id, (int) $tpl_month1['copied_from_module_id'], 'template copy keeps library origin');
    },
    'lengthen adds empty months and shorten shows removals before removing only those' => function () {
        if (!TrainingTestKit::db_ready('length')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $m = new TrainingModel();
        $model = new TrainingProgramsModel();
        $program = $m->get_program($s['gamma'], $s['firm']);
        $model->apply_length($s['firm'], $program, 8, $s['user']);
        $program = $m->get_program($s['gamma'], $s['firm']);
        Assert::same(array(6, 7, 8), $model->gaps($s['firm'], $program)['empty_months'], 'new months are empty');
        Assert::same(5, count($model->get_slots($s['firm'], $s['gamma'])), 'nothing added or removed');
        $preview = $model->removed_by_length($s['firm'], $s['gamma'], 3);
        Assert::same(array(4, 5), array_column($preview, 'month'), 'preview lists months 4 and 5');
        Assert::same(5, count($model->get_slots($s['firm'], $s['gamma'])), 'preview removes nothing');
        $kept = array_slice(TrainingProgramsFixture::module_ids($s['firm'], $s['gamma']), 0, 3, true);
        $model->apply_length($s['firm'], $program, 3, $s['user']);
        Assert::same($kept, TrainingProgramsFixture::module_ids($s['firm'], $s['gamma']), 'only months 4 and 5 removed');
        Assert::same(3, (int) $m->get_program($s['gamma'], $s['firm'])['length_months'], 'length saved');
        $history = $m->load_history($s['firm'], 'program', $s['gamma']);
        Assert::same('Length Changed', $history[0]['history_action'], 'history written');
        $model->apply_length($s['firm'], $m->get_program($s['gamma'], $s['firm']), 5, $s['user']);
    },
    'readiness lists every problem before launch' => function () {
        if (!TrainingTestKit::db_ready('readiness')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $m = new TrainingModel();
        $model = new TrainingProgramsModel();
        $m->update('training_programs', array(
            'start_date' => date('Y-m-d', strtotime('-3 days'))
        ), 'id = :id and company_id = :c', array(
            'id' => $s['gamma'],
            'c' => $s['firm']
        ));
        $m->write_setting($s['firm'], 'Program', $s['gamma'], 'reporting_contact', '', $s['user']);
        $m->write_setting($s['firm'], 'Program', $s['gamma'], 'email_subject', '', $s['user']);
        $draft = $model->write_module($s['firm'], $m->get_program($s['gamma'], $s['firm']), 'TP Draft Module', 'monthly', 'phishing', $s['user']);
        $model->add_slot($s['firm'], $s['gamma'], 2, 'Module', $draft, null, 1);
        $r = $model->readiness($s['firm'], $m->get_program($s['gamma'], $s['firm']));
        $text = implode(' | ', $r['blockers']);
        Assert::true(!$r['ready'], 'not ready');
        Assert::true(strpos($text, 'Month 4 is empty.') !== false && strpos($text, 'Month 5 is empty.') !== false, 'empty months: '.$text);
        Assert::true(strpos($text, 'TP Draft Module is not published.') !== false, 'unpublished: '.$text);
        Assert::true(strpos($text, 'Reporting Contact is empty.') !== false, 'contact: '.$text);
        Assert::true(strpos($text, 'Monthly Email Subject is empty.') !== false, 'subject: '.$text);
        Assert::true(strpos($text, 'Start date is in the past.') !== false, 'start: '.$text);
        Assert::true(in_array('No learners are enrolled yet.', $r['warnings'], true), 'learners warning');
        Assert::true(!in_array('No learners are enrolled yet.', $r['blockers'], true), 'learners is not a blocker');
        $m->set_client_training_enabled($s['firm'], TrainingTestKit::client_id('Gamma'), false, $s['user']);
        $r = $model->readiness($s['firm'], $m->get_program($s['gamma'], $s['firm']));
        $m->set_client_training_enabled($s['firm'], TrainingTestKit::client_id('Gamma'), true, $s['user']);
        Assert::true(in_array('Training is turned off for this client.', $r['blockers'], true), 'client off');
    },
    'a launched program refuses an assigned month but allows an unassigned one' => function () {
        if (!TrainingTestKit::db_ready('launched')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $m = new TrainingModel();
        $model = new TrainingProgramsModel();
        $m->write_setting($s['firm'], 'Program', $s['alpha'], 'reporting_contact', 'security@example.com', $s['user']);
        $m->write_setting($s['firm'], 'Program', $s['alpha'], 'emergency_contact', '555-0100', $s['user']);
        $program = $m->get_program($s['alpha'], $s['firm']);
        $r = $model->readiness($s['firm'], $program);
        Assert::true($r['ready'], 'alpha ready: '.implode(' | ', $r['blockers']));
        Assert::same('Scheduled', $model->launch($s['firm'], $program, $s['user']), 'future start is scheduled');
        $program = $m->get_program($s['alpha'], $s['firm']);
        Assert::true(TrainingProgramsModel::is_launched($program), 'launched');
        $slot = null;
        foreach ($model->get_slots($s['firm'], $s['alpha']) as $row) {
            if ((int) $row['month_number'] === 1) {
                $slot = $row;
            }
        }
        $now = TrainingModel::now();
        $assignment = (int) $m->insert('training_assignments', array(
            'company_id' => $s['firm'],
            'client_id' => (int) $program['client_id'],
            'program_id' => $s['alpha'],
            'enrollment_id' => 0,
            'learner_id' => 0,
            'slot_id' => (int) $slot['id'],
            'module_id' => (int) $slot['module_id'],
            'module_version_id' => (int) $slot['published_version_id'],
            'assignment_kind' => 'Module',
            'cycle_number' => 1,
            'month_number' => 1,
            'calendar_month' => date('Y-m'),
            'assigned_at' => $now,
            'due_at' => $now,
            'assignment_status' => 'Assigned',
            'date_updated' => $now
        ));
        Assert::true($model->month_problem($s['firm'], $program, 1) !== '', 'month 1 locked');
        Assert::same('', $model->month_problem($s['firm'], $program, 2), 'month 2 open');
        Assert::same(array(1), $model->assigned_months($s['firm'], $s['alpha']), 'assigned months');
        $draft = $model->write_module($s['firm'], $program, 'TP Draft For Launched', 'monthly', 'privacy', $s['user']);
        Assert::true($model->module_problem($program, $m->get_module($draft, $s['firm']), 'Module') !== '', 'drafts refused after launch');
        $published = $m->get_module((int) $slot['module_id'], $s['firm']);
        Assert::same('', $model->module_problem($program, $published, 'Module'), 'published allowed');
        $fill = $model->fill_suggestions($s['firm'], $program);
        foreach ($fill['candidates'] as $c) {
            Assert::same('Published', $c['module_status'], 'launched fill offers only published');
        }
        Assert::same('Paused', $model->change_status($s['firm'], $program, 'pause', $s['user']), 'pause');
        Assert::same('Scheduled', $model->change_status($s['firm'], $m->get_program($s['alpha'], $s['firm']), 'resume', $s['user']), 'resume');
        Assert::same('', $model->change_status($s['firm'], $m->get_program($s['alpha'], $s['firm']), 'resume', $s['user']), 'resume twice refused');
        $actions = array_column($m->load_history($s['firm'], 'program', $s['alpha']), 'history_action');
        Assert::true(in_array('Launched', $actions, true) && in_array('Paused', $actions, true), 'history');
        $m->delete('training_assignments', 'id = :id and company_id = :c', 1, array(
            'id' => $assignment,
            'c' => $s['firm']
        ));
        Assert::same('Archived', $model->change_status($s['firm'], $m->get_program($s['alpha'], $s['firm']), 'archive', $s['user']), 'archived so no scheduler picks up a test program');
    },
    'fill empty months never repeats a module' => function () {
        if (!TrainingTestKit::db_ready('fill')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $m = new TrainingModel();
        $model = new TrainingProgramsModel();
        $type = $m->program_type_by_name($s['firm'], 'Security Awareness');
        $id = $model->create_program($s['firm'], $s['user'], array(
            'client_id' => 0,
            'title' => 'TP Test Fill 30',
            'program_type_id' => (int) $type['id'],
            'start_date' => date('Y-m-d', strtotime('+10 days')),
            'length_months' => 30
        ));
        $first = $m->get_module($model->module_by_key($s['firm'], 'core-m01')['id'], $s['firm']);
        $model->add_slot($s['firm'], $id, 1, 'Module', (int) $first['id'], null, 1);
        $fill = $model->fill_suggestions($s['firm'], $m->get_program($id, $s['firm']));
        $ids = array_values(array_filter(array_column($fill['suggestions'], 'module_id')));
        Assert::same(29, count($fill['suggestions']), 'one suggestion per empty month');
        Assert::same(count($ids), count(array_unique($ids)), 'no repeats');
        Assert::true(!in_array((int) $first['id'], $ids, true), 'never a module already in the program');
        foreach ($fill['suggestions'] as $sug) {
            if ($sug['module_id'] > 0) {
                $model->add_slot($s['firm'], $id, $sug['month'], 'Module', $sug['module_id'], null, 1);
            }
        }
        $gaps = $model->gaps($s['firm'], $m->get_program($id, $s['firm']));
        Assert::same(array(), $gaps['repeated'], 'gaps sees no repeats');
        Assert::same(array(), $gaps['empty_months'], 'every month filled');
    },
    'gaps report repeated modules and uncovered topics and standards' => function () {
        if (!TrainingTestKit::db_ready('gaps')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $m = new TrainingModel();
        $model = new TrainingProgramsModel();
        $id = $model->create_program($s['firm'], $s['user'], array(
            'client_id' => 0,
            'title' => 'TP Test Gaps',
            'program_type_id' => 0,
            'start_date' => date('Y-m-d', strtotime('+10 days')),
            'length_months' => 3,
            'onboarding_enabled' => 0
        ));
        $lib = (int) $model->module_by_key($s['firm'], 'core-m02')['id'];
        $model->add_slot($s['firm'], $id, 1, 'Module', $lib, null, 1);
        $copy = $model->copy_module($s['firm'], $lib, $id, $s['user']);
        $model->add_slot($s['firm'], $id, 2, 'Module', $copy, null, 1);
        $gaps = $model->gaps($s['firm'], $m->get_program($id, $s['firm']));
        Assert::same(array(3), $gaps['empty_months'], 'empty month');
        Assert::same(1, count($gaps['repeated']), 'same library origin counts as a repeat');
        Assert::same(array(1, 2), $gaps['repeated'][0]['months'], 'repeat months');
        Assert::true(in_array('phishing', $gaps['topics_missing'], true), 'phishing not covered');
        Assert::true(in_array('CIS Controls v8 14.2', $gaps['standards_missing'], true), '14.2 not covered');
        Assert::true(!in_array('CIS Controls v8 14.3', $gaps['standards_missing'], true), '14.3 covered');
    },
    'another firm cannot read or edit and staff cannot launch' => function () {
        if (!TrainingTestKit::db_ready('scoping')) {
            return;
        }
        $s = TrainingProgramsFixture::state();
        $m = new TrainingModel();
        $model = new TrainingProgramsModel();
        $rows = $m->select('SELECT id FROM companies WHERE parent_company_id = 0 and deleted = 0 and id <> :f ORDER BY id LIMIT 1', array(
            'f' => $s['firm']
        ));
        $other = count($rows) > 0 ? (int) $rows[0]['id'] : $s['firm'] + 999999;
        Assert::same(null, $m->get_program($s['beta'], $other), 'other firm cannot read the program');
        Assert::same(array(), $model->get_slots($other, $s['beta']), 'other firm sees no slots');
        $slot = $model->get_slots($s['firm'], $s['beta'])[1];
        Assert::same(null, $model->get_slot($other, (int) $slot['id']), 'other firm cannot load a slot');
        $model->update_slot($other, (int) $slot['id'], array(
            'is_required' => 0
        ));
        Assert::same(1, (int) $model->get_slot($s['firm'], (int) $slot['id'])['is_required'], 'other firm update changes nothing');
        foreach ($model->list_programs($other, 'Program') as $p) {
            Assert::true((int) $p['id'] !== $s['beta'], 'not listed for other firm');
        }
        Assert::true($model->usable_module($other, (int) $slot['module_id'], $s['beta']) === null, 'other firm cannot use the module');

        $saved = $_SESSION ?? array();
        $_SESSION = array(
            'user_type' => 'staff',
            'role_id' => 2,
            'company_id' => $s['firm'],
            'user_id' => $s['user']
        );
        $staff_edit = TrainingAccess::can('program.edit');
        $staff_launch = TrainingAccess::can('program.launch');
        $staff_toggle = TrainingAccess::can('client.toggle');
        $_SESSION['role_id'] = 1;
        $admin_launch = TrainingAccess::can('program.launch');
        $_SESSION = $saved;
        Assert::true($staff_edit, 'staff may build');
        Assert::true(!$staff_launch, 'staff cannot launch');
        Assert::true(!$staff_toggle, 'staff cannot switch client training');
        Assert::true($admin_launch, 'admin may launch');
        $src = file_get_contents(ROOT.'/libs/Classes/TrainingApiPrograms.php');
        foreach (array('training_program_launchAction', 'training_program_statusAction') as $action) {
            $start = strpos($src, 'function '.$action);
            Assert::true($start !== false && strpos(substr($src, $start, 300), "api_allows('program.launch')") !== false, $action.' checks program.launch');
        }
        Assert::true(strpos($src, "api_allows('client.toggle')") !== false, 'toggle checks client.toggle');
        $m->update('training_programs', array(
            'deleted' => 1,
            'program_status' => 'Archived'
        ), "company_id = :c and title LIKE 'TP Test %' and deleted = 0", array(
            'c' => $s['firm']
        ));
    }
);
