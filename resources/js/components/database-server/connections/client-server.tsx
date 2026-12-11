import { LinkIcon } from '@heroicons/react/24/outline';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PasswordInput } from '@/components/ui/password-input';
import { isSrvUrl, type DatabaseUrlParts } from '@/lib/database-url';
import { __ } from '@/lib/i18n';

import { DatabaseUrlModal } from '../database-url-modal';
import type { ServerFormData } from '../types';
import type { ConnectionProps } from './connection-props';

/**
 * Host, port and credentials: the whole connection of the client-server
 * types (MSSQL, Firebird), and the start of the others.
 */
export function ClientServerConnection({ data, errors, update, type, editing, showPort = true }: ConnectionProps & { showPort?: boolean }) {
    const [urlModal, setUrlModal] = useState(false);

    /**
     * The URL fills what it names and leaves the rest alone. The database it
     * points at and how MongoDB authenticates are only fields of their own for
     * the types that have them.
     */
    const applyUrl = (parts: DatabaseUrlParts) => {
        const filled: Partial<ServerFormData> = {};
        if (parts.username !== undefined) {
            filled.username = parts.username;
        }
        if (parts.password !== undefined) {
            filled.password = parts.password;
        }
        if (parts.host !== undefined) {
            filled.host = parts.host;
        }
        if (parts.port !== undefined) {
            filled.port = parts.port;
        }
        if (parts.database !== undefined && type.value === 'postgres') {
            filled.connection_database = parts.database;
        }
        if (parts.authSource !== undefined && type.value === 'mongodb') {
            filled.auth_source = parts.authSource;
        }
        if (type.value === 'mongodb') {
            // A seed list resolves its host and port from DNS, a plain URL does not.
            filled.srv_enabled = isSrvUrl(parts);
        }

        if (Object.keys(filled).length > 0) {
            update(filled);
        }
    };

    return (
        <>
            <DatabaseUrlModal open={urlModal} onClose={() => setUrlModal(false)} onApply={applyUrl} />

            <div className="grid gap-4 md:grid-cols-2">
                <Input
                    aria-label={__('Host')}
                    label={
                        <span className="inline-flex items-center gap-1">
                            {__('Host')}
                            <Button
                                className="btn-circle btn-ghost btn-xs"
                                icon={LinkIcon}
                                tooltip={__('Fill in from a database URL')}
                                onClick={() => setUrlModal(true)}
                            />
                        </span>
                    }
                    placeholder={__('e.g., localhost or 192.168.1.100')}
                    required
                    value={data.host}
                    error={errors.host}
                    onChange={(event) => update({ host: event.target.value })}
                />
                {showPort && (
                    <Input
                        label={__('Port')}
                        placeholder={__('e.g., 3306')}
                        type="number"
                        min="1"
                        max="65535"
                        required
                        value={data.port}
                        error={errors.port}
                        onChange={(event) => update({ port: event.target.value })}
                    />
                )}
            </div>

            <div className="grid gap-4 md:grid-cols-2">
                <Input
                    label={__('Username')}
                    placeholder={type.optionalCredentials ? __('Optional (for authenticated servers)') : __('Database username')}
                    required={!type.optionalCredentials}
                    autoComplete="off"
                    value={data.username}
                    error={errors.username}
                    onChange={(event) => update({ username: event.target.value })}
                />
                <PasswordInput
                    label={__('Password')}
                    placeholder={editing ? __('Leave blank to keep current') : __('Database password')}
                    required={!editing && !type.optionalCredentials}
                    autoComplete="off"
                    value={data.password}
                    error={errors.password}
                    onChange={(event) => update({ password: event.target.value })}
                />
            </div>
        </>
    );
}
