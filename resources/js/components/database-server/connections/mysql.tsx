import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';

import { ClientServerConnection } from './client-server';
import type { ConnectionProps } from './connection-props';

export function MysqlConnection(props: ConnectionProps) {
    return (
        <>
            <ClientServerConnection {...props} />
            <Checkbox
                label={__('Use SSL')}
                hint={__(
                    'Required for servers that enforce TLS, such as Amazon RDS with require_secure_transport. The server certificate is not verified.',
                )}
                checked={props.data.ssl_enabled}
                error={props.errors.ssl_enabled}
                onChange={(checked) => props.update({ ssl_enabled: checked })}
            />
            <Checkbox
                label={__('Open in phpMyAdmin')}
                hint={__(
                    'Adds an action that links out to an externally hosted phpMyAdmin instance, with host, port and username pre-filled. It also works for servers only reachable through an SSH tunnel.',
                )}
                checked={props.data.phpmyadmin_enabled}
                error={props.errors.phpmyadmin_enabled}
                onChange={(checked) => props.update({ phpmyadmin_enabled: checked })}
            />
            {props.data.phpmyadmin_enabled && (
                <Input
                    label={__('phpMyAdmin URL')}
                    placeholder="https://phpmyadmin.example.com/"
                    hint={__('Where the instance is reachable from your browser.')}
                    value={props.data.phpmyadmin_url}
                    error={props.errors.phpmyadmin_url}
                    onChange={(event) => props.update({ phpmyadmin_url: event.target.value })}
                />
            )}
        </>
    );
}
