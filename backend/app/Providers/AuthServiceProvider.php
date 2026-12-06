<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Modules\Auth\Contracts\OtpSender;
use App\Modules\Auth\Services\LogAuthEventRecorder;
use App\Modules\Auth\Services\NullOtpSender;
use App\Modules\Auth\Services\OtpCodeGenerator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;

class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The token table is created by app/Modules/Auth/Database/Migrations. If the installed Sanctum
        // version still auto-loads its own migration, switch that off so the table is created once.
        if (class_exists(Sanctum::class) && method_exists(Sanctum::class, 'ignoreMigrations')) {
            Sanctum::ignoreMigrations();
        }

        $this->app->bind(OtpSender::class, fn (): OtpSender => match ((string) config('portak_auth.otp.sender', 'null')) {
            'null' => new NullOtpSender(),
            default => throw new InvalidArgumentException('Unsupported OTP sender. No delivery provider has been chosen yet (O38).'),
        });

        $this->app->bind(AuthEventRecorder::class, LogAuthEventRecorder::class);
    }

    public function boot(): void
    {
        OtpCodeGenerator::warnIfTestSettingsPresentOutsideDevelopment();

        // Keys hash the identifier so phone numbers never end up in cache keys or logs.
        RateLimiter::for('auth-otp-request', fn (Request $r): array => [
            Limit::perMinute((int) config('portak_auth.throttle.otp_request_ip'))->by('otp-req-ip:'.$r->ip()),
            Limit::perMinute((int) config('portak_auth.throttle.otp_request_phone'))->by('otp-req-phone:'.sha1((string) $r->input('phone'))),
        ]);

        RateLimiter::for('auth-otp-verify', fn (Request $r): array => [
            Limit::perMinute((int) config('portak_auth.throttle.otp_verify_ip'))->by('otp-ver-ip:'.$r->ip()),
            Limit::perMinute((int) config('portak_auth.throttle.otp_verify_phone'))->by('otp-ver-phone:'.sha1((string) $r->input('phone'))),
        ]);

        RateLimiter::for('auth-second-factor', fn (Request $r): array => [
            Limit::perMinute((int) config('portak_auth.throttle.second_factor_ip'))->by('sf-ip:'.$r->ip()),
            Limit::perMinute((int) config('portak_auth.throttle.second_factor_challenge'))->by('sf-challenge:'.sha1((string) $r->input('auth_challenge_id'))),
        ]);
    }
}
