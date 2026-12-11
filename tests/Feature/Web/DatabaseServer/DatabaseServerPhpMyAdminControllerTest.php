<?php

use App\Enums\Ability;
use App\Models\DatabaseServer;
use App\Models\User;

function phpMyAdminUser(): User
{
    return User::factory()->withAbilities([Ability::UseAdminer->value])->create();
}

/**
 * A MySQL server with the external phpMyAdmin link switched on.
 */
function phpMyAdminServer(array $attributes = []): DatabaseServer
{
    return DatabaseServer::factory()->create([
        'database_type' => 'mysql',
        'host' => 'db.example.com',
        'port' => 3306,
        'username' => 'shop_user',
        'password' => 'secret',
        'extra_config' => ['phpmyadmin_enabled' => true, 'phpmyadmin_url' => 'https://phpmyadmin.example.com/'],
        ...$attributes,
    ]);
}

test('use-adminer reads the phpMyAdmin link and the credentials to paste', function () {
    $server = phpMyAdminServer();

    $this->actingAs(phpMyAdminUser())
        ->postJson(route('database-servers.phpmyadmin.store', $server))
        ->assertOk()
        ->assertJson([
            'url' => 'https://phpmyadmin.example.com/?server=db.example.com&port=3306&user=shop_user',
            'username' => 'shop_user',
            'password' => 'secret',
        ]);
});

test('without use-adminer, the phpMyAdmin link is forbidden', function () {
    $server = phpMyAdminServer();

    $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::UseAdminer->value)->create())
        ->postJson(route('database-servers.phpmyadmin.store', $server))
        ->assertForbidden();
});

test('a server that did not opt into phpMyAdmin has no link', function () {
    $server = DatabaseServer::factory()->create(['database_type' => 'mysql']);

    $this->actingAs(phpMyAdminUser())
        ->postJson(route('database-servers.phpmyadmin.store', $server))
        ->assertForbidden();
});

test('phpMyAdmin keeps working for a server only reachable through an SSH tunnel', function () {
    // Unlike Adminer, phpMyAdmin does not connect from Databasement.
    $server = phpMyAdminServer(['ssh_config_id' => DatabaseServer::factory()->withSshTunnel()->create()->ssh_config_id]);

    $this->actingAs(phpMyAdminUser())
        ->postJson(route('database-servers.phpmyadmin.store', $server))
        ->assertOk();
});
