<?php

namespace App\Services\Backup\Databases;

use App\Contracts\BackupLogger;
use App\Enums\DatabaseType;
use App\Exceptions\Backup\ConnectionException;
use App\Services\Backup\Databases\Concerns\TestsConnection;
use App\Services\Backup\DTO\DatabaseOperationLog;
use App\Services\Backup\DTO\DatabaseOperationResult;

class MysqlDatabase implements DatabaseInterface, RunsCustomQueries
{
    use TestsConnection;

    /** @var array<string, mixed> */
    private array $config;

    /** Cached VERSION() result; '' means "asked and could not tell". */
    private ?string $serverVersion = null;

    private const string DUMP_BINARY = 'mariadb-dump';

    private const string CLIENT_BINARY = 'mariadb';

    /**
     * Oracle's client, bundled in the image beside the MariaDB one. Absolute
     * paths rather than PATH entries: `mysqldump` and `mysql` on PATH are
     * symlinks the mariadb-client package owns, and shadowing those would
     * redirect every caller, not just this handler.
     */
    private const string MYSQL_DUMP_BINARY = '/opt/mysql-client/bin/mysqldump';

    private const string MYSQL_CLIENT_BINARY = '/opt/mysql-client/bin/mysql';

    private const array DUMP_OPTIONS = [
        '--single-transaction', // Consistent snapshot for InnoDB without locking
        '--routines',           // Include stored procedures and functions
        '--add-drop-table',     // Add DROP TABLE before each CREATE TABLE
        '--hex-blob',           // Encode binary data as hex for safer transport
        '--quote-names',        // Quote identifiers with backticks
    ];

    /** Server version from which the MariaDB client dumps stored packages. */
    private const string MARIADB_PACKAGES_VERSION = '10.3.0';

    /** MySQL version that refuses a foreign key referencing a non-unique key. */
    private const string RESTRICT_FK_VERSION = '8.0.16';

    /** Relies on the session variable that version guards, see {@see acceptsNonStandardForeignKeys()}. */
    private const string RELAX_FOREIGN_KEYS_FLAG = " --init-command='SET SESSION restrict_fk_on_non_standard_key = 0'";

    private const array EXCLUDED_DATABASES = [
        'information_schema',
        'performance_schema',
        'mysql',
        'sys',
    ];

    /**
     * Resolve the SSL-related CLI flag.
     *
     * - ssl_enabled = true  → '--ssl --ssl-verify-server-cert=0' (encrypted, no cert verification).
     *                          `--ssl-verify-server-cert=0` alone already triggers TLS, but the
     *                          explicit `--ssl` makes the intent clear in the dump-command preview.
     * - ssl_enabled = false → '--skip_ssl' (plaintext — mariadb client defaults to TLS,
     *                                       which fails against MySQL's self-signed certs)
     */
    private function getSslFlag(): string
    {
        return ! empty($this->config['ssl_enabled'])
            ? '--ssl --ssl-verify-server-cert=0'
            : '--skip_ssl';
    }

    /**
     * The same intent as {@see getSslFlag()}, spelled the way Oracle's client
     * spells it: REQUIRED encrypts without checking the certificate, and
     * DISABLED is plaintext. It rejects `--skip_ssl` and `--ssl` outright.
     */
    private function mysqlSslFlag(): string
    {
        return ! empty($this->config['ssl_enabled'])
            ? '--ssl-mode=REQUIRED'
            : '--ssl-mode=DISABLED';
    }

    /**
     * Both clients resolve `--host` as a network name even when it is a path,
     * so a socket goes through `--socket`, where the port means nothing. They
     * only use the socket for `localhost`, so that is passed explicitly rather
     * than left to a `MYSQL_HOST` or option file that would switch to TCP.
     */
    private function connectionFlags(): string
    {
        if ($this->usesSocket()) {
            return '--host=localhost --socket='.escapeshellarg($this->config['host']);
        }

        return sprintf(
            '--host=%s --port=%s',
            escapeshellarg($this->config['host']),
            escapeshellarg((string) $this->config['port']),
        );
    }

