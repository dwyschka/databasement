import { ArrowTopRightOnSquareIcon, XCircleIcon } from '@heroicons/react/24/outline';
import { useEffect, useState } from 'react';

import { store as phpMyAdminLink } from '@/actions/App/Http/Controllers/Web/DatabaseServer/DatabaseServerPhpMyAdminController';
import { CopyInput } from '@/components/copy-input';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Modal } from '@/components/ui/modal';
import { Spinner } from '@/components/ui/spinner';
import { useJsonAction } from '@/hooks/use-json-action';
import { __ } from '@/lib/i18n';

export interface PhpMyAdminTarget {
    id: string;
    name: string;
}

interface PhpMyAdminLink {
    url: string;
    username: string;
    password: string;
}

/**
 * An externally hosted phpMyAdmin, linked from a server: it opens in a new
 * tab with host, port and username pre-filled by the URL. phpMyAdmin has
 * treated a password in the URL as a login-CSRF vector since 5.1, so the
 * credentials are shown here to paste in instead.
 *
 * The link and credentials are read when the dialog opens
 * (DatabaseServerPhpMyAdminController), not carried in the page props: a list
 * of servers should not ship every password to the browser.
 */
export function PhpMyAdminModal({ server, onClose }: { server: PhpMyAdminTarget | null; onClose: () => void }) {
    return (
        <Modal
            open={server !== null}
            onClose={onClose}
            label={server ? __('phpMyAdmin: :name', { name: server.name }) : undefined}
            boxClassName="max-w-md"
        >
            {server && <PhpMyAdminBody key={server.id} server={server} onClose={onClose} />}
        </Modal>
    );
}

function PhpMyAdminBody({ server, onClose }: { server: PhpMyAdminTarget; onClose: () => void }) {
    const link = useJsonAction<Record<string, never>, PhpMyAdminLink>();
    const [value, setValue] = useState<PhpMyAdminLink | null>(null);
    const [failed, setFailed] = useState(false);

    const open = () => {
        link.run({}, { route: phpMyAdminLink(server.id), onSuccess: (result) => setValue(result) }).catch(() => setFailed(true));
    };

    useEffect(() => {
        open();
        // Read once per server.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <div className="flex flex-col gap-4">
            <div>
                <h2 className="text-lg font-bold">{__('Open in phpMyAdmin')}</h2>
                <p className="mt-1 text-sm text-base-content/70">
                    {__('phpMyAdmin opens in a new tab with host, port and username pre-filled. Paste the password below to log in.')}
                </p>
            </div>

            {value !== null ? (
                <>
                    <CopyInput label={__('Username')} value={value.username} />
                    <CopyInput label={__('Password')} value={value.password} />

                    <Button label={__('Open phpMyAdmin')} icon={ArrowTopRightOnSquareIcon} href={value.url} external newTab className="btn-primary" />
                </>
            ) : failed ? (
                <Alert
                    icon={XCircleIcon}
                    className="alert-error"
                    title={__('The phpMyAdmin link could not be read.')}
                    actions={
                        <Button
                            label={__('Retry')}
                            className="btn-sm"
                            onClick={() => {
                                setFailed(false);
                                open();
                            }}
                        />
                    }
                />
            ) : (
                <div className="flex justify-center py-6">
                    <Spinner />
                </div>
            )}

            <div className="modal-action">
                <Button label={__('Close')} className="btn-sm" onClick={onClose} />
            </div>
        </div>
    );
}
