<?php
require_once ROOT.'/tests/lib/TrainingTestKit.php';

if (!class_exists('DirectoryFakeTransport')) {
    /** Assert with an optional message that names the failing line. */
    class DT
    {
        private static function where(): string
        {
            $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);

            return ' [line '.($trace[1]['line'] ?? 0).']';
        }

        public static function true($condition, string $message = 'expected true'): void
        {
            Assert::true($condition, $message.self::where());
        }

        public static function same($expected, $actual, string $message = 'values differ'): void
        {
            Assert::same($expected, $actual, $message.self::where());
        }
    }

    /**
     * A pretend Microsoft Graph or Google Directory API. Holds people and
     * groups, issues tokens, pages results, and can throttle, expire tokens,
     * refuse tokens or fail a page. Nothing leaves the machine.
     */
    class DirectoryFakeTransport implements TrainingDirectoryTransport
    {
        public $provider;
        public $people = array();
        public $groups = array();
        public $page_size = 100;
        public $requests = array();
        public $pauses = array();
        public $issued = array();
        public $valid = array();
        public $token_errors = 0;
        public $fail_user_page = 0;
        public $throttle_next = 0;
        public $reject_all_tokens = false;
        public $public_key = null;
        public $jwt_claims = array();
        private $user_pages_served = 0;

        public function __construct(string $provider)
        {
            $this->provider = $provider;
        }

        public function pause(int $seconds): void
        {
            $this->pauses[] = $seconds;
        }

        public function expire_tokens(): void
        {
            $this->valid = array();
        }

        public function user_list_calls(): int
        {
            $n = 0;
            foreach ($this->requests as $r) {
                if (preg_match('#/users\?#', $r['url']) && strpos($r['url'], 'top=1') === false && strpos($r['url'], 'maxResults=1&') === false && substr($r['url'], -13) !== 'maxResults=1') {
                    $n++;
                }
            }
            return $n;
        }

        private static function json(int $status, array $body, array $headers = array()): array
        {
            return array(
                'status' => $status,
                'headers' => $headers,
                'body' => json_encode($body)
            );
        }

        public function send(string $method, string $url, array $headers, string $body): array
        {
            $this->requests[] = array(
                'method' => $method,
                'url' => $url,
                'headers' => $headers
            );

            if ($method === 'POST') {
                return $this->token($url, $body);
            }

            if ($this->throttle_next > 0) {
                $this->throttle_next--;
                return self::json(429, array('error' => array('code' => 'TooManyRequests')), array('retry-after' => '3'));
            }

            $auth = (string) ($headers['Authorization'] ?? '');
            $token = substr($auth, 7);

            if ($this->reject_all_tokens || !isset($this->valid[$token])) {
                return self::json(401, array('error' => array('code' => 'InvalidAuthenticationToken')));
            }

            return $this->provider === 'Microsoft' ? $this->graph($url, $headers) : $this->google($url);
        }

        private function token(string $url, string $body): array
        {
            parse_str($body, $form);

            if ($this->provider === 'Microsoft') {
                DT::true(strpos($url, 'https://login.microsoftonline.com/') === 0 && strpos($url, '/oauth2/v2.0/token') !== false, 'Microsoft token URL');
                DT::same('client_credentials', $form['grant_type'] ?? '');
                DT::same('https://graph.microsoft.com/.default', $form['scope'] ?? '');
                if ($this->token_errors > 0) {
                    $this->token_errors--;
                    return self::json(400, array('error' => 'unauthorized_client', 'error_codes' => array(700016)));
                }
            } else {
                DT::same('https://oauth2.googleapis.com/token', $url);
                DT::same('urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type'] ?? '');
                $parts = explode('.', (string) ($form['assertion'] ?? ''));
                DT::same(3, count($parts));
                $sig = base64_decode(strtr($parts[2], '-_', '+/'));
                DT::same(1, openssl_verify($parts[0].'.'.$parts[1], $sig, $this->public_key, OPENSSL_ALGO_SHA256), 'JWT signature verifies');
                $this->jwt_claims = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
                if ($this->token_errors > 0) {
                    $this->token_errors--;
                    return self::json(400, array('error' => 'unauthorized_client'));
                }
            }

            $token = 'faketok-'.bin2hex(random_bytes(12));
            $this->issued[] = $token;
            $this->valid[$token] = true;

            return self::json(200, array('access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => 3599));
        }

        private function page(array $rows, int $offset): array
        {
            $slice = array_slice($rows, $offset, $this->page_size);
            $next = $offset + $this->page_size < count($rows) ? $offset + $this->page_size : -1;

            return array($slice, $next);
        }

        private function serve_user_page(): bool
        {
            $this->user_pages_served++;

            return !($this->fail_user_page > 0 && $this->user_pages_served === $this->fail_user_page);
        }

        private function graph(string $url, array $headers): array
        {
            $parts = parse_url($url);
            parse_str($parts['query'] ?? '', $q);
            $offset = (int) ($q['$skiptoken'] ?? 0);
            $path = $parts['path'];

            if ($path === '/v1.0/users') {
                if ((int) ($q['$top'] ?? 0) === 1) {
                    return self::json(200, array('value' => array()));
                }
                DT::true(strpos((string) $q['$select'], 'accountEnabled') !== false, 'select asks for accountEnabled');
                if (!$this->serve_user_page()) {
                    return self::json(500, array('error' => array('code' => 'generalException')));
                }
                $rows = array();
                foreach ($this->people as $p) {
                    if (empty($p['deleted'])) {
                        $rows[] = array(
                            'id' => $p['id'],
                            'displayName' => $p['first'].' '.$p['last'],
                            'givenName' => $p['first'],
                            'surname' => $p['last'],
                            'mail' => $p['email'],
                            'userPrincipalName' => $p['email'],
                            'department' => $p['dept'],
                            'jobTitle' => $p['title'],
                            'accountEnabled' => $p['enabled'],
                            'userType' => $p['guest'] ? 'Guest' : 'Member',
                            'employeeType' => $p['employee_type'] ?? null
                        );
                    }
                }
                list($slice, $next) = $this->page($rows, $offset);
                $body = array('value' => $slice);
                if ($next >= 0) {
                    $body['@odata.nextLink'] = 'https://graph.microsoft.com/v1.0/users?$select='.$q['$select'].'&$top='.$q['$top'].'&$skiptoken='.$next;
                }
                return self::json(200, $body);
            }

            if ($path === '/v1.0/groups') {
                $rows = array();
                foreach ($this->groups as $id => $g) {
                    $rows[] = array('id' => $id, 'displayName' => $g['name']);
                }
                return self::json(200, array('value' => $rows));
            }

            if (preg_match('#^/v1\.0/groups/([^/]+)/transitiveMembers/microsoft\.graph\.user$#', $path, $m)) {
                DT::same('eventual', $headers['ConsistencyLevel'] ?? '', 'ConsistencyLevel sent on every page');
                DT::same('true', $q['$count'] ?? '');
                $rows = array();
                foreach ($this->groups[rawurldecode($m[1])]['members'] ?? array() as $id) {
                    $rows[] = array('id' => $id);
                }
                list($slice, $next) = $this->page($rows, $offset);
                $body = array('value' => $slice);
                if ($next >= 0) {
                    $body['@odata.nextLink'] = 'https://graph.microsoft.com'.$path.'?$select=id&$top=999&$count=true&$skiptoken='.$next;
                }
                return self::json(200, $body);
            }

            return self::json(404, array());
        }

        private function google(string $url): array
        {
            $parts = parse_url($url);
            parse_str($parts['query'] ?? '', $q);
            $offset = (int) ($q['pageToken'] ?? 0);
            $path = $parts['path'];
            DT::same('admin.googleapis.com', $parts['host']);

            if ($path === '/admin/directory/v1/users') {
                DT::same('my_customer', $q['customer'] ?? '');
                if ((int) ($q['maxResults'] ?? 0) === 1) {
                    return self::json(200, array('users' => array()));
                }
                if (!$this->serve_user_page()) {
                    return self::json(500, array('error' => array('code' => 500)));
                }
                $rows = array();
                foreach ($this->people as $p) {
                    if (empty($p['deleted'])) {
                        $rows[] = array(
                            'id' => $p['id'],
                            'primaryEmail' => $p['email'],
                            'name' => array('givenName' => $p['first'], 'familyName' => $p['last'], 'fullName' => $p['first'].' '.$p['last']),
                            'organizations' => array(array('department' => $p['dept'], 'title' => $p['title'], 'primary' => true)),
                            'suspended' => !$p['enabled'],
                            'archived' => !empty($p['archived']),
                            'isGuestUser' => $p['guest']
                        );
                    }
                }
                list($slice, $next) = $this->page($rows, $offset);
                $body = array('users' => $slice);
                if ($next >= 0) {
                    $body['nextPageToken'] = (string) $next;
                }
                return self::json(200, $body);
            }

            if ($path === '/admin/directory/v1/groups') {
                $rows = array();
                foreach ($this->groups as $id => $g) {
                    $rows[] = array('id' => $id, 'name' => $g['name']);
                }
                return self::json(200, array('groups' => $rows));
            }

            if (preg_match('#^/admin/directory/v1/groups/([^/]+)/members$#', $path, $m)) {
                DT::same('true', $q['includeDerivedMembership'] ?? '');
                $rows = array();
                foreach ($this->groups[rawurldecode($m[1])]['members'] ?? array() as $id) {
                    $rows[] = array('id' => $id, 'type' => 'USER');
                }
                $rows[] = array('id' => 'nested-group', 'type' => 'GROUP');
                list($slice, $next) = $this->page($rows, $offset);
                $body = array('members' => $slice);
                if ($next >= 0) {
                    $body['nextPageToken'] = (string) $next;
                }
                return self::json(200, $body);
            }

            return self::json(404, array());
        }
    }

    /** Fixtures: a fresh client, program and connection per test, in the seeded test firm. */
    class DirectoryTestKit
    {
        private static $google_key = null;

        private static $created = array();

        private static $db = null;

        public static function db(): TrainingModel
        {
            if (self::$db === null) {
                self::$db = new TrainingModel();
            }

            return self::$db;
        }

        public static function one(string $sql, array $params)
        {
            $rows = self::db()->select($sql, $params);

            return count($rows) > 0 ? $rows[0] : null;
        }

        public static function google_key(): array
        {
            if (self::$google_key === null) {
                $res = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
                openssl_pkey_export($res, $pem);
                self::$google_key = array(
                    'client_email' => 'sync@example-project.iam.gserviceaccount.com',
                    'private_key' => $pem,
                    'client_id' => '123456789012345678901',
                    'public' => openssl_pkey_get_details($res)['key']
                );
            }

            return self::$google_key;
        }

        /** Returns array(firm, client_id, connection_id, program_id, fake, sync). */
        public static function setup(string $provider, int $limit = 5, array $connection_changes = array()): array
        {
            $firm = TrainingTestKit::firm_id();
            $tag = bin2hex(random_bytes(4));
            $now = TrainingModel::now();
            $db = self::db();
            $client_id = (int) $db->insert('companies', array(
                'parent_company_id' => $firm,
                'company_name' => 'Directory Test Client '.$tag,
                'timezone' => 'America/New_York',
                'stripe_requirements' => '',
                'logo_path' => '',
                'email_domain' => 'dirtest.example.com',
                'created_by' => 0,
                'updated_by' => 0,
                'date_created' => $now,
                'date_updated' => $now,
                'deleted' => 0
            ));
            $program_id = (int) $db->insert('training_programs', array(
                'company_id' => $firm,
                'client_id' => $client_id,
                'program_kind' => 'Program',
                'title' => 'Directory Test Program '.$tag,
                'length_months' => 12,
                'program_status' => 'Active',
                'renewal_note' => '',
                'date_created' => $now,
                'date_updated' => $now
            ));
            $db->write_setting($firm, 'Program', $program_id, 'removal_review_limit', $limit, 0);
            $model = new TrainingDirectoryModel();
            $tenant = $provider === 'Microsoft' ? 'dirtest-'.$tag.'.onmicrosoft.com' : 'dirtest-'.$tag.'.example.com';
            $connection_id = $model->create_connection($firm, $client_id, $provider, $tenant, $provider === 'Google' ? 'admin@dirtest-'.$tag.'.example.com' : '', $program_id, 0);

            self::$created[] = array($connection_id, $client_id);

            if ($provider === 'Microsoft' && !array_key_exists('consented_tenant', $connection_changes)) {
                $connection_changes['consented_tenant'] = '00000000-0000-0000-0000-'.substr(md5($tag), 0, 12);
            }

            if (count($connection_changes) > 0) {
                $db->update('training_directory_connections', $connection_changes, 'id = :id', array('id' => $connection_id));
            }

            $fake = new DirectoryFakeTransport($provider);
            $key = self::google_key();
            $fake->public_key = $key['public'];
            $sync = new TrainingDirectorySync(function (array $connection, TrainingDirectoryModel $m) use ($fake, $key) {
                list($token, $expires) = $m->cached_token($connection);
                if ($connection['provider'] === 'Microsoft') {
                    $ms_tenant = trim((string) ($connection['consented_tenant'] ?? '')) !== '' ? (string) $connection['consented_tenant'] : (string) $connection['tenant_ref'];
                    return new TrainingDirectoryMicrosoft($fake, $ms_tenant, 'test-client-id', 'test-client-secret', $token, $expires);
                }
                return new TrainingDirectoryGoogle($fake, $key, $m->admin_email($connection), $token, $expires);
            });

            return array($firm, $client_id, $connection_id, $program_id, $fake, $sync, $tag);
        }

        public static function person(string $tag, string $key, array $extra = array()): array
        {
            return array_merge(array(
                'id' => 'dir-'.$tag.'-'.$key,
                'first' => ucfirst($key),
                'last' => 'Tester',
                'email' => $key.'.'.$tag.'@dirtest.example.com',
                'dept' => 'Operations',
                'title' => 'Coordinator',
                'enabled' => true,
                'guest' => false
            ), $extra);
        }

        public static function learner(int $firm, int $client_id, string $directory_id)
        {
            return self::one('SELECT l.*, u.user_status AS account_status FROM training_learners l LEFT JOIN user_accounts u ON u.user_id = l.user_id
                WHERE l.company_id = :c and l.client_id = :cl and l.directory_id = :d', array('c' => $firm, 'cl' => $client_id, 'd' => $directory_id));
        }

        public static function count_learners(int $firm, int $client_id, string $status): int
        {
            return (int) self::one('SELECT COUNT(*) AS n FROM training_learners WHERE company_id = :c and client_id = :cl and learner_status = :s', array('c' => $firm, 'cl' => $client_id, 's' => $status))['n'];
        }

        public static function changes(int $connection_id, string $type, string $status): int
        {
            return (int) self::one('SELECT COUNT(*) AS n FROM training_directory_changes WHERE connection_id = :id and change_type = :t and change_status = :s', array('id' => $connection_id, 't' => $type, 's' => $status))['n'];
        }

        public static function connection(int $connection_id): array
        {
            return self::one('SELECT * FROM training_directory_connections WHERE id = :id', array('id' => $connection_id));
        }

        /** Soft-deletes this test's own connection and client so they leave the firm's lists. */
        public static function cleanup(): void
        {
            foreach (self::$created as $pair) {
                self::db()->update('training_directory_connections', array('deleted' => 1), 'id = :id', array('id' => $pair[0]));
                self::db()->update('companies', array('deleted' => 1), "id = :id and company_name LIKE 'Directory Test Client %'", array('id' => $pair[1]));
            }
            self::$created = array();
        }

        public static function scenario(string $name, string $provider): void
        {
            if (!TrainingTestKit::db_ready('directory '.$name.' '.$provider)) {
                return;
            }
            try {
                self::$name($provider);
            } finally {
                self::cleanup();
            }
        }

        /** Whether a (possibly large) file contains any of the strings, read in pieces. */
        public static function file_has_any(string $path, array $needles): bool
        {
            if (!is_file($path) || count($needles) === 0) {
                return false;
            }
            $handle = fopen($path, 'rb');
            $tail = '';
            while (!feof($handle)) {
                $chunk = $tail.fread($handle, 1048576);
                foreach ($needles as $needle) {
                    if (strpos($chunk, $needle) !== false) {
                        fclose($handle);
                        return true;
                    }
                }
                $tail = substr($chunk, -64);
            }
            fclose($handle);
            return false;
        }

        public static function check_connection(): void
        {
            list($firm, , $cid, , $fake, $sync) = self::setup('Microsoft');
            $fake->token_errors = 1;
            list($ok, $message) = $sync->check($firm, $cid, 0);
            DT::true(!$ok && strpos($message, 'approval link') !== false, $message);
            DT::same('Pending Approval', self::connection($cid)['connection_status']);
            list($ok, $message) = $sync->check($firm, $cid, 0);
            DT::true($ok, $message);
            $row = self::connection($cid);
            DT::same('Connected', $row['connection_status']);
            DT::true(strpos((string) $row['access_token_enc'], $fake->issued[0]) === false, 'encrypted');
        }

        /** Approval binds a connection to its tenant: refused without it, state must match, changes clear it. */
        public static function tenant_binding(): void
        {
            list($firm, $client_id, $cid, $program_id, $fake, $sync, $tag) = self::setup('Microsoft', 5, array('consented_tenant' => null));
            $model = new TrainingDirectoryModel();
            $row = self::connection($cid);
            $tenant = (string) $row['tenant_ref'];

            list($ok, $message) = $sync->check($firm, $cid, 0);
            DT::true(!$ok && strpos($message, 'not approved') !== false, 'check refused without consent: '.$message);
            list($ok, $message) = $sync->run($firm, $cid, 0);
            DT::true(!$ok && strpos($message, 'not approved') !== false, 'sync refused without consent');
            DT::same(0, count($fake->requests), 'nothing was read from the directory');

            $tenant_id = '11111111-2222-3333-4444-'.substr(bin2hex(random_bytes(6)), 0, 12);
            list($error) = $model->record_consent($firm, str_repeat('a', 64), $tenant_id, 0);
            DT::true($error !== '', 'wrong state rejected');
            list($error) = $model->record_consent($firm + 1000000, (string) $row['state_token'], $tenant_id, 0);
            DT::true($error !== '', 'state of another firm rejected');
            DT::same(null, self::connection($cid)['consented_tenant']);

            list($error, $consented_id) = $model->record_consent($firm, (string) $row['state_token'], $tenant_id, 0);
            DT::same('', $error);
            DT::same($cid, $consented_id);
            $after = self::connection($cid);
            DT::same($tenant_id, $after['consented_tenant']);
            DT::true($model->tenant_in_use('Microsoft', $tenant_id, 0), 'consented tenant GUID is in use');
            DT::true($after['state_token'] !== $row['state_token'], 'state used once');
            list($error) = $model->record_consent($firm, (string) $row['state_token'], $tenant_id, 0);
            DT::true($error !== '', 'state cannot be replayed');

            list($ok, $message) = $sync->check($firm, $cid, 0);
            DT::true($ok, $message);

            $model->save_settings($firm, self::connection($cid), 'other-'.$tag.'.onmicrosoft.com', '', 'Everyone', array(), $program_id, true, array(), array(), 0);
            $changed = self::connection($cid);
            DT::same(null, $changed['consented_tenant'], 'changing tenant clears consent');
            DT::same('Pending Approval', $changed['connection_status']);
            list($ok, $message) = $sync->check($firm, $cid, 0);
            DT::true(!$ok, 'check refused after tenant change');

            $guid = '99999999-8888-7777-6666-'.substr(bin2hex(random_bytes(6)), 0, 12);
            $model->save_settings($firm, self::connection($cid), $guid, '', 'Everyone', array(), $program_id, true, array(), array(), 0);
            list($error) = $model->record_consent($firm, (string) self::connection($cid)['state_token'], $tenant_id, 0);
            DT::true($error !== '', 'consent from a different tenant ID rejected');
            DT::same(null, self::connection($cid)['consented_tenant']);
        }

        /** No two live connections in any firm read one directory; Google admin must be in the domain. */
        public static function tenant_unique(): void
        {
            list($firm, $client_id, $cid, $program_id, $fake, $sync, $tag) = self::setup('Google');
            $model = new TrainingDirectoryModel();
            $tenant = (string) self::connection($cid)['tenant_ref'];
            DT::true(TrainingDirectoryModel::consented(self::connection($cid)), 'google consent from matching admin domain');

            $now = TrainingModel::now();
            $other_firm = (int) self::one('SELECT COALESCE(MAX(id), 0) + 1000000 AS n FROM companies', array())['n'];
            $other = (int) self::db()->insert('training_directory_connections', array(
                'company_id' => $other_firm,
                'client_id' => 0,
                'provider' => 'Microsoft',
                'tenant_ref' => 'shared-'.$tag.'.onmicrosoft.com',
                'connection_status' => 'Connected',
                'state_token' => bin2hex(random_bytes(32)),
                'include_groups' => '[]',
                'excluded_ids' => '{}',
                'date_created' => $now,
                'date_updated' => $now
            ));
            self::$created[] = array($other, 0);

            DT::true($model->tenant_in_use('Google', strtoupper($tenant), 0), 'same Google domain in use');
            DT::true($model->tenant_in_use('Microsoft', 'shared-'.$tag.'.onmicrosoft.com', 0), 'another firm holds this tenant');
            DT::true(!$model->tenant_in_use('Microsoft', 'shared-'.$tag.'.onmicrosoft.com', $other), 'own row does not count');
            DT::true(!$model->tenant_in_use('Microsoft', 'free-'.$tag.'.onmicrosoft.com', 0));
            self::db()->update('training_directory_connections', array('connection_status' => 'Disconnected'), 'id = :id', array('id' => $other));
            DT::true(!$model->tenant_in_use('Microsoft', 'shared-'.$tag.'.onmicrosoft.com', 0), 'disconnected frees the tenant');

            DT::true(TrainingDirectoryModel::admin_domain_matches('example.com', 'Admin@Example.com'));
            DT::true(!TrainingDirectoryModel::admin_domain_matches('example.com', 'admin@evil.example.com'));
            DT::true(!TrainingDirectoryModel::admin_domain_matches('example.com', 'admin@example.com.evil.net'));
            $mismatch = $model->create_connection($firm, $client_id, 'Google', 'gmismatch-'.$tag.'.example.com', 'admin@elsewhere.example.org', $program_id, 0);
            self::$created[] = array($mismatch, 0);
            DT::true(!TrainingDirectoryModel::consented(self::connection($mismatch)), 'google admin outside the domain is not approved');
            list($ok, $message) = $sync->check($firm, $mismatch, 0);
            DT::true(!$ok, 'google check refused for a mismatched admin');
        }

        /** Add, change, disable, delete and return, for one provider. */
        public static function lifecycle(string $provider): void
        {
            list($firm, $client_id, $cid, $program_id, $fake, $sync, $tag) = self::setup($provider);
            foreach (array('ana', 'ben', 'cam', 'dee') as $k) {
                $p = self::person($tag, $k);
                $fake->people[$p['id']] = $p;
            }

            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(4, $s['added']);
            $ana = self::learner($firm, $client_id, 'dir-'.$tag.'-ana');
            DT::same($provider, $ana['learner_source']);
            DT::same($cid, (int) $ana['directory_connection_id']);
            DT::same('Active', $ana['account_status']);
            DT::same(1, (int) self::one('SELECT COUNT(*) AS n FROM training_enrollments WHERE learner_id = :l and program_id = :p', array('l' => $ana['id'], 'p' => $program_id))['n'], 'enrolled in the chosen program');
            DT::same('Connected', self::connection($cid)['connection_status']);

            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok && $s['added'] === 0 && $s['updated'] === 0, 'second run changes nothing');

            $fake->people['dir-'.$tag.'-ana']['dept'] = 'Finance';
            $fake->people['dir-'.$tag.'-ana']['title'] = 'Analyst';
            $fake->people['dir-'.$tag.'-ana']['last'] = 'Renamed';
            $fake->people['dir-'.$tag.'-ben']['enabled'] = false;
            $fake->people['dir-'.$tag.'-cam']['deleted'] = true;
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(1, $s['updated']);
            DT::same(2, $s['removed']);
            $ana = self::learner($firm, $client_id, 'dir-'.$tag.'-ana');
            DT::same('Finance', $ana['department']);
            DT::same('Analyst', $ana['job_title']);
            DT::same('Renamed', $ana['last_name']);
            $ben = self::learner($firm, $client_id, 'dir-'.$tag.'-ben');
            DT::same('Removed', $ben['learner_status']);
            DT::same('Disabled', $ben['account_status'], 'removed learner cannot sign in');
            $cam = self::learner($firm, $client_id, 'dir-'.$tag.'-cam');
            DT::same('Removed', $cam['learner_status']);
            DT::same(1, (int) self::one('SELECT COUNT(*) AS n FROM training_enrollments WHERE learner_id = :l', array('l' => $cam['id']))['n'], 'records kept');

            $fake->people['dir-'.$tag.'-cam']['deleted'] = false;
            $fake->people['dir-'.$tag.'-cam']['email'] = 'cam.new.'.$tag.'@dirtest.example.com';
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(1, $s['returned']);
            $back = self::learner($firm, $client_id, 'dir-'.$tag.'-cam');
            DT::same((int) $cam['id'], (int) $back['id'], 'same learner row comes back');
            DT::same('Active', $back['learner_status']);
            DT::same('Active', $back['account_status']);
            DT::same('cam.new.'.$tag.'@dirtest.example.com', $back['email']);
            DT::same(1, self::changes($cid, 'Return', 'Applied'));
            DT::same(4, self::changes($cid, 'Add', 'Applied'));
            DT::true((int) self::one("SELECT COUNT(*) AS n FROM training_history WHERE entity_type = 'directory_connection' and entity_id = :id and history_action = 'Synced'", array('id' => $cid))['n'] === 4, 'history row per sync');
        }

        public static function paging(string $provider): void
        {
            list($firm, $client_id, $cid, , $fake, $sync, $tag) = self::setup($provider);
            $fake->page_size = 2;
            foreach (array('p1', 'p2', 'p3', 'p4', 'p5') as $k) {
                $p = self::person($tag, $k);
                $fake->people[$p['id']] = $p;
            }
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(5, $s['added']);
            DT::same(3, $fake->user_list_calls(), 'three pages read');
        }

        public static function expired_token(string $provider): void
        {
            $log_file = tempnam(sys_get_temp_dir(), 'dirlog');
            $old_log = ini_set('error_log', $log_file);
            list($firm, $client_id, $cid, , $fake, $sync, $tag) = self::setup($provider);
            $p = self::person($tag, 'eve');
            $fake->people[$p['id']] = $p;
            list($ok) = $sync->run($firm, $cid, 0);
            DT::true($ok);
            DT::same(1, count($fake->issued));
            $first = $fake->issued[0];

            $fake->expire_tokens();
            $q = self::person($tag, 'fay');
            $fake->people[$q['id']] = $q;
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(2, count($fake->issued), 'one new token after the 401');
            DT::same(1, $s['added']);
            $row = self::connection($cid);
            DT::true(strpos((string) $row['access_token_enc'], $fake->issued[1]) === false && strpos((string) $row['access_token_enc'], 'v1:') === 0, 'token stored encrypted');
            DT::same($fake->issued[1], TrainingCrypto::decrypt((string) $row['access_token_enc']));

            $fake->expire_tokens();
            $fake->token_errors = 1;
            $fake->people[$p['id']]['deleted'] = true;
            $g = self::person($tag, 'gus');
            $fake->people[$g['id']] = $g;
            list($ok, $message) = $sync->run($firm, $cid, 0);
            DT::true(!$ok, 'refresh refused fails the run');
            DT::same('Active', self::learner($firm, $client_id, $p['id'])['learner_status'], 'nobody removed');
            DT::true(self::learner($firm, $client_id, $g['id']) === null, 'nobody added');
            $row = self::connection($cid);
            DT::same('Failed', $row['last_sync_status']);
            DT::true($row['last_error'] !== '', 'error recorded');
            DT::same(1, self::changes($cid, 'Sync', 'Failed'));

            $fake->reject_all_tokens = true;
            list($ok, $message) = $sync->run($firm, $cid, 0);
            DT::true(!$ok && strpos($message, 'again') !== false, '401 after a fresh token fails the run');
            DT::same('Active', self::learner($firm, $client_id, $p['id'])['learner_status']);
            DT::same(2, self::changes($cid, 'Sync', 'Failed'));

            DT::true(!self::file_has_any('/Users/danielglauber/ciso-training-build/server.log', $fake->issued), 'no token in server.log');

            foreach ($fake->issued as $token) {
                DT::true(strpos($row['last_error'], $token) === false, 'no token in the error');
                $history = self::one("SELECT GROUP_CONCAT(details SEPARATOR ' ') AS d FROM training_history WHERE entity_type = 'directory_connection' and entity_id = :id", array('id' => $cid));
                DT::true(strpos((string) $history['d'], $token) === false, 'no token in history');
                DT::true(strpos((string) file_get_contents($log_file), $token) === false, 'no token in the PHP error log');
            }
            ini_set('error_log', (string) $old_log);
            @unlink($log_file);
        }

        public static function failed_mid_paging(string $provider): void
        {
            list($firm, $client_id, $cid, , $fake, $sync, $tag) = self::setup($provider);
            $fake->page_size = 2;
            foreach (array('m1', 'm2', 'm3', 'm4', 'm5', 'm6') as $k) {
                $p = self::person($tag, $k);
                $fake->people[$p['id']] = $p;
            }
            list($ok) = $sync->run($firm, $cid, 0);
            DT::true($ok);
            DT::same(6, self::count_learners($firm, $client_id, 'Active'));

            $fake->people['dir-'.$tag.'-m1']['deleted'] = true;
            $n = self::person($tag, 'm7');
            $fake->people[$n['id']] = $n;
            $fake->fail_user_page = 3 + 2;
            list($ok, $message) = $sync->run($firm, $cid, 0);
            DT::true(!$ok, 'a failed page fails the run');
            DT::true(strpos($message, 'Nothing was changed') !== false, $message);
            DT::same(6, self::count_learners($firm, $client_id, 'Active'), 'nobody removed');
            DT::same(0, self::count_learners($firm, $client_id, 'Removed'));
            DT::true(self::learner($firm, $client_id, $n['id']) === null, 'nobody added');
            DT::same('Failed', self::connection($cid)['last_sync_status']);
        }

        public static function held(string $provider): void
        {
            list($firm, $client_id, $cid, , $fake, $sync, $tag) = self::setup($provider, 2);
            foreach (array('h1', 'h2', 'h3', 'h4') as $k) {
                $p = self::person($tag, $k);
                $fake->people[$p['id']] = $p;
            }
            $sync->run($firm, $cid, 0);
            foreach (array('h1', 'h2', 'h3') as $k) {
                $fake->people['dir-'.$tag.'-'.$k]['deleted'] = true;
            }
            $new = self::person($tag, 'h5');
            $fake->people[$new['id']] = $new;
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(3, $s['held'], 'over the limit: all removals held');
            DT::same(0, $s['removed']);
            DT::same(1, $s['added'], 'adds still apply');
            DT::same(5, self::count_learners($firm, $client_id, 'Active'));
            DT::same('Synced, Removals Held', self::connection($cid)['last_sync_status']);

            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::same(0, $s['held'], 'already held, not held twice');
            DT::same(3, self::changes($cid, 'Remove', 'Held'));

            $model = new TrainingDirectoryModel();
            $held = $model->held_changes($firm, $cid);
            DT::same('', $sync->decide($firm, (int) $held[0]['id'], true, 0));
            $one = self::learner($firm, $client_id, $held[0]['directory_id']);
            DT::same('Removed', $one['learner_status']);
            DT::same('Disabled', $one['account_status']);
            DT::same('', $sync->decide($firm, (int) $held[1]['id'], false, 0));
            $two = self::learner($firm, $client_id, $held[1]['directory_id']);
            DT::same('Active', $two['learner_status'], 'rejected removal keeps the learner');
            DT::same('Manual', $two['learner_source']);
            DT::same('This removal was already decided.', $sync->decide($firm, (int) $held[0]['id'], false, 0));

            $fake->people[$held[2]['directory_id']]['deleted'] = false;
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(0, $s['held'] + $s['removed'], 'rejected learner is not proposed again');
            DT::same(0, self::changes($cid, 'Remove', 'Held'), 'a held learner back in the directory closes the hold');
            DT::same('Active', self::learner($firm, $client_id, $held[2]['directory_id'])['learner_status']);
        }

        public static function manual_and_excluded(string $provider): void
        {
            list($firm, $client_id, $cid, , $fake, $sync, $tag) = self::setup($provider);
            $learners = new TrainingLearnersModel();
            $mine = self::person($tag, 'manual');
            list($error, $manual_id) = $learners->save_learner($firm, $client_id, 0, array(
                'first_name' => 'Manual',
                'last_name' => 'Person',
                'email' => $mine['email'],
                'department' => '',
                'job_title' => '',
                'manager_learner_id' => 0,
                'is_manager' => false
            ), 'CSV', 0);
            DT::same('', $error);
            $fake->people[$mine['id']] = $mine;
            $svc = self::person($tag, 'svc-backup');
            $guest = self::person($tag, 'guest', array('guest' => true));
            $shared = self::person($tag, 'shared', array('enabled' => false));
            $noreply = self::person($tag, 'noreply');
            $listed = self::person($tag, 'listed');
            $domain = self::person($tag, 'vendor', array('email' => 'vendor.'.$tag.'@contractor.example.com'));
            foreach (array($svc, $guest, $shared, $noreply, $listed, $domain) as $p) {
                $fake->people[$p['id']] = $p;
            }
            $db = self::db();
            $db->update('training_directory_connections', array('excluded_ids' => json_encode(array('ids' => array(strtolower($listed['id'])), 'patterns' => array('*@contractor.example.com')))), 'id = :id', array('id' => $cid));

            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(0, $s['added'], 'service, guest, disabled and excluded accounts are not added');
            DT::same(1, $s['linked']);
            $linked = self::one('SELECT * FROM training_learners WHERE id = :id', array('id' => $manual_id));
            DT::same($mine['id'], $linked['directory_id'], 'linked by email');
            DT::same('CSV', $linked['learner_source']);

            $fake->people[$mine['id']]['deleted'] = true;
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(0, $s['removed'] + $s['held']);
            DT::same('Active', self::one('SELECT learner_status FROM training_learners WHERE id = :id', array('id' => $manual_id))['learner_status'], 'manual learner never removed');
        }

        public static function groups_mode(string $provider): void
        {
            list($firm, $client_id, $cid, , $fake, $sync, $tag) = self::setup($provider);
            foreach (array('g1', 'g2', 'g3', 'g4') as $k) {
                $p = self::person($tag, $k);
                $fake->people[$p['id']] = $p;
            }
            $fake->groups['grp-'.$tag] = array('name' => 'Finance Team', 'members' => array('dir-'.$tag.'-g1', 'dir-'.$tag.'-g3'));
            $fake->groups['grp-other-'.$tag] = array('name' => 'All Staff', 'members' => array());

            list($error, $groups) = $sync->groups($firm, $cid);
            DT::same('', $error);
            DT::same(array('All Staff', 'Finance Team'), array_column($groups, 'name'));

            self::db()->update('training_directory_connections', array('include_mode' => 'Groups', 'include_groups' => json_encode(array(array('id' => 'grp-'.$tag, 'name' => 'Finance Team')))), 'id = :id', array('id' => $cid));
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::true($ok, $message);
            DT::same(2, $s['added']);
            DT::true(self::learner($firm, $client_id, 'dir-'.$tag.'-g2') === null, 'not in group, not added');

            $fake->groups['grp-'.$tag]['members'] = array('dir-'.$tag.'-g1');
            list($ok, $message, $s) = $sync->run($firm, $cid, 0);
            DT::same(1, $s['removed'], 'left the group, removed');
            DT::same('Removed', self::learner($firm, $client_id, 'dir-'.$tag.'-g3')['learner_status']);
        }
    }
}

