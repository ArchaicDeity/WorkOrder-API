<?php

namespace Tests\Feature;

use App\Auth\Role;
use Tests\MysqlTestCase;

final class AuthTest extends MysqlTestCase
{
    public function test_login_rejects_malformed_json_and_unsupported_media_types(): void
    {
        $this->call('POST', '/api/v1/auth/login', server: ['CONTENT_TYPE' => 'application/json'], content: '{"email":')
            ->assertBadRequest()->assertExactJson(['message' => 'Malformed JSON body.']);
        $this->post('/api/v1/auth/login', ['email' => 'example@example.test'])->assertUnsupportedMediaType();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_issues_a_hashed_expiring_token_and_logout_revokes_only_that_token(): void
    {
        $password = str_repeat('valid', 4);
        $staff = $this->staff(Role::Dispatcher, 'dispatcher@example.test', $password);
        $otherToken = $staff->createToken('other')->plainTextToken;

        $token = $this->postJson('/api/v1/auth/login', ['email' => $staff->email, 'password' => $password])
            ->assertOk()->assertJsonStructure(['token_type', 'access_token', 'expires_at'])->json('access_token');

        [$id, $secret] = explode('|', $token);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $id, 'token' => hash('sha256', $secret)]);
        $this->assertNotNull($staff->tokens()->findOrFail($id)->expires_at);
        $this->requestWithToken($token, 'GET', '/auth/me')->assertOk()
            ->assertJsonPath('data.role', 'dispatcher')->assertJsonMissingPath('data.password');
        $this->requestWithToken($token, 'POST', '/auth/logout')->assertNoContent();
        $this->requestWithToken($token, 'GET', '/auth/me')->assertUnauthorized();
        $this->requestWithToken($otherToken, 'GET', '/auth/me')->assertOk();
    }

    public function test_invalid_credentials_are_generic_and_repeated_attempts_are_throttled(): void
    {
        $email = 'unknown@example.test';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'incorrect'])
                ->assertUnauthorized()->assertExactJson(['message' => 'Invalid credentials.']);
        }

        $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'incorrect'])->assertTooManyRequests();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_expired_tokens_and_disabled_staff_are_denied(): void
    {
        $password = str_repeat('test', 5);
        $staff = $this->staff(Role::Technician, 'inactive@example.test', $password);
        $expired = $staff->createToken('expired', ['*'], now()->subMinute())->plainTextToken;
        $existing = $staff->createToken('existing')->plainTextToken;
        $this->requestWithToken($expired, 'GET', '/auth/me')->assertUnauthorized();
        $staff->forceFill(['active' => false])->save();
        $this->requestWithToken($existing, 'GET', '/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => $staff->email, 'password' => $password])->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 2);
    }
}
