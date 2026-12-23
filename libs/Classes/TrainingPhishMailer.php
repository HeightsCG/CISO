<?php
/**
 * Builds one simulated phishing email from a test's snapshot and hands it
 * to the mailbox-injection provider (TrainingPhishProvider). The lure link and
 * the open pixel both carry the target's token. Delivery reaches a real mailbox
 * only in production with training_phish_live = 1; everywhere else the composed
 * message is returned for preview and nothing is injected, the same gate
 * TrainingMailer uses for the monthly email.
 */
class TrainingPhishMailer
{
    const LINK_MARK = '%%PHISH_LINK%%';

    public static function live_enabled(): bool
    {
        $config = Main::get_config();
        $flag = (string) ($config['global']['training_phish_live'] ?? '0');

        return $flag === '1' && Main::get_environment() === 'production';
    }

    public static function click_url(string $token): string
    {
        return Main::get_base_domain().'/training/phishclick/token/'.$token;
    }

    public static function open_url(string $token): string
    {
        return Main::get_base_domain().'/training/phishopen/token/'.$token;
    }

    private static function h(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /** The merge values a phishing email may use, from the target and its client. */
    private static function values(array $target, array $client, array $firm): array
    {
        $name = trim((string) $target['person_name']);

        return array(
            'PERSON_NAME' => $name,
            'FIRST_NAME' => $name === '' ? '' : explode(' ', $name)[0],
            'EMAIL' => (string) ($target['email'] ?? ''),
            'CLIENT_NAME' => (string) ($client['company_name'] ?? ''),
            'FIRM_NAME' => (string) ($firm['company_name'] ?? '')
        );
    }

    /**
     * Builds the message for one target. Returns array(subject, html body). The
     * body's %%PHISH_LINK%% placeholders become the tracked lure link, and a 1x1
     * open pixel is appended.
     */
    public static function compose(array $test, array $target, array $client, array $firm): array
    {
        $values = self::values($target, $client, $firm);
        $subject = trim(preg_replace('/\s+/', ' ', TrainingSettings::fill((string) $test['email_subject'], $values)));
        $token = (string) $target['phish_token'];
        $link = self::h(self::click_url($token));
        $body = TrainingSettings::fill((string) $test['email_body'], $values);
        $body = str_replace(self::h(self::LINK_MARK), self::LINK_MARK, $body);

        if (strpos($body, self::LINK_MARK) === false) {
            $body .= "\n".self::LINK_MARK;
        }

        $body = str_replace(self::LINK_MARK, $link, $body);
        $body .= '<img src="'.self::h(self::open_url($token)).'" width="1" height="1" alt="" style="display:none">';

        return array($subject, $body);
    }

    /**
     * Composes and, when live, injects the message into the target's mailbox
     * through the client's directory connection. Returns array(delivered, error):
     * delivered is true when a mailbox received it (always false off production),
     * error is '' unless injection failed.
     */
    public static function deliver(array $test, array $target, array $client, array $firm, $connection): array
    {
        list($subject, $body) = self::compose($test, $target, $client, $firm);

        if (!self::live_enabled()) {
            return array(false, '');
        }

        if ($connection === null) {
            return array(false, 'No directory connection for this client.');
        }

        return TrainingPhishProvider::inject($connection, $test, $target, $subject, $body);
    }
}
