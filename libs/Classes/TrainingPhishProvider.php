<?php
/**
 * Injects a composed phishing email straight into a target's mailbox through
 * the client's directory connection, so it never passes through Postmark (which
 * bans simulated phishing).
 *
 *   Microsoft: an app-only token (client credentials, the connection's tenant)
 *              then Graph POST /users/{email}/mailFolders/inbox/messages.
 *   Google:    a service-account token that impersonates the recipient
 *              (domain-wide delegation) then Gmail users.messages.insert, which
 *              drops the message into the inbox like IMAP APPEND without sending.
 *
 * These need scopes the read-only directory sign-in does not hold: Microsoft
 * app-only Mail.ReadWrite (admin-consented on the app); Google gmail.insert on
 * a service account the client's admin authorizes for domain-wide delegation,
 * its key in app.ini as training_google_service_account. A provider that still
 * lacks that consent or key returns a clear error per recipient rather than
 * sending. deliver() in TrainingPhishMailer reaches here only in production —
 * the same as the monthly training email — so nothing is injected anywhere else.
 */
class TrainingPhishProvider
{
    const GRAPH = 'https://graph.microsoft.com/v1.0';

    const GMAIL = 'https://gmail.googleapis.com/gmail/v1';

    const MS_LOGIN = 'https://login.microsoftonline.com/';

    const GRAPH_SCOPE = 'https://graph.microsoft.com/.default';

    const GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token';

    const GMAIL_SCOPE = 'https://www.googleapis.com/auth/gmail.insert';

    /** Composes nothing: the subject and body arrive built. Returns array(delivered, error). */
    public static function inject($connection, array $test, array $target, string $subject, string $body): array
    {
        return self::dispatch($connection, $test, $target, $subject, $body, new TrainingDirectoryCurl());
    }

    /**
     * The whole delivery, with the transport passed in so tests can exercise it
     * without a real Microsoft or Google call. $service_account lets a test supply
     * a Google key in place of the one in app.ini. Returns array(delivered,
     * error): delivered is true only on a mailbox 2xx; error is '' then, and
     * otherwise a message safe to store and show, free of any token.
     */
    public static function dispatch($connection, array $test, array $target, string $subject, string $body, TrainingDirectoryTransport $transport, $service_account = null): array
    {
        $provider = (string) ($connection['provider'] ?? '');
        $to = strtolower(trim((string) $target['email']));

        if ($provider !== 'Microsoft' && $provider !== 'Google') {
            return array(false, 'This client has no mailbox connection to deliver through.');
        }

        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return array(false, 'This recipient has no usable email address.');
        }

