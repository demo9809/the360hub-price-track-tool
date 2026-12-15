<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {email} {--name=Administrator} {--password=}';

    protected $description = 'Create or reset an administrator login';

    public function handle(): int
    {
        $password = $this->option('password') ?: $this->secret('Password (at least 10 characters)');
        if (strlen((string) $password) < 10) {
            $this->error('The password must be at least 10 characters.');

            return self::FAILURE;
        }
        $u = User::updateOrCreate(['email' => strtolower($this->argument('email'))], [
            'name' => $this->option('name'), 'password' => $password, 'role' => 'admin', 'is_active' => true,
        ]);
        $this->info("Administrator ready: {$u->email}");

        return self::SUCCESS;
    }
}
