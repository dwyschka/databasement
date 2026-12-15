<?php

use App\Services\Backup\Databases\MysqlDatabase;
use App\Services\Backup\DTO\DatabaseOperationResult;
use Illuminate\Support\Facades\Process;

/**
 * A handler whose image ships Oracle's client (the Docker image) or not (a
 * native install, or an image predating it).
 *
 * @param  array<string, mixed>  $config
 */
function mysqlDatabase(array $config = [], bool $mysqlClient = true): MysqlDatabase
{
    $db = Mockery::mock(MysqlDatabase::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $db->shouldReceive('mysqlClientAvailable')->andReturn($mysqlClient);
    $db->setConfig(array_merge([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'myapp',
    ], $config));

    return $db;
}

beforeEach(function () {
    $this->db = mysqlDatabase();
});

test('dump streams to stdout with Oracle\'s mysqldump', function () {
    $result = $this->db->dump('/tmp/dump.sql');

    expect($result)->toBeInstanceOf(DatabaseOperationResult::class)
        ->and($result->command)->toBe("/opt/mysql-client/bin/mysqldump --single-transaction --routines --add-drop-table --hex-blob --quote-names --ssl-mode=DISABLED --set-gtid-purged=OFF --host='db.local' --port='3306' --user='root' --password='secret' -- 'myapp'")
        ->and($result->writesToStdout)->toBeTrue();
});

test('dump uses the MariaDB client, and its ssl flags, without Oracle\'s client', function () {
    $result = mysqlDatabase(['ssl_enabled' => true], mysqlClient: false)->dump('/tmp/dump.sql');

    expect($result->command)->toStartWith('mariadb-dump ')
        ->and($result->command)->toContain('--ssl --ssl-verify-server-cert=0')
        ->and($result->command)->not->toContain('--skip_ssl');
});

test('dump includes extra dump flags', function () {
    $result = mysqlDatabase(['dump_flags' => '--no-tablespaces --column-statistics=0'])->dump('/tmp/dump.sql');

    // Flags must appear before the database name (both clients treat post-db args as table names)
    expect($result->command)->toContain("'--no-tablespaces' '--column-statistics=0' -- 'myapp'");
});

/** The same excluded tables, dumped from two different schemas on one server. */
function mysqlDatabaseExcluding(string $schema): MysqlDatabase
{
    return mysqlDatabase([
        'database' => $schema,
        'excluded_tables' => ['web_api_log', 'web_service_log'],
    ]);
}

test('dump qualifies excluded tables with the schema being dumped', function (string $schema) {
    $result = mysqlDatabaseExcluding($schema)->dump('/tmp/dump.sql');

    // One --ignore-table per table, prefixed with this dump's schema, before the database name
    expect($result->command)->toContain("'--ignore-table={$schema}.web_api_log' '--ignore-table={$schema}.web_service_log' -- '{$schema}'");
})->with(['datasoft', 'red']);

test('dump combines excluded tables with extra dump flags', function () {
    $db = mysqlDatabase(['dump_flags' => '--no-tablespaces', 'excluded_tables' => ['audit_log']]);

    expect($db->dump('/tmp/dump.sql')->command)
        ->toContain("'--no-tablespaces' '--ignore-table=myapp.audit_log' -- 'myapp'");
});

test('dump adds no ignore-table flags when excluded tables are absent or empty', function (mixed $excluded) {
    $db = mysqlDatabase($excluded === 'absent' ? [] : ['excluded_tables' => $excluded]);

    expect($db->dump('/tmp/dump.sql')->command)->not->toContain('--ignore-table');
})->with([
    'absent' => 'absent',
    'empty list' => [[]],
    'null' => [null],
]);

/**
 * A handler on a live server reporting $version, or an unreadable one for null.
 * $mysqlClient says whether the image ships Oracle's client, which only the
 * Docker image does.
 */
function mysqlDatabaseReportingVersion(?string $version, bool $mysqlClient = true, array $extraConfig = []): MysqlDatabase
{
    $pdo = Mockery::mock(PDO::class);

    if ($version === null) {
        $pdo->shouldReceive('query')->andThrow(new PDOException('server has gone away'));
    } else {
        $statement = Mockery::mock(\PDOStatement::class);
        $statement->shouldReceive('fetchColumn')->andReturn($version);
        $pdo->shouldReceive('query')->with('SELECT VERSION()')->andReturn($statement);
    }

    $db = Mockery::mock(MysqlDatabase::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $db->shouldReceive('createPdo')->andReturn($pdo);
    $db->shouldReceive('mysqlClientAvailable')->andReturn($mysqlClient);
    $db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'myapp',
        'probe_server_version' => true,
        ...$extraConfig,
    ]);

    return $db;
}

