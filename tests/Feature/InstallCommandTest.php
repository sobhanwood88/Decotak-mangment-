<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_first_admin_once(): void
    {
        $this->artisan('decotak:install', ['--email' => 'boss@decotak.com', '--password' => 'a-long-password-1'])->assertSuccessful();
        $this->assertSame(Role::Admin, User::where('email', 'boss@decotak.com')->firstOrFail()->role);

        // اجرای دوباره: مدیر دومی ساخته نمی‌شود
        $this->artisan('decotak:install', ['--email' => 'other@decotak.com', '--password' => 'a-long-password-2'])->assertSuccessful();
        $this->assertSame(1, User::count());
    }

    public function test_rejects_weak_password(): void
    {
        $this->artisan('decotak:install', ['--email' => 'boss@decotak.com', '--password' => 'short'])->assertFailed();
        $this->assertSame(0, User::count());
    }
}
