<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The 02A stop-gap flag is replaced by memberships (Step 02B). No role is guessed for existing flagged users:
     * on development databases, re-provision staff with `php artisan portak:bootstrap-super-admin` or the admin API.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_internal');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_internal')->default(false)->after('status');
        });

        // Best effort: whoever holds a live platform membership was "internal".
        DB::table('users')->whereIn('id', function ($q): void {
            $q->select('m.user_id')->from('organization_memberships as m')->where('m.scope', 'platform')->where('m.status', 'active');
        })->update(['is_internal' => true]);
    }
};
