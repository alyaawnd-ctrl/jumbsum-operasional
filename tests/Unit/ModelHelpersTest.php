<?php

namespace Tests\Unit;

use App\Models\DailyWage;
use App\Models\Employee;
use App\Models\Event;
use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelHelpersTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_role_predicates_return_expected_booleans(): void
    {
        $owner = new User(['role' => 'owner']);
        $admin = new User(['role' => 'admin']);
        $karyawan = new User(['role' => 'karyawan']);

        $this->assertTrue($owner->isOwner());
        $this->assertFalse($owner->isAdmin());
        $this->assertFalse($owner->isKaryawan());
        $this->assertTrue($owner->hasRole('owner', 'admin'));
        $this->assertFalse($owner->hasRole('karyawan'));

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->hasRole('owner', 'admin'));
        $this->assertFalse($admin->hasRole('owner'));

        $this->assertTrue($karyawan->isKaryawan());
        $this->assertTrue($karyawan->hasRole('karyawan'));
        $this->assertFalse($karyawan->hasRole('owner', 'admin'));
    }

    public function test_event_formatted_date_range_handles_null_same_day_and_multiday(): void
    {
        $singleDayNullEnd = new Event([
            'event_date' => '2026-08-10',
            'end_date' => null,
        ]);
        $this->assertSame('10 Aug 2026', $singleDayNullEnd->formattedDateRange());

        $sameDayEnd = new Event([
            'event_date' => '2026-08-10',
            'end_date' => '2026-08-10',
        ]);
        $this->assertSame('10 Aug 2026', $sameDayEnd->formattedDateRange());

        $multiDay = new Event([
            'event_date' => '2026-08-10',
            'end_date' => '2026-08-12',
        ]);
        $this->assertSame('10 Aug 2026 s/d 12 Aug 2026', $multiDay->formattedDateRange());
    }

    public function test_daily_wage_payment_status_label_formats_indonesian_labels(): void
    {
        $paid = new DailyWage(['payment_status' => DailyWage::STATUS_PAID]);
        $unpaid = new DailyWage(['payment_status' => DailyWage::STATUS_UNPAID]);

        $this->assertSame('Sudah Dibayar', $paid->paymentStatusLabel());
        $this->assertSame('Belum Dibayar', $unpaid->paymentStatusLabel());
    }

    public function test_inventory_item_condition_label_and_badge_variant(): void
    {
        $good = new InventoryItem(['condition' => 'baik']);
        $repair = new InventoryItem(['condition' => 'perlu_perbaikan']);
        $broken = new InventoryItem(['condition' => 'rusak']);
        $lost = new InventoryItem(['condition' => 'hilang']);
        $unknown = new InventoryItem(['condition' => 'custom_state']);

        $this->assertSame('Baik / Layak Pakai', $good->conditionLabel());
        $this->assertSame('success', $good->conditionBadgeVariant());

        $this->assertSame('Perlu Perbaikan', $repair->conditionLabel());
        $this->assertSame('warning', $repair->conditionBadgeVariant());

        $this->assertSame('Rusak', $broken->conditionLabel());
        $this->assertSame('danger', $broken->conditionBadgeVariant());

        $this->assertSame('Hilang', $lost->conditionLabel());
        $this->assertSame('danger', $lost->conditionBadgeVariant());

        $this->assertSame('Custom state', $unknown->conditionLabel());
        $this->assertSame('neutral', $unknown->conditionBadgeVariant());
    }

    public function test_employee_get_total_wage_sums_only_their_daily_wages(): void
    {
        $recorder = User::factory()->create(['role' => 'admin']);
        $employeeA = Employee::create([
            'name' => 'Karyawan Satu',
            'phone' => '08111111111',
            'address' => 'Jakarta Selatan',
            'status' => 'aktif',
        ]);
        $employeeB = Employee::create([
            'name' => 'Karyawan Dua',
            'phone' => '08222222222',
            'address' => 'Depok',
            'status' => 'aktif',
        ]);

        DailyWage::create([
            'employee_id' => $employeeA->id,
            'recorded_by' => $recorder->id,
            'work_date' => '2026-08-01',
            'wage_amount' => 120000,
            'payment_status' => DailyWage::STATUS_PAID,
        ]);
        DailyWage::create([
            'employee_id' => $employeeA->id,
            'recorded_by' => $recorder->id,
            'work_date' => '2026-08-02',
            'wage_amount' => 150000,
            'payment_status' => DailyWage::STATUS_UNPAID,
        ]);
        DailyWage::create([
            'employee_id' => $employeeB->id,
            'recorded_by' => $recorder->id,
            'work_date' => '2026-08-02',
            'wage_amount' => 999999,
            'payment_status' => DailyWage::STATUS_UNPAID,
        ]);

        $this->assertSame(270000.0, $employeeA->getTotalWage());
        $this->assertSame(999999.0, $employeeB->getTotalWage());
    }
}
