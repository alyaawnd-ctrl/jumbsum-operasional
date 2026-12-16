<?php

namespace Tests\Feature;

use App\Models\Borrowing;
use App\Models\BorrowingDetail;
use App\Models\Employee;
use App\Models\Event;
use App\Models\InventoryItem;
use App\Models\ItemReturn;
use App\Models\Menu;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhiteBoxCoverageTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithEmployee(string $role = 'karyawan', string $name = 'Budi Santoso'): array
    {
        $user = User::factory()->create([
            'name' => $name,
            'role' => $role,
            'is_active' => true,
        ]);

        $employee = Employee::create([
            'user_id' => $user->id,
            'name' => $name,
            'phone' => '08123456789',
            'address' => 'Jakarta',
            'status' => 'aktif',
        ]);

        return [$user, $employee];
    }

    public function test_dashboard_handles_chart_periods_low_stock_and_unlinked_karyawan(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true]);
        $unlinkedKaryawan = User::factory()->create(['role' => 'karyawan', 'is_active' => true]);
        $employee = Employee::create(['name' => 'Staff Event', 'phone' => '08111', 'address' => 'Jakarta', 'status' => 'aktif']);

        $event = Event::create([
            'event_name' => 'Bazar Kemerdekaan',
            'event_date' => now()->toDateString(),
            'location' => 'Lapangan Merdeka',
            'status' => 'berlangsung',
        ]);

        InventoryItem::create(['item_name' => 'Gas Portable', 'stock' => 2, 'condition' => 'baik']);
        InventoryItem::create(['item_name' => 'Banner Rusak', 'stock' => 1, 'condition' => 'rusak']);

        $menu = Menu::create(['menu_name' => 'Dimsum Ori', 'selling_price' => 15000, 'is_active' => true]);

        $sale = Sale::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'sale_date' => now()->toDateString(),
            'total_revenue' => 45000,
        ]);
        SaleDetail::create([
            'sale_id' => $sale->id,
            'menu_id' => $menu->id,
            'quantity' => 3,
            'price' => 15000,
            'subtotal' => 45000,
        ]);

        foreach (['7', '30', 'month'] as $period) {
            $response = $this->actingAs($owner)->get(route('dashboard', ['period' => $period]));
            $response->assertOk();
            $response->assertSee('Rp 45.000');
            $response->assertSee('3 Porsi');
        }

        $unlinkedResponse = $this->actingAs($unlinkedKaryawan)->get(route('dashboard'));
        $unlinkedResponse->assertOk();
        $unlinkedResponse->assertSee('Rp 0');
    }

    public function test_employee_filters_and_borrowing_delete_guard_work(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$karyawanUser, $aktifEmployee] = $this->createUserWithEmployee('karyawan', 'Aktif Staff');
        $nonaktifEmployee = Employee::create([
            'name' => 'Nonaktif Staff',
            'phone' => '08199',
            'address' => 'Bogor',
            'status' => 'nonaktif',
        ]);

        $filterResponse = $this->actingAs($admin)->get(route('employees.index', ['status' => 'nonaktif']));
        $filterResponse->assertOk();
        $filterResponse->assertSee('Nonaktif Staff');
        $filterResponse->assertDontSee('Aktif Staff');

        $editResponse = $this->actingAs($admin)->get(route('employees.edit', $aktifEmployee));
        $editResponse->assertOk();
        $editResponse->assertSee($karyawanUser->username);

        $event = Event::create([
            'event_name' => 'Event Alat',
            'event_date' => '2026-08-20',
            'location' => 'BSD',
            'status' => 'terjadwal',
        ]);

        Borrowing::create([
            'event_id' => $event->id,
            'employee_id' => $aktifEmployee->id,
            'borrowing_date' => '2026-08-20',
            'status' => 'dipinjam',
        ]);

        $deleteBlocked = $this->actingAs($admin)->delete(route('employees.destroy', $aktifEmployee));
        $deleteBlocked->assertRedirect(route('employees.index'));
        $deleteBlocked->assertSessionHas('error');
        $this->assertDatabaseHas('employees', ['id' => $aktifEmployee->id]);
    }

    public function test_event_multiday_date_filter_borrowing_delete_guard_and_validation_rendering(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true]);
        $unlinkedKaryawan = User::factory()->create(['role' => 'karyawan', 'is_active' => true]);
        $employee = Employee::create(['name' => 'PIC Booth', 'phone' => '08123', 'address' => 'Senayan', 'status' => 'aktif']);

        $multiDayEvent = Event::create([
            'event_name' => 'Festival Kuliner Nusantara',
            'event_date' => '2026-09-01',
            'end_date' => '2026-09-03',
            'location' => 'Senayan',
            'status' => 'berlangsung',
        ]);
        $singleDayEvent = Event::create([
            'event_name' => 'Car Free Day',
            'event_date' => '2026-09-05',
            'end_date' => null,
            'location' => 'Sudirman',
            'status' => 'terjadwal',
        ]);

        $midDateResponse = $this->actingAs($owner)->get(route('events.index', ['date' => '2026-09-02']));
        $midDateResponse->assertOk();
        $midDateResponse->assertSee('Festival Kuliner Nusantara');
        $midDateResponse->assertDontSee('Car Free Day');

        $singleDateResponse = $this->actingAs($owner)->get(route('events.index', ['date' => '2026-09-05']));
        $singleDateResponse->assertOk();
        $singleDateResponse->assertSee('Car Free Day');
        $singleDateResponse->assertDontSee('Festival Kuliner Nusantara');

        Borrowing::create([
            'event_id' => $multiDayEvent->id,
            'employee_id' => $employee->id,
            'borrowing_date' => '2026-09-01',
            'status' => 'dipinjam',
        ]);

        $blockedDelete = $this->actingAs($owner)->delete(route('events.destroy', $multiDayEvent));
        $blockedDelete->assertRedirect(route('events.index'));
        $blockedDelete->assertSessionHas('error');
        $this->assertDatabaseHas('events', ['id' => $multiDayEvent->id]);

        $this->actingAs($unlinkedKaryawan)->get(route('events.index'))->assertOk();
        $this->actingAs($unlinkedKaryawan)->get(route('events.show', $multiDayEvent))->assertForbidden();

        $invalidSubmit = $this->actingAs($owner)
            ->from(route('events.create'))
            ->followingRedirects()
            ->post(route('events.store'), [
                'event_name' => '',
                'event_date' => '2026-09-10',
                'end_date' => '2026-09-08',
                'location' => '',
                'status' => 'terjadwal',
            ]);
        $invalidSubmit->assertOk();
        $invalidSubmit->assertSee('Nama event wajib diisi.');
        $invalidSubmit->assertSee('Tanggal selesai tidak boleh lebih awal dari tanggal mulai.');
        $invalidSubmit->assertSee('Lokasi event wajib diisi.');
    }

    public function test_sales_date_range_deactivated_menu_edit_and_unlinked_karyawan_branches(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $unlinkedKaryawan = User::factory()->create(['role' => 'karyawan', 'is_active' => true]);
        $employee = Employee::create(['name' => 'Kasir Booth', 'phone' => '08155', 'address' => 'Tangerang', 'status' => 'aktif']);

        $event = Event::create([
            'event_name' => 'Expo Kuliner',
            'event_date' => '2026-10-01',
            'end_date' => '2026-10-10',
            'location' => 'ICE BSD',
            'status' => 'berlangsung',
        ]);

        $activeMenu = Menu::create(['menu_name' => 'Dimsum Ori', 'selling_price' => 15000, 'is_active' => true]);
        $deactivatedMenu = Menu::create(['menu_name' => 'Menu Lama', 'selling_price' => 20000, 'is_active' => false]);

        $sale1 = Sale::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'sale_date' => '2026-10-02',
            'total_revenue' => 40000,
        ]);
        SaleDetail::create([
            'sale_id' => $sale1->id,
            'menu_id' => $deactivatedMenu->id,
            'quantity' => 2,
            'price' => 20000,
            'subtotal' => 40000,
        ]);

        $sale2 = Sale::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'sale_date' => '2026-10-08',
            'total_revenue' => 30000,
        ]);
        SaleDetail::create([
            'sale_id' => $sale2->id,
            'menu_id' => $activeMenu->id,
            'quantity' => 2,
            'price' => 15000,
            'subtotal' => 30000,
        ]);

        $filtered = $this->actingAs($admin)->get(route('sales.index', [
            'date_from' => '2026-10-05',
            'date_to' => '2026-10-09',
        ]));
        $filtered->assertOk();
        $filtered->assertSee('Rp 30.000');
        $filtered->assertSee('2 Porsi');

        $editExistingDeactivated = $this->actingAs($admin)->put(route('sales.update', $sale1), [
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'sale_date' => '2026-10-02',
            'items' => [
                ['menu_id' => $deactivatedMenu->id, 'quantity' => 3],
            ],
        ]);
        $editExistingDeactivated->assertRedirect(route('sales.index'));
        $this->assertDatabaseHas('sales', ['id' => $sale1->id, 'total_revenue' => 60000]);

        $this->actingAs($unlinkedKaryawan)
            ->get(route('sales.create'))
            ->assertRedirect(route('sales.index'))
            ->assertSessionHas('error');

        $emptyItemsValidation = $this->actingAs($admin)
            ->from(route('sales.create'))
            ->followingRedirects()
            ->post(route('sales.store'), [
                'event_id' => $event->id,
                'employee_id' => $employee->id,
                'sale_date' => '2026-10-05',
                'items' => [],
            ]);
        $emptyItemsValidation->assertOk();
        $emptyItemsValidation->assertSee('Minimal harus memilih 1 item menu penjualan.');
    }

    public function test_borrowing_confirm_borrow_stock_branches_partial_return_and_guards(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$karyawanUser, $employee] = $this->createUserWithEmployee('karyawan', 'Kurir Stan');

        $event = Event::create([
            'event_name' => 'Festival Jakartas',
            'event_date' => '2026-11-01',
            'location' => 'Monas',
            'status' => 'berlangsung',
        ]);
        $event->employees()->attach($employee->id);

        $item = InventoryItem::create([
            'item_name' => 'Klakat Bambu',
            'stock' => 6,
            'condition' => 'baik',
        ]);

        $this->actingAs($admin)->post(route('borrowings.store'), [
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'borrowing_date' => '2026-11-01',
            'items' => [
                ['inventory_item_id' => $item->id, 'quantity_borrowed' => 4],
            ],
        ])->assertRedirect(route('borrowings.index'));

        $borrowing = Borrowing::firstOrFail();
        $detail = BorrowingDetail::firstOrFail();
        $this->assertSame(2, $item->fresh()->stock);

        $overStockConfirm = $this->actingAs($karyawanUser)
            ->from(route('borrowings.confirm-borrow-form', $borrowing))
            ->post(route('borrowings.confirm-borrow', $borrowing), [
                'items' => [
                    ['borrowing_detail_id' => $detail->id, 'actual_quantity' => 7],
                ],
            ]);
        $overStockConfirm->assertRedirect(route('borrowings.confirm-borrow-form', $borrowing));
        $overStockConfirm->assertSessionHasErrors('items.0.actual_quantity');
        $this->assertSame(2, $item->fresh()->stock);

        $validIncreaseConfirm = $this->actingAs($karyawanUser)
            ->post(route('borrowings.confirm-borrow', $borrowing), [
                'items' => [
                    ['borrowing_detail_id' => $detail->id, 'actual_quantity' => 5],
                ],
            ]);
        $validIncreaseConfirm->assertRedirect(route('borrowings.show', $borrowing));
        $this->assertSame(5, $detail->fresh()->quantity_borrowed);
        $this->assertSame(1, $item->fresh()->stock);

        $verifyBeforeReturn = $this->actingAs($admin)->patch(route('borrowings.verify', $borrowing));
        $verifyBeforeReturn->assertRedirect(route('borrowings.index'));
        $verifyBeforeReturn->assertSessionHas('error');

        $invalidQtyReturn = $this->actingAs($karyawanUser)
            ->from(route('borrowings.return-form', $borrowing))
            ->post(route('borrowings.submit-return', $borrowing), [
                'return_date' => '2026-11-02',
                'items' => [
                    [
                        'borrowing_detail_id' => $detail->id,
                        'quantity_returned' => 6,
                        'return_condition' => 'baik',
                    ],
                ],
            ]);
        $invalidQtyReturn->assertRedirect(route('borrowings.return-form', $borrowing));
        $invalidQtyReturn->assertSessionHasErrors('items.0.quantity_returned');

        $partialGoodReturn = $this->actingAs($karyawanUser)
            ->post(route('borrowings.submit-return', $borrowing), [
                'return_date' => '2026-11-02',
                'items' => [
                    [
                        'borrowing_detail_id' => $detail->id,
                        'quantity_returned' => 4,
                        'return_condition' => 'baik',
                        'notes' => '1 unit masih tertinggal di booth',
                    ],
                ],
            ]);
        $partialGoodReturn->assertRedirect(route('borrowings.show', $borrowing));
        $this->assertSame('bermasalah', $borrowing->fresh()->status);
        $this->assertSame(5, $item->fresh()->stock);

        $this->actingAs($karyawanUser)
            ->get(route('borrowings.return-form', $borrowing))
            ->assertRedirect(route('borrowings.show', $borrowing))
            ->assertSessionHas('error');

        $deleteReturned = $this->actingAs($admin)->delete(route('borrowings.destroy', $borrowing));
        $deleteReturned->assertRedirect(route('borrowings.index'));
        $deleteReturned->assertSessionHas('error');
        $this->assertSame(1, ItemReturn::where('borrowing_id', $borrowing->id)->count());
    }
}
