<?php

use App\Enums\Ability;
use App\Models\DatabaseServer;
use App\Models\Snapshot;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->withAbilities([Ability::OperateRestores->value])->create());
});

describe('the picker', function () {
    test('restoring onto a server offers only snapshots of its type', function (string $type) {
        $target = DatabaseServer::factory()->create(['database_type' => $type, 'name' => 'Target']);
        $source = DatabaseServer::factory()->create(['database_type' => $type, 'name' => 'Compatible']);
        $snapshot = Snapshot::factory()->forServer($source)->withFile()->create();
        $other = DatabaseServer::factory()->create(['database_type' => $type === 'mysql' ? 'postgres' : 'mysql', 'name' => 'Incompatible']);
        Snapshot::factory()->forServer($other)->withFile()->create();

        $this->getJson(route('restorable-snapshots.index', ['target_server_id' => $target->id]))
            ->assertOk()
            ->assertJsonPath('target.name', 'Target')
            ->assertJsonPath('target.type', $type)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $snapshot->id)
            ->assertJsonPath('servers', [['value' => $source->id, 'label' => 'Compatible']]);
    })->with(['mysql', 'postgres', 'sqlite', 'firebird']);

    test('a mysql or mariadb target also offers the shopware dumps, and a shopware target offers every mysql family dump', function () {
        $mysql = DatabaseServer::factory()->create(['database_type' => 'mysql', 'name' => 'MySQL']);
        $mariadb = DatabaseServer::factory()->create(['database_type' => 'mariadb', 'name' => 'MariaDB']);
        $shopware = DatabaseServer::factory()->create(['database_type' => 'shopware', 'name' => 'Shopware']);

        $shopwareSnapshot = Snapshot::factory()->forServer($shopware)->withFile()->create();
        $mariadbSnapshot = Snapshot::factory()->forServer($mariadb)->withFile()->create();

        $servers = fn (array $query) => collect($this->getJson(route('restorable-snapshots.index', $query))->json('servers'))
            ->pluck('label')->sort()->values()->all();
        $snapshots = fn (array $query) => collect($this->getJson(route('restorable-snapshots.index', $query))->json('data'))
            ->pluck('id')->sort()->values()->all();

        // A mysql server takes a Shopware dump, but not a MariaDB one.
        expect($servers(['target_server_id' => $mysql->id]))->toBe(['Shopware'])
            ->and($snapshots(['target_server_id' => $mysql->id]))->toBe([$shopwareSnapshot->id]);

        // A mariadb server takes its own dumps and a Shopware dump, not a MySQL one.
        expect($servers(['target_server_id' => $mariadb->id]))->toBe(['MariaDB', 'Shopware'])
            ->and($snapshots(['target_server_id' => $mariadb->id]))->toBe(collect([$mariadbSnapshot->id, $shopwareSnapshot->id])->sort()->values()->all());

        // A shopware server takes both engines' dumps, and its own; the MySQL
        // server is not offered because it holds no snapshot.
        expect($servers(['target_server_id' => $shopware->id]))->toBe(['MariaDB', 'Shopware'])
            ->and($snapshots(['target_server_id' => $shopware->id]))->toBe(collect([$mariadbSnapshot->id, $shopwareSnapshot->id])->sort()->values()->all());
    });

    test('a missing or failed snapshot is not offered', function () {
        Snapshot::factory()->fileMissing()->create();
        $failed = Snapshot::factory()->withFile()->create();
        $failed->job->update(['status' => 'failed']);

        $this->getJson(route('restorable-snapshots.index'))->assertJsonCount(0, 'data');
    });

    test('the search, server and type filters narrow the list', function () {
        $mysql = DatabaseServer::factory()->create(['database_type' => 'mysql']);
        $postgres = DatabaseServer::factory()->create(['database_type' => 'postgres']);
        Snapshot::factory()->forServer($mysql)->withFile()->create(['database_name' => 'users_db']);
        Snapshot::factory()->forServer($mysql)->withFile()->create(['database_name' => 'orders_db']);
        Snapshot::factory()->forServer($postgres)->withFile()->create(['database_name' => 'pg_db']);

        $names = fn (array $query) => collect($this->getJson(route('restorable-snapshots.index', $query))->json('data'))->pluck('databaseName')->sort()->values()->all();

        expect($names(['search' => 'users']))->toBe(['users_db'])
            ->and($names(['server_id' => $postgres->id]))->toBe(['pg_db'])
            ->and($names(['database_type' => 'mysql']))->toBe(['orders_db', 'users_db']);
    });

    test('redis, restored by hand, is left out of the types, servers and snapshots', function () {
        $redis = DatabaseServer::factory()->create(['database_type' => 'redis']);
        Snapshot::factory()->forServer($redis)->withFile()->create();

        $response = $this->getJson(route('restorable-snapshots.index'))->assertJsonCount(0, 'data')->assertJsonCount(0, 'servers');

        expect(collect($response->json('types'))->pluck('value'))->toContain('mysql')->not->toContain('redis');
    });

    test('pages hold twenty snapshots', function () {
        Snapshot::factory()->withFile()->count(21)->create();

        $this->getJson(route('restorable-snapshots.index', ['page' => 2]))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.last_page', 2);
    });

    test('without operate-restores, the picker is forbidden', function () {
        $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::OperateRestores->value)->create())
            ->getJson(route('restorable-snapshots.index'))
            ->assertForbidden();
    });

    test('another organization\'s server cannot be the target, and its snapshots are not offered', function () {
        $foreign = foreignSnapshot();

        $this->getJson(route('restorable-snapshots.index', ['target_server_id' => $foreign->database_server_id]))->assertNotFound();
        $this->getJson(route('restorable-snapshots.index'))->assertJsonCount(0, 'data');
    });
});

