<?php

namespace Tests\Feature;

use App\Models\Borrowing;
use App\Models\Employee;
use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\InventoryItem;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_role_permissions_are_enforced_for_borrowings(): void
    {
        $this->seed(UserSeeder::class);
        $owner = User::where('role', 'owner')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $karyawan = User::where('role', 'karyawan')->firstOrFail();
        $budi = $karyawan->employee;

        $assignedEvent = Event::create([
            'event_name' => 'Festival Senayan',
            'event_date' => '2026-12-10',
            'location' => 'Senayan',
            'status' => 'berlangsung',
        ]);

        $unassignedEvent = Event::create([
            'event_name' => 'Bazar Lain',
            'event_date' => '2026-12-11',
            'location' => 'Braga',
            'status' => 'terjadwal',
        ]);

        EventAssignment::create([
            'event_id' => $assignedEvent->id,
            'employee_id' => $budi->id,
        ]);

        $borrowingOther = Borrowing::create([
            'event_id' => $unassignedEvent->id,
            'employee_id' => $budi->id,
            'borrowing_date' => '2026-12-11',
            'status' => 'dipinjam',
        ]);

        // Guest redirected
        $this->get(route('borrowings.index'))->assertRedirect(route('login'));

        // Owner can monitor (index/show) but cannot create/verify/delete
        $this->actingAs($owner)->get(route('borrowings.index'))->assertOk();
        $this->actingAs($owner)->get(route('borrowings.show', $borrowingOther))->assertOk();
        $this->actingAs($owner)->get(route('borrowings.create'))->assertForbidden();
        $this->actingAs($owner)->post(route('borrowings.store'), [])->assertForbidden();
        $this->actingAs($owner)->patch(route('borrowings.verify', $borrowingOther))->assertForbidden();

        // Admin cannot access Karyawan-only confirm-borrow or return forms
        $this->actingAs($admin)->get(route('borrowings.confirm-borrow-form', $borrowingOther))->assertForbidden();
        $this->actingAs($admin)->get(route('borrowings.return-form', $borrowingOther))->assertForbidden();

        // Karyawan cannot create/verify/delete and cannot view/confirm unassigned event borrowing
        $this->actingAs($karyawan)->get(route('borrowings.create'))->assertForbidden();
        $this->actingAs($karyawan)->get(route('borrowings.show', $borrowingOther))->assertForbidden();
        $this->actingAs($karyawan)->get(route('borrowings.confirm-borrow-form', $borrowingOther))->assertForbidden();
        $this->actingAs($karyawan)->get(route('borrowings.return-form', $borrowingOther))->assertForbidden();
    }

    public function test_admin_creates_borrowing_karyawan_confirms_and_returns_good_items(): void
    {
        $this->seed(UserSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        $karyawan = User::where('role', 'karyawan')->firstOrFail();
        $budi = $karyawan->employee;

        $event = Event::create([
            'event_name' => 'Festival Kuliner Senayan',
            'event_date' => '2026-12-12',
            'location' => 'Parkir Timur Senayan',
            'status' => 'berlangsung',
        ]);

        EventAssignment::create([
            'event_id' => $event->id,
            'employee_id' => $budi->id,
        ]);

        $kukusan = InventoryItem::create([
            'item_name' => 'Kukusan Bambu',
            'stock' => 20,
            'condition' => 'baik',
        ]);

        // Admin creates borrowing for 10 units -> stock drops to 10
        $this->actingAs($admin)
            ->post(route('borrowings.store'), [
                'event_id' => $event->id,
                'employee_id' => $budi->id,
                'borrowing_date' => '2026-12-12',
                'items' => [
                    ['inventory_item_id' => $kukusan->id, 'quantity_borrowed' => 10],
                ],
            ])
            ->assertRedirect(route('borrowings.index'))
            ->assertSessionHas('success');

        $kukusan->refresh();
        $this->assertSame(10, $kukusan->stock);

        $borrowing = Borrowing::firstOrFail();
        $detail = $borrowing->borrowingDetails->firstOrFail();

        // Karyawan confirms actual borrowed quantity is 8 -> 2 units returned to stock (stock = 12)
        $this->actingAs($karyawan)
            ->post(route('borrowings.confirm-borrow', $borrowing), [
                'items' => [
                    ['borrowing_detail_id' => $detail->id, 'actual_quantity' => 8],
                ],
            ])
            ->assertRedirect(route('borrowings.show', $borrowing))
            ->assertSessionHas('success');

        $kukusan->refresh();
        $detail->refresh();
        $this->assertSame(8, $detail->quantity_borrowed);
        $this->assertSame(12, $kukusan->stock);

        // Validation blocks returning more than borrowed (9 > 8)
        $this->actingAs($karyawan)
            ->from(route('borrowings.return-form', $borrowing))
            ->post(route('borrowings.submit-return', $borrowing), [
                'return_date' => '2026-12-12',
                'items' => [
                    [
                        'borrowing_detail_id' => $detail->id,
                        'quantity_returned' => 9,
                        'return_condition' => 'baik',
                        'notes' => '',
                    ],
                ],
            ])
            ->assertRedirect(route('borrowings.return-form', $borrowing))
            ->assertSessionHasErrors(['items.0.quantity_returned']);

        // Karyawan returns all 8 in baik condition -> stock restored to 20, status dikembalikan
        $this->actingAs($karyawan)
            ->post(route('borrowings.submit-return', $borrowing), [
                'return_date' => '2026-12-12',
                'items' => [
                    [
                        'borrowing_detail_id' => $detail->id,
                        'quantity_returned' => 8,
                        'return_condition' => 'baik',
                        'notes' => 'Lengkap dan bersih',
                    ],
                ],
            ])
            ->assertRedirect(route('borrowings.show', $borrowing))
            ->assertSessionHas('success');

        $kukusan->refresh();
        $borrowing->refresh();
        $this->assertSame(20, $kukusan->stock);
        $this->assertSame('dikembalikan', $borrowing->status);
    }

    public function test_lost_or_damaged_return_marks_borrowing_bermasalah_until_admin_verifies(): void
    {
        $this->seed(UserSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        $owner = User::where('role', 'owner')->firstOrFail();
        $karyawan = User::where('role', 'karyawan')->firstOrFail();
        $budi = $karyawan->employee;

        $event = Event::create([
            'event_name' => 'Bazar Dago',
            'event_date' => '2026-12-14',
            'location' => 'Dago',
            'status' => 'berlangsung',
        ]);

        EventAssignment::create([
            'event_id' => $event->id,
            'employee_id' => $budi->id,
        ]);

        $capitan = InventoryItem::create([
            'item_name' => 'Capitan Stainless',
            'stock' => 10,
            'condition' => 'baik',
        ]);

        $kompor = InventoryItem::create([
            'item_name' => 'Kompor Portable',
            'stock' => 5,
            'condition' => 'baik',
        ]);

        // Admin borrows 6 capitan & 2 kompor
        $this->actingAs($admin)
            ->post(route('borrowings.store'), [
                'event_id' => $event->id,
                'employee_id' => $budi->id,
                'borrowing_date' => '2026-12-14',
                'items' => [
                    ['inventory_item_id' => $capitan->id, 'quantity_borrowed' => 6],
                    ['inventory_item_id' => $kompor->id, 'quantity_borrowed' => 2],
                ],
            ])
            ->assertRedirect(route('borrowings.index'));

        $borrowing = Borrowing::firstOrFail();
        $capitanDetail = $borrowing->borrowingDetails()->where('inventory_item_id', $capitan->id)->firstOrFail();
        $komporDetail = $borrowing->borrowingDetails()->where('inventory_item_id', $kompor->id)->firstOrFail();

        // Karyawan reports 0 returned for lost item or 5 returned (hilang 1) + kompor rusak
        $this->actingAs($karyawan)
            ->post(route('borrowings.submit-return', $borrowing), [
                'return_date' => '2026-12-14',
                'items' => [
                    [
                        'borrowing_detail_id' => $capitanDetail->id,
                        'quantity_returned' => 5,
                        'return_condition' => 'hilang',
                        'notes' => '1 unit terjatuh ke selokan',
                    ],
                    [
                        'borrowing_detail_id' => $komporDetail->id,
                        'quantity_returned' => 2,
                        'return_condition' => 'rusak',
                        'notes' => 'Pemantik api macet',
                    ],
                ],
            ])
            ->assertRedirect(route('borrowings.show', $borrowing));

        $borrowing->refresh();
        $capitan->refresh();
        $kompor->refresh();

        $this->assertSame('bermasalah', $borrowing->status);
        // Lost item does NOT restore stock (remains 4), damaged item restores physical stock (5) and updates condition
        $this->assertSame(4, $capitan->stock);
        $this->assertSame(5, $kompor->stock);
        $this->assertSame('perlu_perbaikan', $kompor->condition);

        // Owner sees report in monitoring index
        $this->actingAs($owner)
            ->get(route('borrowings.index'))
            ->assertOk()
            ->assertSee('1 unit terjatuh ke selokan')
            ->assertSee('Pemantik api macet');

        // Admin verifies & resolves the problematic borrowing
        $this->actingAs($admin)
            ->patch(route('borrowings.verify', $borrowing))
            ->assertRedirect(route('borrowings.index'))
            ->assertSessionHas('success');

        $borrowing->refresh();
        $this->assertSame('dikembalikan', $borrowing->status);
    }

    public function test_admin_cannot_borrow_more_than_stock_and_deleting_unreturned_restores_stock(): void
    {
        $this->seed(UserSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        $budi = Employee::firstOrFail();

        $event = Event::create([
            'event_name' => 'Festival Braga',
            'event_date' => '2026-12-15',
            'location' => 'Braga',
            'status' => 'terjadwal',
        ]);

        $tenda = InventoryItem::create([
            'item_name' => 'Tenda Lipat',
            'stock' => 2,
            'condition' => 'baik',
        ]);

        // Borrowing 3 units fails when stock is 2
        $this->actingAs($admin)
            ->from(route('borrowings.create'))
            ->post(route('borrowings.store'), [
                'event_id' => $event->id,
                'employee_id' => $budi->id,
                'borrowing_date' => '2026-12-15',
                'items' => [
                    ['inventory_item_id' => $tenda->id, 'quantity_borrowed' => 3],
                ],
            ])
            ->assertRedirect(route('borrowings.create'))
            ->assertSessionHasErrors(['items.0.quantity_borrowed']);

        // Borrow 2 units, then delete unreturned borrowing -> stock restored to 2
        $this->actingAs($admin)
            ->post(route('borrowings.store'), [
                'event_id' => $event->id,
                'employee_id' => $budi->id,
                'borrowing_date' => '2026-12-15',
                'items' => [
                    ['inventory_item_id' => $tenda->id, 'quantity_borrowed' => 2],
                ],
            ])
            ->assertRedirect(route('borrowings.index'));

        $tenda->refresh();
        $this->assertSame(0, $tenda->stock);

        $borrowing = Borrowing::firstOrFail();
        $this->actingAs($admin)
            ->delete(route('borrowings.destroy', $borrowing))
            ->assertRedirect(route('borrowings.index'))
            ->assertSessionHas('success');

        $tenda->refresh();
        $this->assertSame(2, $tenda->stock);
        $this->assertDatabaseMissing('borrowings', ['id' => $borrowing->id]);
    }
}
