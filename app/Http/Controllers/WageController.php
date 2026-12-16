<?php

namespace App\Http\Controllers;

use App\Models\DailyWage;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class WageController extends Controller
{
    /**
     * Display daily wage records scoped by role (Owner/Admin full view, Karyawan personal read-only).
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->isKaryawan()) {
            $employee = $user->employee;
            $totalWage = $employee ? $employee->getTotalWage() : 0.0;
            $totalDays = $employee ? $employee->dailyWages()->count() : 0;

            $wages = $employee
                ? $employee->dailyWages()
                    ->with('recorder')
                    ->orderByDesc('work_date')
                    ->orderByDesc('id')
                    ->paginate(10)
                    ->withQueryString()
                : collect();

            return view('wages.karyawan-index', compact(
                'user',
                'employee',
                'totalWage',
                'totalDays',
                'wages',
            ));
        }

        $employeeId = $request->query('employee_id');
        $paymentStatus = (string) $request->query('payment_status', '');
        $employees = Employee::orderBy('name')->get();

        $baseQuery = DailyWage::with(['employee', 'recorder'])
            ->when($employeeId !== null && $employeeId !== '', fn ($query) => $query->where('employee_id', (int) $employeeId))
            ->when(
                in_array($paymentStatus, [DailyWage::STATUS_UNPAID, DailyWage::STATUS_PAID], true),
                fn ($query) => $query->where('payment_status', $paymentStatus)
            );

        $totalWageAmount = (float) (clone $baseQuery)->sum('wage_amount');
        $totalDaysCount = (clone $baseQuery)->count();
        $unpaidWageAmount = (float) (clone $baseQuery)
            ->where('payment_status', DailyWage::STATUS_UNPAID)
            ->sum('wage_amount');

        $wages = $baseQuery
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('wages.index', compact(
            'wages',
            'employees',
            'employeeId',
            'paymentStatus',
            'totalWageAmount',
            'totalDaysCount',
            'unpaidWageAmount',
        ));
    }

    /**
     * Show the form for recording a manual daily wage entry.
     */
    public function create(Request $request): View
    {
        $employees = Employee::where('status', 'aktif')->orderBy('name')->get();
        $preselectedEmployeeId = $request->query('employee_id');

        return view('wages.create', compact('employees', 'preselectedEmployeeId'));
    }

    /**
     * Store a newly recorded manual daily wage entry.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateWage($request);

        DailyWage::create([
            ...$validated,
            'recorded_by' => (int) Auth::id(),
        ]);

        return redirect()
            ->route('wages.index')
            ->with('success', 'Data upah harian berhasil ditambahkan.');
    }

    /**
     * Show the form for editing an existing daily wage entry.
     */
    public function edit(DailyWage $wage): View
    {
        $employees = Employee::where(function ($query) use ($wage): void {
            $query->where('status', 'aktif')
                ->orWhere('id', $wage->employee_id);
        })->orderBy('name')->get();

        return view('wages.edit', compact('wage', 'employees'));
    }

    /**
     * Update an existing daily wage entry.
     */
    public function update(Request $request, DailyWage $wage): RedirectResponse
    {
        $validated = $this->validateWage($request);

        $wage->update($validated);

        return redirect()
            ->route('wages.index')
            ->with('success', 'Data upah harian berhasil diperbarui.');
    }

    /**
     * Remove a daily wage entry from storage.
     */
    public function destroy(DailyWage $wage): RedirectResponse
    {
        $wage->delete();

        return redirect()
            ->route('wages.index')
            ->with('success', 'Data upah harian berhasil dihapus.');
    }

    /**
     * Validate manual daily wage input according to SRS 6.1 & 6.2.
     *
     * @return array{
     *     employee_id: int,
     *     work_date: string,
     *     wage_amount: float,
     *     payment_status: string,
     *     description: string|null
     * }
     */
    protected function validateWage(Request $request): array
    {
        $validated = $request->validate(
            [
                'employee_id' => ['required', 'integer', 'exists:employees,id'],
                'work_date' => ['required', 'date'],
                'wage_amount' => ['required', 'numeric', 'gt:0'],
                'payment_status' => ['required', 'in:belum_dibayar,sudah_dibayar'],
                'description' => ['nullable', 'string', 'max:255'],
            ],
            [
                'employee_id.required' => 'Karyawan wajib dipilih.',
                'employee_id.exists' => 'Karyawan yang dipilih tidak ditemukan.',
                'work_date.required' => 'Tanggal kerja wajib diisi.',
                'work_date.date' => 'Format tanggal kerja tidak valid.',
                'wage_amount.required' => 'Nominal upah wajib diisi.',
                'wage_amount.numeric' => 'Nominal upah harus berupa angka.',
                'wage_amount.gt' => 'Nominal upah harus lebih besar dari 0.',
                'payment_status.required' => 'Status pembayaran wajib dipilih.',
                'payment_status.in' => 'Status pembayaran tidak valid.',
                'description.max' => 'Keterangan maksimal 255 karakter.',
            ]
        );

        return [
            'employee_id' => (int) $validated['employee_id'],
            'work_date' => $validated['work_date'],
            'wage_amount' => round((float) $validated['wage_amount'], 2),
            'payment_status' => $validated['payment_status'],
            'description' => isset($validated['description']) && trim($validated['description']) !== ''
                ? trim($validated['description'])
                : null,
        ];
    }
}
