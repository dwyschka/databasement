import { useForm } from '@inertiajs/react';

import { store, update } from '@/actions/App/Http/Controllers/Web/Configuration/BackupScheduleController';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Choices } from '@/components/ui/choices';
import { Input } from '@/components/ui/input';
import { Modal } from '@/components/ui/modal';
import { useCronDescription } from '@/hooks/use-cron-description';
import type { SelectOption } from '@/components/ui/select';
import { __ } from '@/lib/i18n';
import { useClearErrorsOnChange } from '@/hooks/use-clear-errors-on-change';

/** A webhook one can attach to a schedule, with the events it listens to. */
export interface ScheduleWebhookOption extends SelectOption {
    events: { value: string; label: string }[];
}

/** A webhook called when a schedule runs, and the events it is called for. */
export interface ScheduleWebhook {
    id: string;
    name: string;
    events: string[];
}

export interface ScheduleDraft {
    id: string | null;
    name: string;
    expression: string;
    description: string | null;
    /** Webhooks called when this schedule runs. */
    webhooks: ScheduleWebhook[];
}

/**
 * Add a schedule (`schedule.id` null) or edit one, mounted while open.
 */
export function BackupScheduleModal({
    schedule,
    webhooks,
    onClose,
}: {
    schedule: ScheduleDraft;
    /** The webhooks that listen to schedule events, with the events they listen to. */
    webhooks: ScheduleWebhookOption[];
    onClose: () => void;
}) {
    const form = useForm({
        name: schedule.name,
        expression: schedule.expression,
        webhooks: schedule.webhooks,
    });
    useClearErrorsOnChange(form);
    const description = useCronDescription(form.data.expression, schedule.description);

    const eventsOf = (id: string) => webhooks.find((option) => String(option.value) === id)?.events ?? [];

    /** Pick the webhooks: a new one is called for every event it listens to. */
    const pickWebhooks = (ids: string[]) => {
        const kept = ids.map((id) => {
            const chosen = form.data.webhooks.find((webhook) => webhook.id === id);

            return {
                id,
                name: chosen?.name ?? String(webhooks.find((option) => String(option.value) === id)?.label ?? id),
                events: chosen?.events ?? eventsOf(id).map((event) => event.value),
            };
        });

        form.setData('webhooks', kept);
    };

    /** Turn one schedule event on or off for a webhook; never all of them off. */
    const toggleEvent = (id: string, event: string, enabled: boolean) => {
        form.setData(
            'webhooks',
            form.data.webhooks.map((webhook) => {
                if (webhook.id !== id) {
                    return webhook;
                }

                const events = enabled ? [...webhook.events, event] : webhook.events.filter((value) => value !== event);

                return events.length === 0 ? webhook : { ...webhook, events };
            }),
        );
    };

    const save = () => form.submit(schedule.id ? update(schedule.id) : store(), { preserveState: true, preserveScroll: true, onSuccess: onClose });

    return (
        <Modal
            open
            onClose={onClose}
            persistent={form.processing}
            title={schedule.id ? __('Edit Schedule') : __('Add Schedule')}
            actions={
                <>
                    <Button label={__('Cancel')} disabled={form.processing} onClick={onClose} />
                    <Button label={__('Save')} className="btn-primary" loading={form.processing} onClick={save} />
                </>
            }
        >
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
            >
                <Input
                    label={__('Name')}
                    placeholder={__('e.g., Every 3 Hours')}
                    required
                    value={form.data.name}
                    error={form.errors.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                />
                <div>
                    <Input
                        label={__('Cron Expression')}
                        placeholder={__('e.g., 0 */3 * * *')}
                        value={form.data.expression}
                        error={form.errors.expression}
                        onChange={(event) => form.setData('expression', event.target.value)}
                    />
                    {form.data.expression.trim() === '' ? (
                        <div className="mt-1 fieldset-label text-xs">{__('Leave empty for a manual-only schedule that never runs on its own.')}</div>
                    ) : (
                        <div className="mt-1 fieldset-label text-xs" aria-live="polite">
                            {description === null ? __('Invalid cron expression.') : description}
                        </div>
                    )}
                </div>
                <Choices
                    label={__('Webhooks')}
                    placeholder={__('No webhook — nothing is called')}
                    hint={__(
                        'Called once per run of this schedule. Pick below which events call each of them. Manage them in Configuration → Webhooks.',
                    )}
                    options={webhooks}
                    value={form.data.webhooks.map((webhook) => webhook.id)}
                    error={form.errors.webhooks}
                    onChange={pickWebhooks}
                />
                {form.data.webhooks.length > 0 && (
                    <div className="space-y-3 rounded-box border border-base-300 p-3">
                        {form.data.webhooks.map((webhook) => (
                            <div key={webhook.id} className="space-y-1">
                                <div className="text-sm font-medium">{webhook.name}</div>
                                {eventsOf(webhook.id).map((event) => (
                                    <Checkbox
                                        key={event.value}
                                        label={event.label}
                                        checked={webhook.events.includes(event.value)}
                                        disabled={webhook.events.length === 1 && webhook.events.includes(event.value)}
                                        onChange={(checked) => toggleEvent(webhook.id, event.value, checked)}
                                    />
                                ))}
                            </div>
                        ))}
                    </div>
                )}
                <button type="submit" hidden disabled={form.processing} />
            </form>
        </Modal>
    );
}
