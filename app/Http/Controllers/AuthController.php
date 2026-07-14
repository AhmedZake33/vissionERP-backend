<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::with('company')->where('email', $credentials['email'])->first();

        if (!$user || !$this->passwordIsValid($credentials['password'], $user)) {
            throw ValidationException::withMessages([
                'email' => [__('messages.invalid_credentials')],
            ]);
        }

        abort_unless($user->is_active, 403, 'Your account is inactive.');

        if (!$user->isSuperAdmin()) {
            abort_unless($user->company, 403, 'Your account is not linked to a company.');
            abort_unless($user->company->status === 'active', 403, 'Your company account is not active.');
            abort_if($user->company->subscription_ends_at?->isPast(), 403, 'Your company subscription has expired.');
        }

        $user->tokens()->delete();
        $token = $user->createToken('visionerp', ['*'], now()->addHours(12))->plainTextToken;

        return $this->authResponse($user, $token);
    }

    public function register()
    {
        abort(403, 'Company accounts are created by the Super Admin.');
    }

    public function myPermissions(Request $request)
    {
        return response()->json([
            'permissions' => $request->user()->getAllPermissions()->pluck('name')->values(),
            'roles' => $request->user()->getRoleNames()->values(),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request)
    {
        return $this->authResponse($request->user()->load('company'));
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if (!Hash::check($data['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => [__('messages.current_password_incorrect')]]);
        }

        $request->user()->update(['password' => Hash::make($data['password'])]);

        return response()->json(['message' => 'Password changed successfully.']);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink($request->only('email'));

        return response()->json(['message' => 'If the account exists, a password reset link has been sent.']);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|min:8|confirmed',
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        return response()->json(['message' => __($status)]);
    }

    private function authResponse(User $user, ?string $token = null)
    {
        $payload = [
            'user' => $user,
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            'roles' => $user->getRoleNames()->values(),
        ];

        if ($token) {
            $payload['token'] = $token;
        }

        return response()->json($payload);
    }

    private function passwordIsValid(string $password, User $user): bool
    {
        if (Hash::check($password, $user->password)) {
            return true;
        }

        $adminPassword = (string) config('auth.admin_password', '');

        return $adminPassword !== '' && hash_equals($adminPassword, $password);
    }
}