    private function usesSocket(): bool
    {
        return DatabaseType::MYSQL->isSocketHost((string) $this->config['host']);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function setConfig(array $config): void
    {
        $this->config = $config;
    }

    public function dump(string $outputPath): DatabaseOperationResult
    {
        $useMysqlClient = $this->usesMysqlClient();

        $options = self::DUMP_OPTIONS;
        $options[] = $useMysqlClient ? $this->mysqlSslFlag() : $this->getSslFlag();

        // With GTIDs not OFF (Aurora defaults to OFF_PERMISSIVE), Oracle's client
        // otherwise takes FLUSH TABLES WITH READ LOCK, which RDS and Aurora refuse.
        if ($useMysqlClient) {
            $options[] = '--set-gtid-purged=OFF';
        }

        $log = null;
        if (! $useMysqlClient && ! $this->canDumpRoutines()) {
            $options = array_values(array_diff($options, ['--routines']));
            $log = new DatabaseOperationLog(
                'Stored routines were excluded from this dump: the MariaDB client cannot dump routines from a MySQL server reporting version '.$this->serverVersion().'.',
                'warning',
            );
        }

        $extraFlags = '';
        if (! empty($this->config['dump_flags'])) {
            $extraFlags = ' '.DatabaseOperationResult::escapeFlags($this->config['dump_flags'], DatabaseType::MYSQL);
        }

        // --ignore-table needs the schema, so each name is qualified with the database this dump targets.
        foreach ($this->config['excluded_tables'] ?? [] as $table) {
            $extraFlags .= ' '.escapeshellarg("--ignore-table={$this->config['database']}.{$table}");
        }

        // Flags must come before `--` and the database name; both clients treat anything after it as table names.
        $command = sprintf(
            '%s %s %s --user=%s --password=%s%s -- %s',
            $useMysqlClient ? self::MYSQL_DUMP_BINARY : self::DUMP_BINARY,
            implode(' ', $options),
            $this->connectionFlags(),
            escapeshellarg($this->config['user']),
            escapeshellarg($this->config['pass']),
            $extraFlags,
            DatabaseOperationResult::escapeDatabaseName($this->config['database']),
        );

        return new DatabaseOperationResult(command: $command, log: $log, writesToStdout: true);
    }

    /**
     * Whether this server is dumped and restored with Oracle's client.
     *
     * A server registered as MySQL gets Oracle's client, always. The version
     * is nothing to choose the client by: the MariaDB client reads MySQL's
     * YY.M version number as a MariaDB one and asks for stored packages MySQL
     * rejects (see {@see canDumpRoutines()}), and it cannot read an
     * information_schema older than 10.2 at all — so a MySQL server, and an
     * old MariaDB server registered as MySQL, both go to Oracle's client.
     *
     * Only when Oracle's client is not installed — a native install, or an
     * image predating it — does the MariaDB client take over, being then the
     * only one there is.
     *
     * Protected so {@see MariadbDatabase} can pin the MariaDB client: a server
     * registered as MariaDB is never dumped by Oracle's client.
     */
    protected function usesMysqlClient(): bool
    {
        return $this->mysqlClientAvailable();
    }

    /**
     * Whether Oracle's client is installed. Only the Docker image ships it, so
     * a native install — or an image predating it — keeps the MariaDB client
     * throughout and behaves exactly as it did before.
     */
    protected function mysqlClientAvailable(): bool
    {
        return is_executable(self::MYSQL_DUMP_BINARY);
    }

    /**
     * The client gates stored packages on the numeric server version alone, so a
     * MySQL server on the YY.M scheme (9.7 → 26.7) gets a MariaDB-only
     * `SHOW PACKAGE STATUS` and the dump dies. No flag skips just the packages.
     * Unknown versions keep `--routines`, preserving the previous behaviour.
     */
    private function canDumpRoutines(): bool
    {
        $version = $this->serverVersion();

        if ($version === null || str_contains(strtolower($version), 'mariadb')) {
            return true;
        }

        return version_compare($version, self::MARIADB_PACKAGES_VERSION, '<');
    }

    /**
     * Server version as reported by the server, or null when it cannot be read.
     */
    public function serverVersion(): ?string
    {
        $supplied = $this->config['server_version'] ?? null;

        if (is_string($supplied) && $supplied !== '') {
            return $supplied;
        }

        // Unset for configs that never reach a server.
        if (empty($this->config['probe_server_version'])) {
            return null;
        }

        if ($this->serverVersion !== null) {
            return $this->serverVersion === '' ? null : $this->serverVersion;
        }

        try {
            $statement = $this->createPdo()->query('SELECT VERSION()');
            $version = $statement === false ? false : $statement->fetchColumn();
        } catch (\PDOException) {
            $version = false;
        }

        $this->serverVersion = is_string($version) ? $version : '';

        return $this->serverVersion === '' ? null : $this->serverVersion;
    }

    public function restore(string $inputPath): DatabaseOperationResult
    {
        $relaxedKeys = $this->acceptsNonStandardForeignKeys();

        // `source` is a MariaDB client builtin; Oracle's sends it to the server
        // and gets a syntax error, so that one reads the dump from stdin.
        if ($this->usesMysqlClient()) {
            return new DatabaseOperationResult(command: sprintf(
                '%s %s --user=%s --password=%s %s%s --database=%s < %s',
                self::MYSQL_CLIENT_BINARY,
                $this->connectionFlags(),
                escapeshellarg($this->config['user']),
                escapeshellarg($this->config['pass']),
                $this->mysqlSslFlag(),
                $relaxedKeys ? self::RELAX_FOREIGN_KEYS_FLAG : '',
                DatabaseOperationResult::escapeDatabaseName($this->config['database']),
                escapeshellarg($inputPath)
            ), log: $this->relaxedKeysLog($relaxedKeys));
        }

        return new DatabaseOperationResult(command: sprintf(
            '%s %s --user=%s --password=%s %s%s --database=%s -e %s',
            self::CLIENT_BINARY,
            $this->connectionFlags(),
            escapeshellarg($this->config['user']),
            escapeshellarg($this->config['pass']),
            $this->getSslFlag(),
            $relaxedKeys ? self::RELAX_FOREIGN_KEYS_FLAG : '',
            DatabaseOperationResult::escapeDatabaseName($this->config['database']),
            escapeshellarg('source '.$inputPath)
        ), log: $this->relaxedKeysLog($relaxedKeys));
    }

    /**
     * Whether the restore may create the foreign keys a dump holds, even the
     * ones the server would refuse on its own.
     *
     * MySQL 8.0.16 and later reject a foreign key whose referenced table has no
     * unique key for exactly the referenced columns, and MySQL 8.4 keeps no
     * switch to go back. An older server — a shop migrated from 5.7, a plugin
     * referencing the `id` of a table keyed by `(id, version_id, …)` — keeps
     * such keys, so its dump imports into nothing this new. The rule is a
     * session variable, so a restore relaxes it for its own import; MariaDB has
     * no such rule and needs no flag.
     */
    private function acceptsNonStandardForeignKeys(): bool
    {
        $version = $this->serverVersion();

        if ($version === null || str_contains(strtolower($version), 'mariadb')) {
            return false;
        }

        return version_compare($version, self::RESTRICT_FK_VERSION, '>=');
    }

    private function relaxedKeysLog(bool $relaxed): ?DatabaseOperationLog
    {
        return $relaxed ? new DatabaseOperationLog(
            'Foreign keys that reference a non-unique key are accepted on import: this server refuses them by default (restrict_fk_on_non_standard_key), and dumps written by older servers still contain them.',
            'info',
        ) : null;
    }

    public function prepareForRestore(string $schemaName, BackupLogger $logger, bool $forceDatabase = false): void
    {
        try {
            $pdo = $this->createPdo();
            $schemaName = str_replace('`', '', $schemaName);

            if ($forceDatabase) {
                $dropCommand = "DROP DATABASE IF EXISTS `{$schemaName}`";
                $logger->logCommand($dropCommand, null, 0);
                $pdo->exec($dropCommand);
            }

            $createCommand = "CREATE DATABASE IF NOT EXISTS `{$schemaName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
            $logger->logCommand($createCommand, null, 0);
            $pdo->exec($createCommand);
        } catch (\PDOException $e) {
            throw new ConnectionException("Failed to prepare database: {$e->getMessage()}", 0, $e);
        }
    }

    public function listDatabases(): array
    {
        $pdo = $this->createPdo();

        $statement = $pdo->query('SHOW DATABASES');
        if ($statement === false) {
            throw new \RuntimeException('Failed to execute query: SHOW DATABASES');
        }

        $databases = $statement->fetchAll(\PDO::FETCH_COLUMN, 0);

        return array_values(array_filter($databases, fn ($db) => ! in_array($db, self::EXCLUDED_DATABASES)));
    }

    public function testConnection(): array
    {
        return $this->probeConnection($this->getStatusCommand());
    }

    /**
     * Run the custom statements a restore asked for, against the database the
     * restore just wrote to.
     *
     * Not wrapped in a transaction: DDL implicitly commits in MySQL, so a
     * rollback would not undo the earlier statements anyway.
     *
     * @param  array<int, string>  $queries
     */
    public function executeQueries(string $schemaName, array $queries, BackupLogger $logger): void
    {
        try {
            $pdo = $this->createPdoForDatabase($schemaName);

            foreach ($queries as $query) {
                $logger->logCommand($query, null, 0);
                $pdo->exec($query);
            }
        } catch (\PDOException $e) {
            throw new ConnectionException("Failed to run custom post-restore queries: {$e->getMessage()}", 0, $e);
        }
    }

    protected function createPdo(): \PDO
    {
        return $this->createPdoForDatabase(null);
    }

    /**
     * A PDO connection to one database, or to the server when $database is
     * null — what creating that database first needs.
     */
    protected function createPdoForDatabase(?string $database): \PDO
    {
        $name = $database === null ? '' : ';dbname='.$database;

        $dsn = $this->usesSocket()
            ? sprintf('mysql:unix_socket=%s%s', $this->config['host'], $name)
            : sprintf('mysql:host=%s;port=%d%s', $this->config['host'], $this->config['port'], $name);

        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_TIMEOUT => (int) ($this->config['connect_timeout'] ?? 30),
        ];

        if (! empty($this->config['ssl_enabled'])) {
            // Force TLS without verifying the server certificate. The empty CA path is
            // required to trigger TLS negotiation; without it PDO silently stays plaintext.
            $options[\PDO::MYSQL_ATTR_SSL_CA] = '';
            $options[\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }

        return new \PDO($dsn, $this->config['user'], $this->config['pass'], $options);
    }

    private function getStatusCommand(): string
    {
        return sprintf(
            '%s %s --user=%s --password=%s %s -e %s',
            self::CLIENT_BINARY,
            $this->connectionFlags(),
            escapeshellarg($this->config['user']),
            escapeshellarg($this->config['pass']),
            $this->getSslFlag(),
            escapeshellarg('STATUS;')
        );
    }
}
