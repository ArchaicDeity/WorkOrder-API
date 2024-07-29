<?php

namespace App\Auth;

use App\Http\ApiInput;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

final class AuthController
{
    public function login(Request $request): JsonResponse
    {
        $input = ApiInput::body($request, [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['bail', 'required', 'string', static function ($attribute, $value, $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('The password is invalid.');
                }
            }],
        ]);

        $staff = User::query()->where('email', strtolower($input['email']))->first();
        if ($staff === null) {
            Hash::make($input['password']);
            abort(401, 'Invalid credentials.');
        }

        abort_unless(Hash::check($input['password'], $staff->password) && $staff->active, 401, 'Invalid credentials.');

        $expiresAt = now()->addHours(8);
        $token = $staff->createToken('workorder-api', ['*'], $expiresAt);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toISOString(),
        ])->header('Cache-Control', 'no-store');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->only(['id', 'name', 'email', 'role'])])
            ->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 401, 'A bearer token is required.');
        $token->delete();

        return response()->noContent();
    }
}
