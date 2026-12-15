<?php

namespace App\Models;

use App\Support\Formatters;
use Database\Factories\BackupScheduleFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin IdeHelperBackupSchedule
 */
class BackupSchedule extends Model
{
    /** @use HasFactory<BackupScheduleFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'expression',
    ];

    /**
     * Human label combining the schedule name, the raw cron expression, and a
     * natural-language translation of it. Used wherever a schedule is shown
     * inline (select options, summaries) so the formatting stays consistent.
     */
    public function displayLabel(): string
    {
        if ($this->isManual()) {
            return $this->name.' — '.$this->cronTranslation();
        }

        return $this->name.' — '.$this->expression.' ('.$this->cronTranslation().')';
    }

    /**
     * Natural-language translation of the cron expression (e.g. "At 02:00").
     */
    public function cronTranslation(): string
    {
        if ($this->isManual()) {
            return __('Never (manual only)');
        }

        return Formatters::cronTranslation((string) $this->expression);
    }

    /**
     * A schedule without an expression is never triggered by the scheduler;
     * whatever uses it only runs when it is started by hand.
     */
    public function isManual(): bool
    {
        return $this->expression === null || trim($this->expression) === '';
    }

    /**
     * @return HasMany<Backup, BackupSchedule>
     */
    public function backups(): HasMany
    {
        return $this->hasMany(Backup::class);
    }

    /**
     * The webhooks called when this schedule runs, once per run.
     *
     * @return BelongsToMany<Webhook, BackupSchedule>
     */
    public function webhooks(): BelongsToMany
    {
        return $this->belongsToMany(Webhook::class);
    }

    /**
     * @return HasMany<ScheduledRestore, BackupSchedule>
     */
    public function scheduledRestores(): HasMany
    {
        return $this->hasMany(ScheduledRestore::class);
    }
}
