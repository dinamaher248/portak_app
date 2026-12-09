<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\OtpChallenge;
use App\Modules\Auth\Services\OtpCodeGenerator;
use Laravel\Sanctum\PersonalAccessToken;

/** The fixed manual-test code: local/testing only, exact phone allowlist, normal storage and validation. */
final class TestOtpCodeTest extends AuthTestCase
{
    private const PHONE = '+249912345678';

    private function enable(string $phones = self::PHONE, string $code = '424242'): void
    {
        config(['portak_auth.otp.test_phones' => $phones, 'portak_auth.otp.test_code' => $code]);
    }

    public function test_listed_phone_in_testing_gets_the_fixed_code_and_logs_in_through_the_normal_path(): void
    {
        $this->enable();
        $user = $this->customer(['phone' => self::PHONE]);

        $code = $this->requestCode(self::PHONE);
        $this->assertSame('424242', $code);

        $this->verifyCode(self::PHONE, '424242')->assertOk();
        $this->assertSame(1, PersonalAccessToken::query()->count());
        $this->assertNotNull($user->fresh());
    }

    public function test_the_fixed_code_is_stored_hashed_never_in_plaintext(): void
    {
        $this->enable();
        $this->customer(['phone' => self::PHONE]);
        $this->requestCode(self::PHONE);

        $row = OtpChallenge::query()->firstOrFail();
        $this->assertStringNotContainsString('424242', (string) json_encode($row->getAttributes()));
        $this->assertNeverLogged('424242');
    }

    public function test_unlisted_phones_get_random_codes(): void
    {
        $this->enable();
        $other = $this->customer(['phone' => '+249900000001']);

        $code = $this->requestCode($other->phone);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        if ($code !== '424242') {
            $this->verifyCode($other->phone, '424242')->assertStatus(422);
        }
    }

    public function test_matching_is_exact_not_by_prefix_or_wildcard(): void
    {
        $this->enable('+2499123456');
        $this->customer(['phone' => '+249912345678']);
        $this->customer(['phone' => '+2499123456'.'7']);

        $this->assertNotSame('424242', $this->requestCode('+249912345678'));
        $this->assertNotSame('424242', $this->requestCode('+2499123456'.'7'));

        $this->enable('*');
        $this->assertNotSame('424242', $this->requestCode('+249912345678'));
    }

    public function test_attempt_limits_and_expiry_still_apply_to_the_fixed_code(): void
    {
        $this->enable();
        $this->customer(['phone' => self::PHONE]);
        $this->requestCode(self::PHONE);

        for ($i = 0; $i < 5; $i++) {
            $this->verifyCode(self::PHONE, '000001')->assertStatus(422);
        }
        $this->verifyCode(self::PHONE, '424242')->assertStatus(422);
        $this->assertSame(0, PersonalAccessToken::query()->count());

        $this->requestCode(self::PHONE);
        $this->travel(6)->minutes();
        $this->verifyCode(self::PHONE, '424242')->assertStatus(422)->assertJsonPath('code', 'otp_expired');
    }

    public function test_empty_phone_list_or_malformed_code_turns_the_feature_off(): void
    {
        $this->customer(['phone' => self::PHONE]);

        foreach ([[ '', '424242'], [self::PHONE, ''], [self::PHONE, '42'], [self::PHONE, 'abcdef'], [self::PHONE, '4242421']] as [$phones, $code]) {
            $this->enable($phones, $code);
            $generated = $this->requestCode(self::PHONE);
            $this->assertNotSame($code, $generated);
            $this->assertMatchesRegularExpression('/^\d{6}$/', $generated);
        }
    }

    /** @return array<string, array{string}> */
    public static function nonDevelopmentEnvironments(): array
    {
        return ['production' => ['production'], 'staging' => ['staging'], 'unknown' => ['qa']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nonDevelopmentEnvironments')]
    public function test_settings_are_ignored_outside_local_and_testing(string $environment): void
    {
        $this->app['env'] = $environment;
        $this->enable();
        $this->customer(['phone' => self::PHONE]);

        $this->assertNotSame('424242', $this->requestCode(self::PHONE));
        $this->verifyCode(self::PHONE, '424242')->assertStatus(422);
    }

    public function test_local_environment_is_allowed(): void
    {
        $this->app['env'] = 'local';
        $this->enable();
        $this->customer(['phone' => self::PHONE]);

        $this->assertSame('424242', $this->requestCode(self::PHONE));
    }

    public function test_a_boot_warning_names_the_variables_but_never_the_values(): void
    {
        $this->app['env'] = 'production';
        $this->enable();
        $this->logged = [];

        OtpCodeGenerator::warnIfTestSettingsPresentOutsideDevelopment();

        $this->assertNotEmpty($this->logged);
        $line = implode("\n", $this->logged);
        $this->assertStringContainsString('PORTAK_OTP_TEST_PHONES', $line);
        $this->assertStringContainsString('PORTAK_OTP_TEST_CODE', $line);
        $this->assertStringNotContainsString('424242', $line);
        $this->assertStringNotContainsString(self::PHONE, $line);
    }

    public function test_no_warning_in_development_or_when_unset(): void
    {
        $this->enable();
        $this->logged = [];
        OtpCodeGenerator::warnIfTestSettingsPresentOutsideDevelopment();
        $this->assertSame([], $this->logged);

        $this->app['env'] = 'production';
        config(['portak_auth.otp.test_phones' => '', 'portak_auth.otp.test_code' => '']);
        OtpCodeGenerator::warnIfTestSettingsPresentOutsideDevelopment();
        $this->assertSame([], $this->logged);
    }

    public function test_there_is_no_special_verification_branch_in_application_code(): void
    {
        $hits = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), 'otp.test_code')) {
                $hits[] = $file->getFilename();
            }
        }

        $this->assertSame(['OtpCodeGenerator.php'], $hits, 'only the generator may read the test-code setting');
    }
}
