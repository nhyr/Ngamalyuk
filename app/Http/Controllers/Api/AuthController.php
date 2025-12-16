<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * REGISTER API
     */
    public function register(Request $request)
    {
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users',
            'password' => 'required|min:8',
        ]);

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'role'     => 'user',
        ]);

        // 🔥 GENERATE TOKEN
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Register success',
            'token'   => $token,
            'type'    => 'Bearer',
            'user'    => $user
        ], 201);
    }

    /**
     * LOGIN API
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        if (!Auth::attempt($request->only('email', 'password'))) {
            return response()->json([
                'message' => 'Invalid credentials'
            ], 401);
        }

        $user = User::where('email', $request->email)->firstOrFail();

        // 🔥 DELETE TOKEN LAMA (OPSIONAL)
        $user->tokens()->delete();

        // 🔥 GENERATE TOKEN BARU
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Login success',
            'token'   => $token,
            'type'    => 'Bearer',
            'user'    => $user
        ]);
    }

    public function update(Request $request)
{
    $user = $request->user();

    $data = $request->validate([
        'name'     => 'nullable|string|max:255',
        'email'    => 'nullable|email|unique:users,email,' . $user->id,
        'password' => 'nullable|min:8',
    ]);

    if (isset($data['password'])) {
        $data['password'] = Hash::make($data['password']);
    }

    $user->update($data);

    return response()->json([
        'message' => 'Profile updated successfully',
        'user'    => $user->fresh() // 🔥 PENTING
    ]);
}

public function delete(Request $request)
{
    $user = $request->user();

    // 🔒 OPTIONAL: minta password konfirmasi
    $request->validate([
        'password' => 'required'
    ]);

    if (!Hash::check($request->password, $user->password)) {
        return response()->json([
            'message' => 'Password incorrect'
        ], 403);
    }

    // 🔥 HAPUS SEMUA TOKEN
    $user->tokens()->delete();

    // 🔥 HAPUS USER
    $user->delete();

    return response()->json([
        'message' => 'Account deleted successfully'
    ]);
}

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout success'
        ]);
    }
}
