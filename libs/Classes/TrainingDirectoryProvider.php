<?php
/**
 * Shared request handling for the Microsoft and Google directory readers:
 * bearer token with a cached copy, one fresh token after a 401 (a second 401
 * fails the run), bounded waits on 429 and 503 using Retry-After, and page
 * following. Every failure is a TrainingDirectoryError whose message holds no
 * token, secret or response body.
 *
 * Access comes from a person signing in at Microsoft or Google: sign_in() trades
 * the returned code for tokens, and later runs use the refresh token it gave.
 *
 * Users come back normalized: id, first_name, last_name, email, enabled,
 * guest, service.
 */
abstract class TrainingDirectoryProvider
{
    const MAX_ATTEMPTS = 5;

    const MAX_WAIT = 120;

    const MAX_PAGES = 2000;

    const TOKEN_MARGIN = 120;

    /** Local parts that mark a mailbox as a service, system or shared account. */
    const SERVICE_PREFIXES = array(
        'noreply',
        'no-reply',
        'no_reply',
        'donotreply',
        'do-not-reply',
        'svc-',
        'svc_',
        'svc.',
        'service-',
        'service_',
        'service.',
        'serviceaccount',
        'mailer-daemon',
        'postmaster',
        'scanner',
        'printer',
        'sync_',
        'msol_'
    );

    protected $transport;

    protected $client_id;

    protected $client_secret;

    private $refresh_token;

    private $token = '';

    private $expires_at = 0;

    private $fetched = false;

    private $retried_auth = false;

    public function __construct(TrainingDirectoryTransport $transport, string $client_id, string $client_secret, string $refresh_token = '', string $cached_token = '', int $cached_expires_at = 0)
    {
        $this->transport = $transport;
        $this->client_id = $client_id;
        $this->client_secret = $client_secret;
        $this->refresh_token = $refresh_token;

        if ($cached_token !== '' && $cached_expires_at > time() + self::TOKEN_MARGIN) {
            $this->token = $cached_token;
            $this->expires_at = $cached_expires_at;
        }
    }

    abstract public function provider_name(): string;

    abstract protected function token_url(): string;

    /** The organization behind a sign-in, from its identity claims: array(tenant, domain, email). Throws when it is not an organization account. */
    abstract protected function account(array $claims): array;

    /** Trades the code from the sign-in for tokens. Returns array(tenant, domain, email). */
    public function sign_in(string $code, string $redirect_uri): array
    {
        $data = $this->token_reply(array(
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirect_uri
        ));

        if ($this->refresh_token === '') {
            throw new TrainingDirectoryError($this->provider_name().' did not give lasting access. Connect again.');
        }

        $parts = explode('.', (string) ($data['id_token'] ?? ''));
        $claims = count($parts) === 3 ? json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true) : null;

        if (!is_array($claims) || (string) ($claims['aud'] ?? '') !== $this->client_id) {
            throw new TrainingDirectoryError($this->provider_name().' did not say who signed in. Connect again.');
        }

        $this->token = (string) $data['access_token'];
        $this->expires_at = time() + max(60, (int) ($data['expires_in'] ?? 3599));
        $this->fetched = true;

