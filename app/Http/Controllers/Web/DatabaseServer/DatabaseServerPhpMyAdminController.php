<?php

namespace App\Http\Controllers\Web\DatabaseServer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\DatabaseServer\CreateDatabaseServerPhpMyAdminRequest;
use App\Models\DatabaseServer;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * What the "Open in phpMyAdmin" dialog needs for one server (JSON): the URL
 * of the configured instance with host, port and username pre-filled, plus the
 * credentials to paste in. Kept out of the page props so a list of servers
 * does not carry every password to the browser.
 */
class DatabaseServerPhpMyAdminController extends Controller
{
    public function store(CreateDatabaseServerPhpMyAdminRequest $request, DatabaseServer $server): JsonResponse
    {
        $user = $request->user();

        $useDemoCredentials = $user instanceof User && $user->isDemo();

        return response()->json([
            'url' => $server->buildPhpMyAdminUrl(),
            'username' => $useDemoCredentials
                ? (string) config('services.adminer.demo_username')
                : ($server->username ?? ''),
            'password' => $useDemoCredentials
                ? (string) config('services.adminer.demo_password')
                : $server->getDecryptedPassword(),
        ]);
    }
}
