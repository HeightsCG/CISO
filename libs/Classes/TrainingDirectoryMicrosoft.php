<?php
/**
 * Microsoft 365 reader over Microsoft Graph v1.0 with app-only (client
 * credentials) access. Application permissions: User.Read.All and
 * GroupMember.Read.All, approved by the client's administrator through the
 * admin consent link. Read only.
 */
class TrainingDirectoryMicrosoft extends TrainingDirectoryProvider
{
    const LOGIN = 'https://login.microsoftonline.com/';

    const GRAPH = 'https://graph.microsoft.com/v1.0';

    const SCOPE = 'https://graph.microsoft.com/.default';

    const PERMISSIONS = array(
        'User.Read.All',
        'GroupMember.Read.All'
    );

    const USER_FIELDS = 'id,displayName,givenName,surname,mail,userPrincipalName,department,jobTitle,accountEnabled,userType,employeeType';

    const PAGE_SIZE = 999;

    /** Token endpoint error codes and what they mean to the firm. */
    const TOKEN_ERRORS = array(
        700016 => 'The client has not approved access yet, or removed it. Send their administrator the approval link.',
        65001 => 'The client has not approved access yet. Send their administrator the approval link.',
        90002 => 'No Microsoft tenant was found for this tenant ID or domain.',
        7000215 => 'The app secret in app.ini is not valid.',
        7000222 => 'The app secret in app.ini has expired. Create a new one in Entra and update app.ini.',
        500014 => 'The client has disabled this app in their tenant.',
        7000112 => 'This app is disabled.'
    );

    private $tenant;

    private $client_id;

    private $client_secret;

    public function __construct(TrainingDirectoryTransport $transport, string $tenant, string $client_id, string $client_secret, string $cached_token = '', int $cached_expires_at = 0)
    {
        parent::__construct($transport, $cached_token, $cached_expires_at);
        $this->tenant = $tenant;
        $this->client_id = $client_id;
        $this->client_secret = $client_secret;
    }

    public function provider_name(): string
    {
        return 'Microsoft';
    }

    /** A tenant GUID or a domain name such as contoso.onmicrosoft.com. */
    public static function valid_tenant(string $tenant): bool
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $tenant)) {
            return true;
        }

        return strlen($tenant) <= 253 && preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $tenant) === 1;
    }

    /** The link the client's administrator opens to approve the app for their tenant. */
    public static function consent_url(string $tenant, string $client_id, string $state, string $redirect_uri): string
    {
        $tenant = self::valid_tenant($tenant) ? strtolower($tenant) : 'common';

        return self::LOGIN.rawurlencode($tenant).'/adminconsent?'.http_build_query(array(
            'client_id' => $client_id,
            'state' => $state,
            'redirect_uri' => $redirect_uri
        ), '', '&', PHP_QUERY_RFC3986);
    }

    protected function request_token(): array
    {
        if (!self::valid_tenant($this->tenant)) {
            throw new TrainingDirectoryError('Enter the client tenant ID or domain.');
        }

        list($status, $data) = $this->post_form(self::LOGIN.rawurlencode(strtolower($this->tenant)).'/oauth2/v2.0/token', array(
            'client_id' => $this->client_id,
            'scope' => self::SCOPE,
            'client_secret' => $this->client_secret,
            'grant_type' => 'client_credentials'
        ));

        if ($status === 200 && !empty($data['access_token'])) {
            return array(
                (string) $data['access_token'],
                (int) ($data['expires_in'] ?? 3599)
            );
        }

        $codes = is_array($data['error_codes'] ?? null) ? array_map('intval', $data['error_codes']) : array();

        foreach ($codes as $code) {
            if (isset(self::TOKEN_ERRORS[$code])) {
                throw new TrainingDirectoryError(self::TOKEN_ERRORS[$code].' (AADSTS'.$code.')');
            }
        }

        $suffix = count($codes) > 0 ? ' (AADSTS'.$codes[0].')' : ' (HTTP '.$status.')';

        throw new TrainingDirectoryError('Microsoft did not issue an access token.'.$suffix);
    }

    public function users(): array
    {
        $url = self::GRAPH.'/users?$select='.self::USER_FIELDS.'&$top='.self::PAGE_SIZE;

        return $this->all_pages($url, function (array $page) {
            $out = array();
            foreach (($page['value'] ?? array()) as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $out[] = self::normalize($row);
                }
            }
            return array(
                $out,
                (string) ($page['@odata.nextLink'] ?? '')
            );
        });
    }

    public function groups(): array
    {
        $url = self::GRAPH.'/groups?$select=id,displayName&$top='.self::PAGE_SIZE;
        $groups = $this->all_pages($url, function (array $page) {
            $out = array();
            foreach (($page['value'] ?? array()) as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $out[] = array(
                        'id' => (string) $row['id'],
                        'name' => (string) ($row['displayName'] ?? $row['id'])
                    );
                }
            }
            return array(
                $out,
                (string) ($page['@odata.nextLink'] ?? '')
            );
        });
        usort($groups, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });

        return $groups;
    }

    public function group_member_ids(string $group_id): array
    {
        $url = self::GRAPH.'/groups/'.rawurlencode($group_id).'/transitiveMembers/microsoft.graph.user?$select=id&$top='.self::PAGE_SIZE.'&$count=true';

        return $this->all_pages($url, function (array $page) {
            $out = array();
            foreach (($page['value'] ?? array()) as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $out[] = (string) $row['id'];
                }
            }
            return array(
                $out,
                (string) ($page['@odata.nextLink'] ?? '')
            );
        }, array(
            'ConsistencyLevel' => 'eventual'
        ));
    }

    protected function probe(): void
    {
        $this->get_json(self::GRAPH.'/users?$select=id&$top=1');
    }

    public static function normalize(array $row): array
    {
        $email = trim((string) ($row['mail'] ?? ''));
        $upn = trim((string) ($row['userPrincipalName'] ?? ''));

        if ($email === '') {
            $email = $upn;
        }

        $first = trim((string) ($row['givenName'] ?? ''));
        $last = trim((string) ($row['surname'] ?? ''));

        if ($first === '' || $last === '') {
            list($split_first, $split_last) = self::split_name((string) ($row['displayName'] ?? ''));
            $first = $first !== '' ? $first : $split_first;
            $last = $last !== '' ? $last : $split_last;
        }

        $employee_type = (string) ($row['employeeType'] ?? '');
        $service = self::looks_like_service($email) || self::looks_like_service($upn)
            || preg_match('/\b(service|shared|resource|room|equipment|system)\b/i', $employee_type) === 1;

        return array(
            'id' => (string) $row['id'],
            'first_name' => $first,
            'last_name' => $last,
            'email' => strtolower($email),
            'department' => trim((string) ($row['department'] ?? '')),
            'job_title' => trim((string) ($row['jobTitle'] ?? '')),
            'enabled' => !array_key_exists('accountEnabled', $row) || $row['accountEnabled'] !== false,
            'guest' => strcasecmp((string) ($row['userType'] ?? 'Member'), 'Guest') === 0 || stripos($upn, '#EXT#') !== false,
            'service' => $service
        );
    }
}
