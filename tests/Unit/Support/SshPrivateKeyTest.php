<?php

use App\Support\SshPrivateKey;

const OPENSSH_KEY = "-----BEGIN OPENSSH PRIVATE KEY-----\nb3BlbnNzaC1rZXktdjEAAAAA\n-----END OPENSSH PRIVATE KEY-----";

test('normalize turns Windows line endings into Unix ones', function () {
    $key = str_replace("\n", "\r\n", OPENSSH_KEY);

    expect(SshPrivateKey::normalize($key))->toBe(OPENSSH_KEY."\n");
});

test('normalize ends the key with exactly one newline, however it arrived', function (string $key) {
    expect(SshPrivateKey::normalize($key))->toBe(OPENSSH_KEY."\n");
})->with([
    'as pasted' => [OPENSSH_KEY],
    'with a trailing newline' => [OPENSSH_KEY."\n"],
    'with trailing blank lines' => [OPENSSH_KEY."\n\n\n"],
    'with surrounding blanks' => ["\n  ".OPENSSH_KEY."  \n"],
    'with old Mac line endings' => [str_replace("\n", "\r", OPENSSH_KEY)],
]);

test('normalize leaves an empty key empty', function () {
    expect(SshPrivateKey::normalize(''))->toBe('')
        ->and(SshPrivateKey::normalize(" \n\r\n "))->toBe('');
});

test('isArmored accepts the formats ssh reads', function (string $key) {
    expect(SshPrivateKey::isArmored($key))->toBeTrue();
})->with([
    'OpenSSH' => [OPENSSH_KEY],
    'RSA PEM' => ["-----BEGIN RSA PRIVATE KEY-----\nMIIEow\n-----END RSA PRIVATE KEY-----"],
    'PKCS#8 PEM' => ["-----BEGIN PRIVATE KEY-----\nMIIEvQ\n-----END PRIVATE KEY-----"],
    'encrypted PKCS#8' => ["-----BEGIN ENCRYPTED PRIVATE KEY-----\nMIIF\n-----END ENCRYPTED PRIVATE KEY-----"],
    'with Windows line endings' => [str_replace("\n", "\r\n", OPENSSH_KEY)],
]);

test('isArmored rejects what ssh cannot load', function (string $key) {
    expect(SshPrivateKey::isArmored($key))->toBeFalse();
})->with([
    'PuTTY key' => ["PuTTY-User-Key-File-2: ssh-rsa\nEncryption: none"],
    'certificate' => ["-----BEGIN CERTIFICATE-----\nMIIB\n-----END CERTIFICATE-----"],
    'a file path' => ['/home/user/.ssh/id_ed25519'],
    'the header of another tool' => ['-----BEGIN OPENSSH PUBLIC KEY-----'],
    'empty' => [''],
]);
