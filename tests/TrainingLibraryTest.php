<?php
require_once ROOT.'/tests/lib/TrainingTestKit.php';

if (!class_exists('TrainingLibraryTestKit')) {
    class TrainingLibraryTestKit
    {
        const CONTENT_FILES = array(
            'training-core.json',
            'training-modules-g.json',
            'training-modules-h.json'
        );

        public static function doc(string $file): array
        {
            list($doc, $error) = TrainingImport::parse((string) file_get_contents(ROOT.'/libs/data/'.$file));
            if ($doc === null) {
                throw new RuntimeException($file.': '.$error);
            }
            return $doc;
        }

        public static function sample_module(): array
        {
            return self::doc('training-sample-blank.json')['modules'][0];
        }

        public static function modules_doc(array $modules): array
        {
            return array(
                'format' => 'ciso-training',
                'format_version' => 1,
                'kind' => 'modules',
                'modules' => $modules
            );
        }

        public static function test_module(string $key, string $type = 'Security Awareness', array $topics = array('phishing')): array
        {
            $m = self::sample_module();
            $m['key'] = $key;
            $m['title'] = 'Library Test Module';
            $m['program_type'] = $type;
            $m['topics'] = $topics;
            return $m;
        }

        public static function prefix(): string
        {
            return 'zz-libtest-'.substr(bin2hex(random_bytes(4)), 0, 8);
        }

        /** A separate firm for import checks, created once and kept (additive only). */
        public static function import_firm_id(): int
        {
            $db = new Database();
            $q = $db->prepare("SELECT id FROM companies WHERE company_name = 'Example Import Firm' and parent_company_id = 0 and deleted = 0");
            $q->execute();
            $id = (int) $q->fetchColumn();
            if ($id > 0) {
                return $id;
            }
            $now = TrainingModel::now();
            $q = $db->prepare("INSERT INTO companies (parent_company_id, company_name, timezone, stripe_requirements, logo_path, email_domain, created_by, updated_by, date_created, date_updated, deleted)
                               VALUES (0, 'Example Import Firm', 'America/New_York', '', '', 'example.com', 0, 0, :a, :b, 0)");
            $q->execute(array(
                'a' => $now,
                'b' => $now
            ));
            return (int) $db->lastInsertId();
        }

        public static function fresh_firm_id(): int
        {
            $db = new Database();
            $now = TrainingModel::now();
            $q = $db->prepare("INSERT INTO companies (parent_company_id, company_name, timezone, stripe_requirements, logo_path, email_domain, created_by, updated_by, date_created, date_updated, deleted)
                               VALUES (0, :n, 'America/New_York', '', '', 'example.com', 0, 0, :a, :b, 0)");
            $q->execute(array(
                'n' => 'Example Starter Firm '.substr(bin2hex(random_bytes(4)), 0, 8),
                'a' => $now,
                'b' => $now
            ));
            return (int) $db->lastInsertId();
        }

        public static function retire_firm(int $firm): void
        {
            $db = new Database();
            $q = $db->prepare('UPDATE companies SET deleted = 1 WHERE id = :id and company_name LIKE :n');
            $q->execute(array(
                'id' => $firm,
                'n' => 'Example Starter Firm %'
            ));
        }

        public static function count(string $sql, array $params): int
        {
            $db = new Database();
            $q = $db->prepare($sql);
            $q->execute($params);
            return (int) $q->fetchColumn();
        }

        /** Removes rows the test made (modules under the test prefix and their versions, history and template rows). */
        public static function cleanup(int $firm, string $prefix): void
        {
            $db = new Database();
            $q = $db->prepare("SELECT id FROM training_modules WHERE company_id = :c and module_key LIKE :k");
            $q->execute(array(
                'c' => $firm,
                'k' => $prefix.'%'
            ));
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
                foreach (array(
                    "DELETE FROM training_module_versions WHERE company_id = :c and module_id = :i",
                    "DELETE FROM training_history WHERE company_id = :c and entity_type = 'module' and entity_id = :i",
                    "DELETE FROM training_modules WHERE company_id = :c and id = :i"
                ) as $sql) {
                    $d = $db->prepare($sql);
                    $d->execute(array(
                        'c' => $firm,
                        'i' => (int) $id
                    ));
                }
            }
            $q = $db->prepare("SELECT id FROM training_programs WHERE company_id = :c and template_key LIKE :k");
            $q->execute(array(
                'c' => $firm,
                'k' => $prefix.'%'
            ));
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
                foreach (array(
                    "DELETE FROM training_program_slots WHERE company_id = :c and program_id = :i",
                    "DELETE FROM training_settings WHERE company_id = :c and setting_scope = 'Template' and scope_id = :i",
                    "DELETE FROM training_history WHERE company_id = :c and entity_type = 'program' and entity_id = :i",
                    "DELETE FROM training_programs WHERE company_id = :c and id = :i"
                ) as $sql) {
                    $d = $db->prepare($sql);
                    $d->execute(array(
                        'c' => $firm,
                        'i' => (int) $id
                    ));
                }
            }
        }

        /** Runs a python snippet with the shared HTTP helper; returns its stdout, or null when the dev server is not reachable. */
        public static function http(string $code)
        {
            $fp = false;
            foreach (array('127.0.0.1', '[::1]') as $host) {
                try {
                    $fp = fsockopen($host, 8093, $errno, $errstr, 1.0);
                } catch (Throwable $e) {
                    $fp = false;
                }
                if ($fp !== false) {
                    break;
                }
            }
            if ($fp === false) {
                fwrite(STDERR, "SKIP (dev server not running) library HTTP checks\n");
                return null;
            }
            fclose($fp);
            $script = tempnam(sys_get_temp_dir(), 'tlib').'.py';
            file_put_contents($script, "import sys, json\nsys.path.insert(0, '/Users/danielglauber/ciso-training-build')\nfrom thttp import Client\n".$code);
            $out = shell_exec('python3 -I '.escapeshellarg($script).' 2>&1');
            @unlink($script);
            return (string) $out;
        }
    }
}

