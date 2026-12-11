import { act, render, screen, waitFor } from '@testing-library/react';

import { fakeHttp, firstRequest } from '@tests/fake-http';
import { PhpMyAdminModal } from '@/components/database-server/phpmyadmin-modal';

const server = { id: 'server-1', name: 'Production MySQL' };

const link = {
    url: 'https://phpmyadmin.example.com/?server=db.example.com&port=3306&user=shop_user',
    username: 'shop_user',
    password: 'secret',
};

describe('phpMyAdmin modal', () => {
    it('reads the link on open and shows the credentials to paste', async () => {
        const request = fakeHttp(() => ({ body: link }));

        render(<PhpMyAdminModal server={server} onClose={() => undefined} />);

        expect(await screen.findByRole('textbox', { name: 'Username' })).toHaveValue('shop_user');
        expect(screen.getByRole('textbox', { name: 'Password' })).toHaveValue('secret');
        expect(screen.getByRole('link', { name: /Open phpMyAdmin/ })).toHaveAttribute('href', link.url);

        // The link and the credentials are read for this server, not shipped with the page.
        expect(firstRequest(request).url).toContain('server-1');
    });

    it('offers a retry when the link cannot be read', async () => {
        const request = fakeHttp(() => ({ status: 500, body: { message: 'nope' } }));

        render(<PhpMyAdminModal server={server} onClose={() => undefined} />);

        expect(await screen.findByText('The phpMyAdmin link could not be read.')).toBeInTheDocument();

        request.mockClear();
        await act(async () => {
            screen.getByRole('button', { name: 'Retry' }).click();
        });

        await waitFor(() => expect(request).toHaveBeenCalledTimes(1));
    });
});
