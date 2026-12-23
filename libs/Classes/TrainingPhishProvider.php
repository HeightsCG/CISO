<?php
/**
 * Injects a composed phishing email straight into a target's mailbox through
 * the client's directory connection, so it never passes through Postmark (which
 * bans simulated phishing).
 *
 *   Microsoft: Graph POST /users/{email}/mailFolders/inbox/messages
 *   Google:    Gmail users.messages.insert into the user's INBOX
 *
 * Both need scopes the read-only directory connection does not yet hold
 * (Microsoft app-only Mail.ReadWrite / Mail-Advanced.ReadWrite; Google
 * gmail.insert via a domain-wide-delegation service account). Until those are
 * registered and ENABLED is turned on, inject() builds the exact request body
 * (so it can be reviewed) and returns a clear "not enabled" error rather than
 * pretending to deliver. deliver() in TrainingPhishMailer only reaches here in
 * production with training_phish_live = 1, so nothing is injected anywhere else.
 */
class TrainingPhishProvider
{
    /** Turn on only once the broader mailbox scopes are registered and verified live. */
    const ENABLED = false;

    const GRAPH = 'https://graph.microsoft.com/v1.0';

    const GMAIL = 'https://gmail.googleapis.com/gmail/v1';

    /** Returns array(delivered, error). */
    public static function inject($connection, array $campaign, array $target, string $subject, string $body): array
    {
        $provider = (string) ($connection['provider'] ?? '');
        $to = (string) $target['email'];

        if ($provider === 'Microsoft') {
            $payload = self::graph_message($campaign, $to, $subject, $body);
        } elseif ($provider === 'Google') {
            $payload = self::gmail_message($campaign, $to, $subject, $body);
        } else {
            return array(false, 'This client has no mailbox connection to deliver through.');
        }

        if (!self::ENABLED) {
            return array(false, 'Mailbox injection is not enabled on this site yet.');
        }

        return self::send($provider, $connection, $to, $payload);
    }

    /** The injection endpoint for a provider and recipient. */
    public static function endpoint(string $provider, string $to): string
    {
        return $provider === 'Microsoft'
            ? self::GRAPH.'/users/'.rawurlencode($to).'/mailFolders/inbox/messages'
            : self::GMAIL.'/users/'.rawurlencode($to).'/messages/import';
    }

    /** The Graph message body that drops the mail straight into the inbox. */
    public static function graph_message(array $campaign, string $to, string $subject, string $body): array
    {
        return array(
            'subject' => $subject,
            'body' => array(
                'contentType' => 'HTML',
                'content' => $body
            ),
            'from' => array(
                'emailAddress' => array(
                    'address' => (string) $campaign['sender_email'],
                    'name' => (string) $campaign['sender_name']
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

    /** The Gmail insert body: a base64url RFC 822 message placed in the inbox. */
    public static function gmail_message(array $campaign, string $to, string $subject, string $body): array
    {
        $from = (string) $campaign['sender_name'] !== ''
            ? '"'.str_replace('"', '', (string) $campaign['sender_name']).'" <'.(string) $campaign['sender_email'].'>'
            : (string) $campaign['sender_email'];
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
            'raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '='),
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

    /**
     * The one place to finish once the broader mailbox scopes are registered and
     * verified live: mint an app-only bearer token for the provider, POST $payload
     * to self::endpoint($provider, $to), and return array(true, '') on a 2xx. Until
     * then it is unreachable (ENABLED is false) and reports the work left to do.
     */
    private static function send(string $provider, array $connection, string $to, array $payload): array
    {
        return array(false, 'Mailbox injection for '.$provider.' is not finished on this site yet.');
    }
}
