<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|min:8|confirmed',
            'role' => 'required|in:admin,cashier',
        ]);

        $user = User::create($data);

        return response()->json([
            'message' => 'Register berhasil',
            'data' => $user,
        ], 201);
    }

    public function me(Request $request)
    {
        return response()->json([
            'data' => $request->user(),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout berhasil',
        ]);
    }

    public function loginAdmin(Request $request)
    {
        return $this->login($request, 'admin');
    }

    public function loginCashier(Request $request)
    {
        return $this->login($request, 'cashier');
    }

    private function login(Request $request, string $role)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Email atau password salah'], 401);
        }

        if ($user->role !== $role) {
            return response()->json(['message' => "Akun ini bukan $role"], 403);
        }

        return response()->json([
            'message' => "Login $role berhasil",
            'token' => $user->createToken($role)->plainTextToken,
            'data' => $user,
        ]);
    }
}
