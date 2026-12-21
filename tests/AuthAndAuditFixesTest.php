<?php
/**
 * Sign-in throttling and the audit fixes that rode with it, without the
 * network or the database: the throttle's limits and name normalising, where
 * ApiController counts, refuses and clears, the address used for rate limits,
 * the email-change notice, portal evidence detach ownership, folder moves
 * across clients and time released from a re-saved draft invoice.
 */
require_once ROOT.'/libs/Classes/Model.php';
require_once ROOT.'/app/models/UsersModel.php';

$api_source = function () {
    return (string) file_get_contents(ROOT.'/app/controllers/ApiController.php');
};

$action = function (string $name) use ($api_source) {
    $source = $api_source();
    $start = strpos($source, 'function '.$name.'(');
    Assert::true($start !== false, $name.' can be found');
    $end = strpos($source, "\n    }\n", $start);
    return substr($source, $start, $end - $start);
};

return array(

    'a name is refused at five failures and an address at twenty' => function () {
        Assert::same(false, UsersModel::throttle_blocks(4, 19), 'under both limits');
        Assert::same(true, UsersModel::throttle_blocks(5, 0), 'the name limit');
        Assert::same(true, UsersModel::throttle_blocks(0, 20), 'the address limit');
        Assert::same(15, UsersModel::THROTTLE_WINDOW_MINUTES, 'the window');
    },

    'the same name typed two ways shares one counter' => function () {
        Assert::same('jane.doe@example.com', UsersModel::throttle_identifier('  Jane.Doe@Example.COM '), 'case and spaces');
        Assert::same('o\'brien', UsersModel::throttle_identifier('O&#039;Brien'), 'posted values arrive entity-encoded');
        Assert::same(255, mb_strlen(UsersModel::throttle_identifier(str_repeat('a', 400))), 'capped to the column');
    },

    'login refuses a throttled name before looking it up, and counts unknown names too' => function () use ($action) {
        $login = $action('loginAction');
        $check = strpos($login, "is_throttled('login'");
        $lookup = strpos($login, 'get_user_by_username');
        Assert::true($check !== false && $lookup !== false && $check < $lookup, 'the throttle runs before the lookup');
        Assert::same(2, substr_count($login, "add_throttle_failure('login'"), 'an unknown name and a wrong password both count');
        Assert::true(strpos($login, 'self::THROTTLE_MESSAGE') !== false, 'the refusal uses the shared wording');
    },

    'the refusal wording says nothing about whether the account exists' => function () use ($api_source) {
        preg_match("/const THROTTLE_MESSAGE = '([^']*)';/", $api_source(), $match);
        Assert::true(isset($match[1]), 'the message is declared');
        Assert::true(stripos($match[1], 'account') === false && stripos($match[1], 'user') === false, 'no mention of an account');
    },

    'a wrong second-factor code counts, and a throttled name cannot keep guessing' => function () use ($action) {
        $verify = $action('mfa_verifyAction');
        Assert::true(strpos($verify, "is_throttled('login'") !== false, 'the code step checks the throttle');
        Assert::true(strpos($verify, "add_throttle_failure('login'") !== false, 'a wrong code counts');
    },

    'only a completed sign-in clears the name, so passing the password does not reset code guesses' => function () use ($action) {
        Assert::true(strpos($action('finish_login'), "clear_throttle_failures('login'") !== false, 'finish_login clears');
        Assert::true(strpos($action('loginAction'), 'clear_throttle_failures') === false, 'the password step does not');
    },

    'reset requests are throttled per address and per email' => function () use ($action) {
        $forgot = $action('forgot_passwordAction');
        $check = strpos($forgot, "is_throttled('reset'");
        $lookup = strpos($forgot, 'get_user_by_email');
        Assert::true($check !== false && $lookup !== false && $check < $lookup, 'checked before the lookup');
        Assert::true(strpos($forgot, "add_throttle_failure('reset'") < $lookup, 'every request counts, known address or not');
    },

    'rate limits use the connecting address, never a forwarding header' => function () {
        $controller = (string) file_get_contents(ROOT.'/libs/Classes/Controller.php');
        $start = strpos($controller, 'public function get_ip_address()');
        $body = substr($controller, $start, strpos($controller, "\n    }\n", $start) - $start);
        Assert::true(strpos($body, "REMOTE_ADDR") !== false, 'REMOTE_ADDR is read');
        Assert::true(strpos($body, 'HTTP_') === false, 'no client-written header is read');
    },

    'changing a user email tells the old address' => function () use ($action) {
        Assert::true(strpos($action('save_userAction'), 'notify_email_change($existing') !== false, 'company user edit');
        Assert::true(strpos($action('global_save_userAction'), 'notify_email_change($existing') !== false, 'global user edit');
        Assert::true(strpos($action('notify_email_change'), 'send_email_changed') !== false, 'the notice is sent');
        Assert::true(is_file(ROOT.'/app/email_templates/email_changed.html'), 'the template exists');
        Assert::true(strpos((string) file_get_contents(ROOT.'/app/email_templates/email_changed.html'), '<!--') === false, 'the template carries no comments');
    },

    'a portal user detaches only evidence links they made' => function () use ($action) {
        Assert::true(strpos($action('portal_unlink_evidenceAction'), "portal_unlink_evidence(\$evidence['id'], \$item['id'], Session::get('company_id'), (int) Session::get('user_id'))") !== false, 'the portal unlink passes the caller');
        $model = (string) file_get_contents(ROOT.'/app/models/EvidenceModel.php');
        $start = strpos($model, 'public function portal_unlink_evidence(');
        $body = substr($model, $start, strpos($model, "\n    }\n", $start) - $start);
        Assert::true(substr_count($body, 'created_by = :created_by') === 2, 'both the check and the delete are pinned to the creator');
        Assert::true(strpos($action('portal_item_evidenceAction'), "unset(\$data[\$index]['linked_by'])") !== false, 'who linked it is not sent to the portal');
    },

    'a folder cannot be moved under another client' => function () use ($action) {
        $save = $action('save_folderAction');
        Assert::true(strpos($save, "(int) \$folder[0]['client_id'] !== \$client_id") !== false, 'the folder must belong to the posted client');
        Assert::true(strpos($save, "(int) \$parent[0]['client_id'] !== \$client_id") !== false, 'the parent must belong to the posted client');
        Assert::true(strpos($save, 'folder_subtree') !== false, 'not inside itself or a descendant');
        $model = (string) file_get_contents(ROOT.'/app/models/EvidenceModel.php');
        Assert::true(strpos($model, "'id = :id and company_id = :company_id and client_id = :client_id'") !== false, 'the update is pinned to the client');
    },

    'a re-saved draft frees time it no longer lists' => function () use ($action) {
        $save = $action('save_invoiceAction');
        $release = strpos($save, 'release_unlisted(');
        $mark = strpos($save, 'mark_billed(');
        Assert::true($release !== false && $mark !== false && $release < $mark, 'released before the new time is marked');
        Assert::true(strpos($save, "\$line['time_entry_ids']") !== false, 'the time kept is what the lines still carry');
    }

);
