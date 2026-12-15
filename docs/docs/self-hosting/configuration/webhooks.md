---
sidebar_position: 5
---

# Webhooks

A webhook calls an HTTP endpoint when a backup, a restore or a backup schedule runs, so another system can react to it — start a sync, warm a cache, kick off a deployment.

Webhooks are defined once under **Configuration → Webhooks** and then attached where they should fire:

- on a **backup configuration** (Configuration of a database server → the backup card), for its dumps
- on a **backup schedule** (Configuration → Backup → *Edit* on a schedule), for its runs — and per webhook, for which of the schedule events it is called
- on a **scheduled restore**, for its runs
- in the **restore wizard**, for that one restore

Each webhook has a name, the endpoint URL, an optional signing secret, the events it subscribes to, and an on/off switch. The **Send test event** button delivers a sample payload without touching any backup.

## Events

| Event | Fires |
| --- | --- |
| `backup.started` | when a dump is handed to the queue or its agent, before it runs |
| `backup.success` | after a dump of the backup configuration finished uploading |
| `backup.failed` | when a dump of the backup configuration failed |
| `restore.started` | when a restore is handed to the queue or its agent, before it runs |
| `restore.success` | after a restore finished |
| `restore.failed` | when a restore failed |
| `schedule.started` | when a backup schedule starts a run, before its backups are queued |
| `schedule.finished` | after every backup the schedule triggered was queued for the run |
| `schedule.failed` | when the run of a backup schedule could not be started |

`*.started` fires once per run, as the run is queued — hook it to react before the dump or restore touches the database, for example to put the target into maintenance mode. Its payload carries the same identifiers as the finished event; the snapshot fields (`filename`, `size_bytes`, `started_at`) are still empty at that point, so read them from the matching `*.success` event.

`schedule.*` fires **once per run of the schedule**, not once per backup it triggers. A schedule event is only sent to the webhooks attached to that schedule, and only to those attached for that event: pick the events under the webhook in the schedule dialog, so a webhook that listens to all three events can still be called for one of them on a given schedule. A webhook copied into a schedule starts out attached for every schedule event it subscribes to, and at least one event always stays chosen.

A webhook only receives the events it is subscribed to, and only from the backups, restores and schedules it is attached to. Deliveries run on the queue (three attempts, ten seconds apart), so a slow endpoint never delays the backup or restore itself.

## Request

```http
POST /hooks/databasement HTTP/1.1
Content-Type: application/json
X-Webhook-Event: backup.success
X-Webhook-Signature: sha256=5f0d…  # only with a signing secret
```

```json
{
  "event": "backup.success",
  "occurred_at": "2026-01-31T02:05:11+00:00",
  "server": { "id": "01J…", "name": "Production", "database_type": "mysql" },
  "backup": { "id": "01J…" },
  "database": "app",
  "snapshot": {
    "id": "01J…",
    "filename": "app-2026-01-31.sql.gz",
    "size_bytes": 10485760,
    "started_at": "2026-01-31T02:00:00+00:00"
  }
}
```

Restore events carry the restore, its source snapshot and its target instead:

```json
{
  "event": "restore.success",
  "occurred_at": "2026-01-31T03:00:00+00:00",
  "restore": { "id": "01J…", "scheduled_restore_id": "01J…" },
  "source": {
    "server": { "id": "01J…", "name": "Production", "database_type": "mysql" },
    "database": "app",
    "snapshot_id": "01J…"
  },
  "target": {
    "server": { "id": "01J…", "name": "Staging", "database_type": "mysql" },
    "database": "app_staging"
  }
}
```

Schedule events carry the schedule and the backups the run triggered, with the snapshots each of them created; `schedule.finished` also counts the dumps that failed (`failed_backups`), and `schedule.failed` carries an `error` instead:

```json
{
  "event": "schedule.finished",
  "occurred_at": "2026-01-31T02:10:00+00:00",
  "schedule": { "id": "01J…", "name": "Nightly", "expression": "0 2 * * *" },
  "backups": [
    {
      "id": "01J…",
      "server": { "id": "01J…", "name": "Production", "database_type": "mysql" },
      "snapshot_ids": ["01J…"]
    }
  ],
  "failed_backups": 0
}
```

Any answer with a `2xx` status marks the delivery as done; anything else is retried. Redirects are refused rather than followed.

## Verifying the signature

The `X-Webhook-Signature` header is `sha256=` followed by the HMAC-SHA256 of the raw request body, keyed with the webhook's signing secret:

```php
$expected = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

if (! hash_equals($expected, $request->header('X-Webhook-Signature', ''))) {
    abort(401);
}
```

Use the raw body, not a decoded-and-re-encoded copy: the signature covers the exact bytes sent.

## Troubleshooting

- Deliveries are queued, so the `worker` service (or your queue worker) has to run.
- A failed delivery is logged as `Webhook delivery failed` with the webhook id and the error.
- The **Send test event** button sends immediately and reports the HTTP status of a failure; the response body is never shown, since it may echo the endpoint's secret.
