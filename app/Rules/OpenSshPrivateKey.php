<?php

namespace App\Rules;

use App\Support\SshPrivateKey;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The private key has to be one ssh can load. Anything else — a PuTTY `.ppk`,
 * a certificate, a pasted file path — would only fail later, inside the
 * tunnel, as `error in libcrypto: unsupported`.
 */
readonly class OpenSshPrivateKey implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '' || SshPrivateKey::isArmored($value)) {
            return;
        }

        $fail(__('The :attribute must be a private key in OpenSSH or PEM format, the ones ssh reads. A PuTTY .ppk has to be converted first (puttygen: Conversions → Export OpenSSH key).'));
    }
}
