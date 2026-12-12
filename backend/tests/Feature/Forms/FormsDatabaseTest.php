<?php

declare(strict_types=1);

namespace Tests\Feature\Forms;

use App\Modules\Forms\Services\FormAuthoringService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsForms;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 05: the database itself refuses to rewrite published forms and submission history (PostgreSQL triggers + RLS). */
final class FormsDatabaseTest extends AuthzTestCase
{
    use BuildsForms;
    use InteractsWithRuntimeRole;

    /** @return array<string, mixed> */
    private function published(): array
    {
        return $this->publishedService('db_probe', null, $this->staff([], 'admin')->id);
    }

    private function submission(int $versionId, int $userId, ?int $orgId = null, string $status = 'submitted'): string
    {
        $id = (string) Str::uuid();
        DB::table('form_submissions')->insert([
            'id' => $id, 'form_version_id' => $versionId, 'submitted_by' => $userId, 'organization_id' => $orgId, 'status' => $status,
            'answers' => '{}', 'schema_checksum' => 'sha256:'.str_repeat('a', 64), 'revision' => $status === 'draft' ? 0 : 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_a_published_version_and_everything_under_it_is_frozen(): void
    {
        $this->requirePostgres();
        $p = $this->published();
        $v = $p['version_id'];
        $fieldId = (int) DB::table('form_fields')->where('form_version_id', $v)->where('key', 'kind')->value('id');
        $sectionId = (int) DB::table('form_sections')->where('form_version_id', $v)->value('id');

        $refuse = fn (callable $statement) => $this->assertDatabaseRefuses($statement);
        $refuse(fn () => DB::table('form_versions')->where('id', $v)->update(['version_no' => 9]));
        $refuse(fn () => DB::table('form_versions')->where('id', $v)->update(['schema_checksum' => 'sha256:'.str_repeat('0', 64)]));
        $refuse(fn () => DB::table('form_versions')->where('id', $v)->update(['status' => 'draft']));
        $refuse(fn () => DB::table('form_versions')->where('id', $v)->delete());
        $refuse(fn () => DB::table('form_fields')->where('id', $fieldId)->update(['required' => false]));
        $refuse(fn () => DB::table('form_fields')->where('id', $fieldId)->delete());
        $refuse(fn () => DB::table('form_sections')->where('id', $sectionId)->update(['sort' => 7]));
        $refuse(fn () => DB::table('form_sections')->insert(['form_version_id' => $v, 'key' => 'late', 'title' => '{}', 'sort' => 9]));
        $refuse(fn () => DB::table('form_field_options')->insert(['field_id' => $fieldId, 'value' => 'late', 'label' => '{}', 'sort' => 9, 'active' => true]));
        $refuse(fn () => DB::table('form_field_options')->where('field_id', $fieldId)->where('value', 'a')->update(['active' => false]));
        $refuse(fn () => DB::table('form_conditions')->where('form_version_id', $v)->delete());
        $refuse(fn () => DB::table('form_file_requirements')->update(['max_files' => 9]));

        // The only change allowed is archiving; after that nothing at all.
        DB::table('form_versions')->where('id', $v)->update(['status' => 'archived']);
        $refuse(fn () => DB::table('form_versions')->where('id', $v)->update(['status' => 'published']));
        $refuse(fn () => DB::table('form_fields')->where('id', $fieldId)->update(['required' => false]));
    }

    public function test_drafts_stay_editable_and_two_versions_can_never_be_published_at_once(): void
    {
        $this->requirePostgres();
        $p = $this->published();
        $draft = app(FormAuthoringService::class)->newDraft($p['definition'], 1);

        DB::table('form_fields')->where('form_version_id', $draft)->where('key', 'name')->update(['required' => false]);
        DB::table('form_sections')->where('form_version_id', $draft)->where('key', 'extra')->delete();
        $this->assertSame(1, DB::table('form_sections')->where('form_version_id', $draft)->count());

        $this->assertDatabaseRefuses(fn () => DB::table('form_versions')->where('id', $draft)->update(['status' => 'published', 'schema_checksum' => 'sha256:x']));
        DB::table('form_versions')->where('id', $draft)->delete(); // a draft may be discarded; its children cascade
        $this->assertSame(0, DB::table('form_fields')->where('form_version_id', $draft)->count());
    }

    public function test_a_submitted_submission_keeps_its_version_checksum_and_history(): void
    {
        $this->requirePostgres();
        $p = $this->published();
        $user = $this->customer();
        $id = $this->submission($p['version_id'], $user->id);
        DB::table('form_submission_revisions')->insert(['submission_id' => $id, 'revision' => 1, 'changed_by' => $user->id, 'answers' => '{}', 'created_at' => now()]);

        $this->assertDatabaseRefuses(fn () => DB::table('form_submissions')->where('id', $id)->update(['schema_checksum' => 'sha256:'.str_repeat('b', 64)]));
        $this->assertDatabaseRefuses(fn () => DB::table('form_submissions')->where('id', $id)->update(['status' => 'draft', 'revision' => 0]));
        $this->assertDatabaseRefuses(fn () => DB::table('form_submissions')->where('id', $id)->update(['form_version_id' => DB::table('form_versions')->where('form_definition_id', '!=', $p['definition'])->value('id')]));
        $this->assertDatabaseRefuses(fn () => DB::table('form_submission_revisions')->where('submission_id', $id)->update(['reason' => 'rewrite']));
        $this->assertDatabaseRefuses(fn () => DB::table('form_submission_revisions')->where('submission_id', $id)->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('form_versions')->where('id', $p['version_id'])->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('form_submissions')->where('id', $id)->update(['status' => 'bogus']));

        // Ordinary updates (answers, revision) are fine.
        DB::table('form_submissions')->where('id', $id)->update(['answers' => '{"a":1}', 'revision' => 2]);
        $this->assertSame(2, (int) DB::table('form_submissions')->where('id', $id)->value('revision'));
    }

    public function test_rls_gives_a_submission_to_its_owner_organisation_and_platform_staff_only(): void
    {
        $this->requirePostgres();
        $p = $this->published();
        $alice = $this->customer();
        $bob = $this->customer();
        $staff = $this->staff([], 'admin');
        $org = $this->organization('customs_office', 'active', 'Broker');
        $orgMember = $this->grant($this->customer(), 'customs_broker', $org);

        $a = $this->submission($p['version_id'], $alice->id);
        $b = $this->submission($p['version_id'], $bob->id);
        $o = $this->submission($p['version_id'], $alice->id, $org->id);
        DB::table('form_submission_revisions')->insert(['submission_id' => $a, 'revision' => 1, 'changed_by' => $alice->id, 'answers' => '{}', 'created_at' => now()]);
        DB::table('form_submission_revisions')->insert(['submission_id' => $b, 'revision' => 1, 'changed_by' => $bob->id, 'answers' => '{}', 'created_at' => now()]);
        $this->useRuntimeRole();

        $count = fn (string $table): int => DB::table($table)->count();
        $this->withRls([], fn () => $this->assertSame(0, $count('form_submissions'), 'no context, no rows'));
        $this->withRls(['app.current_user' => (string) $alice->id], function () use ($count): void {
            $this->assertSame(2, $count('form_submissions'));
            $this->assertSame(1, $count('form_submission_revisions'), 'revisions follow their parent');
        });
        $this->withRls(['app.current_user' => (string) $bob->id], fn () => $this->assertSame(1, $count('form_submissions')));
        $this->withRls(['app.current_user' => (string) $orgMember->id, 'app.current_org' => (string) $org->id], fn () => $this->assertSame(1, $count('form_submissions'), 'the acting organisation sees its own'));
        $this->withRls(['app.current_user' => (string) $staff->id, 'app.platform_access' => 'on'], fn () => $this->assertSame(3, $count('form_submissions')));

        // Writes: only as yourself.
        $this->assertDatabaseRefuses(fn () => $this->withRls(['app.current_user' => (string) $bob->id], fn () => DB::table('form_submissions')->insert([
            'id' => (string) Str::uuid(), 'form_version_id' => $p['version_id'], 'submitted_by' => $alice->id, 'status' => 'draft', 'answers' => '{}',
            'schema_checksum' => 'sha256:x', 'revision' => 0, 'created_at' => now(), 'updated_at' => now(),
        ])));
        $this->withRls(['app.current_user' => (string) $bob->id], fn () => $this->assertSame(0, DB::table('form_submissions')->where('id', $a)->update(['answers' => '{"x":1}'])));
        // The runtime role can read the catalogue and write drafts, never rewrite a published version (trigger, even for it).
        $this->assertDatabaseRefuses(fn () => DB::table('form_versions')->where('id', $p['version_id'])->update(['schema_checksum' => 'sha256:x']));
    }
}

