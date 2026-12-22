<?php
/**
 * Real HTTPS transport for directory sync: plain curl, certificate checks on,
 * short timeouts. It never logs request or response bodies, which carry
 * tokens and personal data.
 */
class TrainingDirectoryCurl implements TrainingDirectoryTransport
{
    const CONNECT_TIMEOUT = 10;

    const TIMEOUT = 60;

    public function send(string $method, string $url, array $headers, string $body): array
    {
        if (strpos($url, 'https://') !== 0) {
            return array(
                'status' => 0,
                'headers' => array(),
                'body' => 'Only HTTPS addresses are allowed.'
            );
        }

        $response_headers = array();
        $lines = array();

        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $lines);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::TIMEOUT);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($handle, $line) use (&$response_headers) {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $response_headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return strlen($line);
        });

        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $result = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);

        if ($result === false) {
            return array(
                'status' => 0,
                'headers' => array(),
                'body' => $error !== '' ? $error : 'The directory could not be reached.'
            );
        }

        return array(
            'status' => $status,
            'headers' => $response_headers,
            'body' => (string) $result
        );
    }

    public function pause(int $seconds): void
    {
        if ($seconds > 0) {
            sleep($seconds);
        }
    }
}
