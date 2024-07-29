<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ProvisionStaff extends Command
{
    protected $signature = 'staff:create {email} {role} {--name=}';

    protected $description = 'Create an internal staff account using an interactive password prompt';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        $name = $this->option('name') ?? $this->ask('Display name');
        $password = $this->secret('Password');
        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'role' => $this->argument('role'), 'password' => $password],
            [
                'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
                'name' => ['required', 'string', 'max:120'],
                'role' => ['required', Rule::enum(Role::class)],
                'password' => ['bail', 'required', 'string', 'min:12', static function ($attribute, $value, $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('The password must fit within the password hashing limits.');
                    }
                }],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $staff = User::query()->create(array_replace($validator->validated(), ['password' => Hash::make($password)]));
        $this->info('Staff account created with ID '.$staff->id.'.');

        return self::SUCCESS;
    }
}
