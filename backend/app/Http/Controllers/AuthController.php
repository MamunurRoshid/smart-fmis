<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    // Public sign-up. Everyone starts as "viewer"; only an admin can promote later.
    public function register(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:50|unique:users,username',
            'email'    => 'required|email|max:255|unique:users,email',
            'name'     => 'required|string|max:255',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = User::create($data + ['role' => 'viewer', 'status' => 1]);

        return $this->respondWithToken(auth('api')->login($user), $user, 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        // attempt() checks the password hash and returns a token, or false.
        if (! $token = auth('api')->attempt($credentials + ['status' => 1])) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        return $this->respondWithToken($token, auth('api')->user());
    }

    public function me()
    {
        return response()->json(auth('api')->user());
    }

    public function logout()
    {
        auth('api')->logout();

        return response()->json(['message' => 'Logged out']);
    }

    private function respondWithToken(string $token, User $user, int $status = 200)
    {
        return response()->json([
            'token'      => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
            'user'       => $user->only(['id', 'username', 'name', 'email', 'role', 'cost_center_id']),
        ], $status);
    }
}
