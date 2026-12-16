<?php

namespace App\Http\Controllers;

use App\Models\Borrowing;
use App\Models\BorrowingDetail;
use App\Models\Employee;
use App\Models\Event;
use App\Models\InventoryItem;
use App\Models\ItemReturn;
use App\Models\ReturnDetail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BorrowingController extends Controller
{
    /**
     * Display borrowings and returns overview scoped by the authenticated user's role.
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();
        $eventId = $request->query('event_id');
        $statusFilter = (string) $request->query('status', '');
        $employee = $user->employee;

        if ($user->isKaryawan()) {
            $events = $employee
                ? $employee->events()->orderByDesc('event_date')->get()
                : collect();

            $assignedEventIds = $events->pluck('id')->all();

            $borrowingsQuery = Borrowing::with(['event', 'employee', 'borrowingDetails.inventoryItem', 'itemReturns.returnDetails.inventoryItem'])
                ->when(
                    $employee && $assignedEventIds !== [],
                    fn ($query) => $query->whereIn('event_id', $assignedEventIds),
                    fn ($query) => $query->whereRaw('1 = 0')
                );
        } else {
            $events = Event::orderByDesc('event_date')->get();
            $borrowingsQuery = Borrowing::with(['event', 'employee', 'borrowingDetails.inventoryItem', 'itemReturns.returnDetails.inventoryItem']);
        }

        $filteredQuery = (clone $borrowingsQuery)
            ->when($eventId !== null && $eventId !== '', fn ($query) => $query->where('event_id', (int) $eventId))
            ->when(in_array($statusFilter, ['dipinjam', 'dikembalikan', 'bermasalah'], true), fn ($query) => $query->where('status', $statusFilter));

        $filteredBorrowingIds = (clone $filteredQuery)->pluck('id');

        $totalBorrowedUnits = $filteredBorrowingIds->isNotEmpty()
            ? (int) BorrowingDetail::whereIn('borrowing_id', $filteredBorrowingIds)->sum('quantity_borrowed')
            : 0;

        $totalReturnedUnits = $filteredBorrowingIds->isNotEmpty()
            ? (int) ReturnDetail::whereHas('itemReturn', fn ($q) => $q->whereIn('borrowing_id', $filteredBorrowingIds))->sum('quantity_returned')
            : 0;

        $problemCount = (clone $filteredQuery)->where('status', 'bermasalah')->count();

        $incidentReports = $filteredBorrowingIds->isNotEmpty()
            ? ReturnDetail::with(['inventoryItem', 'itemReturn.borrowing.event', 'itemReturn.borrowing.employee'])
                ->whereHas('itemReturn', fn ($q) => $q->whereIn('borrowing_id', $filteredBorrowingIds))
                ->whereIn('return_condition', ['rusak', 'hilang'])
                ->orderByDesc('id')
                ->get()
            : collect();

        $borrowings = $filteredQuery
            ->orderByDesc('borrowing_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('borrowings.index', compact(
            'user',
            'employee',
            'borrowings',
            'events',
            'eventId',
            'statusFilter',
            'totalBorrowedUnits',
            'totalReturnedUnits',
            'problemCount',
            'incidentReports',
        ));
    }

    /**
     * Show the form for Admin to create a borrowing list for an event.
     */
    public function create(): View
    {
        $events = Event::orderByDesc('event_date')->get();
        $employees = Employee::where('status', 'aktif')->orderBy('name')->get();
        $inventoryItems = InventoryItem::where('stock', '>', 0)->orderBy('item_name')->get();

        return view('borrowings.create', compact('events', 'employees', 'inventoryItems'));
    }

    /**
     * Store a newly created borrowing and deduct borrowed quantities from inventory stock.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            [
                'event_id' => ['required', 'integer', 'exists:events,id'],
                'employee_id' => ['required', 'integer', 'exists:employees,id'],
                'borrowing_date' => ['required', 'date'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id', 'distinct'],
                'items.*.quantity_borrowed' => ['required', 'integer', 'min:1'],
            ],
            [
                'event_id.required' => 'Event wajib dipilih.',
                'event_id.exists' => 'Event yang dipilih tidak ditemukan.',
                'employee_id.required' => 'Karyawan penanggung jawab wajib dipilih.',
                'employee_id.exists' => 'Karyawan yang dipilih tidak ditemukan.',
                'borrowing_date.required' => 'Tanggal peminjaman wajib diisi.',
                'borrowing_date.date' => 'Format tanggal peminjaman tidak valid.',
                'items.required' => 'Minimal pilih 1 barang untuk dipinjam.',
                'items.min' => 'Minimal harus ada 1 barang yang dipinjam.',
                'items.*.inventory_item_id.required' => 'Barang inventory wajib dipilih pada setiap baris.',
                'items.*.inventory_item_id.exists' => 'Barang inventory tidak ditemukan.',
                'items.*.inventory_item_id.distinct' => 'Barang yang sama tidak boleh dipilih lebih dari satu baris.',
                'items.*.quantity_borrowed.required' => 'Jumlah pinjam wajib diisi.',
                'items.*.quantity_borrowed.integer' => 'Jumlah pinjam harus berupa bilangan bulat.',
                'items.*.quantity_borrowed.min' => 'Jumlah pinjam minimal 1 unit.',
            ]
        );

        DB::transaction(function () use ($validated): void {
            $borrowing = Borrowing::create([
                'event_id' => (int) $validated['event_id'],
                'employee_id' => (int) $validated['employee_id'],
                'borrowing_date' => $validated['borrowing_date'],
                'status' => 'dipinjam',
            ]);

            foreach ($validated['items'] as $index => $itemRow) {
                $itemId = (int) $itemRow['inventory_item_id'];
                $qtyBorrowed = (int) $itemRow['quantity_borrowed'];

                /** @var InventoryItem $inventoryItem */
                $inventoryItem = InventoryItem::whereKey($itemId)->lockForUpdate()->firstOrFail();

                if ($qtyBorrowed > $inventoryItem->stock) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity_borrowed" => "Stok {$inventoryItem->item_name} tidak mencukupi (tersedia {$inventoryItem->stock} unit).",
                    ]);
                }

                $inventoryItem->decrement('stock', $qtyBorrowed);

                $borrowing->borrowingDetails()->create([
                    'inventory_item_id' => $itemId,
                    'quantity_borrowed' => $qtyBorrowed,
                ]);
            }
        });

        return redirect()
            ->route('borrowings.index')
            ->with('success', 'Daftar peminjaman barang berhasil dibuat dan stok inventory telah disesuaikan.');
    }

    /**
     * Display borrowing and return details scoped by role.
     */
    public function show(Borrowing $borrowing): View
    {
        /** @var User $user */
        $user = Auth::user();
        $this->authorizeKaryawanBorrowing($user, $borrowing);

        $borrowing->load([
            'event',
            'employee',
            'borrowingDetails.inventoryItem',
            'itemReturns.returnDetails.inventoryItem',
        ]);

        return view('borrowings.show', compact('borrowing', 'user'));
    }

    /**
     * Show physical borrowing confirmation form for Karyawan.
     */
    public function confirmBorrowForm(Borrowing $borrowing): View|RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $this->authorizeKaryawanBorrowing($user, $borrowing);

        if ($borrowing->status !== 'dipinjam') {
            return redirect()
                ->route('borrowings.show', $borrowing)
                ->with('error', 'Peminjaman ini sudah selesai atau tidak dalam status dipinjam.');
        }

        $borrowing->load(['event', 'employee', 'borrowingDetails.inventoryItem']);

        return view('borrowings.borrow', compact('borrowing'));
    }

    /**
     * Confirm actual physical quantities taken to the event by Karyawan.
     */
    public function confirmBorrow(Request $request, Borrowing $borrowing): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $this->authorizeKaryawanBorrowing($user, $borrowing);

        if ($borrowing->status !== 'dipinjam') {
            return redirect()
                ->route('borrowings.show', $borrowing)
                ->with('error', 'Peminjaman ini tidak dapat dikonfirmasi lagi.');
        }

        $validated = $request->validate(
            [
                'items' => ['required', 'array', 'min:1'],
                'items.*.borrowing_detail_id' => ['required', 'integer'],
                'items.*.actual_quantity' => ['required', 'integer', 'min:1'],
            ],
            [
                'items.*.actual_quantity.required' => 'Jumlah aktual wajib diisi.',
                'items.*.actual_quantity.integer' => 'Jumlah aktual harus berupa bilangan bulat.',
                'items.*.actual_quantity.min' => 'Jumlah aktual minimal 1 unit.',
            ]
        );

        DB::transaction(function () use ($borrowing, $validated): void {
            $details = $borrowing->borrowingDetails()->get()->keyBy('id');

            foreach ($validated['items'] as $index => $row) {
                $detailId = (int) $row['borrowing_detail_id'];
                $actualQty = (int) $row['actual_quantity'];
                /** @var BorrowingDetail|null $detail */
                $detail = $details->get($detailId);

                if (! $detail) {
                    continue;
                }

                $diff = $actualQty - $detail->quantity_borrowed;
                if ($diff === 0) {
                    continue;
                }

                /** @var InventoryItem $inventoryItem */
                $inventoryItem = InventoryItem::whereKey($detail->inventory_item_id)->lockForUpdate()->firstOrFail();

                if ($diff > 0) {
                    if ($diff > $inventoryItem->stock) {
                        throw ValidationException::withMessages([
                            "items.{$index}.actual_quantity" => "Stok {$inventoryItem->item_name} di gudang tidak cukup untuk tambahan {$diff} unit (tersedia {$inventoryItem->stock} unit).",
                        ]);
                    }
                    $inventoryItem->decrement('stock', $diff);
                } else {
                    $inventoryItem->increment('stock', abs($diff));
                }

                $detail->update(['quantity_borrowed' => $actualQty]);
            }
        });

        return redirect()
            ->route('borrowings.show', $borrowing)
            ->with('success', 'Konfirmasi fisik peminjaman barang berhasil disimpan.');
    }

    /**
     * Show item return & damage/loss report form for Karyawan.
     */
    public function returnForm(Borrowing $borrowing): View|RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $this->authorizeKaryawanBorrowing($user, $borrowing);

        if ($borrowing->status !== 'dipinjam') {
            return redirect()
                ->route('borrowings.show', $borrowing)
                ->with('error', 'Pengembalian untuk peminjaman ini sudah pernah dicatat.');
        }

        $borrowing->load(['event', 'employee', 'borrowingDetails.inventoryItem']);

        return view('borrowings.return', compact('borrowing'));
    }

    /**
     * Record item returns and any damage/loss reports, updating inventory stock and borrowing status.
     */
    public function submitReturn(Request $request, Borrowing $borrowing): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $this->authorizeKaryawanBorrowing($user, $borrowing);

        if ($borrowing->status !== 'dipinjam') {
            return redirect()
                ->route('borrowings.show', $borrowing)
                ->with('error', 'Pengembalian untuk peminjaman ini sudah pernah dicatat.');
        }

        $borrowing->load('borrowingDetails.inventoryItem');
        $details = $borrowing->borrowingDetails->keyBy('id');

        $validated = $request->validate(
            [
                'return_date' => ['required', 'date'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.borrowing_detail_id' => ['required', 'integer'],
                'items.*.quantity_returned' => [
                    'required',
                    'integer',
                    'min:0',
                    function (string $attribute, mixed $value, \Closure $fail) use ($request, $details): void {
                        $segments = explode('.', $attribute);
                        $index = $segments[1] ?? null;
                        $detailId = $index !== null ? (int) $request->input("items.{$index}.borrowing_detail_id") : 0;
                        $detail = $details->get($detailId);

                        if ($detail && (int) $value > $detail->quantity_borrowed) {
                            $fail("Jumlah dikembalikan tidak boleh melebihi jumlah dipinjam ({$detail->quantity_borrowed} unit).");
                        }
                    },
                ],
                'items.*.return_condition' => ['required', 'in:baik,rusak,hilang'],
                'items.*.notes' => ['nullable', 'string', 'max:255'],
            ],
            [
                'return_date.required' => 'Tanggal pengembalian wajib diisi.',
                'return_date.date' => 'Format tanggal pengembalian tidak valid.',
                'items.*.quantity_returned.required' => 'Jumlah dikembalikan wajib diisi.',
                'items.*.quantity_returned.integer' => 'Jumlah dikembalikan harus berupa bilangan bulat.',
                'items.*.quantity_returned.min' => 'Jumlah dikembalikan minimal 0 unit.',
                'items.*.return_condition.required' => 'Kondisi pengembalian wajib dipilih.',
                'items.*.return_condition.in' => 'Kondisi pengembalian tidak valid.',
                'items.*.notes.max' => 'Keterangan kerusakan/kehilangan maksimal 255 karakter.',
            ]
        );

        DB::transaction(function () use ($borrowing, $details, $validated): void {
            $itemReturn = ItemReturn::create([
                'borrowing_id' => $borrowing->id,
                'return_date' => $validated['return_date'],
            ]);

            $hasProblem = false;

            foreach ($validated['items'] as $row) {
                $detailId = (int) $row['borrowing_detail_id'];
                /** @var BorrowingDetail|null $detail */
                $detail = $details->get($detailId);

                if (! $detail) {
                    continue;
                }

                $qtyReturned = (int) $row['quantity_returned'];
                $condition = $row['return_condition'];
                $notes = isset($row['notes']) && trim($row['notes']) !== '' ? trim($row['notes']) : null;

                if ($qtyReturned < $detail->quantity_borrowed || in_array($condition, ['rusak', 'hilang'], true)) {
                    $hasProblem = true;
                }

                ReturnDetail::create([
                    'item_return_id' => $itemReturn->id,
                    'inventory_item_id' => $detail->inventory_item_id,
                    'quantity_returned' => $qtyReturned,
                    'return_condition' => $condition,
                    'notes' => $notes,
                ]);

                /** @var InventoryItem $inventoryItem */
                $inventoryItem = InventoryItem::whereKey($detail->inventory_item_id)->lockForUpdate()->firstOrFail();

                if ($condition === 'baik' && $qtyReturned > 0) {
                    $inventoryItem->increment('stock', $qtyReturned);
                } elseif ($condition === 'rusak' && $qtyReturned > 0) {
                    $inventoryItem->increment('stock', $qtyReturned);
                    if ($inventoryItem->condition === 'baik') {
                        $inventoryItem->update(['condition' => 'perlu_perbaikan']);
                    }
                }
            }

            $borrowing->update([
                'status' => $hasProblem ? 'bermasalah' : 'dikembalikan',
            ]);
        });

        return redirect()
            ->route('borrowings.show', $borrowing)
            ->with('success', 'Pengembalian barang dan laporan kondisi berhasil disimpan.');
    }

    /**
     * Mark a problematic borrowing as verified/resolved by Admin.
     */
    public function verify(Borrowing $borrowing): RedirectResponse
    {
        if ($borrowing->status !== 'bermasalah') {
            return redirect()
                ->route('borrowings.index')
                ->with('error', 'Hanya peminjaman berstatus bermasalah yang perlu diverifikasi.');
        }

        $borrowing->update([
            'status' => 'dikembalikan',
        ]);

        return redirect()
            ->route('borrowings.index')
            ->with('success', 'Laporan selisih / kerusakan telah diverifikasi dan diselesaikan.');
    }

    /**
     * Delete a borrowing that has not yet been returned and restore borrowed stock.
     */
    public function destroy(Borrowing $borrowing): RedirectResponse
    {
        if ($borrowing->itemReturns()->exists()) {
            return redirect()
                ->route('borrowings.index')
                ->with('error', 'Peminjaman tidak dapat dihapus karena sudah memiliki catatan pengembalian.');
        }

        DB::transaction(function () use ($borrowing): void {
            foreach ($borrowing->borrowingDetails as $detail) {
                $inventoryItem = InventoryItem::whereKey($detail->inventory_item_id)->lockForUpdate()->first();
                if ($inventoryItem) {
                    $inventoryItem->increment('stock', $detail->quantity_borrowed);
                }
            }

            $borrowing->delete();
        });

        return redirect()
            ->route('borrowings.index')
            ->with('success', 'Data peminjaman berhasil dihapus dan stok barang dikembalikan.');
    }

    /**
     * Ensure Karyawan users only access borrowings tied to their assigned events.
     */
    protected function authorizeKaryawanBorrowing(User $user, Borrowing $borrowing): void
    {
        if (! $user->isKaryawan()) {
            return;
        }

        $employee = $user->employee;

        if (! $employee || ! $employee->events()->where('events.id', $borrowing->event_id)->exists()) {
            abort(403, 'Anda hanya dapat mengakses peminjaman pada event yang ditugaskan kepada Anda.');
        }
    }
}
