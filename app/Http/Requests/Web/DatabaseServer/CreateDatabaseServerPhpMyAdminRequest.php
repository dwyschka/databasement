<?php

namespace App\Http\Requests\Web\DatabaseServer;

use App\Models\DatabaseServer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reading a server's phpMyAdmin link and credentials: the same global switch
 * and use-adminer ability as Adminer (DatabaseServerPolicy@adminer), and a
 * server the user opted into phpMyAdmin for.
 */
class CreateDatabaseServerPhpMyAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adminer', DatabaseServer::class)
            && $this->user()->can('view', $this->databaseServer())
            && $this->databaseServer()->supportsPhpMyAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function databaseServer(): DatabaseServer
    {
        /** @var DatabaseServer */
        return $this->route('server');
    }
}
