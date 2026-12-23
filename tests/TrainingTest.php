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

    'the training stats show how each client stands with the latest month sent' => function () {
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
            Assert::same(null, TrainingOverview::build($firm, $before), 'no stats until training is sent');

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
            $view = TrainingOverview::build($firm, $before);
            Assert::same("1 of 3 people finished February\u{2019}s training", $view['headline'], 'only the latest month counts');
            Assert::same(array('Finished' => 1, 'Not Started' => 2), $view['clients'][0]['segments'], 'before the due date');
            Assert::same(array('Finished' => 1, 'Missed' => 2), TrainingOverview::build($firm, $after)['clients'][0]['segments'], 'after the due date');

            $clients->remove_person($firm, $people[1]);
            Assert::same(1, TrainingOverview::build($firm, $after)['clients'][0]['missed'], 'a removed person no longer counts');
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
    }
);
