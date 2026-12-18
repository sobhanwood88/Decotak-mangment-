<?php

namespace App\Filament\Pages\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\OtpService;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * ورود کارکنان با شماره‌ی موبایل و رمز.
 * در اولین ورود (موبایل هنوز تأیید نشده)، کد یک‌بارمصرف با پیامک (sms.ir) فرستاده می‌شود و بعد از تأیید، موبایل «تأییدشده» ثبت می‌شود.
 * حساب‌های قدیمی بدون موبایل با ایمیل وارد می‌شوند تا قفل نشوند.
 */
class StaffLogin extends Login
{
    public bool $otpSent = false;

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('phone')->label('شماره‌ی موبایل')->required()->autofocus()
                ->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'tel', 'autocomplete' => 'username'])
                ->placeholder('09121234567')
                ->disabled(fn () => $this->otpSent)->dehydrated(),
            $this->getPasswordFormComponent()->disabled(fn () => $this->otpSent)->dehydrated(),
            TextInput::make('code')->label('کد تأییدی که پیامک شد')
                ->visible(fn () => $this->otpSent)->required(fn () => $this->otpSent)
                ->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code'])
                ->helperText('این کد فقط یک‌بار و تا ۵ دقیقه معتبر است.'),
            $this->getRememberFormComponent(),
        ]);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages(["data.$field" => $message]);
    }

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(8);
        } catch (TooManyRequestsException $e) {
            $this->getRateLimitedNotification($e)?->send();

            return null;
        }

        $data = $this->form->getState();
        $user = User::findForLogin((string) ($data['phone'] ?? ''));
        $wrong = 'شماره‌ی موبایل یا رمز عبور درست نیست.';

        if (! $user || ! Hash::check((string) ($data['password'] ?? ''), (string) $user->password) || ! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            $this->otpSent = false;
            $this->fail('phone', $wrong);
        }

        // اولین ورود: تأیید موبایل با پیامک
        if ($user->phone && ! $user->phone_verified_at) {
            $code = trim((string) ($data['code'] ?? ''));
            if (! $this->otpSent || $code === '') {
                if ($err = OtpService::send($user)) {
                    $this->fail('phone', $err);
                }
                $this->otpSent = true;
                Notification::make()->title('کد تأیید به موبایل شما پیامک شد')->body('کد را وارد کنید.')->success()->send();

                return null;
            }
            if (! OtpService::verify($user, $code)) {
                $this->fail('code', 'کد نادرست یا منقضی است. اگر لازم است صفحه را تازه کنید تا کد جدید بگیرید.');
            }
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        Filament::auth()->login($user, (bool) ($data['remember'] ?? false));
        session()->regenerate();
        ActivityLog::record('custom', $user, null, null, 'ورود به پنل');

        return app(LoginResponse::class);
    }
}
