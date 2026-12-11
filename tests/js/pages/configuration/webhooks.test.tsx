import { screen, within } from '@testing-library/react';

import { props, shared } from '@tests/fixtures/configuration/webhooks/default';
import { props as readOnlyProps } from '@tests/fixtures/configuration/webhooks/read-only';
import { lastVisit, renderPage } from '@tests/render-page';
import WebhookConfiguration from '@/pages/configuration/webhooks';

const [webhook] = props.webhooks as [(typeof props.webhooks)[number]];
const render = (overrides: Partial<typeof props> = {}) =>
    renderPage(WebhookConfiguration, { props: { ...props, ...overrides }, shared, url: '/configuration/webhooks' });
const row = (name: string) => within(within(screen.getByRole('table')).getByText(name).closest('tr')!);

describe('webhook configuration', () => {
    it('lists each webhook with its events and what calls it', () => {
        render();

        expect(row(webhook.name).getByText(webhook.url)).toBeInTheDocument();
        expect(row(webhook.name).getByText('Backup succeeded')).toBeInTheDocument();
        expect(row(webhook.name).getByText('Restore failed')).toBeInTheDocument();
        expect(row(webhook.name).getByText('1 backup')).toBeInTheDocument();
        expect(row(webhook.name).getByText('1 scheduled restore')).toBeInTheDocument();
        expect(row(webhook.name).getByText('Enabled')).toBeInTheDocument();
    });

    it('adds a webhook with the chosen events', async () => {
        const { user, visit } = render();

        await user.click(screen.getByRole('button', { name: 'Add Webhook' }));
        const dialog = within(screen.getByRole('dialog'));

        await user.type(dialog.getByRole('textbox', { name: 'Name' }), 'Staging Sync');
        await user.type(dialog.getByRole('textbox', { name: 'URL' }), 'https://sync.example.com/hooks/staging');
        await user.type(dialog.getByLabelText('Signing Secret'), 'topsecret');

        await user.click(dialog.getByRole('combobox', { name: 'Events' }));
        await user.click(dialog.getByRole('option', { name: 'Backup succeeded' }));

        await user.click(dialog.getByRole('button', { name: 'Save' }));

        expect(lastVisit(visit)).toEqual(
            expect.objectContaining({
                url: '/configuration/webhooks',
                method: 'post',
                data: {
                    name: 'Staging Sync',
                    url: 'https://sync.example.com/hooks/staging',
                    secret: 'topsecret',
                    events: ['backup.success'],
                    enabled: true,
                },
            }),
        );
    });

    it('sends a test event and deletes a webhook', async () => {
        const { user, visit } = render();

        await user.click(row(webhook.name).getByRole('button', { name: 'Send test event' }));
        expect(lastVisit(visit)).toEqual(expect.objectContaining({ url: `/configuration/webhooks/${webhook.id}/test`, method: 'post' }));

        await user.click(row(webhook.name).getByRole('button', { name: 'Delete' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.click(dialog.getByRole('button', { name: 'Delete' }));
        expect(lastVisit(visit)).toEqual(expect.objectContaining({ url: `/configuration/webhooks/${webhook.id}`, method: 'delete' }));
    });

    it('is read-only without the ability', () => {
        renderPage(WebhookConfiguration, { props: readOnlyProps, shared, url: '/configuration/webhooks' });

        expect(screen.queryByRole('button', { name: 'Add Webhook' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Send test event' })).not.toBeInTheDocument();
    });
});
