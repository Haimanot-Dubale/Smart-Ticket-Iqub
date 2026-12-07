<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['username' => 'required|string', 'password' => 'required|string']);
        $user = User::whereRaw('lower(username) = ?', [mb_strtolower($data['username'])])->first();

        abort_unless($user && Hash::check($data['password'], $user->password), 422, 'Wrong username or password.');
        abort_unless($user->is_active, 403, 'This account is disabled. Contact your administrator.');

        return ['token' => $user->createToken('web', ['*'], now()->addHours(12))->plainTextToken];
    }

    public function me(Request $request)
    {
        return $request->user();
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);
        $user = $request->user();
        abort_unless(Hash::check($data['current_password'], $user->password), 422, 'The current password is wrong.');
        $user->update(['password' => $data['password'], 'must_change_password' => false]);
        $user->tokens()->whereKeyNot($user->currentAccessToken()->id)->delete();

        return $user;
    }
}