return array(
    'validator accepts every content file and the blank sample' => function () {
        foreach (array_merge(TrainingLibraryTestKit::CONTENT_FILES, array('training-sample-blank.json')) as $file) {
            $result = TrainingImport::validate_document(TrainingLibraryTestKit::doc($file));
            Assert::same(array(), $result['errors'], $file);
        }
        $counts = 0;
        foreach (TrainingLibraryTestKit::CONTENT_FILES as $file) {
            $counts += count(TrainingLibraryTestKit::doc($file)['modules']);
        }
        Assert::same(37, $counts, 'module count across content files');
    },
    'blank sample holds one item of every type' => function () {
        $kinds = array();
        foreach (TrainingLibraryTestKit::sample_module()['items'] as $item) {
            $kinds[] = $item['type'] === 'exercise' ? $item['exercise_type'] : $item['type'];
        }
        sort($kinds);
        Assert::same(array('branching', 'checklist', 'choose_response', 'lesson', 'quiz', 'signoff', 'sorting', 'upload', 'written'), $kinds, 'types');
    },
    'validator rejects crafted bad modules' => function () {
        $base = TrainingLibraryTestKit::sample_module();
        $find = function (array $m, string $kind) {
            foreach ($m['items'] as $i => $item) {
                if (($item['type'] === 'exercise' ? $item['exercise_type'] : $item['type']) === $kind) {
                    return $i;
                }
            }
            throw new RuntimeException('no '.$kind);
        };
        $has = function (array $errors, string $needle) {
            foreach ($errors as $e) {
                if (stripos($e, $needle) !== false) {
                    return true;
                }
            }
            return false;
        };

        Assert::same(array(), TrainingImport::validate_module($base), 'base is valid');

        $m = $base;
        $q = $find($m, 'quiz');
        $m['items'][$q]['questions'][0]['choices'][1]['correct'] = true;
        Assert::true($has(TrainingImport::validate_module($m), 'exactly one correct'), 'two correct answers');

        $m = $base;
        $b = $find($m, 'branching');
        $m['items'][$b]['data']['nodes']['n9'] = array(
            'text' => 'Nobody gets here.',
            'end' => true,
            'outcome' => 'good'
        );
        Assert::true($has(TrainingImport::validate_module($m), 'cannot be reached'), 'unreachable node');

        $m = $base;
        $m['items'][$b]['data']['nodes']['n1']['choices'][0]['next'] = 'n7';
        Assert::true($has(TrainingImport::validate_module($m), 'does not exist'), 'missing next node');

        $m = $base;
        $m['items'][$q]['questions'][0]['lesson'] = 4;
        Assert::true($has(TrainingImport::validate_module($m), 'lesson must point'), 'missing lesson ref');

        foreach (array('Bad_Key', 'ab', '-lead', 'trail-', 'double--hyphen', str_repeat('a', 81)) as $key) {
            $m = $base;
            $m['key'] = $key;
            Assert::true($has(TrainingImport::validate_module($m), 'Key must be'), 'bad key '.$key);
        }

        $m = $base;
        $m['items'][$find($m, 'written')]['exercise_type'] = 'crossword';
        Assert::true($has(TrainingImport::validate_module($m), 'exercise type must be'), 'unknown exercise type');

        $m = $base;
        $m['items'][$find($m, 'written')]['data']['prompt'] = 'Enter your current network password so we can check its strength.';
        Assert::true($has(TrainingImport::validate_module($m), 'password'), 'password request');

        $m = $base;
        $m['items'][$find($m, 'upload')]['instructions'] = 'Upload a photo of your PIN.';
        Assert::true($has(TrainingImport::validate_module($m), 'password'), 'PIN request');

        $m = $base;
        $c = $find($m, 'choose_response');
        $m['items'][$c]['data']['options'][1]['best'] = true;
        Assert::true($has(TrainingImport::validate_module($m), 'exactly one option'), 'two best options');

        $m = $base;
        $m['items'][$find($m, 'sorting')]['data']['cards'][0]['category'] = 'Elsewhere';
        Assert::true($has(TrainingImport::validate_module($m), 'category must be one of'), 'card category');

        $m = $base;
        $m['level'] = 'Expert';
        $m['module_role'] = 'weekly';
        $m['estimated_minutes'] = 500;
        $m['title'] = str_repeat('A', 151);
        $m['topics'] = array('Phishing');
        $errors = TrainingImport::validate_module($m);
        foreach (array('Level must', 'Module role must', 'Estimated minutes', 'Title must be at most', 'lowercase') as $needle) {
            Assert::true($has($errors, $needle), $needle);
        }

        $m = $base;
        $m['items'][0]['body'] = 'Call {{HELP_DESK}} now.';
        Assert::true($has(TrainingImport::validate_module($m), 'Unknown merge field'), 'unknown merge field');

        $m = $base;
        $m['items'] = array();
        Assert::true($has(TrainingImport::validate_module($m), 'Items must be'), 'no items');

        $doc = TrainingLibraryTestKit::modules_doc(array($base, $base));
        Assert::true($has(TrainingImport::validate_document($doc)['errors'], 'used twice'), 'duplicate key in file');

        $doc['format_version'] = 2;
        Assert::true($has(TrainingImport::validate_document($doc)['errors'], 'format_version'), 'format version');
    },
    'warnings not to share a password are allowed' => function () {
        Assert::true(!TrainingImport::asks_for_credential('Do not include any passwords, codes or personal details.'), 'negated');
        Assert::true(!TrainingImport::asks_for_credential('Describe how you would report a suspicious login.'), 'no credential');
        Assert::true(TrainingImport::asks_for_credential('Type your password in the box below.'), 'request');
    },
    'merge field names are listed once in order' => function () {
        Assert::same(array('COMPANY_NAME', 'REPORTING_CONTACT'), TrainingImport::merge_field_names('{"a":"{{COMPANY_NAME}} {{REPORTING_CONTACT}} {{COMPANY_NAME}}"}'), 'names');
    },
    'program documents check their module keys' => function () {
        $doc = TrainingLibraryTestKit::modules_doc(array(TrainingLibraryTestKit::test_module('prog-test-module')));
        $doc['kind'] = 'program';
        $doc['program'] = array(
            'key' => 'prog-test',
            'title' => 'Program Test',
            'program_type' => 'Security Awareness',
            'length_months' => 3,
            'onboarding_module' => 'core-onboarding',
            'months' => array(
                array(
                    'month' => 1,
                    'modules' => array('prog-test-module')
                ),
                array(
                    'month' => 4,
                    'modules' => array('not-a-module')
                )
            )
        );
        $errors = TrainingImport::validate_document($doc, array('core-onboarding'))['errors'];
        Assert::same(2, count($errors), implode(' | ', $errors));
        Assert::true(count(TrainingImport::validate_document($doc, array())['errors']) === 3, 'onboarding not in library');
    },
    'content files are in the firm library once, exactly as the files say' => function () {
        if (!TrainingTestKit::db_ready('library content import')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $model = new TrainingLibraryModel();
        $keys = array();
        $total = 0;

        foreach (TrainingLibraryTestKit::CONTENT_FILES as $file) {
            $doc = TrainingLibraryTestKit::doc($file);
            $result = $model->import_document($firm, 0, $doc, $file);
            Assert::same(array(), $result['errors'], $file);
            $total += $result['created'] + $result['updated'] + $result['unchanged'];
            foreach ($doc['modules'] as $m) {
                $keys[] = $m['key'];
                $row = $model->find_by_key($firm, $m['key']);
                Assert::true($row !== null && $row['client_program_id'] === null && (int) $row['deleted'] === 0, 'library row '.$m['key']);
                $draft = json_decode($row['draft_content'], true);
                $expected = $m;
                $expected['review_status'] = $draft['review_status'];
                Assert::true($draft === $expected, 'draft matches file apart from review status '.$m['key']);
                Assert::same($draft['review_status'], $row['review_status'], 'review status kept in step '.$m['key']);
                if (isset($result['module_ids'][$m['key']]) && $result['created'] > 0 && $row['published_version_id'] === null) {
                    Assert::same('Draft', $row['module_status'], 'unpublished '.$m['key']);
                }
            }
        }

        Assert::same(37, $total, 'every module handled');
        $placeholders = array();
        $params = array(
            'c' => $firm
        );
        foreach ($keys as $i => $key) {
            $placeholders[] = ':k'.$i;
            $params['k'.$i] = $key;
        }
        Assert::same(37, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_modules WHERE company_id = :c and module_key IN ('.implode(',', $placeholders).')', $params), 'one row per key');

        $versions_before = TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_module_versions WHERE company_id = :c', array('c' => $firm));
        $rows_before = TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_modules WHERE company_id = :c', array('c' => $firm));
        foreach (TrainingLibraryTestKit::CONTENT_FILES as $file) {
            $again = $model->import_document($firm, 0, TrainingLibraryTestKit::doc($file), $file);
            Assert::same(0, $again['created'] + $again['updated'], 're-import changes nothing '.$file);
        }
        Assert::same($rows_before, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_modules WHERE company_id = :c', array('c' => $firm)), 'no duplicates');
        Assert::same($versions_before, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_module_versions WHERE company_id = :c', array('c' => $firm)), 'no new versions');
    },
    'starter content arrives in a fresh firm as Draft and Needs Review, once' => function () {
        if (!TrainingTestKit::db_ready('library starter content')) {
            return;
        }
        $firm = TrainingLibraryTestKit::fresh_firm_id();
        Assert::true($firm !== TrainingTestKit::firm_id(), 'separate firm');
        $model = new TrainingLibraryModel();
        $first = $model->load_starter($firm, 0);
        Assert::same(37, $first['created'], 'every module created in a fresh firm');
        Assert::same(array(), $first['errors'], 'loads');
        Assert::same(37, $first['created'] + $first['skipped'], 'every module handled');

        foreach (TrainingLibraryTestKit::CONTENT_FILES as $file) {
            foreach (TrainingLibraryTestKit::doc($file)['modules'] as $m) {
                $row = $model->find_by_key($firm, $m['key']);
                Assert::true($row !== null && $row['client_program_id'] === null, 'library row '.$m['key']);
                $expected = $m;
                $expected['review_status'] = 'Needs Review';
                Assert::true(json_decode($row['draft_content'], true) === $expected, 'draft matches file '.$m['key']);
                Assert::same('Draft', $row['module_status'], 'unpublished '.$m['key']);
                Assert::same(null, $row['published_version_id'], 'no version '.$m['key']);
                Assert::same('Needs Review', $row['review_status'], 'needs review '.$m['key']);
            }
        }
        Assert::same(37, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_modules WHERE company_id = :c', array('c' => $firm)), '37 rows');

        $history = TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_history WHERE company_id = :c', array('c' => $firm));
        $again = $model->load_starter($firm, 0);
        Assert::same(0, $again['created'], 'nothing new');
        Assert::same(37, $again['skipped'], 'all skipped');
        Assert::same(37, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_modules WHERE company_id = :c', array('c' => $firm)), 'no duplicates');
        Assert::same($history, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_history WHERE company_id = :c', array('c' => $firm)), 'no history on re-run');
        Assert::same(array(), array_intersect(array_column($model->list_modules(TrainingTestKit::firm_id()), 'id'), array_column($model->list_modules($firm), 'id')), 'firms do not share rows');
        TrainingLibraryTestKit::retire_firm($firm);
    },
    'imported modules always need review, new or changed, whatever the file says' => function () {
        if (!TrainingTestKit::db_ready('library import review')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $model = new TrainingLibraryModel();
        $key = TrainingLibraryTestKit::prefix().'-r';
        $m = TrainingLibraryTestKit::test_module($key);
        $m['review_status'] = 'Reviewed';

        $first = $model->import_document($firm, 0, TrainingLibraryTestKit::modules_doc(array($m)), 'test');
        Assert::same(1, $first['created'], 'created');
        $id = $first['module_ids'][$key];
        Assert::same('Needs Review', $model->get_module($firm, $id)['review_status'], 'a file saying Reviewed still needs review');

        $published = $model->publish($firm, 0, $id, 'Reviewed here', true);
        Assert::same(array(), $published['errors'], 'publish ok');
        Assert::same('Reviewed', $model->get_module($firm, $id)['review_status'], 'reviewed in the firm');

        $same = $model->import_document($firm, 0, TrainingLibraryTestKit::modules_doc(array($m)), 'test');
        Assert::same(1, $same['unchanged'], 'same content is unchanged');
        Assert::same('Reviewed', $model->get_module($firm, $id)['review_status'], 'review kept when nothing changed');

        $m['summary'] = 'Changed by a later file.';
        $changed = $model->import_document($firm, 0, TrainingLibraryTestKit::modules_doc(array($m)), 'test');
        Assert::same(1, $changed['updated'], 'changed content replaces the draft');
        $row = $model->get_module($firm, $id);
        Assert::same('Needs Review', $row['review_status'], 'changed content needs review again');
        Assert::same('Needs Review', json_decode($row['draft_content'], true)['review_status'], 'draft says so too');
    },
    'import preview writes nothing' => function () {
        if (!TrainingTestKit::db_ready('library import preview')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $prefix = TrainingLibraryTestKit::prefix();
        $model = new TrainingLibraryModel();
        $count = function () use ($firm) {
            return TrainingLibraryTestKit::count('SELECT (SELECT COUNT(*) FROM training_modules WHERE company_id = :c) + (SELECT COUNT(*) FROM training_history WHERE company_id = :d) + (SELECT COUNT(*) FROM training_program_types WHERE company_id = :e)', array(
                'c' => $firm,
                'd' => $firm,
                'e' => $firm
            ));
        };
        $before = $count();
        $preview = $model->preview_import($firm, TrainingLibraryTestKit::modules_doc(array(TrainingLibraryTestKit::test_module($prefix.'-a', 'Preview Only Type '.$prefix))));
        Assert::true($preview['can_import'], 'valid');
        Assert::same('New', $preview['modules'][0]['action'], 'new');
        Assert::same(array('Preview Only Type '.$prefix), $preview['new_program_types'], 'new type listed');
        Assert::same($before, $count(), 'nothing written');

        $bad = TrainingLibraryTestKit::test_module('Bad Key');
        $result = $model->import_document($firm, 0, TrainingLibraryTestKit::modules_doc(array(TrainingLibraryTestKit::test_module($prefix.'-b'), $bad)), 'test');
        Assert::true(count($result['errors']) > 0 && $result['created'] === 0, 'a file with any error writes nothing');
        Assert::same(null, $model->find_by_key($firm, $prefix.'-b'), 'good module in bad file not written');
    },
    'publish, re-import and re-publish keep versions immutable' => function () {
        if (!TrainingTestKit::db_ready('library versions')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $prefix = TrainingLibraryTestKit::prefix();
        $model = new TrainingLibraryModel();
        $key = $prefix.'-v';

        try {
            $m = TrainingLibraryTestKit::test_module($key);
            $first = $model->import_document($firm, 0, TrainingLibraryTestKit::modules_doc(array($m)), 'test');
            Assert::same(1, $first['created'], 'created');
            $id = $first['module_ids'][$key];
            $row = $model->get_module($firm, $id);
            Assert::same('Draft', $row['module_status'], 'draft');
            Assert::same('Needs Review', $row['review_status'], 'needs review');

            $p1 = $model->publish($firm, 0, $id, 'First', true);
            Assert::same(array(), $p1['errors'], 'publish ok');
            Assert::same(1, $p1['version_number'], 'version 1');
            $row = $model->get_module($firm, $id);
            Assert::same('Reviewed', $row['review_status'], 'reviewed');
            Assert::same('Published', $row['module_status'], 'published');
            $v1 = (new TrainingModel())->get_version($p1['version_id'], $firm);

            $again = $model->publish($firm, 0, $id, 'Again', true);
            Assert::same($p1['version_id'], $again['version_id'], 'same version');
            Assert::true(!$again['new_version'], 'no new version');
            Assert::same(1, count($model->versions($firm, $id)), 'still one version');

            $changed = $m;
            $changed['items'][0]['body'] = 'Changed lesson text for the version test.';
            $preview = $model->preview_import($firm, TrainingLibraryTestKit::modules_doc(array($changed)));
            Assert::same('New Draft', $preview['modules'][0]['action'], 'preview new draft');
            $second = $model->import_document($firm, 0, TrainingLibraryTestKit::modules_doc(array($changed)), 'test');
            Assert::same(1, $second['updated'], 'updated');
            Assert::same(0, $second['created'], 'not created');
            $row = $model->get_module($firm, $id);
            Assert::same('Published', $row['module_status'], 'stays published');
            Assert::same((int) $p1['version_id'], (int) $row['published_version_id'], 'still on version 1');
            Assert::true($row['has_unpublished_changes'], 'draft differs');
            Assert::same('Changed lesson text for the version test.', $row['content']['items'][0]['body'], 'draft updated');
            Assert::same(1, count($model->versions($firm, $id)), 'import makes no version');

            $p2 = $model->publish($firm, 0, $id, 'Second', false);
            Assert::same(2, $p2['version_number'], 'version 2');
            $v1_after = (new TrainingModel())->get_version($p1['version_id'], $firm);
            Assert::same($v1, $v1_after, 'version 1 unchanged');
            Assert::true(strpos($v1_after['content'], 'Changed lesson text') === false, 'version 1 keeps old text');
            Assert::same(2, count($model->versions($firm, $id)), 'two versions');

            $changed['items'][0]['body'] = 'Edited in the editor.';
            Assert::true($model->save_draft($firm, 0, $id, $changed), 'save draft');
            Assert::same('Needs Review', $model->get_module($firm, $id)['review_status'], 'edit needs review again');
            $p3 = $model->publish($firm, 0, $id, 'Third', false);
            Assert::same(3, $p3['version_number'], 'edit then publish makes version 3');

            $broken = $changed;
            $broken['items'][7]['questions'][0]['choices'][1]['correct'] = true;
            $model->save_draft($firm, 0, $id, $broken);
            $blocked = $model->publish($firm, 0, $id, '', false);
            Assert::true(count($blocked['errors']) > 0 && $blocked['version_id'] === 0, 'invalid draft cannot publish');
            Assert::same(3, count($model->versions($firm, $id)), 'no version from invalid draft');
        } finally {
            TrainingLibraryTestKit::cleanup($firm, $prefix);
        }
    },
    'a new program type loads and publishes with no code change' => function () {
        if (!TrainingTestKit::db_ready('library new program type')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $prefix = TrainingLibraryTestKit::prefix();
        $model = new TrainingLibraryModel();
        $training = new TrainingModel();
        $had_type = $training->program_type_by_name($firm, 'Workplace Safety') !== null;

        try {
            $m = TrainingLibraryTestKit::test_module($prefix.'-safety', 'Workplace Safety', array('lifting'));
            $m['title'] = 'Safe Lifting';
            $m['standards'] = array('OSHA General Duty');
            $m['items'] = array(
                array(
                    'type' => 'lesson',
                    'title' => 'Lift With Your Legs',
                    'required' => true,
                    'body' => "Bend your knees and keep the load close.\n\n- Test the weight first.\n- Ask for help with heavy loads."
                ),
                array(
                    'type' => 'quiz',
                    'title' => 'Knowledge Check',
                    'required' => true,
                    'questions' => array(
                        array(
                            'prompt' => 'Where should the load be?',
                            'choices' => array(
                                array('text' => 'Close to your body', 'correct' => true),
                                array('text' => 'At arm\'s length', 'correct' => false),
                                array('text' => 'Above your head', 'correct' => false)
                            ),
                            'explanation' => 'A close load puts less strain on your back.',
                            'lesson' => 1
                        )
                    )
                )
            );
            $result = $model->import_document($firm, 0, TrainingLibraryTestKit::modules_doc(array($m)), 'test');
            Assert::same(array(), $result['errors'], 'imports');
            $type = $training->program_type_by_name($firm, 'Workplace Safety');
            Assert::true($type !== null, 'program type created');
            $id = $result['module_ids'][$prefix.'-safety'];
            $row = $model->get_module($firm, $id);
            Assert::same((int) $type['id'], (int) $row['program_type_id'], 'linked to type');
            Assert::same(array('lifting'), $row['topics'], 'topics');
            $listed = $model->list_modules($firm, '', (int) $type['id'], 'lifting');
            Assert::same(array($prefix.'-safety'), array_values(array_intersect(array_column($listed, 'module_key'), array($prefix.'-safety'))), 'filters find it');
            $published = $model->publish($firm, 0, $id, '', true);
            Assert::same(1, $published['version_number'], 'publishes');
        } finally {
            TrainingLibraryTestKit::cleanup($firm, $prefix);
            $type = $training->program_type_by_name($firm, 'Workplace Safety');
            if (!$had_type && $type !== null && !$training->program_type_in_use($firm, (int) $type['id'])) {
                $training->remove_program_type($firm, (int) $type['id'], 0);
            }
        }
    },
    'copy, archive and unarchive' => function () {
        if (!TrainingTestKit::db_ready('library copy archive')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $prefix = TrainingLibraryTestKit::prefix();
        $model = new TrainingLibraryModel();

        try {
            $result = $model->import_document($firm, 0, TrainingLibraryTestKit::modules_doc(array(TrainingLibraryTestKit::test_module($prefix.'-c'))), 'test');
            $id = $result['module_ids'][$prefix.'-c'];
            $copy_id = $model->copy_module($firm, 0, $id);
            $copy = $model->get_module($firm, $copy_id);
            Assert::same($prefix.'-c-copy', $copy['module_key'], 'new key');
            Assert::same('Draft', $copy['module_status'], 'draft');
            Assert::same($id, (int) $copy['copied_from_module_id'], 'copied from');
            Assert::same($prefix.'-c-copy', $copy['content']['key'], 'content key follows');

            $model->archive_module($firm, 0, $id);
            Assert::same('Archived', $model->get_module($firm, $id)['module_status'], 'archived');
            Assert::true(!in_array($id, array_map('intval', array_column($model->list_modules($firm), 'id')), true), 'hidden from default list');
            Assert::true(in_array($id, array_map('intval', array_column($model->list_modules($firm, '', 0, '', '', '', 'Archived'), 'id')), true), 'shown with Archived filter');
            Assert::same('Draft', $model->unarchive_module($firm, 0, $id), 'back to draft');
            Assert::true(count($model->training()->load_history($firm, 'module', $id)) >= 3, 'history written');

            $created = $model->create_module($firm, 0, 'Zz Libtest '.substr($prefix, 11), (int) $model->training()->program_types($firm)[0]['id'], 'monthly', 'Foundational', '');
            $new = $model->get_module($firm, $created);
            Assert::same($prefix, $new['module_key'], 'key from title');
            Assert::true(count(TrainingImport::validate_module($new['content'])) > 0, 'empty module is not publishable');
        } finally {
            TrainingLibraryTestKit::cleanup($firm, $prefix);
        }
    },
    'program file creates a template with month slots' => function () {
        if (!TrainingTestKit::db_ready('library program import')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $prefix = TrainingLibraryTestKit::prefix();
        $model = new TrainingLibraryModel();

        try {
            $doc = TrainingLibraryTestKit::modules_doc(array(TrainingLibraryTestKit::test_module($prefix.'-p1')));
            $doc['kind'] = 'program';
            $doc['program'] = array(
                'key' => $prefix.'-tpl',
                'title' => 'Library Test Template',
                'program_type' => 'Security Awareness',
                'length_months' => 3,
                'onboarding_module' => 'core-onboarding',
                'months' => array(
                    array(
                        'month' => 1,
                        'modules' => array($prefix.'-p1', 'core-m01')
                    ),
                    array(
                        'month' => 2,
                        'modules' => array('core-m02')
                    )
                ),
                'settings' => array(
                    'passing_score' => 90
                )
            );
            $preview = $model->preview_import($firm, $doc);
            Assert::same(array(), $preview['errors'], 'preview ok');
            Assert::same('New Template', $preview['program']['action'], 'new template');
            $result = $model->import_document($firm, 0, $doc, 'test');
            Assert::true($result['template_id'] > 0, 'template created');
            $program = $model->training()->get_program($result['template_id'], $firm);
            Assert::same('Template', $program['program_kind'], 'kind');
            Assert::same(4, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_program_slots WHERE company_id = :c and program_id = :p and module_id IS NOT NULL', array('c' => $firm, 'p' => $result['template_id'])), 'slots');
            Assert::same(1, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_program_slots WHERE company_id = :c and program_id = :p and month_number = 0', array('c' => $firm, 'p' => $result['template_id'])), 'onboarding slot');
            Assert::same(90, (int) $model->training()->settings_values($firm, $result['template_id'])['passing_score'], 'template setting');

            $again = $model->import_document($firm, 0, $doc, 'test');
            Assert::same($result['template_id'], $again['template_id'], 'existing template reused');
            Assert::same(1, TrainingLibraryTestKit::count('SELECT COUNT(*) FROM training_programs WHERE company_id = :c and template_key = :k', array('c' => $firm, 'k' => $prefix.'-tpl')), 'no duplicate template');

            $export = $model->export_program($firm, $result['template_id']);
            Assert::same(array(), TrainingImport::validate_document(json_decode(TrainingImport::encode($export), true))['errors'], 'export is importable');
            Assert::same('core-onboarding', $export['program']['onboarding_module'], 'onboarding exported');
            Assert::same(4, count($export['modules']), 'modules exported');
        } finally {
            TrainingLibraryTestKit::cleanup($firm, $prefix);
        }
    },
    'library rows are scoped to the firm' => function () {
        if (!TrainingTestKit::db_ready('library firm scope')) {
            return;
        }
        $firm = TrainingTestKit::firm_id();
        $other = 987654321;
        $model = new TrainingLibraryModel();
        $row = $model->find_by_key($firm, 'core-m01');
        Assert::true($row !== null, 'firm has core-m01');
        Assert::same(array(), $model->list_modules($other), 'other firm lists none');
        Assert::same(null, $model->get_module($other, (int) $row['id']), 'other firm cannot load');
        Assert::same(null, $model->find_by_key($other, 'core-m01'), 'other firm cannot find key');
        Assert::same(array(), $model->export_modules($other, array((int) $row['id']))['modules'], 'other firm cannot export');
        $preview = $model->preview_import($other, TrainingLibraryTestKit::doc('training-core.json'));
        Assert::same(13, $preview['counts']['New'], 'other firm sees every key as new');
        $threw = false;
        try {
            $model->publish($other, 0, (int) $row['id'], '', false);
        } catch (Throwable $e) {
            $threw = true;
        }
        Assert::true(!$threw, 'publish for another firm returns an error');
        Assert::same(array('Module not found.'), $model->publish($other, 0, (int) $row['id'], '', false)['errors'], 'not found for other firm');
    },
    'staff cannot publish and learners cannot reach the library over HTTP' => function () {
        if (!TrainingTestKit::db_ready('library http roles')) {
            return;
        }
        $model = new TrainingLibraryModel();
        $row = $model->find_by_key(TrainingTestKit::firm_id(), 'core-m01');
        $out = TrainingLibraryTestKit::http(
            "mid = ".(int) $row['id']."\n"
            ."out = {}\n"
            ."s = Client('training-staff')\n"
            ."out['staff_publish'] = s.api('training_module_publish', {'module_id': mid})\n"
            ."out['staff_list'] = s.api('training_library_list', {}).get('success')\n"
            ."out['staff_page'] = s.get('/training/module/id/%d' % mid)[0]\n"
            ."out['staff_starter'] = bool(s.api('training_library_load_starter', {}).get('success'))\n"
            ."out['admin_starter'] = Client('training-admin').api('training_library_load_starter', {})\n"
            ."l = Client('training-learner')\n"
            ."r = l.api('training_library_list', {})\n"
            ."out['learner_list'] = bool(r.get('success'))\n"
            ."out['learner_publish'] = bool(l.api('training_module_publish', {'module_id': mid}).get('success'))\n"
            ."out['learner_import'] = bool(l.api('training_import_preview', {'json_text': '{}'}).get('success'))\n"
            ."out['learner_page'] = l.get('/training/library')[0]\n"
            ."out['learner_export'] = l.get('/training/library_export/id/%d' % mid)[0]\n"
            ."print(json.dumps(out))\n"
        );
        if ($out === null) {
            return;
        }
        $lines = array_filter(explode("\n", trim($out)));
        $result = json_decode((string) end($lines), true);
        Assert::true(is_array($result), 'helper output: '.substr($out, 0, 300));
        Assert::same(false, $result['staff_publish']['success'], 'staff publish refused');
        Assert::same('You do not have access to this.', $result['staff_publish']['message'], 'refusal message');
        Assert::same(true, $result['staff_list'], 'staff can list');
        Assert::same(200, $result['staff_page'], 'staff can open module');
        Assert::same(false, $result['staff_starter'], 'staff cannot load starter content');
        Assert::same(true, $result['admin_starter']['success'], 'admin loads starter content');
        Assert::same(0, $result['admin_starter']['created'], 'starter already present, nothing added');
        Assert::same(false, $result['learner_list'], 'learner list refused');
        Assert::same(false, $result['learner_publish'], 'learner publish refused');
        Assert::same(false, $result['learner_import'], 'learner import refused');
        Assert::true($result['learner_page'] !== 200, 'learner library page refused');
        Assert::true($result['learner_export'] !== 200, 'learner export refused');
    },
);
