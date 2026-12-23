<?php
/**
 * Where module videos are kept. In production, with S3 configured, a video
 * is a private S3 object and is played through a short-lived signed link.
 * Anywhere else it is a file in the training-private folder beside the app
 * (outside public/), streamed by TrainingController::videoAction with byte
 * ranges so the browser can play and seek it. Keys are made here and never
 * come from the browser.
 */
class TrainingVideo
{
    const TYPES = array(
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov'
    );

    const MAX_BYTES = 500 * 1024 * 1024;

    const LINK_SECONDS = 3600;

    public static function uses_s3(): bool
    {
        return Main::get_environment() === 'production' && S3Service::configured();
    }

    public static function new_key(int $company_id, int $module_id, string $extension): string
    {
        return 'training/'.$company_id.'/videos/'.$module_id.'-'.bin2hex(random_bytes(12)).'.'.$extension;
    }

    /** Stores an uploaded file under $key. */
    public static function store(string $key, string $tmp_path, string $mime): bool
    {
        if (self::uses_s3()) {
            return S3Service::put_private($key, $tmp_path, $mime);
        }

        $path = self::local_path($key);
        $dir = dirname($path);

        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            return false;
        }

        return move_uploaded_file($tmp_path, $path) || copy($tmp_path, $path);
    }

    public static function delete(string $key): void
    {
        if ($key === '') {
            return;
        }

        if (self::uses_s3()) {
            S3Service::delete_key($key);
            return;
        }

        $path = self::local_path($key);

        if (is_file($path)) {
            unlink($path);
        }
    }

    public static function local_path(string $key): string
    {
        return dirname(Main::app_path()).'/training-private/'.$key;
    }

    /** Where staff watch a module's video; changes when the video is replaced. */
    public static function staff_url(int $module_id, string $key): string
    {
        return '/training/video/module/'.$module_id.'/v/'.substr(hash('sha256', $key), 0, 12);
    }

    /** Sends the video: a redirect to a signed S3 link, or the local file with byte-range support. */
    public static function send(string $key, string $mime): void
    {
        session_write_close();
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');

        if (self::uses_s3()) {
            header('Location: '.S3Service::presigned_get_url($key, self::LINK_SECONDS));
            return;
        }

        $path = self::local_path($key);

        if ($key === '' || !is_file($path)) {
            http_response_code(404);
            return;
        }

        $size = (int) filesize($path);
        $start = 0;
        $end = $size - 1;
        $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');

        if (preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m)) {
            if ($m[1] === '' && $m[2] !== '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $end : min($end, (int) $m[2]);
            }

            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header('Content-Range: bytes */'.$size);
                return;
            }

            http_response_code(206);
            header('Content-Range: bytes '.$start.'-'.$end.'/'.$size);
        }

        header('Content-Type: '.(array_key_exists($mime, self::TYPES) ? $mime : 'application/octet-stream'));
        header('Accept-Ranges: bytes');
        header('Content-Length: '.($end - $start + 1));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');

        $handle = fopen($path, 'rb');
        fseek($handle, $start);
        $left = $end - $start + 1;

        while ($left > 0 && !feof($handle)) {
            $chunk = fread($handle, min(1048576, $left));
            echo $chunk;
            $left -= strlen($chunk);
            flush();
        }

        fclose($handle);
    }
}
