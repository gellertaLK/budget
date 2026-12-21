<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('app:create-admin {--name=} {--username=} {--password=}')]
#[Description('Create an administrator user')]
class CreateAdminCommand extends Command
{
    public function handle(): int
    {
        $name = $this->option('name') ?: text('Név', required: true);
        $username = mb_strtolower(trim((string) ($this->option('username') ?: text('Felhasználónév', required: true))));
        $plainPassword = $this->option('password') ?: password('Jelszó', required: true);

        $validator = Validator::make(
            ['name' => $name, 'username' => $username, 'password' => $plainPassword],
            [
                'name' => ['required', 'string', 'max:255'],
                'username' => ['required', 'string', 'alpha_dash', 'max:50', 'unique:users,username'],
                'password' => ['required', 'string', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'username' => $username,
            'password' => $plainPassword,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $this->info('Admin létrehozva: '.$user->username);

        return self::SUCCESS;
    }
}
