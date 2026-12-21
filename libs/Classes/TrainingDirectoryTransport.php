<?php
/**
 * HTTPS for directory sync. TrainingDirectoryCurl is the real one; tests pass
 * a fake so no Microsoft or Google service is ever called from a test.
 */
interface TrainingDirectoryTransport
{
    /**
     * Sends one request. Returns array('status' => int, 'headers' => array of
     * lower-case name => value, 'body' => string). A network failure returns
     * status 0 with the reason in body; it never throws.
     */
    public function send(string $method, string $url, array $headers, string $body): array;

    /** Waits before a retry. Tests record the wait instead of sleeping. */
    public function pause(int $seconds): void;
}