test('dump falls back to the MariaDB client without Oracle\'s client', function (?string $version) {
    $result = mysqlDatabaseReportingVersion($version, mysqlClient: false)->dump('/tmp/dump.sql');

    expect($result->command)->toStartWith('mariadb-dump ')
        ->and($result->command)->not->toContain('--set-gtid-purged')
        ->and($result->command)->toContain('--routines')
        ->and($result->command)->toContain('--skip_ssl')
        ->and($result->log)->toBeNull();
})->with([
    'MariaDB on the oldest version it handles' => ['10.2.44-MariaDB'],
    'current MariaDB' => ['11.4.12-MariaDB-ubu2404'],
    'MySQL' => ['8.4.11'],
    'unreadable version' => [null],
]);

test("dump uses Oracle's client whatever the server reports", function (string $version) {
    $result = mysqlDatabaseReportingVersion($version)->dump('/tmp/dump.sql');

    expect($result->command)->toStartWith('/opt/mysql-client/bin/mysqldump ')
        ->and($result->command)->toContain('--routines')
        ->and($result->command)->toContain('--ssl-mode=DISABLED')
        ->and($result->command)->toContain('--set-gtid-purged=OFF')
        ->and($result->command)->not->toContain('--skip_ssl')
        ->and($result->log)->toBeNull();
})->with([
    // mariadb-dump reads MySQL's YY.M version as a MariaDB one (#494), and on
    // 5.5 it asks information_schema for a column that arrived in 5.7 (#617),
    // which is why the MySQL type does not let the version choose.
    'MySQL 5.5' => ['5.5.62-0ubuntu0.14.04.1'],
    'MySQL 8' => ['8.4.11'],
    'MySQL on the pre-2026 scheme' => ['9.7.2'],
    'MySQL on the YY.M scheme' => ['26.7.0'],
    // information_schema.columns.generation_expression only exists from 10.2 (#617).
    'MariaDB below 10.2' => ['10.1.48-MariaDB-1~bionic'],
]);

test("dump uses Oracle's ssl-mode=REQUIRED when ssl_enabled is true", function () {
    $db = mysqlDatabaseReportingVersion('8.4.11', extraConfig: ['ssl_enabled' => true]);

    expect($db->dump('/tmp/dump.sql')->command)
        ->toContain('--ssl-mode=REQUIRED')
        ->not->toContain('--ssl --ssl-verify-server-cert=0');
});

