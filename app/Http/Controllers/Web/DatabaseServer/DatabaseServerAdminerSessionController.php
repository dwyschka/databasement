<?php

namespace App\Http\Controllers\Web\DatabaseServer;

use App\Exceptions\SshTunnelException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\DatabaseServer\CreateDatabaseServerAdminerSessionRequest;
use App\Models\DatabaseServer;
use App\Services\Adminer\AdminerSshTunnel;
use Illuminate\Http\JsonResponse;

/**
 * Points Adminer at a server (JSON): AdminerController logs in to the server
 * kept in the session on its first load.
 *
 * A server behind an SSH tunnel gets its tunnel opened here, so a failure
 * surfaces as an error in the modal instead of a blank frame.
 */
class DatabaseServerAdminerSessionController extends Controller
{
    public function store(
        CreateDatabaseServerAdminerSessionRequest $request,
        DatabaseServer $server,
        AdminerSshTunnel $tunnels,
    ): JsonResponse {
        $needsTunnel = $server->requiresSshTunnel();

        if ($needsTunnel) {
            try {
                $tunnels->endpoint($server);
            } catch (SshTunnelException $e) {
                report($e);

                return response()->json(['message' => $e->getMessage()], 502);
            }
        }

        $request->session()->put('adminer_server_id', $request->databaseServer()->id);

        if ($needsTunnel) {
            $request->session()->put('adminer_tunnel_server_id', $server->id);
        } else {
            $request->session()->forget('adminer_tunnel_server_id');
        }

        return response()->json(['url' => route('adminer')]);
    }
}
