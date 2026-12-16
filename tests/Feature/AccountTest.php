<?php

namespace Tests\Feature;

use App\Models\DailyWage;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_access_account_management(): void
    {
        $this->seed(UserSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $karyawan = User::where('role', 'karyawan')->firstOrFail();

        $this->get(route('accounts.index'))->assertRedirect(route('login'));

        $this->actingAs($owner)->get(route('accounts.index'))->assertForbidden();
        $this->actingAs($owner)->get(route('accounts.create'))->assertForbidden();
        $this->actingAs($owner)->post(route('accounts.store'), [])->assertForbidden();

        $this->actingAs($karyawan)->get(route('accounts.index'))->assertForbidden();
        $this->actingAs($karyawan)->post(route('accounts.store'), [])->assertForbidden();
    }

    public function test_admin_can_crud_accounts_link_employee_and_toggle_status(): void
    {
        $this->seed(UserSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();

        $unlinkedEmployee = Employee::create([
            'name' => 'Ahmad Fauzi',
            'phone' => '081234567891',
            'address' => 'Jl. Sudirman No. 1',
            'status' => 'aktif',
        ]);

        // Create account linked to Ahmad Fauzi
        $this->actingAs($admin)
            ->post(route('accounts.store'), [
                'name' => 'Ahmad Fauzi',
                'username' => 'ahmadfauzi',
                'email' => 'ahmad@jumbsum.com',
                'password' => 'Rahasia@2026',
                'role' => 'karyawan',
                'is_active' => '1',
                'employee_id' => $unlinkedEmployee->id,
            ])
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('success');

        $newUser = User::where('email', 'ahmad@jumbsum.com')->firstOrFail();
        $this->assertTrue(Hash::check('Rahasia@2026', $newUser->password));
        $unlinkedEmployee->refresh();
        $this->assertSame($newUser->id, $unlinkedEmployee->user_id);

        // Detail shows linked employee info
        $this->actingAs($admin)
            ->get(route('accounts.show', $newUser))
            ->assertOk()
            ->assertSee('Ahmad Fauzi')
            ->assertSee('081234567891');

        // Toggle status to inactive
        $this->actingAs($admin)
            ->patch(route('accounts.toggle-status', $newUser))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('success');

        $newUser->refresh();
        $this->assertFalse($newUser->is_active);

        // Update role to owner without changing password (unlinks employee)
        $this->actingAs($admin)
            ->put(route('accounts.update', $newUser), [
                'name' => 'Ahmad Owner',
                'username' => 'ahmadowner',
                'email' => 'ahmad@jumbsum.com',
                'password' => '',
                'role' => 'owner',
                'is_active' => '1',
                'employee_id' => '',
            ])
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('success');

        $newUser->refresh();
        $unlinkedEmployee->refresh();
        $this->assertSame('owner', $newUser->role);
        $this->assertTrue($newUser->is_active);
        $this->assertTrue(Hash::check('Rahasia@2026', $newUser->password));
        $this->assertNull($unlinkedEmployee->user_id);

        // Delete account
        $this->actingAs($admin)
            ->delete(route('accounts.destroy', $newUser))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $newUser->id]);
    }

    public function test_account_validation_enforces_srs_password_and_email_rules(): void
    {
        $this->seed(UserSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)
            ->from(route('accounts.create'))
            ->post(route('accounts.store'), [
                'name' => '',
                'username' => 'Invalid User!',
                'email' => 'owner@jumbsum.com',
                'password' => 'tanpasimbol123',
                'role' => 'superadmin',
                'is_active' => '1',
            ])
            ->assertRedirect(route('accounts.create'))
            ->assertSessionHasErrors(['name', 'username', 'email', 'password', 'role']);
    }

    public function test_admin_cannot_deactivate_or_delete_self_or_wage_recorder(): void
    {
        $this->seed(UserSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        $owner = User::where('role', 'owner')->firstOrFail();
        $employee = Employee::firstOrFail();

        // Cannot deactivate or delete own account
        $this->actingAs($admin)
            ->patch(route('accounts.toggle-status', $admin))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->delete(route('accounts.destroy', $admin))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('error');

        $admin->refresh();
        $this->assertTrue($admin->is_active);

        // Cannot delete user who recorded daily wages
        DailyWage::create([
            'employee_id' => $employee->id,
            'recorded_by' => $owner->id,
            'work_date' => '2026-12-10',
            'wage_amount' => 150000,
        ]);

        $this->actingAs($admin)
            ->delete(route('accounts.destroy', $owner))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $owner->id]);
    }
}
