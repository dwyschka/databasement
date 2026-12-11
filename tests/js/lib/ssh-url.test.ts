import { parseSshUrl } from '@/lib/ssh-url';

describe('parseSshUrl', () => {
    it('reads the URL a host hands out', () => {
        expect(parseSshUrl('ssh://muehle_nimbits@s43s30.meinserver.io')).toEqual({
            username: 'muehle_nimbits',
            host: 's43s30.meinserver.io',
        });
    });

    it('reads an explicit port', () => {
        expect(parseSshUrl('ssh://deploy@bastion.example.com:2222')).toEqual({
            username: 'deploy',
            host: 'bastion.example.com',
            port: '2222',
        });
    });

    it('reads a password, escaped or not', () => {
        expect(parseSshUrl('ssh://deploy:pa%40ss@bastion.example.com:22')).toEqual({
            username: 'deploy',
            password: 'pa@ss',
            host: 'bastion.example.com',
            port: '22',
        });
    });

    it('ignores surrounding blanks, a path and the scheme’s case', () => {
        expect(parseSshUrl('  SSH://deploy@bastion.example.com/var/www  ')).toEqual({
            username: 'deploy',
            host: 'bastion.example.com',
        });
    });

    it('drops the brackets of an IPv6 literal', () => {
        expect(parseSshUrl('ssh://deploy@[::1]:2222')).toEqual({ username: 'deploy', host: '::1', port: '2222' });
    });

    it('reads what has been typed so far', () => {
        expect(parseSshUrl('ssh://')).toEqual({});
        expect(parseSshUrl('ssh://deploy@')).toBeNull();
        expect(parseSshUrl('ssh://deploy@bastion')).toEqual({ username: 'deploy', host: 'bastion' });
    });

    it('leaves the fields alone for anything that is not an SSH URL', () => {
        expect(parseSshUrl('')).toBeNull();
        expect(parseSshUrl('bastion.example.com')).toBeNull();
        expect(parseSshUrl('deploy@bastion.example.com:22')).toBeNull();
        expect(parseSshUrl('https://bastion.example.com')).toBeNull();
    });
});
