<?php

namespace Tests\Feature;

use App\Models\DailyWage;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_wages(): void
    {
        $this->get(route('wages.index'))->assertRedirect(route('login'));
        $this->get(route('wages.create'))->assertRedirect(route('login'));
    }

    public function test_owner_and_admin_can_crud_manual_wages(): void
    {
        $this->seed(UserSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $budi = Employee::firstOrFail();

        $this->actingAs($owner)
            ->get(route('wages.create'))
            ->assertOk()
            ->assertSee('Tambah Catatan Upah');

        $this->actingAs($owner)
            ->post(route('wages.store'), [
                'employee_id' => $budi->id,
                'work_date' => '2026-12-10',
                'wage_amount' => 150000,
                'payment_status' => DailyWage::STATUS_UNPAID,
                'description' => 'Upah jaga stand Senayan hari 1',
            ])
            ->assertRedirect(route('wages.index'))
            ->assertSessionHas('success');

        $wage = DailyWage::firstOrFail();
        $this->assertSame($owner->id, $wage->recorded_by);
        $this->assertSame(150000.0, (float) $wage->wage_amount);

        // Owner dashboard reflects unpaid wage
        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Upah Belum Dibayar:')
            ->assertSee('Rp 150.000 (1 Karyawan)');

        // Admin edits wage to paid
        $this->actingAs($admin)
            ->put(route('wages.update', $wage), [
                'employee_id' => $budi->id,
                'work_date' => '2026-12-10',
                'wage_amount' => 175000,
                'payment_status' => DailyWage::STATUS_PAID,
                'description' => 'Sudah ditransfer',
            ])
            ->assertRedirect(route('wages.index'))
            ->assertSessionHas('success');

        $wage->refresh();
        $this->assertSame(175000.0, (float) $wage->wage_amount);
        $this->assertSame(DailyWage::STATUS_PAID, $wage->payment_status);

        // Filter by employee and payment status
        $this->actingAs($admin)
            ->get(route('wages.index', ['employee_id' => $budi->id, 'payment_status' => DailyWage::STATUS_PAID]))
            ->assertOk()
            ->assertSee('Rp 175.000')
            ->assertSee('Sudah Dibayar');

        // Delete wage
        $this->actingAs($owner)
            ->delete(route('wages.destroy', $wage))
            ->assertRedirect(route('wages.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('daily_wages', ['id' => $wage->id]);
    }

    public function test_karyawan_can_only_view_own_wages_read_only_and_cannot_mutate(): void
    {
        $this->seed(UserSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $karyawan = User::where('role', 'karyawan')->firstOrFail();
        $budi = $karyawan->employee;

        $otherEmployee = Employee::create([
            'name' => 'Siti Aminah',
            'phone' => '081234567899',
            'address' => 'Jl. Braga No. 5',
            'status' => 'aktif',
        ]);

        $ownWage = DailyWage::create([
            'employee_id' => $budi->id,
            'recorded_by' => $owner->id,
            'work_date' => '2026-12-10',
            'wage_amount' => 150000,
            'payment_status' => DailyWage::STATUS_PAID,
            'description' => 'Upah Budi Dago',
        ]);

        DailyWage::create([
            'employee_id' => $budi->id,
            'recorded_by' => $owner->id,
            'work_date' => '2026-12-11',
            'wage_amount' => 125000,
            'payment_status' => DailyWage::STATUS_UNPAID,
            'description' => 'Upah Budi Gasibu',
        ]);

        DailyWage::create([
            'employee_id' => $otherEmployee->id,
            'recorded_by' => $owner->id,
            'work_date' => '2026-12-11',
            'wage_amount' => 999000,
            'payment_status' => DailyWage::STATUS_UNPAID,
            'description' => 'Upah Rahasia Siti',
        ]);

        // Karyawan sees only own wages and SUM = 275.000
        $this->actingAs($karyawan)
            ->get(route('wages.index'))
            ->assertOk()
            ->assertSee('Informasi Upah Saya')
            ->assertSee('Rp 275.000')
            ->assertSee('Upah Budi Dago')
            ->assertDontSee('Upah Rahasia Siti')
            ->assertDontSee('Tambah Upah');

        // Karyawan blocked from CRUD routes
        $this->actingAs($karyawan)->get(route('wages.create'))->assertForbidden();
        $this->actingAs($karyawan)->post(route('wages.store'), [])->assertForbidden();
        $this->actingAs($karyawan)->get(route('wages.edit', $ownWage))->assertForbidden();
        $this->actingAs($karyawan)->put(route('wages.update', $ownWage), [])->assertForbidden();
        $this->actingAs($karyawan)->delete(route('wages.destroy', $ownWage))->assertForbidden();
    }

    public function test_wage_validation_rejects_zero_or_negative_amount(): void
    {
        $this->seed(UserSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $budi = Employee::firstOrFail();

        $this->actingAs($owner)
            ->from(route('wages.create'))
            ->post(route('wages.store'), [
                'employee_id' => $budi->id,
                'work_date' => '2026-12-10',
                'wage_amount' => 0,
                'payment_status' => 'tidak-valid',
            ])
            ->assertRedirect(route('wages.create'))
            ->assertSessionHasErrors(['wage_amount', 'payment_status']);

        $this->actingAs($owner)
            ->from(route('wages.create'))
            ->post(route('wages.store'), [
                'employee_id' => 99999,
                'work_date' => 'bukan-tanggal',
                'wage_amount' => -50000,
                'payment_status' => DailyWage::STATUS_UNPAID,
            ])
            ->assertRedirect(route('wages.create'))
            ->assertSessionHasErrors(['employee_id', 'work_date', 'wage_amount']);
    }
}
