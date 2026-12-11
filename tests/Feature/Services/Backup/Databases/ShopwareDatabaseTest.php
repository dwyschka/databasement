<?php

use App\Enums\DatabaseType;
use App\Exceptions\Backup\DatabaseDumpException;
use App\Services\Backup\Databases\MysqlDatabase;
use App\Services\Backup\Databases\ShopwareDatabase;
use App\Services\Backup\DTO\DatabaseOperationResult;

beforeEach(function () {
    $this->db = new ShopwareDatabase;
    $this->db->setConfig([
        'host' => 'db.local',
        'port' => 3307,
        'user' => 'shop',
        'pass' => 'secret',
        'database' => 'shopware',
    ]);
});

test('dump anonymizes through shopware-cli and streams to stdout', function () {
    $result = $this->db->dump('/tmp/dump.sql');

    expect($result)->toBeInstanceOf(DatabaseOperationResult::class)
        ->and($result->command)->toBe(
            "shopware-cli project dump --anonymize --skip-lock-tables --host='db.local' --port='3307' --username='shop' --password='secret' --database='shopware' --output=-"
        )
        ->and($result->writesToStdout)->toBeTrue();
});

test('dump asks for TLS only when ssl_enabled is set', function () {
    $db = new ShopwareDatabase;
    $db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'shop',
        'pass' => 'secret',
        'database' => 'shopware',
        'ssl_enabled' => true,
    ]);

    expect($db->dump('/tmp/dump.sql')->command)->toContain('--ssl-mode=required');
});

test('dump appends extra dump flags', function () {
    $db = new ShopwareDatabase;
    $db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'shop',
        'pass' => 'secret',
        'database' => 'shopware',
        'dump_flags' => '--clean --limit=order=100',
    ]);

    expect($db->dump('/tmp/dump.sql')->command)
        ->toContain("'--clean' '--limit=order=100' --host=");
});

test('dump refuses a flag that redirects the dump', function () {
    $db = new ShopwareDatabase;
    $db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'shop',
        'pass' => 'secret',
        'database' => 'shopware',
        'dump_flags' => '--output=/app/public/shell.php',
    ]);

    expect(fn () => $db->dump('/tmp/dump.sql'))->toThrow(DatabaseDumpException::class);
});

test('restore imports the dump with the MySQL client', function () {
    // The snapshot of a Shopware server is a plain SQL file, so restoring it
    // stays an ordinary client import (App\Services\Backup\Databases\MysqlDatabase).
    $result = $this->db->restore('/tmp/dump.sql');

    expect($result->command)
        ->toContain('--database=')
        ->toContain('/tmp/dump.sql')
        ->and($result->writesToStdout)->toBeFalse();
});

test('dump and restore share one set of connection settings', function () {
    $config = [
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'shop',
        'pass' => 'secret',
        'database' => 'shopware',
    ];

    $mysql = new MysqlDatabase;
    $mysql->setConfig($config);

    $shopware = new ShopwareDatabase;
    $shopware->setConfig($config);

    // Same handler on both sides: the import command is identical.
    expect($shopware->restore('/tmp/dump.sql')->command)
        ->toBe($mysql->restore('/tmp/dump.sql')->command);
});

test('the shopware type is wired to this handler', function () {
    expect((new App\Services\Backup\Databases\DatabaseProvider)->make(DatabaseType::SHOPWARE))
        ->toBeInstanceOf(ShopwareDatabase::class);
});
