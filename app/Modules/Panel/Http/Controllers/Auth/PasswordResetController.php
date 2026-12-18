<?php

namespace App\Modules\Panel\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Panel\Mail\PasswordResetMail;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Models\User;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Parola sıfırlama. Bağlantı yalnızca bu işletmede aktif üyeliği olan kişiye gönderilir ve
 * yalnızca bu işletmenin adresinde kullanılabilir. Yanıt her durumda aynıdır; hangi e-postanın
 * kayıtlı olduğu anlaşılmaz. Parola değişince diğer oturumlar kapanır.
 */
class PasswordResetController extends Controller
{
    private const GENERIC_MESSAGE = 'Bu e-posta adresi işletmede kayıtlıysa parola sıfırlama bağlantısı gönderildi.';

    public function __construct(
        private readonly PanelAccess $access,
        private readonly ActivityLogger $activity,
    ) {}

    public function request(): View
    {
        return view('panel.auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $tenant = IdentifyTenant::tenant($request);
        $data = $request->validate(['email' => ['required', 'email', 'max:191']], [], ['email' => 'e-posta']);
        $email = mb_strtolower(trim($data['email']));

        $user = User::query()->where('email', $email)->first();
        $membership = $user === null ? null : $this->access->membership($user, $tenant);

        if ($membership !== null && $membership->status === MembershipStatus::Active) {
            Password::broker()->sendResetLink(['email' => $email], function (CanResetPassword $user, string $token) use ($tenant): void {
                /** @var User $user */
                Mail::to($user->email)->send(new PasswordResetMail(
                    $tenant,
                    $user->name,
                    route('panel.password.reset', ['token' => $token, 'email' => $user->email]),
                    (int) config('auth.passwords.users.expire', 60),
                ));
            });

            $this->activity->log('auth.password_reset_requested', userId: (int) $user->id);
        }

        return back()->with('status', self::GENERIC_MESSAGE);
    }

    public function edit(Request $request, string $token): View
    {
        return view('panel.auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = IdentifyTenant::tenant($request);
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->mixedCase()->numbers()],
        ], [], ['password' => 'parola']);

        $user = User::query()->where('email', mb_strtolower(trim($data['email'])))->first();
        $membership = $user === null ? null : $this->access->membership($user, $tenant);

        if ($membership === null || $membership->status !== MembershipStatus::Active) {
            return back()->withErrors(['email' => 'Bağlantı geçersiz veya süresi dolmuş.']);
        }

        $status = Password::broker()->reset(
            ['email' => $user->email, 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $data['token']],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'failed_login_count' => 0,
                    'locked_until' => null,
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'Bağlantı geçersiz veya süresi dolmuş.']);
        }

        $this->activity->log('auth.password_reset', userId: (int) $user->id);

        return redirect()->route('panel.login')->with('status', 'Parolanız değiştirildi. Yeni parolanızla giriş yapın.');
    }
}
