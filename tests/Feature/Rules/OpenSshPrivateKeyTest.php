<?php

use App\Rules\OpenSshPrivateKey;
use Illuminate\Support\Facades\Validator;

function privateKeyErrors(mixed $value): array
{
    $validator = Validator::make(['ssh_private_key' => $value], ['ssh_private_key' => [new OpenSshPrivateKey]]);

    return $validator->errors()->get('ssh_private_key');
}

test('an OpenSSH key passes, however its line endings arrived', function (string $key) {
    expect(privateKeyErrors($key))->toBeEmpty();
})->with([
    'as pasted' => ["-----BEGIN OPENSSH PRIVATE KEY-----\nAAAA\n-----END OPENSSH PRIVATE KEY-----"],
    'with Windows line endings' => ["-----BEGIN OPENSSH PRIVATE KEY-----\r\nAAAA\r\n-----END OPENSSH PRIVATE KEY-----\r\n"],
    'RSA PEM' => ["-----BEGIN RSA PRIVATE KEY-----\nAAAA\n-----END RSA PRIVATE KEY-----"],
]);

test('a key ssh cannot load is refused with what to do about it', function (mixed $value) {
    expect(privateKeyErrors($value))->toHaveCount(1)
        ->and(privateKeyErrors($value)[0])->toContain('OpenSSH or PEM format')
        ->and(privateKeyErrors($value)[0])->toContain('.ppk');
})->with([
    'PuTTY key' => ["PuTTY-User-Key-File-3: ssh-ed25519\nEncryption: none"],
    'certificate' => ["-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----"],
    'JWT' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.x'],
]);

test('a blank key is left to the required rule', function (mixed $value) {
    expect(privateKeyErrors($value))->toBeEmpty();
})->with(['null' => [null], 'empty string' => [''], 'blanks' => [" \n "]]);
