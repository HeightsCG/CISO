<?php
/**
 * Sends a composed phishing email through Postmark, the delivery mechanism for
 * every phishing campaign. It uses the site's Postmark token (postmark_api_token,
 * the verified ciso.aero domain) and the outbound stream, so lures send from a
 * ciso.aero address. Postmark sends only from a verified sending domain, so an
 * unverified sender comes back as a clear error rather than a silent failure.
 * The lure link and open pixel are already in the body, so Postmark's own
 * tracking stays off. deliver() in TrainingPhishMailer reaches here only in
 * production, the same as the monthly training email.
 */
class TrainingPhishProvider
{
    const POSTMARK = 'https://api.postmarkapp.com/email';

    /** Composes nothing: the subject and body arrive built. Returns array(delivered, error). */
    public static function send(array $test, array $target, string $subject, string $body): array
    {
        return self::dispatch($test, $target, $subject, $body, new TrainingDirectoryCurl());
    }

    /**
     * The whole delivery, with the transport passed in so tests can exercise it
     * without a real Postmark call. $override lets a test supply the token and
     * stream in place of app.ini. Returns array(delivered, error): delivered is
     * true only on a Postmark success; error is '' then, and otherwise a message
     * safe to store and show, free of any token.
     */
    public static function dispatch(array $test, array $target, string $subject, string $body, TrainingDirectoryTransport $transport, $override = null): array
    {
        $to = strtolower(trim((string) $target['email']));

        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return array(false, 'This recipient has no usable email address.');
        }

        try {
            return self::post_postmark($test, $to, $subject, $body, $transport, $override);
        } catch (Throwable $e) {
            error_log('[training-phish] '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());

            return array(false, 'The test could not be delivered.');
        }
    }

    /**
     * POSTs the composed message to Postmark with the site's server token. The
     * sender is the test's own from name and address; Postmark accepts it only
     * from a verified domain, so an unverified one comes back named. Returns
     * array(delivered, error).
     */
    private static function post_postmark(array $test, string $to, string $subject, string $body, TrainingDirectoryTransport $transport, $override): array
    {
        if (is_array($override)) {
            $token = trim((string) ($override['token'] ?? ''));
            $stream = trim((string) ($override['stream'] ?? ''));
        } else {
            $config = Main::get_config()['global'] ?? array();
            $token = trim((string) ($config['postmark_api_token'] ?? ''));
            $stream = trim((string) ($config['postmark_phish_stream'] ?? ''));
        }

        if ($token === '') {
            return array(false, 'Postmark is not set up for this site yet.');
        }

        if ($stream === '') {
            $stream = 'outbound';
        }

        $name = str_replace(array('"', "\r", "\n"), '', (string) $test['sender_name']);
        $address = (string) $test['sender_email'];
        $from = $name !== '' ? '"'.$name.'" <'.$address.'>' : $address;

        $payload = array(
            'From' => $from,
            'To' => $to,
            'Subject' => $subject,
            'HtmlBody' => $body,
            'MessageStream' => $stream,
            'TrackOpens' => false,
            'TrackLinks' => 'None'
        );

        $response = $transport->send('POST', self::POSTMARK, array(
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Postmark-Server-Token' => $token
        ), (string) json_encode($payload));
        $status = (int) $response['status'];
        $data = json_decode((string) $response['body'], true);
        $data = is_array($data) ? $data : array();
        $code = (int) ($data['ErrorCode'] ?? 0);

        if ($status === 200 && $code === 0) {
            return array(true, '');
        }

        if ($status === 0) {
            return array(false, 'Postmark could not be reached to deliver the test.');
        }

        if ($code === 401 || $code === 402) {
            return array(false, 'Postmark will not send as '.self::domain_of($address).' until that sending domain is verified.');
        }

        return array(false, 'Postmark rejected the message (code '.$code.').');
    }

    private static function domain_of(string $email): string
    {
        $at = strrchr($email, '@');

        return $at === false ? $email : substr($at, 1);
    }
}
