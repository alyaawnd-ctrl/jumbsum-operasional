<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\Menu;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_sales(): void
    {
        $this->get(route('sales.index'))->assertRedirect(route('login'));
        $this->get(route('sales.create'))->assertRedirect(route('login'));
    }

    public function test_owner_and_admin_can_crud_sales_with_auto_calculated_totals(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $employee = Employee::firstOrFail();

        $event = Event::create([
            'event_name' => 'Festival Kuliner Senayan',
            'event_date' => now()->toDateString(),
            'location' => 'Parkir Timur Senayan',
            'status' => 'berlangsung',
        ]);

        $ori = Menu::where('menu_name', 'Dimsum Ori')->firstOrFail(); // 15000
        $mentai = Menu::where('menu_name', 'Dimsum Mentai')->firstOrFail(); // 17000

        $this->actingAs($owner)
            ->get(route('sales.index'))
            ->assertOk()
            ->assertSee('Kelola Menu');

        $this->actingAs($owner)
            ->get(route('sales.create'))
            ->assertOk()
            ->assertSee('Tambah Data Penjualan')
            ->assertSee('Dimsum Ori')
            ->assertSee('Dimsum Mentai');

        $this->actingAs($owner)
            ->post(route('sales.store'), [
                'event_id' => $event->id,
                'employee_id' => $employee->id,
                'sale_date' => now()->format('Y-m-d\TH:i'),
                'items' => [
                    ['menu_id' => $ori->id, 'quantity' => 3],    // 45.000
                    ['menu_id' => $mentai->id, 'quantity' => 2], // 34.000
                ],
            ])
            ->assertRedirect(route('sales.index'))
            ->assertSessionHas('success');

        $sale = Sale::firstOrFail();
        $this->assertSame(79000.0, (float) $sale->total_revenue);
        $this->assertCount(2, $sale->saleDetails);

        // Index & Detail & Dashboard show live calculated numbers
        $this->actingAs($admin)
            ->get(route('sales.index', ['event_id' => $event->id]))
            ->assertOk()
            ->assertSee('Festival Kuliner Senayan')
            ->assertSee('Rp 79.000')
            ->assertSee('5 Porsi');

        $this->actingAs($admin)
            ->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('Dimsum Ori')
            ->assertSee('Rp 45.000')
            ->assertSee('Rp 79.000');

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Rp 79.000')
            ->assertSee('5 Porsi');

        // Admin edits sale items and total recalculates
        $this->actingAs($admin)
            ->put(route('sales.update', $sale), [
                'event_id' => $event->id,
                'employee_id' => $employee->id,
                'sale_date' => now()->format('Y-m-d\TH:i'),
                'items' => [
                    ['menu_id' => $ori->id, 'quantity' => 10], // 150.000
                ],
            ])
            ->assertRedirect(route('sales.index'))
            ->assertSessionHas('success');

        $sale->refresh();
        $this->assertSame(150000.0, (float) $sale->total_revenue);
        $this->assertCount(1, $sale->saleDetails);

        // Owner deletes sale (cascades sale_details)
        $this->actingAs($owner)
            ->delete(route('sales.destroy', $sale))
            ->assertRedirect(route('sales.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sales', ['id' => $sale->id]);
        $this->assertDatabaseCount('sale_details', 0);
    }

    public function test_karyawan_is_restricted_to_assigned_events_and_cannot_edit_or_delete(): void
    {
        $this->seed(DatabaseSeeder::class);
        $karyawan = User::where('role', 'karyawan')->firstOrFail();
        $budi = $karyawan->employee;

        $otherEmployee = Employee::create([
            'name' => 'Siti Aminah',
            'phone' => '081298765432',
            'address' => 'Jl. Braga No. 10',
            'status' => 'aktif',
        ]);

        $assignedEvent = Event::create([
            'event_name' => 'Bazar Dago CFD',
            'event_date' => now()->toDateString(),
            'location' => 'Dago',
            'status' => 'berlangsung',
        ]);

        $unassignedEvent = Event::create([
            'event_name' => 'Event Rahasia Braga',
            'event_date' => now()->toDateString(),
            'location' => 'Braga',
            'status' => 'berlangsung',
        ]);

        EventAssignment::create([
            'event_id' => $assignedEvent->id,
            'employee_id' => $budi->id,
        ]);

        $menu = Menu::firstOrFail();

        $otherSale = Sale::create([
            'event_id' => $unassignedEvent->id,
            'employee_id' => $otherEmployee->id,
            'sale_date' => now(),
            'total_revenue' => 15000,
        ]);

        // Karyawan create form shows only assigned event
        $this->actingAs($karyawan)
            ->get(route('sales.create'))
            ->assertOk()
            ->assertSee('Bazar Dago CFD')
            ->assertDontSee('Event Rahasia Braga');

        // Karyawan cannot submit sale for unassigned event
        $this->actingAs($karyawan)
            ->from(route('sales.create'))
            ->post(route('sales.store'), [
                'event_id' => $unassignedEvent->id,
                'sale_date' => now()->format('Y-m-d\TH:i'),
                'items' => [
                    ['menu_id' => $menu->id, 'quantity' => 2],
                ],
            ])
            ->assertRedirect(route('sales.create'))
            ->assertSessionHasErrors(['event_id']);

        // Karyawan can submit sale for assigned event (employee_id forced to own employee)
        $this->actingAs($karyawan)
            ->post(route('sales.store'), [
                'event_id' => $assignedEvent->id,
                'employee_id' => $otherEmployee->id,
                'sale_date' => now()->format('Y-m-d\TH:i'),
                'items' => [
                    ['menu_id' => $menu->id, 'quantity' => 2],
                ],
            ])
            ->assertRedirect(route('sales.index'))
            ->assertSessionHas('success');

        $ownSale = Sale::where('event_id', $assignedEvent->id)->firstOrFail();
        $this->assertSame($budi->id, $ownSale->employee_id);

        // Karyawan sees own sale in index, does not see Kelola Menu button or unassigned sale
        $this->actingAs($karyawan)
            ->get(route('sales.index'))
            ->assertOk()
            ->assertSee('Bazar Dago CFD')
            ->assertDontSee('Kelola Menu')
            ->assertDontSee('Event Rahasia Braga');

        // Karyawan can view own sale detail, forbidden on unassigned sale detail and edit/delete
        $this->actingAs($karyawan)->get(route('sales.show', $ownSale))->assertOk();
        $this->actingAs($karyawan)->get(route('sales.show', $otherSale))->assertForbidden();
        $this->actingAs($karyawan)->get(route('sales.edit', $ownSale))->assertForbidden();
        $this->actingAs($karyawan)->put(route('sales.update', $ownSale), [])->assertForbidden();
        $this->actingAs($karyawan)->delete(route('sales.destroy', $ownSale))->assertForbidden();
    }

    public function test_sales_validation_rejects_zero_negative_and_duplicate_menu_items(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $employee = Employee::firstOrFail();
        $menu = Menu::firstOrFail();

        $event = Event::create([
            'event_name' => 'Festival Gasibu',
            'event_date' => '2026-12-10',
            'location' => 'Gasibu',
            'status' => 'berlangsung',
        ]);

        $this->actingAs($owner)
            ->from(route('sales.create'))
            ->post(route('sales.store'), [
                'event_id' => $event->id,
                'employee_id' => $employee->id,
                'sale_date' => '2026-12-10T14:00',
                'items' => [
                    ['menu_id' => $menu->id, 'quantity' => 0],
                    ['menu_id' => $menu->id, 'quantity' => -2],
                ],
            ])
            ->assertRedirect(route('sales.create'))
            ->assertSessionHasErrors([
                'items.0.quantity',
                'items.1.menu_id',
                'items.1.quantity',
            ]);
    }
}
