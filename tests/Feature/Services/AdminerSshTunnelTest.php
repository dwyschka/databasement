<?php

use App\Exceptions\SshTunnelException;
use App\Models\DatabaseServer;
use App\Services\Adminer\AdminerSshTunnel;
use App\Services\SshTunnelService;

beforeEach(function () {
    config(['services.adminer.ssh_tunnel_ttl' => 600]);
});

/** A tunnel service that never touches a real port, so the port it hands out is ours to check. */
function fakeTunnels(array $listening = [], array $available = ['*' => true]): SshTunnelService
{
    $tunnels = Mockery::mock(SshTunnelService::class);

    $tunnels->shouldReceive('isListening')
        ->andReturnUsing(function (int $port) use ($listening): bool {
            return (bool) ($listening[$port] ?? false);
        });

    $tunnels->shouldReceive('isAvailable')
        ->andReturnUsing(function (int $port) use ($available): bool {
            return (bool) ($available[$port] ?? $available['*'] ?? false);
        });

    return $tunnels;
}

test('a server already tunneled is answered without opening a second tunnel', function () {
    $server = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => 'mysql']);

    $tunnels = fakeTunnels(listening: [21000 => true]);
    $tunnels->shouldNotReceive('openDetached');

    // The port the tunnel of this server was remembered on.
    cache()->put('adminer:ssh-tunnel:port:'.$server->id, 21000, now()->addDay());

    expect((new AdminerSshTunnel($tunnels))->endpoint($server))->toBe(['host' => '127.0.0.1', 'port' => 21000]);
});

test('a server without a tunnel claims a free port and opens it on that port', function () {
    $server = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => 'mysql']);

    // Port 21000 is taken by something else; whatever is opened on 21001 listens.
    $tunnels = Mockery::mock(SshTunnelService::class);
    $tunnels->shouldReceive('isListening')->andReturnUsing(fn (int $port): bool => $port === 21001);
    $tunnels->shouldReceive('isAvailable')->andReturnUsing(fn (int $port): bool => $port === 21001);
    $tunnels->shouldReceive('openDetached')->once()->with($server, 21001, 600);

    $manager = new AdminerSshTunnel($tunnels);

    expect($manager->endpoint($server))->toBe(['host' => '127.0.0.1', 'port' => 21001]);

    // The port is remembered, so a reopened tunnel — and every request after
    // this one — reaches the database on the endpoint Adminer logged in to.
    expect(cache()->get('adminer:ssh-tunnel:port:'.$server->id))->toBe(21001)
        ->and($manager->endpoint($server))->toBe(['host' => '127.0.0.1', 'port' => 21001]);
});

test('a port claimed by another server is skipped', function () {
    $server = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => 'mysql']);
    $other = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => 'postgres']);

    cache()->put('adminer:ssh-tunnel:owner:21000', $other->id, now()->addDay());

    $tunnels = fakeTunnels(available: ['*' => true]);
    $tunnels->shouldReceive('openDetached')->once()->with($server, 21001, 600);

    expect((new AdminerSshTunnel($tunnels))->endpoint($server))->toBe(['host' => '127.0.0.1', 'port' => 21001]);
});

test('a tunnel of the same server comes back on its old port', function () {
    $server = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => 'mysql']);

    cache()->put('adminer:ssh-tunnel:port:'.$server->id, 21005, now()->addDay());
    cache()->put('adminer:ssh-tunnel:owner:21005', $server->id, now()->addDay());

    // Expired tunnel: nothing listens on the port any more.
    $tunnels = fakeTunnels(listening: [21005 => false], available: [21000 => true]);
    $tunnels->shouldReceive('openDetached')->once()->with($server, 21005, 600);

    expect((new AdminerSshTunnel($tunnels))->endpoint($server))->toBe(['host' => '127.0.0.1', 'port' => 21005]);
});

test('a failing tunnel setup is reported', function () {
    $server = DatabaseServer::factory()->withSshTunnel()->create(['database_type' => 'mysql']);

    $tunnels = fakeTunnels();
    $tunnels->shouldReceive('openDetached')->once()->andThrow(new SshTunnelException('Failed to establish SSH tunnel: denied'));

    expect(fn () => (new AdminerSshTunnel($tunnels))->endpoint($server))
        ->toThrow(SshTunnelException::class, 'Failed to establish SSH tunnel: denied');
});
