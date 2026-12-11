<?php

use App\Services\Backup\Databases\MariadbDatabase;
use App\Services\Backup\Databases\MysqlDatabase;
use App\Services\Backup\Databases\RunsCustomQueries;
use App\Services\Backup\DTO\DatabaseOperationResult;

beforeEach(function () {
    $this->db = new MariadbDatabase;
    $this->db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'myapp',
    ]);
});

test('is the MySQL handler with the MariaDB client pinned', function () {
    expect($this->db)
        ->toBeInstanceOf(MysqlDatabase::class)
        ->and($this->db)->toBeInstanceOf(RunsCustomQueries::class);
});

test('dump uses mariadb-dump and streams to stdout', function () {
    $result = $this->db->dump('/tmp/dump.sql');

    expect($result->command)->toBe(
        "mariadb-dump --single-transaction --routines --add-drop-table --hex-blob --quote-names --skip_ssl --host='db.local' --port='3306' --user='root' --password='secret' -- 'myapp'"
    )->and($result->writesToStdout)->toBeTrue();
});

test('dump keeps mariadb-dump even when the server reports MySQL', function () {
    // The separate type exists so that a server registered as MariaDB is never
    // handed to Oracle's client, whatever its version says. The shared handler
    // would switch here: it picks Oracle's client for anything not reporting
    // MariaDB.
    $mysql = new MysqlDatabase;
    $mysql->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'myapp',
        'server_version' => '8.0.36',
    ]);

    $mariadb = new MariadbDatabase;
    $mariadb->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'myapp',
        'server_version' => '8.0.36',
    ]);

    expect($mariadb->dump('/tmp/dump.sql')->command)->toStartWith('mariadb-dump ')
        ->and($mysql->dump('/tmp/dump.sql')->command)->not->toStartWith('mariadb-dump ');
});

test('dump asks for TLS with the MariaDB spelling when ssl_enabled is set', function () {
    $db = new MariadbDatabase;
    $db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'myapp',
        'ssl_enabled' => true,
    ]);

    expect($db->dump('/tmp/dump.sql')->command)
        ->toContain('--ssl --ssl-verify-server-cert=0')
        ->not->toContain('--skip_ssl');
});

test('dump qualifies excluded tables with the schema being dumped', function () {
    $db = new MariadbDatabase;
    $db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'shopware',
        'excluded_tables' => ['cart'],
    ]);

    expect($db->dump('/tmp/dump.sql')->command)
        ->toContain("'--ignore-table=shopware.cart' -- 'shopware'");
});

test('restore imports through the mariadb client', function () {
    $result = $this->db->restore('/tmp/dump.sql');

    expect($result)->toBeInstanceOf(DatabaseOperationResult::class)
        ->and($result->command)->toStartWith('mariadb ')
        ->toContain('--database=')
        ->toContain('/tmp/dump.sql')
        ->and($result->writesToStdout)->toBeFalse();
});

test('restore never reads the dump through Oracle client syntax', function () {
    $db = new MariadbDatabase;
    $db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'myapp',
        'server_version' => '8.0.36',
    ]);

    // Oracle's client gets `--ssl-mode` and reads the dump from stdin, so its
    // command differs; the MariaDB client sources the file itself.
    expect($db->restore('/tmp/dump.sql')->command)
        ->not->toContain('--ssl-mode')
        ->toContain('source ');
});
