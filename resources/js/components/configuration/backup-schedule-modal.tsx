import { useForm } from '@inertiajs/react';

import { store, update } from '@/actions/App/Http/Controllers/Web/Configuration/BackupScheduleController';
import { Button } from '@/components/ui/button';
import { Choices } from '@/components/ui/choices';
import { Input } from '@/components/ui/input';
import { Modal } from '@/components/ui/modal';
import { useCronDescription } from '@/hooks/use-cron-description';
import type { SelectOption } from '@/components/ui/select';
import { __ } from '@/lib/i18n';
import { useClearErrorsOnChange } from '@/hooks/use-clear-errors-on-change';

export interface ScheduleDraft {
    id: string | null;
    name: string;
    expression: string;
    description: string | null;
    /** Webhooks called when this schedule runs. */
    webhook_ids: string[];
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
    /** The webhooks that listen to schedule events. */
    webhooks: SelectOption[];
    onClose: () => void;
}) {
    const form = useForm({
        name: schedule.name,
        expression: schedule.expression,
        webhook_ids: schedule.webhook_ids,
    });
    useClearErrorsOnChange(form);
    const description = useCronDescription(form.data.expression, schedule.description);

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
                        'Called once per run of this schedule, before and after its backups are triggered. Manage them in Configuration → Webhooks.',
                    )}
                    options={webhooks}
                    value={form.data.webhook_ids}
                    error={form.errors.webhook_ids}
                    onChange={(ids) => form.setData('webhook_ids', ids)}
                />
                <button type="submit" hidden disabled={form.processing} />
            </form>
        </Modal>
    );
}
