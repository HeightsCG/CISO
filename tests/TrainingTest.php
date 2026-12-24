<?php
require_once __DIR__.'/lib/TrainingTestKit.php';

return array(

    'settings show plain field names and store tags' => function () {
        $display = TrainingSettings::to_display('Hi {{FIRST_NAME}}, see {{TRAINING_LINK}}');
        Assert::same('Hi [First Name], see [Training Link]', $display, 'display form');
        Assert::same('Hi {{FIRST_NAME}}, see {{TRAINING_LINK}}', TrainingSettings::from_display($display), 'stored form');
        Assert::same('Hi EVIL x', TrainingSettings::from_display('Hi {{EVIL}} x'), 'typed tags are not kept as tags');
        Assert::same('Hello Ann', TrainingSettings::fill('Hello {{FIRST_NAME}}{{UNKNOWN}}', array(
            'FIRST_NAME' => 'Ann'
        )), 'fill');
    },

    'settings validation' => function () {
        list($error) = TrainingSettings::validate('29', '09:00', '30', 'S', 'M');
        Assert::same('Choose a Send Day.', $error, 'send day over 28');
        list($error) = TrainingSettings::validate('5', '09:15', '30', 'S', 'M');
        Assert::same('Choose a Send Time.', $error, 'send time off the half hour');
        list($error) = TrainingSettings::validate('5', '09:30', '0', 'S', 'M');
        Assert::true($error !== '', 'due window of 0');
        list($error, $clean) = TrainingSettings::validate('5', '09:30', '14', '[Month Name] Training', 'Go: [Training Link]');
        Assert::same('', $error, 'valid settings');
        Assert::same('{{MONTH_NAME}} Training', $clean['email_subject'], 'subject stored with tags');
    },

    'csv import reads names and emails' => function () {
        list($error, $people, $skipped) = TrainingImport::parse("First Name,Last Name,Email\nAnn,Lee,ANN@example.com\nBob,,not-an-email\nCy,Ng,ann@example.com\n");
        Assert::same('', $error, 'no error');
        Assert::same(1, count($people), 'one person');
        Assert::same('ann@example.com', $people[0]['email'], 'email lower case');
        Assert::same('Ann Lee', $people[0]['name'], 'name joined');
        Assert::same(2, count($skipped), 'bad email and duplicate skipped');
        list($error) = TrainingImport::parse("Foo,Bar\nx,y\n");
        Assert::true($error !== '', 'missing columns refused');
    },

    'current month counts calendar months less paused months' => function () {
        $assignment = array(
            'start_month' => '2026-11',
            'assignment_status' => 'Active',
            'paused_month' => null,
            'paused_months' => 0
        );
        Assert::same(0, TrainingClientsModel::current_month($assignment, '2026-10'), 'before start');
        Assert::same(1, TrainingClientsModel::current_month($assignment, '2026-11'), 'first month');
        Assert::same(3, TrainingClientsModel::current_month($assignment, '2027-01'), 'across the year');
        $assignment['assignment_status'] = 'Paused';
        $assignment['paused_month'] = '2026-12';
        Assert::same(2, TrainingClientsModel::current_month($assignment, '2027-03'), 'paused stands still');
        $assignment['assignment_status'] = 'Active';
        $assignment['paused_month'] = null;
        $assignment['paused_months'] = 3;
        Assert::same(2, TrainingClientsModel::current_month($assignment, '2027-03'), 'resumed without the paused months');
    },

    'program with no months waits instead of finishing' => function () {
        if (!TrainingTestKit::db_ready('empty program')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $programs = new TrainingProgramsModel();
            $clients = new TrainingClientsModel();
            $program_id = $programs->create_program($firm, 'Empty Program', '', 0);
            $clients->assign($firm, $client, $program_id, '2027-01', 0);
            (new TrainingScheduler())->run(new DateTimeImmutable('2027-01-29 20:00:00', new DateTimeZone('UTC')), $firm);
            $rows = $clients->active_assignments($firm);
            Assert::same(1, count($rows), 'still active');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'module delete empties its months and keeps history' => function () {
        if (!TrainingTestKit::db_ready('module delete')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $library = new TrainingLibraryModel();
            $programs = new TrainingProgramsModel();
            $clients = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $module_id = TrainingTestKit::published_module($firm, 'Gone Module');
            $kept = TrainingTestKit::published_module($firm, 'Kept Module');
            $program_id = $programs->create_program($firm, 'Module Program', '', 0);
            $programs->set_month_module($firm, $program_id, $programs->add_month($firm, $program_id), $module_id);
            $programs->set_month_module($firm, $program_id, $programs->add_month($firm, $program_id), $kept);
            $person_id = $clients->add_person($firm, $client, 'Ann Lee', 'ann.lee@example.com', 'Manual', null, null, 0);
            $assignment_id = $clients->assign($firm, $client, $program_id, date('Y-m'), 0);
            $sends->create_send($firm, $client, $person_id, $assignment_id, 1, $module_id, 'Gone Module', date('Y-m'), date('Y-m-d H:i:s', time() + 86400));

            $library->save_module($firm, $module_id, 'Gone Module', "Line one\n\nLine two", 0);
            Assert::same("Line one\n\nLine two", $library->get_module($module_id, $firm)['module_details'], 'details saved');
            $library->delete_module($firm, $module_id);
            Assert::same(null, $library->get_module($module_id, $firm), 'module gone');
            Assert::same(0, count($library->questions($module_id, $firm)), 'questions gone');
            Assert::same(array(0, $kept), array_column($programs->months($program_id, $firm), 'module_id'), 'its month is empty, the other is not');
            Assert::same('Gone Module', $sends->person_sends($firm, $person_id)[0]['module_title'], 'history kept');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'program months add, fill, reorder and remove' => function () {
        if (!TrainingTestKit::db_ready('program months')) {
            return;
        }

        try {
            list($firm) = TrainingTestKit::firm_with_client();
            $programs = new TrainingProgramsModel();
            $program_id = $programs->create_program($firm, 'Test Program', '', 0);
            $first = $programs->add_month($firm, $program_id);
            $second = $programs->add_month($firm, $program_id);
            $third = $programs->add_month($firm, $program_id);
            $module_id = (new TrainingLibraryModel())->create_module($firm, 'Month Module', '', 0);
            $programs->set_month_module($firm, $program_id, $third, $module_id);
            $programs->renumber($firm, $program_id, array(
                $third,
                $first,
                $second
            ));
            $months = $programs->months($program_id, $firm);
            Assert::same($module_id, (int) $months[0]['module_id'], 'moved month keeps its module');
            Assert::same('Month Module', $months[0]['module_title'], 'title shown');
            $programs->remove_month($firm, $program_id, $first);
            $months = $programs->months($program_id, $firm);
            Assert::same(2, count($months), 'two months left');
            Assert::same(array(1, 2), array_map(function ($m) {
                return (int) $m['month_number'];
            }, $months), 'renumbered from 1');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'removing a month never makes a client skip or repeat one' => function () {
        if (!TrainingTestKit::db_ready('month removal')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $programs = new TrainingProgramsModel();
            $clients = new TrainingClientsModel();
            $program_id = $programs->create_program($firm, 'Removal Program', '', 0);
            $ids = array();

            foreach (array(1, 2, 3, 4, 5) as $number) {
                $ids[$number] = $programs->add_month($firm, $program_id);
                $programs->set_month_module($firm, $program_id, $ids[$number], TrainingTestKit::published_module($firm, 'Module '.$number));
            }

            $zone = (new TrainingModel())->client_zone($client, $firm);
            $first = new DateTimeImmutable('first day of this month 12:00', $zone);
            $ann = $clients->add_person($firm, $client, 'Ann Lee', 'ann.lee@example.com', 'Manual', null, null, 0);
            $assignment_id = $clients->assign($firm, $client, $program_id, $first->modify('-2 months')->format('Y-m'), 0);
            $scheduler = new TrainingScheduler();
            $titles = function ($person_id) use ($firm) {
                $out = array_column((new TrainingSendsModel())->person_sends($firm, $person_id), 'module_title');
                sort($out);

                return $out;
            };

            foreach (array(-2, -1) as $offset) {
                $scheduler->run($first->modify($offset.' months')->modify('+27 days'), $firm);
            }

            $bob = $clients->add_person($firm, $client, 'Bob Ng', 'bob.ng@example.com', 'Manual', null, null, 0);
            $scheduler->run($first->modify('+27 days'), $firm);
            Assert::same(array('Module 1', 'Module 2', 'Module 3'), $titles($ann), 'three months sent');

            $programs->remove_month($firm, $program_id, $ids[1]);
            $programs->remove_month($firm, $program_id, $ids[3]);
            Assert::same(array(1, 2, 3), array_column($programs->months($program_id, $firm), 'month_number'), 'renumbered');
            $scheduler->run($first->modify('+27 days'), $firm);
            Assert::same(array('Module 1', 'Module 2', 'Module 3'), $titles($ann), 'history kept, nothing extra this month');
            Assert::same(array('Module 3'), $titles($bob), 'no earlier month sent instead');

            $scheduler->run($first->modify('+1 month')->modify('+27 days'), $firm);
            Assert::same(array('Module 1', 'Module 2', 'Module 3', 'Module 4'), $titles($ann), 'next month is still the next one');

            $programs->delete_program($firm, $program_id);
            Assert::same(4, count($titles($ann)), 'history stays after the program is deleted');
            Assert::same(0, count($clients->assignments($firm, $client)), 'client is no longer on it');
            $after = $scheduler->run($first->modify('+2 months')->modify('+27 days'), $firm);
            Assert::same(0, $after['sends'], 'nothing more is sent');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'program delete, and removing a program from a client' => function () {
        if (!TrainingTestKit::db_ready('program delete')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $programs = new TrainingProgramsModel();
            $loose = $programs->create_program($firm, 'Loose Program', '', 0);
            $programs->add_month($firm, $loose);
            $programs->save_program($firm, $loose, 'Loose Program', 'What it covers', 0);
            Assert::same('What it covers', $programs->get_program($loose, $firm)['program_description'], 'description saved');
            $programs->delete_program($firm, $loose);
            Assert::same(null, $programs->get_program($loose, $firm), 'program gone');
            Assert::same(0, $programs->month_count($loose, $firm), 'months gone');
            $assigned = $programs->create_program($firm, 'Assigned Program', '', 0);
            $clients = new TrainingClientsModel();
            $assignment = $clients->assign($firm, $client, $assigned, date('Y-m'), 0);
            $clients->remove_assignment($firm, $assignment);
            $programs->delete_program($firm, $assigned);
            Assert::same(null, $programs->get_program($assigned, $firm), 'deleted');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'monthly run sends, emails once, starts late people at the current month and completes' => function () {
        if (!TrainingTestKit::db_ready('monthly run')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $programs = new TrainingProgramsModel();
            $clients = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $program_id = $programs->create_program($firm, 'Run Program', '', 0);

            foreach (array(1, 2, 3) as $number) {
                $month_id = $programs->add_month($firm, $program_id);
                $programs->set_month_module($firm, $program_id, $month_id, TrainingTestKit::published_module($firm, 'Module '.$number));
            }

            $clients->add_person($firm, $client, 'Ann Lee', 'ann.lee@example.com', 'Manual', null, null, 0);
            $assignment_id = $clients->assign($firm, $client, $program_id, '2026-11', 0);
            $scheduler = new TrainingScheduler();

            $early = $scheduler->run(new DateTimeImmutable('2026-12-01 08:00', new DateTimeZone('UTC')), $firm);
            Assert::same(0, $early['sends'], 'nothing before Send Day and Send Time');

            $run = $scheduler->run(new DateTimeImmutable('2026-12-02 10:00', new DateTimeZone('UTC')), $firm);
            Assert::same(1, $run['sends'], 'one send');
            Assert::same(1, $run['emails'], 'one email');
            $again = $scheduler->run(new DateTimeImmutable('2026-12-02 10:05', new DateTimeZone('UTC')), $firm);
            Assert::same(0, $again['emails'], 'no second email');

            $bob = $clients->add_person($firm, $client, 'Bob Ng', 'bob.ng@example.com', 'Manual', null, null, 0);
            $scheduler->run(new DateTimeImmutable('2026-12-10 10:00', new DateTimeZone('UTC')), $firm);
            Assert::true($sends->has_send($assignment_id, $bob, 2), 'late person starts at the current month');
            Assert::true(!$sends->has_send($assignment_id, $bob, 1), 'late person does not get month 1');

            $scheduler->run(new DateTimeImmutable('2027-02-02 10:00', new DateTimeZone('UTC')), $firm);
            Assert::same('Completed', $clients->get_assignment($assignment_id, $firm, $client)['assignment_status'], 'completed after the last month');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'learner link: video first, answers once, done, then shown as done' => function () {
        if (!TrainingTestKit::db_ready('learner link')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $programs = new TrainingProgramsModel();
            $clients = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $program_id = $programs->create_program($firm, 'Link Program', '', 0);
            $module_id = TrainingTestKit::published_module($firm, 'Link Module');
            $programs->set_month_module($firm, $program_id, $programs->add_month($firm, $program_id), $module_id);
            $person_id = $clients->add_person($firm, $client, 'Ann Lee', 'ann.lee@example.com', 'Manual', null, null, 0);
            $assignment_id = $clients->assign($firm, $client, $program_id, date('Y-m'), 0);
            $send_id = $sends->create_send($firm, $client, $person_id, $assignment_id, 1, $module_id, 'Link Module', date('Y-m'), date('Y-m-d H:i:s', time() + 86400));
            $token = $sends->get_send($send_id, $firm)['send_token'];

            Assert::true(TrainingTake::open_send('nope') === null, 'unknown token');
            $send = TrainingTake::open_send($token);
            Assert::true($send !== null, 'open within the Due Window');
            $module = (new TrainingLibraryModel())->get_module($module_id, $firm);

            list($error) = TrainingTake::answer($module, $send, 1, 0);
            Assert::same('Watch the video to the end first.', $error, 'locked before the video ends');

            $sends->mark_video_done($firm, $send_id);
            list($error, $result) = TrainingTake::answer($module, TrainingTake::open_send($token), 1, 1);
            Assert::same('', $error, 'first answer');
            Assert::same(false, $result['is_correct'], 'wrong answer marked wrong');
            Assert::same('Reporting stops the attack early.', $result['explanation'], 'explanation shown');
            list($error) = TrainingTake::answer($module, TrainingTake::open_send($token), 1, 0);
            Assert::same('This question has already been answered.', $error, 'no retakes');
            list($error, $result) = TrainingTake::answer($module, TrainingTake::open_send($token), 2, 1);
            Assert::same(true, $result['is_correct'], 'right answer');
            Assert::same(true, $result['finished'], 'done after the last question');

            Assert::same('Done', $sends->this_month($firm, $client, date('Y-m'))[$person_id] ?? '', 'client panel shows Done');

            $payload = TrainingTake::payload($module, null);
            Assert::same(true, $payload['preview'], 'preview payload');
            Assert::same(false, $payload['questions'][0]['answered'], 'preview saves nothing');

            (new Database())->prepare('UPDATE training_sends SET due_at = :d WHERE id = :i')->execute(array(
                'd' => date('Y-m-d H:i:s', time() - 60),
                'i' => $send_id
            ));
            Assert::true(TrainingTake::open_send($token) === null, 'closed after the Due Window');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'directory sync adds, updates and removes only its own people' => function () {
        if (!TrainingTestKit::db_ready('directory sync')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $clients = new TrainingClientsModel();
            $clients->add_person($firm, $client, 'Hand Added', 'hand@example.com', 'Manual', null, null, 0);
            $directory = new TrainingDirectoryModel();
            $connection_id = $directory->create_connection($firm, $client, 'Google', 0);
            $directory->record_sign_in($firm, $connection_id, 'example.com', 'example.com', 'admin@example.com', 'r', 0);
            $users = array(
                array(
                    'id' => 'u1',
                    'email' => 'ann@example.com',
                    'first_name' => 'Ann',
                    'last_name' => 'Lee',
                    'enabled' => true,
                    'guest' => false,
                    'service' => false
                ),
                array(
                    'id' => 'u2',
                    'email' => 'guest@example.com',
                    'first_name' => 'Gus',
                    'last_name' => 'Guest',
                    'enabled' => true,
                    'guest' => true,
                    'service' => false
                )
            );
            $factory = function () use (&$users) {
                return new class($users) extends TrainingDirectoryProvider {
                    private $list;

                    public function __construct(array $list)
                    {
                        $this->list = $list;
                    }

                    public function provider_name(): string
                    {
                        return 'Fake';
                    }

                    protected function token_url(): string
                    {
                        return '';
                    }

                    protected function account(array $claims): array
                    {
                        return array('', '', '');
                    }

                    protected function request_token(): array
                    {
                        return array('t', time() + 3600);
                    }

                    public function users(): array
                    {
                        return $this->list;
                    }

                    protected function probe(): void
                    {
                    }

                    public function fresh_token()
                    {
                        return null;
                    }
                };
            };
            $sync = new TrainingDirectorySync($factory);
            list($ok) = $sync->run($firm, $connection_id, 0);
            Assert::true($ok, 'first sync');
            Assert::same(array('ann@example.com', 'hand@example.com'), array_map(function ($p) {
                return $p['email'];
            }, $clients->people($firm, $client)), 'member added, guest skipped');

            $users = array();
            $sync->run($firm, $connection_id, 0);
            Assert::same(2, count($clients->people($firm, $client)), 'an empty read removes nobody');

            $users = array(
                array(
                    'id' => 'u3',
                    'email' => 'cy@example.com',
                    'first_name' => 'Cy',
                    'last_name' => 'Ng',
                    'enabled' => true,
                    'guest' => false,
                    'service' => false
                )
            );
            $sync->run($firm, $connection_id, 0);
            Assert::same(array('cy@example.com', 'hand@example.com'), array_map(function ($p) {
                return $p['email'];
            }, $clients->people($firm, $client)), 'gone member removed, hand-added person kept');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'a Microsoft sign-in connects the client and brings in its people' => function () {
        if (!TrainingTestKit::db_ready('directory sign-in')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $directory = new TrainingDirectoryModel();
            $id = $directory->create_connection($firm, $client, 'Microsoft', 7);
            $state = $directory->new_state($firm, $id, 7);
            $tenant = '11111111-2222-3333-4444-555555555555';
            $transport = new class($tenant) implements TrainingDirectoryTransport {
                public $tenant;

                public $posts = array();

                public function __construct(string $tenant)
                {
                    $this->tenant = $tenant;
                }

                public function send(string $method, string $url, array $headers, string $body): array
                {
                    if ($method === 'POST') {
                        parse_str($body, $fields);
                        $this->posts[] = $fields;
                        $claims = rtrim(strtr(base64_encode(json_encode(array(
                            'aud' => 'app',
                            'tid' => $this->tenant,
                            'preferred_username' => 'Admin@Example.com'
                        ))), '+/', '-_'), '=');
                        $reply = array(
                            'access_token' => 'a',
                            'refresh_token' => 'r'.count($this->posts),
                            'expires_in' => 3600,
                            'id_token' => 'h.'.$claims.'.s'
                        );
                    } else {
                        $reply = array(
                            'value' => array(
                                array(
                                    'id' => 'u1',
                                    'displayName' => 'Ann Lee',
                                    'mail' => 'ann@example.com',
                                    'accountEnabled' => true
                                )
                            )
                        );
                    }

                    return array(
                        'status' => 200,
                        'headers' => array(),
                        'body' => json_encode($reply)
                    );
                }

                public function pause(int $seconds): void
                {
                }
            };
            $sync = new TrainingDirectorySync(function (array $connection, TrainingDirectoryModel $model) use ($transport) {
                list($token, $expires) = $model->cached_token($connection);

                return new TrainingDirectoryMicrosoft($transport, 'app', 'secret', (string) $connection['refresh_token'], $token, $expires);
            });

            Assert::same(null, $directory->take_state($firm, $state, 8), 'another user cannot finish the sign-in');
            $connection = $directory->take_state($firm, $state, 7);
            Assert::same(null, $directory->take_state($firm, $state, 7), 'a state works once');
            list($ok, $message) = $sync->sign_in($firm, $connection, 'code', 7);
            Assert::true($ok, 'signed in: '.$message);
            $row = $directory->get_connection($id, $firm);
            Assert::same('Connected', $row['connection_status'], 'connected');
            Assert::same('admin@example.com', $row['admin_email'], 'account shown');
            Assert::same('r1', $row['refresh_token'], 'refresh token kept');
            Assert::same(1, count((new TrainingClientsModel())->people($firm, $client)), 'people added');

            $directory->store_token($firm, $id, '', 0, 'r1');
            list($ok) = $sync->run($firm, $id, 0);
            Assert::true($ok, 'later sync');
            Assert::same('refresh_token', $transport->posts[1]['grant_type'], 'later sync uses the refresh token');
            Assert::same('r2', $directory->get_connection($id, $firm)['refresh_token'], 'replaced refresh token kept');

            $transport->tenant = '99999999-2222-3333-4444-555555555555';
            list($ok) = $sync->sign_in($firm, $directory->get_connection($id, $firm), 'code', 7);
            Assert::true(!$ok, 'another organization is refused');
            Assert::same($tenant, $directory->get_connection($id, $firm)['consented_tenant'], 'first organization kept');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'the training stats count people, completion, overdue, score and phishing clicks' => function () {
        if (!TrainingTestKit::db_ready('training stats')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $programs = new TrainingProgramsModel();
            $clients = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $program = $programs->create_program($firm, 'P', '', 0);
            $programs->add_month($firm, $program);
            $before = '2026-02-20 00:00:00';
            $after = '2026-03-02 00:00:00';
            Assert::same(null, TrainingOverview::build($firm, $before), 'no stats until there are people');

            $clients->assign($firm, $client, $program, '2026-01', 0);
            $assignment = (int) $clients->active_assignments($firm)[0]['id'];
            $people = array();
            $made = array();
            foreach (array('ann', 'bob', 'cy') as $name) {
                $people[] = $clients->add_person($firm, $client, $name, $name.'@example.com', 'Manual', null, null, 0);
            }

            foreach ($people as $person) {
                $sends->create_send($firm, $client, $person, $assignment, 1, 1, 'M', '2026-01', '2026-02-01 00:00:00');
                $made[] = $sends->create_send($firm, $client, $person, $assignment, 2, 1, 'M', '2026-02', '2026-03-01 00:00:00');
            }
            $sends->mark_finished($firm, $made[0]);
            $figures = array_column(TrainingOverview::build($firm, $before), 'value', 'label');
            Assert::same(array('People' => '3', 'Training Completed' => '33%', 'Overdue' => '3'), $figures, 'completion is the latest month; overdue covers every month');

            $clients->remove_person($firm, $people[1]);
            $figures = array_column(TrainingOverview::build($firm, $after), 'value', 'label');
            Assert::same(array('People' => '2', 'Training Completed' => '50%', 'Overdue' => '2'), $figures, 'a removed person no longer counts');

            $phish = new TrainingPhishModel();
            $template_id = $phish->create_template($firm, array(
                'template_name' => 'T',
                'email_body' => 'Hi %%PHISH_LINK%%'
            ), 0);
            $test_id = $phish->create_test($firm, $client, 1, 1, '2026-02', $phish->get_template($template_id, $firm), null, $before);
            foreach (array($people[0], $people[2]) as $person) {
                $target = $phish->create_target($firm, $test_id, $client, array(
                    'id' => $person,
                    'person_name' => 'P',
                    'email' => 'p@example.com'
                ));
                $phish->mark_delivered($firm, $target, '', $before);
            }
            $phish->mark('clicked_at', (string) $phish->get_target($target, $firm)['phish_token']);
            $figures = array_column(TrainingOverview::build($firm, $after), 'value', 'label');
            Assert::same('50%', $figures['Phishing Click Rate'], 'half of the delivered tests were clicked');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'a phishing email fills merge fields, carries the lure link and an open pixel' => function () {
        $campaign = array(
            'email_subject' => 'Action needed, {{FIRST_NAME}}',
            'email_body' => 'Hi {{FIRST_NAME}} at {{CLIENT_NAME}}, review here: %%PHISH_LINK%%',
            'sender_name' => 'IT Desk',
            'sender_email' => 'it@vendor.example'
        );
        $target = array(
            'person_name' => 'Dana Ortiz',
            'email' => 'dana@example.com',
            'phish_token' => str_repeat('a', 64)
        );
        list($subject, $body) = TrainingPhishMailer::compose($campaign, $target, array(
            'company_name' => 'Acme Air'
        ), array(
            'company_name' => 'Firm'
        ));
        Assert::same('Action needed, Dana', $subject, 'subject merge-filled');
        Assert::true(strpos($body, 'Dana at Acme Air') !== false, 'body merge-filled');
        Assert::true(strpos($body, '/training/phishclick/token/'.str_repeat('a', 64)) !== false, 'lure link present');
        Assert::true(strpos($body, '/training/phishopen/token/'.str_repeat('a', 64)) !== false, 'open pixel present');
        Assert::true(strpos($body, '%%PHISH_LINK%%') === false, 'placeholder replaced');
    },

    'a body without the placeholder still gets the lure link appended' => function () {
        list($ignore, $body) = TrainingPhishMailer::compose(array(
            'email_subject' => 'Hi',
            'email_body' => 'No link here.',
            'sender_name' => '',
            'sender_email' => 'x@y.example'
        ), array(
            'person_name' => 'Al',
            'email' => 'al@example.com',
            'phish_token' => str_repeat('b', 64)
        ), array(), array());
        Assert::true(strpos($body, '/training/phishclick/token/'.str_repeat('b', 64)) !== false, 'link appended');
    },

    'phishing delivery stays logged-only off production, and injection is not enabled yet' => function () {
        Assert::true(!(TrainingPhishMailer::live_enabled()), 'not live off production');
        list($ok, $error) = TrainingPhishMailer::deliver(array(
            'email_subject' => 'Hi',
            'email_body' => '%%PHISH_LINK%%',
            'sender_name' => 'IT',
            'sender_email' => 'it@vendor.example'
        ), array(
            'person_name' => 'Al',
            'email' => 'al@example.com',
            'phish_token' => str_repeat('c', 64)
        ), array(), array(), array(
            'provider' => 'Microsoft'
        ));
        Assert::true(!($ok), 'nothing delivered off production');
        Assert::same('', $error, 'logged-only is not an error');
        list($mok, $merror) = TrainingPhishProvider::inject(array(
            'provider' => 'Microsoft'
        ), array(
            'sender_name' => 'IT',
            'sender_email' => 'it@vendor.example'
        ), array(
            'email' => 'al@example.com'
        ), 'Sub', '<p>Body</p>');
        Assert::true(!($mok), 'injection not enabled');
        Assert::true($merror !== '', 'injection reports why');
    },

    'the Graph and Gmail payloads are shaped correctly' => function () {
        $campaign = array(
            'sender_name' => 'Help Desk',
            'sender_email' => 'help@vendor.example'
        );
        $graph = TrainingPhishProvider::graph_message($campaign, 'ann@acme.example', 'Reset', '<p>Hi</p>');
        Assert::same('Reset', $graph['subject'], 'graph subject');
        Assert::same('help@vendor.example', $graph['from']['emailAddress']['address'], 'graph from');
        Assert::same('ann@acme.example', $graph['toRecipients'][0]['emailAddress']['address'], 'graph to');
        $gmail = TrainingPhishProvider::gmail_message($campaign, 'ann@acme.example', 'Reset', '<p>Hi</p>');
        $raw = base64_decode(strtr($gmail['raw'], '-_', '+/'));
        Assert::true(strpos($raw, 'To: ann@acme.example') !== false, 'gmail To header');
        Assert::true(strpos($raw, 'Help Desk') !== false, 'gmail From name');
        Assert::true(in_array('INBOX', $gmail['labelIds'], true), 'gmail inbox label');
    },

    'a phishing test makes one target per person, tracks events, and remediates once' => function () {
        if (!TrainingTestKit::db_ready('phishing campaign')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $clients = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $phish = new TrainingPhishModel();
            $module = TrainingTestKit::published_module($firm, 'After A Phish');
            $template_id = $phish->create_template($firm, array(
                'template_name' => 'Fake Reset',
                'sender_name' => 'IT Desk',
                'sender_email' => 'it@vendor.example',
                'email_subject' => 'Reset your password',
                'email_body' => 'Click %%PHISH_LINK%%',
                'lure_kind' => 'Credential Capture',
                'teachable_html' => '<p>This was a test.</p>',
                'remediation_module_id' => $module
            ), 0);
            $template = $phish->get_template($template_id, $firm);
            Assert::true($template !== null, 'template saved');

            $people = array();
            foreach (array('ann', 'bob', 'cy') as $name) {
                $people[] = $clients->add_person($firm, $client, ucfirst($name), $name.'@example.com', 'Manual', null, null, 0);
            }

            $test_id = $phish->create_test($firm, $client, 1, 1, '2026-12', $template, 'Microsoft', '2026-12-01 09:00:00');
            $made = array();
            foreach ($people as $person) {
                $made[] = $phish->create_target($firm, $test_id, $client, array(
                    'id' => $person,
                    'person_name' => 'P'.$person,
                    'email' => 'p'.$person.'@example.com'
                ));
            }
            Assert::same(3, count(array_filter($made)), 'one target per person');
            Assert::same(0, $phish->create_target($firm, $test_id, $client, array(
                'id' => $people[0],
                'person_name' => 'again',
                'email' => 'p'.$people[0].'@example.com'
            )), 'the same person is not targeted twice');

            $first = $phish->get_target($made[0], $firm);
            $token = (string) $first['phish_token'];
            $phish->mark('opened_at', $token);
            $phish->mark('clicked_at', $token);
            $phish->mark('credential_at', $token);
            $again = $phish->target_by_token($token);
            Assert::true($again['opened_at'] !== null && $again['clicked_at'] !== null && $again['credential_at'] !== null, 'events recorded');
            Assert::same('Credential Capture', $again['lure_kind'], 'campaign lure carried on the token');

            $send_id = $sends->create_remediation_send($firm, $client, $people[0], $test_id, $module, 'After A Phish', '2027-01-01 00:00:00');
            Assert::true($send_id > 0, 'remediation send created');
            Assert::same($send_id, $sends->create_remediation_send($firm, $client, $people[0], $test_id, $module, 'After A Phish', '2027-01-01 00:00:00'), 'remediation is queued once per campaign');
            $phish->set_remediation($firm, $made[0], $send_id);

            $roll = $phish->rollup($test_id, $firm);
            Assert::same(array(3, 0, 1, 1, 1), array($roll['people'], $roll['delivered'], $roll['opened'], $roll['clicked'], $roll['entered']), 'rollup counts');
            Assert::same(1, count($phish->assignment_tests($firm, 1)), 'test listed for the assignment');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'every failed phishing test shares one training and one message per firm' => function () {
        if (!TrainingTestKit::db_ready('phishing settings')) {
            return;
        }

        try {
            list($firm) = TrainingTestKit::firm_with_client();
            $phish = new TrainingPhishModel();
            Assert::same(array('module_id' => 0, 'message' => TrainingPhishModel::DEFAULT_MESSAGE), $phish->settings($firm), 'defaults');
            $module = TrainingTestKit::published_module($firm, 'After A Phish');
            $phish->save_settings($firm, $module, 'First', 0);
            $phish->save_settings($firm, $module, "Second\nline", 0);
            Assert::same(array('module_id' => $module, 'message' => "Second\nline"), $phish->settings($firm), 'the last save wins');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'a phishing campaign sends one test a month, skips empty months, pauses and completes' => function () {
        if (!TrainingTestKit::db_ready('monthly phishing')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $clients = new TrainingClientsModel();
            $phish = new TrainingPhishModel();
            $campaigns = new TrainingPhishCampaignsModel();
            $template_ids = array();

            foreach (array('One', 'Two', 'Four') as $name) {
                $template_ids[] = $phish->create_template($firm, array(
                    'template_name' => $name,
                    'sender_name' => '',
                    'sender_email' => 'it@vendor.example',
                    'email_subject' => $name,
                    'email_body' => '%%PHISH_LINK%%',
                    'lure_kind' => 'Link Click',
                    'teachable_html' => 'Test',
                    'remediation_module_id' => null
                ), 0);
            }

            $clients->add_person($firm, $client, 'Ann', 'ann@example.com', 'Manual', null, null, 0);
            $clients->add_person($firm, $client, 'Bob', 'bob@example.com', 'Manual', null, null, 0);
            $campaign = $campaigns->create_campaign($firm, 'Monthly', '', 0);
            Assert::same(array(), $campaigns->months($campaign, $firm), 'a new campaign starts empty');
            for ($i = 0; $i < 4; $i++) {
                $campaigns->add_month($firm, $campaign);
            }
            $months = $campaigns->months($campaign, $firm);
            Assert::same(array(1, 2, 3, 4), array_column($months, 'month_number'), 'four numbered months');
            $campaigns->set_month_template($firm, $campaign, $months[0]['id'], $template_ids[0]);
            $campaigns->set_month_template($firm, $campaign, $months[1]['id'], $template_ids[1]);
            $campaigns->set_month_template($firm, $campaign, $months[3]['id'], $template_ids[2]);
            $assignment = $campaigns->assign($firm, $client, $campaign, '2027-01', 15, 0);

            $run = function (string $at) use ($firm) {
                return (new TrainingScheduler())->run(new DateTimeImmutable($at), $firm)['phish_sends'];
            };
            $names = function () use ($phish, $firm, $assignment) {
                return array_column($phish->assignment_tests($firm, $assignment), 'test_name');
            };

            Assert::same(0, $run('2026-12-20 23:00:00'), 'nothing before the start month');
            Assert::same(0, $run('2027-01-14 12:00:00'), 'nothing before the send day');
            Assert::same(2, $run('2027-01-15 23:30:00'), 'month 1 goes to both people');
            Assert::same(0, $run('2027-01-20 23:00:00'), 'month 1 goes out once');
            Assert::same(2, $run('2027-02-16 23:00:00'), 'month 2 goes out');
            Assert::same(array('One', 'Two'), $names(), 'each month has its own email');
            Assert::same(0, $run('2027-03-16 23:00:00'), 'an empty month sends nothing');
            $campaigns->pause($firm, $campaigns->get_assignment($assignment, $firm, $client), '2027-04');
            Assert::same(0, $run('2027-04-16 23:00:00'), 'paused sends nothing');
            $campaigns->resume($firm, $campaigns->get_assignment($assignment, $firm, $client), '2027-05');
            Assert::same(2, $run('2027-05-16 23:00:00'), 'month 4 follows the pause');
            Assert::same(array('One', 'Two', 'Four'), $names(), 'month 4 email sent');
            $run('2027-06-01 12:00:00');
            Assert::same('Completed', $campaigns->get_assignment($assignment, $firm, $client)['assignment_status'], 'completed past the last month');

            $campaigns->remove_assignment($firm, $assignment);
            Assert::same(array(), $names(), 'removing it removes its tests');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'removing a sent month of a phishing campaign keeps clients on their next month' => function () {
        if (!TrainingTestKit::db_ready('phishing months')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $phish = new TrainingPhishModel();
            $campaigns = new TrainingPhishCampaignsModel();
            $template_id = $phish->create_template($firm, array(
                'template_name' => 'T',
                'sender_name' => '',
                'sender_email' => 'it@vendor.example',
                'email_subject' => 'T',
                'email_body' => 'T',
                'lure_kind' => 'Link Click',
                'teachable_html' => 'T',
                'remediation_module_id' => null
            ), 0);
            $template = $phish->get_template($template_id, $firm);
            $campaign = $campaigns->create_campaign($firm, 'Monthly', '', 0);
            Assert::same(array(), $campaigns->months($campaign, $firm), 'a new campaign starts empty');
            for ($i = 0; $i < 5; $i++) {
                $campaigns->add_month($firm, $campaign);
            }
            $now = (new DateTimeImmutable('now', (new TrainingModel())->client_zone($client, $firm)))->format('Y-m');
            $start = DateTimeImmutable::createFromFormat('!Y-m', $now)->modify('-2 months')->format('Y-m');
            $assignment = $campaigns->assign($firm, $client, $campaign, $start, 15, 0);

            foreach (array(1, 2, 3) as $number) {
                $phish->create_test($firm, $client, $assignment, $number, $now, $template, null, TrainingModel::now());
            }

            $campaigns->remove_month($firm, $campaign, $campaigns->months($campaign, $firm)[0]['id']);
            $numbers = array_map('intval', array_column($phish->assignment_tests($firm, $assignment), 'month_number'));
            Assert::same(array(1, 2), array_slice($numbers, 0, 2), 'later tests move up');
            Assert::true($numbers[2] > TrainingPhishCampaignsModel::REMOVED_MONTH, 'the removed month stays as history');
            Assert::same(2, TrainingClientsModel::current_month($campaigns->get_assignment($assignment, $firm, $client), $now), 'the client moves back one');
            Assert::same(4, count($campaigns->months($campaign, $firm)), 'four months left');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'the client popup keeps history when it stops a program or campaign' => function () {
        if (!TrainingTestKit::db_ready('client plan')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $plan = new TrainingClientPlan();
            $campaigns = new TrainingPhishCampaignsModel();
            $phish = new TrainingPhishModel();
            $campaign = $campaigns->create_campaign($firm, 'Monthly', '', 0);
            $only = function () use ($campaigns, $firm, $client) {
                $rows = $campaigns->assignments($firm, $client);
                return $rows[count($rows) - 1];
            };

            $plan->set_phishing($firm, $client, null, $campaign, '2026-12', 10, false, '2026-12', 0);
            $first = $only();
            Assert::same(10, (int) $first['send_day'], 'assigned with its send day');

            $plan->set_phishing($firm, $client, $first, $campaign, '2026-12', 20, true, '2026-12', 0);
            Assert::same((int) $first['id'], (int) $only()['id'], 'same assignment kept');
            Assert::same(20, (int) $only()['send_day'], 'send day changed');
            Assert::same('Paused', $only()['assignment_status'], 'paused');

            $plan->set_phishing($firm, $client, $only(), $campaign, '2027-01', 20, false, '2026-12', 0);
            Assert::same(1, count($campaigns->assignments($firm, $client)), 'nothing was sent, so the old one is gone');

            $template_id = $phish->create_template($firm, array(
                'template_name' => 'T',
                'sender_name' => '',
                'sender_email' => 'it@vendor.example',
                'email_subject' => 'T',
                'email_body' => 'T',
                'lure_kind' => 'Link Click',
                'teachable_html' => 'T',
                'remediation_module_id' => null
            ), 0);
            $phish->create_test($firm, $client, (int) $only()['id'], 1, '2027-01', $phish->get_template($template_id, $firm), null, TrainingModel::now());
            $plan->turn_off_phishing($firm, $only(), '2027-01');
            Assert::same('Paused', $only()['assignment_status'], 'off keeps its place once it has sent');
            $plan->set_phishing($firm, $client, $only(), 0, '2027-01', 20, false, '2027-01', 0);
            Assert::same('Completed', $only()['assignment_status'], 'one that sent a test keeps its history');

            $program = (new TrainingProgramsModel())->create_program($firm, 'P', '', 0);
            $clients = new TrainingClientsModel();
            $plan->set_training($firm, $client, null, $program, '2026-12', false, '2026-12', 0);
            Assert::same(1, count($clients->assignments($firm, $client)), 'program assigned');
            $plan->turn_off_training($firm, $clients->assignments($firm, $client)[0], '2026-12');
            Assert::same(0, count($clients->assignments($firm, $client)), 'unsent program removed');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'no Training list row holds a button or a menu' => function () {
        $files = array_merge(glob(__DIR__.'/../app/views/training/*.php'), array(__DIR__.'/../app/views/partials/client_training_panel.php'));

        foreach ($files as $file) {
            $view = (string) file_get_contents($file);
            Assert::same(0, preg_match('/class="actions"/', $view), basename($file).' has no actions column');
            Assert::same(0, preg_match('/<td[^>]*>(?:(?!<\/td>).)*<button/s', $view), basename($file).' has no button in a row');
        }
    },

    'assessment records a score and pass or fail, separate from completion' => function () {
        if (!TrainingTestKit::db_ready('assessment scoring')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $clients = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $model = new TrainingModel();
            $person = $clients->add_person($firm, $client, 'Ann', 'ann@example.com', 'Manual', null, null, 0);

            $make = function ($month) use ($sends, $firm, $client, $person) {
                return $sends->create_send($firm, $client, $person, 0, $month, 1, 'M', '2026-0'.$month, '2026-02-01 00:00:00');
            };

            $a = $make(1);
            $sends->add_answer($firm, $a, 1, 1, 'Q1', 'x', true);
            $sends->add_answer($firm, $a, 2, 2, 'Q2', 'y', true);
            $sends->mark_finished($firm, $a);
            $ra = $sends->assessment($firm, $a);
            Assert::same('Passed', $ra['result'], 'all correct passes');
            Assert::same(100, $ra['score'], 'all correct is 100 percent');
            Assert::same(80, $ra['required'], 'the default required score is recorded');

            $b = $make(2);
            $sends->add_answer($firm, $b, 1, 1, 'Q1', 'x', true);
            $sends->add_answer($firm, $b, 2, 2, 'Q2', 'y', false);
            $sends->mark_finished($firm, $b);
            $rb = $sends->assessment($firm, $b);
            Assert::same('Failed', $rb['result'], 'half correct fails the 80 threshold');
            Assert::same(50, $rb['score'], 'half correct is 50 percent');
            Assert::same(1, $rb['correct'], 'one correct');
            Assert::same(2, $rb['total'], 'two questions');
            Assert::true($sends->get_send($b, $firm)['finished_at'] !== null, 'a failed assessment still completes the training');

            $model->save_settings($firm, $client, 1, '09:00', 30, 'S', 'M', 40, 0);
            $c = $make(3);
            $sends->add_answer($firm, $c, 1, 1, 'Q1', 'x', true);
            $sends->add_answer($firm, $c, 2, 2, 'Q2', 'y', false);
            $sends->mark_finished($firm, $c);
            Assert::same('Passed', $sends->assessment($firm, $c)['result'], '50 percent passes a 40 threshold');

            $model->save_settings($firm, $client, 1, '09:00', 30, 'S', 'M', 100, 0);
            Assert::same(80, $sends->assessment($firm, $b)['required'], 'a later threshold change does not rewrite history');
            Assert::same('Failed', $sends->assessment($firm, $b)['result'], 'the historical result stays');

            $d = $make(4);
            $sends->mark_finished($firm, $d);
            $rd = $sends->assessment($firm, $d);
            Assert::same(0, $rd['total'], 'a module with no questions records no total');
            Assert::same(100, $rd['score'], 'no questions scores 100');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'a campaign with an empty month is not complete and cannot be assigned' => function () {
        if (!TrainingTestKit::db_ready('campaign completeness')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $phish = new TrainingPhishModel();
            $camps = new TrainingPhishCampaignsModel();
            $tpl = $phish->create_template($firm, array('template_name' => 'T', 'email_body' => 'Hi %%PHISH_LINK%%', 'teachable_html' => 'TW'), 0);
            $campaign = $camps->create_campaign($firm, 'C', '', 0);
            Assert::true(!$camps->campaign_complete($firm, $campaign), 'an empty campaign is not complete');

            $m1 = $camps->add_month($firm, $campaign);
            $m2 = $camps->add_month($firm, $campaign);
            Assert::true(!$camps->campaign_complete($firm, $campaign), 'months with no email are not complete');

            $camps->set_month_template($firm, $campaign, $m1, $tpl);
            Assert::true(!$camps->campaign_complete($firm, $campaign), 'one empty month still blocks it');

            $camps->set_month_template($firm, $campaign, $m2, $tpl);
            Assert::true($camps->campaign_complete($firm, $campaign), 'every month carries an email, so it is complete');

            $phish->delete_template($firm, $tpl);
            Assert::true(!$camps->campaign_complete($firm, $campaign), 'a deleted email makes it incomplete again');

            $found = null;
            foreach ($camps->campaigns($firm) as $row) {
                if ((int) $row['id'] === $campaign) {
                    $found = $row;
                }
            }
            Assert::same(2, (int) $found['empty_months'], 'both months now count as empty');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'a module must have a lesson, a video and a question before it can be published' => function () {
        if (!TrainingTestKit::db_ready('module readiness')) {
            return;
        }

        try {
            list($firm) = TrainingTestKit::firm_with_client();
            $lib = new TrainingLibraryModel();
            $module = $lib->create_module($firm, 'M', '', 0);
            Assert::same(array('a written lesson', 'a video', 'a question'), $lib->module_missing($module, $firm), 'a new module is missing everything');

            $lib->save_module($firm, $module, 'M', 'Watch out for fake invoices.', 0);
            Assert::same(array('a video', 'a question'), $lib->module_missing($module, $firm), 'the lesson is written');

            $lib->set_video($firm, $module, 'key123', 'v.mp4', 'video/mp4', 100, 0);
            Assert::same(array('a question'), $lib->module_missing($module, $firm), 'the video is set');

            $lib->save_question($firm, $module, 1, 'Q?', array('A', 'B'), 0, 'because');
            Assert::same(array(), $lib->module_missing($module, $firm), 'a ready module is missing nothing');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'a program is ready to assign only when every month holds a published module' => function () {
        if (!TrainingTestKit::db_ready('program readiness')) {
            return;
        }

        try {
            list($firm) = TrainingTestKit::firm_with_client();
            $lib = new TrainingLibraryModel();
            $progs = new TrainingProgramsModel();
            $module = $lib->create_module($firm, 'M', 'Lesson.', 0);
            $lib->set_video($firm, $module, 'k', 'v', 'video/mp4', 1, 0);
            $lib->save_question($firm, $module, 1, 'Q?', array('A', 'B'), 0, 'x');

            $program = $progs->create_program($firm, 'P', '', 0);
            Assert::true(!$progs->program_complete($firm, $program), 'an empty program is not ready');

            $month = $progs->add_month($firm, $program);
            Assert::true(!$progs->program_complete($firm, $program), 'a month with no module is not ready');

            $progs->set_month_module($firm, $program, $month, $module);
            Assert::true(!$progs->program_complete($firm, $program), 'a draft module is not ready');

            $lib->set_status($firm, $module, 'Published', 0);
            Assert::true($progs->program_complete($firm, $program), 'every month holds a published module');

            $progs->add_month($firm, $program);
            Assert::true(!$progs->program_complete($firm, $program), 'a new empty month makes it not ready again');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'the email editor keeps only safe html' => function () {
        Assert::same('<p>Hi <strong>there</strong></p>', TrainingPhishModel::sanitize_html('<p>Hi <strong>there</strong></p><script>steal()</script>'), 'scripts removed');
        Assert::same('<a>x</a>', TrainingPhishModel::sanitize_html('<a href="javascript:alert(1)">x</a>'), 'javascript href dropped');
        Assert::same('<a href="%%PHISH_LINK%%">reset</a>', TrainingPhishModel::sanitize_html('<a href="%%PHISH_LINK%%">reset</a>'), 'phishing-link placeholder kept');
        Assert::same('<img src="https://x/y.png">', TrainingPhishModel::sanitize_html('<img src="https://x/y.png" onerror="hack()">'), 'event handlers and image onerror removed');
        Assert::same('', TrainingPhishModel::sanitize_html('<img src="data:text/html,evil">'), 'data url image dropped');
        Assert::true(strpos(TrainingPhishModel::sanitize_html('<div onclick="x()" style="color:red">ok</div>'), 'onclick') === false, 'onclick stripped');
    },

    'rich email html survives sanitizing so convincing lures keep their layout' => function () {

        $rich = '<table width="600" cellpadding="0" bgcolor="#f3f6f8" role="presentation"><tr><td style="padding:24px;">'
            . '<img src="https://cdn.example.com/logo.png" alt="Brand" width="120">'
            . '<p style="font-family:\'Helvetica Neue\',Arial;margin:0;">Hi {{FIRST_NAME}},</p>'
            . '<a href="%%PHISH_LINK%%" style="background:#0a66c2;color:#ffffff;padding:12px 20px;">Read message</a>'
            . '</td></tr></table>';

        $out = TrainingPhishModel::sanitize_html($rich);

        Assert::true(strpos($out, '<table') !== false, 'table layout kept');
        Assert::true(strpos($out, '<img') !== false, 'image kept');
        Assert::true(strpos($out, 'background:#0a66c2') !== false, 'styled button kept');
        Assert::true(strpos($out, 'Helvetica Neue') !== false, 'quoted font-family kept');
        Assert::true(strpos($out, '%%PHISH_LINK%%') !== false, 'phishing link kept');

        $bad = '<p style="background:url(javascript:alert(1))">a</p><div style="width:expression(alert(1))">b</div>';
        $clean = TrainingPhishModel::sanitize_html($bad);

        Assert::true(strpos($clean, 'javascript:') === false, 'javascript url in style dropped');
        Assert::true(strpos($clean, 'expression') === false, 'css expression dropped');
    },

    'reports pool client records and never average their rates' => function () {
        if (!TrainingTestKit::db_ready('reports pooling')) {
            return;
        }

        try {
            list($firm, $clientA) = TrainingTestKit::firm_with_client();
            $db = new Database();
            $clients = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $now = date('Y-m-d H:i:s');
            $month = date('Y-m');
            $past = date('Y-m-d H:i:s', time() - 86400);
            $future = date('Y-m-d H:i:s', time() + 86400);

            $new_client = function ($name) use ($db, $firm) {
                $db->prepare("INSERT INTO companies (company_name, parent_company_id, email_domain, logo_path, stripe_requirements, created_by, updated_by, date_created, date_updated, deleted) VALUES (:n, :p, '', '', '', 0, 0, NOW(), NOW(), 0)")->execute(array('n' => $name, 'p' => $firm));
                return (int) $db->lastInsertId();
            };
            $clientB = $new_client('Example Reports Client B');
            $clientC = $new_client('Example Reports Client C');

            $finish = function ($send_id, $correct, $questions, $result) use ($db, $firm, $now) {
                $db->prepare("UPDATE training_sends SET finished_at = :f, correct_count = :c, question_count = :q, pass_score = 80, assessment_result = :r WHERE id = :id and company_id = :co")
                    ->execute(array('f' => $now, 'c' => $correct, 'q' => $questions, 'r' => $result, 'id' => $send_id, 'co' => $firm));
            };
            $overdue = function ($send_id) use ($db, $firm, $past) {
                $db->prepare("UPDATE training_sends SET due_at = :d WHERE id = :id and company_id = :co")->execute(array('d' => $past, 'id' => $send_id, 'co' => $firm));
            };

            // Client A: 4 people, 3 finished (2 passed, 1 failed), 1 unfinished and overdue.
            $a = array();
            foreach (array('Ann', 'Ben', 'Cal', 'Dee') as $i => $name) {
                $pid = $clients->add_person($firm, $clientA, $name.' A', strtolower($name).'.a@example.com', 'Manual', null, null, 0);
                $a[$i] = $sends->create_send($firm, $clientA, $pid, 0, 1, 0, 'Test', $month, $future);
            }
            $finish($a[0], 2, 2, 'Passed');
            $finish($a[1], 2, 2, 'Passed');
            $finish($a[2], 0, 2, 'Failed');
            $overdue($a[3]);

            // Client B: 2 people, both finished and passed.
            foreach (array('Eve', 'Fox') as $name) {
                $pid = $clients->add_person($firm, $clientB, $name.' B', strtolower($name).'.b@example.com', 'Manual', null, null, 0);
                $finish($sends->create_send($firm, $clientB, $pid, 0, 1, 0, 'Test', $month, $future), 1, 2, 'Passed');
            }

            // Client C: one person, no activity.
            $clients->add_person($firm, $clientC, 'Gil C', 'gil.c@example.com', 'Manual', null, null, 0);

            // One phishing target for Client A: delivered to 2, clicked by 1.
            $pa_people = $db->prepare("SELECT id FROM training_people WHERE company_id = :co and client_id = :cl ORDER BY id LIMIT 2");
            $pa_people->execute(array('co' => $firm, 'cl' => $clientA));
            $ids = $pa_people->fetchAll(PDO::FETCH_COLUMN);
            $t = 0;
            foreach ($ids as $pid) {
                $db->prepare("INSERT INTO training_phish_targets (company_id, test_id, client_id, person_id, person_name, email, phish_token, delivered_at, deliver_error, clicked_at, date_created) VALUES (:co, 0, :cl, :p, 'x', 'x@example.com', :tok, :d, '', :c, :dc)")
                    ->execute(array('co' => $firm, 'cl' => $clientA, 'p' => $pid, 'tok' => bin2hex(random_bytes(32)), 'd' => $now, 'c' => $t === 0 ? $now : null, 'dc' => $now));
                $t++;
            }

            $svc = new TrainingReports();
            $filters = TrainingReports::normalize(array());
            $summary = $svc->summary($firm, $filters, $now);

            Assert::same(7, $summary['firm']['people'], 'seven people across clients');
            Assert::same(6, $summary['firm']['sent'], 'six sends');
            Assert::same(5, $summary['firm']['finished'], 'five finished');
            Assert::same(83, $summary['firm']['completion_rate'], 'completion pooled, not averaged (5/6)');
            Assert::same(80, $summary['firm']['pass_rate'], 'pass rate pooled (4/5)');
            Assert::same(60, $summary['firm']['avg_score'], 'average score from totals (6/10)');
            Assert::same(1, $summary['firm']['overdue_people'], 'one overdue person');
            Assert::same(50, $summary['firm']['phish_click_rate'], 'phishing click rate (1/2)');

            $byId = array();
            foreach ($summary['clients'] as $row) {
                $byId[$row['client_id']] = $row;
            }

            Assert::same(75, $byId[$clientA]['completion_rate'], 'client A completion 3/4');
            Assert::same(100, $byId[$clientB]['completion_rate'], 'client B completion 2/2');
            Assert::same(null, $byId[$clientC]['completion_rate'], 'client C has no activity, not zero');
            Assert::true($byId[$clientC]['has_activity'] === false, 'client C flagged no activity');

            // The pooled firm rate (83) is not the mean of the client rates (75 + 100) / 2 = 87.
            Assert::true($summary['firm']['completion_rate'] !== 87, 'firm rate is not the average of client rates');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'draft phishing emails stay out of campaign selection until published' => function () {
        if (!TrainingTestKit::db_ready('phishing draft gate')) {
            return;
        }

        try {
            list($firm) = TrainingTestKit::firm_with_client();
            $model = new TrainingPhishModel();
            $fields = function ($name) {
                return array(
                    'template_name' => $name,
                    'template_description' => '',
                    'sender_name' => 'IT Desk',
                    'sender_email' => 'it@example.com',
                    'email_subject' => 'Check this',
                    'email_body' => '<p>Hi</p>',
                    'lure_kind' => 'Link Click'
                );
            };

            $draft = $model->create_template($firm, $fields('Draft One'), 0);
            $ready = $model->create_template($firm, $fields('Ready One'), 0);
            $model->set_template_status($firm, $ready, 'Published');

            $all = $model->templates($firm);
            Assert::same(2, count($all), 'both templates listed');

            $published = $model->published_templates($firm);
            Assert::same(1, count($published), 'only the published template can be picked');
            Assert::same($ready, (int) $published[0]['id'], 'and it is the published one');

            // Publishing the draft makes it selectable; unpublishing removes it again.
            $model->set_template_status($firm, $draft, 'Published');
            Assert::same(2, count($model->published_templates($firm)), 'publishing adds it to selection');
            $model->set_template_status($firm, $ready, 'Draft');
            Assert::same(1, count($model->published_templates($firm)), 'unpublishing removes it');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'report months stay on their own calendar month and empty months stay null' => function () {
        if (!TrainingTestKit::db_ready('report months')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $db = new Database();
            $people = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $svc = new TrainingReports();
            $now = '2026-12-23 12:00:00';
            $one = $people->add_person($firm, $client, 'Ann Month', 'ann.month@example.com', 'Manual', null, null, 0);
            $two = $people->add_person($firm, $client, 'Ben Month', 'ben.month@example.com', 'Manual', null, null, 0);
            $done = $sends->create_send($firm, $client, $one, 0, 1, 0, 'Test', '2026-12', '2026-12-31 00:00:00');
            $sends->create_send($firm, $client, $two, 0, 1, 0, 'Test', '2026-12', '2026-12-20 00:00:00');
            $db->prepare("UPDATE training_sends SET finished_at = :f WHERE id = :id")->execute(array('f' => '2026-12-22 09:00:00', 'id' => $done));

            foreach (array('2026-01' => 12, '2026-10' => 3, '2026-12' => 1) as $from => $length) {
                $trend = $svc->trend($firm, TrainingReports::normalize(array('client_id' => $client, 'month_from' => $from, 'month_to' => '2026-12')), $now);
                Assert::same($length, count($trend), 'one entry per month from '.$from);

                foreach ($trend as $month) {
                    $december = $month['month'] === '2026-12';
                    Assert::same($december ? 50 : null, $month['completion_rate'], 'completion in '.$month['month'].' from '.$from);
                    Assert::same($december ? 1 : null, $month['overdue_people'], 'overdue in '.$month['month'].' from '.$from);
                    Assert::same(null, $month['pass_rate'], 'no assessment in '.$month['month']);
                    Assert::same(null, $month['avg_score'], 'no score in '.$month['month']);
                    Assert::same(null, $month['phish_click_rate'], 'no phishing in '.$month['month']);
                }
            }

            $old = $sends->create_send($firm, $client, $one, 0, 2, 0, 'Old', '2025-03', '2025-03-31 00:00:00');
            Assert::true($old > 0, 'older record made');
            $trend = $svc->trend($firm, TrainingReports::normalize(array('client_id' => $client)), $now);
            Assert::same('2025-03', $trend[0]['month'], 'All time starts at the first record');
            Assert::same('2026-12', $trend[count($trend) - 1]['month'], 'All time ends this month');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'the report chart never uses a helper that drops empty months' => function () {
        $view = file_get_contents(ROOT.'/app/views/training/reports.php');
        Assert::true(strpos($view, '$.map') === false, '$.map drops nulls and shifts every later month');
    },

    'report filters reach the totals, months, employees and export alike' => function () {
        if (!TrainingTestKit::db_ready('report filters')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $db = new Database();
            $people = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $svc = new TrainingReports();
            $now = '2026-12-23 12:00:00';
            $ids = array();

            foreach (array('Passer', 'Failer', 'Unscored', 'Unfinished', 'Unsent') as $name) {
                $ids[$name] = $people->add_person($firm, $client, $name, strtolower($name).'@example.com', 'Manual', null, null, 0);
            }

            foreach (array('Passer' => 'Passed', 'Failer' => 'Failed', 'Unscored' => null, 'Unfinished' => false) as $name => $result) {
                $send = $sends->create_send($firm, $client, $ids[$name], 0, 1, 0, 'Test', '2026-12', '2026-12-20 00:00:00');
                if ($result !== false) {
                    $db->prepare("UPDATE training_sends SET finished_at = '2026-12-21 09:00:00', assessment_result = :r, question_count = :q, correct_count = :c WHERE id = :id")
                        ->execute(array('r' => $result, 'q' => $result === null ? null : 2, 'c' => $result === null ? null : ($result === 'Passed' ? 2 : 1), 'id' => $send));
                }
            }

            $target = $db->prepare("INSERT INTO training_phish_targets (company_id, test_id, client_id, person_id, phish_token, delivered_at, clicked_at, date_created) VALUES (:f, 0, :c, :p, :t, '2026-12-10 09:00:00', :k, NOW())");
            foreach (array('Passer' => null, 'Unfinished' => '2026-12-10 10:00:00') as $name => $clicked) {
                $target->execute(array('f' => $firm, 'c' => $client, 'p' => $ids[$name], 't' => bin2hex(random_bytes(32)), 'k' => $clicked));
            }

            $cases = array(
                array(array(), array('Failer', 'Passer', 'Unfinished', 'Unscored', 'Unsent'), 4, 3, 50),
                array(array('completion' => 'Finished'), array('Failer', 'Passer', 'Unscored'), 3, 3, 0),
                array(array('completion' => 'Not Finished'), array('Unfinished'), 1, 0, 100),
                array(array('assessment' => 'Passed'), array('Passer'), 1, 1, 0),
                array(array('assessment' => 'Failed'), array('Failer'), 1, 1, null),
                array(array('completion' => 'Finished', 'assessment' => 'Failed'), array('Failer'), 1, 1, null),
                array(array('completion' => 'Not Finished', 'assessment' => 'Failed'), array(), 0, 0, null),
                array(array('completion' => 'Finished', 'month_from' => '2026-10', 'month_to' => '2026-11'), array(), 0, 0, null),
                array(array('person_id' => $ids['Passer'], 'completion' => 'Finished'), array('Passer'), 1, 1, 0),
                array(array('module_id' => 999999999), array(), 0, 0, null),
                array(array('program_id' => 999999999), array(), 0, 0, null),
                array(array('campaign_id' => 999999999), array(), 0, 0, null)
            );

            foreach ($cases as $case) {
                list($raw, $names, $sent, $finished, $clicks) = $case;
                $label = json_encode($raw);
                $filters = TrainingReports::normalize($raw + array('client_id' => $client));
                $view = $svc->client_view($firm, $filters, $now);
                Assert::same($names, array_column($view['employees'], 'person_name'), 'employees for '.$label);
                Assert::same(count($names), $view['stats']['people'], 'employee count for '.$label);
                Assert::same($sent, $view['stats']['sent'], 'sent for '.$label);
                Assert::same($finished, $view['stats']['finished'], 'finished for '.$label);
                Assert::same($clicks, $view['stats']['phish_click_rate'], 'phishing for '.$label);
                Assert::same($sent, array_sum(array_column($view['employees'], 'assigned')), 'employee rows add up for '.$label);
                Assert::same($sent, array_sum(array_column($view['trend'], 'sent')), 'months add up for '.$label);

                $rows = $svc->csv_rows($firm, $filters, $now);
                $header = array_search('Email', array_map(function ($row) { return isset($row[1]) ? $row[1] : ''; }, $rows), true);
                Assert::same($names, array_column(array_slice($rows, $header + 1), 0), 'exported employees for '.$label);
                Assert::true(in_array(array('Employees', (string) count($names)), $rows, true), 'exported total for '.$label);

                $summary = $svc->summary($firm, $filters, $now);
                Assert::same(count($names), $summary['clients'][0]['people'], 'client row count for '.$label);
            }

            $failed = TrainingReports::normalize(array('client_id' => $client, 'assessment' => 'Failed'));
            Assert::same(1, count($svc->person_send_ids($firm, $ids['Failer'], $failed)), 'drill-down keeps the failed record');
            Assert::same(array(), $svc->person_send_ids($firm, $ids['Unscored'], $failed), 'no result is never a fail');
            Assert::same('No activity', TrainingReports::show_assessment(0, 0, 0, 0), 'nothing sent');
            Assert::same('Not taken', TrainingReports::show_assessment(0, 0, 1, 0), 'sent but not finished');
            Assert::same('Not recorded', TrainingReports::show_result(null, 20, 11), 'finished without a result never reads No activity');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'the all clients report lists every client and only this firm' => function () {
        if (!TrainingTestKit::db_ready('report clients')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            list($other, $foreign) = TrainingTestKit::firm_with_client();
            $svc = new TrainingReports();
            $summary = $svc->summary($firm, TrainingReports::normalize(array()), '2026-12-23 12:00:00');
            Assert::same(array($client), array_column($summary['clients'], 'client_id'), 'a client with no people is listed, a foreign one is not');
            Assert::same(null, $summary['clients'][0]['completion_rate'], 'and has no rate');
            Assert::same(array($client), array_column($svc->options($firm)['clients'], 'id'), 'the menu matches the table');
            (new TrainingClientsModel())->add_person($other, $foreign, 'Foreign Person', 'foreign@example.com', 'Manual', null, null, 0);
            Assert::same(0, $svc->client_view($firm, TrainingReports::normalize(array('client_id' => $foreign)), '2026-12-23 12:00:00')['stats']['people'], 'another firm\'s client yields nothing');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'each person sees every phishing video before a repeat, and a reopened page never moves on' => function () {
        if (!TrainingTestKit::db_ready('phishing video rotation')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $db = new Database();
            $people = new TrainingClientsModel();
            $insert = $db->prepare("INSERT INTO training_phish_targets (company_id, test_id, client_id, person_id, phish_token, delivered_at, teachable_at, date_created) VALUES (:f, :n, :c, :p, :t, NOW(), :at, NOW())");
            $saved = $db->prepare("SELECT fail_video FROM training_phish_targets WHERE id = :id");
            $all = array_column(TrainingPhishModel::FAIL_VIDEOS, 'src');
            $ids = array(
                'Ann' => $people->add_person($firm, $client, 'Ann', 'ann.video@example.com', 'Manual', null, null, 0),
                'Ben' => $people->add_person($firm, $client, 'Ben', 'ben.video@example.com', 'Manual', null, null, 0)
            );
            $n = 0;
            $fail = function ($name, $videos = TrainingPhishModel::FAIL_VIDEOS) use (&$n, $db, $insert, $ids, $firm, $client) {
                $n++;
                $insert->execute(array('f' => $firm, 'n' => 1000 + $n, 'c' => $client, 'p' => $ids[$name], 't' => bin2hex(random_bytes(32)), 'at' => date('Y-m-d H:i:s', strtotime('2026-01-01 09:00:00 +'.$n.' days'))));
                $target = array('id' => (int) $db->lastInsertId(), 'company_id' => $firm, 'person_id' => $ids[$name]);

                return array($target, (new TrainingPhishModel())->fail_video($target, $videos)['src']);
            };

            $ann = array();
            $ben = array();

            foreach (array('Ann', 'Ben', 'Ann', 'Ann', 'Ben', 'Ann') as $name) {
                if ($name === 'Ann') {
                    $ann[] = $fail('Ann');
                } else {
                    $ben[] = $fail('Ben');
                }
            }

            Assert::same(array_merge($all, array($all[0])), array_column($ann, 1), 'every video once, then the first again');
            Assert::same(array($all[0], $all[1]), array_column($ben, 1), 'another person has their own history');

            foreach (array_merge($ann, $ben) as $shown) {
                $saved->execute(array('id' => $shown[0]['id']));
                Assert::same($shown[1], $saved->fetchColumn(), 'the shown video is stored');
                Assert::same($shown[1], (new TrainingPhishModel())->fail_video($shown[0])['src'], 'reopening shows the same video');
            }

            Assert::same($all[1], $fail('Ann')[1], 'reopening old pages did not move the rotation');

            $more = array_merge(TrainingPhishModel::FAIL_VIDEOS, array(array('src' => '/videos/phishing/04-Added.mp4', 'title' => 'Added')));
            Assert::same('/videos/phishing/04-Added.mp4', $fail('Ann', $more)[1], 'a video added mid-rotation is the next one Ann has not seen');
            Assert::same($all[2], $fail('Ben', $more)[1], 'Ben still sees the ones he missed first');
            Assert::same('/videos/phishing/04-Added.mp4', $fail('Ben', $more)[1], 'then the added one');
            Assert::same($ann[0][1], (new TrainingPhishModel())->fail_video($ann[0][0], $more)['src'], 'adding a video does not change an old page');
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'the phishing rotation works for any number of videos' => function () {
        for ($count = 1; $count <= 7; $count++) {
            $videos = array();
            $shown = array();

            for ($i = 1; $i <= $count; $i++) {
                $videos[] = array('src' => 'v'.$i, 'title' => 'V'.$i);
            }

            for ($i = 0; $i < $count * 3; $i++) {
                $shown[] = TrainingPhishModel::next_video($videos, $shown)['src'];
            }

            foreach (array_chunk($shown, $count) as $round) {
                Assert::same($count, count(array_unique($round)), 'each round of '.$count.' has no repeat');
            }
        }

        foreach (TrainingPhishModel::FAIL_VIDEOS as $video) {
            Assert::true(is_file(ROOT.'/public'.$video['src']), $video['src'].' exists');
        }
    },

    'exports hold the same records and figures as the underlying rows' => function () {
        if (!TrainingTestKit::db_ready('report exports')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $db = new Database();
            $people = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $svc = new TrainingReports();
            $now = '2026-12-23 12:00:00';
            $rows = array(
                array('Ann', '2026-10', 'Failed', 0),
                array('Ann', '2026-12', 'Passed', 2),
                array('Ben', '2026-12', 'Failed', 1),
                array('Cal', '2026-12', null, null),
                array('Cal', '2026-11', null, null)
            );
            $ids = array();

            foreach ($rows as $row) {
                list($name, $month, $result, $correct) = $row;
                $ids[$name] = $ids[$name] ?? $people->add_person($firm, $client, $name, strtolower($name).'.csv@example.com', 'Manual', null, null, 0);
                $send = $sends->create_send($firm, $client, $ids[$name], 0, (int) substr($month, 5), 0, 'Test', $month, $month.'-20 00:00:00');

                if ($result !== null) {
                    $db->prepare("UPDATE training_sends SET finished_at = :at, assessment_result = :r, question_count = 2, correct_count = :c WHERE id = :id")
                        ->execute(array('at' => $month.'-10 09:00:00', 'r' => $result, 'c' => $correct, 'id' => $send));
                }
            }

            $cases = array(
                array(array('month_from' => '2026-08', 'month_to' => '2026-12'), array(0, 1, 2, 3, 4)),
                array(array('month_from' => '2026-10', 'month_to' => '2026-10'), array(0)),
                array(array('month_from' => '2026-08', 'month_to' => '2026-12', 'completion' => 'Finished'), array(0, 1, 2)),
                array(array('month_from' => '2026-08', 'month_to' => '2026-12', 'completion' => 'Not Finished'), array(3, 4)),
                array(array('month_from' => '2026-08', 'month_to' => '2026-12', 'assessment' => 'Passed'), array(1)),
                array(array('month_from' => '2026-08', 'month_to' => '2026-12', 'assessment' => 'Failed'), array(0, 2)),
                array(array('month_from' => '2026-11', 'month_to' => '2026-12', 'completion' => 'Finished', 'assessment' => 'Failed', 'person_id' => $ids['Ben']), array(2))
            );

            foreach ($cases as $case) {
                $label = json_encode($case[0]);
                $kept = array_intersect_key($rows, array_flip($case[1]));
                $scored = array_filter($kept, function ($r) {
                    return $r[2] !== null;
                });
                $passed = count(array_keys(array_column($scored, 2), 'Passed', true));
                $narrowed = array_diff_key($case[0], array('month_from' => 1, 'month_to' => 1)) !== array();
                $names = array_values(array_unique(array_column($narrowed ? $kept : $rows, 0)));
                sort($names);
                $csv = $svc->csv_rows($firm, TrainingReports::normalize($case[0] + array('client_id' => $client)), $now);
                $cells = array_column(array_filter($csv, function ($r) {
                    return count($r) === 2;
                }), 1, 0);
                Assert::same((string) count($names), (string) $cells['Employees'], 'employees '.$label);
                Assert::same(round(count($scored) / count($kept) * 100).'% ('.count($scored).' of '.count($kept).')', $cells['Training completed'], 'completion '.$label);

                if ($scored !== array()) {
                    Assert::same(round($passed / count($scored) * 100).'% ('.$passed.' of '.count($scored).')', $cells['Assessment pass rate'], 'pass rate '.$label);
                    Assert::same(round(array_sum(array_column($scored, 3)) / (2 * count($scored)) * 100).'%', $cells['Average score'], 'score '.$label);
                }

                $start = array_search('Month', array_map('current', $csv), true);
                $end = array_search('Email', array_map(function ($r) {
                    return $r[1] ?? '';
                }, $csv), true);
                $months = array_slice($csv, $start + 1, $end - $start - 2);
                $wanted = TrainingReports::months($case[0]['month_from'], $case[0]['month_to']);
                Assert::same(array_map(function ($m) {
                    return date('M Y', strtotime($m.'-01'));
                }, $wanted), array_column($months, 0), 'every month in order '.$label);

                foreach ($wanted as $i => $month) {
                    $in = array_filter($kept, function ($r) use ($month) {
                        return $r[1] === $month;
                    });
                    $done = array_filter($in, function ($r) {
                        return $r[2] !== null;
                    });
                    Assert::same($in === array() ? 'No activity' : round(count($done) / count($in) * 100).'%', $months[$i][1], $month.' completion '.$label);
                }

                Assert::same($names, array_column(array_slice($csv, $end + 1), 0), 'employee rows '.$label);
                Assert::same(count($kept), array_sum(array_column(array_slice($csv, $end + 1), 2)), 'assigned adds up '.$label);
                Assert::same(count($scored), array_sum(array_column(array_slice($csv, $end + 1), 3)), 'completed adds up '.$label);
            }
        } finally {
            TrainingTestKit::cleanup();
        }
    },

    'the client PDF charts and lists every month and keeps a real 0% apart from no activity' => function () {
        $none = array('sent' => 0, 'finished' => 0, 'completion_rate' => null, 'pass_rate' => null, 'avg_score' => null, 'overdue_people' => null, 'phish_click_rate' => null, 'phish_delivered' => 0);
        $zero = array('sent' => 4, 'finished' => 2, 'completion_rate' => 0, 'pass_rate' => 0, 'avg_score' => 0, 'overdue_people' => 0, 'phish_click_rate' => 0, 'phish_delivered' => 4);
        $trend = array();

        foreach (TrainingReports::months('2026-01', '2026-12') as $month) {
            $trend[] = array('month' => $month, 'label' => date('M Y', strtotime($month.'-01'))) + ($month === '2026-12' ? $zero : $none);
        }

        $stats = array('people' => 1, 'sent' => 4, 'finished' => 2, 'completion_rate' => 50, 'assessed' => 2, 'passed' => 0, 'pass_rate' => 0, 'avg_score' => 0, 'overdue_people' => 0, 'phish_delivered' => 4, 'phish_clicked' => 0, 'phish_click_rate' => 0);
        $person = array('person_name' => 'Ann', 'assigned' => 4, 'finished' => 2, 'assessed' => 2, 'passed' => 0, 'avg_score' => 0, 'overdue' => 0, 'last_finished' => '', 'phish_clicked' => 0, 'phish_delivered' => 4);
        $html = TrainingReportPdf::client_html(array('stats' => $stats, 'trend' => $trend, 'employees' => array($person)), array(array('Client', 'Test'), array('Period', 'Jan 2026 to Dec 2026')), array(), '2026-12-24 09:00:00');
        $at = 0;

        foreach ($trend as $i => $t) {
            $row = strpos($html, '<tr><td>'.$t['label'].'</td>', $at);
            Assert::true($row !== false, $t['label'].' is listed in order');
            Assert::same($i < 11, strpos(substr($html, $row, 90), 'No activity') !== false, $t['label'].' activity');
            $at = $row;
        }

        foreach (array('Training Completed', 'Assessment Pass Rate', 'Average Score', 'Phishing Click Rate', 'Overdue') as $title) {
            Assert::true(strpos($html, '<td>'.$title.'</td>') !== false, $title.' chart');
        }

        Assert::same(5, substr_count($html, 'class="bar"'), 'one bar per chart: only the month with records, even at 0%');
        Assert::same(4, substr_count($html, '<div class="val">0%</div>'), 'a real 0% is labelled');
    },

    'the Regression Test Client reports its December results in December' => function () {
        if (!TrainingTestKit::db_ready('regression client')) {
            return;
        }

        $q = (new Database())->prepare("SELECT c.id, c.parent_company_id FROM companies c WHERE c.company_name = 'Regression Test Client' and c.deleted = 0 and EXISTS (SELECT 1 FROM training_sends s WHERE s.client_id = c.id and s.calendar_month = '2026-12')");
        $q->execute();
        $row = $q->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return;
        }

        foreach (array('2026-01', '2026-07', '2026-10', '2026-12') as $from) {
            $view = (new TrainingReports())->client_view((int) $row['parent_company_id'], TrainingReports::normalize(array('client_id' => $row['id'], 'month_from' => $from, 'month_to' => '2026-12')), '2026-12-23 20:00:00');
            $s = $view['stats'];
            Assert::same(array(20, 11, 9, 55, 3, 5, 82, 91), array($s['people'], $s['finished'], $s['sent'] - $s['finished'], $s['completion_rate'], $s['overdue_people'], $s['phish_click_rate'], $s['pass_rate'], $s['avg_score']), 'December figures from '.$from);

            Assert::same(array(9, 11), array($s['passed'], $s['assessed']), '9 passed and 2 failed from '.$from);
            $failed = array_values(array_filter($view['employees'], function ($e) {
                return $e['assessed'] - $e['passed'] > 0;
            }));
            Assert::same(array('Dana Ortiz', 'Indy Walsh'), array_column($failed, 'person_name'), 'who failed');
            Assert::same(array(1, 1), array_column($failed, 'finished'), 'failing the assessment still completes the training');
            Assert::same(array(0, 0), array_column($failed, 'overdue'), 'and is not overdue');

            foreach ($view['trend'] as $month) {
                Assert::same($month['month'] === '2026-12' ? array(55, 3, 5) : array(null, null, null), array($month['completion_rate'], $month['overdue_people'], $month['phish_click_rate']), $month['month'].' from '.$from);
            }
        }
    },

    'reports reconcile employee history with the roster when a send has no live assignment' => function () {
        if (!TrainingTestKit::db_ready('reports reconcile')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $clients = new TrainingClientsModel();
            $sends = new TrainingSendsModel();
            $now = date('Y-m-d H:i:s');
            $month = date('Y-m');
            $pid = $clients->add_person($firm, $client, 'Orphan Send', 'orphan@example.com', 'Manual', null, null, 0);

            // A finished send whose client_program_id points at no assignment (0), as regression data can leave behind.
            $send_id = $sends->create_send($firm, $client, $pid, 0, 1, 0, 'Orphan Module', $month, date('Y-m-d H:i:s', time() + 86400));
            (new Database())->prepare("UPDATE training_sends SET finished_at = :f WHERE id = :id and company_id = :co")->execute(array('f' => $now, 'id' => $send_id, 'co' => $firm));

            // The roster counts it as Done.
            $roster = $sends->this_month($firm, $client, $month);
            Assert::same('Done', $roster[$pid], 'roster shows Done');

            // The person history shows it too, instead of claiming nothing was sent.
            $history = $sends->person_sends($firm, $pid);
            Assert::same(1, count($history), 'orphaned send still appears in history');
            Assert::same('Orphan Module', $history[0]['module_title'], 'history keeps the module title');

            // The report reconciles with both.
            $svc = new TrainingReports();
            $filters = TrainingReports::normalize(array('client_id' => $client));
            $view = $svc->client_view($firm, $filters, $now);
            Assert::same(1, count($view['employees']), 'one employee in the report');
            Assert::same(1, $view['employees'][0]['assigned'], 'the send is counted as assigned');
            Assert::same(1, $view['employees'][0]['finished'], 'and counted as finished');
            Assert::same(100, $view['stats']['completion_rate'], 'client completion reconciles to 100%');
        } finally {
            TrainingTestKit::cleanup();
        }
    }
);
