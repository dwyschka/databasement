/**
 * Reads the `ssh://user@host:port` URL hosting panels hand out, so the SSH
 * fields can be filled from one paste instead of four.
 *
 * Parsing is forgiving because it runs while the field is typed: a URL that is
 * still incomplete yields whatever it already tells us, and text that is not an
 * SSH URL at all yields null so the fields are left alone.
 */

export interface SshUrlParts {
    username?: string;
    password?: string;
    host?: string;
    port?: string;
}

const SSH_SCHEME = /^ssh:\/\//i;

export function parseSshUrl(value: string): SshUrlParts | null {
    const trimmed = value.trim();
    if (!SSH_SCHEME.test(trimmed)) {
        return null;
    }

    let url: URL;
    try {
        url = new URL(trimmed);
    } catch {
        return null;
    }

    const parts: SshUrlParts = {};

    if (url.username !== '') {
        parts.username = decodePart(url.username);
    }
    if (url.password !== '') {
        parts.password = decodePart(url.password);
    }

    // An IPv6 literal keeps its brackets in the URL; ssh wants it bare.
    const host = url.hostname.replace(/^\[(.*)\]$/, '$1');
    if (host !== '') {
        parts.host = host;
    }
    if (url.port !== '') {
        parts.port = url.port;
    }

    return parts;
}

/** A `%`-escaped user or password; left as typed when it does not decode. */
function decodePart(value: string): string {
    try {
        return decodeURIComponent(value);
    } catch {
        return value;
    }
}
