<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use Illuminate\Support\Facades\Schema;
use Tests\Feature\Auth\AuthTestCase;

final class LegacyFlagRemovedTest extends AuthTestCase
{
    public function test_the_temporary_is_internal_flag_is_gone_from_schema_and_code(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'is_internal'));

        $hits = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), 'is_internal')) {
                $hits[] = $file->getPathname();
            }
        }
        // Migrations live under app/Modules/*/Database and legitimately mention the column.
        $hits = array_filter($hits, fn ($p) => ! str_contains(str_replace('\\', '/', $p), '/Database/Migrations/'));

        $this->assertSame([], array_values($hits));
    }

    public function test_staff_eligibility_comes_only_from_memberships(): void
    {
        $user = \App\Models\User::factory()->create();
        $this->assertNull($this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'staff_dashboard'])->assertOk()->json('data'));
        $this->assertNull($this->sender->lastCode($user->phone));

        $this->grant($user, 'operations');
        $this->requestCode($user->phone, 'staff_dashboard');
        $this->assertNotNull($this->sender->lastCode($user->phone));
    }
}
