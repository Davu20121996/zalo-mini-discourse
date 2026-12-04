<?php

namespace App\Services;

final class R2DatabaseObject
{
    public function download(string $path): ?string
    {
        $file = fopen($path, 'wb');
        $etag = '';
        try {
            $status = $this->request([
                CURLOPT_FILE => $file,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$etag): int {
                    if (str_starts_with(strtolower($line), 'etag:')) {
                        $etag = trim(substr($line, 5));
                    }

                    return strlen($line);
                },
            ], ['X-Amz-Content-Sha256: '.hash('sha256', '')]);
        } finally {
            fclose($file);
        }

        if ($status === 404) {
            return null;
        }

        if ($status !== 200 || ! preg_match('/^"[a-f0-9-]+"$/iD', $etag)) {
            throw new R2DatabaseException("Could not read the Mini App database from R2 (HTTP {$status}).");
        }

        return $etag;
    }

    public function upload(string $path, string $checksum, ?string $etag): void
    {
        $condition = $etag === null ? 'If-None-Match: *' : 'If-Match: '.$etag;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            if ($attempt > 0) {
                usleep(1_100_000);
            }

            $file = fopen($path, 'rb');
            try {
                $status = $this->request([
                    CURLOPT_UPLOAD => true,
                    CURLOPT_INFILE => $file,
                    CURLOPT_INFILESIZE => filesize($path),
                    CURLOPT_RETURNTRANSFER => true,
                ], [$condition, 'Content-Type: application/vnd.sqlite3', 'X-Amz-Content-Sha256: '.$checksum]);
            } finally {
                fclose($file);
            }

            if ($status === 200) {
                return;
            }

            if ($status !== 429) {
                break;
            }
        }

        throw new R2DatabaseException("Could not commit the Mini App database to R2 (HTTP {$status}).");
    }

    private function request(array $options, array $headers): int
    {
        $endpoint = rtrim((string) config('bridge.r2.endpoint'), '/');
        $bucket = (string) config('bridge.r2.bucket');
        $key = explode('/', (string) config('bridge.r2.database_key'));
        $accessKey = (string) config('bridge.r2.access_key_id');
        $secret = (string) config('bridge.r2.secret_access_key');

        if (! preg_match('~^https://[a-f0-9]+(?:\.(?:eu|fedramp))?\.r2\.cloudflarestorage\.com$~D', $endpoint)
            || ! preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D', $bucket)
            || array_intersect($key, ['', '.', '..']) || $accessKey === '' || $secret === '') {
            throw new R2DatabaseException('Set the R2 S3 endpoint, bucket, database key, and bucket credentials.');
        }

        if (! defined('CURLOPT_AWS_SIGV4')) {
            throw new R2DatabaseException('R2 storage requires PHP cURL with AWS SigV4 support.');
        }

        $curl = curl_init($endpoint.'/'.$bucket.'/'.implode('/', array_map('rawurlencode', $key)));
        try {
            if (! curl_setopt_array($curl, $options + [
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_AWS_SIGV4 => 'aws:amz:auto:s3',
                CURLOPT_USERPWD => $accessKey.':'.$secret,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 10,
            ])) {
                throw new R2DatabaseException('Could not configure the R2 database transfer.');
            }

            if (curl_exec($curl) === false) {
                throw new R2DatabaseException('R2 database transfer failed (cURL '.curl_errno($curl).').');
            }

            return curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        } finally {
            curl_close($curl);
        }
    }
}
