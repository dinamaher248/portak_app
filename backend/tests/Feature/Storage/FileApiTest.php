<?php

declare(strict_types=1);

namespace Tests\Feature\Storage;

use App\Models\User;
use App\Modules\Storage\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 04 / S3: private files, sniffed types, signed 2-minute downloads (D4-04), tenant isolation. */
final class FileApiTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('portak_files');
        config(['portak_files.disk' => 'portak_files', 'portak_files.purposes' => [
            'probe_doc' => ['max_kb' => 10, 'mimes' => ['text/plain', 'image/png'], 'audiences' => []],
            'staff_only_doc' => ['max_kb' => 10, 'mimes' => ['text/plain'], 'audiences' => ['staff_dashboard']],
        ]]);
    }

    private function text(string $name = 'note.txt', string $content = 'hello world'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /**
     * A genuine upload. UploadedFile::fake() derives getMimeType() from the file NAME, which would defeat a test
     * about content sniffing, so these go through a real temp file.
     */
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'portak');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function upload(string $token, ?UploadedFile $file = null, string $purpose = 'probe_doc')
    {
        $this->app['auth']->forgetGuards(); // the Sanctum guard caches the previous request's user within one test

        return $this->post('/api/v1/files', ['purpose' => $purpose, 'file' => $file ?? $this->text()], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function customerToken(?User $user = null): string
    {
        return $this->loginAs($user ?? $this->customer(), 'customer_app');
    }

    public function test_upload_stores_the_bytes_under_a_random_key_and_cleans_the_name(): void
    {
        $token = $this->customerToken();
        $res = $this->upload($token, $this->text('../../etc/evil name.txt'))->assertStatus(201);

        $this->assertSame('evil name.txt', $res->json('data.original_name'));
        $this->assertSame('text/plain', $res->json('data.mime'));
        $this->assertSame(hash('sha256', 'hello world'), $res->json('data.sha256'));
        $this->assertArrayNotHasKey('path', $res->json('data'));

        $row = StoredFile::query()->findOrFail($res->json('data.id'));
        $this->assertStringNotContainsString('evil', $row->path);
        $this->assertStringNotContainsString('.', basename($row->path), 'no client extension in the storage key');
        Storage::disk('portak_files')->assertExists($row->path);
        $this->assertNull($row->organization_id);
    }

    public function test_the_type_is_sniffed_from_the_content_not_taken_from_the_client(): void
    {
        $token = $this->customerToken();

        $this->upload($token, $this->realFile('photo.png', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n"))->assertStatus(422)->assertJsonPath('code', 'file_type_not_allowed');

        $png = $this->upload($token, $this->realFile('image.txt', base64_decode(self::PNG)))->assertStatus(201);
        $this->assertSame('image/png', $png->json('data.mime'));
    }

    public function test_purpose_size_and_audience_rules(): void
    {
        $token = $this->customerToken();

        $this->upload($token, null, 'nope')->assertStatus(422)->assertJsonPath('code', 'file_purpose_unknown');
        $this->upload($token, $this->text('big.txt', str_repeat('a', 11 * 1024)))->assertStatus(422)->assertJsonPath('code', 'file_too_large');
        $this->upload($token, null, 'staff_only_doc')->assertStatus(403)->assertJsonPath('code', 'file_purpose_not_allowed');
        $this->upload($this->loginAs($this->staff([], 'admin'), 'staff_dashboard'), null, 'staff_only_doc')->assertStatus(201);
        $this->app['auth']->forgetGuards();
        $this->post('/api/v1/files', ['purpose' => 'probe_doc'], ['Accept' => 'application/json'])->assertStatus(401);
    }

    public function test_signed_download_works_without_a_bearer_token_and_sends_safe_headers(): void
    {
        $token = $this->customerToken();
        $id = $this->upload($token)->json('data.id');

        $url = $this->getAs($token, "/api/v1/files/{$id}/download-url")->assertOk()->assertJsonPath('data.expires_in', 120)->json('data.url');

        $res = $this->get($url)->assertOk();
        $this->assertSame('hello world', $res->streamedContent());
        $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
    }

    public function test_the_signed_link_expires_and_cannot_be_tampered_with(): void
    {
        $token = $this->customerToken();
        $id = $this->upload($token)->json('data.id');
        $url = $this->getAs($token, "/api/v1/files/{$id}/download-url")->json('data.url');

        $tampered = preg_replace('/([?&])u=\d+/', '${1}u=999999', $url);
        $this->get($tampered)->assertStatus(403);
        $this->get(preg_replace('/([?&])p=0/', '${1}p=1', $url))->assertStatus(403);
        $this->get(preg_replace('/\/download\?/', '/download?x=1&', $url))->assertStatus(403);

        $this->travel(3)->minutes();
        $this->get($url)->assertStatus(403);
    }

    public function test_a_suspended_user_loses_the_link_and_a_deleted_file_disappears(): void
    {
        $user = $this->customer();
        $token = $this->customerToken($user);
        $id = $this->upload($token)->json('data.id');
        $url = $this->getAs($token, "/api/v1/files/{$id}/download-url")->json('data.url');

        $user->forceFill(['status' => 'suspended'])->save();
        $this->get($url)->assertStatus(404);
        $user->forceFill(['status' => 'active'])->save();

        $this->get($url)->assertOk();
        $this->sendAs($token, 'DELETE', "/api/v1/files/{$id}")->assertOk();
        $this->get($url)->assertStatus(404);
        $this->getAs($token, "/api/v1/files/{$id}")->assertStatus(404);
        $this->assertSame('deleted', StoredFile::withTrashed()->findOrFail($id)->status);
    }

    public function test_files_are_isolated_between_users_and_organisations(): void
    {
        $alice = $this->customerToken();
        $id = $this->upload($alice)->json('data.id');

        $bob = $this->customerToken();
        $this->getAs($bob, "/api/v1/files/{$id}")->assertStatus(404);
        $this->getAs($bob, "/api/v1/files/{$id}/download-url")->assertStatus(404);
        $this->sendAs($bob, 'DELETE', "/api/v1/files/{$id}")->assertStatus(404);

        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $ownerA = $this->grant(User::factory()->create(), 'transport_owner', $a);
        $dispatcherA = $this->grant(User::factory()->create(), 'transport_dispatcher', $a);
        $ownerB = $this->grant(User::factory()->create(), 'transport_owner', $b);

        $orgFile = $this->upload($this->loginAs($ownerA, 'transport_portal'))->assertStatus(201);
        $this->assertSame($a->id, $orgFile->json('data.organization_id'));
        $orgId = $orgFile->json('data.id');

        $this->getAs($this->loginAs($dispatcherA, 'transport_portal'), "/api/v1/files/{$orgId}")->assertOk();
        $this->sendAs($this->loginAs($dispatcherA, 'transport_portal'), 'DELETE', "/api/v1/files/{$orgId}")->assertStatus(403)->assertJsonPath('code', 'file_forbidden');
        $this->getAs($this->loginAs($ownerB, 'transport_portal'), "/api/v1/files/{$orgId}")->assertStatus(404);
    }

    public function test_platform_staff_can_read_any_file_and_the_upload_is_audited(): void
    {
        $id = $this->upload($this->customerToken())->json('data.id');

        $admin = $this->loginAs($this->staff([], 'admin'), 'staff_dashboard');
        $this->getAs($admin, "/api/v1/files/{$id}")->assertOk();
        $url = $this->getAs($admin, "/api/v1/files/{$id}/download-url")->json('data.url');
        $this->get($url)->assertOk();

        $row = DB::table('audit_logs')->where('event', 'file.uploaded')->orderByDesc('id')->first();
        $this->assertSame($id, json_decode((string) $row->context, true)['file_id']);
        $this->assertNotNull(DB::table('audit_logs')->where('event', 'file.downloaded')->first());
    }

    public function test_the_full_flow_works_under_the_restricted_runtime_role_and_rls_hides_files_without_context(): void
    {
        $this->requirePostgres();
        $owner = $this->customer();
        $token = $this->customerToken($owner);
        $other = $this->customerToken();
        $this->useRuntimeRole();

        $id = $this->upload($token)->assertStatus(201)->json('data.id');
        $url = $this->getAs($token, "/api/v1/files/{$id}/download-url")->assertOk()->json('data.url');
        $this->get($url)->assertOk(); // the signed link opens its own database context
        $this->getAs($other, "/api/v1/files/{$id}")->assertStatus(404);

        $this->withRls([], fn () => $this->assertSame(0, DB::table('stored_files')->count()));
        $this->withRls(['app.current_user' => (string) $owner->id], fn () => $this->assertSame(1, DB::table('stored_files')->where('id', $id)->count()));
    }
}
