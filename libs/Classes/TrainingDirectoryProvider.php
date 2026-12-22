<?php
/**
 * Shared request handling for the Microsoft and Google directory readers:
 * bearer token with a cached copy, one fresh token after a 401 (a second 401
 * fails the run), bounded waits on 429 and 503 using Retry-After, and page
 * following. Every failure is a TrainingDirectoryError whose message holds no
 * token, secret or response body.
 *
 * Users come back normalized: id, first_name, last_name, email, department,
 * job_title, enabled, guest, service.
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

    private $token = '';

    private $expires_at = 0;

    private $fetched = false;

    private $retried_auth = false;

    public function __construct(TrainingDirectoryTransport $transport, string $cached_token = '', int $cached_expires_at = 0)
    {
        $this->transport = $transport;

        if ($cached_token !== '' && $cached_expires_at > time() + self::TOKEN_MARGIN) {
            $this->token = $cached_token;
            $this->expires_at = $cached_expires_at;
        }
    }

    abstract public function provider_name(): string;

    /** Asks for a new access token. Returns array(token, expires_in_seconds). */
    abstract protected function request_token(): array;

    /** Every user in the directory, normalized. */
    abstract public function users(): array;

    /** Groups to choose from: array of array(id, name). */
    abstract public function groups(): array;

    /** Ids of users in the group, nested groups included. */
    abstract public function group_member_ids(string $group_id): array;

    /** A one-user read that proves the token can list users. */
    abstract protected function probe(): void;

    /** Gets a new token and reads one user. Throws TrainingDirectoryError when either fails. */
    public function check(): void
    {
        $this->token = '';
        $this->expires_at = 0;
        $this->probe();
    }

    /** The token fetched during this run, to be cached encrypted: array(token, expires_at) or null. */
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
                throw new TrainingDirectoryError($this->provider_name().' refused the request (403). Check that the read permissions are still approved.');
            }

            if ($status === 404) {
                throw new TrainingDirectoryError($this->provider_name().' could not find what was asked for (404). A chosen group may have been deleted.');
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
