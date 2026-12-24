<?php
/**
 * Mailbox injection (TrainingPhishProvider): token minting and the inbox POST,
 * driven through a fake transport so no Microsoft or Google service is called.
 * Delivery runs only in production, the same as the monthly training email;
 * off production the composed message is logged and nothing is injected.
 */

require_once __DIR__.'/lib/TrainingTestKit.php';

class RecordingPhishTransport implements TrainingDirectoryTransport
{
    public $calls = array();

    private $replies;

    public function __construct(array $replies)
    {
        $this->replies = $replies;
    }

    public function send(string $method, string $url, array $headers, string $body): array
    {
        $this->calls[] = array(
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body
        );
        $reply = array_shift($this->replies);

        return $reply === null ? array('status' => 500, 'headers' => array(), 'body' => '') : $reply;
    }

    public function pause(int $seconds): void
    {
    }
}

function phish_reply($status, $data = '')
{
    return array(
        'status' => $status,
        'headers' => array(),
        'body' => is_array($data) ? (string) json_encode($data) : (string) $data
    );
}

function phish_test_row()
{
    return array(
        'sender_email' => 'it-help@bank.example',
        'sender_name' => 'IT Service Desk',
        'email_subject' => 'unused here',
        'email_body' => 'unused here'
    );
}

