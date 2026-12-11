import { isSrvUrl, parseDatabaseUrl } from '@/lib/database-url';

describe('parseDatabaseUrl', () => {
    it('reads a MySQL URL', () => {
        expect(parseDatabaseUrl('mysql://db_user:secret@db.example.com:3306/app')).toEqual({
            scheme: 'mysql',
            username: 'db_user',
            password: 'secret',
            host: 'db.example.com',
            port: '3306',
            database: 'app',
        });
    });

    it('reads PostgreSQL with an escaped password and a query string', () => {
        expect(parseDatabaseUrl('postgresql://app:pa%40ss@db.example.com:5432/shop?sslmode=require')).toEqual({
            scheme: 'postgresql',
            username: 'app',
            password: 'pa@ss',
            host: 'db.example.com',
            port: '5432',
            database: 'shop',
        });
    });

    it('reads a MongoDB seed list, which has no port', () => {
        const parts = parseDatabaseUrl('mongodb+srv://atlas:pw@cluster0.mongodb.net/app?authSource=admin');

        expect(parts).toEqual({
            scheme: 'mongodb+srv',
            username: 'atlas',
            password: 'pw',
            host: 'cluster0.mongodb.net',
            database: 'app',
            authSource: 'admin',
        });
        expect(parts !== null && isSrvUrl(parts)).toBe(true);
    });

    it('leaves out what the URL does not name', () => {
        expect(parseDatabaseUrl('redis://cache.example.com:6379')).toEqual({
            scheme: 'redis',
            host: 'cache.example.com',
            port: '6379',
        });
    });

    it('ignores surrounding blanks and the scheme’s case', () => {
        expect(parseDatabaseUrl('  MYSQL://app@db  ')).toEqual({ scheme: 'mysql', username: 'app', host: 'db' });
    });

    it('drops the brackets of an IPv6 literal', () => {
        expect(parseDatabaseUrl('mysql://app@[::1]:3306/app')).toEqual({
            scheme: 'mysql',
            username: 'app',
            host: '::1',
            port: '3306',
            database: 'app',
        });
    });

    it('reads what has been typed so far', () => {
        expect(parseDatabaseUrl('mysql://')).toEqual({ scheme: 'mysql' });
        expect(parseDatabaseUrl('mysql://app@')).toBeNull();
        expect(parseDatabaseUrl('mysql://app@db')).toEqual({ scheme: 'mysql', username: 'app', host: 'db' });
    });

    it('leaves the fields alone for anything that is no database URL', () => {
        expect(parseDatabaseUrl('')).toBeNull();
        expect(parseDatabaseUrl('db.example.com:3306')).toBeNull();
        expect(parseDatabaseUrl('https://db.example.com')).toBeNull();
    });
});
