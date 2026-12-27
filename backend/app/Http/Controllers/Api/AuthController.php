<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends ApiController
{
    public function register(Request $r)
    {
        $v = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users', 'password' => ['required', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()]]);
        $user = User::create($v);

        return $this->ok(['user' => $user, 'token' => $user->createToken('dashboard', ['*'], now()->addDay())->plainTextToken], 201);
    }

    public function login(Request $r)
    {
        $v = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = User::where('email', $v['email'])->first();
        abort_unless($user && Hash::check($v['password'], $user->password), 422, 'The credentials are incorrect.');

        return $this->ok(['user' => $user, 'token' => $user->createToken('dashboard', ['*'], now()->addDay())->plainTextToken]);
    }

    public function sessionRegister(Request $r)
    {
        abort_unless($r->hasSession(), 419, 'A stateful browser session is required.');
        $v = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users', 'password' => ['required', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()]]);
        $user = User::create($v);
        Auth::guard('web')->login($user);
        $r->session()->regenerate();

        return $this->ok(['user' => $user], 201);
    }

    public function sessionLogin(Request $r)
    {
        abort_unless($r->hasSession(), 419, 'A stateful browser session is required.');
        $v = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        abort_unless(Auth::guard('web')->attempt($v), 422, 'The credentials are incorrect.');
        $r->session()->regenerate();

        return $this->ok(['user' => $r->user()]);
    }

    public function me(Request $r)
    {
        return $this->ok($r->user());
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()?->delete();

        return $this->ok(['message' => 'Signed out.']);
    }

    public function sessionLogout(Request $r)
    {
        abort_unless($r->hasSession(), 419, 'A stateful browser session is required.');
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return $this->ok(['message' => 'Signed out.']);
    }

    public function profile(Request $r)
    {
        $v = $r->validate(['name' => 'required|string|max:120', 'password' => ['nullable', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()], 'current_password' => 'nullable|required_with:password|string']);
        if (! empty($v['password'])) {
            abort_unless(Hash::check($v['current_password'], $r->user()->password), 422, 'Current password is incorrect.');
            $r->user()->tokens()->delete();
        } else {
            unset($v['password']);
        }
        unset($v['current_password']);
        $r->user()->update($v);

        return $this->ok($r->user());
    }

    public function forgot(Request $r)
    {
        $r->validate(['email' => 'required|email']);
        Password::sendResetLink($r->only('email'));

        return $this->ok(['message' => 'If the account exists, a password reset link has been sent.']);
    }

    public function reset(Request $r)
    {
        $r->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()]]);
        $status = Password::reset($r->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
        });
        abort_unless($status === Password::PASSWORD_RESET, 422, __($status));

        return $this->ok(['message' => 'Password reset. You can now sign in.']);
    }
}
