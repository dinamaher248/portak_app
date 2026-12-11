<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 04, D4-06/D4-07: the in-app inbox. A user reads/updates/deletes only their own notifications (platform staff do
| NOT read other people's inbox). INSERT needs an authenticated context but may target another user: who may notify
| whom is an application rule.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('type', 100);
            $table->json('params')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            $own = TenantRls::userExpr('user_id');
            TenantRls::custom('user_notifications', [
                'notifications_select' => ['SELECT', $own, null],
                'notifications_insert' => ['INSERT', null, TenantRls::CURRENT_USER.' IS NOT NULL'],
                'notifications_update' => ['UPDATE', $own, $own],
                'notifications_delete' => ['DELETE', $own, null],
            ]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            TenantRls::disable('user_notifications');
        }

        Schema::dropIfExists('user_notifications');
    }
};
