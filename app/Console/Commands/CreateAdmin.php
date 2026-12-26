<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Command;

class CreateAdmin extends Command
{
    protected $signature = 'kdtc:admin {--phone=} {--name=} {--password=} {--if-missing : Do nothing when an administrator exists}';

    protected $description = 'Create the first administrator, or make an existing member one and set their password';

    public function handle(): int
    {
        if ($this->option('if-missing') && User::where('role', 'admin')->exists()) {
            return self::SUCCESS;
        }

        $phone = Phone::normalize($this->option('phone') ?: config('kdtc.admin.phone') ?: ($this->input->isInteractive() ? $this->ask('Phone number') : ''));
        $password = $this->option('password') ?: config('kdtc.admin.password') ?: ($this->input->isInteractive() ? $this->secret('Password (8 characters or more)') : '');

        if (! Phone::valid($phone) || mb_strlen((string) $password) < 8) {
            $this->error('No administrator created: set ADMIN_PHONE and ADMIN_PASSWORD (8 characters or more).');

            return self::FAILURE;
        }

        $user = User::firstOrNew(['phone' => $phone]);
        $user->fill(['password' => $password, 'role' => 'admin', 'status' => 'active', 'must_change_password' => false]);
        $user->name = $this->option('name') ?: ($user->name ?: config('kdtc.admin.name'));
        $user->joined_on ??= now()->toDateString();
        $user->save();
        $this->info("Administrator ready: {$phone}");

        return self::SUCCESS;
    }
}
