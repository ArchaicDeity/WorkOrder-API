<?php

namespace Tests;

use App\Auth\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use RuntimeException;

abstract class MysqlTestCase extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as private runIsolatedMigrations;
    }

    public function runDatabaseMigrations(): void
    {
        if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'workorder_test') {
            throw new RuntimeException('Run MySQL feature tests through bin/test-api against the disposable schema.');
        }

        $this->runIsolatedMigrations();
    }

    protected function staff(Role $role, string $email, ?string $password = null): User
    {
        return User::query()->create([
            'name' => $role->name,
            'email' => $email,
            'role' => $role,
            'password' => Hash::make($password ?? str_repeat('test', 5)),
        ])->refresh();
    }

    protected function requestAs(User $staff, string $method, string $path, array $data = []): TestResponse
    {
        return $this->requestWithToken($staff->createToken('test')->plainTextToken, $method, $path, $data);
    }

    protected function requestWithToken(string $token, string $method, string $path, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, '/api/v1'.$path, $data, ['Authorization' => 'Bearer '.$token]);
    }
}
