import { __ } from '@/lib/i18n';
import { parseSshUrl, type SshUrlParts } from '@/lib/ssh-url';

import { UrlFillModal } from './url-fill-modal';

interface SshUrlModalProps {
    open: boolean;
    onClose: () => void;
    /** The parts the URL names, to write into the fields. */
    onApply: (parts: SshUrlParts) => void;
}

/** The URL a hosting panel hands out, pasted once to fill the SSH fields: `ssh://user@host:2222`. */
export function SshUrlModal({ open, onClose, onApply }: SshUrlModalProps) {
    return (
        <UrlFillModal
            open={open}
            onClose={onClose}
            title={__('Fill in from an SSH URL')}
            label={__('SSH URL')}
            placeholder="ssh://ssh_user@bastion.example.com:22"
            invalid={__('That is not an SSH URL.')}
            parse={parseSshUrl}
            complete={(parts) => parts.host !== undefined}
            describe={describe}
            onApply={onApply}
        />
    );
}

/** What the URL says, as it will end up in the fields. */
function describe(parts: SshUrlParts): string {
    return `${parts.username !== undefined ? `${parts.username}@` : ''}${parts.host}${parts.port !== undefined ? `:${parts.port}` : ''}`;
}
