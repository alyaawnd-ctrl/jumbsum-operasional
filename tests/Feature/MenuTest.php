<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Event;
use App\Models\Menu;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_karyawan_cannot_access_menu_management(): void
    {
        $this->seed(DatabaseSeeder::class);
        $karyawan = User::where('role', 'karyawan')->firstOrFail();
        $menu = Menu::firstOrFail();

        $this->get(route('menus.index'))->assertRedirect(route('login'));

        $this->actingAs($karyawan)->get(route('menus.index'))->assertForbidden();
        $this->actingAs($karyawan)->get(route('menus.create'))->assertForbidden();
        $this->actingAs($karyawan)->post(route('menus.store'), [])->assertForbidden();
        $this->actingAs($karyawan)->get(route('menus.edit', $menu))->assertForbidden();
        $this->actingAs($karyawan)->put(route('menus.update', $menu), [])->assertForbidden();
        $this->actingAs($karyawan)->patch(route('menus.toggle-status', $menu))->assertForbidden();
    }

    public function test_owner_and_admin_can_crud_menus_and_toggle_active_status(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        // Owner views menu list without extra sidebar item
        $this->actingAs($owner)
            ->get(route('menus.index'))
            ->assertOk()
            ->assertSee('Kelola Menu Dimsum')
            ->assertSee('Dimsum Ori')
            ->assertSee('Dimsum Mentai');

        // Owner adds a new menu
        $this->actingAs($owner)
            ->post(route('menus.store'), [
                'menu_name' => 'Dimsum Keju',
                'selling_price' => 19000,
                'is_active' => '1',
            ])
            ->assertRedirect(route('menus.index'))
            ->assertSessionHas('success');

        $keju = Menu::where('menu_name', 'Dimsum Keju')->firstOrFail();
        $this->assertSame(19000.0, (float) $keju->selling_price);
        $this->assertTrue($keju->is_active);

        // Admin deactivates the menu
        $this->actingAs($admin)
            ->patch(route('menus.toggle-status', $keju))
            ->assertRedirect(route('menus.index'))
            ->assertSessionHas('success');

        $keju->refresh();
        $this->assertFalse($keju->is_active);

        $event = Event::create([
            'event_name' => 'Festival Dago',
            'event_date' => '2026-12-20',
            'location' => 'Dago',
            'status' => 'berlangsung',
        ]);
        $employee = Employee::firstOrFail();

        // Inactive menu does not appear in sales.create dropdown and is rejected on sales.store
        $this->actingAs($admin)
            ->get(route('sales.create'))
            ->assertOk()
            ->assertDontSee('Dimsum Keju (Rp')
            ->assertSee('Dimsum Ori (Rp');

        $this->actingAs($admin)
            ->from(route('sales.create'))
            ->post(route('sales.store'), [
                'event_id' => $event->id,
                'employee_id' => $employee->id,
                'sale_date' => '2026-12-20T12:00',
                'items' => [
                    ['menu_id' => $keju->id, 'quantity' => 2],
                ],
            ])
            ->assertRedirect(route('sales.create'))
            ->assertSessionHasErrors(['items.0.menu_id']);
    }

    public function test_updating_menu_price_does_not_change_existing_sale_detail_snapshots(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $employee = Employee::firstOrFail();

        $ori = Menu::where('menu_name', 'Dimsum Ori')->firstOrFail();
        $event = Event::create([
            'event_name' => 'Bazar Braga',
            'event_date' => '2026-12-10',
            'location' => 'Braga',
            'status' => 'selesai',
        ]);

        // Record historical sale at Rp 15.000 x 4 = Rp 60.000
        $this->actingAs($owner)
            ->post(route('sales.store'), [
                'event_id' => $event->id,
                'employee_id' => $employee->id,
                'sale_date' => '2026-12-10T10:00',
                'items' => [
                    ['menu_id' => $ori->id, 'quantity' => 4],
                ],
            ])
            ->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $detail = SaleDetail::firstOrFail();

        // Owner updates Dimsum Ori selling_price to Rp 18.000
        $this->actingAs($owner)
            ->put(route('menus.update', $ori), [
                'menu_name' => 'Dimsum Ori',
                'selling_price' => 18000,
                'is_active' => '1',
            ])
            ->assertRedirect(route('menus.index'))
            ->assertSessionHas('success');

        $ori->refresh();
        $sale->refresh();
        $detail->refresh();

        $this->assertSame(18000.0, (float) $ori->selling_price);
        $this->assertSame(15000.0, (float) $detail->price);
        $this->assertSame(60000.0, (float) $detail->subtotal);
        $this->assertSame(60000.0, (float) $sale->total_revenue);
    }

    public function test_menu_validation_and_seeder_cleanup_work_safely(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $employee = Employee::firstOrFail();

        $this->actingAs($owner)
            ->from(route('menus.create'))
            ->post(route('menus.store'), [
                'menu_name' => '',
                'selling_price' => 0,
                'is_active' => 'invalid',
            ])
            ->assertRedirect(route('menus.create'))
            ->assertSessionHasErrors(['menu_name', 'selling_price', 'is_active']);

        // Unused dummy menu gets deleted, referenced dummy menu gets deactivated
        $unusedDummy = Menu::create([
            'menu_name' => 'Menu Dummy Tidak Terpakai',
            'selling_price' => 10000,
            'is_active' => true,
        ]);

        $usedDummy = Menu::create([
            'menu_name' => 'Menu Dummy Ada Transaksi',
            'selling_price' => 12000,
            'is_active' => true,
        ]);

        $event = Event::create([
            'event_name' => 'Event Lama',
            'event_date' => '2026-12-01',
            'location' => 'Bandung',
            'status' => 'selesai',
        ]);

        $sale = Sale::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'sale_date' => '2026-12-01 12:00:00',
            'total_revenue' => 24000,
        ]);

        SaleDetail::create([
            'sale_id' => $sale->id,
            'menu_id' => $usedDummy->id,
            'quantity' => 2,
            'price' => 12000,
            'subtotal' => 24000,
        ]);

        $this->seed(MenuSeeder::class);

        $this->assertDatabaseMissing('menus', ['id' => $unusedDummy->id]);
        $usedDummy->refresh();
        $this->assertFalse($usedDummy->is_active);
    }
}
