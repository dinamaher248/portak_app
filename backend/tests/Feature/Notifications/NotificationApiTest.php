<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Notifications\Services\NotificationDispatcher;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 04 / S4: the in-app inbox (D4-06, D4-07). */
final class NotificationApiTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    protected function setUp(): void
    {
        parent::setUp();
        config(['portak_notifications.types' => ['probe_hello' => ['channels' => ['in_app']], 'probe_silent' => ['channels' => ['in_app']]]]);
        app('translator')->addLines([
            'notifications.types.probe_hello.title' => 'Hello :name',
            'notifications.types.probe_hello.body' => 'Reference :ref',
        ], 'en');
        app('translator')->addLines([
            'notifications.types.probe_hello.title' => 'مرحباً :name',
            'notifications.types.probe_hello.body' => 'المرجع :ref',
        ], 'ar');
    }

    private function notify(int $userId, string $type = 'probe_hello', array $params = ['name' => 'Dina', 'ref' => 'R1']): UserNotification
    {
        return app(NotificationDispatcher::class)->notify($userId, $type, $params);
    }

    public function test_the_dispatcher_rejects_unknown_types_and_non_scalar_parameters(): void
    {
        $user = $this->customer();
        foreach ([['nope', []], ['Bad.Type', []], ['probe_hello', ['a' => ['nested']]], ['probe_hello', [0 => 'x']]] as [$type, $params]) {
            try {
                $this->notify($user->id, $type, $params);
                $this->fail("expected InvalidArgumentException for {$type}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_user_lists_reads_and_counts_only_their_own_notifications(): void
    {
        $me = $this->customer();
        $other = $this->customer();
        $mine = $this->notify($me->id);
        $this->notify($me->id, 'probe_silent', []);
        $theirs = $this->notify($other->id);
        $token = $this->loginAs($me, 'customer_app');

        $list = $this->getAs($token, '/api/v1/notifications')->assertOk();
        $this->assertEqualsCanonicalizing([$mine->id], collect($list->json('data'))->where('type', 'probe_hello')->pluck('id')->all());
        $this->assertNotContains($theirs->id, collect($list->json('data'))->pluck('id')->all());
        $this->getAs($token, '/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unread', 2);

        $this->sendAs($token, 'POST', "/api/v1/notifications/{$mine->id}/read")->assertOk()->assertJsonPath('data.read_at', fn ($v) => $v !== null);
        $this->sendAs($token, 'POST', "/api/v1/notifications/{$mine->id}/read")->assertOk(); // idempotent
        $this->getAs($token, '/api/v1/notifications?unread=1')->assertOk()->assertJsonCount(1, 'data');

        $this->sendAs($token, 'POST', "/api/v1/notifications/{$theirs->id}/read")->assertStatus(404)->assertJsonPath('code', 'notification_not_found');
        $this->assertNull($theirs->fresh()->read_at);

        $this->sendAs($token, 'POST', '/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 1);
        $this->getAs($token, '/api/v1/notifications/unread-count')->assertJsonPath('data.unread', 0);
        $this->assertNull($theirs->fresh()->read_at, 'read-all never touches another user');
    }

    public function test_text_is_rendered_in_the_request_language_and_omitted_when_the_type_has_none(): void
    {
        $me = $this->customer();
        $this->notify($me->id);
        $this->notify($me->id, 'probe_silent', []);
        $token = $this->loginAs($me, 'customer_app');

        $en = collect($this->getAs($token, '/api/v1/notifications')->json('data'));
        $this->assertSame('Hello Dina', $en->firstWhere('type', 'probe_hello')['title']);
        $this->assertNull($en->firstWhere('type', 'probe_silent')['title']);

        $ar = $this->withHeaders(['Accept-Language' => 'ar'])->getJson('/api/v1/notifications', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame('مرحباً Dina', collect($ar->json('data'))->firstWhere('type', 'probe_hello')['title']);
    }

    public function test_it_requires_authentication(): void
    {
        $this->getJson('/api/v1/notifications')->assertStatus(401);
    }

    public function test_rls_isolates_inboxes_and_requires_an_authenticated_context_to_insert(): void
    {
        $this->requirePostgres();
        $me = $this->customer();
        $other = $this->customer();
        $this->notify($me->id);
        $this->notify($other->id);
        $staff = $this->staff([], 'admin');
        $this->useRuntimeRole();

        $this->withRls([], fn () => $this->assertSame(0, DB::table('user_notifications')->count()));
        $this->withRls(['app.current_user' => (string) $me->id], fn () => $this->assertSame(1, DB::table('user_notifications')->count()));
        $this->withRls(['app.current_user' => (string) $staff->id, 'app.platform_access' => 'on'], fn () => $this->assertSame(0, DB::table('user_notifications')->count(), 'platform staff do not read inboxes'));

        // Anonymous: refused. Authenticated actor notifying someone else: allowed (D4-06), and only the recipient sees it.
        $this->assertDatabaseRefuses(fn () => $this->withRls([], fn () => $this->notify($me->id)));
        $this->withRls(['app.current_user' => (string) $staff->id], fn () => $this->notify($me->id));
        $this->withRls(['app.current_user' => (string) $me->id], fn () => $this->assertSame(2, DB::table('user_notifications')->count()));
        $this->withRls(['app.current_user' => (string) $other->id], function () use ($me): void {
            $this->assertSame(1, DB::table('user_notifications')->count());
            $this->assertSame(0, DB::table('user_notifications')->where('user_id', $me->id)->update(['read_at' => now()]));
        });
    }
}
