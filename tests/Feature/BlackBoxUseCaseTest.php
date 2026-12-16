<?php

namespace Tests\Feature;

use App\Models\Borrowing;
use App\Models\BorrowingDetail;
use App\Models\DailyWage;
use App\Models\Employee;
use App\Models\Event;
use App\Models\InventoryItem;
use App\Models\Menu;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlackBoxUseCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_end_to_end_operational_lifecycle_across_admin_karyawan_and_owner(): void
    {
        $owner = User::factory()->create([
            'name' => 'Owner JumbSum',
            'username' => 'ownere2e',
            'email' => 'owner.e2e@jumbsum.com',
            'password' => 'Jumbsum@2026',
            'role' => 'owner',
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'name' => 'Admin Operasional',
            'username' => 'admine2e',
            'email' => 'admin.e2e@jumbsum.com',
            'password' => 'Jumbsum@2026',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $menuOri = Menu::create([
            'menu_name' => 'Dimsum Ori',
            'selling_price' => 15000,
            'is_active' => true,
        ]);
        $menuMentai = Menu::create([
            'menu_name' => 'Dimsum Mentai',
            'selling_price' => 17000,
            'is_active' => true,
        ]);

        // 1. Admin login & creates Karyawan account via AccountController
        $this->post(route('login.submit'), [
            'login' => 'admine2e',
            'password' => 'Jumbsum@2026',
        ])->assertRedirect(route('dashboard'));

        $this->post(route('accounts.store'), [
            'name' => 'Rina Booth',
            'username' => 'rinabooth',
            'email' => 'rina@jumbsum.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'role' => 'karyawan',
            'is_active' => '1',
        ])->assertRedirect(route('accounts.index'));

        $karyawanUser = User::where('username', 'rinabooth')->firstOrFail();

        // 2. Admin creates Employee linked to Karyawan user
        $this->post(route('employees.store'), [
            'user_id' => $karyawanUser->id,
            'name' => 'Rina Booth',
            'phone' => '081299988877',
            'address' => 'Jakarta Selatan',
            'status' => 'aktif',
        ])->assertRedirect(route('employees.index'));

        $employee = Employee::where('user_id', $karyawanUser->id)->firstOrFail();

        // 3. Admin creates Event & assigns Rina Booth
        $this->post(route('events.store'), [
            'event_name' => 'Bazaar Kemayoran E2E',
            'event_date' => now()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'location' => 'JIExpo Kemayoran',
            'description' => 'Booth Utama JumbSum',
            'status' => 'berlangsung',
            'employee_ids' => [$employee->id],
        ])->assertRedirect(route('events.index'));

        $event = Event::where('event_name', 'Bazaar Kemayoran E2E')->firstOrFail();

        // 4. Admin creates Inventory Item & adds stock
        $this->post(route('inventory.store'), [
            'item_name' => 'Kompor Portable',
            'description' => 'Kompor stan event',
            'stock' => 4,
            'condition' => 'baik',
        ])->assertRedirect(route('inventory.index'));

        $item = InventoryItem::where('item_name', 'Kompor Portable')->firstOrFail();

        $this->post(route('inventory.add-stock', $item), [
            'amount' => 2,
        ])->assertRedirect(route('inventory.index'));
        $this->assertSame(6, $item->fresh()->stock);

        // 5. Admin creates Borrowing -> warehouse stock automatically reduced (6 -> 3)
        $this->post(route('borrowings.store'), [
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'borrowing_date' => now()->toDateString(),
            'items' => [
                ['inventory_item_id' => $item->id, 'quantity_borrowed' => 3],
            ],
        ])->assertRedirect(route('borrowings.index'));

        $borrowing = Borrowing::where('event_id', $event->id)->firstOrFail();
        $detail = BorrowingDetail::where('borrowing_id', $borrowing->id)->firstOrFail();
        $this->assertSame(3, $item->fresh()->stock);

        // Logout Admin
        $this->post(route('logout'))->assertRedirect(route('login'));

        // 6. Karyawan logs in, confirms borrow (2 units -> 1 unit returned to warehouse => stock 4), records sales, returns damaged unit
        $this->post(route('login.submit'), [
            'login' => 'rinabooth',
            'password' => 'Password@123',
        ])->assertRedirect(route('dashboard'));

        $this->post(route('borrowings.confirm-borrow', $borrowing), [
            'items' => [
                ['borrowing_detail_id' => $detail->id, 'actual_quantity' => 2],
            ],
        ])->assertRedirect(route('borrowings.show', $borrowing));
        $this->assertSame(4, $item->fresh()->stock);

        // Karyawan records sale: 4x Dimsum Ori (60.000) + 2x Dimsum Mentai (34.000) = 94.000
        $this->post(route('sales.store'), [
            'event_id' => $event->id,
            'sale_date' => now()->toDateString(),
            'items' => [
                ['menu_id' => $menuOri->id, 'quantity' => 4],
                ['menu_id' => $menuMentai->id, 'quantity' => 2],
            ],
        ])->assertRedirect(route('sales.index'));

        $sale = Sale::where('event_id', $event->id)->firstOrFail();
        $this->assertSame(94000.0, (float) $sale->total_revenue);

        // Karyawan submits return with 2 units returned in 'rusak' condition -> borrowing becomes 'bermasalah', item condition 'perlu_perbaikan'
        $this->post(route('borrowings.submit-return', $borrowing), [
            'return_date' => now()->toDateString(),
            'items' => [
                [
                    'borrowing_detail_id' => $detail->id,
                    'quantity_returned' => 2,
                    'return_condition' => 'rusak',
                    'notes' => 'Pemantik api macet',
                ],
            ],
        ])->assertRedirect(route('borrowings.show', $borrowing));

        $this->assertSame('bermasalah', $borrowing->fresh()->status);
        $this->assertSame('perlu_perbaikan', $item->fresh()->condition);
        $this->assertSame(6, $item->fresh()->stock);

        $this->post(route('logout'))->assertRedirect(route('login'));

        // 7. Admin verifies borrowing & records daily wage (then updates payment status to paid)
        $this->actingAs($admin)
            ->patch(route('borrowings.verify', $borrowing))
            ->assertRedirect(route('borrowings.index'));
        $this->assertSame('dikembalikan', $borrowing->fresh()->status);

        $this->actingAs($admin)->post(route('wages.store'), [
            'employee_id' => $employee->id,
            'work_date' => now()->toDateString(),
            'wage_amount' => 125000,
            'payment_status' => DailyWage::STATUS_UNPAID,
            'description' => 'Upah menjaga stan Bazaar Kemayoran',
        ])->assertRedirect(route('wages.index'));

        $wage = DailyWage::where('employee_id', $employee->id)->firstOrFail();

        $this->actingAs($admin)->put(route('wages.update', $wage), [
            'employee_id' => $employee->id,
            'work_date' => now()->toDateString(),
            'wage_amount' => 125000,
            'payment_status' => DailyWage::STATUS_PAID,
            'description' => 'Sudah ditransfer',
        ])->assertRedirect(route('wages.index'));

        // 8. Owner views dashboards & reports without mutating restricted admin-only modules
        $ownerDashboard = $this->actingAs($owner)->get(route('dashboard'));
        $ownerDashboard->assertOk();
        $ownerDashboard->assertSee('Rp 94.000');
        $ownerDashboard->assertSee('6 Porsi');

        $this->actingAs($owner)->get(route('accounts.index'))->assertForbidden();
        $this->actingAs($owner)->get(route('borrowings.create'))->assertForbidden();
        $this->actingAs($owner)->get(route('borrowings.show', $borrowing))->assertOk();
        $this->actingAs($owner)->get(route('wages.index'))->assertOk()->assertSee('Rp 125.000');
    }

    public function test_all_role_pages_render_stitch_ui_assets_without_placeholder_badges(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $karyawan = User::factory()->create(['role' => 'karyawan', 'is_active' => true]);
        $employee = Employee::create([
            'user_id' => $karyawan->id,
            'name' => 'Staff UI',
            'phone' => '08123456',
            'address' => 'Bandung',
            'status' => 'aktif',
        ]);
        $event = Event::create([
            'event_name' => 'Event UI Check',
            'event_date' => now()->toDateString(),
            'location' => 'Braga',
            'status' => 'berlangsung',
        ]);
        $event->employees()->attach($employee->id);
        $menu = Menu::create(['menu_name' => 'Dimsum Ori', 'selling_price' => 15000, 'is_active' => true]);
        $item = InventoryItem::create(['item_name' => 'Steamer', 'stock' => 5, 'condition' => 'baik']);
        $sale = Sale::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'sale_date' => now()->toDateString(),
            'total_revenue' => 15000,
        ]);
        $borrowing = Borrowing::create([
            'event_id' => $event->id,
            'employee_id' => $employee->id,
            'borrowing_date' => now()->toDateString(),
            'status' => 'dipinjam',
        ]);
        BorrowingDetail::create([
            'borrowing_id' => $borrowing->id,
            'inventory_item_id' => $item->id,
            'quantity_borrowed' => 1,
        ]);
        $wage = DailyWage::create([
            'employee_id' => $employee->id,
            'recorded_by' => $admin->id,
            'work_date' => now()->toDateString(),
            'wage_amount' => 100000,
            'payment_status' => DailyWage::STATUS_UNPAID,
        ]);

        // Unauthenticated pages
        $loginResponse = $this->get(route('login'));
        $loginResponse->assertOk();
        $loginResponse->assertSee('css/jumbsum.css', false);
        $loginResponse->assertSee('Plus+Jakarta+Sans', false);

        // Owner & Admin shared pages
        $ownerRoutes = [
            route('dashboard'),
            route('employees.index'),
            route('employees.create'),
            route('employees.show', $employee),
            route('employees.edit', $employee),
            route('events.index'),
            route('events.create'),
            route('events.show', $event),
            route('events.edit', $event),
            route('inventory.index'),
            route('inventory.create'),
            route('inventory.edit', $item),
            route('inventory.stock', $item),
            route('sales.index'),
            route('sales.create'),
            route('sales.show', $sale),
            route('sales.edit', $sale),
            route('menus.index'),
            route('menus.create'),
            route('menus.edit', $menu),
            route('wages.index'),
            route('wages.create'),
            route('wages.edit', $wage),
            route('borrowings.index'),
            route('borrowings.show', $borrowing),
            route('profile.edit'),
        ];

        foreach ($ownerRoutes as $url) {
            $res = $this->actingAs($owner)->get($url);
            $res->assertOk();
            $res->assertSee('css/jumbsum.css', false);
            $res->assertSee('Material+Symbols+Outlined', false);
            $res->assertDontSee('js-nav-soon');
        }

        // Admin-exclusive routes
        $adminRoutes = [
            route('dashboard'),
            route('accounts.index'),
            route('accounts.create'),
            route('accounts.show', $karyawan),
            route('accounts.edit', $karyawan),
            route('borrowings.create'),
        ];

        foreach ($adminRoutes as $url) {
            $res = $this->actingAs($admin)->get($url);
            $res->assertOk();
            $res->assertSee('css/jumbsum.css', false);
            $res->assertDontSee('js-nav-soon');
        }

        // Karyawan routes
        $karyawanRoutes = [
            route('dashboard'),
            route('events.index'),
            route('events.show', $event),
            route('sales.index'),
            route('sales.create'),
            route('sales.show', $sale),
            route('wages.index'),
            route('borrowings.index'),
            route('borrowings.show', $borrowing),
            route('borrowings.confirm-borrow-form', $borrowing),
            route('borrowings.return-form', $borrowing),
            route('profile.edit'),
        ];

        foreach ($karyawanRoutes as $url) {
            $res = $this->actingAs($karyawan)->get($url);
            $res->assertOk();
            $res->assertSee('css/jumbsum.css', false);
            $res->assertSee('Material+Symbols+Outlined', false);
            $res->assertDontSee('js-nav-soon');
        }
    }
}
