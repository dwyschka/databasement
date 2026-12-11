import { __ } from '@/lib/i18n';
import { parseDatabaseUrl, type DatabaseUrlParts } from '@/lib/database-url';

import { UrlFillModal } from './url-fill-modal';

interface DatabaseUrlModalProps {
    open: boolean;
    onClose: () => void;
    /** The parts the URL names, to write into the fields. */
    onApply: (parts: DatabaseUrlParts) => void;
}

/** The connection URL of a database, pasted once to fill host, port and credentials. */
export function DatabaseUrlModal({ open, onClose, onApply }: DatabaseUrlModalProps) {
    return (
        <UrlFillModal
            open={open}
            onClose={onClose}
            title={__('Fill in from a database URL')}
            label={__('Database URL')}
            placeholder="mysql://db_user:secret@db.example.com:3306/app"
            invalid={__('That is not a database URL.')}
            parse={parseDatabaseUrl}
            complete={(parts) => parts.host !== undefined}
            describe={describe}
            onApply={onApply}
        />
    );
}

/** What the URL says, as it will end up in the fields, with its password masked. */
function describe(parts: DatabaseUrlParts): string {
    const credentials = parts.username !== undefined ? `${parts.username}${parts.password !== undefined ? ':****' : ''}@` : '';

    return `${parts.scheme}://${credentials}${parts.host}${parts.port !== undefined ? `:${parts.port}` : ''}${
        parts.database !== undefined ? `/${parts.database}` : ''
    }`;
}
