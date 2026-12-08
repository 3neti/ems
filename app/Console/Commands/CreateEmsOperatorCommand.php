<?php

namespace App\Console\Commands;

use App\Ems\Authoring\AuthoringStore;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('ems:operator:create {email} {name} {--role=administrator} {--election=}')]
#[Description('Provision a named EMS user with one election-scoped role; prompts privately for a password.')]
class CreateEmsOperatorCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->argument('name'));
        $role = (string) $this->option('role');
        $election = (string) ($this->option('election') ?: config('ems.election_id'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || ! in_array($role, ['operator', 'reviewer', 'administrator'], true) || $election === '') {
            $this->error('Valid email, name, election and role are required.');

            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('User already exists. This command will not reset credentials or elevate an existing account.');

            return self::FAILURE;
        }
        $password = $this->secret('New password (at least 12 characters)');
        if (! is_string($password) || strlen($password) < 12 || $password !== $this->secret('Confirm password')) {
            $this->error('Password is too short or confirmation does not match.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($email, $name, $password, $role, $election): void {
            $user = new User;
            $user->forceFill(['email' => $email, 'name' => $name, 'password' => $password, 'ems_active' => true])->save();
            DB::table('ems_memberships')->insert(['user_id' => $user->id, 'election_code' => $election, 'election_hash' => hash('sha256', $election), 'role' => $role]);
            app(AuthoringStore::class)->event($user, $election, 'operator.provisioned_by_local_cli', ['role' => $role]);
        });
        $this->info('Named operator provisioned.');

        return self::SUCCESS;
    }
}
