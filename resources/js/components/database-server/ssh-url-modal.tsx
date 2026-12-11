import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Modal } from '@/components/ui/modal';
import { __ } from '@/lib/i18n';
import { parseSshUrl, type SshUrlParts } from '@/lib/ssh-url';

interface SshUrlModalProps {
    open: boolean;
    onClose: () => void;
    /** The parts the URL names, to write into the fields. */
    onApply: (parts: SshUrlParts) => void;
}

/**
 * The URL a hosting panel hands out, pasted once to fill the SSH fields:
 * `ssh://user@host:2222`.
 */
export function SshUrlModal({ open, onClose, onApply }: SshUrlModalProps) {
    const [value, setValue] = useState('');
    const parts = parseSshUrl(value);
    const ready = parts !== null && parts.host !== undefined;

    const close = () => {
        setValue('');
        onClose();
    };

    const apply = () => {
        if (!ready) {
            return;
        }

        onApply(parts);
        close();
    };

    return (
        <Modal
            open={open}
            onClose={close}
            title={__('Fill in from an SSH URL')}
            separator
            actions={
                <>
                    <Button label={__('Cancel')} onClick={close} />
                    <Button label={__('Fill in fields')} className="btn-primary" disabled={!ready} onClick={apply} />
                </>
            }
        >
            <Input
                label={__('SSH URL')}
                placeholder="ssh://ssh_user@bastion.example.com:22"
                autoComplete="off"
                value={value}
                hint={ready ? summary(parts) : undefined}
                error={value.trim() !== '' && !ready ? __('That is not an SSH URL.') : undefined}
                onChange={(event) => setValue(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        apply();
                    }
                }}
            />
        </Modal>
    );
}

/** What the URL says, as it will end up in the fields. */
function summary(parts: SshUrlParts): string {
    return `${parts.username !== undefined ? `${parts.username}@` : ''}${parts.host}${parts.port !== undefined ? `:${parts.port}` : ''}`;
}
