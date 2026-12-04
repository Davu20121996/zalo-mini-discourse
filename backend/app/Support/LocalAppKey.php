<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

final class LocalAppKey
{
    public static function read(): ?string
    {
        $path = self::path();

        return is_file($path) ? (trim(file_get_contents($path)) ?: null) : null;
    }

    public static function initialize(string $database): string
    {
        $umask = umask(0077);
        try {
            $file = fopen(self::path(), 'c+b');
        } finally {
            umask($umask);
        }

        if ($file === false) {
            throw new RuntimeException('Could not open the local Mini App encryption key file.');
        }

        try {
            if (! flock($file, LOCK_EX)) {
                throw new RuntimeException('Could not lock the local Mini App encryption key file.');
            }

            $key = trim(stream_get_contents($file));
            if ($key !== '') {
                return $key;
            }

            if (is_file($database) && filesize($database) > 0) {
                throw new RuntimeException('Set the original APP_KEY in env.docker to open the existing local database.');
            }

            $key = 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
            if (fwrite($file, $key) !== strlen($key) || ! fflush($file)) {
                throw new RuntimeException('Could not save the local Mini App encryption key.');
            }

            return $key;
        } finally {
            fclose($file);
        }
    }

    private static function path(): string
    {
        return storage_path('app/private/.docker-app-key');
    }
}
