<?php
/**
 * Content library pages for TrainingController (libraryAction, moduleAction,
 * module_previewAction) and the JSON downloads (library_exportAction,
 * library_sampleAction). Downloads are GETs with path parameters, so they
 * only read.
 */
trait TrainingPagesLibrary
{
    private $library_pages_model = null;

    private function library_pages_model(): TrainingLibraryModel
    {
        if ($this->library_pages_model === null) {
            $this->library_pages_model = new TrainingLibraryModel();
        }

        return $this->library_pages_model;
    }

    public function libraryAction()
    {
        if (!$this->page_allows('library.view')) {
            return;
        }

        $this->view->title = 'Content Library';
        $this->view->program_types = $this->training_model->program_types(TrainingAccess::firm_id());
        $this->view->can_edit = TrainingAccess::can('library.edit');
        $this->view->can_load_starter = TrainingAccess::can('library.publish');
        $this->view->levels = TrainingImport::LEVELS;
        $this->view->roles = $this->library_role_choices();
        $this->view->render();
    }

    /** Module roles as array(value => label), in the order TrainingImport::MODULE_ROLES lists them. */
    private function library_role_choices(): array
    {
        $roles = array();

        foreach (TrainingImport::MODULE_ROLES as $role) {
            $roles[$role] = ucfirst($role);
        }

        return $roles;
    }

    public function moduleAction()
    {
        if (!$this->page_allows('library.view')) {
            return;
        }

        $module = $this->library_pages_model()->get_module(TrainingAccess::firm_id(), (int) Main::get_param('id'));

        if ($module === null) {
            Errors::page_not_found();
            return;
        }

        $this->view->title = $module['title'];
        $this->view->crumb_title = $module['title'];
        $this->view->module_id = (int) $module['id'];
        $this->view->can_edit = TrainingAccess::can('library.edit');
        $this->view->can_publish = TrainingAccess::can('library.publish');
        $this->view->levels = TrainingImport::LEVELS;
        $this->view->roles = $this->library_role_choices();
        $this->view->render();
    }

    /** The module as a reader sees it: the draft, or one published version with /version/<id>. */
    public function module_previewAction()
    {
        if (!$this->page_allows('library.view')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $module = $this->library_pages_model()->get_module($company_id, (int) Main::get_param('id'));

        if ($module === null) {
            Errors::page_not_found();
            return;
        }

        $content = $module['content'];
        $version_label = 'Draft';
        $version_id = (int) Main::get_param('version');

        if ($version_id > 0) {
            $version = $this->training_model->get_version($version_id, $company_id);
            if ($version === null || (int) $version['module_id'] !== (int) $module['id']) {
                Errors::page_not_found();
                return;
            }
            $decoded = json_decode((string) $version['content'], true);
            $content = is_array($decoded) ? $decoded : array();
            $version_label = 'Version '.(int) $version['version_number'];
        }

        $values = $this->training_model->merge_values($company_id, 0);
        $missing = array();
        $fill = function ($text) use ($values, &$missing) {
            $out = TrainingModel::fill_merge_fields((string) $text, $values);
            foreach ($out[1] as $field) {
                $missing[$field] = true;
            }
            return $out[0];
        };
        $filled = $this->fill_deep($content, $fill);
        $items = is_array($filled['items'] ?? null) ? $filled['items'] : array();
        $lesson_number = 0;

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                unset($items[$index]);
                continue;
            }
            if (($item['type'] ?? '') === 'lesson') {
                $lesson_number++;
                $items[$index]['lesson_number'] = $lesson_number;
                $items[$index]['blocks'] = $this->lesson_blocks((string) ($item['body'] ?? ''));
            }
        }

        $filled['items'] = array_values($items);

