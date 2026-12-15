<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Super admin manages admins and agents. Admin manages agents only. */
class UserController extends Controller
{
    public function index(Request $request)
    {
        return User::whereIn('role', $this->manageable($request))->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'username' => ['required', 'alpha_dash', 'min:3', 'max:50',
                fn ($attr, $value, $fail) => User::whereRaw('lower(username) = ?', [mb_strtolower($value)])->exists()
                    ? $fail('This username is taken.') : null],
            'phone' => 'required|string',
            'agent_code' => ['nullable', 'alpha_num:ascii', 'min:3', 'max:10',
                fn ($attr, $value, $fail) => $value && User::whereRaw('upper(agent_code) = ?', [mb_strtoupper($value)])->exists()
                    ? $fail('This shop code is taken.') : null],
            'role' => ['required', Rule::in($this->manageable($request))],
        ]);
        $data['phone'] = Phone::normalize($data['phone']);
        abort_unless($data['phone'], 422, 'Phone must be 9 digits starting with 9 or 7.');

        $data['agent_code'] = $data['role'] === 'agent' ? (mb_strtoupper($data['agent_code'] ?? '') ?: User::newAgentCode()) : null;

        $password = Str::password(12, symbols: false);
        $user = User::create($data + ['password' => $password, 'created_by' => $request->user()->id]);
        AuditLog::record('user.created', null, null, ['user' => $user->username, 'role' => $user->role]);

        // The password is returned once and never stored in readable form.
        return response()->json(['user' => $user, 'password' => $password], 201);
    }

    public function setActive(Request $request, User $user)
    {
        $this->guard($request, $user);
        $data = $request->validate(['is_active' => 'required|boolean']);
        $user->update($data);
        if (! $user->is_active) {
            $user->tokens()->delete();
        }
        AuditLog::record($user->is_active ? 'user.enabled' : 'user.disabled', null, null, ['user' => $user->username]);

        return $user;
    }

    public function resetPassword(Request $request, User $user)
    {
        $this->guard($request, $user);
        $password = Str::password(12, symbols: false);
        $user->update(['password' => $password, 'must_change_password' => true]);
        $user->tokens()->delete();
        AuditLog::record('user.password_reset', null, null, ['user' => $user->username]);

        return ['user' => $user, 'password' => $password];
    }

    private function manageable(Request $request): array
    {
        return $request->user()->role === 'super_admin' ? ['admin', 'agent'] : ['agent'];
    }

    private function guard(Request $request, User $user): void
    {
        abort_unless(in_array($user->role, $this->manageable($request), true), 404);
    }
}
