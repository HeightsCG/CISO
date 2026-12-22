<?php
/**
 * Google Workspace reader over the Admin SDK Directory API with a service
 * account and domain-wide delegation. The service account signs an RS256 JWT
 * (openssl_sign) acting as the customer admin email the firm enters. Scopes:
 * admin.directory.user.readonly and admin.directory.group.readonly. Read only.
 */
class TrainingDirectoryGoogle extends TrainingDirectoryProvider
{
    const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    const API = 'https://admin.googleapis.com/admin/directory/v1';

    const SCOPES = array(
        'https://www.googleapis.com/auth/admin.directory.user.readonly',
        'https://www.googleapis.com/auth/admin.directory.group.readonly'
    );

    const USER_PAGE = 500;

    const GROUP_PAGE = 200;

    private $key;

    private $admin_email;

    public function __construct(TrainingDirectoryTransport $transport, array $key, string $admin_email, string $cached_token = '', int $cached_expires_at = 0)
    {
        parent::__construct($transport, $cached_token, $cached_expires_at);
        $this->key = $key;
        $this->admin_email = $admin_email;
    }

    public function provider_name(): string
    {
        return 'Google';
    }

    /** The service account key file as array(client_email, private_key, client_id), or null when unusable. */
    public static function load_key_file(string $path)
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (!is_array($data) || empty($data['client_email']) || empty($data['private_key']) || empty($data['client_id'])) {
            return null;
        }

        return array(
            'client_email' => (string) $data['client_email'],
            'private_key' => (string) $data['private_key'],
            'client_id' => (string) $data['client_id']
        );
    }

    private static function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** The signed assertion for the token request. */
    public function assertion(int $now): string
    {
        $header = self::b64url(json_encode(array(
            'alg' => 'RS256',
            'typ' => 'JWT'
        )));
        $claims = self::b64url(json_encode(array(
            'iss' => $this->key['client_email'],
            'scope' => implode(' ', self::SCOPES),
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
            'sub' => $this->admin_email
        )));
        $private = openssl_pkey_get_private($this->key['private_key']);

        if ($private === false) {
            throw new TrainingDirectoryError('The Google service account key cannot be read.');
        }

        $signature = '';

        if (!openssl_sign($header.'.'.$claims, $signature, $private, OPENSSL_ALGO_SHA256)) {
            throw new TrainingDirectoryError('The Google sign-in request could not be signed.');
        }

        return $header.'.'.$claims.'.'.self::b64url($signature);
    }

    protected function request_token(): array
    {
        if (!filter_var($this->admin_email, FILTER_VALIDATE_EMAIL)) {
            throw new TrainingDirectoryError('Enter the client admin email that Google access acts as.');
        }

        list($status, $data) = $this->post_form(self::TOKEN_URL, array(
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->assertion(time())
        ));

        if ($status === 200 && !empty($data['access_token'])) {
            return array(
                (string) $data['access_token'],
                (int) ($data['expires_in'] ?? 3600)
            );
        }

        $error = (string) ($data['error'] ?? '');

        if ($error === 'unauthorized_client') {
            throw new TrainingDirectoryError('The client has not authorized the Client ID and scopes under Domain Wide Delegation yet (changes can take up to 24 hours).');
        }

        if ($error === 'invalid_grant') {
            throw new TrainingDirectoryError('Google refused the sign-in. Check the client admin email and the server clock.');
        }

        throw new TrainingDirectoryError('Google did not issue an access token (HTTP '.$status.').');
    }

    public function users(): array
    {
        $base = self::API.'/users?customer=my_customer&projection=basic&maxResults='.self::USER_PAGE;

        return $this->all_pages($base, function (array $page) use ($base) {
            $out = array();
            foreach (($page['users'] ?? array()) as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $out[] = self::normalize($row);
                }
            }
            $next = (string) ($page['nextPageToken'] ?? '');
            return array(
                $out,
                $next === '' ? '' : $base.'&pageToken='.rawurlencode($next)
            );
        });
    }

    public function groups(): array
    {
        $base = self::API.'/groups?customer=my_customer&maxResults='.self::GROUP_PAGE;
        $groups = $this->all_pages($base, function (array $page) use ($base) {
            $out = array();
            foreach (($page['groups'] ?? array()) as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $out[] = array(
                        'id' => (string) $row['id'],
                        'name' => (string) ($row['name'] ?? $row['email'] ?? $row['id'])
                    );
                }
            }
            $next = (string) ($page['nextPageToken'] ?? '');
            return array(
                $out,
                $next === '' ? '' : $base.'&pageToken='.rawurlencode($next)
            );
        });
        usort($groups, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });

        return $groups;
    }

    public function group_member_ids(string $group_id): array
    {
        $base = self::API.'/groups/'.rawurlencode($group_id).'/members?includeDerivedMembership=true&maxResults='.self::GROUP_PAGE;

        return $this->all_pages($base, function (array $page) use ($base) {
            $out = array();
            foreach (($page['members'] ?? array()) as $row) {
                if (is_array($row) && !empty($row['id']) && strtoupper((string) ($row['type'] ?? 'USER')) === 'USER') {
                    $out[] = (string) $row['id'];
                }
            }
            $next = (string) ($page['nextPageToken'] ?? '');
            return array(
                $out,
                $next === '' ? '' : $base.'&pageToken='.rawurlencode($next)
            );
        });
    }

    protected function probe(): void
    {
        $this->get_json(self::API.'/users?customer=my_customer&maxResults=1');
    }

    public static function normalize(array $row): array
    {
        $name = is_array($row['name'] ?? null) ? $row['name'] : array();
        $first = trim((string) ($name['givenName'] ?? ''));
        $last = trim((string) ($name['familyName'] ?? ''));

        if ($first === '' || $last === '') {
            list($split_first, $split_last) = self::split_name((string) ($name['fullName'] ?? ''));
            $first = $first !== '' ? $first : $split_first;
            $last = $last !== '' ? $last : $split_last;
        }

        $department = '';
        $title = '';
        $orgs = is_array($row['organizations'] ?? null) ? $row['organizations'] : array();

        foreach ($orgs as $org) {
            if (!is_array($org)) {
                continue;
            }
            if ($department === '' || !empty($org['primary'])) {
                $department = trim((string) ($org['department'] ?? $department));
                $title = trim((string) ($org['title'] ?? $title));
            }
            if (!empty($org['primary'])) {
                break;
            }
        }

        $email = strtolower(trim((string) ($row['primaryEmail'] ?? '')));

        return array(
            'id' => (string) $row['id'],
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'department' => $department,
            'job_title' => $title,
            'enabled' => empty($row['suspended']) && empty($row['archived']) && empty($row['deletionTime']),
            'guest' => !empty($row['isGuestUser']),
            'service' => self::looks_like_service($email)
        );
    }
}
