<?php
/**
 * Phishing delivery (TrainingPhishProvider): the Postmark send, driven through a
 * fake transport so no real Postmark call is made. Delivery runs only in
 * production, the same as the monthly training email; off production the composed
 * message is logged and nothing is sent.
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
        'sender_email' => 'it-help@ciso.aero',
        'sender_name' => 'IT Service Desk',
        'email_subject' => 'unused here',
        'email_body' => 'unused here'
    );
}

return array(
    'a phishing test is sent through Postmark on the site token and outbound stream' => function () {
        $transport = new RecordingPhishTransport(array(phish_reply(200, array('ErrorCode' => 0, 'MessageID' => 'pm-1'))));

        list($ok, $error) = TrainingPhishProvider::dispatch(
            phish_test_row(),
            array('email' => 'Casey@Client.Example', 'person_name' => 'Casey'),
            'Reset your password',
            '<p>hello</p>',
            $transport,
            array('token' => 'pm-server-token')
        );

        Assert::true($ok, 'Postmark delivered it');
        Assert::same('', $error, 'no error on a Postmark success');
        Assert::same(1, count($transport->calls), 'one Postmark call');

        $call = $transport->calls[0];
        Assert::same('https://api.postmarkapp.com/email', $call['url'], 'the Postmark email endpoint');
        Assert::same('pm-server-token', $call['headers']['X-Postmark-Server-Token'], 'the site server token');

        $sent = json_decode($call['body'], true);
        Assert::same('outbound', $sent['MessageStream'], 'the default outbound stream');
        Assert::same('casey@client.example', $sent['To'], 'the recipient, lowercased');
        Assert::same('Reset your password', $sent['Subject'], 'the subject');
        Assert::same('<p>hello</p>', $sent['HtmlBody'], 'the composed body');
        Assert::true(strpos($call['body'], 'it-help@ciso.aero') !== false, 'the lure sender');
        Assert::same('None', $sent['TrackLinks'], 'Postmark link tracking stays off');
        Assert::same(false, $sent['TrackOpens'], 'Postmark open tracking stays off');
    },

    'a chosen stream overrides the default' => function () {
        $transport = new RecordingPhishTransport(array(phish_reply(200, array('ErrorCode' => 0))));

        TrainingPhishProvider::dispatch(
            phish_test_row(),
            array('email' => 'casey@client.example'),
            'Hi',
            '<p>hi</p>',
            $transport,
            array('token' => 'pm-server-token', 'stream' => 'phishing-sim')
        );

        $sent = json_decode($transport->calls[0]['body'], true);
        Assert::same('phishing-sim', $sent['MessageStream'], 'the chosen stream is used');
    },

    'delivery refuses a bad recipient address before any network call' => function () {
        $transport = new RecordingPhishTransport(array());

        list($ok, $error) = TrainingPhishProvider::dispatch(phish_test_row(), array('email' => 'not-an-email'), 'x', 'y', $transport, array('token' => 'pm-server-token'));

        Assert::same('This recipient has no usable email address.', $error, 'bad email');
        Assert::true(!$ok, 'bad email means no delivery');
        Assert::same(0, count($transport->calls), 'it does not reach the network');
    },

    'Postmark is reported not set up when no token is configured' => function () {
        $transport = new RecordingPhishTransport(array());

        list($ok, $error) = TrainingPhishProvider::dispatch(phish_test_row(), array('email' => 'casey@client.example'), 'x', 'y', $transport, array('token' => ''));

        Assert::true(!$ok, 'nothing is sent without a token');
        Assert::same('Postmark is not set up for this site yet.', $error, 'says so plainly');
        Assert::same(0, count($transport->calls), 'and makes no call');
    },

    'Postmark surfaces an unverified sending domain as a clear error' => function () {
        $transport = new RecordingPhishTransport(array(phish_reply(422, array('ErrorCode' => 401, 'Message' => 'Sender signature not found'))));

        list($ok, $error) = TrainingPhishProvider::dispatch(
            array('sender_email' => 'it@not-verified.example', 'sender_name' => 'IT'),
            array('email' => 'casey@client.example'),
            'x',
            '<p>y</p>',
            $transport,
            array('token' => 'pm-server-token')
        );

        Assert::true(!$ok, 'an unverified sender is not a delivery');
        Assert::same('Postmark will not send as not-verified.example until that sending domain is verified.', $error, 'names the domain to verify');
    },

    'a Postmark rejection is reported without pretending to send' => function () {
        $transport = new RecordingPhishTransport(array(phish_reply(422, array('ErrorCode' => 300, 'Message' => 'bad request'))));

        list($ok, $error) = TrainingPhishProvider::dispatch(
            phish_test_row(),
            array('email' => 'casey@client.example'),
            'x',
            '<p>y</p>',
            $transport,
            array('token' => 'pm-server-token')
        );

        Assert::true(!$ok, 'a rejection is not a delivery');
        Assert::same('Postmark rejected the message (code 300).', $error, 'reports the code');
    },

    'delivery runs only in production, like the training email' => function () {
        Assert::true(!TrainingPhishMailer::live_enabled(), 'delivery is live only in production');

        list($ok, $error) = TrainingPhishMailer::deliver(
            array('email_subject' => 'x', 'email_body' => 'y', 'sender_email' => 'it@ciso.aero', 'sender_name' => 'IT'),
            array('phish_token' => str_repeat('a', 64), 'person_name' => 'Sam', 'email' => 'sam@client.example'),
            array('company_name' => 'Client'),
            array('company_name' => 'Firm')
        );

        Assert::true(!$ok, 'nothing is delivered outside production');
        Assert::same('', $error, 'and that is not treated as a failure');
    }
);
