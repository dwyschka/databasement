import { BoltIcon, PaperAirplaneIcon, PencilSquareIcon, PlusIcon, TrashIcon } from '@heroicons/react/24/outline';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import { destroy } from '@/actions/App/Http/Controllers/Web/Configuration/WebhookController';
import { store as sendTest } from '@/actions/App/Http/Controllers/Web/Configuration/WebhookTestController';
import { CardHeading } from '@/components/card-heading';
import { WebhookModal, type WebhookEventOption, type WebhookRow } from '@/components/configuration/webhook-modal';
import { DeleteConfirmationModal } from '@/components/delete-confirmation-modal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { DataTable, type Column } from '@/components/ui/data-table';
import { configurationLayout } from '@/layouts/configuration-layout';
import { __, trans_choice } from '@/lib/i18n';

export interface Props {
    webhooks: WebhookRow[];
    events: WebhookEventOption[];
    can: { manage: boolean };
}

export default function WebhookConfiguration({ webhooks, events, can }: Props) {
    const [editing, setEditing] = useState<WebhookRow | 'new' | null>(null);
    const [deleting, setDeleting] = useState<WebhookRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = useState(false);
    const [testing, setTesting] = useState<string | null>(null);

    const columns: Column<WebhookRow>[] = [
        {
            key: 'name',
            label: __('Name'),
            render: (webhook) => (
                <div className="flex min-w-0 flex-col">
                    <span className="font-medium">{webhook.name}</span>
                    <span className="truncate font-mono text-xs text-base-content/60">{webhook.url}</span>
                </div>
            ),
        },
        {
            key: 'events',
            label: __('Events'),
            render: (webhook) => (
                <div className="flex flex-wrap gap-1">
                    {webhook.events.map((event) => (
                        <Badge key={event.value} value={event.label} className="badge-ghost whitespace-nowrap" />
                    ))}
                </div>
            ),
        },
        {
            key: 'uses',
            label: __('Used by'),
            render: (webhook) => (
                <div className="flex flex-wrap gap-1 text-xs text-base-content/60">
                    <span>{trans_choice(':count backup|:count backups', webhook.uses.backups)}</span>
                    <span aria-hidden="true">·</span>
                    <span>{trans_choice(':count scheduled restore|:count scheduled restores', webhook.uses.scheduledRestores)}</span>
                </div>
            ),
        },
        {
            key: 'enabled',
            label: __('Status'),
            render: (webhook) => (
                <Badge value={webhook.enabled ? __('Enabled') : __('Disabled')} className={webhook.enabled ? 'badge-success' : 'badge-ghost'} />
            ),
        },
    ];

    const test = (webhook: WebhookRow) =>
        router.visit(sendTest(webhook.id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setTesting(webhook.id),
            onFinish: () => setTesting(null),
        });

    return (
        <>
            <Head title={__('Configuration')} />

            <Card shadow className="min-w-0">
                <CardHeading
                    title={__('Webhooks')}
                    subtitle={__('Call an HTTP endpoint when a backup or a restore of the configurations it is attached to finishes or fails.')}
                    docs="self-hosting/configuration/webhooks"
                >
                    {can.manage && (
                        <Button label={__('Add Webhook')} icon={PlusIcon} className="btn-primary btn-sm" onClick={() => setEditing('new')} />
                    )}
                </CardHeading>

                <DataTable
                    columns={columns}
                    rows={webhooks}
                    rowKey={(webhook) => webhook.id}
                    empty={__('No webhooks configured.')}
                    actions={(webhook) =>
                        can.manage && (
                            <div className="flex flex-nowrap justify-end gap-1">
                                <Button
                                    icon={PaperAirplaneIcon}
                                    tooltip={__('Send test event')}
                                    className="btn-ghost btn-xs"
                                    loading={testing === webhook.id}
                                    onClick={() => test(webhook)}
                                />
                                <Button
                                    icon={PencilSquareIcon}
                                    tooltip={__('Edit')}
                                    className="btn-ghost btn-xs"
                                    onClick={() => setEditing(webhook)}
                                />
                                <Button
                                    icon={TrashIcon}
                                    tooltip={__('Delete')}
                                    className="btn-ghost text-error btn-xs"
                                    onClick={() => setDeleting(webhook)}
                                />
                            </div>
                        )
                    }
                />
            </Card>

            <p className="mt-4 flex items-start gap-2 text-xs text-base-content/60">
                <BoltIcon className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                {__('Attach webhooks to a backup configuration on its server, to a scheduled restore, or pick them when starting a restore.')}
            </p>

            {editing && <WebhookModal webhook={editing === 'new' ? null : editing} events={events} onClose={() => setEditing(null)} />}

            <DeleteConfirmationModal
                open={deleting !== null}
                title={__('Delete Webhook')}
                message={__('Are you sure you want to delete this webhook? It stops being called by every backup and restore using it.')}
                processing={deleteProcessing}
                onConfirm={() =>
                    deleting &&
                    router.visit(destroy(deleting.id), {
                        preserveScroll: true,
                        onStart: () => setDeleteProcessing(true),
                        onFinish: () => {
                            setDeleteProcessing(false);
                            setDeleting(null);
                        },
                    })
                }
                onClose={() => setDeleting(null)}
            />
        </>
    );
}

WebhookConfiguration.layout = configurationLayout<Props>(() => __('Manage outgoing webhooks for backup and restore events.'));