        $this->view->title = 'Preview: '.$module['title'];
        $this->view->crumb_title = $module['title'];
        $this->view->module = $module;
        $this->view->content = $filled;
        $this->view->version_label = $version_label;
        $this->view->missing_fields = array_keys($missing);
        $this->view->missing_labels = array_map(function ($field) {
            return ucwords(strtolower(str_replace('_', ' ', $field)));
        }, array_keys($missing));
        $this->view->render();
    }

    /** Lesson text as paragraphs and bullet lists: array(array('kind' => 'p'|'ul', 'text' => string, 'items' => array)). */
    private function lesson_blocks(string $body): array
    {
        $blocks = array();

        foreach (preg_split('/\n\s*\n/', str_replace("\r\n", "\n", trim($body))) as $chunk) {
            $paragraph = array();
            foreach (explode("\n", $chunk) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (strpos($line, '- ') === 0) {
                    if (count($paragraph) > 0) {
                        $blocks[] = array(
                            'kind' => 'p',
                            'text' => implode(' ', $paragraph),
                            'items' => array()
                        );
                        $paragraph = array();
                    }
                    $last = count($blocks) - 1;
                    if ($last >= 0 && $blocks[$last]['kind'] === 'ul') {
                        $blocks[$last]['items'][] = substr($line, 2);
                    } else {
                        $blocks[] = array(
                            'kind' => 'ul',
                            'text' => '',
                            'items' => array(substr($line, 2))
                        );
                    }
                    continue;
                }
                $paragraph[] = $line;
            }
            if (count($paragraph) > 0) {
                $blocks[] = array(
                    'kind' => 'p',
                    'text' => implode(' ', $paragraph),
                    'items' => array()
                );
            }
        }

        return $blocks;
    }

    private function fill_deep($value, callable $fill)
    {
        if (is_string($value)) {
            return $fill($value);
        }

        if (is_array($value)) {
            foreach ($value as $key => $inner) {
                $value[$key] = $this->fill_deep($inner, $fill);
            }
        }

        return $value;
    }

    /**
     * Downloads a FORMAT.md JSON file: /id/<module>, /ids/<id-id-id> for a
     * selection, or /program/<program or template id>.
     */
    public function library_exportAction()
    {
        if (!$this->page_allows('library.view')) {
            return;
        }

        $company_id = TrainingAccess::firm_id();
        $model = $this->library_pages_model();
        $program_id = (int) Main::get_param('program');
        $doc = null;
        $name = 'training-modules';

        if ($program_id > 0) {
            if (!TrainingAccess::can('program.view')) {
                Errors::access_denied();
                return;
            }
            $doc = $model->export_program($company_id, $program_id);
            if ($doc !== null) {
                $name = 'training-program-'.$doc['program']['key'];
            }
        } else {
            $ids = array();
            $single = (int) Main::get_param('id');
            if ($single > 0) {
                $ids[] = $single;
            }
            foreach (explode('-', (string) Main::get_param('ids')) as $part) {
                if (ctype_digit($part) && (int) $part > 0 && count($ids) < 1000) {
                    $ids[] = (int) $part;
                }
            }
            $ids = array_values(array_unique($ids));
            if (count($ids) > 0) {
                $doc = $model->export_modules($company_id, $ids);
                if (count($doc['modules']) === 0) {
                    $doc = null;
                } elseif (count($doc['modules']) === 1) {
                    $name = 'training-module-'.$doc['modules'][0]['key'];
                }
            }
        }

        if ($doc === null) {
            Errors::page_not_found();
            return;
        }

        $this->send_json_download($name, TrainingImport::encode($doc));
    }

    public function library_sampleAction()
    {
        if (!$this->page_allows('library.view')) {
            return;
        }

        $this->send_json_download('training-sample-blank', (string) file_get_contents(Main::app_path().'/libs/data/training-sample-blank.json'));
    }

    private function send_json_download(string $name, string $json): void
    {
        $name = preg_replace('/[^a-z0-9-]/', '', strtolower($name));

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.($name === '' ? 'training' : $name).'.json"');
        header('Content-Length: '.strlen($json));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');

        echo $json;
    }
}
