<?php

use App\Models\Agent;
use App\Models\Backup;
use App\Models\DatabaseServer;
use App\Models\DatabaseServerSshConfig;

test('forConnectionTest creates temporary server with SSH config', function () {
    $sshConfig = DatabaseServerSshConfig::factory()->create([
        'host' => 'bastion.example.com',
        'username' => 'tunnel_user',
    ]);

    $server = DatabaseServer::forConnectionTest([
        'host' => 'private-db.internal',
        'port' => 3306,
        'database_type' => 'mysql',
        'username' => 'dbuser',
        'password' => 'secret',
    ], $sshConfig);

    expect($server->host)->toBe('private-db.internal')
        ->and($server->port)->toBe(3306)
        ->and($server->username)->toBe('dbuser')
        ->and($server->requiresSshTunnel())->toBeTrue()
        ->and($server->sshConfig)->toBe($sshConfig)
        ->and($server->exists)->toBeFalse(); // Not persisted
});

test('forConnectionTest creates temporary server without SSH config', function () {
    $server = DatabaseServer::forConnectionTest([
        'host' => 'db.example.com',
        'port' => 5432,
        'database_type' => 'postgres',
        'username' => 'pguser',
        'password' => 'secret',
    ]);

    expect($server->host)->toBe('db.example.com')
        ->and($server->port)->toBe(5432)
        ->and($server->requiresSshTunnel())->toBeFalse()
        ->and($server->sshConfig)->toBeNull()
        ->and($server->exists)->toBeFalse();
});

test('forConnectionTest uses default port when not specified', function () {
    $server = DatabaseServer::forConnectionTest([
        'host' => 'db.example.com',
    ]);

    expect($server->port)->toBe(3306); // Default MySQL port
});

test('getConnectionLabel returns basename for SQLite', function () {
    $server = DatabaseServer::factory()->make([
        'database_type' => 'sqlite',
    ]);
    // Simulate the form's connection test state where paths aren't yet persisted
    $server->pendingDatabaseNames = ['/var/data/myapp.sqlite'];

    expect($server->getConnectionLabel())->toBe('myapp.sqlite')
        ->and($server->getConnectionDetails())->toBe('/var/data/myapp.sqlite');
});

test('getConnectionLabel returns host:port for client-server databases', function () {
    $server = DatabaseServer::factory()->make([
        'database_type' => 'mysql',
        'host' => 'db.example.com',
        'port' => 3306,
    ]);

    expect($server->getConnectionLabel())->toBe('db.example.com:3306')
        ->and($server->getConnectionDetails())->toBe('db.example.com:3306');
});

test('getSshDisplayName returns null when SSH not configured', function () {
    $server = DatabaseServer::factory()->make();

    expect($server->getSshDisplayName())->toBeNull();
});

test('getSshDisplayName returns display name when SSH configured', function () {
    $server = DatabaseServer::factory()->withSshTunnel()->create();

    expect($server->getSshDisplayName())->not->toBeNull()
        ->and($server->getSshDisplayName())->toContain('@'); // Format: user@host:port
});

test('supportsAdminer is false for agent-backed servers', function () {
    $agent = Agent::factory()->create();
    $agentBacked = DatabaseServer::factory()->create([
        'database_type' => 'mysql',
        'agent_id' => $agent->id,
    ]);
    $direct = DatabaseServer::factory()->create([
        'database_type' => 'mysql',
        'agent_id' => null,
    ]);

    expect($agentBacked->supportsAdminer())->toBeFalse()
        ->and($direct->supportsAdminer())->toBeTrue();
});

test('supportsAdminer accepts a server behind an SSH tunnel', function (string $type, bool $expected) {
    $server = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => $type]);

    expect($server->supportsAdminer())->toBe($expected);
})->with([
    'mysql' => ['mysql', true],
    'mariadb' => ['mariadb', true],
    'postgres' => ['postgres', true],
    'shopware' => ['shopware', true],
]);

test('supportsAdminer is false for a SQLite file on a remote host', function () {
    // The file lives on the other side of the tunnel; Adminer would look for it here.
    $server = DatabaseServer::factory()->sqliteRemote()->create();

    expect($server->supportsAdminer())->toBeFalse();
});

test('requiresSftpTransfer returns correct value', function () {
    $sqliteWithSsh = DatabaseServer::factory()->sqliteRemote()->create();
    $sqliteLocal = DatabaseServer::factory()->sqlite()->create();
    $mysqlWithSsh = DatabaseServer::factory()->withSshTunnel()->create();

    expect($sqliteWithSsh->ssh_config_id)->not->toBeNull()
        ->and($sqliteWithSsh->requiresSftpTransfer())->toBeTrue()
        ->and($sqliteLocal->requiresSftpTransfer())->toBeFalse()
        ->and($mysqlWithSsh->requiresSftpTransfer())->toBeFalse();
});

