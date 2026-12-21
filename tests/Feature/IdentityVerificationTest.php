<?php

namespace Tests\Feature;

use App\Enums\IdentityVerificationAnalysisStatus;
use App\Enums\IdentityVerificationOutcome;
use App\Enums\IdentityVerificationStatus;
use App\Enums\UserRole;
use App\Jobs\AnalyzeIdentityVerificationDocument;
use App\Models\AdminActionAudit;
use App\Models\IdentityVerificationAnalysis;
use App\Models\IdentityVerificationDecision;
use App\Models\IdentityVerificationRequest as IdentityVerificationRecord;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class IdentityVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeTrustedPrivateDisk('identity_documents');
    }

    public function test_user_can_submit_jpeg_png_and_pdf_documents_to_private_storage(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('identity-verifications.store'), [
            'documents' => [
                ['type' => 'tazkira', 'file' => $this->jpeg('tazkira.jpg')],
                ['type' => 'passport', 'file' => $this->png('passport.jpg')],
                ['type' => 'national_id', 'file' => $this->pdf('national-id.pdf')],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', IdentityVerificationStatus::Submitted->value)
            ->assertJsonCount(3, 'data.documents')
            ->assertJsonMissingPath('data.documents.0.storage_path')
            ->assertJsonMissingPath('data.documents.0.url')
            ->assertJsonMissingPath('data.active_user_id')
            ->assertJsonMissingPath('data.decision');

        $record = IdentityVerificationRecord::query()->with('documents')->sole();
        $this->assertSame($user->getKey(), $record->user_id);
        $this->assertNull($record->decided_at);
        $this->assertSame(
            ['image/jpeg', 'image/png', 'application/pdf'],
            $record->documents->pluck('mime_type')->all(),
        );
        $this->assertSame(
            ['tazkira', 'passport', 'national_id'],
            $record->documents->pluck('document_type')->map(fn ($type): string => $type->value)->all(),
        );

        foreach ($record->documents as $document) {
            Storage::disk('identity_documents')->assertExists($document->storage_path);
            $this->assertArrayNotHasKey('storage_path', $document->toArray());
            $this->assertStringNotContainsString('tazkira.jpg', $document->storage_path);
        }

        $this->assertSame('private', config('filesystems.disks.identity_documents.visibility'));
        $this->assertFalse(config('filesystems.disks.identity_documents.serve'));
        $this->assertDatabaseCount('identity_verification_decisions', 0);
    }

    public function test_upload_rejects_mime_spoofing_and_files_larger_than_five_mib(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('identity-verifications.index'))
            ->post(route('identity-verifications.store'), [
                'documents' => [
                    ['type' => 'passport', 'file' => UploadedFile::fake()->createWithContent('fake.pdf', 'not a PDF')],
                ],
            ])
            ->assertSessionHasErrors('documents.0.file');

        $this->post(route('identity-verifications.store'), [
            'documents' => [
                ['type' => 'tazkira', 'file' => UploadedFile::fake()->createWithContent('corrupt.jpg', "\xFF\xD8\xFF not a complete JPEG image")],
            ],
        ])->assertSessionHasErrors('documents.0.file');

        $this->post(route('identity-verifications.store'), [
            'documents' => [
                ['type' => 'passport', 'file' => UploadedFile::fake()->create('oversized.pdf', 5121, 'application/pdf')],
            ],
        ])->assertSessionHasErrors('documents.0.file');

        $this->assertDatabaseCount('identity_verification_requests', 0);
        $this->assertSame(['.nikahconnect-storage-health'], Storage::disk('identity_documents')->allFiles());
    }

    public function test_upload_rejects_spoofed_workflow_and_ai_fields_and_invalid_document_types(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('identity-verifications.index'))
            ->post(route('identity-verifications.store'), [
                'user_id' => User::factory()->create()->getKey(),
                'status' => 'approved',
                'decision' => 'approved',
                'ai_analysis' => ['decision' => 'approved'],
                'documents' => [
                    ['type' => 'unsupported', 'file' => $this->jpeg()],
                ],
            ])
            ->assertSessionHasErrors(['user_id', 'status', 'decision', 'ai_analysis', 'documents.0.type']);

        $this->assertDatabaseCount('identity_verification_requests', 0);
        $this->assertDatabaseCount('identity_verification_decisions', 0);
    }

    public function test_only_one_active_request_per_user_is_allowed_but_a_decided_request_does_not_block_resubmission(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $first = $this->actingAs($user)->post(route('identity-verifications.store'), [
            'documents' => [['type' => 'tazkira', 'file' => $this->jpeg()]],
        ])->assertCreated();

        $requestId = $first->json('data.id');
        $this->post(route('identity-verifications.store'), [
            'documents' => [['type' => 'passport', 'file' => $this->pdf()]],
        ])->assertSessionHasErrors('documents');

        $record = IdentityVerificationRecord::query()->findOrFail($requestId);
        $this->actingAs($admin)->patchJson(route('admin.identity-verifications.decision', $record), [
            'decision' => 'approved',
        ])->assertOk();

        $this->actingAs($user)->post(route('identity-verifications.store'), [
            'documents' => [['type' => 'passport', 'file' => $this->pdf()]],
        ])->assertCreated();

        $this->assertDatabaseCount('identity_verification_requests', 2);
    }

    public function test_database_unique_active_request_constraint_protects_against_concurrent_submissions(): void
    {
        $user = User::factory()->create();
        $record = $this->submitFor($user);
        $duplicate = new IdentityVerificationRecord;
        $duplicate->user_id = $user->getKey();
        $duplicate->status = IdentityVerificationStatus::Submitted;
        $duplicate->submitted_at = now();

        try {
            $duplicate->save();
            $this->fail('The database must reject a second active request for the same user.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('active_user_id', $exception->getMessage());
        }

        $this->assertSame(IdentityVerificationStatus::Submitted, $record->fresh()->status);
        $this->assertDatabaseCount('identity_verification_requests', 1);
    }

    public function test_users_can_only_list_and_view_their_own_request_metadata(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $record = $this->submitFor($owner);

        $this->actingAs($owner)
            ->getJson(route('identity-verifications.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $record->getKey())
            ->assertJsonMissingPath('data.data.0.documents.0.storage_path');

        $this->getJson(route('identity-verifications.show', $record))
            ->assertOk()
            ->assertJsonPath('data.id', $record->getKey());

        $this->actingAs($other)
            ->getJson(route('identity-verifications.show', $record))
            ->assertForbidden();

        $this->assertSame(1, IdentityVerificationRecord::query()->where('user_id', $owner->getKey())->count());
    }

    public function test_document_contents_are_available_only_to_admin_through_a_protected_download_route(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $record = $this->submitFor($owner);
        $document = $record->documents()->sole();
        $route = route('admin.identity-verifications.documents.show', [$record, $document->getKey()]);

        $this->actingAs($owner)->get($route)->assertForbidden();
        $this->actingAs($other)->get($route)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::Moderator]))
            ->get($route)
            ->assertForbidden();

        $this->actingAs($admin)
            ->get($route)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('Content-Disposition', 'attachment; filename="identity-document.jpg"');

        $this->actingAs($admin)
            ->get($route.'?preview=1')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="identity-document.jpg"')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox; frame-ancestors 'self'");

        $this->actingAs($admin)
            ->get(route('admin.identity-verifications.documents.show', [$record, 999999]))
            ->assertNotFound();
    }

    public function test_guests_unverified_users_and_non_admins_cannot_access_admin_verification_endpoints(): void
    {
        $owner = User::factory()->create();
        $record = $this->submitFor($owner);

        Auth::logout();
        $this->get(route('admin.identity-verifications.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->unverified()->create(['role' => UserRole::Admin]))
            ->get(route('admin.identity-verifications.index'))
            ->assertRedirect(route('verification.notice'));

        foreach ([
            User::factory()->create(),
            User::factory()->create(['role' => UserRole::Moderator]),
        ] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->getJson(route('admin.identity-verifications.index'))
                ->assertForbidden();

            $this->patchJson(route('admin.identity-verifications.decision', $record), [
                'decision' => 'approved',
            ])->assertForbidden();
        }

        $this->assertDatabaseCount('identity_verification_decisions', 0);
        $this->assertSame(IdentityVerificationStatus::Submitted, $record->fresh()->status);
    }

    public function test_admin_can_approve_and_the_decision_is_recorded_separately_and_immutably(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $record = $this->submitFor($owner);

        $this->actingAs($admin)
            ->getJson(route('admin.identity-verifications.show', $record))
            ->assertOk()
            ->assertJsonPath('data.user.id', $owner->getKey())
            ->assertJsonPath('data.documents.0.type', 'tazkira')
            ->assertJsonPath('data.decision', null)
            ->assertJsonMissingPath('data.documents.0.storage_path')
            ->assertJsonMissingPath('data.ai_analysis');

        $response = $this->patchJson(route('admin.identity-verifications.decision', $record), [
            'decision' => 'approved',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('audit.admin_user_id', $admin->getKey())
            ->assertJsonPath('audit.decision', 'approved');

        $record->refresh();
        $decision = IdentityVerificationDecision::query()->sole();
        $this->assertSame(IdentityVerificationStatus::Approved, $record->status);
        $this->assertSame(IdentityVerificationOutcome::Approved, $decision->decision);
        $this->assertSame($admin->getKey(), $decision->admin_user_id);
        $this->assertNotNull($decision->decided_at);
        $this->assertSame($response->json('audit.decided_at'), $decision->decided_at->toISOString());
        $this->assertEquals($record->decided_at, $decision->decided_at);
        $this->assertNull($decision->reason);
        $this->assertSame(0, AdminActionAudit::query()->count());

        $this->expectException(LogicException::class);
        $decision->delete();
    }

    public function test_rejection_requires_a_reason_and_records_the_admin_decision(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $record = $this->submitFor($owner);

        $this->actingAs($admin)
            ->patchJson(route('admin.identity-verifications.decision', $record), [
                'decision' => 'rejected',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->patchJson(route('admin.identity-verifications.decision', $record), [
            'decision' => 'rejected',
            'reason' => '   ',
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->patchJson(route('admin.identity-verifications.decision', $record), [
            'decision' => 'rejected',
            'reason' => 'Document details could not be confirmed.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('audit.reason', 'Document details could not be confirmed.');

        $this->assertDatabaseHas('identity_verification_decisions', [
            'verification_request_id' => $record->getKey(),
            'admin_user_id' => $admin->getKey(),
            'decision' => 'rejected',
            'reason' => 'Document details could not be confirmed.',
        ]);
        $this->assertSame(1, IdentityVerificationDecision::query()->count());

        $this->actingAs($owner)
            ->getJson(route('identity-verifications.show', $record))
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Document details could not be confirmed.')
            ->assertJsonMissingPath('data.documents.0.storage_path');

        $this->get(route('admin.identity-verifications.documents.show', [$record, $record->documents()->sole()->getKey()]))
            ->assertForbidden();
    }

    public function test_finalized_request_cannot_be_decided_again_or_by_spoofed_ai_input(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $record = $this->submitFor($owner);

        $this->actingAs($admin)
            ->patchJson(route('admin.identity-verifications.decision', $record), [
                'decision' => 'approved',
                'ai_decision' => 'approved',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ai_decision');

        $this->patchJson(route('admin.identity-verifications.decision', $record), [
            'decision' => 'approved',
        ])->assertOk();

        $this->patchJson(route('admin.identity-verifications.decision', $record), [
            'decision' => 'rejected',
            'reason' => 'Try to replace the first decision.',
        ])->assertForbidden();

        $this->assertDatabaseCount('identity_verification_decisions', 1);
        $this->assertSame(IdentityVerificationStatus::Approved, $record->fresh()->status);
    }

    public function test_user_cannot_submit_unverified_or_suspended_account_requests(): void
    {
        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)
            ->post(route('identity-verifications.store'), [
                'documents' => [['type' => 'tazkira', 'file' => $this->jpeg()]],
            ])
            ->assertRedirect(route('verification.notice'));

        $suspended = User::factory()->create([
            'suspended_at' => now(),
            'suspension_reason' => 'Test suspension.',
        ]);
        $this->actingAs($suspended)
            ->post(route('identity-verifications.store'), [
                'documents' => [['type' => 'tazkira', 'file' => $this->jpeg()]],
            ])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('identity_verification_requests', 0);
    }

    public function test_identity_verification_fields_are_not_added_to_public_discovery_profiles(): void
    {
        $viewer = User::factory()->create();
        $viewer->profile()->create($this->profileAttributes('Viewer'));
        $member = User::factory()->create();
        $member->profile()->create($this->profileAttributes('Member'));
        $this->submitFor($member);

        $this->actingAs($viewer)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.full_name', 'Member')
                ->missing('profiles.data.0.identity_verification')
                ->missing('profiles.data.0.verification_documents')
                ->missing('profiles.data.0.identity_documents'));

        $this->actingAs($member)
            ->get(route('member-profile.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->missing('identityVerification')
                ->missing('verificationDocuments')
                ->missing('identityDocuments'));
    }

    public function test_verification_schema_separates_requests_documents_and_admin_decisions(): void
    {
        $requestColumns = array_column(Schema::getColumns('identity_verification_requests'), 'name');
        $documentColumns = array_column(Schema::getColumns('identity_verification_documents'), 'name');
        $decisionColumns = array_column(Schema::getColumns('identity_verification_decisions'), 'name');

        $this->assertContains('status', $requestColumns);
        $this->assertContains('storage_path', $documentColumns);
        $this->assertContains('decision', $decisionColumns);
        $this->assertContains('admin_user_id', $decisionColumns);
        $this->assertNotContains('ai_analysis', $requestColumns);
        $this->assertNotContains('ai_analysis', $documentColumns);
        $this->assertNotContains('ai_analysis', $decisionColumns);
        $this->assertNotContains('approved_by_ai', $requestColumns);
        $this->assertNotContains('rejected_by_ai', $requestColumns);
    }

    public function test_browser_routes_render_identity_verification_pages_while_json_api_remains_available(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $record = $this->submitFor($owner);

        $this->actingAs($owner)
            ->get(route('identity-verifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('identity-verification/index')
                ->has('requests.data', 1)
                ->missing('requests.data.0.documents.0.storage_path'));

        $this->getJson(route('identity-verifications.index'))
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $record->getKey());

        $this->actingAs($admin)
            ->get(route('admin.identity-verifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/identity-verifications/index')
                ->has('requests.data', 1));

        $this->get(route('admin.identity-verifications.show', $record))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/identity-verifications/show')
                ->where('verificationRequest.id', $record->getKey())
                ->missing('verificationRequest.documents.0.storage_path'));
    }

    public function test_ocr_is_opt_in_queued_and_visible_only_to_admins(): void
    {
        Config::set('services.identity_ocr.enabled', true);
        Config::set('services.identity_ocr.token', 'test-token-that-is-not-a-secret');
        Queue::fake();

        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $record = $this->submitFor($owner);
        $document = $record->documents()->sole();
        $analysis = IdentityVerificationAnalysis::query()->where('verification_document_id', $document->getKey())->sole();

        $this->assertSame(IdentityVerificationAnalysisStatus::Pending, $analysis->status);
        Queue::assertPushed(AnalyzeIdentityVerificationDocument::class, fn ($job): bool => $job->analysisId === $analysis->getKey());

        $analysis->status = IdentityVerificationAnalysisStatus::Completed;
        $analysis->result = [
            'text' => 'Private OCR text',
            'page_count' => 1,
            'mean_confidence' => 88.5,
            'warnings' => [],
        ];
        $analysis->save();

        $this->actingAs($owner)
            ->getJson(route('identity-verifications.show', $record))
            ->assertOk()
            ->assertJsonMissingPath('data.documents.0.analysis');

        $this->actingAs($admin)
            ->getJson(route('admin.identity-verifications.show', $record))
            ->assertOk()
            ->assertJsonPath('data.documents.0.analysis.status', 'completed')
            ->assertJsonPath('data.documents.0.analysis.result.text', 'Private OCR text');

        $this->assertSame(IdentityVerificationStatus::Submitted, $record->fresh()->status);
        $this->assertStringNotContainsString('Private OCR text', (string) DB::table('identity_verification_analyses')->where('id', $analysis->getKey())->value('result'));
        $this->assertDatabaseCount('identity_verification_decisions', 0);
    }

    private function submitFor(User $user): IdentityVerificationRecord
    {
        $this->actingAs($user)->post(route('identity-verifications.store'), [
            'documents' => [['type' => 'tazkira', 'file' => $this->jpeg()]],
        ])->assertCreated();

        return IdentityVerificationRecord::query()
            ->where('user_id', $user->getKey())
            ->latest('id')
            ->firstOrFail();
    }

    private function jpeg(string $name = 'document.jpg'): UploadedFile
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagejpeg($image);
        $contents = ob_get_clean();
        imagedestroy($image);

        if (! is_string($contents)) {
            throw new \RuntimeException('The test JPEG could not be generated.');
        }

        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function png(string $name = 'document.png'): UploadedFile
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $contents = ob_get_clean();
        imagedestroy($image);

        if (! is_string($contents)) {
            throw new \RuntimeException('The test PNG could not be generated.');
        }

        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function pdf(string $name = 'document.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n",
        );
    }

    /**
     * @return array<string, string>
     */
    private function profileAttributes(string $name): array
    {
        return [
            'full_name' => $name,
            'gender' => 'female',
            'date_of_birth' => '1990-01-01',
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'marital_status' => 'never_married',
        ];
    }
}
