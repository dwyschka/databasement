<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\User;
use App\Models\Webhook;

/**
 * Authorizes the Configuration → Webhooks screen. Webhooks automatise backups
 * and restores, so they follow the manage-backup-settings ability; the screen
 * itself is readable by every org member.
 */
class WebhookPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Create, edit, delete and test webhooks.
     */
    public function manage(User $user): bool
    {
        return $user->can(Ability::ManageBackupSettings->value);
    }

    public function update(User $user, Webhook $webhook): bool
    {
        return $this->manage($user);
    }

    public function delete(User $user, Webhook $webhook): bool
    {
        return $this->manage($user);
    }
}
