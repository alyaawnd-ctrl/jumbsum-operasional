<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Event;
use App\Models\Menu;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SalesController extends Controller
{
    /**
     * Display sales history filtered by role, event, and date range.
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();
        $eventId = $request->query('event_id');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $employee = $user->employee;

        if ($user->isKaryawan()) {
            $events = $employee
                ? $employee->events()->orderByDesc('event_date')->get()
                : collect();

            $assignedEventIds = $events->pluck('id')->all();

            $baseQuery = Sale::with(['event', 'employee', 'saleDetails'])
                ->when(
                    $employee && $assignedEventIds !== [],
                    fn ($query) => $query->where('employee_id', $employee->id)->whereIn('event_id', $assignedEventIds),
                    fn ($query) => $query->whereRaw('1 = 0')
                );
        } else {
            $events = Event::orderByDesc('event_date')->get();
            $baseQuery = Sale::with(['event', 'employee', 'saleDetails']);
        }

        $filteredQuery = (clone $baseQuery)
            ->when($eventId !== null && $eventId !== '', fn ($query) => $query->where('event_id', (int) $eventId))
            ->when($dateFrom !== '', fn ($query) => $query->whereDate('sale_date', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($query) => $query->whereDate('sale_date', '<=', $dateTo));

        $totalRevenue = (float) (clone $filteredQuery)->sum('total_revenue');
        $filteredSaleIds = (clone $filteredQuery)->pluck('id');
        $totalPortions = $filteredSaleIds->isNotEmpty()
            ? (int) SaleDetail::whereIn('sale_id', $filteredSaleIds)->sum('quantity')
            : 0;

        $sales = $filteredQuery
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('sales.index', compact(
            'sales',
            'events',
            'eventId',
            'dateFrom',
            'dateTo',
            'totalRevenue',
            'totalPortions',
            'user',
            'employee',
        ));
    }

    /**
     * Show the form for recording a new sale.
     */
    public function create(): View|RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $menus = Menu::where('is_active', true)->orderBy('menu_name')->get();

        if ($user->isKaryawan()) {
            $employee = $user->employee;

            if (! $employee) {
                return redirect()
                    ->route('sales.index')
                    ->with('error', 'Akun Anda belum terhubung ke profil data karyawan. Silakan hubungi Admin untuk penautan akun.');
            }

            $events = $employee->events()->orderByDesc('event_date')->get();
            $employees = collect([$employee]);
        } else {
            $events = Event::orderByDesc('event_date')->get();
            $employees = Employee::where('status', 'aktif')->orderBy('name')->get();
        }

        return view('sales.create', compact('events', 'employees', 'menus', 'user'));
    }

    /**
     * Store a newly recorded sale and its detail items in a transaction.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $resolved = $this->validateAndResolveSale($request, $user);

        DB::transaction(function () use ($resolved): void {
            $sale = Sale::create([
                'event_id' => $resolved['event_id'],
                'employee_id' => $resolved['employee_id'],
                'sale_date' => $resolved['sale_date'],
                'total_revenue' => $resolved['total_revenue'],
            ]);

            foreach ($resolved['details'] as $detail) {
                $sale->saleDetails()->create($detail);
            }
        });

        return redirect()
            ->route('sales.index')
            ->with('success', 'Data penjualan berhasil dicatat.');
    }

    /**
     * Display the specified sale details.
     */
    public function show(Sale $sale): View
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->isKaryawan()) {
            $employee = $user->employee;

            if (! $employee || ! $employee->events()->where('events.id', $sale->event_id)->exists()) {
                abort(403, 'Anda tidak memiliki akses untuk melihat penjualan pada event yang tidak ditugaskan kepada Anda.');
            }
        }

        $sale->load(['event', 'employee', 'saleDetails.menu']);

        return view('sales.show', compact('sale'));
    }

    /**
     * Show the form for editing the specified sale (Owner & Admin only).
     */
    public function edit(Sale $sale): View
    {
        $sale->load(['saleDetails.menu']);

        $events = Event::orderByDesc('event_date')->get();
        $employees = Employee::where(function ($query) use ($sale): void {
            $query->where('status', 'aktif')
                ->orWhere('id', $sale->employee_id);
        })->orderBy('name')->get();

        $usedMenuIds = $sale->saleDetails->pluck('menu_id')->all();
        $menus = Menu::where(function ($query) use ($usedMenuIds): void {
            $query->where('is_active', true);
            if ($usedMenuIds !== []) {
                $query->orWhereIn('id', $usedMenuIds);
            }
        })->orderBy('menu_name')->get();

        /** @var User $user */
        $user = Auth::user();

        return view('sales.edit', compact('sale', 'events', 'employees', 'menus', 'user'));
    }

    /**
     * Update the specified sale and its detail items in a transaction (Owner & Admin only).
     */
    public function update(Request $request, Sale $sale): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $resolved = $this->validateAndResolveSale($request, $user, $sale);

        DB::transaction(function () use ($sale, $resolved): void {
            $sale->update([
                'event_id' => $resolved['event_id'],
                'employee_id' => $resolved['employee_id'],
                'sale_date' => $resolved['sale_date'],
                'total_revenue' => $resolved['total_revenue'],
            ]);

            $sale->saleDetails()->delete();

            foreach ($resolved['details'] as $detail) {
                $sale->saleDetails()->create($detail);
            }
        });

        return redirect()
            ->route('sales.index')
            ->with('success', 'Data penjualan berhasil diperbarui.');
    }

    /**
     * Remove the specified sale from storage (Owner & Admin only).
     */
    public function destroy(Sale $sale): RedirectResponse
    {
        $sale->delete();

        return redirect()
            ->route('sales.index')
            ->with('success', 'Data penjualan berhasil dihapus.');
    }

    /**
     * Validate sale input, enforce Karyawan event assignment restriction, and calculate subtotals/total.
     *
     * @return array{
     *     event_id: int,
     *     employee_id: int,
     *     sale_date: string,
     *     total_revenue: float,
     *     details: array<int, array{menu_id: int, quantity: int, price: float, subtotal: float}>
     * }
     */
    protected function validateAndResolveSale(Request $request, User $user, ?Sale $existingSale = null): array
    {
        $existingMenuIds = $existingSale
            ? $existingSale->saleDetails()->pluck('menu_id')->all()
            : [];

        $rules = [
            'event_id' => ['required', 'integer', 'exists:events,id'],
            'sale_date' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('menus', 'id')->where(function ($query) use ($existingMenuIds): void {
                    $query->where('is_active', true);
                    if ($existingMenuIds !== []) {
                        $query->orWhereIn('id', $existingMenuIds);
                    }
                }),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];

        if (! $user->isKaryawan()) {
            $rules['employee_id'] = ['required', 'integer', 'exists:employees,id'];
        }

        $validated = $request->validate($rules, [
            'event_id.required' => 'Event wajib dipilih.',
            'event_id.exists' => 'Event yang dipilih tidak ditemukan.',
            'employee_id.required' => 'Karyawan pencatat wajib dipilih.',
            'employee_id.exists' => 'Karyawan yang dipilih tidak ditemukan.',
            'sale_date.required' => 'Tanggal penjualan wajib diisi.',
            'sale_date.date' => 'Format tanggal penjualan tidak valid.',
            'items.required' => 'Minimal harus memilih 1 item menu penjualan.',
            'items.min' => 'Minimal harus ada 1 item menu penjualan.',
            'items.*.menu_id.required' => 'Menu dimsum wajib dipilih pada setiap baris.',
            'items.*.menu_id.exists' => 'Menu yang dipilih tidak valid atau sudah nonaktif.',
            'items.*.menu_id.distinct' => 'Menu yang sama tidak boleh dipilih lebih dari satu baris.',
            'items.*.quantity.required' => 'Jumlah terjual wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah terjual harus berupa bilangan bulat.',
            'items.*.quantity.min' => 'Jumlah terjual minimal 1 porsi (tidak boleh 0 atau negatif).',
        ]);

        $eventId = (int) $validated['event_id'];

        if ($user->isKaryawan()) {
            $employee = $user->employee;

            if (! $employee) {
                throw ValidationException::withMessages([
                    'event_id' => 'Akun Anda belum terhubung ke data karyawan.',
                ]);
            }

            if (! $employee->events()->where('events.id', $eventId)->exists()) {
                throw ValidationException::withMessages([
                    'event_id' => 'Anda hanya dapat mencatat penjualan pada event yang ditugaskan kepada Anda.',
                ]);
            }

            $employeeId = $employee->id;
        } else {
            $employeeId = (int) $validated['employee_id'];
        }

        $menuIds = array_map(fn (array $item): int => (int) $item['menu_id'], $validated['items']);
        $menus = Menu::whereIn('id', $menuIds)->get()->keyBy('id');

        $details = [];
        $totalRevenue = 0.0;

        foreach ($validated['items'] as $item) {
            $menuId = (int) $item['menu_id'];
            $quantity = (int) $item['quantity'];
            $menu = $menus->get($menuId);
            $price = (float) $menu->selling_price;
            $subtotal = round($price * $quantity, 2);

            $details[] = [
                'menu_id' => $menuId,
                'quantity' => $quantity,
                'price' => $price,
                'subtotal' => $subtotal,
            ];

            $totalRevenue += $subtotal;
        }

        return [
            'event_id' => $eventId,
            'employee_id' => $employeeId,
            'sale_date' => $validated['sale_date'],
            'total_revenue' => round($totalRevenue, 2),
            'details' => $details,
        ];
    }
}