describe('a chosen snapshot', function () {
    test('lists the servers it can be restored onto', function () {
        $snapshot = Snapshot::factory()->forServer(DatabaseServer::factory()->create(['database_type' => 'mysql', 'name' => 'Source']))
            ->withFile()->create(['database_name' => 'app', 'metadata' => ['dump_privileges' => true]]);
        $target = DatabaseServer::factory()->create(['database_type' => 'mysql', 'name' => 'MySQL Target', 'host' => 'db.internal', 'port' => 3306]);
        $incompatible = DatabaseServer::factory()->create(['database_type' => 'postgres']);

        $this->getJson(route('restorable-snapshots.show', $snapshot))
            ->assertOk()
            ->assertJsonPath('snapshot.databaseName', 'app')
            ->assertJsonPath('snapshot.serverName', 'Source')
            ->assertJsonPath('snapshot.preservesPrivileges', true)
            ->assertJsonFragment(['value' => $target->id, 'label' => 'MySQL Target  ·  db.internal:3306'])
            ->assertJsonMissing(['value' => $incompatible->id]);
    });

    test('offers the servers that share the dump format of a Shopware snapshot', function () {
        $snapshot = Snapshot::factory()->forServer(DatabaseServer::factory()->create(['database_type' => 'shopware', 'name' => 'Shop']))
            ->withFile()->create(['database_name' => 'shopware']);

        $mysql = DatabaseServer::factory()->create(['database_type' => 'mysql', 'name' => 'MySQL Target']);
        $mariadb = DatabaseServer::factory()->create(['database_type' => 'mariadb', 'name' => 'MariaDB Target']);
        $shopware = DatabaseServer::factory()->create(['database_type' => 'shopware', 'name' => 'Staging Shop']);
        $postgres = DatabaseServer::factory()->create(['database_type' => 'postgres', 'name' => 'PostgreSQL Target']);
        $sqlite = DatabaseServer::factory()->create(['database_type' => 'sqlite', 'name' => 'SQLite Target', 'database_names' => ['/data/app.sqlite']]);

        $offered = collect($this->getJson(route('restorable-snapshots.show', $snapshot))->assertOk()->json('targets'))->pluck('value');

        expect($offered)->toContain($mysql->id)->toContain($mariadb->id)->toContain($shopware->id)
            ->and($offered)->not->toContain($postgres->id)->not->toContain($sqlite->id);
    });

    test('offers the Shopware servers a MySQL snapshot also restores into', function () {
        $snapshot = Snapshot::factory()->forServer(DatabaseServer::factory()->create(['database_type' => 'mysql']))
            ->withFile()->create(['database_name' => 'app']);

        $mysql = DatabaseServer::factory()->create(['database_type' => 'mysql', 'name' => 'MySQL Target']);
        $mariadb = DatabaseServer::factory()->create(['database_type' => 'mariadb', 'name' => 'MariaDB Target']);
        $shopware = DatabaseServer::factory()->create(['database_type' => 'shopware', 'name' => 'Staging Shop']);

        $offered = collect($this->getJson(route('restorable-snapshots.show', $snapshot))->assertOk()->json('targets'))->pluck('value');

        expect($offered)->toContain($mysql->id)->toContain($shopware->id)
            ->and($offered)->not->toContain($mariadb->id);
    });

    test('without operate-restores, it is forbidden', function () {
        $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::OperateRestores->value)->create())
            ->getJson(route('restorable-snapshots.show', Snapshot::factory()->withFile()->create()))
            ->assertForbidden();
    });

    test('of another organization, it is not found', function () {
        $this->getJson(route('restorable-snapshots.show', foreignSnapshot()))->assertNotFound();
    });
});
