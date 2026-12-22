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

    'module publish needs a video and a question' => function () {
        if (!TrainingTestKit::db_ready('module publish')) {
            return;
        }

        try {
            list($firm) = TrainingTestKit::firm_with_client();
            $library = new TrainingLibraryModel();
            $module_id = $library->create_module($firm, 'Test Module', 0);
            Assert::true(!$library->can_publish($module_id, $firm), 'new module cannot publish');
            $library->save_question($firm, $module_id, 1, 'Q?', array(
                'A',
                'B'
            ), 0, 'Because.');
            Assert::true(!$library->can_publish($module_id, $firm), 'no video');
            $library->set_video($firm, $module_id, 'training/x.mp4', 'x.mp4', 'video/mp4', 10, 0);
            Assert::true($library->can_publish($module_id, $firm), 'video and question');
            $library->set_status($firm, $module_id, 'Published', 0);
            $library->set_video($firm, $module_id, '', '', '', 0, 0);
            $library->enforce_publish_rule($firm, $module_id, 0);
            Assert::same('Draft', $library->get_module($module_id, $firm)['module_status'], 'back to Draft without a video');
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
            $program_id = $programs->create_program($firm, 'Test Program', 0);
            $first = $programs->add_month($firm, $program_id);
            $second = $programs->add_month($firm, $program_id);
            $third = $programs->add_month($firm, $program_id);
            $module_id = (new TrainingLibraryModel())->create_module($firm, 'Month Module', 0);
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

    'program delete, and removing a program from a client' => function () {
        if (!TrainingTestKit::db_ready('program delete')) {
            return;
        }

        try {
            list($firm, $client) = TrainingTestKit::firm_with_client();
            $programs = new TrainingProgramsModel();
            $loose = $programs->create_program($firm, 'Loose Program', 0);
            $programs->add_month($firm, $loose);
            Assert::same(0, $programs->assignment_count($loose, $firm), 'not assigned');
            $programs->delete_program($firm, $loose);
            Assert::same(null, $programs->get_program($loose, $firm), 'program gone');
            Assert::same(0, $programs->month_count($loose, $firm), 'months gone');
            $assigned = $programs->create_program($firm, 'Assigned Program', 0);
            $clients = new TrainingClientsModel();
            $assignment = $clients->assign($firm, $client, $assigned, date('Y-m'), 0);
            Assert::same(1, $programs->assignment_count($assigned, $firm), 'assigned once');
            $clients->remove_assignment($firm, $assignment);
            Assert::same(0, $programs->assignment_count($assigned, $firm), 'removed from the client');
            $programs->delete_program($firm, $assigned);
            Assert::same(null, $programs->get_program($assigned, $firm), 'deletable once removed');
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
            $program_id = $programs->create_program($firm, 'Run Program', 0);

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
            $program_id = $programs->create_program($firm, 'Link Program', 0);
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
            $connection_id = $directory->create_connection($firm, $client, 'Google', 'example.com', 'admin@example.com', 0);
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
    }
);