        try {
            if ($provider === 'Microsoft') {
                $token = self::microsoft_token($connection, $transport);
                $payload = self::graph_message($test, $to, $subject, $body);
            } else {
                $token = self::google_token($to, self::service_account($service_account), $transport);
                $payload = self::gmail_message($test, $to, $subject, $body);
            }

            return self::post_message($provider, $to, $token, $payload, $transport);
        } catch (TrainingDirectoryError $e) {
            return array(false, $e->getMessage());
        } catch (Throwable $e) {
            error_log('[training-phish] '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());

            return array(false, 'The test could not be delivered.');
        }
    }

    /** The injection endpoint for a provider and recipient. */
    public static function endpoint(string $provider, string $to): string
    {
        return $provider === 'Microsoft'
            ? self::GRAPH.'/users/'.rawurlencode($to).'/mailFolders/inbox/messages'
            : self::GMAIL.'/users/'.rawurlencode($to).'/messages';
    }

    /** The Graph message body that drops the mail straight into the inbox. */
    public static function graph_message(array $test, string $to, string $subject, string $body): array
    {
        return array(
            'subject' => $subject,
            'body' => array(
                'contentType' => 'HTML',
                'content' => $body
            ),
            'from' => array(
                'emailAddress' => array(
                    'address' => (string) $test['sender_email'],
                    'name' => (string) $test['sender_name']
                )
            ),
            'toRecipients' => array(
                array(
                    'emailAddress' => array(
                        'address' => $to
                    )
                )
            ),
            'isRead' => false
        );
    }

    /** The Gmail insert body: a base64url RFC 822 message placed unread in the inbox. */
    public static function gmail_message(array $test, string $to, string $subject, string $body): array
    {
        $from = (string) $test['sender_name'] !== ''
            ? '"'.str_replace('"', '', (string) $test['sender_name']).'" <'.(string) $test['sender_email'].'>'
            : (string) $test['sender_email'];
        $headers = array(
            'From: '.$from,
            'To: '.$to,
            'Subject: '.self::encode_header($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit'
        );
        $raw = implode("\r\n", $headers)."\r\n\r\n".$body;

        return array(
            'raw' => self::base64url($raw),
            'labelIds' => array('INBOX', 'UNREAD')
        );
    }

    private static function encode_header(string $text): string
    {
        if (preg_match('/[^\x20-\x7e]/', $text)) {
            return '=?UTF-8?B?'.base64_encode($text).'?=';
        }

        return $text;
    }

    /** An app-only Graph token for the connection's tenant (client-credentials grant). */
    private static function microsoft_token(array $connection, TrainingDirectoryTransport $transport): string
    {
        $tenant = strtolower(trim((string) ($connection['consented_tenant'] ?? '')));

        if (!TrainingDirectoryModel::is_guid($tenant)) {
            throw new TrainingDirectoryError("This client's Microsoft mailbox connection is not finished. Connect it again.");
        }

        list($client_id, $secret) = TrainingDirectorySync::credentials('Microsoft');

        if ($client_id === '' || $secret === '') {
            throw new TrainingDirectoryError('Microsoft is not set up for this site.');
        }

        return self::token_from(self::MS_LOGIN.rawurlencode($tenant).'/oauth2/v2.0/token', array(
            'grant_type' => 'client_credentials',
            'client_id' => $client_id,
            'client_secret' => $secret,
            'scope' => self::GRAPH_SCOPE
        ), 'Microsoft', $transport);
    }

    /** A Gmail token that impersonates the recipient through domain-wide delegation. */
    private static function google_token(string $to, array $service_account, TrainingDirectoryTransport $transport): string
    {
        $issuer = trim((string) ($service_account['client_email'] ?? ''));
        $key = (string) ($service_account['private_key'] ?? '');

        if ($issuer === '' || $key === '') {
            throw new TrainingDirectoryError('Google mailbox delivery is not set up on this site yet.');
        }

        $now = time();
        $assertion = self::jwt(array(
            'iss' => $issuer,
            'sub' => $to,
            'scope' => self::GMAIL_SCOPE,
            'aud' => self::GOOGLE_TOKEN,
            'iat' => $now,
            'exp' => $now + 3600
        ), $key);

        return self::token_from(self::GOOGLE_TOKEN, array(
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion
        ), 'Google', $transport);
    }

    /** The Google service-account key: the one a test supplies, else the one in app.ini. */
    private static function service_account($override): array
    {
        if (is_array($override)) {
            return $override;
        }

        $raw = trim((string) (Main::get_config()['global']['training_google_service_account'] ?? ''));

        if ($raw === '') {
            return array();
        }

        if ($raw[0] !== '{' && is_file($raw)) {
            $raw = (string) file_get_contents($raw);
        }

        $data = json_decode($raw, true);

        return is_array($data) ? $data : array();
    }

    /** Posts a token form and returns the access token, or throws a safe error. */
    private static function token_from(string $url, array $fields, string $name, TrainingDirectoryTransport $transport): string
    {
        $response = $transport->send('POST', $url, array(
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json'
        ), http_build_query($fields, '', '&', PHP_QUERY_RFC3986));
        $status = (int) $response['status'];
        $data = json_decode((string) $response['body'], true);
        $data = is_array($data) ? $data : array();

        if ($status === 200 && !empty($data['access_token'])) {
            return (string) $data['access_token'];
        }

        if ($status === 0) {
            throw new TrainingDirectoryError($name.' could not be reached to deliver the test.');
        }

        $error = (string) ($data['error'] ?? '');

        if ($error === 'invalid_client' || $error === 'unauthorized_client') {
            throw new TrainingDirectoryError('The '.$name.' app is not authorized to deliver mail yet. Approve the broader mailbox permissions.');
        }

        throw new TrainingDirectoryError($name.' did not grant mailbox access (HTTP '.$status.').');
    }

    /** Signs an RS256 JWT for the service-account grant. */
    private static function jwt(array $claims, string $private_key): string
    {
        $segments = self::base64url((string) json_encode(array('alg' => 'RS256', 'typ' => 'JWT')))
            .'.'.self::base64url((string) json_encode($claims));
        $signature = '';

        if (openssl_sign($segments, $signature, $private_key, OPENSSL_ALGO_SHA256) !== true) {
            throw new TrainingDirectoryError('The Google service account key for this site could not be used.');
        }

        return $segments.'.'.self::base64url($signature);
    }

    /** POSTs the composed message with the bearer token. Returns array(delivered, error). */
    private static function post_message(string $provider, string $to, string $token, array $payload, TrainingDirectoryTransport $transport): array
    {
        $response = $transport->send('POST', self::endpoint($provider, $to), array(
            'Authorization' => 'Bearer '.$token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        ), (string) json_encode($payload));
        $status = (int) $response['status'];

        if ($status >= 200 && $status <= 299) {
            return array(true, '');
        }

        if ($status === 0) {
            return array(false, $provider.' could not be reached to deliver the test.');
        }

        if ($status === 401 || $status === 403) {
            return array(false, 'The '.$provider.' connection is not allowed to deliver to this mailbox. Re-approve the broader permissions.');
        }

        if ($status === 404) {
            return array(false, $provider.' could not find this mailbox.');
        }

        return array(false, $provider.' rejected the message (HTTP '.$status.').');
    }

    private static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
