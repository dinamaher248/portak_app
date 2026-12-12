<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Modules\Auth\Contracts\EmailOtpSender;
use App\Modules\Auth\Contracts\OtpSender;
use App\Modules\Auth\Services\NullEmailOtpSender;
use App\Modules\Auth\Services\DbAuthEventRecorder;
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
            // env('X') turns the literal string "null" into PHP null, so an unset/"null" value arrives as ''.
            'null', '' => new NullOtpSender(),
            default => throw new InvalidArgumentException('Unsupported OTP sender. No delivery provider has been chosen yet (O38).'),
        });

        $this->app->bind(EmailOtpSender::class, fn (): EmailOtpSender => match ((string) config('portak_auth.otp.email_sender', 'null')) {
            'null', '' => new NullEmailOtpSender(),
            default => throw new InvalidArgumentException('Unsupported email OTP sender. No mail provider has been chosen yet.'),
        });

        $this->app->bind(AuthEventRecorder::class, DbAuthEventRecorder::class);
    }

    public function boot(): void
    {
        OtpCodeGenerator::warnIfTestSettingsPresentOutsideDevelopment();

        // Keys hash the identifier so phone numbers never end up in cache keys or logs.
        RateLimiter::for('auth-otp-request', fn (Request $r): array => [
            Limit::perMinute((int) config('portak_auth.throttle.otp_request_ip'))->by('otp-req-ip:'.$r->ip()),
            Limit::perMinute((int) config('portak_auth.throttle.otp_request_phone'))->by('otp-req-phone:'.self::identifierKey($r)),
        ]);

        RateLimiter::for('auth-otp-verify', fn (Request $r): array => [
            Limit::perMinute((int) config('portak_auth.throttle.otp_verify_ip'))->by('otp-ver-ip:'.$r->ip()),
            Limit::perMinute((int) config('portak_auth.throttle.otp_verify_phone'))->by('otp-ver-phone:'.self::identifierKey($r)),
        ]);

        RateLimiter::for('auth-second-factor', fn (Request $r): array => [
            Limit::perMinute((int) config('portak_auth.throttle.second_factor_ip'))->by('sf-ip:'.$r->ip()),
            Limit::perMinute((int) config('portak_auth.throttle.second_factor_challenge'))->by('sf-challenge:'.sha1((string) $r->input('auth_challenge_id'))),
        ]);
    }

    /** Hashed login identifier (phone or normalised email) for rate-limit keys: never the raw value. */
    private static function identifierKey(Request $r): string
    {
        $email = $r->input('email');

        return is_string($email) && $email !== ''
            ? 'e:'.sha1(mb_strtolower(trim($email)))
            : 'p:'.sha1((string) $r->input('phone'));
    }
}