return array(

    'microsoft consent link and tenant check' => function () {
        $url = TrainingDirectoryMicrosoft::consent_url('Contoso.onmicrosoft.com', 'abc-123', 'state1', 'https://app.example.com/training/directory');
        DT::same('https://login.microsoftonline.com/contoso.onmicrosoft.com/adminconsent?client_id=abc-123&state=state1&redirect_uri=https%3A%2F%2Fapp.example.com%2Ftraining%2Fdirectory', $url);
        DT::true(strpos(TrainingDirectoryMicrosoft::consent_url('bad tenant/', 'a', 's', 'https://x'), '/common/adminconsent') !== false);
        DT::true(TrainingDirectoryMicrosoft::valid_tenant('72f988bf-86f1-41af-91ab-2d7cd011db47'));
        DT::true(!TrainingDirectoryMicrosoft::valid_tenant('evil.com/../x'));
    },

    'exclusion list parsing and matching' => function () {
        list($error, $ids, $patterns) = TrainingDirectoryModel::parse_exclusions("ABC-123\n*@contractor.example.com\n@vendor.example.com\nsvc-*\n");
        DT::same('', $error);
        DT::same(array('abc-123'), $ids);
        $ex = array('ids' => $ids, 'patterns' => $patterns);
        DT::true(TrainingDirectoryModel::is_excluded($ex, 'ABC-123', 'x@y.com'));
        DT::true(TrainingDirectoryModel::is_excluded($ex, 'z', 'pat@vendor.example.com'));
        DT::true(TrainingDirectoryModel::is_excluded($ex, 'z', 'svc-print@a.com'));
        DT::true(!TrainingDirectoryModel::is_excluded($ex, 'z', 'pat@example.com'));
        list($error) = TrainingDirectoryModel::parse_exclusions('<script>');
        DT::true($error !== '');
    },

    'normalizes users and spots guests and service accounts' => function () {
        $u = TrainingDirectoryMicrosoft::normalize(array('id' => '1', 'displayName' => 'Pat Lee', 'userPrincipalName' => 'pat_ext#EXT#@t.onmicrosoft.com', 'accountEnabled' => true));
        DT::true($u['guest']);
        DT::same('Pat', $u['first_name']);
        $u = TrainingDirectoryMicrosoft::normalize(array('id' => '2', 'givenName' => 'A', 'surname' => 'B', 'mail' => 'Sync_SRV01@t.com', 'accountEnabled' => true));
        DT::true($u['service']);
        $g = TrainingDirectoryGoogle::normalize(array('id' => '3', 'primaryEmail' => 'x@y.com', 'name' => array('fullName' => 'Xi Yu'), 'archived' => true));
        DT::true(!$g['enabled']);
    },

    'throttling waits for Retry-After then continues' => function () {
        $fake = new DirectoryFakeTransport('Microsoft');
        $fake->throttle_next = 2;
        $fake->people['a'] = array('id' => 'a', 'first' => 'A', 'last' => 'B', 'email' => 'a@b.com', 'dept' => '', 'title' => '', 'enabled' => true, 'guest' => false);
        $ms = new TrainingDirectoryMicrosoft($fake, 'contoso.onmicrosoft.com', 'id', 'secret');
        $users = $ms->users();
        DT::same(1, count($users));
        DT::same(array(3, 3), $fake->pauses);
        $fake->throttle_next = 10;
        $threw = false;
        try {
            $ms->users();
        } catch (TrainingDirectoryError $e) {
            $threw = true;
        }
        DT::true($threw, 'gives up after bounded retries');
        DT::true(count($fake->pauses) <= 2 + TrainingDirectoryProvider::MAX_ATTEMPTS);
    },

    'google token request is a signed JWT for the admin' => function () {
        $fake = new DirectoryFakeTransport('Google');
        $key = DirectoryTestKit::google_key();
        $fake->public_key = $key['public'];
        $g = new TrainingDirectoryGoogle($fake, $key, 'admin@customer.example.com');
        $g->check();
        DT::same('admin@customer.example.com', $fake->jwt_claims['sub']);
        DT::same('https://oauth2.googleapis.com/token', $fake->jwt_claims['aud']);
        DT::same(implode(' ', TrainingDirectoryGoogle::SCOPES), $fake->jwt_claims['scope']);
        DT::true($fake->jwt_claims['exp'] - $fake->jwt_claims['iat'] <= 3600);
    },

    'check connection: approved and not yet approved' => function () {
        if (!TrainingTestKit::db_ready('directory check')) {
            return;
        }
        try {
            DirectoryTestKit::check_connection();
        } finally {
            DirectoryTestKit::cleanup();
        }
    },

    'directory approval binds the tenant: state, refusal, change clears it' => function () {
        DirectoryTestKit::scenario('tenant_binding', 'Microsoft');
    },

    'one live connection per directory across firms; google admin domain' => function () {
        DirectoryTestKit::scenario('tenant_unique', 'Google');
    },

    'microsoft: add, change, disable, delete, return' => function () {
        DirectoryTestKit::scenario('lifecycle', 'Microsoft');
    },

    'google: add, change, disable, delete, return' => function () {
        DirectoryTestKit::scenario('lifecycle', 'Google');
    },

    'microsoft: three pages' => function () {
        DirectoryTestKit::scenario('paging', 'Microsoft');
    },

    'google: three pages' => function () {
        DirectoryTestKit::scenario('paging', 'Google');
    },

    'microsoft: expired token, refresh once, refresh failure changes nothing' => function () {
        DirectoryTestKit::scenario('expired_token', 'Microsoft');
    },

    'google: expired token, refresh once, refresh failure changes nothing' => function () {
        DirectoryTestKit::scenario('expired_token', 'Google');
    },

    'microsoft: failed page mid-sync removes nobody' => function () {
        DirectoryTestKit::scenario('failed_mid_paging', 'Microsoft');
    },

    'google: failed page mid-sync removes nobody' => function () {
        DirectoryTestKit::scenario('failed_mid_paging', 'Google');
    },

    'microsoft: removals over the limit are held, approve and reject' => function () {
        DirectoryTestKit::scenario('held', 'Microsoft');
    },

    'google: removals over the limit are held, approve and reject' => function () {
        DirectoryTestKit::scenario('held', 'Google');
    },

    'microsoft: manual learner linked never removed; service and guest excluded' => function () {
        DirectoryTestKit::scenario('manual_and_excluded', 'Microsoft');
    },

    'google: manual learner linked never removed; service and guest excluded' => function () {
        DirectoryTestKit::scenario('manual_and_excluded', 'Google');
    },

    'microsoft: groups mode' => function () {
        DirectoryTestKit::scenario('groups_mode', 'Microsoft');
    },

    'google: groups mode' => function () {
        DirectoryTestKit::scenario('groups_mode', 'Google');
    }
);
