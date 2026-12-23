<?php
/**
 * Microsoft 365 reader over Microsoft Graph v1.0. The client's administrator
 * signs in at Microsoft and approves reading users (delegated User.Read.All).
 * Read only.
 */
class TrainingDirectoryMicrosoft extends TrainingDirectoryProvider
{
    const LOGIN = 'https://login.microsoftonline.com/organizations/oauth2/v2.0/';

    const GRAPH = 'https://graph.microsoft.com/v1.0';

    const SCOPE = 'openid profile email offline_access https://graph.microsoft.com/User.Read.All';

    const USER_FIELDS = 'id,displayName,givenName,surname,mail,userPrincipalName,accountEnabled,userType,employeeType';

    const PAGE_SIZE = 999;

    public function provider_name(): string
    {
        return 'Microsoft';
    }

    /** Microsoft's own sign-in page. */
    public static function sign_in_url(string $client_id, string $state, string $redirect_uri): string
    {
        return self::LOGIN.'authorize?'.http_build_query(array(
            'client_id' => $client_id,
            'response_type' => 'code',
            'response_mode' => 'query',
            'redirect_uri' => $redirect_uri,
            'scope' => self::SCOPE,
            'state' => $state,
            'prompt' => 'select_account'
        ), '', '&', PHP_QUERY_RFC3986);
    }

    protected function token_url(): string
    {
        return self::LOGIN.'token';
    }

    protected function account(array $claims): array
    {
        $tenant = strtolower((string) ($claims['tid'] ?? ''));

        if (!TrainingDirectoryModel::is_guid($tenant)) {
            throw new TrainingDirectoryError('Sign in with a Microsoft 365 work account.');
        }

        $email = strtolower((string) ($claims['preferred_username'] ?? ($claims['email'] ?? '')));

        return array(
            $tenant,
            substr((string) strrchr($email, '@'), 1),
            $email
        );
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
            'enabled' => !array_key_exists('accountEnabled', $row) || $row['accountEnabled'] !== false,
            'guest' => strcasecmp((string) ($row['userType'] ?? 'Member'), 'Guest') === 0 || stripos($upn, '#EXT#') !== false,
            'service' => $service
        );
    }
}
