import { useForm } from '@inertiajs/react';

import { store, update } from '@/actions/App/Http/Controllers/Web/Configuration/WebhookController';
import { Button } from '@/components/ui/button';
import { Choices } from '@/components/ui/choices';
import { Input } from '@/components/ui/input';
import { Modal } from '@/components/ui/modal';
import { PasswordInput } from '@/components/ui/password-input';
import { Toggle } from '@/components/ui/toggle';
import { useClearErrorsOnChange } from '@/hooks/use-clear-errors-on-change';
import { __ } from '@/lib/i18n';

/** An event a webhook can subscribe to (WebhookEvent). */
export interface WebhookEventOption {
    value: string;
    label: string;
    description: string;
}

export interface WebhookRow {
    id: string;
    name: string;
    url: string;
    hasSecret: boolean;
    events: { value: string; label: string }[];
    enabled: boolean;
    uses: { backups: number; scheduledRestores: number };
    can: { update: boolean; delete: boolean };
}

/**
 * Add a webhook (`webhook` null) or edit one, mounted while open.
 */
export function WebhookModal({ webhook, events, onClose }: { webhook: WebhookRow | null; events: WebhookEventOption[]; onClose: () => void }) {
    const form = useForm({
        name: webhook?.name ?? '',
        url: webhook?.url ?? '',
        secret: '',
        events: webhook?.events.map((event) => event.value) ?? [],
        enabled: webhook?.enabled ?? true,
    });
    useClearErrorsOnChange(form);
    const errors = form.errors as Partial<Record<string, string>>;

    const save = () => form.submit(webhook ? update(webhook.id) : store(), { preserveState: true, preserveScroll: true, onSuccess: onClose });

    return (
        <Modal
            open
            onClose={onClose}
            persistent={form.processing}
            title={webhook ? __('Edit Webhook') : __('Add Webhook')}
            boxClassName="max-w-2xl w-11/12"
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
                    placeholder={__('e.g., Start staging sync')}
                    required
                    value={form.data.name}
                    error={errors.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                />
                <Input
                    label={__('URL')}
                    placeholder="https://sync.example.com/hooks/databasement"
                    required
                    value={form.data.url}
                    error={errors.url}
                    hint={__('Called with a POST and a JSON body when a subscribed event happens.')}
                    onChange={(event) => form.setData('url', event.target.value)}
                />
                <PasswordInput
                    label={__('Signing Secret')}
                    placeholder={webhook?.hasSecret ? '********' : ''}
                    value={form.data.secret}
                    error={errors.secret}
                    hint={__('Optional. Signs each request in the X-Webhook-Signature header (HMAC-SHA256 of the body).')}
                    onChange={(event) => form.setData('secret', event.target.value)}
                />
                {webhook?.hasSecret && <p className="text-xs text-base-content/50">{__('Leave the secret blank to keep the stored one.')}</p>}
                <Choices
                    label={__('Events')}
                    placeholder={__('Select the events this webhook is called for')}
                    required
                    options={events.map((event) => ({ value: event.value, label: event.label }))}
                    value={form.data.events}
                    error={errors.events}
                    onChange={(values) => form.setData('events', values)}
                />
                <ul className="space-y-1 text-xs text-base-content/60">
                    {events.map((event) => (
                        <li key={event.value}>
                            <span className="font-mono">{event.value}</span> — {event.description}
                        </li>
                    ))}
                </ul>
                <Toggle
                    label={__('Enabled')}
                    hint={__('Disabled webhooks stay configured but are never called.')}
                    checked={form.data.enabled}
                    onChange={(enabled) => form.setData('enabled', enabled)}
                />
                <button type="submit" hidden disabled={form.processing} />
            </form>
        </Modal>
    );
}