test('parseExcludedTables normalizes separators, blanks and duplicates', function (mixed $value, array $expected) {
    expect(Backup::parseExcludedTables($value))->toBe($expected);
})->with([
    'comma separated' => ['web_api_log, web_service_log', ['web_api_log', 'web_service_log']],
    'newline separated' => ["web_api_log\nweb_service_log", ['web_api_log', 'web_service_log']],
    'mixed separators with blanks' => [" web_api_log ,,\r\n  web_service_log \n", ['web_api_log', 'web_service_log']],
    'duplicates collapsed' => ['audit_log, audit_log', ['audit_log']],
    'already a list' => [['audit_log'], ['audit_log']],
    'empty string' => ['', []],
    'null' => [null, []],
]);

test('backupToTrigger picks the named configuration, or the oldest one when none is named', function () {
    $server = DatabaseServer::factory()->create();
    $oldest = $server->backups->first();
    $second = Backup::factory()->for($server)->create();
    $server->load('backups');

    expect($server->backupToTrigger($second->id)?->id)->toBe($second->id)
        ->and($server->backupToTrigger(null)?->id)->toBe($oldest->id)
        ->and($server->backupToTrigger(DatabaseServer::factory()->create()->backups->first()->id))->toBeNull();
});

test('requiresSshTunnel returns correct value', function () {
    expect(DatabaseServer::factory()->withSshTunnel()->create()->fresh()->requiresSshTunnel())->toBeTrue()
        ->and(DatabaseServer::factory()->create()->requiresSshTunnel())->toBeFalse();
});

test('SSH config model provides accessor methods', function () {
    $sshConfig = DatabaseServerSshConfig::factory()->create([
        'host' => 'bastion.example.com',
        'port' => 2222,
        'username' => 'myuser',
        'password' => 'test_password',
    ]);

    expect($sshConfig->getDecrypted())->host->toBe('bastion.example.com')->password->toBe('test_password')
        ->and($sshConfig->getSafe())->toHaveKey('host')->not->toHaveKey('password')->not->toHaveKey('private_key')->not->toHaveKey('key_passphrase')
        ->and($sshConfig->getDisplayName())->toBe('myuser@bastion.example.com:2222');
});

test('supportsPhpMyAdmin needs a MySQL family type, the opt-in and a URL', function () {
    $enabled = DatabaseServer::factory()->create([
        'database_type' => 'mysql',
        'extra_config' => ['phpmyadmin_enabled' => true, 'phpmyadmin_url' => 'https://phpmyadmin.example.com/'],
    ]);

    $withoutUrl = DatabaseServer::factory()->create([
        'database_type' => 'mysql',
        'extra_config' => ['phpmyadmin_enabled' => true],
    ]);

    $withoutOptIn = DatabaseServer::factory()->create([
        'database_type' => 'mysql',
        'extra_config' => ['phpmyadmin_url' => 'https://phpmyadmin.example.com/'],
    ]);

    $postgres = DatabaseServer::factory()->create([
        'database_type' => 'postgres',
        'extra_config' => ['phpmyadmin_enabled' => true, 'phpmyadmin_url' => 'https://phpmyadmin.example.com/'],
    ]);

    expect($enabled->supportsPhpMyAdmin())->toBeTrue()
        ->and($withoutUrl->supportsPhpMyAdmin())->toBeFalse()
        ->and($withoutOptIn->supportsPhpMyAdmin())->toBeFalse()
        // phpMyAdmin speaks MySQL only.
        ->and($postgres->supportsPhpMyAdmin())->toBeFalse();
});

test('buildPhpMyAdminUrl pre-fills host, port and username', function () {
    $server = DatabaseServer::factory()->create([
        'database_type' => 'mysql',
        'host' => 'db.example.com',
        'port' => 3307,
        'username' => 'shop_user',
        'extra_config' => ['phpmyadmin_enabled' => true, 'phpmyadmin_url' => 'https://phpmyadmin.example.com/'],
    ]);

    expect($server->buildPhpMyAdminUrl())
        ->toBe('https://phpmyadmin.example.com/?server=db.example.com&port=3307&user=shop_user');
});

test('buildPhpMyAdminUrl keeps a query string the instance already has', function () {
    $server = DatabaseServer::factory()->create([
        'database_type' => 'mysql',
        'host' => 'db.example.com',
        'port' => 3306,
        'username' => 'shop_user',
        'extra_config' => ['phpmyadmin_enabled' => true, 'phpmyadmin_url' => 'https://example.com/pma/index.php?route=/'],
    ]);

    expect($server->buildPhpMyAdminUrl())
        ->toBe('https://example.com/pma/index.php?route=/&server=db.example.com&port=3306&user=shop_user');
});

test('buildPhpMyAdminUrl is null when the server did not opt in', function () {
    $server = DatabaseServer::factory()->create(['database_type' => 'mysql']);

    expect($server->buildPhpMyAdminUrl())->toBeNull();
});

test('MariaDB is browseable and can link out to phpMyAdmin', function () {
    $server = DatabaseServer::factory()->create([
        'database_type' => 'mariadb',
        'extra_config' => ['phpmyadmin_enabled' => true, 'phpmyadmin_url' => 'https://phpmyadmin.example.com/'],
    ]);

    expect($server->supportsAdminer())->toBeTrue()
        ->and($server->supportsPhpMyAdmin())->toBeTrue()
        ->and($server->buildPhpMyAdminUrl())->toContain('server=');
});
