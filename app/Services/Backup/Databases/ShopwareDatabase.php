<?php

namespace App\Services\Backup\Databases;

use App\Contracts\BackupLogger;
use App\Enums\DatabaseType;
use App\Services\Backup\DTO\DatabaseOperationResult;

/**
 * Shopware 6 handler.
 *
 * The dump is taken by shopware-cli (`project dump --anonymize`) instead of
 * the MySQL clients, so personal data, extension-declared columns and
 * `system_config` secrets are already scrubbed when the archive leaves the
 * machine. It writes a plain `.sql` stream to stdout, which is what
 * Databasement compresses and stores: an ordinary dump that any MySQL or
 * MariaDB client imports.
 *
 * Everything else is delegated to {@see MysqlDatabase} — a shop is a
 * MySQL/MariaDB database, and importing a dump stays a plain mysql-client
 * restore, whether that dump came from here or from a server registered as
 * MySQL.
 */
class ShopwareDatabase implements DatabaseInterface, RunsCustomQueries
{
    /** Installed in the image beside the MySQL clients (docker/php/Dockerfile). */
    private const string BINARY = 'shopware-cli';

    /**
     * `--anonymize` is always on: a Shopware dump that keeps its customer
     * data is what the plain MySQL type is for. Locking is off because
     * shopware-cli takes `FLUSH TABLES ... WITH READ LOCK` per table by
     * default, which needs the RELOAD privilege and is refused by managed
     * servers such as RDS and Aurora.
     */
    private const array DUMP_OPTIONS = [
        '--anonymize',
        '--skip-lock-tables',
    ];

    /** @var array<string, mixed> */
    private array $config = [];

    private readonly MysqlDatabase $mysql;

    public function __construct()
    {
        $this->mysql = new MysqlDatabase;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function setConfig(array $config): void
    {
        $this->config = $config;
        $this->mysql->setConfig($config);
    }

    public function dump(string $outputPath): DatabaseOperationResult
    {
        $options = self::DUMP_OPTIONS;

        // shopware-cli's own TLS default is off, unlike the MariaDB client's,
        // so encryption has to be asked for. Left unset, a server without TLS
        // still connects, which a hard-coded `disabled` would not.
        if (! empty($this->config['ssl_enabled'])) {
            $options[] = '--ssl-mode=required';
        }

        if (! empty($this->config['dump_flags'])) {
            $options[] = DatabaseOperationResult::escapeFlags((string) $this->config['dump_flags'], DatabaseType::SHOPWARE);
        }

        // `--output=-` streams the dump, so no uncompressed copy ever lands on
        // disk and Databasement's compressor reads it straight from stdout.
        $command = sprintf(
            '%s project dump %s --host=%s --port=%s --username=%s --password=%s --database=%s --output=-',
            self::BINARY,
            implode(' ', $options),
            escapeshellarg((string) $this->config['host']),
            escapeshellarg((string) $this->config['port']),
            escapeshellarg((string) $this->config['user']),
            escapeshellarg((string) $this->config['pass']),
            DatabaseOperationResult::escapeDatabaseName((string) $this->config['database']),
        );

        return new DatabaseOperationResult(command: $command, writesToStdout: true);
    }

    public function restore(string $inputPath): DatabaseOperationResult
    {
        return $this->mysql->restore($inputPath);
    }

    public function prepareForRestore(string $schemaName, BackupLogger $logger, bool $forceDatabase = false): void
    {
        $this->mysql->prepareForRestore($schemaName, $logger, $forceDatabase);
    }

    public function listDatabases(): array
    {
        return $this->mysql->listDatabases();
    }

    public function testConnection(): array
    {
        return $this->mysql->testConnection();
    }

    /**
     * @param  array<int, string>  $queries
     */
    public function executeQueries(string $schemaName, array $queries, BackupLogger $logger): void
    {
        $this->mysql->executeQueries($schemaName, $queries, $logger);
    }
}
