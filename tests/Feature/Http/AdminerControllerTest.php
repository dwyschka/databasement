<?php

use App\Enums\Ability;
use App\Exceptions\SshTunnelException;
use App\Models\Agent;
use App\Models\Backup;
use App\Models\DatabaseServer;
use App\Models\User;
use App\Services\Adminer\AdminerSshTunnel;
use App\Services\AdminerService;

beforeEach(function () {
    $this->mock(AdminerService::class);
});

test('without use-adminer, adminer is forbidden', function () {
    $user = User::factory()->withAbilities([])->create();
    $server = DatabaseServer::factory()->withoutBackups()->create(['database_type' => 'mysql']);

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertForbidden();
});

test('adminer is forbidden for agent-backed servers', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->withoutBackups()->create([
        'database_type' => 'mysql',
        'agent_id' => Agent::factory()->create()->id,
    ]);

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertForbidden();
});

test('adminer connects through the SSH tunnel of a server behind one', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->withSshTunnel()->withoutBackups()->create([
        'database_type' => 'mysql',
        'username' => 'admin',
        'password' => 'secret',
    ]);

    $this->mock(AdminerSshTunnel::class)
        ->shouldReceive('endpoint')
        ->once()
        ->withArgs(fn (DatabaseServer $target) => $target->is($server))
        ->andReturn(['host' => '127.0.0.1', 'port' => 21000]);

    $this->mock(AdminerService::class)
        ->shouldReceive('render')
        ->once()
        ->withArgs(fn ($credentials) => $credentials['server'] === '127.0.0.1:21000'
            && $credentials['username'] === 'admin');

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertOk();
});

test('a tunnel that cannot be opened is reported in the frame', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->withSshTunnel()->withoutBackups()->create(['database_type' => 'mysql']);

    $this->mock(AdminerSshTunnel::class)
        ->shouldReceive('endpoint')
        ->once()
        ->andThrow(new SshTunnelException('Failed to establish SSH tunnel: Permission denied'));

    $this->mock(AdminerService::class)->shouldNotReceive('render');

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertStatus(502)
        ->assertSee('Failed to establish SSH tunnel: Permission denied');
});

test('later requests keep the tunnel of the browsed server alive', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->withSshTunnel()->withoutBackups()->create(['database_type' => 'mysql']);

    $this->mock(AdminerSshTunnel::class)
        ->shouldReceive('endpoint')
        ->once()
        ->withArgs(fn (DatabaseServer $target) => $target->is($server))
        ->andReturn(['host' => '127.0.0.1', 'port' => 21000]);

    // Adminer uses its own session now; only the tunnel still needs attention.
    $this->mock(AdminerService::class)->shouldReceive('render')->once()->with(null);

    session()->put('adminer_tunnel_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertOk();
});

test('adminer is forbidden for unsupported database types', function (string $factoryState) {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->{$factoryState}()->withoutBackups()->create();

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertForbidden();
})->with([
    'redis' => ['redis'],
    'mongodb' => ['mongodb'],
]);

test('adminer builds correct credentials for MySQL', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->withoutBackups()->create([
        'database_type' => 'mysql',
        'host' => 'db.example.com',
        'port' => 3306,
        'username' => 'admin',
        'password' => 'secret',
    ]);

    $this->mock(AdminerService::class)
        ->shouldReceive('render')
        ->once()
        ->withArgs(fn ($credentials) => $credentials === [
            'driver' => 'server',
            'server' => 'db.example.com:3306',
            'username' => 'admin',
            'password' => 'secret',
            'db' => '',
        ]);

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertOk();
});

test('adminer passes a MySQL socket host as the socket', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->withoutBackups()->create([
        'database_type' => 'mysql',
        'host' => '/var/run/mysqld/mysqld.sock',
    ]);

    $this->mock(AdminerService::class)
        ->shouldReceive('render')
        ->once()
        ->withArgs(fn ($credentials) => $credentials['server'] === 'localhost:/var/run/mysqld/mysqld.sock');

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertOk();
});

test('adminer builds pgsql driver for PostgreSQL', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->withoutBackups()->create(['database_type' => 'postgres']);

    $this->mock(AdminerService::class)
        ->shouldReceive('render')
        ->once()
        ->withArgs(fn ($credentials) => $credentials['driver'] === 'pgsql');

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertOk();
});

test('adminer auto-selects database when backup has exactly one', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();
    $server = DatabaseServer::factory()->withoutBackups()->create(['database_type' => 'mysql']);
    Backup::factory()->for($server)->selected(['mydb'])->create();

    $this->mock(AdminerService::class)
        ->shouldReceive('render')
        ->once()
        ->withArgs(fn ($credentials) => $credentials['db'] === 'mydb');

    session()->put('adminer_server_id', $server->id);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertOk();
});

test('adminer renders without credentials on subsequent requests', function () {
    $user = User::factory()->withAbilities([Ability::UseAdminer->value])->create();

    $this->mock(AdminerService::class)
        ->shouldReceive('render')
        ->once()
        ->with(null);

    $this->actingAs($user)
        ->get(route('adminer'))
        ->assertOk();
});
