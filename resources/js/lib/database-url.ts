import { decodeUrlPart, unbracketHost } from './url-parts';

/**
 * Reads the connection URL a database operator copies from their hosting
 * panel or `docker run` line, so the connection fields can be filled from one
 * paste: `mysql://user:secret@db.example.com:3306/app`.
 *
 * Parsing is forgiving because it runs while the field is typed: a URL that is
 * still incomplete yields whatever it already tells us, and text that is not a
 * database URL yields null so the fields are left alone.
 */

export interface DatabaseUrlParts {
    /** The URL's scheme, lowercase: `mysql`, `postgresql`, `mongodb+srv`, ... */
    scheme: string;
    username?: string;
    password?: string;
    host?: string;
    port?: string;
    /** The database (or file) the URL points at, without its slash. */
    database?: string;
    /** MongoDB's `?authSource=` parameter. */
    authSource?: string;
}

/** The schemes worth reading, since a URL for anything else is not a database. */
const SCHEMES = new Set([
    'mysql',
    'mysql2',
    'mariadb',
    'postgres',
    'postgresql',
    'pgsql',
    'mongodb',
    'mongodb+srv',
    'redis',
    'rediss',
    'mssql',
    'sqlserver',
    'firebird',
]);

const URL_START = /^([a-z][a-z0-9+.-]*):\/\//i;

export function parseDatabaseUrl(value: string): DatabaseUrlParts | null {
    const trimmed = value.trim();
    const scheme = URL_START.exec(trimmed)?.[1]?.toLowerCase();

    if (scheme === undefined || !SCHEMES.has(scheme)) {
        return null;
    }

    let url: URL;
    try {
        url = new URL(trimmed);
    } catch {
        return null;
    }

    const parts: DatabaseUrlParts = { scheme };

    if (url.username !== '') {
        parts.username = decodeUrlPart(url.username);
    }
    if (url.password !== '') {
        parts.password = decodeUrlPart(url.password);
    }

    const host = unbracketHost(url.hostname);
    if (host !== '') {
        parts.host = host;
    }
    if (url.port !== '') {
        parts.port = url.port;
    }

    const database = decodeUrlPart(url.pathname.replace(/^\//, ''));
    if (database !== '') {
        parts.database = database;
    }

    const authSource = url.searchParams.get('authSource');
    if (authSource !== null && authSource !== '') {
        parts.authSource = authSource;
    }

    return parts;
}

/** Whether the URL names a `mongodb+srv` seed list, which resolves its host from DNS. */
export function isSrvUrl(parts: DatabaseUrlParts): boolean {
    return parts.scheme === 'mongodb+srv';
}
