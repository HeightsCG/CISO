<?php
/**
 * Learner pages for TrainingController: learner management for staff
 * (learnersAction, learnerAction) and the learner's own pages (myAction,
 * takeAction). myAction and takeAction are learner pages, open to any
 * signed-in account, so they check the learner record themselves; the staff
 * preview inside takeAction checks TrainingAccess::is_staff() itself.
 */
trait TrainingPagesLearners
{
    private $learners_page_model = null;

    private function learners_pages_model(): TrainingLearnersModel
    {
        if ($this->learners_page_model === null) {
            $this->learners_page_model = new TrainingLearnersModel();
        }

        return $this->learners_page_model;
    }

    public function learnersAction()
    {
        if (!$this->page_allows('learners.manage')) {
            return;
        }

        $clients = $this->learners_pages_model()->client_choices(TrainingAccess::firm_id());
        $wanted = (int) Main::get_param('client');
        $selected = 0;

        foreach ($clients as $client) {
            if ($client['id'] === $wanted) {
                $selected = $wanted;
            }
        }

        $this->view->clients = $clients;
        $this->view->client_id = $selected;
        $this->view->render();
    }

    public function learnerAction()
    {
        if (!$this->page_allows('learners.manage')) {
            return;
        }

        $firm = TrainingAccess::firm_id();
        $model = $this->learners_pages_model();
        $learner = $model->get_learner((int) Main::get_param('id'), $firm);

        if ($learner === null) {
            Errors::page_not_found();
            return;
        }

        $client_id = (int) $learner['client_id'];
        $client = $this->training_model->get_client($client_id, $firm);
        $this->view->learner = $learner;
        $this->view->client_name = $client_id === 0 ? 'Own Team' : (string) ($client['company_name'] ?? '');
        $now = TrainingModel::now();
        $enrollments = $model->learner_enrollments($firm, (int) $learner['id']);
        $assignments = $model->learner_assignments($firm, (int) $learner['id']);

        foreach ($enrollments as $index => $row) {
            $enrollments[$index]['status_tone'] = $row['enrollment_status'] === 'Active'
                ? 'status--ok'
                : ($row['enrollment_status'] === 'Completed' ? 'status--info' : 'status--moderate');
        }

        foreach ($assignments as $index => $row) {
            $label = (string) $row['assignment_status'];
            $tone = 'status--moderate';
            if ($label === 'Completed') {
                $tone = 'status--ok';
            } elseif ($label === 'Cancelled') {
                $tone = 'status--info';
            } elseif ($row['due_at'] < $now) {
                $label = 'Overdue';
                $tone = 'status--critical';
            }
            $assignments[$index]['status_label'] = $label;
            $assignments[$index]['status_tone'] = $tone;
            $assignments[$index]['score_label'] = $this->learner_score_label($row['best_score']);
        }

        $this->view->learner_tone = $learner['learner_status'] === 'Active'
            ? 'status--ok'
            : ($learner['learner_status'] === 'Paused' ? 'status--moderate' : 'status--critical');
        $this->view->enrollments = $enrollments;
        $this->view->assignments = $assignments;
        $this->view->programs = $model->programs_for_client($firm, $client_id);
        $this->view->managers = $model->manager_choices($firm, $client_id, (int) $learner['id']);
        $this->view->history = $this->training_model->load_history($firm, 'learner', (int) $learner['id']);
        $this->view->invite_needs_reason = (int) $learner['account_reset_pw'] !== 1;
        $this->view->can_invite = (int) $learner['user_id'] > 0
            && (int) $learner['account_role_id'] === TrainingAccess::LEARNER_ROLE_ID
            && $learner['learner_status'] !== 'Removed'
            && ((int) $learner['account_reset_pw'] === 1 || TrainingAccess::is_firm_admin());
        $this->view->crumb_title = trim($learner['first_name'].' '.$learner['last_name']);
        $this->view->render();
    }

    public function myAction()
    {
        $firm = TrainingAccess::firm_id();
        $user_id = TrainingAccess::user_id();
        $records = $this->training_model->learners_for_user($user_id, $firm);
        $active = $this->learners_pages_model()->active_records_for_user($firm, $user_id);
        $current = array();
        $overdue = array();
        $past = array();

        foreach ($this->learners_pages_model()->my_assignments($firm, $user_id) as $row) {
            if ($row['assignment_status'] === 'Completed') {
                $past[] = $row;
            } elseif ($row['is_overdue']) {
                $overdue[] = $row;
            } else {
                $current[] = $row;
            }
        }

        usort($past, function ($a, $b) {
            return strcmp((string) $b['completed_at'], (string) $a['completed_at']);
        });

        foreach ($past as $index => $row) {
            $past[$index]['score_label'] = $this->learner_score_label($row['best_score']);
            $past[$index]['completed_label'] = empty($row['completed_at']) ? '' : date('M j, Y', strtotime($row['completed_at']));
        }

        $is_manager = false;

        foreach ($active as $record) {
            if ((int) $record['is_manager'] === 1) {
                $is_manager = true;
            }
        }

        $this->view->has_record = count($records) > 0;
        $this->view->has_active = count($active) > 0;
        $this->view->is_manager = $is_manager;
        $this->view->current = $current;
        $this->view->overdue = $overdue;
        $this->view->past = $past;
        $this->view->render();
    }

