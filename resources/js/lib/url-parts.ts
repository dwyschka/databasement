/**
 * The pieces the URL parsers of the forms share: a `%`-escaped user, password
 * or path segment, and the host of an IPv6 literal.
 */

/** The decoded text, or what was typed when it does not decode. */
export function decodeUrlPart(value: string): string {
    try {
        return decodeURIComponent(value);
    } catch {
        return value;
    }
}

/** `[::1]` is how a URL writes an IPv6 literal; clients want it bare. */
export function unbracketHost(host: string): string {
    return host.replace(/^\[(.*)\]$/, '$1');
}
