<?php

namespace App\Support;

/**
 * A private key as the ssh client reads it.
 *
 * Keys arrive from a textarea, an upload or an API call, so they come with
 * Windows line endings, a blank line at the end or none at all. ssh answers
 * all of that with `Load key "...": error in libcrypto: unsupported`, which
 * says nothing about the cause, so the text is put in order before it becomes
 * a file.
 */
final class SshPrivateKey
{
    /**
     * The key with Unix line endings and exactly one trailing newline.
     */
    public static function normalize(string $key): string
    {
        $key = trim(str_replace(["\r\n", "\r"], "\n", $key));

        return $key === '' ? '' : $key."\n";
    }

    /**
     * Whether this is an armored key of the kind ssh reads: PEM or OpenSSH,
     * not a PuTTY `.ppk` and not a certificate.
     */
    public static function isArmored(string $key): bool
    {
        return preg_match('/\A-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----/', self::normalize($key)) === 1;
    }
}
