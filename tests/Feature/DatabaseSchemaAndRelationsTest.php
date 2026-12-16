<?php

namespace Tests\Feature;

use App\Models\Borrowing;
use App\Models\BorrowingDetail;
use App\Models\DailyWage;
use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\InventoryItem;
use App\Models\ItemReturn;
use App\Models\Menu;
use App\Models\ReturnDetail;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaAndRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_thirteen_erd_tables_exist(): void
    {
        $tables = [
            'users',
            'employees',
            'events',
            'event_assignments',
            'menus',
            'sales',
            'sale_details',
            'inventory_items',
            'borrowings',
            'borrowing_details',
            'item_returns',
            'return_details',
            'daily_wages',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} tidak ditemukan.");
        }

        $this->assertTrue(Schema::hasColumns('events', ['event_date', 'end_date']));
        $this->assertTrue(Schema::hasColumns('daily_wages', ['wage_amount', 'payment_status']));
    }

    public function test_database_seeder_creates_initial_accounts_and_menus_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseHas('users', ['email' => 'owner@jumbsum.com', 'role' => 'owner', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['email' => 'admin@jumbsum.com', 'role' => 'admin', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['email' => 'karyawan@jumbsum.com', 'role' => 'karyawan', 'is_active' => true]);

        $karyawan = User::where('role', 'karyawan')->firstOrFail();
        $this->assertNotNull($karyawan->employee);
        $this->assertSame('Budi Santoso', $karyawan->employee->name);

        $this->assertDatabaseCount('menus', 2);
        $this->assertDatabaseHas('menus', ['menu_name' => 'Dimsum Ori', 'selling_price' => 15000.00, 'is_active' => true]);
        $this->assertDatabaseHas('menus', ['menu_name' => 'Dimsum Mentai', 'selling_price' => 17000.00, 'is_active' => true]);
    }

    public function test_all_eloquent_relationships_work_correctly(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('role', 'owner')->firstOrFail();
        $karyawan = User::where('role', 'karyawan')->firstOrFail();
        $employee = $karyawan->employee;
        $menu = Menu::firstOrFail();

        $event = Event::create([
            'event_name' => 'Festival Kuliner Bandung',
            'event_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'location' => 'Lapangan Gasibu',
            'description' => 'Booth dimsum harian',
            'status' => 'terjadwal',
        ]);

        $this->assertSame('10 Dec 2026 s/d 12 Dec 2026', $event->formattedDateRange());

        $assignment = EventAssignment::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
        ]);

        $sale = Sale::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'sale_date' => '2026-12-10 14:30:00',
            'total_revenue' => 30000.00,
        ]);

        $saleDetail = SaleDetail::create([
            'sale_id' => $sale->id,
            'menu_id' => $menu->id,
            'quantity' => 2,
            'price' => $menu->selling_price,
            'subtotal' => 2 * (float) $menu->selling_price,
        ]);

        $inventory = InventoryItem::create([
            'item_name' => 'Kompor Portable',
            'description' => 'Kompor gas booth',
            'stock' => 5,
            'condition' => 'baik',
        ]);

        $borrowing = Borrowing::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'borrowing_date' => '2026-12-10',
            'status' => 'dipinjam',
        ]);

        $borrowingDetail = BorrowingDetail::create([
            'borrowing_id' => $borrowing->id,
            'inventory_item_id' => $inventory->id,
            'quantity_borrowed' => 2,
        ]);

        $itemReturn = ItemReturn::create([
            'borrowing_id' => $borrowing->id,
            'return_date' => '2026-12-10',
        ]);

        $returnDetail = ReturnDetail::create([
            'item_return_id' => $itemReturn->id,
            'inventory_item_id' => $inventory->id,
            'quantity_returned' => 2,
            'return_condition' => 'baik',
            'notes' => null,
        ]);

        $wage = DailyWage::create([
            'employee_id' => $employee->id,
            'recorded_by' => $owner->id,
            'work_date' => '2026-12-10',
            'wage_amount' => 120000.00,
            'description' => 'Upah harian event Gasibu',
            'payment_status' => DailyWage::STATUS_UNPAID,
        ]);

        $this->assertSame('Belum Dibayar', $wage->paymentStatusLabel());

        $this->assertTrue($owner->isOwner());
        $this->assertCount(1, $owner->recordedWages);
        $this->assertSame($karyawan->id, $employee->user->id);
        $this->assertCount(1, $employee->events);
        $this->assertCount(1, $employee->eventAssignments);
        $this->assertCount(1, $employee->sales);
        $this->assertCount(1, $employee->borrowings);
        $this->assertCount(1, $employee->dailyWages);
        $this->assertSame(120000.0, $employee->getTotalWage());

        $this->assertCount(1, $event->employees);
        $this->assertCount(1, $event->eventAssignments);
        $this->assertCount(1, $event->sales);
        $this->assertCount(1, $event->borrowings);

        $this->assertSame($event->id, $assignment->event->id);
        $this->assertSame($employee->id, $assignment->employee->id);

        $this->assertSame($event->id, $sale->event->id);
        $this->assertSame($employee->id, $sale->employee->id);
        $this->assertCount(1, $sale->saleDetails);
        $this->assertSame($sale->id, $saleDetail->sale->id);
        $this->assertSame($menu->id, $saleDetail->menu->id);
        $this->assertCount(1, $menu->saleDetails);

        $this->assertCount(1, $inventory->borrowingDetails);
        $this->assertCount(1, $inventory->returnDetails);
        $this->assertSame($event->id, $borrowing->event->id);
        $this->assertSame($employee->id, $borrowing->employee->id);
        $this->assertCount(1, $borrowing->borrowingDetails);
        $this->assertCount(1, $borrowing->itemReturns);
        $this->assertSame($borrowing->id, $borrowingDetail->borrowing->id);
        $this->assertSame($inventory->id, $borrowingDetail->inventoryItem->id);
        $this->assertSame($borrowing->id, $itemReturn->borrowing->id);
        $this->assertCount(1, $itemReturn->returnDetails);
        $this->assertSame($itemReturn->id, $returnDetail->itemReturn->id);
        $this->assertSame($inventory->id, $returnDetail->inventoryItem->id);

        $this->assertSame($employee->id, $wage->employee->id);
        $this->assertSame($owner->id, $wage->recorder->id);
    }
}
