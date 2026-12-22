<?php

declare(strict_types=1);

namespace Tests\Feature\System;

use App\Modules\Users\Console\SeedLocalDemoCommand;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;

/** Step 10: the local demo seeder is idempotent, produces signable accounts and refuses outside local/testing. */
final class SeedLocalDemoCommandTest extends AuthzTestCase
{
    public function test_it_creates_every_demo_account_idempotently_and_funds_the_wallet(): void
    {
        $this->artisan('portak:local:seed-demo')->assertSuccessful();
        $this->artisan('portak:local:seed-demo')->assertSuccessful();

        $this->assertSame(count(SeedLocalDemoCommand::ACCOUNTS), DB::table('users')->whereIn('phone', array_keys(SeedLocalDemoCommand::ACCOUNTS))->count());
        $customer = (int) DB::table('users')->where('phone', '+249999000011')->value('id');
        $this->assertSame(5_000_000, (int) DB::table('wallet_balances')
            ->join('wallet_accounts', 'wallet_accounts.id', '=', 'wallet_balances.wallet_account_id')
            ->where('wallet_accounts.owner_user_id', $customer)->value('balance_minor'));
        $this->assertSame(1, DB::table('wallet_deposits')->join('wallet_accounts', 'wallet_accounts.id', '=', 'wallet_deposits.wallet_account_id')->where('wallet_accounts.owner_user_id', $customer)->count(), 'second run must not fund twice');
    }

    public function test_demo_accounts_sign_in_with_the_fixed_code(): void
    {
        $this->artisan('portak:local:seed-demo')->assertSuccessful();
        config(['portak_auth.otp.test_phones' => '+249999000011', 'portak_auth.otp.test_code' => '123456']);

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '+249999000011', 'audience' => 'customer_app'])->assertOk();
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+249999000011', 'code' => '123456', 'audience' => 'customer_app', 'device_name' => 't'])
            ->assertOk()->assertJsonPath('data.status', 'authenticated');
    }

    public function test_it_refuses_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('portak:local:seed-demo')->assertFailed();
        $this->assertSame(0, DB::table('users')->where('phone', 'like', '+2499990%')->count());
    }
}