test('dump trusts a supplied server version instead of connecting', function (string $version) {
    $db = Mockery::mock(MysqlDatabase::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $db->shouldNotReceive('createPdo');
    $db->shouldReceive('mysqlClientAvailable')->andReturn(true);
    $db->setConfig([
        'host' => 'db.local',
        'port' => 3306,
        'user' => 'root',
        'pass' => 'secret',
        'database' => 'myapp',
        'server_version' => $version,
    ]);

    expect($db->dump('/tmp/dump.sql')->command)->toStartWith('/opt/mysql-client/bin/mysqldump ');
})->with(['MySQL' => ['8.4.11'], 'MariaDB' => ['11.4.12-MariaDB']]);

// Without Oracle's client — a native install, or an image predating it — MySQL
// servers stay on mariadb-dump, which clears its own >= 10.3 package gate on
// the YY.M scheme and dies on SHOW PACKAGE STATUS unless --routines goes (#494).
test('dump drops --routines for MySQL versions that trip the MariaDB package check', function () {
    $result = mysqlDatabaseReportingVersion('26.7.0', mysqlClient: false)->dump('/tmp/dump.sql');

    expect($result->command)->not->toContain('--routines')
        ->and($result->command)->toContain('mariadb-dump --single-transaction --add-drop-table')
        ->and($result->log?->level)->toBe('warning')
        ->and($result->log?->message)->toContain('26.7.0');
});

test("restore feeds the dump to Oracle's client on stdin, accepting the non-standard keys it holds", function () {
    $result = mysqlDatabaseReportingVersion('8.4.11')->restore('/tmp/restore.sql');

    expect($result->command)->toBe(
        "/opt/mysql-client/bin/mysql --host='db.local' --port='3306' --user='root' --password='secret' --ssl-mode=DISABLED --init-command='SET SESSION restrict_fk_on_non_standard_key = 0' --database='myapp' < '/tmp/restore.sql'"
    )->and($result->log?->level)->toBe('info')
        ->and($result->log?->message)->toContain('restrict_fk_on_non_standard_key');
});

test('restore leaves the foreign key restriction alone where the server has none', function (?string $version, bool $mysqlClient) {
    $result = mysqlDatabaseReportingVersion($version, mysqlClient: $mysqlClient)->restore('/tmp/restore.sql');

    expect($result->command)->not->toContain('restrict_fk_on_non_standard_key')
        ->and($result->log)->toBeNull();
})->with([
    'mysql 5.7' => ['5.7.44', true],
    'mysql 8.0.15' => ['8.0.15', true],
    'mariadb served by Oracle\'s client' => ['11.4.12-MariaDB', true],
    'unknown version' => [null, true],
]);

test('restore falls back to the MariaDB client without Oracle\'s client', function () {
    $result = mysqlDatabaseReportingVersion('11.4.12-MariaDB', mysqlClient: false)->restore('/tmp/restore.sql');

    expect($result->command)->toStartWith('mariadb ')
        ->and($result->command)->toContain("-e 'source /tmp/restore.sql'")
        ->and($result->command)->not->toContain('restrict_fk_on_non_standard_key');
});

test('restore with the MariaDB client relaxes the foreign key restriction of a MySQL server', function () {
    $result = mysqlDatabaseReportingVersion('8.4.11', mysqlClient: false)->restore('/tmp/restore.sql');

    expect($result->command)->toStartWith('mariadb ')
        ->and($result->command)->toContain("--init-command='SET SESSION restrict_fk_on_non_standard_key = 0'")
        ->and($result->command)->toContain("-e 'source /tmp/restore.sql'");
});

test('dump does not probe the server when the config is not for a live server', function () {
    $db = Mockery::mock(MysqlDatabase::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $db->shouldNotReceive('createPdo');
    $db->shouldReceive('mysqlClientAvailable')->andReturn(true);
    $db->setConfig(['host' => 'hostname', 'port' => 3306, 'user' => 'user', 'pass' => '***', 'database' => 'dbname']);

    expect($db->dump('/path/to/output')->command)->toContain('--routines');
});

// Without a version to compare — no probing, so no MySQL flavour — the client
// is left as it is and a dump holding such a key fails as the server says.
test('restore feeds the dump to Oracle\'s client on stdin by default', function () {
    $result = $this->db->restore('/tmp/restore.sql');

    expect($result)->toBeInstanceOf(DatabaseOperationResult::class)
        ->and($result->command)->toBe("/opt/mysql-client/bin/mysql --host='db.local' --port='3306' --user='root' --password='secret' --ssl-mode=DISABLED --database='myapp' < '/tmp/restore.sql'")
        ->and($result->log)->toBeNull();
});

test('restore uses the MariaDB client, and its ssl flags, without Oracle\'s client', function () {
    $result = mysqlDatabase(['ssl_enabled' => true], mysqlClient: false)->restore('/tmp/restore.sql');

    expect($result->command)->toStartWith('mariadb ')
        ->and($result->command)->toContain('--ssl --ssl-verify-server-cert=0')
        ->and($result->command)->not->toContain('--skip_ssl');
});

test('a socket host connects through --socket without a port', function (string $operation) {
    $db = mysqlDatabase(['host' => '/var/run/mysqld/mysqld.sock']);

    expect($db->{$operation}('/tmp/file.sql')->command)
        ->toContain("--host=localhost --socket='/var/run/mysqld/mysqld.sock'")
        ->not->toContain('--port');
})->with(['dump', 'restore']);

test('testConnection returns success when process succeeds', function () {
    Process::fake([
        '*' => Process::result(output: 'Uptime: 12345'),
    ]);

    $result = $this->db->testConnection();

    expect($result['success'])->toBeTrue()
        ->and($result['message'])->toBe('Connection successful')
        ->and($result['details'])->toHaveKey('ping_ms')
        ->and($result['details']['output'])->toBe('Uptime: 12345');
});

test('listDatabases returns databases excluding system databases', function () {
    $pdoStatement = Mockery::mock(\PDOStatement::class);
    $pdoStatement->shouldReceive('fetchAll')
        ->once()
        ->with(PDO::FETCH_COLUMN, 0)
        ->andReturn(['information_schema', 'performance_schema', 'mysql', 'sys', 'app_database', 'test_database']);

    $pdo = Mockery::mock(PDO::class);
    $pdo->shouldReceive('query')
        ->once()
        ->with('SHOW DATABASES')
        ->andReturn($pdoStatement);

    $db = Mockery::mock(MysqlDatabase::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $db->shouldReceive('createPdo')->once()->andReturn($pdo);
    $db->setConfig(['host' => 'db.local', 'port' => 3306, 'user' => 'root', 'pass' => 'secret', 'database' => '']);

    $databases = $db->listDatabases();

    expect($databases)->toBe(['app_database', 'test_database']);
});

test('testConnection returns failure when process fails', function () {
    Process::fake([
        '*' => Process::result(exitCode: 1, errorOutput: 'Access denied for user'),
    ]);

    $result = $this->db->testConnection();

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('Access denied');
});

test('dump refuses a flag that redirects where the client writes', function () {
    $db = mysqlDatabase(['dump_flags' => '--result-file=/app/public/shell.php']);

    expect(fn () => $db->dump('/tmp/dump.sql'))
        ->toThrow(App\Exceptions\Backup\DatabaseDumpException::class, '--result-file=/app/public/shell.php');
});
