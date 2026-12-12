<?php

declare(strict_types=1);

namespace Tests\Feature\Forms;

use App\Models\User;
use App\Modules\Forms\Services\FormAuthoringService;
use App\Modules\Forms\Services\FormSubmissionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsForms;

/** Step 05 / S4: what customers see and submit (drafts, versions, files, privacy). */
final class CustomerFormsApiTest extends AuthzTestCase
{
    use BuildsForms;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('portak_files');
        config(['portak_files.disk' => 'portak_files']);
    }

    private function customerToken(?User $user = null): string
    {
        return $this->loginAs($user ?? $this->customer(), 'customer_app');
    }

    private function actor(): int
    {
        return $this->staff([], 'admin')->id;
    }

    /** @param array<string, mixed> $data */
    private function post_(string $token, string $uri, array $data = [], string $method = 'POST')
    {
        return $this->sendAs($token, $method, $uri, $data);
    }

    private function uploadPng(string $token, string $purpose = 'form_attachment'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'portak');
        file_put_contents($path, base64_decode(self::PNG));
        $this->app['auth']->forgetGuards();

        $response = $this->post('/api/v1/files', ['purpose' => $purpose, 'file' => new UploadedFile($path, 'pic.png', null, null, true)], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);

        return (string) $response->assertStatus(201)->json('data.id');
    }

    public function test_nothing_is_visible_until_a_form_is_published_and_the_service_activated(): void
    {
        $token = $this->customerToken();
        $this->getAs($token, '/api/v1/customer/services')->assertOk()->assertJsonCount(0, 'data');
        $this->getAs($token, '/api/v1/customer/services/probe_service/form')->assertStatus(404)->assertJsonPath('code', 'form_not_available');

        $this->publishedService('probe_service', null, $this->actor());

        $list = $this->getAs($token, '/api/v1/customer/services')->assertOk();
        $this->assertSame(['probe_service'], array_column($list->json('data'), 'key'));
        $this->assertSame(1, $list->json('data.0.form_version'));

        $form = $this->getAs($token, '/api/v1/customer/services/probe_service/form')->assertOk();
        $this->assertSame(1, $form->json('data.form.version'));
        $this->assertSame('published', $form->json('data.form.status'));
        $this->assertSame('name', $form->json('data.form.sections.0.fields.0.key'));

        // Another country has nothing.
        $this->getAs($token, '/api/v1/customer/services?country=EG')->assertOk()->assertJsonCount(0, 'data');
        // Staff tokens do not use the customer routes.
        $this->getAs($this->loginAs($this->staff([], 'admin'), 'staff_dashboard'), '/api/v1/customer/services')->assertStatus(403);
    }

    /** Publishes the SEEDED draft form of a seeded service and activates the service (what staff do in the dashboard). */
    private function activateSeeded(string $key): void
    {
        $actor = $this->actor();
        $service = DB::table('services')->where('key', $key)->where('country_code', 'SD')->first();
        $draft = DB::table('service_form_bindings as b')->join('form_versions as v', 'v.form_definition_id', '=', 'b.form_definition_id')
            ->where('b.service_id', $service->id)->where('v.status', 'draft')->value('v.id');
        app(FormAuthoringService::class)->publish((int) $draft, $actor);
        app(\App\Modules\Services\Services\ServiceCatalogue::class)->setStatus((int) $service->id, 'active', $actor);
    }

    public function test_import_paths_offer_only_what_each_path_allows(): void
    {
        foreach (['import_already_purchased', 'sea_freight', 'customs_clearance'] as $key) {
            $this->activateSeeded($key);
        }

        $paths = collect($this->getAs($this->customerToken(), '/api/v1/customer/import-paths')->assertOk()->json('data'))->keyBy('path');
        $this->assertSame(['new_importer', 'already_shipped', 'already_purchased'], $paths->keys()->all());
        $this->assertNull($paths['new_importer']['request_type'], 'its request type is still an unpublished draft');
        $this->assertSame('import_already_purchased', $paths['already_purchased']['request_type']['key']);
        $this->assertSame(['sea_freight', 'customs_clearance'], array_column($paths['already_purchased']['services'], 'key'));
        $this->assertSame(['customs_clearance'], array_column($paths['already_shipped']['services'], 'key'), 'sea freight is not available once goods are shipped');
        $this->assertSame([], $paths['new_importer']['services'], 'derived services are never offered for selection');

        $this->getAs($this->customerToken(), '/api/v1/customer/services?path=already_shipped')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mode', 'selectable');
        // Retiring hides a service again.
        app(\App\Modules\Services\Services\ServiceCatalogue::class)->setStatus((int) DB::table('services')->where('key', 'sea_freight')->value('id'), 'retired', $this->actor());
        $this->assertSame(['customs_clearance'], array_column($this->getAs($this->customerToken(), '/api/v1/customer/services')->json('data'), 'key'));
    }

    public function test_submit_validates_on_the_server_and_binds_the_exact_version(): void
    {
        $this->publishedService('probe_service', null, $this->actor());
        $token = $this->customerToken();
        $uri = '/api/v1/customer/services/probe_service/submissions';

        $this->post_($token, $uri, ['answers' => ['name' => 'A']])->assertStatus(422); // form_version missing
        $bad = $this->post_($token, $uri, ['form_version' => 1, 'answers' => ['name' => str_repeat('x', 30), 'kind' => 'b', 'ghost' => 1]])->assertStatus(422);
        $this->assertEqualsCanonicalizing(['name', 'detail', 'note', 'ghost'], array_keys($bad->json('errors')));
        $this->post_($token, $uri, ['form_version' => 2, 'answers' => []])->assertStatus(409)->assertJsonPath('code', 'form_version_outdated');
        $this->assertSame(0, DB::table('form_submissions')->count(), 'nothing is stored on a refused submission');

        $ok = $this->post_($token, $uri, ['form_version' => 1, 'answers' => ['name' => 'Acme', 'kind' => 'b', 'detail' => 'why', 'note' => 'n', 'tax_id' => 'T-1']])->assertStatus(201);
        $this->assertSame('submitted', $ok->json('data.status'));
        $this->assertSame(1, $ok->json('data.revision'));
        $this->assertSame(1, $ok->json('data.form.version'));
        $this->assertMatchesRegularExpression('/^sha256:/', $ok->json('data.form.checksum'));
        $this->assertSame('T-1', $ok->json('data.answers.tax_id'), 'the owner sees restricted fields');

        $this->assertTrue(DB::table('audit_logs')->where('event', 'forms.submission.submitted')->exists());
        $this->assertSame(1, DB::table('form_submission_revisions')->where('submission_id', $ok->json('data.id'))->count());
    }

    public function test_hidden_answers_are_never_stored(): void
    {
        $this->publishedService('probe_service', null, $this->actor());
        $res = $this->post_($this->customerToken(), '/api/v1/customer/services/probe_service/submissions', [
            'form_version' => 1, 'answers' => ['name' => 'A', 'kind' => 'a', 'detail' => 'stale', 'note' => 'n'],
        ])->assertStatus(201);

        $this->assertSame(['name' => 'A', 'kind' => 'a', 'note' => 'n'], $res->json('data.answers'));
    }

    public function test_the_draft_flow(): void
    {
        $this->publishedService('probe_service', null, $this->actor());
        $token = $this->customerToken();

        $draft = $this->post_($token, '/api/v1/customer/services/probe_service/submissions', ['form_version' => 1, 'draft' => true, 'answers' => ['name' => 'Half']])->assertStatus(201);
        $id = $draft->json('data.id');
        $this->assertSame('draft', $draft->json('data.status'));
        $this->assertSame(0, $draft->json('data.revision'));

        $this->post_($token, "/api/v1/customer/submissions/{$id}", ['form_version' => 1, 'answers' => ['name' => 'More', 'kind' => 'a']], 'PUT')->assertOk()->assertJsonPath('data.answers.name', 'More');
        // Submitting without the required fields is refused and the draft survives.
        $this->post_($token, "/api/v1/customer/submissions/{$id}/submit")->assertStatus(422);
        $this->assertSame('draft', DB::table('form_submissions')->where('id', $id)->value('status'));

        $this->post_($token, "/api/v1/customer/submissions/{$id}", ['form_version' => 1, 'answers' => ['name' => 'Done', 'kind' => 'a', 'note' => 'n']], 'PUT')->assertOk();
        $done = $this->post_($token, "/api/v1/customer/submissions/{$id}/submit")->assertOk();
        $this->assertSame('submitted', $done->json('data.status'));
        $this->assertSame(1, $done->json('data.revision'));
        $this->assertNotNull($done->json('data.submitted_at'));

        // A submitted record is no longer a draft: no edit, no delete, no second submit.
        $this->post_($token, "/api/v1/customer/submissions/{$id}", ['form_version' => 1, 'answers' => ['name' => 'X']], 'PUT')->assertStatus(409)->assertJsonPath('code', 'submission_not_editable');
        $this->post_($token, "/api/v1/customer/submissions/{$id}", [], 'DELETE')->assertStatus(409);
        $this->post_($token, "/api/v1/customer/submissions/{$id}/submit")->assertStatus(409);

        $this->assertCount(1, $this->getAs($token, '/api/v1/customer/submissions?status=submitted')->json('data'));
        $this->assertCount(0, $this->getAs($token, '/api/v1/customer/submissions?status=draft')->json('data'));
    }

    public function test_a_draft_can_be_deleted_and_a_stale_draft_must_move_to_the_new_version(): void
    {
        $info = $this->publishedService('probe_service', null, $actor = $this->actor());
        $token = $this->customerToken();
        $id = $this->post_($token, '/api/v1/customer/services/probe_service/submissions', ['form_version' => 1, 'draft' => true, 'answers' => ['name' => 'A']])->json('data.id');

        // v2 is published while the draft is open.
        $forms = app(FormAuthoringService::class);
        $v2 = $forms->newDraft($info['definition'], $actor);
        $forms->publish($v2, $actor);

        $this->post_($token, "/api/v1/customer/submissions/{$id}/submit")->assertStatus(409)->assertJsonPath('code', 'form_version_outdated');
        $this->post_($token, "/api/v1/customer/submissions/{$id}", ['form_version' => 1, 'answers' => []], 'PUT')->assertStatus(409);
        $moved = $this->post_($token, "/api/v1/customer/submissions/{$id}", ['form_version' => 2, 'answers' => ['name' => 'A', 'kind' => 'a', 'note' => 'n']], 'PUT')->assertOk();
        $this->assertSame(2, $moved->json('data.form.version'));
        $this->post_($token, "/api/v1/customer/submissions/{$id}/submit")->assertOk();

        $other = $this->post_($token, '/api/v1/customer/services/probe_service/submissions', ['form_version' => 2, 'draft' => true, 'answers' => []])->json('data.id');
        $this->post_($token, "/api/v1/customer/submissions/{$other}", [], 'DELETE')->assertOk();
        $this->getAs($token, "/api/v1/customer/submissions/{$other}")->assertStatus(404);
    }

    public function test_a_submission_is_private_to_its_owner_but_staff_see_it_masked(): void
    {
        $this->publishedService('probe_service', null, $this->actor());
        $alice = $this->customerToken();
        $bob = $this->customerToken();
        $id = $this->post_($alice, '/api/v1/customer/services/probe_service/submissions', [
            'form_version' => 1, 'answers' => ['name' => 'A', 'kind' => 'a', 'note' => 'n', 'tax_id' => 'SECRET-1'],
        ])->json('data.id');

        $this->getAs($bob, "/api/v1/customer/submissions/{$id}")->assertStatus(404);
        $this->post_($bob, "/api/v1/customer/submissions/{$id}/submit")->assertStatus(404);
        $this->post_($bob, "/api/v1/customer/submissions/{$id}", [], 'DELETE')->assertStatus(404);
        $this->assertCount(0, $this->getAs($bob, '/api/v1/customer/submissions')->json('data'));
        $this->getAs($bob, '/api/v1/customer/submissions/not-a-uuid')->assertStatus(404);

        $ops = $this->loginAs($this->staff([], 'operations'), 'staff_dashboard');
        $seen = $this->getAs($ops, "/api/v1/admin/form-submissions/{$id}")->assertOk();
        $this->assertSame('***', $seen->json('data.answers.tax_id'));
        $this->assertSame('A', $seen->json('data.answers.name'));
        $this->getAs($this->loginAs($this->staff([], 'support'), 'staff_dashboard'), "/api/v1/admin/form-submissions/{$id}")->assertStatus(403);
    }

    public function test_attachments_are_linked_checked_and_protected(): void
    {
        $this->publishedService('probe_service', null, $this->actor());
        $alice = $this->customerToken();
        $bob = $this->customerToken();
        $uri = '/api/v1/customer/services/probe_service/submissions';
        $base = ['name' => 'A', 'kind' => 'a', 'note' => 'n'];

        $mine = $this->uploadPng($alice);
        $others = $this->uploadPng($bob);
        $wrongPurpose = (function () use ($alice): string {
            config(['portak_files.purposes.probe_doc' => ['max_kb' => 10, 'mimes' => ['image/png'], 'audiences' => []]]);

            return $this->uploadPng($alice, 'probe_doc');
        })();

        // Someone else's file, a file of another purpose, an unknown id, and one id twice are all refused alike.
        foreach ([$others, $wrongPurpose, '00000000-0000-4000-8000-000000000000'] as $bad) {
            $this->post_($alice, $uri, ['form_version' => 1, 'answers' => $base, 'files' => ['attach' => [$bad]]])->assertStatus(422)->assertJsonStructure(['errors' => ['attach']]);
        }
        $this->post_($alice, $uri, ['form_version' => 1, 'answers' => $base, 'files' => ['attach' => [$mine, $mine]]])->assertStatus(422);

        $ok = $this->post_($alice, $uri, ['form_version' => 1, 'answers' => $base, 'files' => ['attach' => [$mine]]])->assertStatus(201);
        $this->assertSame($mine, $ok->json('data.files.attach.0.id'));
        $this->assertSame('image/png', $ok->json('data.files.attach.0.mime'));
        $this->assertSame(1, DB::table('form_submission_files')->where('file_id', $mine)->count());

        // One file, one place; and it cannot be deleted from under its submission.
        $this->post_($alice, $uri, ['form_version' => 1, 'answers' => $base, 'files' => ['attach' => [$mine]]])->assertStatus(422);
        $this->post_($alice, "/api/v1/files/{$mine}", [], 'DELETE')->assertStatus(409)->assertJsonPath('code', 'file_in_use');

        // A condition makes the attachment mandatory for big quantities, but `qty` also hides `note`.
        $this->post_($alice, $uri, ['form_version' => 1, 'answers' => ['name' => 'A', 'kind' => 'a', 'qty' => 60]])->assertStatus(422)->assertJsonStructure(['errors' => ['attach']]);
    }

    public function test_revisions_keep_history_and_the_version(): void
    {
        $this->publishedService('probe_service', null, $this->actor());
        $user = $this->customer();
        $token = $this->customerToken($user);
        $id = $this->post_($token, '/api/v1/customer/services/probe_service/submissions', ['form_version' => 1, 'answers' => ['name' => 'First', 'kind' => 'a', 'note' => 'n']])->json('data.id');
        $checksum = DB::table('form_submissions')->where('id', $id)->value('schema_checksum');

        $context = $this->contextFor($user, \App\Modules\Auth\Enums\Audience::from('customer_app'));
        $revised = app(FormSubmissionService::class)->revise($context, $id, ['answers' => ['name' => 'Second', 'kind' => 'a', 'note' => 'n']], 'customer corrected the name');

        $this->assertSame(2, $revised['revision']);
        $this->assertSame('Second', $revised['answers']['name']);
        $this->assertSame($checksum, DB::table('form_submissions')->where('id', $id)->value('schema_checksum'));
        $history = DB::table('form_submission_revisions')->where('submission_id', $id)->orderBy('revision')->get();
        $this->assertSame([1, 2], $history->pluck('revision')->map(fn ($r) => (int) $r)->all());
        $this->assertSame('First', json_decode($history[0]->answers, true)['name']);
        $this->assertSame('customer corrected the name', $history[1]->reason);
        $this->assertTrue(DB::table('audit_logs')->where('event', 'forms.submission.revised')->exists());
    }
}
