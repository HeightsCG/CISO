<?php
require_once ROOT.'/tests/lib/TrainingTestKit.php';

if (!class_exists('ResultsTestKit')) {
    /**
     * Fixtures for the results tests. Everything is added, nothing deleted:
     * fresh programs, learners and records in the seeded firm each run, plus a
     * second firm ("Example Results Firm") found or made once, used for the
     * client-wide export comparison and for cross-firm refusals.
     */
    class ResultsTestKit
    {
        const HELPER_DIR = '/Users/danielglauber/ciso-training-build';

        const OTHER_FIRM = 'Example Results Firm';

        const PAST = '2025-06-10 10:00:00';

        private static $db = null;

        /** One shared connection, so the tests do not churn through local ports. */
        public static function db(): TrainingModel
        {
            if (self::$db === null) {
                self::$db = new TrainingModel();
            }

            return self::$db;
        }

        public static function rows(string $sql, array $params): array
        {
            return self::db()->select($sql, $params);
        }

        public static function one(string $sql, array $params)
        {
            $rows = self::rows($sql, $params);

            return count($rows) > 0 ? $rows[0] : null;
        }

        public static function tag(): string
        {
            return bin2hex(random_bytes(4));
        }

        public static function insert(string $table, array $data): int
        {
            return (int) self::db()->insert($table, $data);
        }

        public static function other_firm(): int
        {
            $row = self::one('SELECT id FROM companies WHERE company_name = :n and parent_company_id = 0 and deleted = 0', array(
                'n' => self::OTHER_FIRM
            ));

            if ($row !== null) {
                return (int) $row['id'];
            }

            $now = TrainingModel::now();

            return self::insert('companies', array(
                'parent_company_id' => 0,
                'company_name' => self::OTHER_FIRM,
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
        }

        public static function module_content(string $key): array
        {
            $question = function (string $label, int $right) {
                $choices = array();
                foreach (array('A', 'B', 'C') as $index => $letter) {
                    $choices[] = array(
                        'text' => $label.' '.$letter,
                        'correct' => $index === $right
                    );
                }
                return array(
                    'prompt' => 'Results '.$label,
                    'choices' => $choices,
                    'explanation' => 'Because.',
                    'lesson' => 1
                );
            };

            return array(
                'key' => $key,
                'title' => 'Results Test Module',
                'program_type' => 'Security Awareness',
                'module_role' => 'monthly',
                'topics' => array('phishing'),
                'level' => 'Foundational',
                'standards' => array(),
                'summary' => 'Results test module.',
                'goal' => 'Pass the check.',
                'estimated_minutes' => 5,
                'review_status' => 'Reviewed',
                'items' => array(
                    array(
                        'type' => 'lesson',
                        'title' => 'Lesson',
                        'required' => true,
                        'body' => 'Read this.'
                    ),
                    array(
                        'type' => 'quiz',
                        'title' => 'Check',
                        'required' => true,
                        'questions' => array(
                            $question('Q0', 0),
                            $question('Q1', 1),
                            $question('Q2', 2)
                        )
                    ),
                    array(
                        'type' => 'signoff',
                        'title' => 'Policy',
                        'required' => true,
                        'policy_text' => 'I accept the policy.'
                    )
                )
            );
        }

        /** A published module. Returns array(module_id, version_id). */
        public static function module(int $firm): array
        {
            $key = 'results-test-'.self::tag();
            $now = TrainingModel::now();
            $module_id = self::insert('training_modules', array(
                'company_id' => $firm,
                'module_key' => $key,
                'program_type_id' => 0,
                'title' => 'Results Test Module',
                'module_role' => 'monthly',
                'module_level' => 'Foundational',
                'topics' => '["phishing"]',
                'standards' => '[]',
                'summary' => 'Results test module.',
                'module_status' => 'Draft',
                'review_status' => 'Reviewed',
                'draft_content' => json_encode(self::module_content($key)),
                'date_created' => $now,
                'date_updated' => $now
            ));

            return array(
                $module_id,
                self::db()->publish_module($firm, $module_id, 0, 'results test')
            );
        }

        public static function program(int $firm, int $client, string $title): int
        {
            $now = TrainingModel::now();

            return self::insert('training_programs', array(
                'company_id' => $firm,
                'client_id' => $client,
                'program_kind' => 'Program',
                'title' => $title,
                'length_months' => 12,
                'program_status' => 'Active',
                'date_created' => $now,
                'date_updated' => $now
            ));
        }

        public static function slot(int $firm, int $program, int $month, string $kind, $module_id, int $required): int
        {
            $now = TrainingModel::now();

            return self::insert('training_program_slots', array(
                'company_id' => $firm,
                'program_id' => $program,
                'month_number' => $month,
                'slot_order' => 0,
                'slot_kind' => $kind,
                'module_id' => $module_id,
                'is_required' => $required,
                'slot_title' => $kind === 'Certificate' ? 'Certificate' : '',
                'date_created' => $now,
                'date_updated' => $now
            ));
        }

        public static function learner(int $firm, int $client, string $first, $manager_id = null, $user_id = null, int $is_manager = 0): int
        {
            $now = TrainingModel::now();

            return self::insert('training_learners', array(
                'company_id' => $firm,
                'client_id' => $client,
                'user_id' => $user_id,
                'first_name' => $first,
                'last_name' => 'Results',
                'email' => 'results-'.strtolower($first).'-'.self::tag().'@example.com',
                'department' => 'Testing',
                'job_title' => 'Tester',
                'manager_learner_id' => $manager_id,
                'is_manager' => $is_manager,
                'date_created' => $now,
                'date_updated' => $now
            ));
        }

        /** A learner found by fixed email, made once. */
        public static function fixed_learner(int $firm, int $client, string $email, string $first, $manager_id): int
        {
            $row = self::one('SELECT id FROM training_learners WHERE company_id = :c and client_id = :cl and email = :e', array(
                'c' => $firm,
                'cl' => $client,
                'e' => $email
            ));

            if ($row !== null) {
                return (int) $row['id'];
            }

            $now = TrainingModel::now();

            return self::insert('training_learners', array(
                'company_id' => $firm,
                'client_id' => $client,
                'first_name' => $first,
                'last_name' => 'Results',
                'email' => $email,
                'department' => '',
                'job_title' => '',
                'manager_learner_id' => $manager_id,
                'date_created' => $now,
                'date_updated' => $now
            ));
        }

        public static function enroll(int $firm, int $client, int $program, int $learner): int
        {
            $now = TrainingModel::now();

            return self::insert('training_enrollments', array(
                'company_id' => $firm,
                'client_id' => $client,
                'program_id' => $program,
                'learner_id' => $learner,
                'cycle_number' => 1,
                'enrolled_on' => date('Y-m-d'),
                'next_month_number' => 1,
                'enrollment_status' => 'Active',
                'date_created' => $now,
                'date_updated' => $now
            ));
        }

        public static function assign(int $firm, int $client, int $program, int $enrollment, int $learner, int $slot, $module_id, $version_id, string $kind, int $month, string $due, string $assigned = ''): int
        {
            $now = TrainingModel::now();

            return self::insert('training_assignments', array(
                'company_id' => $firm,
                'client_id' => $client,
                'program_id' => $program,
                'enrollment_id' => $enrollment,
                'learner_id' => $learner,
                'slot_id' => $slot,
                'module_id' => $module_id,
                'module_version_id' => $version_id,
                'assignment_kind' => $kind,
                'cycle_number' => 1,
                'month_number' => $month,
                'calendar_month' => substr($assigned === '' ? $now : $assigned, 0, 7),
                'assigned_at' => $assigned === '' ? $now : $assigned,
                'due_at' => $due,
                'assignment_status' => 'Assigned',
                'date_updated' => $now
            ));
        }

        public static function assignment(int $id): array
        {
            return self::one('SELECT * FROM training_assignments WHERE id = :id', array(
                'id' => $id
            ));
        }

        public static function attempt(int $firm, array $assignment, array $answers, int $correct, string $when, int $number, string $type = 'Attempt', $corrects = null): int
        {
            $score = round($correct * 100 / 3, 2);

            return self::insert('training_quiz_attempts', array(
                'company_id' => $firm,
                'assignment_id' => (int) $assignment['id'],
                'learner_id' => (int) $assignment['learner_id'],
                'module_version_id' => (int) $assignment['module_version_id'],
                'item_index' => 1,
                'attempt_number' => $number,
                'question_order' => '[]',
                'answers' => json_encode($answers),
                'correct_count' => $correct,
                'question_count' => 3,
                'score' => $score,
                'passing_score' => 60,
                'passed' => $score >= 60 ? 1 : 0,
                'entry_type' => $type,
                'corrects_id' => $corrects,
                'reason' => $type === 'Correction' ? 'Test correction' : '',
                'created_by' => 0,
                'date_created' => $when
            ));
        }

        /** Spreadsheet formula guard, written here independently of TrainingExport. */
        public static function guard(string $value): string
        {
            if ($value === '') {
                return $value;
            }
            if (strpos("\t\r", $value[0]) !== false) {
                return "'".$value;
            }
            $rest = preg_replace('/^[\s\x{00A0}\x{3000}]+/u', '', $value);
            $first = $rest === '' ? '' : mb_substr($rest, 0, 1, 'UTF-8');

            return in_array($first, array('=', '+', '-', '@', '|', "\u{FF1D}", "\u{FF0B}", "\u{FF0D}", "\u{FF20}"), true) ? "'".$value : $value;
        }

        public static function cell($value): string
        {
            if ($value === null) {
                return '';
            }

            return is_string($value) ? self::guard($value) : (string) $value;
        }

        /** CSV sections from a zip: section key => array(head, rows as column => value). */
        public static function read_csv_zip(string $bytes): array
        {
            $file = tempnam(sys_get_temp_dir(), 'rtz');
            file_put_contents($file, $bytes);
            $zip = new ZipArchive();
            Assert::true($zip->open($file) === true, 'CSV export is a readable zip');
            $out = array();

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                $text = $zip->getFromIndex($i);
                Assert::true(strpos($text, "\xEF\xBB\xBF") === 0, $name.' starts with a UTF-8 BOM');
                $handle = fopen('php://temp', 'r+');
                fwrite($handle, substr($text, 3));
                rewind($handle);
                $head = fgetcsv($handle, null, ',', '"', '');
                $rows = array();
                while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
                    if ($line === array(null)) {
                        continue;
                    }
                    $rows[] = array_combine($head, $line);
                }
                fclose($handle);
                $key = str_replace('-', '_', preg_replace('/^\d+-|\.csv$/', '', $name));
                $out[$key] = array(
                    'head' => $head,
                    'rows' => $rows
                );
            }

            $zip->close();
            @unlink($file);

            return $out;
        }

        /** XLSX sheets by name: array(head, rows as column => array(is_number, value)). */
        public static function read_xlsx(string $bytes): array
        {
            $file = tempnam(sys_get_temp_dir(), 'rtx');
            file_put_contents($file, $bytes);
            $zip = new ZipArchive();
            Assert::true($zip->open($file) === true, 'XLSX export is a readable zip');
            $book = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
            $out = array();
            $number = 0;

            foreach ($book->sheets->sheet as $sheet) {
                $number++;
                $xml = simplexml_load_string($zip->getFromName('xl/worksheets/sheet'.$number.'.xml'));
                $lines = array();
                foreach ($xml->sheetData->row as $row) {
                    $cells = array();
                    foreach ($row->c as $c) {
                        if ((string) $c['t'] === 'inlineStr') {
                            $cells[] = array(false, (string) $c->is->t);
                        } else {
                            $cells[] = array(true, (string) $c->v);
                        }
                    }
                    $lines[] = $cells;
                }
                $head = array_map(function ($cell) {
                    return $cell[1];
                }, array_shift($lines));
                $rows = array();
                foreach ($lines as $cells) {
                    $rows[] = array_combine($head, $cells);
                }
                $out[(string) $sheet['name']] = array(
                    'head' => $head,
                    'rows' => $rows
                );
            }

            $zip->close();
            @unlink($file);

            return $out;
        }

        /**
         * The rows each export section must hold, read straight from the
         * tables with their own queries: scope is "learner" or "client".
         */
        public static function expected(int $firm, string $scope, int $id, string $from, string $to): array
        {
            $where = $scope === 'learner' ? 'l.id = :s' : 'l.client_id = :s';
            $p = array(
                'c' => $firm,
                's' => $id,
                'f' => $from.' 00:00:00',
                't' => $to.' 23:59:59'
            );
            $learner = function (array $row) {
                return array(
                    'learner_id' => (int) $row['l_id'],
                    'learner_name' => $row['first_name'].' '.$row['last_name'],
                    'learner_email' => $row['email']
                );
            };
            $version = function ($version_id) {
                if ($version_id === null) {
                    return array(null, null);
                }
                $v = ResultsTestKit::one('SELECT version_number, title FROM training_module_versions WHERE id = :id', array(
                    'id' => $version_id
                ));
                return $v === null ? array(null, null) : array((int) $v['version_number'], $v['title']);
            };
            $out = array();

            $out['assignments'] = array();
            foreach (self::rows("SELECT a.*, l.id AS l_id, l.first_name, l.last_name, l.email FROM training_assignments a
                    JOIN training_learners l ON l.id = a.learner_id
                    WHERE a.company_id = :c and l.company_id = a.company_id and ".$where." and a.assigned_at BETWEEN :f and :t ORDER BY a.id", $p) as $a) {
                list($number, $vtitle) = $version($a['module_version_id']);
                $program = self::one('SELECT title FROM training_programs WHERE id = :id', array(
                    'id' => $a['program_id']
                ));
                $module = $a['module_id'] === null ? null : self::one('SELECT title FROM training_modules WHERE id = :id', array(
                    'id' => $a['module_id']
                ));
                $slot = $a['slot_id'] === null ? null : self::one('SELECT slot_title FROM training_program_slots WHERE id = :id', array(
                    'id' => $a['slot_id']
                ));
                $fix = self::one("SELECT completion_result FROM training_completions WHERE assignment_id = :id and entry_type = 'Correction' ORDER BY id DESC LIMIT 1", array(
                    'id' => $a['id']
                ));
                $out['assignments'][] = array_merge(array(
                    'assignment_id' => (int) $a['id']
                ), $learner($a), array(
                    'program_id' => (int) $a['program_id'],
                    'program' => $program['title'],
                    'cycle' => (int) $a['cycle_number'],
                    'month' => (int) $a['month_number'],
                    'calendar_month' => $a['calendar_month'],
                    'kind' => $a['assignment_kind'],
                    'module_title' => $vtitle ?? ($module['title'] ?? ($slot['slot_title'] ?? '')),
                    'module_version_id' => $a['module_version_id'],
                    'version_number' => $number,
                    'assigned_at' => $a['assigned_at'],
                    'due_at' => $a['due_at'],
                    'completed_at' => $a['completed_at'],
                    'status' => $a['assignment_status'],
                    'latest_correction' => $fix === null ? null : $fix['completion_result'],
                    'best_score' => $a['best_score']
                ));
            }

            $out['quiz_attempts'] = array();
            foreach (self::rows("SELECT q.*, l.id AS l_id, l.first_name, l.last_name, l.email FROM training_quiz_attempts q
                    JOIN training_learners l ON l.id = q.learner_id
                    WHERE q.company_id = :c and l.company_id = q.company_id and ".$where." and q.date_created BETWEEN :f and :t ORDER BY q.id", $p) as $q) {
                list($number, $vtitle) = $version($q['module_version_id']);
                $out['quiz_attempts'][] = array_merge(array(
                    'attempt_id' => (int) $q['id'],
                    'assignment_id' => (int) $q['assignment_id']
                ), $learner($q), array(
                    'module_version_id' => $q['module_version_id'],
                    'version_number' => $number,
                    'module_title' => $vtitle,
                    'item_index' => (int) $q['item_index'],
                    'attempt_number' => (int) $q['attempt_number'],
                    'entry_type' => $q['entry_type'],
                    'corrects_id' => $q['corrects_id'],
                    'score' => $q['score'],
                    'passing_score' => $q['passing_score'],
                    'passed' => (int) $q['passed'],
                    'correct_count' => (int) $q['correct_count'],
                    'question_count' => (int) $q['question_count'],
                    'answers' => $q['answers'],
                    'question_order' => $q['question_order'],
                    'reason' => $q['reason'],
                    'created_by' => (int) $q['created_by'],
                    'date_created' => $q['date_created']
                ));
            }

            $out['exercise_results'] = array();
            foreach (self::rows("SELECT x.*, l.id AS l_id, l.first_name, l.last_name, l.email FROM training_exercise_results x
                    JOIN training_learners l ON l.id = x.learner_id
                    WHERE x.company_id = :c and l.company_id = x.company_id and ".$where." and x.date_created BETWEEN :f and :t ORDER BY x.id", $p) as $x) {
                list($number, $vtitle) = $version($x['module_version_id']);
                $out['exercise_results'][] = array_merge(array(
                    'result_id' => (int) $x['id'],
                    'assignment_id' => (int) $x['assignment_id']
                ), $learner($x), array(
                    'module_version_id' => $x['module_version_id'],
                    'version_number' => $number,
                    'module_title' => $vtitle,
                    'item_index' => (int) $x['item_index'],
                    'exercise_type' => $x['exercise_type'],
                    'outcome' => $x['outcome'],
                    'response' => $x['response'],
                    'file_name' => $x['file_name'],
                    'entry_type' => $x['entry_type'],
                    'corrects_id' => $x['corrects_id'],
                    'reason' => $x['reason'],
                    'created_by' => (int) $x['created_by'],
                    'date_created' => $x['date_created']
                ));
            }

            $out['signoffs'] = array();
            foreach (self::rows("SELECT so.*, l.id AS l_id, l.first_name, l.last_name, l.email FROM training_signoffs so
                    JOIN training_learners l ON l.id = so.learner_id
                    WHERE so.company_id = :c and l.company_id = so.company_id and ".$where." and so.date_created BETWEEN :f and :t ORDER BY so.id", $p) as $s) {
                list($number, $vtitle) = $version($s['module_version_id']);
                $out['signoffs'][] = array_merge(array(
                    'signoff_id' => (int) $s['id'],
                    'assignment_id' => (int) $s['assignment_id']
                ), $learner($s), array(
                    'module_version_id' => $s['module_version_id'],
                    'version_number' => $number,
                    'module_title' => $vtitle,
                    'item_index' => (int) $s['item_index'],
                    'policy_text' => $s['policy_text'],
                    'signed_name' => $s['signed_name'],
                    'ip_address' => $s['ip_address'],
                    'entry_type' => $s['entry_type'],
                    'corrects_id' => $s['corrects_id'],
                    'reason' => $s['reason'],
                    'created_by' => (int) $s['created_by'],
                    'date_created' => $s['date_created']
                ));
            }

            $out['completions'] = array();
            foreach (self::rows("SELECT co.*, l.id AS l_id, l.first_name, l.last_name, l.email FROM training_completions co
                    JOIN training_learners l ON l.id = co.learner_id
                    WHERE co.company_id = :c and l.company_id = co.company_id and ".$where." and co.date_created BETWEEN :f and :t ORDER BY co.id", $p) as $co) {
                list($number) = $version($co['module_version_id']);
                $out['completions'][] = array_merge(array(
                    'completion_id' => (int) $co['id'],
                    'assignment_id' => (int) $co['assignment_id']
                ), $learner($co), array(
                    'module_version_id' => $co['module_version_id'],
                    'version_number' => $number,
                    'entry_type' => $co['entry_type'],
                    'completion_result' => $co['completion_result'],
                    'score' => $co['score'],
                    'corrects_id' => $co['corrects_id'],
                    'reason' => $co['reason'],
                    'created_by' => (int) $co['created_by'],
                    'date_created' => $co['date_created']
                ));
            }

            $out['certificates'] = array();
            foreach (self::rows("SELECT ce.*, l.id AS l_id, l.first_name, l.last_name, l.email FROM training_certificates ce
                    JOIN training_learners l ON l.id = ce.learner_id
                    WHERE ce.company_id = :c and l.company_id = ce.company_id and ".$where." and ce.issued_at BETWEEN :f and :t ORDER BY ce.id", $p) as $ce) {
                $program = self::one('SELECT title FROM training_programs WHERE id = :id', array(
                    'id' => $ce['program_id']
                ));
                $out['certificates'][] = array(
                    'certificate_id' => (int) $ce['id'],
                    'certificate_number' => $ce['certificate_number'],
                    'learner_id' => (int) $ce['l_id'],
                    'learner_name' => $ce['first_name'].' '.$ce['last_name'],
                    'learner_email' => $ce['email'],
                    'program_id' => (int) $ce['program_id'],
                    'program' => $program['title'] ?? null,
                    'assignment_id' => $ce['assignment_id'] === null ? null : (int) $ce['assignment_id'],
                    'certificate_title' => $ce['certificate_title'],
                    'period_label' => $ce['period_label'],
                    'issued_at' => $ce['issued_at']
                );
            }

            return $out;
        }

        /** Every section, row and value of both files equals the database. Returns rows compared. */
        public static function compare(array $expected, array $csv, array $xlsx, string $label): int
        {
            $compared = 0;

            foreach ($expected as $key => $rows) {
                $head = TrainingResultsModel::export_head($key);
                $sheet = TrainingResultsModel::EXPORT_SECTIONS[$key];
                Assert::true(isset($csv[$key]), $label.': CSV has '.$key);
                Assert::true(isset($xlsx[$sheet]), $label.': XLSX has sheet '.$sheet);
                Assert::same($head, $csv[$key]['head'], $label.': CSV '.$key.' columns');
                Assert::same($head, $xlsx[$sheet]['head'], $label.': XLSX '.$sheet.' columns');
                Assert::same(count($rows), count($csv[$key]['rows']), $label.': CSV '.$key.' row count');
                Assert::same(count($rows), count($xlsx[$sheet]['rows']), $label.': XLSX '.$sheet.' row count');
                foreach ($rows as $index => $row) {
                    Assert::same($head, array_keys($row), $label.': expected '.$key.' columns');
                    foreach ($row as $column => $value) {
                        $where = $label.' '.$key.' row '.$index.' '.$column;
                        Assert::same(self::cell($value), $csv[$key]['rows'][$index][$column], $where.' (CSV)');
                        list($is_number, $got) = $xlsx[$sheet]['rows'][$index][$column];
                        if ($is_number) {
                            Assert::true($value !== null && is_numeric($value) && abs((float) $value - (float) $got) < 0.000001, $where.' (XLSX number '.$got.' vs '.json_encode($value).')');
                        } else {
                            Assert::same(self::cell($value), $got, $where.' (XLSX)');
                        }
                    }
                    $compared++;
                }
            }

            return $compared;
        }

        /**
         * A learner in the seeded firm with every kind of record: some now,
         * some back in June 2025, with corrections and hostile text.
         */
        public static function rich_learner(): array
        {
            $firm = TrainingTestKit::firm_id();
            $alpha = TrainingTestKit::client_id('Alpha');
            list($module_id, $version_id) = self::module($firm);
            $program = self::program($firm, $alpha, '=Results Export Program '.self::tag());
            $slot = self::slot($firm, $program, 1, 'Module', $module_id, 1);
            $slot2 = self::slot($firm, $program, 2, 'Module', $module_id, 1);
            $learner = self::learner($firm, $alpha, 'Exporter');
            $enrollment = self::enroll($firm, $alpha, $program, $learner);
            $future = date('Y-m-d H:i:s', strtotime('+20 days'));
            $now_a = self::assignment(self::assign($firm, $alpha, $program, $enrollment, $learner, $slot, $module_id, $version_id, 'Module', 1, $future));
            $old_a = self::assignment(self::assign($firm, $alpha, $program, $enrollment, $learner, $slot2, $module_id, $version_id, 'Module', 2, '2025-07-10 10:00:00', self::PAST));
            $now = TrainingModel::now();
            $past = array();
            $current = array();
            $current[] = self::attempt($firm, $now_a, array('0' => 1, '1' => 1, '2' => 2), 2, $now, 1);
            $current[] = self::attempt($firm, $now_a, array('0' => 0, '1' => 1, '2' => 2), 3, $now, 2);
            $current[] = self::attempt($firm, $now_a, array('0' => 1, '1' => 1, '2' => 2), 3, $now, 1, 'Correction', $current[0]);
            $past[] = self::attempt($firm, $old_a, array('0' => 2, '1' => 0, '2' => 0), 0, self::PAST, 1);
            $current[] = self::insert('training_exercise_results', array(
                'company_id' => $firm,
                'assignment_id' => (int) $now_a['id'],
                'learner_id' => $learner,
                'module_version_id' => $version_id,
                'item_index' => 0,
                'exercise_type' => 'written',
                'response' => json_encode(array(
                    'text' => "Report it, \"always\".\nThen wait.",
                    'words' => 5
                )),
                'file_key' => '',
                'file_name' => '@SUM(A1:A9)',
                'outcome' => '+Submitted',
                'entry_type' => 'Result',
                'reason' => '',
                'created_by' => 0,
                'date_created' => $now
            ));
            $past[] = self::insert('training_exercise_results', array(
                'company_id' => $firm,
                'assignment_id' => (int) $old_a['id'],
                'learner_id' => $learner,
                'module_version_id' => $version_id,
                'item_index' => 0,
                'exercise_type' => 'checklist',
                'response' => '{"checked":[0,1]}',
                'file_key' => '',
                'file_name' => '',
                'outcome' => 'Completed',
                'entry_type' => 'Result',
                'reason' => '',
                'created_by' => 0,
                'date_created' => self::PAST
            ));
            $sign = self::insert('training_signoffs', array(
                'company_id' => $firm,
                'assignment_id' => (int) $now_a['id'],
                'learner_id' => $learner,
                'module_version_id' => $version_id,
                'item_index' => 2,
                'policy_text' => "I accept, \"fully\".\nSecond line with a comma, here.",
                'signed_name' => '=HYPERLINK("http://example.com","x")',
                'ip_address' => '203.0.113.9',
                'entry_type' => 'Signoff',
                'reason' => '',
                'created_by' => 0,
                'date_created' => $now
            ));
            $current[] = $sign;
            $current[] = self::insert('training_signoffs', array(
                'company_id' => $firm,
                'assignment_id' => (int) $now_a['id'],
                'learner_id' => $learner,
                'module_version_id' => $version_id,
                'item_index' => 2,
                'policy_text' => 'I accept, "fully".',
                'signed_name' => '',
                'ip_address' => '203.0.113.9',
                'entry_type' => 'Correction',
                'corrects_id' => $sign,
                'reason' => "-Wrong person signed\tby mistake",
                'created_by' => 0,
                'date_created' => $now
            ));
            $past[] = self::insert('training_signoffs', array(
                'company_id' => $firm,
                'assignment_id' => (int) $old_a['id'],
                'learner_id' => $learner,
                'module_version_id' => $version_id,
                'item_index' => 2,
                'policy_text' => 'Old policy.',
                'signed_name' => 'Old Name',
                'ip_address' => '198.51.100.1',
                'entry_type' => 'Signoff',
                'reason' => '',
                'created_by' => 0,
                'date_created' => self::PAST
            ));
            $learners_model = new TrainingLearnersModel();
            $learners_model->complete_assignment($firm, $now_a, 0);
            $completion = self::one("SELECT id FROM training_completions WHERE assignment_id = :a and entry_type = 'Completion'", array(
                'a' => (int) $now_a['id']
            ));
            $results = new TrainingResultsModel();
            $results->correct_completion($firm, (int) $completion['id'], 'Void', "\tTab led reason", 0);
            $past[] = self::insert('training_completions', array(
                'company_id' => $firm,
                'client_id' => $alpha,
                'assignment_id' => (int) $old_a['id'],
                'learner_id' => $learner,
                'module_version_id' => $version_id,
                'entry_type' => 'Completion',
                'completion_result' => 'Completed',
                'score' => '66.67',
                'created_by' => 0,
                'date_created' => self::PAST
            ));
            $past[] = self::insert('training_certificates', array(
                'company_id' => $firm,
                'client_id' => $alpha,
                'program_id' => $program,
                'enrollment_id' => $enrollment,
                'learner_id' => $learner,
                'assignment_id' => null,
                'certificate_number' => 'TC-TEST-'.strtoupper(self::tag()),
                'certificate_title' => '+Results Old Certificate',
                'period_label' => 'Year 1',
                'issued_at' => self::PAST
            ));

            return array(
                'firm' => $firm,
                'alpha' => $alpha,
                'learner' => $learner,
                'program' => $program,
                'now_assignment' => (int) $now_a['id'],
                'old_assignment' => (int) $old_a['id'],
                'signoff' => $sign
            );
        }

        public static function server_up(): bool
        {
            $socket = @fsockopen('localhost', 8093, $errno, $errstr, 1);

            if ($socket === false) {
                fwrite(STDERR, "SKIP (dev server on :8093 not running) results HTTP tests\n");
                return false;
            }

            fclose($socket);

            return is_file(self::HELPER_DIR.'/thttp.py');
        }

        /** Runs a Python script with thttp.py and a fetch(client, path) helper; it fills OUT. */
        public static function python(string $script, array $input): array
        {
            $dir = sys_get_temp_dir().'/results-test-'.self::tag();
            mkdir($dir, 0700);
            $file = $dir.'/drive.py';
            $prelude = "import sys, json, base64, urllib.request, urllib.error\n"
                ."sys.path.insert(0, '".self::HELPER_DIR."')\n"
                ."from thttp import Client, BASE\n"
                ."INPUT = json.loads(open(sys.argv[1]).read())\n"
                ."OUT = {}\n"
                ."def fetch(c, path):\n"
                ."    try:\n"
                ."        r = c.opener.open(BASE + path)\n"
                ."        return {'status': r.status, 'type': r.headers.get('Content-Type', ''), 'disposition': r.headers.get('Content-Disposition', ''), 'body': base64.b64encode(r.read()).decode()}\n"
                ."    except urllib.error.HTTPError as e:\n"
                ."        return {'status': e.code, 'type': e.headers.get('Content-Type', ''), 'disposition': e.headers.get('Content-Disposition', ''), 'body': ''}\n";
            file_put_contents($file, $prelude.$script."\nprint(json.dumps(OUT))\n");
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
    }
}

return array(
    'formula injection guard prefixes every risky first character' => function () {
        foreach (array('=1+1', '+1', '-1', '@SUM(A1)', "\tx", "\rx") as $risky) {
            Assert::same("'".$risky, TrainingExport::safe($risky), 'guarded '.json_encode($risky));
            Assert::same("'".$risky, TrainingExport::csv_value($risky), 'CSV guarded '.json_encode($risky));
            Assert::same("'".$risky, TrainingExport::xlsx_value('reason', $risky), 'XLSX guarded '.json_encode($risky));
        }
        foreach (array('', 'Plain', 'a=b', '1-2', "'quoted") as $fine) {
            Assert::same($fine, TrainingExport::safe($fine), 'unchanged '.json_encode($fine));
        }
        foreach (array(" =1+1", "\n=HYPERLINK(\"x\")", "  \n @cmd", "\u{FF1D}1+1", "\u{FF0B}1", "\u{FF0D}1", "\u{FF20}SUM(A1)", "|cmd", " \u{FF1D}x", "\u{3000}=x") as $risky) {
            Assert::same("'".$risky, TrainingExport::safe($risky), 'guarded after whitespace or full width '.json_encode($risky));
            Assert::same("'".$risky, TrainingExport::csv_value($risky), 'CSV guarded '.json_encode($risky));
        }
        foreach (array('   ', ' Plain', "\nline", 'x|y') as $fine) {
            Assert::same($fine, TrainingExport::safe($fine), 'unchanged '.json_encode($fine));
        }
        Assert::same(7, TrainingExport::xlsx_value('item_index', 7), 'integers stay numbers');
        Assert::same(85.5, TrainingExport::xlsx_value('score', '85.50'), 'scores become numbers in XLSX');
        Assert::same('85.50', TrainingExport::csv_value('85.50'), 'scores stay exact in CSV');
    },
    'dates are validated strictly' => function () {
        Assert::same('2026-02-28', TrainingExport::valid_date('2026-02-28'), 'real date');
        foreach (array('2026-02-30', '2026-13-01', '26-01-01', '2026-1-1', 0, '', '2026-01-01x') as $bad) {
            Assert::same(null, TrainingExport::valid_date($bad), 'rejected '.json_encode($bad));
        }
    },
    'period labels' => function () {
        Assert::same('Year 1', TrainingResultsModel::period_label(12, 1), 'year one');
        Assert::same('Year 2', TrainingResultsModel::period_label(12, 2), 'year two');
        Assert::same('Months 1 to 6', TrainingResultsModel::period_label(6, 1), 'half year');
        Assert::same('Months 1 to 6, Cycle 3', TrainingResultsModel::period_label(6, 3), 'later cycle');
    },
    'certificate issued once, only when required work is done, and later when overdue work completes' => function () {
        if (!TrainingTestKit::db_ready('results certificate')) {
            return;
        }
        $k = 'ResultsTestKit';
        $firm = TrainingTestKit::firm_id();
        $alpha = TrainingTestKit::client_id('Alpha');
        list($module_id, $version_id) = $k::module($firm);
        $title = 'Results Certificate Program '.$k::tag();
        $program = $k::program($firm, $alpha, $title);
        $learner = $k::learner($firm, $alpha, 'Certified');
        $enrollment = $k::enroll($firm, $alpha, $program, $learner);
        $future = date('Y-m-d H:i:s', strtotime('+20 days'));
        $past_due = date('Y-m-d H:i:s', strtotime('-5 days'));
        $m1 = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 1, 'Module', $module_id, 1), $module_id, $version_id, 'Module', 1, $future);
        $m2 = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 2, 'Module', $module_id, 1), $module_id, $version_id, 'Module', 2, $past_due);
        $optional = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 3, 'Module', $module_id, 0), $module_id, $version_id, 'Module', 3, $future);
        $cancelled = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 3, 'Assessment', $module_id, 1), $module_id, $version_id, 'Assessment', 3, $past_due);
        $k::db()->sql("UPDATE training_assignments SET assignment_status = 'Cancelled' WHERE id = :id", array(
            'id' => $cancelled
        ));
        $later = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 4, 'Module', $module_id, 1), $module_id, $version_id, 'Module', 4, $future);
        $cert = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 3, 'Certificate', null, 1), null, null, 'Certificate', 3, $future);
        $results = new TrainingResultsModel();
        $learners_model = new TrainingLearnersModel();
        $count = function () use ($k, $cert) {
            return (int) $k::one('SELECT COUNT(*) AS n FROM training_certificates WHERE assignment_id = :a', array(
                'a' => $cert
            ))['n'];
        };

        Assert::same(false, $results->on_certificate_due($firm, $cert), 'not issued while required work is open');
        Assert::same(0, $count(), 'no certificate yet');
        Assert::same(array($m1, $m2), $results->certificate_blockers($firm, $k::assignment($cert)), 'blocked by the two required months only');

        Assert::true($learners_model->complete_assignment($firm, $k::assignment($m1), 0), 'month 1 completes');
        Assert::same(0, $count(), 'still waiting for the overdue month 2');
        Assert::same('Assigned', $k::assignment($cert)['assignment_status'], 'certificate assignment still open');

        Assert::true($learners_model->complete_assignment($firm, $k::assignment($m2), 0), 'overdue month 2 completes late');
        Assert::same(1, $count(), 'issued when the last required work completed');
        $row = $k::one('SELECT * FROM training_certificates WHERE assignment_id = :a', array(
            'a' => $cert
        ));
        Assert::same($title, $row['certificate_title'], 'title from the program');
        Assert::same('Months 1 to 3', $row['period_label'], 'period label');
        Assert::same($learner, (int) $row['learner_id'], 'for the learner');
        Assert::same($enrollment, (int) $row['enrollment_id'], 'for the enrollment');
        Assert::true((bool) preg_match('/^TC-\d{8}-[0-9A-F]{8}$/', $row['certificate_number']), 'certificate number format');
        Assert::same('Completed', $k::assignment($cert)['assignment_status'], 'certificate assignment completed');
        Assert::same('Assigned', $k::assignment($optional)['assignment_status'], 'optional work never needed');
        Assert::same('Assigned', $k::assignment($later)['assignment_status'], 'later month never needed');

        Assert::same(false, $results->on_certificate_due($firm, $cert), 'second call issues nothing');
        Assert::same(0, $results->on_assignment_completed($firm, $m1), 're-check issues nothing');
        $learners_model->complete_assignment($firm, $k::assignment($later), 0);
        Assert::same(1, $count(), 'exactly one certificate');
        Assert::same(1, (int) $k::one('SELECT COUNT(*) AS n FROM training_certificates WHERE enrollment_id = :e', array(
            'e' => $enrollment
        ))['n'], 'one certificate for the enrollment');

        $other_firm = $k::other_firm();
        Assert::same(false, $results->on_certificate_due($other_firm, $cert), 'another firm cannot trigger it');
        Assert::same(null, $results->get_certificate($other_firm, (int) $row['id']), 'another firm cannot load it');

    },
    'a voided completion holds the certificate back until reinstated' => function () {
        if (!TrainingTestKit::db_ready('results certificate void')) {
            return;
        }
        $k = 'ResultsTestKit';
        $firm = TrainingTestKit::firm_id();
        $alpha = TrainingTestKit::client_id('Alpha');
        list($module_id, $version_id) = $k::module($firm);
        $program = $k::program($firm, $alpha, 'Results Void Program '.$k::tag());
        $learner = $k::learner($firm, $alpha, 'Voided');
        $enrollment = $k::enroll($firm, $alpha, $program, $learner);
        $future = date('Y-m-d H:i:s', strtotime('+20 days'));
        $m1 = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 1, 'Module', $module_id, 1), $module_id, $version_id, 'Module', 1, $future);
        $m2 = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 2, 'Module', $module_id, 1), $module_id, $version_id, 'Module', 2, $future);
        $cert = $k::assign($firm, $alpha, $program, $enrollment, $learner, $k::slot($firm, $program, 2, 'Certificate', null, 1), null, null, 'Certificate', 2, $future);
        $results = new TrainingResultsModel();
        $learners_model = new TrainingLearnersModel();
        $learners_model->complete_assignment($firm, $k::assignment($m1), 0);
        $completion = $k::one("SELECT * FROM training_completions WHERE assignment_id = :a and entry_type = 'Completion'", array(
            'a' => $m1
        ));
        list($error) = $results->correct_completion($firm, (int) $completion['id'], 'Void', 'Completed by someone else', 0);
        Assert::same('', $error, 'void accepted');
        $learners_model->complete_assignment($firm, $k::assignment($m2), 0);
        Assert::same(null, $results->certificate_for_assignment($firm, $cert), 'voided month 1 holds the certificate');
        list($error) = $results->correct_completion($firm, (int) $completion['id'], 'Reinstate', 'Confirmed with the learner', 0);
        Assert::same('', $error, 'reinstate accepted');
        Assert::true($results->certificate_for_assignment($firm, $cert) !== null, 'reinstating issues the certificate');
    },
    'most missed questions computed against the version content' => function () {
        if (!TrainingTestKit::db_ready('results most missed')) {
            return;
        }
        $k = 'ResultsTestKit';
        $firm = $k::other_firm();
        list($module_id, $version_id) = $k::module($firm);
        $program = $k::program($firm, 0, 'Results Missed Program '.$k::tag());
        $slot = $k::slot($firm, $program, 1, 'Module', $module_id, 1);
        $future = date('Y-m-d H:i:s', strtotime('+20 days'));
        $now = TrainingModel::now();
        $assignments = array();
        foreach (array('Ann', 'Ben') as $name) {
            $learner = $k::learner($firm, 0, $name);
            $enrollment = $k::enroll($firm, 0, $program, $learner);
            $assignments[] = $k::assignment($k::assign($firm, 0, $program, $enrollment, $learner, $slot, $module_id, $version_id, 'Module', 1, $future));
        }
        $first = $k::attempt($firm, $assignments[0], array('0' => 0, '1' => 2, '2' => 0), 1, $now, 1);
        $k::attempt($firm, $assignments[0], array('0' => 1, '1' => 2, '2' => 2), 1, $now, 2);
        $k::attempt($firm, $assignments[1], array('0' => 0, '1' => 0, '2' => 1), 1, $now, 1);
        $k::attempt($firm, $assignments[1], array('0' => 0, '1' => 1, '2' => 0), 2, $now, 2);
        $k::attempt($firm, $assignments[1], array('0' => 1, '1' => 0, '2' => 0), 0, $k::PAST, 3);
        $k::attempt($firm, $assignments[0], array('0' => 1, '1' => 1, '2' => 1), 1, $now, 1, 'Correction', $first);
        $results = new TrainingResultsModel();
        $missed = $results->most_missed($firm, 0, $program, '2026-01-01', date('Y-m-d', strtotime('+1 day')));
        $pick = function (array $rows) {
            $out = array();
            foreach ($rows as $row) {
                $out[] = array(
                    $row['question_index'],
                    $row['prompt'],
                    $row['answered'],
                    $row['wrong'],
                    $row['wrong_rate'],
                    $row['top_wrong_text'],
                    $row['top_wrong_count'],
                    $row['correct_text'],
                    $row['module_version_id'],
                    $row['item_index']
                );
            }
            return $out;
        };
        Assert::same(array(
            array(1, 'Results Q1', 4, 3, 75, 'Q1 C', 2, 'Q1 B', $version_id, 1),
            array(2, 'Results Q2', 4, 3, 75, 'Q2 A', 2, 'Q2 C', $version_id, 1),
            array(0, 'Results Q0', 4, 1, 25, 'Q0 B', 1, 'Q0 A', $version_id, 1)
        ), $pick($missed), 'crafted set in range, corrections ignored');
        $wide = $results->most_missed($firm, 0, $program, '2025-01-01', date('Y-m-d', strtotime('+1 day')));
        Assert::same(array(
            array(1, 'Results Q1', 5, 4, 80, 'Q1 A', 2, 'Q1 B', $version_id, 1),
            array(2, 'Results Q2', 5, 4, 80, 'Q2 A', 3, 'Q2 C', $version_id, 1),
            array(0, 'Results Q0', 5, 2, 40, 'Q0 B', 2, 'Q0 A', $version_id, 1)
        ), $pick($wide), 'wider range takes in the June 2025 attempt');
        Assert::same(array(), $results->most_missed(TrainingTestKit::firm_id(), 0, $program, '2025-01-01', '2027-01-01'), 'another firm sees nothing');
    },
    'learner export over HTTP matches the database exactly, CSV and XLSX, with date ranges' => function () {
        if (!TrainingTestKit::db_ready('results learner export') || !ResultsTestKit::server_up()) {
            return;
        }
        $k = 'ResultsTestKit';
        $world = $k::rich_learner();
        $completion = $k::one("SELECT id FROM training_completions WHERE assignment_id = :a and entry_type = 'Completion'", array(
            'a' => $world['now_assignment']
        ));
        (new TrainingResultsModel())->correct_completion($world['firm'], (int) $completion['id'], 'Reinstate', 'Second look', 0);
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $ranges = array(
            'current' => array('2026-01-01', $tomorrow),
            'june' => array('2025-06-01', '2025-06-30'),
            'all' => array('2020-01-01', $tomorrow)
        );
        $paths = array();
        foreach ($ranges as $name => $range) {
            foreach (array('csv', 'xlsx') as $format) {
                $paths[$name.'_'.$format] = '/training/export/learner/'.$world['learner'].'/from/'.$range[0].'/to/'.$range[1].'/format/'.$format;
            }
        }
        $paths['bad_date'] = '/training/export/learner/'.$world['learner'].'/from/2026-02-30/to/'.$tomorrow.'/format/csv';
        $paths['backwards'] = '/training/export/learner/'.$world['learner'].'/from/'.$tomorrow.'/to/2026-01-01/format/csv';
        $paths['bad_format'] = '/training/export/learner/'.$world['learner'].'/from/2026-01-01/to/'.$tomorrow.'/format/pdf';
        $out = $k::python(<<<'PY'
admin = Client('training-admin')
for name, path in INPUT['paths'].items():
    OUT[name] = fetch(admin, path)
staff = Client('training-staff')
OUT['staff'] = fetch(staff, INPUT['paths']['current_csv'])
learner = Client('training-learner')
OUT['learner'] = fetch(learner, INPUT['paths']['current_csv'])
OUT['learner_client'] = fetch(learner, '/training/export/client/' + str(INPUT['alpha']) + '/from/2026-01-01/to/2026-12-31/format/csv')
PY
        , array(
            'paths' => $paths,
            'alpha' => $world['alpha']
        ));
        $total = 0;
        foreach ($ranges as $name => $range) {
            $csv = $out[$name.'_csv'];
            $xlsx = $out[$name.'_xlsx'];
            Assert::same(200, $csv['status'], $name.' CSV served');
            Assert::same(200, $xlsx['status'], $name.' XLSX served');
            Assert::true(strpos($csv['type'], 'application/zip') === 0, $name.' CSV is a zip of CSVs');
            Assert::true(strpos($xlsx['type'], 'spreadsheetml') !== false, $name.' XLSX type');
            $expected = $k::expected($world['firm'], 'learner', $world['learner'], $range[0], $range[1]);
            $total += $k::compare($expected, $k::read_csv_zip(base64_decode($csv['body'])), $k::read_xlsx(base64_decode($xlsx['body'])), 'learner '.$name);
        }
        $current = $k::expected($world['firm'], 'learner', $world['learner'], $ranges['current'][0], $ranges['current'][1]);
        $june = $k::expected($world['firm'], 'learner', $world['learner'], $ranges['june'][0], $ranges['june'][1]);
        $all = $k::expected($world['firm'], 'learner', $world['learner'], $ranges['all'][0], $ranges['all'][1]);
        Assert::same(array($world['now_assignment']), array_column($current['assignments'], 'assignment_id'), 'current range holds only the new assignment');
        Assert::same(array($world['old_assignment']), array_column($june['assignments'], 'assignment_id'), 'June range holds only the old assignment');
        foreach (array_keys($all) as $section) {
            Assert::same(count($all[$section]), count($current[$section]) + count($june[$section]), $section.' splits cleanly across the two ranges');
        }
        Assert::same(array(3, 1, 2, 1, 1, 0), array(
            count($current['quiz_attempts']),
            count($june['quiz_attempts']),
            count($current['signoffs']),
            count($june['signoffs']),
            count($june['certificates']),
            count($current['certificates'])
        ), 'record counts per range');
        $csv = $k::read_csv_zip(base64_decode($out['current_csv']['body']));
        $xlsx = $k::read_xlsx(base64_decode($out['current_xlsx']['body']));
        $signed = array_column($csv['signoffs']['rows'], 'signed_name', 'signoff_id');
        Assert::same('\'=HYPERLINK("http://example.com","x")', $signed[(string) $world['signoff']], 'CSV formula neutralised');
        Assert::same('\'=HYPERLINK("http://example.com","x")', $xlsx['Sign-Offs']['rows'][0]['signed_name'][1], 'XLSX formula neutralised');
        Assert::same("'@SUM(A1:A9)", $csv['exercise_results']['rows'][0]['file_name'], 'at sign neutralised');
        Assert::same("'+Submitted", $csv['exercise_results']['rows'][0]['outcome'], 'plus neutralised');
        Assert::same("'\tTab led reason", $csv['completions']['rows'][1]['reason'], 'tab neutralised');
        Assert::true(strpos($csv['assignments']['rows'][0]['program'], "'=") === 0, 'program title neutralised');
        Assert::same('Reinstated', $csv['assignments']['rows'][0]['latest_correction'], 'latest correction exported');
        Assert::same("I accept, \"fully\".\nSecond line with a comma, here.", $csv['signoffs']['rows'][0]['policy_text'], 'policy text with quotes, comma and newline survives');
        Assert::true($total >= 14, 'compared every row ('.$total.')');
        foreach (array('bad_date', 'backwards', 'bad_format') as $bad) {
            Assert::same(404, $out[$bad]['status'], $bad.' refused');
        }
        Assert::same(200, $out['staff']['status'], 'firm staff may export');
        Assert::same(403, $out['learner']['status'], 'a learner may not export');
        Assert::same(403, $out['learner_client']['status'], 'a learner may not export a client');
    },
    'client export matches the database exactly and stays inside the client and firm' => function () {
        if (!TrainingTestKit::db_ready('results client export')) {
            return;
        }
        $k = 'ResultsTestKit';
        $firm = $k::other_firm();
        list($module_id, $version_id) = $k::module($firm);
        $program = $k::program($firm, 0, 'Results Client Export '.$k::tag());
        $slot = $k::slot($firm, $program, 1, 'Module', $module_id, 1);
        $future = date('Y-m-d H:i:s', strtotime('+20 days'));
        $now = TrainingModel::now();
        foreach (array('Cara', 'Dev') as $name) {
            $learner = $k::learner($firm, 0, $name);
            $enrollment = $k::enroll($firm, 0, $program, $learner);
            $a = $k::assignment($k::assign($firm, 0, $program, $enrollment, $learner, $slot, $module_id, $version_id, 'Module', 1, $future));
            $k::attempt($firm, $a, array('0' => 0, '1' => 1, '2' => 2), 3, $now, 1);
            $k::insert('training_signoffs', array(
                'company_id' => $firm,
                'assignment_id' => (int) $a['id'],
                'learner_id' => $learner,
                'module_version_id' => $version_id,
                'item_index' => 2,
                'policy_text' => 'Policy for '.$name,
                'signed_name' => $name.' Results',
                'ip_address' => '192.0.2.1',
                'entry_type' => 'Signoff',
                'reason' => '',
                'created_by' => 0,
                'date_created' => $now
            ));
            (new TrainingLearnersModel())->complete_assignment($firm, $a, 0);
        }
        $old = $k::assignment($k::assign($firm, 0, $program, $enrollment, $learner, $slot, $module_id, $version_id, 'Assessment', 1, '2025-07-01 00:00:00', $k::PAST));
        $k::attempt($firm, $old, array('0' => 1, '1' => 1, '2' => 1), 1, $k::PAST, 1);
        $now_row = $k::db()->get_firm($firm);
        $results = new TrainingResultsModel();
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        foreach (array(array('2026-01-01', $tomorrow), array('2025-06-01', '2025-06-30'), array('2020-01-01', $tomorrow)) as $range) {
            $sections = $results->export_sections($firm, 0, 0, $range[0], $range[1]);
            $csv = $k::read_csv_zip(TrainingExport::csv_zip($sections));
            $xlsx = $k::read_xlsx(TrainingExport::xlsx($sections, ReportRenderer::brand($now_row)));
            $expected = $k::expected($firm, 'client', 0, $range[0], $range[1]);
            Assert::true(count($expected['assignments']) > 0, 'client range has assignments');
            $k::compare($expected, $csv, $xlsx, 'client '.$range[0]);
            foreach ($expected['assignments'] as $row) {
                $owner = $k::one('SELECT company_id, client_id FROM training_learners WHERE id = :id', array(
                    'id' => $row['learner_id']
                ));
                Assert::same(array($firm, 0), array((int) $owner['company_id'], (int) $owner['client_id']), 'only the own team of this firm');
            }
        }
        $june = $results->export_sections($firm, 0, 0, '2025-06-01', '2025-06-30');
        Assert::true(in_array((int) $old['id'], array_map('intval', array_column($june['assignments']['rows'], 'assignment_id')), true), 'June range includes the old assignment');
        $current = $results->export_sections($firm, 0, 0, '2026-01-01', $tomorrow);
        Assert::true(!in_array((int) $old['id'], array_map('intval', array_column($current['assignments']['rows'], 'assignment_id')), true), 'current range leaves out the old assignment');
        $seeded = $results->export_sections(TrainingTestKit::firm_id(), 0, 0, '2020-01-01', $tomorrow);
        foreach ($seeded['assignments']['rows'] as $row) {
            Assert::true((int) $row['program_id'] !== $program, 'another firm export never includes this firm');
        }
    },
    'corrections append, never change originals, and are reflected' => function () {
        if (!TrainingTestKit::db_ready('results corrections')) {
            return;
        }
        $k = 'ResultsTestKit';
        $world = $k::rich_learner();
        $firm = $world['firm'];
        $results = new TrainingResultsModel();
        $completion = $k::one("SELECT * FROM training_completions WHERE assignment_id = :a and entry_type = 'Completion'", array(
            'a' => $world['now_assignment']
        ));
        $before = $k::rows('SELECT * FROM training_completions WHERE id = :id', array(
            'id' => (int) $completion['id']
        ));
        $records = $results->learner_records($firm, $world['learner']);
        $state = array_column($records['completions'], 'state', 'id');
        Assert::same('Voided', $state[(int) $completion['id']], 'voided completion shows as voided');
        $status = array_column($records['assignments'], 'effective_status', 'id');
        Assert::same('Voided', $status[$world['now_assignment']], 'assignment effective status honors the void');
        $summary = $results->client_results($firm, $world['alpha'], $world['program'], '2026-01-01', date('Y-m-d', strtotime('+1 day')));
        Assert::same(0, $summary['programs'][0]['completed'], 'voided completion not counted');
        list($error) = $results->correct_completion($firm, (int) $completion['id'], 'Void', 'Again', 0);
        Assert::same('This completion is already voided.', $error, 'cannot void twice');
        list($error, $fix) = $results->correct_completion($firm, (int) $completion['id'], 'Reinstate', 'Checked', 5);
        Assert::same('', $error, 'reinstated');
        $row = $k::one('SELECT * FROM training_completions WHERE id = :id', array(
            'id' => $fix
        ));
        Assert::same(array('Correction', 'Reinstated', (int) $completion['id'], 'Checked', 5), array($row['entry_type'], $row['completion_result'], (int) $row['corrects_id'], $row['reason'], (int) $row['created_by']), 'correction row');
        Assert::same($before, $k::rows('SELECT * FROM training_completions WHERE id = :id', array(
            'id' => (int) $completion['id']
        )), 'original completion unchanged');
        $summary = $results->client_results($firm, $world['alpha'], $world['program'], '2026-01-01', date('Y-m-d', strtotime('+1 day')));
        Assert::same(1, $summary['programs'][0]['completed'], 'reinstated completion counted again');

        $attempt = $k::one("SELECT * FROM training_quiz_attempts WHERE assignment_id = :a and entry_type = 'Attempt' and attempt_number = 2", array(
            'a' => $world['now_assignment']
        ));
        list($error, $fix) = $results->correct_quiz_attempt($firm, (int) $attempt['id'], 40, 'Question two was wrong', 5);
        Assert::same('', $error, 'score corrected');
        $attempts = array_column($results->learner_records($firm, $world['learner'])['attempts'], null, 'id');
        Assert::same(0, $attempts[(int) $attempt['id']]['effective_passed'], 'corrected attempt now fails');
        Assert::same('40.00', $attempts[(int) $attempt['id']]['effective_score'], 'corrected score shown');
        Assert::same('100.00', $attempts[(int) $attempt['id']]['score'], 'original score kept');
        $scores = $results->effective_best_scores($firm, array($world['now_assignment']));
        Assert::same(100.0, $scores[$world['now_assignment']], 'best score comes from the corrected first attempt (100)');

        $signoffs = array_column($results->learner_records($firm, $world['learner'])['signoffs'], null, 'id');
        Assert::same('Voided', $signoffs[$world['signoff']]['state'], 'voided sign-off');
        list($error) = $results->correct_signoff($firm, $world['signoff'], 'Reinstate', 'Signature confirmed', 5);
        Assert::same('', $error, 'sign-off reinstated');
        $signoffs = array_column($results->learner_records($firm, $world['learner'])['signoffs'], null, 'id');
        Assert::same('Signed', $signoffs[$world['signoff']]['state'], 'reinstated sign-off');
        Assert::same(2, count($signoffs[$world['signoff']]['corrections']), 'both corrections listed');
        $original = $k::one('SELECT signed_name, entry_type FROM training_signoffs WHERE id = :id', array(
            'id' => $world['signoff']
        ));
        Assert::same('=HYPERLINK("http://example.com","x")', $original['signed_name'], 'original sign-off unchanged');

        list($error) = $results->correct_signoff($k::other_firm(), $world['signoff'], 'Void', 'x', 0);
        Assert::same('Record not found.', $error, 'another firm cannot correct it');
        list($error) = $results->correct_quiz_attempt($firm, (int) $attempt['id'], 101, 'x', 0);
        Assert::same('Enter a score from 0 to 100.', $error, 'score range enforced');
    },
    'another attempt can be allowed with a reason, and a passing correction completes the training' => function () {
        if (!TrainingTestKit::db_ready('results allow attempt')) {
            return;
        }
        $k = 'ResultsTestKit';
        $firm = TrainingTestKit::firm_id();
        $client = TrainingTestKit::client_id('Alpha');
        list($module_id, $version_id) = $k::module($firm);
        $program = $k::program($firm, $client, 'Results Allow Attempt '.$k::tag());
        $k::db()->write_setting($firm, 'Program', $program, 'retake_limit', 1, 0);
        $slot = $k::slot($firm, $program, 1, 'Module', $module_id, 1);
        $learner = $k::learner($firm, $client, 'Retry');
        $enrollment = $k::enroll($firm, $client, $program, $learner);
        $assignment_id = $k::assign($firm, $client, $program, $enrollment, $learner, $slot, $module_id, $version_id, 'Module', 1, date('Y-m-d H:i:s', strtotime('+20 days')));
        $assignment = $k::assignment($assignment_id);
        $first = $k::attempt($firm, $assignment, array(), 0, TrainingModel::now(), 1);
        $second = $k::attempt($firm, $assignment, array(), 1, TrainingModel::now(), 2);
        $learners = new TrainingLearnersModel();
        $results = new TrainingResultsModel();

        $standing = $learners->quiz_standing($firm, $assignment_id, 1);
        Assert::same(array(2, 0, false, 2), array($standing['used'], $standing['grants'], $standing['passed'], $standing['last_number']), 'two attempts used, none allowed extra');
        Assert::same(0, $learners->add_quiz_attempt($firm, $assignment, 1, 2, array(), array(), array(
            'correct_count' => 3,
            'question_count' => 3,
            'score' => 100,
            'passing_score' => 60,
            'passed' => true
        ), 0), 'a second attempt 2 is refused by the unique key');

        $attempts = array_column($results->learner_records($firm, $learner)['attempts'], null, 'id');
        Assert::true($attempts[$second]['can_allow'] && !$attempts[$first]['can_allow'], 'only the latest attempt offers Allow Another Attempt');

        list($error) = $results->allow_quiz_attempt($firm, $assignment_id, 0, 'Not a quiz', 0);
        Assert::same('That quiz was not found.', $error, 'only quiz items');
        list($error) = $results->allow_quiz_attempt($k::other_firm(), $assignment_id, 1, 'x', 0);
        Assert::same('Record not found.', $error, 'another firm cannot allow it');
        list($error, $grant) = $results->allow_quiz_attempt($firm, $assignment_id, 1, 'Learner was interrupted', 5);
        Assert::same('', $error, 'attempt allowed');
        $row = $k::one('SELECT * FROM training_quiz_attempts WHERE id = :id', array(
            'id' => $grant
        ));
        Assert::same(array('Correction', null, 'Learner was interrupted', 5), array($row['entry_type'], $row['corrects_id'], $row['reason'], (int) $row['created_by']), 'grant is an appended correction');
        $standing = $learners->quiz_standing($firm, $assignment_id, 1);
        Assert::same(1, $standing['grants'], 'one extra attempt');
        Assert::same(3, 1 + 1 + $standing['grants'], 'allowance is retake limit plus grants');
        $attempts = array_column($results->learner_records($firm, $learner)['attempts'], null, 'id');
        Assert::same(1, $attempts[$second]['extra_attempts'], 'extra attempts shown');
        Assert::same(array($first, $second), array_keys($attempts), 'grant is not listed as an attempt');
        Assert::same(array(), $results->effective_best_scores($firm, array($assignment_id)), 'grant changes no score');

        $learners->save_progress($firm, $assignment, 0, 'Done', array());
        $learners->save_progress($firm, $assignment, 2, 'Done', array());
        list($error) = $results->correct_quiz_attempt($firm, $second, 90, 'Question two was marked wrong in error', 5);
        Assert::same('', $error, 'score corrected');
        $standing = $learners->quiz_standing($firm, $assignment_id, 1);
        Assert::true($standing['passed'], 'a passing correction counts as a pass');
        $after = $k::assignment($assignment_id);
        Assert::same('Completed', $after['assignment_status'], 'passing correction completes the training');
        Assert::same('90.00', (string) $after['best_score'], 'best score from the correction');
        Assert::same(1, (int) $k::one("SELECT COUNT(*) AS n FROM training_completions WHERE assignment_id = :a and entry_type = 'Completion'", array(
            'a' => $assignment_id
        ))['n'], 'one completion row');
        $progress = $learners->progress($firm, $assignment_id);
        Assert::same('Done', $progress[1]['item_state'], 'quiz step marked done');
        list($error) = $results->allow_quiz_attempt($firm, $assignment_id, 1, 'Again', 0);
        Assert::same('This training is no longer open, so no attempt can be added.', $error, 'no grant once complete');
    },
    'corrections, certificates and team over HTTP: only the right people' => function () {
        if (!TrainingTestKit::db_ready('results http') || !ResultsTestKit::server_up()) {
            return;
        }
        $k = 'ResultsTestKit';
        $world = $k::rich_learner();
        $firm = $world['firm'];
        $alpha = $world['alpha'];
        $other = $k::other_firm();
        $lee = $k::one("SELECT * FROM training_learners WHERE company_id = :c and email = 'training-learner@example.com'", array(
            'c' => $firm
        ));
        $morgan = $k::one("SELECT * FROM training_learners WHERE company_id = :c and email = 'training-manager@example.com'", array(
            'c' => $firm
        ));
        $beta = TrainingTestKit::client_id('Beta');
        $cross_client = $k::fixed_learner($firm, $beta, 'results-cross-client@example.com', 'Crossclient', (int) $morgan['id']);
        $cross_firm = $k::fixed_learner($other, $alpha, 'results-cross-firm@example.com', 'Crossfirm', (int) $morgan['id']);
        $cert_for = function (int $company, int $client, int $learner, string $number) use ($k, $world) {
            $row = $k::one('SELECT id FROM training_certificates WHERE certificate_number = :n', array(
                'n' => $number
            ));
            if ($row !== null) {
                return (int) $row['id'];
            }
            return $k::insert('training_certificates', array(
                'company_id' => $company,
                'client_id' => $client,
                'program_id' => $world['program'],
                'enrollment_id' => 0,
                'learner_id' => $learner,
                'assignment_id' => null,
                'certificate_number' => $number,
                'certificate_title' => 'Results Test Certificate',
                'period_label' => 'Year 1',
                'issued_at' => TrainingModel::now()
            ));
        };
        $lee_cert = $cert_for($firm, $alpha, (int) $lee['id'], 'TC-TEST-LEE-RESULTS');
        $other_cert = $cert_for($other, 0, $cross_firm, 'TC-TEST-OTHER-FIRM');
        $completion = $k::one("SELECT id FROM training_completions WHERE assignment_id = :a and entry_type = 'Completion'", array(
            'a' => $world['now_assignment']
        ));
        $other_attempt = $k::one("SELECT id FROM training_quiz_attempts WHERE company_id = :c and entry_type = 'Attempt' ORDER BY id DESC LIMIT 1", array(
            'c' => $other
        ));
        $out = $k::python(<<<'PY'
lee = Client('training-learner')
OUT['lee_cert'] = fetch(lee, '/training/certificate/id/%d' % INPUT['lee_cert'])
OUT['lee_cert']['head'] = base64.b64decode(OUT['lee_cert']['body'])[:5].decode('latin-1')
OUT['lee_cert']['body'] = ''
OUT['lee_list'] = fetch(lee, '/training/certificate')
OUT['lee_list']['has_link'] = ('/training/certificate/id/%d' % INPUT['lee_cert']) in base64.b64decode(OUT['lee_list']['body']).decode('utf-8', 'replace')
OUT['lee_list']['body'] = ''
OUT['lee_other'] = fetch(lee, '/training/certificate/id/%d' % INPUT['world_cert'])
OUT['lee_team_page'] = fetch(lee, '/training/team')
OUT['lee_team'] = lee.api('learn_team_load')
OUT['lee_results'] = lee.api('training_results_load', {'client_id': INPUT['alpha'], 'program_id': 0, 'from': '2026-01-01', 'to': '2026-12-31'})
OUT['lee_correct'] = lee.api('training_results_correct', {'record_type': 'completion', 'record_id': INPUT['completion'], 'correction': 'Void', 'reason': 'x'})
morgan = Client('training-manager')
OUT['morgan_cert'] = fetch(morgan, '/training/certificate/id/%d' % INPUT['lee_cert'])
OUT['morgan_cert']['body'] = ''
OUT['morgan_team_page'] = fetch(morgan, '/training/team')
OUT['morgan_team_page']['body'] = ''
OUT['morgan_team'] = morgan.api('learn_team_load')
admin = Client('training-admin')
OUT['admin_cert'] = fetch(admin, '/training/certificate/id/%d' % INPUT['lee_cert'])
OUT['admin_cert']['body'] = ''
OUT['admin_other'] = fetch(admin, '/training/certificate/id/%d' % INPUT['other_cert'])
OUT['admin_other']['body'] = ''
OUT['admin_results_page'] = fetch(admin, '/training/results')
OUT['admin_results_page']['body'] = ''
OUT['admin_results'] = admin.api('training_results_load', {'client_id': INPUT['alpha'], 'program_id': INPUT['program'], 'from': '2026-01-01', 'to': INPUT['tomorrow']})
OUT['admin_results_bad'] = admin.api('training_results_load', {'client_id': 999999, 'program_id': 0, 'from': '2026-01-01', 'to': '2026-12-31'})
OUT['admin_learner'] = admin.api('training_results_learner', {'learner_id': INPUT['learner']})
OUT['admin_learner_other'] = admin.api('training_results_learner', {'learner_id': INPUT['cross_firm']})
OUT['admin_no_reason'] = admin.api('training_results_correct', {'record_type': 'completion', 'record_id': INPUT['completion'], 'correction': 'Reinstate', 'reason': ''})
OUT['admin_reinstate'] = admin.api('training_results_correct', {'record_type': 'completion', 'record_id': INPUT['completion'], 'correction': 'Reinstate', 'reason': 'Verified by phone'})
OUT['admin_other_firm'] = admin.api('training_results_correct', {'record_type': 'quiz', 'record_id': INPUT['other_attempt'], 'correction': 'Score', 'score': '50', 'reason': 'x'})
OUT['admin_team'] = admin.api('learn_team_load')
staff = Client('training-staff')
OUT['staff_cert'] = fetch(staff, '/training/certificate/id/%d' % INPUT['lee_cert'])
OUT['staff_cert']['body'] = ''
OUT['staff_correct'] = staff.api('training_results_correct', {'record_type': 'completion', 'record_id': INPUT['completion'], 'correction': 'Void', 'reason': 'x'})
OUT['staff_results'] = staff.api('training_results_load', {'client_id': INPUT['alpha'], 'program_id': 0, 'from': '2026-01-01', 'to': '2026-12-31'})
PY
        , array(
            'lee_cert' => $lee_cert,
            'other_cert' => $other_cert,
            'world_cert' => (int) $k::one('SELECT id FROM training_certificates WHERE learner_id = :l', array(
                'l' => $world['learner']
            ))['id'],
            'alpha' => $alpha,
            'program' => $world['program'],
            'learner' => $world['learner'],
            'cross_firm' => $cross_firm,
            'completion' => (int) $completion['id'],
            'other_attempt' => (int) ($other_attempt['id'] ?? 0),
            'tomorrow' => date('Y-m-d', strtotime('+1 day'))
        ));

        Assert::same(200, $out['lee_cert']['status'], 'learner opens own certificate');
        Assert::true(strpos($out['lee_cert']['type'], 'application/pdf') === 0, 'served as PDF');
        Assert::true(strpos($out['lee_cert']['disposition'], 'inline') === 0, 'inline, not a download');
        Assert::same('%PDF-', $out['lee_cert']['head'], 'PDF bytes');
        Assert::same(200, $out['lee_list']['status'], 'learner certificate list');
        Assert::true($out['lee_list']['has_link'], 'list links the certificate');
        Assert::same(404, $out['lee_other']['status'], 'another learner\'s certificate refused');
        Assert::same(404, $out['morgan_cert']['status'], 'a manager cannot open a report\'s certificate');
        Assert::same(200, $out['admin_cert']['status'], 'firm admin opens it');
        Assert::same(200, $out['staff_cert']['status'], 'firm staff opens it');
        Assert::same(404, $out['admin_other']['status'], 'another firm\'s certificate refused');

        Assert::same(403, $out['lee_team_page']['status'], 'non-manager has no team page');
        Assert::same(false, $out['lee_team']['success'], 'non-manager team API refused');
        Assert::same(false, $out['admin_team']['success'], 'staff without a manager record refused');
        Assert::same(false, $out['lee_results']['success'] ?? false, 'learner cannot load results');
        Assert::same(false, $out['lee_correct']['success'] ?? false, 'learner cannot correct');
        Assert::same(200, $out['morgan_team_page']['status'], 'manager team page');
        Assert::same(true, $out['morgan_team']['success'], 'manager team API');
        $expected = array_map('intval', array_column($k::rows("SELECT id FROM training_learners WHERE company_id = :c and client_id = :cl and manager_learner_id = :m and learner_status <> 'Removed' ORDER BY id", array(
            'c' => $firm,
            'cl' => $alpha,
            'm' => (int) $morgan['id']
        )), 'id'));
        $got = array_map('intval', array_column($out['morgan_team']['team'], 'id'));
        sort($got);
        Assert::same($expected, $got, 'manager sees exactly the direct reports');
        Assert::true(in_array((int) $lee['id'], $got, true), 'Lee reports to Morgan');
        Assert::true(!in_array($cross_client, $got, true), 'a report in another client is not shown');
        Assert::true(!in_array($cross_firm, $got, true), 'a report in another firm is not shown');
        $model_team = (new TrainingResultsModel())->team($firm, (int) $morgan['user_id']);
        $model_ids = array_map('intval', array_column($model_team, 'id'));
        sort($model_ids);
        Assert::same($got, $model_ids, 'API returns the model team');
        foreach ($model_team as $person) {
            $c = $k::one("SELECT SUM(a.assignment_status = 'Completed') AS done, COUNT(*) AS n FROM training_assignments a
                          JOIN training_enrollments e ON e.id = a.enrollment_id
                          WHERE a.company_id = :c and a.learner_id = :l and a.assignment_kind <> 'Certificate'
                                and a.assignment_status <> 'Cancelled' and e.enrollment_status <> 'Removed'", array(
                'c' => $firm,
                'l' => $person['id']
            ));
            Assert::same((int) $c['n'], $person['current'] + $person['overdue'] + $person['completed'], 'counts cover every assignment of '.$person['name']);
        }

        Assert::same(200, $out['admin_results_page']['status'], 'results page');
        Assert::same(true, $out['admin_results']['success'], 'results load');
        Assert::same(1, count($out['admin_results']['programs']), 'one program chosen');
        Assert::same(1, $out['admin_results']['programs'][0]['learners'], 'one learner in the program');
        Assert::same(false, $out['admin_results_bad']['success'], 'unknown client refused');
        Assert::same(true, $out['admin_learner']['success'], 'learner records load');
        Assert::same(false, $out['admin_learner_other']['success'], 'another firm\'s learner refused');
        Assert::same(false, $out['admin_no_reason']['success'], 'reason required');
        Assert::same(true, $out['admin_reinstate']['success'], 'admin reinstates');
        Assert::same(false, $out['admin_other_firm']['success'], 'another firm\'s attempt refused');
        Assert::same(false, $out['staff_correct']['success'], 'staff cannot correct');
        Assert::same(true, $out['staff_results']['success'], 'staff can view results');
        $latest = $k::one("SELECT completion_result, reason FROM training_completions WHERE corrects_id = :id and entry_type = 'Correction' ORDER BY id DESC LIMIT 1", array(
            'id' => (int) $completion['id']
        ));
        Assert::same(array('Reinstated', 'Verified by phone'), array($latest['completion_result'], $latest['reason']), 'HTTP correction appended');
    }
);
