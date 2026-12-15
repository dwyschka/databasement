<?php

namespace App\Services\Backup\DTO;

/**
 * The options a restore runs with, in the shape stored on a restore and a
 * scheduled restore: empty values are left out.
 */
readonly class RestoreOptions
{
    public ?string $ownerUser;

    public ?string $preRestoreQueries;

    public ?string $postRestoreQueries;

    public function __construct(
        public bool $forceDatabase = false,
        ?string $ownerUser = null,
        public bool $parallelRestore = false,
        ?string $postRestoreQueries = null,
        ?string $preRestoreQueries = null,
        // A fresh dump of the source database, taken right before the restore
        // instead of the latest snapshot there is. Scheduled restores only.
        public bool $freshSnapshot = false,
    ) {
        $ownerUser = trim((string) $ownerUser);
        $this->ownerUser = $ownerUser !== '' ? $ownerUser : null;

        $postRestoreQueries = trim((string) $postRestoreQueries);
        $this->postRestoreQueries = $postRestoreQueries !== '' ? $postRestoreQueries : null;

        $preRestoreQueries = trim((string) $preRestoreQueries);
        $this->preRestoreQueries = $preRestoreQueries !== '' ? $preRestoreQueries : null;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function fromArray(array $options): self
    {
        $ownerUser = $options['owner_user'] ?? null;
        $postRestoreQueries = $options['post_restore_queries'] ?? null;
        $preRestoreQueries = $options['pre_restore_queries'] ?? null;

        return new self(
            forceDatabase: filter_var($options['force_database'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ownerUser: is_string($ownerUser) ? $ownerUser : null,
            parallelRestore: filter_var($options['parallel_restore'] ?? false, FILTER_VALIDATE_BOOLEAN),
            postRestoreQueries: is_string($postRestoreQueries) ? $postRestoreQueries : null,
            preRestoreQueries: is_string($preRestoreQueries) ? $preRestoreQueries : null,
            freshSnapshot: filter_var($options['fresh_snapshot'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    /**
     * @return array{force_database?: true, owner_user?: string, parallel_restore?: true, post_restore_queries?: string, pre_restore_queries?: string, fresh_snapshot?: true}
     */
    public function toArray(): array
    {
        return array_filter([
            'force_database' => $this->forceDatabase ?: null,
            'owner_user' => $this->ownerUser,
            'parallel_restore' => $this->parallelRestore ?: null,
            'post_restore_queries' => $this->postRestoreQueries,
            'pre_restore_queries' => $this->preRestoreQueries,
            'fresh_snapshot' => $this->freshSnapshot ?: null,
        ]);
    }
}
