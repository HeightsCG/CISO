<?php
/**
 * Google Workspace reader over the Admin SDK Directory API. The client's
 * administrator signs in at Google and approves reading users
 * (admin.directory.user.readonly). Read only.
 */
class TrainingDirectoryGoogle extends TrainingDirectoryProvider
{
    const LOGIN = 'https://accounts.google.com/o/oauth2/v2/auth';

    const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    const API = 'https://admin.googleapis.com/admin/directory/v1';

    const SCOPE = 'openid email https://www.googleapis.com/auth/admin.directory.user.readonly';

    const USER_PAGE = 500;

    public function provider_name(): string
    {
        return 'Google';
    }

    /** Google's own sign-in page. */
    public static function sign_in_url(string $client_id, string $state, string $redirect_uri): string
    {
        return self::LOGIN.'?'.http_build_query(array(
            'client_id' => $client_id,
            'response_type' => 'code',
            'redirect_uri' => $redirect_uri,
            'scope' => self::SCOPE,
            'state' => $state,
            'access_type' => 'offline',
            'prompt' => 'select_account consent'
        ), '', '&', PHP_QUERY_RFC3986);
    }

    protected function token_url(): string
    {
        return self::TOKEN_URL;
    }

    protected function account(array $claims): array
    {
        $domain = strtolower((string) ($claims['hd'] ?? ''));

        if ($domain === '') {
            throw new TrainingDirectoryError('Sign in with a Google Workspace account, not a personal Google account.');
        }

        return array(
            $domain,
            $domain,
            strtolower((string) ($claims['email'] ?? ''))
        );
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

        $email = strtolower(trim((string) ($row['primaryEmail'] ?? '')));

        return array(
            'id' => (string) $row['id'],
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'enabled' => empty($row['suspended']) && empty($row['archived']) && empty($row['deletionTime']),
            'guest' => !empty($row['isGuestUser']),
            'service' => self::looks_like_service($email)
        );
    }
}
