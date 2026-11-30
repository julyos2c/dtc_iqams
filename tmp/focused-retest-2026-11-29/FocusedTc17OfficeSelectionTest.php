<?php

namespace Tests\Feature;

use App\Models\OfficeUnit;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FocusedTc17OfficeSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_inactive_office_is_excluded_from_active_staff_selection(): void
    {
        $admin = User::factory()->create(['role_id' => Role::findByName('admin', 'web')->id]);
        OfficeUnit::create(['code' => 'ACTIVE-QA', 'name' => 'Active QA Office', 'is_active' => true]);
        OfficeUnit::create(['code' => 'INACTIVE-QA', 'name' => 'Inactive QA Office', 'is_active' => false]);
        $response = $this->actingAs($admin)->get(route('non-teaching-staff.index'))->assertOk();
        $response->assertSee('ACTIVE-QA')->assertDontSee('INACTIVE-QA');
    }
}