---
sidebar_position: 6
---

# Snapshots

Snapshots are the backup files created when you backup a database. They contain all the data needed to restore your database to a specific point in time.

## File Verification

Databasement verifies daily that backup files still exist on their storage volumes. Missing files are surfaced on the dashboard and in the jobs index with a "File missing" warning.

You can also trigger verification manually from the dashboard.

See [Backup Configuration](../self-hosting/configuration/backup.md) for `BACKUP_VERIFY_FILES` and `BACKUP_VERIFY_FILES_CRON` settings.

## Deleting Snapshots

On the Snapshots page, tick the rows to delete, or tick the header checkbox to select the whole page and then **Select all matching snapshots** to extend the selection to every snapshot matching the current search and filters. Filtering on **File missing** first is a quick way to clean up snapshots whose files were removed from the volume.

Deletion runs in the background on the queue worker, and the snapshots show as **Deleting** until they are removed. Locked snapshots and snapshots whose backup is still in progress are skipped. Through the API, use `DELETE /api/v1/snapshots/{id}` for one snapshot or `POST /api/v1/snapshots/bulk-delete` with a list of `ids` for many.

A snapshot is only removed once its file is gone from every volume. If a volume cannot be reached or refuses the deletion, the snapshot is kept and that volume's badge turns red with the error, so the file is never left on the volume untracked. Delete the snapshot again once the volume is back; retention retries on its own at its next run.

## Restore Process

When you restore a snapshot, Databasement:

1. Downloads the snapshot from storage
2. Decompresses the backup file
3. Connects to the target database server
4. Drops and recreates the target database (if it exists)
5. Restores the data using native database tools

### Custom SQL around the import

A restore takes two optional blocks of SQL, one or more semicolon-separated statements each, in the **destination** step of the wizard and in a scheduled restore:

- **Before restore** runs against the target once it is dropped and recreated, before the dump is imported — for switches that have to be in place for the import, or to clear what a previous run left behind.
- **After restore** runs against the restored database — for scrubbing a copy taken from production, for example.

Both are skipped when the step before them fails. A `SET` statement in the pre-restore block runs on its own connection and does not reach the import client, which opens another one: use `SET GLOBAL …` when a setting has to apply to the import.

### Foreign keys from older servers

MySQL 8.0.16 and later refuse a foreign key whose referenced table has no unique key for exactly the referenced columns (`ERROR 6125`), and MySQL 8.4 keeps that rule permanently. Servers migrated from older versions still hold such keys — a Shopware plugin referencing the `id` of a table whose primary key is `(id, version_id, …)`, for example — so their dumps would stop half way through the import. Databasement therefore relaxes `restrict_fk_on_non_standard_key` for the session of a restore into a MySQL 8.0.16+ server, and notes it in the job log. MariaDB has no such rule.

When the restore wizard already knows the target server, the snapshot picker lists only the dumps that server takes: a **MySQL** target also offers **Shopware** dumps, a **MariaDB** target its own and Shopware's, and a **Shopware** target every MySQL-family dump. MySQL and MariaDB dumps still stay apart.

A pending or running restore can be cancelled from the **Restores** page or its job logs, with the `operate-restores` ability. It stops at its next step, or within 30 seconds while a command runs. A restore cancelled after step 4 leaves the target database partially restored.

### Restore Commands

**MariaDB** (10.2 and later):
```bash
mariadb --host='...' --port='...' --user='...' --password='...' --skip_ssl \
  'database_name' -e "source /path/to/dump.sql"
```

**MySQL** (and MariaDB below 10.2), using the bundled Oracle client:
```bash
/opt/mysql-client/bin/mysql --host='...' --port='...' --user='...' --password='...' --ssl-mode=DISABLED \
  'database_name' < '/path/to/dump.sql'
```

**PostgreSQL:**
```bash
PGPASSWORD='...' psql --host='...' --port='...' --username='...' \
  'database_name' -f '/path/to/dump.sql'
```

Custom-format snapshots are restored with `pg_restore` instead, one table at a time by default. For large databases, tick **Parallel restore (4 jobs)** in the restore dialog to run it with `--jobs=4`. Leave it off when the database uses an extension whose tables reference each other, such as pgAgent: a parallel restore loads their data in any order and fails their foreign keys.

**SQLite:**
```bash
cp '/path/to/snapshot' '/path/to/database.sqlite'
```

**Firebird:**
```bash
gbak -rep -user '...' -password '...' '/path/to/dump.fbk' 'host/port:/path/to/target.fdb'
```

**MongoDB:**
```bash
mongorestore --host='...' --port='...' --username='...' --password='...' \
  --authenticationDatabase='admin' --archive='/path/to/dump.archive' \
  --nsFrom='source_db.*' --nsTo='target_db.*' --drop
```

:::info
Redis/Valkey restore is not currently supported. RDB file imports require direct server access.
:::

All snapshots are decompressed with `gzip -d` before restore.

## Webhooks

A backup or a restore can call an HTTP endpoint when it finishes or fails — for instance to start a sync on another server. Webhooks are defined under **Configuration → Webhooks** and attached to a backup configuration, to a scheduled restore, or picked in the restore wizard; see [Webhooks](../self-hosting/configuration/webhooks.md) for the payload and how to verify its signature.

## Scheduled Restores

You can replay the **latest completed snapshot** of a source database onto a target server on a recurring schedule — useful for keeping a staging or QA database refreshed from production.

A scheduled restore is configured with:

- **Source server** (and database name, unless the type is whole-instance like SQLite or Redis)
- **Target server** and destination database name/path
- **Schedule** — reuses the same cron schedules defined under Configuration → Backup. Pick **Never** (a schedule without a cron expression) to define the restore without it running on its own: you then start each run by hand with the **Run** button on the scheduled restores page. The same applies to backups, whose "Never" schedule means they only run when you trigger them manually.

On each run, Databasement picks the most recent completed snapshot of the source database and runs the normal [restore process](#restore-process) against the target. Tick **Take a fresh dump before restoring** to dump the source database first and import that dump instead: the run waits on the queue worker while the dump is written, so a nightly refresh always restores the data of the same night. A source server that is only reachable through an agent cannot be dumped on demand, and a dump that fails skips the run with the reason recorded. Source and target have to share their dump format: a server of the same type, or within the MySQL family — a **Shopware** dump restores onto a **MySQL** or **MariaDB** server, and a dump of either engine restores onto a **Shopware** server. MySQL and MariaDB themselves stay apart (see [MySQL ↔ MariaDB restores](./database-servers.md#mysql--mariadb)).

