<?php

namespace App\Http\Controllers\Web;

use App\Enums\DatabaseType;
use App\Exceptions\SshTunnelException;
use App\Http\Controllers\Controller;
use App\Models\DatabaseServer;
use App\Services\Adminer\AdminerSshTunnel;
use App\Services\AdminerService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AdminerController extends Controller
{
    /**
     * A response only when the SSH tunnel could not be opened; otherwise
     * Adminer writes the page itself.
     */
    public function __invoke(AdminerService $adminer, AdminerSshTunnel $tunnels): ?Response
    {
        Gate::authorize('adminer', DatabaseServer::class);

        $credentials = null;
        $serverId = session()->pull('adminer_server_id');
        $isInitialLoad = $serverId !== null;

        // Later requests let Adminer use its own session, but the tunnel behind
        // the endpoint it logged in to has to be kept alive all the same.
        $serverKey = $serverId ?? session('adminer_tunnel_server_id');

        /** @var DatabaseServer|null $server */
        $server = is_string($serverKey) ? DatabaseServer::query()->whereKey($serverKey)->first() : null;

        try {
            $endpoint = $server !== null && $server->requiresSshTunnel() ? $tunnels->endpoint($server) : null;
        } catch (SshTunnelException $e) {
            report($e);

            return response($this->tunnelErrorPage($e), Response::HTTP_BAD_GATEWAY)
                ->header('Content-Type', 'text/html; charset=utf-8');
        }

        // Initial load: build credentials from the database server stored in session
        if ($isInitialLoad) {
            if ($server === null || ! $server->supportsAdminer()) {
                abort(403);
            }

            $credentials = $this->buildCredentials($server, $endpoint);
            $_POST['auth'] = $credentials;
        }

        // Release the session lock before Adminer runs. Adminer is long-lived
        // and loads sub-resources (CSS/JS) through this same route — holding
        // the lock would block those requests and cause timeouts.
        session()->save();

        $adminer->render($credentials);

        return null;
    }

    /**
     * @param  array{host: string, port: int}|null  $endpoint  The local tunnel endpoint, when the server needs one
     * @return array{driver: string, server: string, username: string, password: string, db: string}
     */
    private function buildCredentials(DatabaseServer $server, ?array $endpoint): array
    {
        $driver = match ($server->database_type) { // @phpstan-ignore match.unhandled (supportsAdminer() filters unsupported types)
            DatabaseType::MYSQL, DatabaseType::MARIADB, DatabaseType::SHOPWARE => 'server',
            DatabaseType::POSTGRESQL => 'pgsql',
            DatabaseType::SQLITE => 'sqlite',
        };

        // Adminer's MySQL driver reads a non-numeric suffix as the socket.
        $serverAddress = match (true) {
            $server->database_type === DatabaseType::SQLITE => '',
            $endpoint !== null => $endpoint['host'].':'.$endpoint['port'],
            $server->database_type->isMysqlFamily() && $server->database_type->isSocketHost($server->host) => 'localhost:'.$server->host,
            default => $server->host.':'.$server->port,
        };

        $db = '';
        $databaseNames = $server->resolveDatabaseNames();
        if (count($databaseNames) === 1) {
            $db = $databaseNames[0];
        }

        $user = auth()->user();
        $useDemoCreds = $user instanceof \App\Models\User && $user->isDemo();

        return [
            'driver' => $driver,
            'server' => $serverAddress,
            'username' => $useDemoCreds
                ? (string) config('services.adminer.demo_username')
                : ($server->username ?? ''),
            'password' => $useDemoCreds
                ? (string) config('services.adminer.demo_password')
                : $server->getDecryptedPassword(),
            'db' => $db,
        ];
    }

    /**
     * Adminer is framed full screen, so an unreachable tunnel shows its reason
     * there instead of an error page about a route Adminer never reached.
     */
    private function tunnelErrorPage(SshTunnelException $e): string
    {
        $locale = str_replace('_', '-', app()->getLocale());

        return '<!DOCTYPE html><html lang="'.e($locale).'"><head><meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>Adminer</title></head>'
            .'<body style="font-family:system-ui,sans-serif;margin:2rem;line-height:1.5">'
            .'<h1 style="font-size:1.125rem">'.e(__('Adminer could not reach this server through its SSH tunnel.')).'</h1>'
            .'<p>'.e($e->getMessage()).'</p>'
            .'</body></html>';
    }
}
