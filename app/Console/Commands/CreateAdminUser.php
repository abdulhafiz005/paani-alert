<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('paani:create-admin
    {email : Email address the admin signs in with}
    {--name= : Display name (defaults to the part of the email before @)}
    {--generate-password : Generate a random password and print it once instead of prompting}')]
#[Description('Create an admin who can sign in to the leak management dashboard')]
class CreateAdminUser extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $nameOption = $this->option('name');
        $name = is_string($nameOption) && trim($nameOption) !== '' ? trim($nameOption) : Str::before($email, '@');

        $details = Validator::make(['email' => $email, 'name' => $name], [
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($details->fails()) {
            foreach ($details->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $generated = (bool) $this->option('generate-password');
        $password = $generated ? Str::password(24) : $this->promptForPassword();

        if ($password === null) {
            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_admin' => true,
            'email_verified_at' => now(),
        ])->save();

        $this->info("Admin {$user->email} created.");

        if ($generated) {
            $this->warn('Generated password (shown once, store it safely):');
            $this->line($password);
        }

        return self::SUCCESS;
    }

    /**
     * Ask for the password twice and validate it against the app's password rules.
     */
    private function promptForPassword(): ?string
    {
        if (! $this->input->isInteractive()) {
            $this->error('A password prompt needs an interactive terminal. Use --generate-password instead.');

            return null;
        }

        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => ['required', 'string', 'confirmed', Password::default()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return null;
        }

        return $password;
    }
}
