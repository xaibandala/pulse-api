<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'pulse:admin {email} {--name=Administrator}';

    protected $description = 'Create a platform administrator using a hidden password prompt';

    public function handle(): int
    {
        $password = $this->secret('Password (at least 12 characters, mixed case and number)');
        validator(['email' => $this->argument('email'), 'password' => $password], ['email' => 'required|email|unique:users', 'password' => ['required', Password::min(12)->mixedCase()->numbers()]])->validate();
        $u = User::create(['email' => $this->argument('email'), 'name' => $this->option('name'), 'password' => $password]);
        $u->forceFill(['role_id' => 2])->save();
        $this->info('Administrator created.');

        return self::SUCCESS;
    }
}