    public function takeAction()
    {
        $firm = TrainingAccess::firm_id();

        if (Main::get_param('preview') !== 0) {
            if (!TrainingAccess::is_staff()) {
                Errors::access_denied();
                return;
            }
            $module_id = (int) Main::get_param('module');
            $program_id = (int) Main::get_param('program');
            $loaded = $this->learners_pages_model()->preview_module($firm, $module_id, $program_id);
            if ($loaded === null) {
                Errors::page_not_found();
                return;
            }
            $module = $loaded[0];
            $this->view->player = $this->player_data($module, 'preview', null, $program_id, array(
                'module_id' => $module_id
            ));
            $this->view->crumb_title = (string) ($module['title'] ?? 'Preview');
            $this->view->render();
            return;
        }

        $assignment = $this->learners_pages_model()->owned_assignment($firm, TrainingAccess::user_id(), (int) Main::get_param('id'));
        $version = $assignment === null ? null : $this->training_model->get_version((int) $assignment['module_version_id'], $firm);
        $module = $version === null ? null : TrainingPlayer::decode((string) $version['content']);

        if ($module === null) {
            Errors::page_not_found();
            return;
        }

        $program_id = (int) $assignment['program_id'];
        $module = TrainingPlayer::fill($module, $this->training_model->merge_values($firm, (int) $assignment['learner_client_id'], $program_id));
        $mode = $assignment['assignment_status'] === 'Completed' ? 'readonly' : 'live';
        $this->view->player = $this->player_data($module, $mode, $assignment, $program_id, array());
        $this->view->crumb_title = (string) ($module['title'] ?? $version['title']);
        $this->view->render();
    }

    /** A best score as shown in a table, such as 92.5%, or '' when there is none. */
    private function learner_score_label($score): string
    {
        if ($score === null) {
            return '';
        }

        $text = (string) $score;

        if (strpos($text, '.') !== false) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return $text.'%';
    }

    /** Everything the player script needs, with no answers in it. */
    private function player_data(array $module, string $mode, $assignment, int $program_id, array $extra): array
    {
        $firm = TrainingAccess::firm_id();
        $model = $this->learners_pages_model();
        $settings = $this->training_model->settings_values($firm, $program_id);
        $retake_limit = max(0, (int) ($settings['retake_limit'] ?? 0));
        $items = TrainingPlayer::client_items($module);
        $states = array();
        $quizzes = array();
        $outcomes = array();
        $signoffs = array();
        $start = 0;

        if ($assignment !== null) {
            $assignment_id = (int) $assignment['id'];
            $progress = $model->progress($firm, $assignment_id);
            foreach ($progress as $index => $row) {
                $states[$index] = $row['item_state'];
            }
            foreach ($model->exercise_outcomes($firm, $assignment_id) as $index => $row) {
                $outcomes[$index] = array(
                    'outcome' => $row['outcome'],
                    'file_name' => $row['file_name']
                );
            }
            foreach ($model->signoffs($firm, $assignment_id) as $index => $row) {
                $signoffs[$index] = array(
                    'name' => $row['signed_name'],
                    'date' => date('M j, Y', strtotime($row['date_created']))
                );
            }
            foreach ($module['items'] as $index => $item) {
                if (($item['type'] ?? '') !== 'quiz') {
                    continue;
                }
                $attempts = $model->quiz_attempts($firm, $assignment_id, $index);
                $standing = $model->quiz_standing($firm, $assignment_id, $index);
                $best = null;
                $passed = $standing['passed'];
                foreach ($attempts as $attempt) {
                    if ($best === null || (float) $attempt['score'] > $best) {
                        $best = (float) $attempt['score'];
                    }
                }
                $review = array();
                foreach ($progress[$index]['data']['review'] ?? array() as $lesson_index) {
                    if (isset($module['items'][$lesson_index])) {
                        $review[] = array(
                            'index' => (int) $lesson_index,
                            'title' => (string) ($module['items'][$lesson_index]['title'] ?? '')
                        );
                    }
                }
                $left = 1 + $retake_limit + $standing['grants'] - count($attempts);
                $quizzes[$index] = array(
                    'attempts' => count($attempts),
                    'attempts_left' => max(0, $left),
                    'best_score' => $best,
                    'passed' => $passed,
                    'review' => $review,
                    'exhausted' => !$passed && $left <= 0,
                    'contact_message' => (!$passed && $left <= 0)
                        ? $model->quiz_contact_message($firm, (int) $assignment['learner_client_id'], $program_id)
                        : ''
                );
            }
            if ($mode === 'live') {
                foreach ($items as $index => $item) {
                    if (($states[$index] ?? '') !== 'Done') {
                        $start = $index;
                        break;
                    }
                }
            }
        }

        return array_merge(array(
            'mode' => $mode,
            'assignment_id' => $assignment === null ? 0 : (int) $assignment['id'],
            'program_id' => $program_id,
            'module_id' => 0,
            'title' => (string) ($module['title'] ?? ''),
            'goal' => (string) ($module['goal'] ?? ''),
            'minutes' => (int) ($module['estimated_minutes'] ?? 0),
            'due' => $assignment === null ? '' : date('M j, Y', strtotime($assignment['due_at'])),
            'completed_on' => ($assignment !== null && !empty($assignment['completed_at'])) ? date('M j, Y', strtotime($assignment['completed_at'])) : '',
            'best_score' => ($assignment !== null && $assignment['best_score'] !== null) ? (float) $assignment['best_score'] : null,
            'passing_score' => (int) ($settings['passing_score'] ?? 0),
            'items' => $items,
            'states' => (object) $states,
            'quizzes' => (object) $quizzes,
            'outcomes' => (object) $outcomes,
            'signoffs' => (object) $signoffs,
            'start' => $start
        ), $extra);
    }
}
