<?php

use App\Enums\Ability;
use App\Exceptions\SshTunnelException;
use App\Facades\AppConfig;
use App\Models\DatabaseServer;
use App\Models\Organization;
use App\Models\User;
use App\Services\Adminer\AdminerSshTunnel;

function adminerUser(): User
{
    return User::factory()->withAbilities([Ability::UseAdminer->value])->create();
}

test('use-adminer allows opening Adminer on a server', function () {
    $server = DatabaseServer::factory()->create(['database_type' => 'mysql']);

    $this->actingAs(adminerUser())
        ->postJson(route('database-servers.adminer-session.store', $server))
        ->assertOk()
        ->assertExactJson(['url' => route('adminer')])
        ->assertSessionHas('adminer_server_id', $server->id);
});

test('without use-adminer, opening Adminer is forbidden', function () {
    $server = DatabaseServer::factory()->create(['database_type' => 'mysql']);

    $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::UseAdminer->value)->create())
        ->postJson(route('database-servers.adminer-session.store', $server))
        ->assertForbidden()
        ->assertSessionMissing('adminer_server_id');
});

test('while Adminer is switched off, it is forbidden even with use-adminer', function () {
    AppConfig::set('app.adminer_enabled', false);
    $server = DatabaseServer::factory()->create(['database_type' => 'mysql']);

    $this->actingAs(adminerUser())
        ->postJson(route('database-servers.adminer-session.store', $server))
        ->assertForbidden();
});

test('Adminer cannot open a server it cannot reach', function (Closure $server) {
    $this->actingAs(adminerUser())
        ->postJson(route('database-servers.adminer-session.store', $server()))
        ->assertForbidden();
})->with([
    'redis' => [fn () => DatabaseServer::factory()->redis()->create()],
    'mongodb' => [fn () => DatabaseServer::factory()->mongodb()->create()],
    'sqlite on a remote host' => [fn () => DatabaseServer::factory()->sqliteRemote()->create()],
]);

test('a server behind an SSH tunnel gets its tunnel opened', function () {
    $server = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => 'mysql']);

    $this->mock(AdminerSshTunnel::class)
        ->shouldReceive('endpoint')
        ->once()
        ->withArgs(fn (DatabaseServer $target) => $target->is($server))
        ->andReturn(['host' => '127.0.0.1', 'port' => 21000]);

    $this->actingAs(adminerUser())
        ->postJson(route('database-servers.adminer-session.store', $server))
        ->assertOk()
        ->assertExactJson(['url' => route('adminer')])
        ->assertSessionHas('adminer_server_id', $server->id)
        ->assertSessionHas('adminer_tunnel_server_id', $server->id);
});

test('a server Adminer reaches directly forgets the previous tunnel', function () {
    $server = DatabaseServer::factory()->create(['database_type' => 'mysql']);

    $this->mock(AdminerSshTunnel::class)->shouldNotReceive('endpoint');

    $this->actingAs(adminerUser())
        ->withSession(['adminer_tunnel_server_id' => 'previous'])
        ->postJson(route('database-servers.adminer-session.store', $server))
        ->assertOk()
        ->assertSessionMissing('adminer_tunnel_server_id');
});

test('a tunnel that cannot be opened is reported instead of framing Adminer', function () {
    $server = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => 'mysql']);

    $this->mock(AdminerSshTunnel::class)
        ->shouldReceive('endpoint')
        ->once()
        ->andThrow(new SshTunnelException('Failed to establish SSH tunnel: Permission denied'));

    $this->actingAs(adminerUser())
        ->postJson(route('database-servers.adminer-session.store', $server))
        ->assertStatus(502)
        ->assertJson(['message' => 'Failed to establish SSH tunnel: Permission denied'])
        ->assertSessionMissing('adminer_server_id');
});

test('the demo user may open Adminer', function () {
    config(['app.demo_mode' => true]);
    $server = DatabaseServer::factory()->create(['database_type' => 'mysql']);

    $this->actingAs(User::factory()->withAbilities([])->create(['email' => User::DEMO_EMAIL]))
        ->postJson(route('database-servers.adminer-session.store', $server))
        ->assertOk();
});

test('another organization\'s server is not found', function () {
    $server = DatabaseServer::factory()->create(['database_type' => 'mysql', 'organization_id' => Organization::factory()->create()->id]);

    $this->actingAs(adminerUser())
        ->postJson(route('database-servers.adminer-session.store', $server))
        ->assertNotFound()
        ->assertSessionMissing('adminer_server_id');
});
