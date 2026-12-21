<?php
class Controller {

    public $protected;
    public $view;
    public $env;
    public $controller;
    public $method;
    public $post;
    public $json;
    public $public_actions = array();

    public function __construct() {
        $this->env = $this->get_environment();
        $this->controller = preg_replace('/controller/', '', strtolower(Main::controller_name()));
        $this->method = preg_replace('/action/', '', strtolower(Main::method_name()));
        $this->view = new View($this->protected);
        $this->post = self::clean_post_data();
        $this->enforce_protection();
    }

    /**
     * A signed-out visitor to a protected controller is stopped here, before the
     * action runs: an action would look its record up for an absent company, find
     * nothing and answer "page not found". JSON controllers answer 401; view
     * controllers render the layout, which shows the sign-in form, and after sign-in
     * the form reloads the same address.
     */
    private function enforce_protection(): void
    {
        if (empty($this->protected)) {
            return;
        }

        if (in_array(Main::method_name(), $this->public_actions, true)) {
            return;
        }

        if (!empty(Session::get('user_id'))) {
            return;
        }

        if (empty($this->json)) {
            $this->view->render();
            exit;
        }

        http_response_code(401);
        echo json_encode(array(
            'success' => false,
            'message' => 'Your session has expired. Sign in again.'
        ));
        exit;
    }

    public static function clean_post_data(){
        if (isset($_POST)) {
            $post = array();
            foreach ($_POST as $key => $value) {
                if (is_array($value)) {
                    $post[$key] = $value;
                } else {
                    $data = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                    $post[$key] = htmlentities($data, ENT_QUOTES, 'UTF-8');
                }
            }
            return $post;
        }
    }

    public static function get_environment(): string
    {
        return getenv('APPLICATION_ENV');
    }

    /**
     * The connecting address only. Forwarding headers are written by the
     * client, so trusting them would let anyone choose the address that rate
     * limits and throttles count against.
     */
    public function get_ip_address(): string
    {
        $raw = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        if (filter_var($raw, FILTER_VALIDATE_IP) === false) {
            return '';
        }

        return $raw;
    }

    public function get_user_agent(): string
    {
        return isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
    }

    public function get_host_from_ip(string $ip): string
    {
        $ip = trim($ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return '';
        }
        $host = @gethostbyaddr($ip);
        if ($host === false || $host === '' || $host === $ip) {
            return $ip;
        }
        return (string) $host;
    }

}