return array(
    'Microsoft delivery mints an app-only token for the tenant and posts to the inbox' => function () {
        $tenant = '11111111-2222-3333-4444-555555555555';
        $transport = new RecordingPhishTransport(array(
            phish_reply(200, array('access_token' => 'ms-token', 'expires_in' => 3599)),
            phish_reply(202)
        ));

        list($ok, $error) = TrainingPhishProvider::dispatch(
            array('provider' => 'Microsoft', 'consented_tenant' => $tenant),
            phish_test_row(),
            array('email' => 'Alex@Client.Example', 'person_name' => 'Alex'),
            'Reset your password',
            '<p>Click here</p>',
            $transport
        );

        Assert::true($ok, 'delivered');
        Assert::same('', $error, 'no error on success');
        Assert::same(2, count($transport->calls), 'one token call, then one send');

        $token = $transport->calls[0];
        Assert::same('https://login.microsoftonline.com/'.$tenant.'/oauth2/v2.0/token', $token['url'], 'token goes to the tenant endpoint');
        parse_str($token['body'], $fields);
        Assert::same('client_credentials', $fields['grant_type'], 'client-credentials grant');
        Assert::same('https://graph.microsoft.com/.default', $fields['scope'], 'the .default scope');

        $post = $transport->calls[1];
        Assert::same('https://graph.microsoft.com/v1.0/users/alex%40client.example/mailFolders/inbox/messages', $post['url'], 'inbox endpoint with the lower-cased recipient');
        Assert::same('Bearer ms-token', $post['headers']['Authorization'], 'the app token authorizes the send');
        $payload = json_decode($post['body'], true);
        Assert::same('Reset your password', $payload['subject'], 'the subject is sent');
        Assert::same('it-help@bank.example', $payload['from']['emailAddress']['address'], 'the lure sender is kept');
        Assert::same('alex@client.example', $payload['toRecipients'][0]['emailAddress']['address'], 'addressed to the target');
    },

    'Google delivery signs a service-account JWT for the recipient and inserts the message' => function () {
        $resource = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));

        if ($resource === false) {
            return;
        }

        openssl_pkey_export($resource, $private_key);
        $public_key = openssl_pkey_get_details($resource)['key'];
        $service_account = array(
            'client_email' => 'phish@project.iam.gserviceaccount.com',
            'private_key' => $private_key
        );
        $transport = new RecordingPhishTransport(array(
            phish_reply(200, array('access_token' => 'google-token')),
            phish_reply(200, array('id' => 'inserted'))
        ));

        list($ok, $error) = TrainingPhishProvider::dispatch(
            array('provider' => 'Google'),
            phish_test_row(),
            array('email' => 'Robin@Client.Example', 'person_name' => 'Robin Lee'),
            'A file was shared with you',
            '<p>Open the file</p>',
            $transport,
            $service_account
        );

        Assert::true($ok, 'delivered');
        Assert::same('', $error, 'no error on success');

        $token = $transport->calls[0];
        Assert::same('https://oauth2.googleapis.com/token', $token['url'], 'the Google token endpoint');
        parse_str($token['body'], $fields);
        Assert::same('urn:ietf:params:oauth:grant-type:jwt-bearer', $fields['grant_type'], 'the JWT-bearer grant');

        $parts = explode('.', $fields['assertion']);
        Assert::same(3, count($parts), 'a signed JWT in three parts');
        $claims = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        Assert::same('phish@project.iam.gserviceaccount.com', $claims['iss'], 'issued by the service account');
        Assert::same('robin@client.example', $claims['sub'], 'impersonates the recipient');
        Assert::same('https://www.googleapis.com/auth/gmail.insert', $claims['scope'], 'asks only for gmail.insert');
        Assert::same('https://oauth2.googleapis.com/token', $claims['aud'], 'audience is the token endpoint');
        Assert::same(1, openssl_verify($parts[0].'.'.$parts[1], base64_decode(strtr($parts[2], '-_', '+/')), $public_key, OPENSSL_ALGO_SHA256), 'the signature verifies with the key');

        $post = $transport->calls[1];
        Assert::same('https://gmail.googleapis.com/gmail/v1/users/robin%40client.example/messages', $post['url'], 'the insert endpoint');
        Assert::same('Bearer google-token', $post['headers']['Authorization'], 'the impersonation token authorizes the insert');
        $payload = json_decode($post['body'], true);
        Assert::true(isset($payload['raw']) && $payload['raw'] !== '', 'a raw message is inserted');
        Assert::same(array('INBOX', 'UNREAD'), $payload['labelIds'], 'it lands unread in the inbox');
        $raw = base64_decode(strtr($payload['raw'], '-_', '+/'));
        Assert::true(strpos($raw, 'Subject: A file was shared with you') !== false, 'the subject is in the raw message');
        Assert::true(strpos($raw, 'Open the file') !== false, 'the body is in the raw message');
    },

    'delivery runs only in production, like the training email' => function () {
        Assert::true(!TrainingPhishMailer::live_enabled(), 'delivery is live only in production');

        list($ok, $error) = TrainingPhishMailer::deliver(
            array('email_subject' => 'x', 'email_body' => 'y', 'sender_email' => 'a@b.example', 'sender_name' => 'Bank'),
            array('phish_token' => str_repeat('a', 64), 'person_name' => 'Sam', 'email' => 'sam@client.example'),
            array('company_name' => 'Client'),
            array('company_name' => 'Firm'),
            array('provider' => 'Microsoft', 'consented_tenant' => '11111111-2222-3333-4444-555555555555')
        );

        Assert::true(!$ok, 'nothing is delivered outside production');
        Assert::same('', $error, 'and that is not treated as a failure');
    },

    'delivery refuses a client with no mailbox connection or a bad address' => function () {
        $transport = new RecordingPhishTransport(array());

        list($ok, $error) = TrainingPhishProvider::dispatch(array('provider' => ''), phish_test_row(), array('email' => 'a@b.example'), 'x', 'y', $transport);
        Assert::same('This client has no mailbox connection to deliver through.', $error, 'no connection');
        Assert::true(!$ok, 'no connection means no delivery');

        list($ok2, $error2) = TrainingPhishProvider::dispatch(array('provider' => 'Microsoft', 'consented_tenant' => '11111111-2222-3333-4444-555555555555'), phish_test_row(), array('email' => 'not-an-email'), 'x', 'y', $transport);
        Assert::same('This recipient has no usable email address.', $error2, 'bad email');
        Assert::true(!$ok2, 'bad email means no delivery');

        Assert::same(0, count($transport->calls), 'neither reaches the network');
    },

    'delivery reports the missing setup instead of pretending to send' => function () {
        $transport = new RecordingPhishTransport(array());

        list($ok, $error) = TrainingPhishProvider::dispatch(array('provider' => 'Google'), phish_test_row(), array('email' => 'robin@client.example'), 'x', 'y', $transport, array());
        Assert::same('Google mailbox delivery is not set up on this site yet.', $error, 'Google without a key');
        Assert::true(!$ok, 'not delivered');

        list($ok2, $error2) = TrainingPhishProvider::dispatch(array('provider' => 'Microsoft', 'consented_tenant' => ''), phish_test_row(), array('email' => 'alex@client.example'), 'x', 'y', $transport);
        Assert::same("This client's Microsoft mailbox connection is not finished. Connect it again.", $error2, 'Microsoft without a tenant');
        Assert::true(!$ok2, 'not delivered');

        Assert::same(0, count($transport->calls), 'nothing is sent when setup is missing');
    },

    'delivery surfaces a token refusal and a mailbox rejection without leaking the token' => function () {
        $tenant = '11111111-2222-3333-4444-555555555555';

        $refused = new RecordingPhishTransport(array(phish_reply(401, array('error' => 'invalid_client'))));
        list($ok, $error) = TrainingPhishProvider::dispatch(array('provider' => 'Microsoft', 'consented_tenant' => $tenant), phish_test_row(), array('email' => 'alex@client.example'), 'x', 'y', $refused);
        Assert::true(!$ok, 'a token refusal is not a delivery');
        Assert::same('The Microsoft app is not authorized to deliver mail yet. Approve the broader mailbox permissions.', $error, 'explains the refusal');
        Assert::same(1, count($refused->calls), 'it stops after the token call');

        $rejected = new RecordingPhishTransport(array(
            phish_reply(200, array('access_token' => 'ms-token')),
            phish_reply(400, array('error' => array('message' => 'bad')))
        ));
        list($ok2, $error2) = TrainingPhishProvider::dispatch(array('provider' => 'Microsoft', 'consented_tenant' => $tenant), phish_test_row(), array('email' => 'alex@client.example'), 'x', 'y', $rejected);
        Assert::true(!$ok2, 'a 400 is not a delivery');
        Assert::same('Microsoft rejected the message (HTTP 400).', $error2, 'reports the status');
        Assert::true(strpos($error2, 'ms-token') === false, 'the token never appears in the message');
    }
);
