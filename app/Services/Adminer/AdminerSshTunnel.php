<?php

namespace App\Services\Adminer;

use App\Exceptions\SshTunnelException;
use App\Models\DatabaseServer;
use App\Services\SshTunnelService;
use Illuminate\Contracts\Cache\LockTimeoutException;

/**
 * The local endpoint Adminer uses for a server that is only reachable
 * through SSH.
 *
 * Adminer runs inside the request and keeps the endpoint it logged in to for
 * the whole browsing session, so every request has to reach the database on
 * the same port: the endpoint is remembered per server and the tunnel is
 * reopened on it whenever it has expired.
 */
class AdminerSshTunnel
{
    /** Where the tunnel listens; Adminer runs in the same process namespace. */
    public const HOST = '127.0.0.1';

    /** The claim-and-open sequence has to be serialized, see {@see self::endpoint()}. */
    private const LOCK_KEY = 'adminer:ssh-tunnel:lock';

    private const PORT_KEY = 'adminer:ssh-tunnel:port:';

    private const OWNER_KEY = 'adminer:ssh-tunnel:owner:';

    /** Ports handed out to tunnels, far away from anything else in a container. */
    private const PORT_RANGE_START = 21000;

    private const PORT_RANGE_SIZE = 1000;

    public function __construct(private readonly SshTunnelService $tunnels) {}

    /**
     * The local endpoint to hand to Adminer, opening the tunnel if needed.
     *
     * @return array{host: string, port: int}
     *
     * @throws SshTunnelException
     */
    public function endpoint(DatabaseServer $server): array
    {
        $port = $this->cachedPort($server);
        if ($port !== null && $this->tunnels->isListening($port)) {
            return ['host' => self::HOST, 'port' => $port];
        }

        try {
            // Concurrent Adminer requests (a page and its assets) would
            // otherwise claim the same port for different servers.
            $port = cache()->lock(self::LOCK_KEY, 30)->block(20, fn (): int => $this->open($server));
        } catch (LockTimeoutException) {
            throw new SshTunnelException('Timed out waiting for another request to open the SSH tunnel');
        }

        return ['host' => self::HOST, 'port' => $port];
    }

    /**
     * How long a single tunnel lives before the next request has to reopen it.
     */
    private function ttl(): int
    {
        return (int) config('services.adminer.ssh_tunnel_ttl', 14400);
    }

    /**
     * @throws SshTunnelException
     */
    private function open(DatabaseServer $server): int
    {
        // Another request may have opened the tunnel while this one waited.
        $port = $this->cachedPort($server);
        if ($port !== null && $this->tunnels->isListening($port)) {
            return $port;
        }

        $port ??= $this->claimPort($server);

        $this->tunnels->openDetached($server, $port, $this->ttl());

        return $port;
    }

    /**
     * Pick the port this server's tunnel lives on, remembering the choice so
     * later requests and reopened tunnels keep it.
     *
     * @throws SshTunnelException
     */
    private function claimPort(DatabaseServer $server): int
    {
        $cached = $this->cachedPort($server);
        if ($cached !== null && $this->owner($cached) === $server->id) {
            return $cached;
        }

        for ($port = self::PORT_RANGE_START; $port < self::PORT_RANGE_START + self::PORT_RANGE_SIZE; $port++) {
            $owner = $this->owner($port);

            if ($owner !== null) {
                if ($owner !== $server->id) {
                    continue;
                }

                // Left over from an earlier tunnel of this server.
                $this->remember($server, $port);

                return $port;
            }

            if (! $this->tunnels->isAvailable($port)) {
                continue;
            }

            $this->remember($server, $port);

            return $port;
        }

        throw new SshTunnelException('No free local port left for the Adminer SSH tunnel');
    }

    private function cachedPort(DatabaseServer $server): ?int
    {
        $port = cache()->get(self::PORT_KEY.$server->id);

        return is_int($port) ? $port : null;
    }

    private function owner(int $port): ?string
    {
        $owner = cache()->get(self::OWNER_KEY.$port);

        return is_string($owner) ? $owner : null;
    }

    /**
     * Both keys outlive a tunnel on purpose: a reopened tunnel has to come
     * back on the port Adminer already knows.
     */
    private function remember(DatabaseServer $server, int $port): void
    {
        $until = now()->addDay();

        cache()->put(self::PORT_KEY.$server->id, $port, $until);
        cache()->put(self::OWNER_KEY.$port, $server->id, $until);
    }
}