        return $this->account($claims);
    }

    /** The newest refresh token; a refresh may replace it. */
    public function refresh_token(): string
    {
        return (string) $this->refresh_token;
    }

    /** Asks for a new access token. Returns array(token, expires_in_seconds). */
    protected function request_token(): array
    {
        $data = $this->token_reply(array(
            'grant_type' => 'refresh_token',
            'refresh_token' => $this->refresh_token
        ));

        return array(
            (string) $data['access_token'],
            (int) ($data['expires_in'] ?? 3599)
        );
    }

    private function token_reply(array $fields): array
    {
        $fields['client_id'] = $this->client_id;
        $fields['client_secret'] = $this->client_secret;

        list($status, $data) = $this->post_form($this->token_url(), $fields);

        if ($status === 200 && !empty($data['access_token'])) {
            if (!empty($data['refresh_token'])) {
                $this->refresh_token = (string) $data['refresh_token'];
            }

            return $data;
        }

        $error = (string) ($data['error'] ?? '');

        if ($error === 'invalid_grant' || $error === 'interaction_required') {
            throw new TrainingDirectoryError($this->provider_name().' needs a new sign-in. Connect again.');
        }

        if ($error === 'invalid_client') {
            throw new TrainingDirectoryError('The '.$this->provider_name().' app secret for this site is wrong or has expired.');
        }

        throw new TrainingDirectoryError($this->provider_name().' did not allow access (HTTP '.$status.').');
    }

    /** Every user in the directory, normalized. */
    abstract public function users(): array;

    /** A one-user read that proves the token can list users. */
    abstract protected function probe(): void;

    /** Gets a new token and reads one user. Throws TrainingDirectoryError when either fails. */
    public function check(): void
    {
        $this->token = '';
        $this->expires_at = 0;
        $this->probe();
    }

    /** The token fetched during this run, to be cached: array(token, expires_at) or null. */
    public function fresh_token()
    {
        if (!$this->fetched || $this->token === '') {
            return null;
        }

        return array(
            $this->token,
            $this->expires_at
        );
    }

    public static function looks_like_service(string $email): bool
    {
        $local = strtolower((string) strstr($email, '@', true));

        if ($local === '') {
            return false;
        }

        foreach (self::SERVICE_PREFIXES as $prefix) {
            if (strpos($local, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }

    protected static function split_name(string $display): array
    {
        $display = trim(preg_replace('/\s+/', ' ', $display));

        if ($display === '') {
            return array('', '');
        }

        $parts = explode(' ', $display);

        if (count($parts) === 1) {
            return array($parts[0], $parts[0]);
        }

        $last = array_pop($parts);

        return array(implode(' ', $parts), $last);
    }

    private function token(): string
    {
        if ($this->token === '' || $this->expires_at <= time() + 30) {
            list($token, $expires_in) = $this->request_token();

            if (!is_string($token) || $token === '') {
                throw new TrainingDirectoryError('The directory did not return an access token.');
            }

            $this->token = $token;
            $this->expires_at = time() + max(60, (int) $expires_in);
            $this->fetched = true;
        }

        return $this->token;
    }

    /**
     * Sends with bounded retries on throttling. Returns the response array.
     * Throws when the directory cannot be reached or keeps throttling.
     */
    protected function send_retrying(string $method, string $url, array $headers, string $body): array
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $response = $this->transport->send($method, $url, $headers, $body);
            $status = (int) $response['status'];

            if ($status === 0) {
                throw new TrainingDirectoryError($this->provider_name().' could not be reached. Check the network and try again.');
            }

            if (!$this->is_throttled($status, (string) $response['body'])) {
                return $response;
            }

            if ($attempt === self::MAX_ATTEMPTS) {
                break;
            }

            $this->transport->pause($this->wait_seconds($response, $attempt));
        }

        throw new TrainingDirectoryError($this->provider_name().' is busy and asked us to slow down. Try again later.');
    }

    private function is_throttled(int $status, string $body): bool
    {
        if ($status === 429 || $status === 503 || $status === 504) {
            return true;
        }

        return $status === 403 && (stripos($body, 'rateLimitExceeded') !== false || stripos($body, 'quotaExceeded') !== false);
    }

    private function wait_seconds(array $response, int $attempt): int
    {
        $headers = is_array($response['headers'] ?? null) ? $response['headers'] : array();
        $retry_after = trim((string) ($headers['retry-after'] ?? ''));

        if ($retry_after !== '' && ctype_digit($retry_after)) {
            return max(1, min(self::MAX_WAIT, (int) $retry_after));
        }

        return min(self::MAX_WAIT, 2 ** ($attempt - 1));
    }

    /** A GET with the bearer token, decoded from JSON. One new token after a 401, then failure. */
    protected function get_json(string $url, array $headers = array()): array
    {
        while (true) {
            $sent = $headers;
            $sent['Authorization'] = 'Bearer '.$this->token();
            $sent['Accept'] = 'application/json';
            $response = $this->send_retrying('GET', $url, $sent, '');
            $status = (int) $response['status'];

            if ($status === 401) {
                if ($this->retried_auth) {
                    throw new TrainingDirectoryError($this->provider_name().' refused the access token again after a new one was issued. Check that access is still approved.');
                }
                $this->retried_auth = true;
                $this->token = '';
                $this->expires_at = 0;
                continue;
            }

            if ($status === 403) {
                throw new TrainingDirectoryError($this->provider_name().' did not let this account read the directory. Connect again with an administrator account.');
            }

            if ($status === 404) {
                throw new TrainingDirectoryError($this->provider_name().' could not find what was asked for (404).');
            }

            if ($status < 200 || $status > 299) {
                throw new TrainingDirectoryError($this->provider_name().' returned an error (HTTP '.$status.').');
            }

            $data = json_decode((string) $response['body'], true);

            if (!is_array($data)) {
                throw new TrainingDirectoryError($this->provider_name().' returned a reply that could not be read.');
            }

            return $data;
        }
    }

    /** Posts a form to a token endpoint. Returns array(status, decoded body or empty array). */
    protected function post_form(string $url, array $fields): array
    {
        $response = $this->send_retrying('POST', $url, array(
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json'
        ), http_build_query($fields, '', '&', PHP_QUERY_RFC3986));
        $data = json_decode((string) $response['body'], true);

        return array(
            (int) $response['status'],
            is_array($data) ? $data : array()
        );
    }

    /**
     * Follows pages from $url. $read(page) returns array(items, next_url or '').
     * Any failing page throws, so callers never see a partial list.
     */
    protected function all_pages(string $url, callable $read, array $headers = array()): array
    {
        $items = array();
        $pages = 0;
        $host = (string) parse_url($url, PHP_URL_HOST);

        while ($url !== '') {
            $pages++;

            if ($pages > self::MAX_PAGES) {
                throw new TrainingDirectoryError($this->provider_name().' returned more pages than expected.');
            }

            list($page_items, $next) = $read($this->get_json($url, $headers));

            foreach ($page_items as $item) {
                $items[] = $item;
            }

            if ($next !== '' && (strpos($next, 'https://') !== 0 || (string) parse_url($next, PHP_URL_HOST) !== $host)) {
                throw new TrainingDirectoryError($this->provider_name().' returned an unexpected next page address.');
            }

            $url = $next;
        }

        return $items;
    }
}
