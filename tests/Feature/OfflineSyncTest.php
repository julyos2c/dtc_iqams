<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\OfflineSyncTransaction;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\OfflineSync\OfflineSyncKey;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_key_and_ping_require_authentication_and_keys_differ_per_account(): void
    {
        $this->getJson(route('offline-sync.ping'))->assertUnauthorized();
        $this->getJson(route('offline-sync.key'))->assertUnauthorized();

        $staff = $this->user('staff');
        $other = $this->user('staff');
        $this->actingAs($staff)->getJson(route('offline-sync.ping'))->assertOk()->assertJson(['ok' => true, 'user_id' => $staff->id])
            ->assertHeader('Cache-Control', 'no-store, private');
        $key = $this->actingAs($staff)->getJson(route('offline-sync.key'))->assertOk()->json('key');
        $this->assertSame(32, strlen(base64_decode($key)));
        $this->assertSame($key, $this->actingAs($staff)->getJson(route('offline-sync.key'))->json('key'));
        $this->assertNotSame($key, base64_encode(OfflineSyncKey::forUser($other)));
    }

    public function test_profile_change_saved_offline_is_applied_once_even_when_resubmitted(): void
    {
        $staff = $this->user('staff', ['name' => 'Original Name', 'email' => 'original@example.test']);
        $envelope = $this->envelope($staff, 'profile.update', [
            'fields' => ['name' => 'Offline Name'],
            'original' => ['name' => 'Original Name'],
        ]);

        $this->sync($staff, $envelope)->assertOk()->assertJson(['status' => 'applied', 'applied_fields' => ['name'], 'duplicate' => false]);
        $this->assertSame('Offline Name', $staff->fresh()->name);
        $this->assertSame('original@example.test', $staff->fresh()->email, 'Fields not in the change are untouched.');

        // Lost acknowledgement, retry, double-tap: the same UUID is never applied twice.
        $staff->forceFill(['name' => 'Changed Online Later'])->save();
        foreach (range(1, 3) as $attempt) {
            $this->sync($staff, $envelope)->assertOk()->assertJson(['status' => 'applied', 'duplicate' => true]);
        }
        $this->assertSame('Changed Online Later', $staff->fresh()->name);
        $this->assertSame(1, OfflineSyncTransaction::where('uuid', $envelope['uuid'])->count());
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'offline_sync.applied')->count());
        $audit = \App\Models\AuditLog::where('action', 'offline_sync.applied')->firstOrFail();
        $this->assertSame(
            ['transaction' => $envelope['uuid'], 'type' => 'profile.update', 'applied_fields' => ['name'], 'conflict_fields' => []],
            \Illuminate\Support\Arr::only($audit->metadata, ['transaction', 'type', 'applied_fields', 'conflict_fields']),
        );
        $this->assertStringNotContainsString('Offline Name', json_encode($audit->metadata), 'Audit records field names, never values.');
    }

    public function test_conflicting_field_keeps_server_value_applies_others_and_can_be_resolved(): void
    {
        $staff = $this->user('staff', ['name' => 'Server Name', 'email' => 'before@example.test']);
        // The device started from older values; only the name changed on the server since.
        $envelope = $this->envelope($staff, 'profile.update', [
            'fields' => ['name' => 'Device Name', 'email' => 'device@example.test'],
            'original' => ['name' => 'Older Name', 'email' => 'before@example.test'],
        ]);

        $response = $this->sync($staff, $envelope)->assertOk()->assertJson(['status' => 'conflict', 'applied_fields' => ['email']]);
        $this->assertSame([['field' => 'name', 'server' => 'Server Name', 'client' => 'Device Name', 'original' => 'Older Name']], $response->json('conflicts'));
        $this->assertSame('Server Name', $staff->fresh()->name, 'Newer server data is not silently overwritten.');
        $this->assertSame('device@example.test', $staff->fresh()->email);

        $other = $this->user('staff');
        $this->actingAs($other)->postJson(route('offline-sync.transactions.resolve', $envelope['uuid']), ['choice' => 'client'])->assertNotFound();

        $this->actingAs($staff)->postJson(route('offline-sync.transactions.resolve', $envelope['uuid']), ['choice' => 'client'])
            ->assertOk()->assertJson(['status' => 'resolved', 'resolution' => 'kept_device_version']);
        $this->assertSame('Device Name', $staff->fresh()->name);
        $this->actingAs($staff)->postJson(route('offline-sync.transactions.resolve', $envelope['uuid']), ['choice' => 'client'])->assertUnprocessable();
    }

    public function test_keeping_the_server_version_changes_nothing(): void
    {
        $staff = $this->user('staff', ['name' => 'Server Name']);
        $envelope = $this->envelope($staff, 'profile.update', ['fields' => ['name' => 'Device Name'], 'original' => ['name' => 'Older Name']]);
        $this->sync($staff, $envelope)->assertJson(['status' => 'conflict']);

        $this->actingAs($staff)->postJson(route('offline-sync.transactions.resolve', $envelope['uuid']), ['choice' => 'server'])
            ->assertOk()->assertJson(['resolution' => 'kept_server_version']);
        $this->assertSame('Server Name', $staff->fresh()->name);
    }

    public function test_invalid_offline_change_is_rejected_consistently_without_changes(): void
    {
        $this->user('staff', ['email' => 'taken@example.test']);
        $staff = $this->user('staff', ['email' => 'mine@example.test']);
        $envelope = $this->envelope($staff, 'profile.update', ['fields' => ['email' => 'taken@example.test'], 'original' => ['email' => 'mine@example.test']]);

        $this->sync($staff, $envelope)->assertUnprocessable()->assertJson(['status' => 'rejected'])->assertJsonPath('errors.email.0', 'The email has already been taken.');
        $this->sync($staff, $envelope)->assertUnprocessable()->assertJson(['status' => 'rejected', 'duplicate' => true]);
        $this->assertSame('mine@example.test', $staff->fresh()->email);
    }

    public function test_one_accounts_offline_record_can_never_change_another_account(): void
    {
        $owner = $this->user('staff', ['name' => 'Owner']);
        $intruder = $this->user('staff', ['name' => 'Intruder']);
        $ownerEnvelope = $this->envelope($owner, 'profile.update', ['fields' => ['name' => 'Changed'], 'original' => ['name' => 'Owner']]);

        // Shared computer: the owner's pending record while another account is signed in.
        $this->sync($intruder, $ownerEnvelope)->assertStatus(409)->assertJson(['status' => 'wrong_user']);
        // Envelope relabelled with the signed-in account: the payload is not decryptable with its key.
        $this->sync($intruder, ['user_id' => $intruder->id] + $ownerEnvelope)->assertStatus(409)->assertJson(['status' => 'wrong_user']);
        $this->assertSame('Owner', $owner->fresh()->name);
        $this->assertSame('Intruder', $intruder->fresh()->name);
        $this->assertDatabaseCount('offline_sync_transactions', 0);

        // A UUID already recorded for the owner cannot be replayed by another account.
        $this->sync($owner, $ownerEnvelope)->assertOk();
        $this->sync($intruder, $this->envelope($intruder, 'profile.update', ['fields' => ['name' => 'X']], $ownerEnvelope['uuid']))->assertStatus(409);
    }

    public function test_requests_without_the_sync_header_or_json_are_refused(): void
    {
        $staff = $this->user('staff');
        $envelope = $this->envelope($staff, 'profile.update', ['fields' => ['name' => 'Forged']]);
        $this->actingAs($staff)->postJson(route('offline-sync.transactions.store'), $envelope)->assertStatus(400);
        $this->actingAs($staff)->withHeaders(['X-IQAMS-Sync' => '1'])->post(route('offline-sync.transactions.store'), $envelope)->assertStatus(400);
        $this->assertNotSame('Forged', $staff->fresh()->name);
    }

    public function test_student_contact_changes_are_partial_and_role_scoped(): void
    {
        $student = $this->student(['email' => 'student@example.test'], ['contact_number' => '0917 000 0000']);
        $envelope = $this->envelope($student, 'student.contact', ['fields' => ['contact_number' => '0918 111 2222'], 'original' => ['contact_number' => '0917 000 0000']]);
        $this->sync($student, $envelope)->assertOk()->assertJson(['status' => 'applied', 'applied_fields' => ['contact_number']]);
        $this->assertSame('0918 111 2222', $student->student->fresh()->contact_number);
        $this->assertSame('student@example.test', $student->fresh()->email);

        $this->sync($student, $this->envelope($student, 'profile.update', ['fields' => ['name' => 'Renamed']]))->assertUnprocessable();
        $staff = $this->user('staff');
        $this->sync($staff, $this->envelope($staff, 'student.contact', ['fields' => ['contact_number' => '1']]))->assertUnprocessable();
    }

    public function test_photo_saved_offline_is_uploaded_and_a_conflicting_photo_is_kept_for_review(): void
    {
        $staff = $this->user('staff');
        $this->sync($staff, $this->envelope($staff, 'profile.avatar', ['file' => self::PNG, 'mime' => 'image/png', 'name' => 'me.png', 'original_avatar_path' => null]))
            ->assertOk()->assertJson(['status' => 'applied', 'applied_fields' => ['avatar']]);
        $path = $staff->fresh()->avatar_path;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        // Another device changed the photo since this one went offline.
        $stale = $this->envelope($staff, 'profile.avatar', ['file' => self::PNG, 'mime' => 'image/png', 'name' => 'old.png', 'original_avatar_path' => null]);
        $this->sync($staff, $stale)->assertOk()->assertJson(['status' => 'conflict']);
        $this->assertSame($path, $staff->fresh()->avatar_path);
        $held = OfflineSyncTransaction::where('uuid', $stale['uuid'])->first()->held_file;
        Storage::disk('local')->assertExists($held);

        $this->actingAs($staff)->postJson(route('offline-sync.transactions.resolve', $stale['uuid']), ['choice' => 'client'])->assertOk();
        $this->assertNotSame($path, $staff->fresh()->avatar_path);
        Storage::disk('public')->assertMissing($path);
        Storage::disk('local')->assertMissing($held);

        $this->sync($staff, $this->envelope($staff, 'profile.avatar', ['file' => base64_encode('not an image'), 'mime' => 'image/png', 'original_avatar_path' => $staff->fresh()->avatar_path]))
            ->assertUnprocessable()->assertJsonPath('errors.avatar.0', 'The photo must be a JPG, PNG or WebP image.');
    }

    public function test_profile_pages_opt_into_the_per_account_offline_cache_and_render_offline_forms(): void
    {
        $staff = $this->user('staff');
        $this->actingAs($staff)->get(route('staff.profile.edit'))->assertOk()
            ->assertHeader('X-IQAMS-Offline-Page', (string) $staff->id)
            ->assertSee('data-offline-sync="profile.avatar"', false)
            ->assertSee('data-offline-sync-ui', false);
        $this->actingAs($staff)->get(route('staff.dashboard'))->assertHeaderMissing('X-IQAMS-Offline-Page');

        $student = $this->student();
        $this->actingAs($student)->get(route('student.profile'))->assertOk()
            ->assertHeader('X-IQAMS-Offline-Page', (string) $student->id)
            ->assertSee('data-offline-sync="student.contact"', false);
    }

    public function test_online_student_contact_update_never_erases_omitted_fields(): void
    {
        $student = $this->student(['email' => 'keep@example.test'], ['contact_number' => '0917 123 4567']);
        $this->actingAs($student)->patch(route('student.profile.contact'), ['contact_number' => '0999 000 1111'])->assertSessionHasNoErrors();
        $this->assertSame('keep@example.test', $student->fresh()->email);
        $this->actingAs($student)->patch(route('student.profile.contact'), ['email' => 'new@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('0999 000 1111', $student->student->fresh()->contact_number);
        $this->assertSame('new@example.test', $student->fresh()->email);
    }

    public function test_admin_review_lists_conflicts_without_field_values(): void
    {
        $staff = $this->user('staff', ['name' => 'Server Name']);
        $this->sync($staff, $this->envelope($staff, 'profile.update', ['fields' => ['name' => 'Secret Device Value'], 'original' => ['name' => 'Older']]));
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('admin.offline-sync.index'))->assertOk()
            ->assertSee('Profile details')->assertSee('Conflicting: name')->assertDontSee('Secret Device Value');
        $this->actingAs($staff)->get(route('admin.offline-sync.index'))->assertForbidden();
    }

    private function sync(User $user, array $envelope): TestResponse
    {
        return $this->actingAs($user)->withHeaders(['X-IQAMS-Sync' => '1'])->postJson(route('offline-sync.transactions.store'), $envelope);
    }

    /** Encrypts exactly as the browser does (AES-256-GCM, tag appended). */
    private function envelope(User $user, string $type, array $payload, ?string $uuid = null): array
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt(json_encode($payload), 'aes-256-gcm', OfflineSyncKey::forUser($user), OPENSSL_RAW_DATA, $iv, $tag);

        return [
            'uuid' => $uuid ?? (string) Str::uuid(),
            'type' => $type,
            'user_id' => $user->id,
            'created_at' => now()->subMinutes(5)->toIso8601String(),
            'iv' => base64_encode($iv),
            'data' => base64_encode($cipher.$tag),
        ];
    }

    private function user(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['role_id' => Role::findByName($role, 'web')->id, 'status' => 'active']);
        $user->assignRole($role);

        if ($role === 'staff') {
            $office = \App\Models\OfficeUnit::firstOrCreate(['code' => 'SYNC'], ['name' => 'Sync Office', 'is_active' => true]);
            \App\Models\NonTeachingStaff::create(['user_id' => $user->id, 'office_unit_id' => $office->id, 'employee_no' => 'SYNC-'.$user->id, 'first_name' => 'Sync', 'last_name' => 'Staff']);
        }

        return $user;
    }

    private function student(array $attributes = [], array $studentAttributes = []): User
    {
        $user = $this->user('student', $attributes);
        $department = Department::firstOrCreate(['department_code' => 'SYNC'], ['department_name' => 'Sync Department']);
        $course = Course::firstOrCreate(['course_code' => 'SYNC'], ['department_id' => $department->id, 'course_name' => 'Sync Course']);
        $section = Section::firstOrCreate(['course_id' => $course->id, 'section_name' => 'S'], ['school_year' => '2026-2027', 'semester' => '1st']);
        Student::create($studentAttributes + [
            'user_id' => $user->id, 'student_no' => 'SYNC-'.$user->id, 'first_name' => 'Sync', 'last_name' => 'Student',
            'course_id' => $course->id, 'section_id' => $section->id, 'status' => 'active', 'enrollment_type' => 'regular',
        ]);

        return $user->fresh();
    }
}
