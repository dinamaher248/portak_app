<?php

declare(strict_types=1);

namespace Tests\Feature\Forms;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsForms;

/** Step 05 / S3: staff authoring of forms and services (D5-04, D5-05, D5-11). */
final class FormAuthoringApiTest extends AuthzTestCase
{
    use BuildsForms;

    private function admin(): string
    {
        return $this->loginAs($this->staff([], 'admin'), 'staff_dashboard');
    }

    public function test_the_full_authoring_lifecycle_and_immutability(): void
    {
        $token = $this->admin();

        $created = $this->sendAs($token, 'POST', '/api/v1/admin/forms', ['key' => 'life-cycle', 'name' => ['en' => 'L', 'ar' => 'ل'], 'content' => $this->formContent()])->assertStatus(201);
        $definition = $created->json('data.definition_id');
        $v1 = $created->json('data.version_id');

        $published = $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v1}/publish")->assertOk();
        $this->assertMatchesRegularExpression('/^sha256:[0-9a-f]{64}$/', $published->json('data.checksum'));

        // Frozen: no edit, no discard, no second publish, whatever the caller's rights.
        $this->sendAs($token, 'PUT', "/api/v1/admin/form-versions/{$v1}", ['content' => $this->formContent()])->assertStatus(409)->assertJsonPath('code', 'form_version_immutable');
        $this->sendAs($token, 'DELETE', "/api/v1/admin/form-versions/{$v1}")->assertStatus(409);
        $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v1}/publish")->assertStatus(409);

        // Next version starts as a copy; publishing it archives v1 and the checksum follows the content.
        $v2 = $this->sendAs($token, 'POST', "/api/v1/admin/forms/{$definition}/drafts")->assertStatus(201)->json('data.version_id');
        $this->sendAs($token, 'POST', "/api/v1/admin/forms/{$definition}/drafts")->assertStatus(409)->assertJsonPath('code', 'form_draft_exists');
        $copy = $this->getAs($token, "/api/v1/admin/form-versions/{$v2}")->assertOk();
        $this->assertSame('draft', $copy->json('data.status'));
        $this->assertCount(2, $copy->json('data.content.sections'));

        $changed = $this->formContent();
        $changed['sections'][0]['fields'][0]['validation']['max_length'] = 30;
        $this->sendAs($token, 'PUT', "/api/v1/admin/form-versions/{$v2}", ['content' => $changed])->assertOk();
        $p2 = $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v2}/publish")->assertOk();
        $this->assertNotSame($published->json('data.checksum'), $p2->json('data.checksum'));

        $this->assertSame('archived', DB::table('form_versions')->where('id', $v1)->value('status'));
        $this->assertSame('published', DB::table('form_versions')->where('id', $v2)->value('status'));
        $this->assertSame(1, DB::table('form_versions')->where('form_definition_id', $definition)->where('status', 'published')->count());
        $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v1}/archive")->assertStatus(409);
        $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v2}/archive")->assertOk();

        foreach (['forms.definition.created', 'forms.version.drafted', 'forms.version.edited', 'forms.version.published', 'forms.version.archived'] as $event) {
            $this->assertTrue(DB::table('audit_logs')->where('event', $event)->exists(), "audited: {$event}");
        }
    }

    public function test_the_same_content_always_has_the_same_checksum(): void
    {
        $token = $this->admin();
        $sums = [];
        foreach (['one-a', 'one-b'] as $key) {
            $v = $this->sendAs($token, 'POST', '/api/v1/admin/forms', ['key' => $key, 'name' => ['en' => 'x', 'ar' => 'س'], 'content' => $this->formContent()])->json('data.version_id');
            $sums[] = $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v}/publish")->json('data.checksum');
        }
        $this->assertSame($sums[0], $sums[1]);
    }

    /** @return iterable<string, array{0: callable(array<string, mixed>): array<string, mixed>, 1: string}> */
    public static function badDrafts(): iterable
    {
        yield 'no sections' => [fn ($c) => ['sections' => []] + $c, 'sections'];
        yield 'duplicate field key' => [function ($c) {
            $c['sections'][1]['fields'][0]['key'] = 'name';

            return $c;
        }, 'sections.1.fields.0.key'];
        yield 'unknown type' => [function ($c) {
            $c['sections'][0]['fields'][0]['type'] = 'script';

            return $c;
        }, 'sections.0.fields.0.type'];
        yield 'missing arabic label' => [function ($c) {
            $c['sections'][0]['fields'][0]['label'] = ['en' => 'Name'];

            return $c;
        }, 'sections.0.fields.0.label'];
        yield 'select without options' => [function ($c) {
            $c['sections'][0]['fields'][1]['options'] = [];

            return $c;
        }, 'sections.0.fields.1.options'];
        yield 'rule not allowed for the type' => [function ($c) {
            $c['sections'][0]['fields'][0]['validation'] = ['min' => 1];

            return $c;
        }, 'sections.0.fields.0.validation.min'];
        yield 'regex that does not compile' => [function ($c) {
            $c['sections'][0]['fields'][0]['validation'] = ['pattern' => '(oops'];

            return $c;
        }, 'sections.0.fields.0.validation.pattern'];
        yield 'file field without requirement' => [function ($c) {
            $c['sections'][0]['fields'][5]['file_requirement'] = null;

            return $c;
        }, 'sections.0.fields.5.file_requirement'];
        yield 'file mime outside the whitelist' => [function ($c) {
            $c['sections'][0]['fields'][5]['file_requirement']['mimes'] = ['text/html'];

            return $c;
        }, 'sections.0.fields.5.file_requirement.mimes'];
        yield 'condition on a missing target' => [function ($c) {
            $c['conditions'][0]['target'] = 'field:ghost';

            return $c;
        }, 'conditions.0.target'];
        yield 'condition referencing a later field' => [function ($c) {
            $c['conditions'][0]['expression']['left'] = ['field' => 'note'];

            return $c;
        }, 'conditions.0.expression'];
        yield 'condition referencing itself' => [function ($c) {
            $c['conditions'][0]['expression']['left'] = ['field' => 'detail'];

            return $c;
        }, 'conditions.0.expression'];
        yield 'require on a section' => [function ($c) {
            $c['conditions'][] = ['target' => 'section:extra', 'effect' => 'require', 'expression' => ['op' => 'filled', 'left' => ['field' => 'name']]];

            return $c;
        }, 'conditions.4.effect'];
        yield 'code in an expression' => [function ($c) {
            $c['conditions'][0]['expression'] = ['op' => 'exec', 'cmd' => 'rm -rf /'];

            return $c;
        }, 'conditions.0.expression'];
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $mutate */
    #[\PHPUnit\Framework\Attributes\DataProvider('badDrafts')]
    public function test_invalid_drafts_are_refused_with_the_failing_path(callable $mutate, string $path): void
    {
        $token = $this->admin();
        $response = $this->sendAs($token, 'POST', '/api/v1/admin/forms', ['key' => 'bad-one', 'name' => ['en' => 'x', 'ar' => 'س'], 'content' => $mutate($this->formContent())]);

        $response->assertStatus(422);
        $this->assertArrayHasKey($path, $response->json('errors') ?? $response->json('data.errors') ?? [], json_encode($response->json()));
        $this->assertFalse(DB::table('form_definitions')->where('key', 'bad-one')->exists(), 'nothing was stored');
    }

    public function test_preview_runs_sample_answers_against_any_version(): void
    {
        $token = $this->admin();
        $v = $this->sendAs($token, 'POST', '/api/v1/admin/forms', ['key' => 'prev', 'name' => ['en' => 'x', 'ar' => 'س'], 'content' => $this->formContent()])->json('data.version_id');

        $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v}/preview", ['answers' => ['name' => 'A', 'kind' => 'b']])->assertStatus(422);
        $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v}/preview", ['answers' => ['name' => 'A', 'kind' => 'b', 'detail' => 'd', 'note' => 'n']])
            ->assertOk()->assertJsonPath('data.answers.detail', 'd');
        $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$v}/preview", ['answers' => ['name' => 'A', 'kind' => 'a', 'qty' => 60, 'note' => 'n'], 'files' => ['attach' => [['mime' => 'image/png', 'size' => 5]]]])->assertOk();
    }

    public function test_permissions_are_split_between_reading_editing_and_publishing(): void
    {
        $ops = $this->loginAs($this->staff([], 'operations'), 'staff_dashboard');
        $support = $this->loginAs($this->staff([], 'support'), 'staff_dashboard');

        $this->getAs($ops, '/api/v1/admin/forms')->assertOk();
        $this->getAs($ops, '/api/v1/admin/services')->assertOk();
        $this->getAs($support, '/api/v1/admin/forms')->assertStatus(403);
        $this->sendAs($ops, 'POST', '/api/v1/admin/forms', ['key' => 'x-form', 'name' => ['en' => 'x', 'ar' => 'س']])->assertStatus(403);

        $admin = $this->admin();
        $v = $this->sendAs($admin, 'POST', '/api/v1/admin/forms', ['key' => 'perm-form', 'name' => ['en' => 'x', 'ar' => 'س'], 'content' => $this->formContent()])->json('data.version_id');
        $this->sendAs($ops, 'POST', "/api/v1/admin/form-versions/{$v}/publish")->assertStatus(403);

        // Other audiences never reach the admin routes.
        $customer = $this->loginCustomer($this->customer());
        $this->getAs($customer, '/api/v1/admin/forms')->assertStatus(403);
    }

    public function test_service_management_and_activation_rules(): void
    {
        $token = $this->admin();
        $service = $this->sendAs($token, 'POST', '/api/v1/admin/services', [
            'key' => 'probe_svc', 'kind' => 'fulfilment_service', 'country' => 'sd', 'name' => ['en' => 'Probe', 'ar' => 'تجربة'],
        ])->assertStatus(201)->json('data.id');
        $this->sendAs($token, 'POST', '/api/v1/admin/services', ['key' => 'probe_svc', 'kind' => 'fulfilment_service', 'country' => 'SD', 'name' => ['en' => 'x', 'ar' => 'س']])->assertStatus(409);
        $this->sendAs($token, 'POST', '/api/v1/admin/services', ['key' => 'zz_svc', 'kind' => 'fulfilment_service', 'country' => 'ZZ', 'name' => ['en' => 'x', 'ar' => 'س']])->assertStatus(422);

        // No form, no activation.
        $this->sendAs($token, 'POST', "/api/v1/admin/services/{$service}/activate")->assertStatus(409)->assertJsonPath('code', 'service_not_ready');

        $created = $this->sendAs($token, 'POST', '/api/v1/admin/forms', ['key' => 'svc-form', 'name' => ['en' => 'x', 'ar' => 'س'], 'content' => $this->formContent()])->json('data');
        $this->sendAs($token, 'PUT', "/api/v1/admin/services/{$service}/form", ['form_definition_id' => $created['definition_id']])->assertOk();
        // A bound but UNPUBLISHED form still blocks activation.
        $this->sendAs($token, 'POST', "/api/v1/admin/services/{$service}/activate")->assertStatus(409);
        $this->sendAs($token, 'POST', "/api/v1/admin/form-versions/{$created['version_id']}/publish")->assertOk();
        $this->sendAs($token, 'POST', "/api/v1/admin/services/{$service}/activate")->assertOk()->assertJsonPath('data.status', 'active');

        // An active service keeps its form; retire first.
        $this->sendAs($token, 'PUT', "/api/v1/admin/services/{$service}/form", ['form_definition_id' => $created['definition_id']])->assertStatus(409)->assertJsonPath('code', 'service_active');
        $this->sendAs($token, 'PUT', "/api/v1/admin/services/{$service}/paths/already_purchased", ['mode' => 'selectable'])->assertOk();
        $this->sendAs($token, 'PUT', "/api/v1/admin/services/{$service}/paths/nowhere", ['mode' => 'selectable'])->assertStatus(422);
        $this->sendAs($token, 'PUT', "/api/v1/admin/services/{$service}/paths/already_purchased", ['mode' => 'free'])->assertStatus(422);
        $this->sendAs($token, 'PATCH', "/api/v1/admin/services/{$service}", ['name' => ['en' => 'Renamed', 'ar' => 'جديد']])->assertOk();
        $this->sendAs($token, 'POST', "/api/v1/admin/services/{$service}/retire")->assertOk();

        $list = $this->getAs($token, '/api/v1/admin/services?country=SD&status=retired')->assertOk();
        $this->assertSame('Renamed', $list->json('data.0.name.en'));
        $this->assertSame(['already_purchased' => 'selectable'], $list->json('data.0.entry_paths'));
        $this->assertTrue(DB::table('audit_logs')->where('event', 'services.service.status_changed')->exists());
    }
}
