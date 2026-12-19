<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Auth\StaffLogin;
use App\Models\User;
use App\Services\OtpService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StaffLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        config(['decotak.sms.key' => 'k', 'decotak.sms.line' => '934038']);
    }

    private function staff(array $extra = []): User
    {
        return User::create($extra + ['name' => 'علی', 'phone' => '09121234567', 'password' => 'secret-pass-1', 'role' => Role::Sales]);
    }

    private function lastCode(): string
    {
        $code = null;
        Http::assertSent(function (Request $r) use (&$code) {
            if (str_contains($r->url(), '/send/verify')) {
                foreach ($r['parameters'] as $p) {
                    if ($p['name'] === 'CODE') {
                        $code = $p['value'];
                    }
                }
            }

            return true;
        });

        return (string) $code;
    }

    public function test_first_login_needs_sms_code_then_sets_verified(): void
    {
        config(['decotak.sms.templates.staff_login.id' => 777]);
        Http::fake(['api.sms.ir/*' => Http::response(['status' => 1, 'message' => 'ok'])]);
        $u = $this->staff();

        $t = Livewire::test(StaffLogin::class)->set('data.phone', '۰۹۱۲۱۲۳۴۵۶۷')->set('data.password', 'secret-pass-1')->call('authenticate');
        $t->assertSet('otpSent', true);
        $this->assertGuest();

        $code = $this->lastCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        // کد غلط وارد نمی‌کند
        $bad = Livewire::test(StaffLogin::class)->set('data.phone', '09121234567')->set('data.password', 'secret-pass-1')->set('otpSent', true)->set('data.code', '000000')->call('authenticate');
        $bad->assertHasErrors(['data.code']);
        $this->assertGuest();

        $t->set('data.code', $code)->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($u);
        $this->assertNotNull($u->fresh()->phone_verified_at);
    }

    public function test_verified_user_logs_in_without_sms(): void
    {
        Http::fake();
        $u = $this->staff(['phone_verified_at' => now()]);
        Livewire::test(StaffLogin::class)->set('data.phone', '09121234567')->set('data.password', 'secret-pass-1')->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($u);
        Http::assertNothingSent();
    }

    public function test_wrong_password_and_inactive_user_are_rejected(): void
    {
        Http::fake();
        $this->staff(['phone_verified_at' => now()]);
        Livewire::test(StaffLogin::class)->set('data.phone', '09121234567')->set('data.password', 'wrong-password')->call('authenticate')->assertHasErrors(['data.phone']);
        $this->assertGuest();

        User::where('phone', '09121234567')->update(['active' => false]);
        Livewire::test(StaffLogin::class)->set('data.phone', '09121234567')->set('data.password', 'secret-pass-1')->call('authenticate')->assertHasErrors(['data.phone']);
        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_legacy_account_without_phone_can_use_email(): void
    {
        $u = User::create(['name' => 'مدیر', 'email' => 'boss@decotak.com', 'password' => 'secret-pass-1', 'role' => Role::Admin]);
        Livewire::test(StaffLogin::class)->set('data.phone', 'boss@decotak.com')->set('data.password', 'secret-pass-1')->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($u);
    }

    public function test_otp_limits_and_log_hides_code(): void
    {
        config(['decotak.sms.templates.staff_login.id' => 777]);
        Http::fake(['api.sms.ir/*' => Http::response(['status' => 1])]);
        $u = $this->staff();
        $this->assertNull(OtpService::send($u));
        $this->assertNotNull(OtpService::send($u), 'ارسال دوباره‌ی فوری باید رد شود');
        $this->assertDatabaseMissing('sms_logs', ['to' => '09121234567', 'text' => 'x']);
        $this->assertStringNotContainsString($this->lastCode(), (string) \App\Models\SmsLog::latest('id')->value('text'));

        // محدودیت تلاش
        for ($i = 0; $i < OtpService::MAX_ATTEMPTS; $i++) {
            $this->assertFalse(OtpService::verify($u, '111111'));
        }
        $this->assertFalse(OtpService::verify($u, $this->lastCode()), 'بعد از سقف تلاش، حتی کد درست هم پذیرفته نمی‌شود');
        Cache::flush();
    }

    public function test_reset_password_command_restores_access_and_admin_phones_split(): void
    {
        $u = User::create(['name' => 'مدیر', 'email' => 'info@decotak.test', 'password' => 'old-pass-12345', 'role' => Role::Admin, 'active' => false]);
        $this->artisan('decotak:reset-password', ['identifier' => 'info@decotak.test', 'password' => 'Test-Pass-98765', '--phone' => '09120000001'])->assertSuccessful();
        $u->refresh();
        $this->assertTrue($u->active);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Test-Pass-98765', $u->password));
        $this->assertNotNull($u->phone_verified_at);
        $this->assertSame($u->id, User::findForLogin('۰۹۱۲۰۰۰۰۰۰۱')->id);
        $this->artisan('decotak:users')->assertSuccessful();

        config(['decotak.admin_phone' => '09120000001_09120000002', 'decotak.sms.events.order_new' => 'سفارش #CODE#']);
        \App\Services\SmsService::toAdmin('order_new', 'DT-1');
        $this->assertSame(2, \App\Models\SmsLog::count());
    }
}
