<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountController extends Controller
{
    /**
     * Display a paginated list of user accounts with KPI summary and filters.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $roleFilter = (string) $request->query('role', '');
        $statusFilter = (string) $request->query('status', '');

        $totalAccounts = User::count();
        $activeAccounts = User::where('is_active', true)->count();
        $ownerCount = User::where('role', 'owner')->count();
        $adminCount = User::where('role', 'admin')->count();
        $karyawanCount = User::where('role', 'karyawan')->count();

        $accounts = User::with('employee')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($subQuery) use ($search): void {
                    $subQuery->where('name', 'like', '%'.$search.'%')
                        ->orWhere('username', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->when(in_array($roleFilter, ['owner', 'admin', 'karyawan'], true), fn ($query) => $query->where('role', $roleFilter))
            ->when(in_array($statusFilter, ['aktif', 'nonaktif'], true), fn ($query) => $query->where('is_active', $statusFilter === 'aktif'))
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('accounts.index', compact(
            'accounts',
            'search',
            'roleFilter',
            'statusFilter',
            'totalAccounts',
            'activeAccounts',
            'ownerCount',
            'adminCount',
            'karyawanCount',
        ));
    }

    /**
     * Show the form for creating a new user account.
     */
    public function create(): View
    {
        $availableEmployees = $this->availableEmployees();

        return view('accounts.create', compact('availableEmployees'));
    }

    /**
     * Store a newly created user account and optionally link an employee profile.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateAccount($request);

        DB::transaction(function () use ($validated): void {
            $user = User::create([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'password' => Hash::make((string) $validated['password']),
                'role' => $validated['role'],
                'is_active' => $validated['is_active'],
            ]);

            $this->syncEmployeeLink($user, $validated['employee_id']);
        });

        return redirect()
            ->route('accounts.index')
            ->with('success', 'Akun pengguna baru berhasil ditambahkan.');
    }

    /**
     * Display the specified user account details and linked employee profile.
     */
    public function show(User $account): View
    {
        $account->load('employee');

        return view('accounts.show', compact('account'));
    }

    /**
     * Show the form for editing the specified user account.
     */
    public function edit(User $account): View
    {
        $account->load('employee');
        $availableEmployees = $this->availableEmployees($account);

        return view('accounts.edit', compact('account', 'availableEmployees'));
    }

    /**
     * Update the specified user account and sync its linked employee profile.
     */
    public function update(Request $request, User $account): RedirectResponse
    {
        $validated = $this->validateAccount($request, $account);

        if ($account->id === Auth::id() && ! $validated['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
            ]);
        }

        DB::transaction(function () use ($account, $validated): void {
            $attributes = [
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'role' => $validated['role'],
                'is_active' => $validated['is_active'],
            ];

            if ($validated['password'] !== null) {
                $attributes['password'] = Hash::make($validated['password']);
            }

            $account->update($attributes);

            $this->syncEmployeeLink($account, $validated['employee_id']);
        });

        return redirect()
            ->route('accounts.index')
            ->with('success', 'Akun pengguna berhasil diperbarui.');
    }

    /**
     * Toggle the active status of the specified user account.
     */
    public function toggleStatus(User $account): RedirectResponse
    {
        if ($account->id === Auth::id()) {
            return redirect()
                ->route('accounts.index')
                ->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri saat sedang login.');
        }

        $newStatus = ! $account->is_active;

        $account->update([
            'is_active' => $newStatus,
        ]);

        $label = $newStatus ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('accounts.index')
            ->with('success', "Akun {$account->name} berhasil {$label}.");
    }

    /**
     * Remove the specified user account from storage when safe.
     */
    public function destroy(User $account): RedirectResponse
    {
        if ($account->id === Auth::id()) {
            return redirect()
                ->route('accounts.index')
                ->with('error', 'Anda tidak dapat menghapus akun yang sedang digunakan untuk login.');
        }

        if ($account->recordedWages()->exists()) {
            return redirect()
                ->route('accounts.index')
                ->with('error', 'Akun tidak dapat dihapus karena tercatat sebagai pembuat data upah karyawan. Nonaktifkan akun saja jika tidak digunakan.');
        }

        $account->delete();

        return redirect()
            ->route('accounts.index')
            ->with('success', 'Akun pengguna berhasil dihapus.');
    }

    /**
     * Validate account fields according to SRS 6.1 & 6.2 rules.
     *
     * @return array{
     *     name: string,
     *     username: string|null,
     *     email: string,
     *     password: string|null,
     *     role: string,
     *     is_active: bool,
     *     employee_id: int|null
     * }
     */
    protected function validateAccount(Request $request, ?User $account = null): array
    {
        if ($request->filled('username')) {
            $request->merge([
                'username' => Str::lower(trim((string) $request->input('username'))),
            ]);
        }

        $passwordRules = [
            $account ? 'nullable' : 'required',
            'string',
            'min:8',
            'regex:/^(?=.*[A-Za-z])(?=.*\d)(?=.*[^A-Za-z\d]).{8,}$/',
        ];

        $validated = $request->validate(
            [
                'name' => ['required', 'string', 'max:100'],
                'username' => [
                    'nullable',
                    'string',
                    'max:50',
                    'regex:/^[a-z0-9]+$/',
                    Rule::unique('users', 'username')->ignore($account?->id),
                ],
                'email' => [
                    'required',
                    'string',
                    'email',
                    'max:255',
                    Rule::unique('users', 'email')->ignore($account?->id),
                ],
                'password' => $passwordRules,
                'role' => ['required', 'in:owner,admin,karyawan'],
                'is_active' => ['required', 'boolean'],
                'employee_id' => [
                    'nullable',
                    'integer',
                    'exists:employees,id',
                    function (string $attribute, mixed $value, \Closure $fail) use ($account): void {
                        if ($value === null || $value === '') {
                            return;
                        }

                        $employee = Employee::find((int) $value);
                        if ($employee && $employee->user_id !== null && $employee->user_id !== $account?->id) {
                            $fail('Karyawan tersebut sudah terhubung ke akun pengguna lain.');
                        }
                    },
                ],
            ],
            [
                'name.required' => 'Nama pengguna wajib diisi.',
                'name.max' => 'Nama pengguna maksimal 100 karakter.',
                'username.regex' => 'Username hanya boleh berisi huruf kecil dan angka tanpa spasi.',
                'username.unique' => 'Username tersebut sudah digunakan akun lain.',
                'email.required' => 'Email wajib diisi.',
                'email.email' => 'Format email tidak valid.',
                'email.unique' => 'Email tersebut sudah terdaftar pada akun lain.',
                'password.required' => 'Kata sandi wajib diisi.',
                'password.min' => 'Kata sandi minimal 8 karakter.',
                'password.regex' => 'Kata sandi harus kombinasi huruf, angka, dan karakter khusus.',
                'role.required' => 'Role pengguna wajib dipilih.',
                'role.in' => 'Role pengguna tidak valid.',
                'is_active.required' => 'Status akun wajib dipilih.',
                'is_active.boolean' => 'Status akun tidak valid.',
                'employee_id.exists' => 'Data karyawan yang dipilih tidak ditemukan.',
            ]
        );

        $role = $validated['role'];
        $employeeId = $role === 'karyawan' && isset($validated['employee_id']) && $validated['employee_id'] !== ''
            ? (int) $validated['employee_id']
            : null;

        return [
            'name' => trim($validated['name']),
            'username' => isset($validated['username']) && $validated['username'] !== '' ? $validated['username'] : null,
            'email' => Str::lower(trim($validated['email'])),
            'password' => isset($validated['password']) && $validated['password'] !== '' ? $validated['password'] : null,
            'role' => $role,
            'is_active' => (bool) $validated['is_active'],
            'employee_id' => $employeeId,
        ];
    }

    /**
     * Synchronize the linked employee record when role is karyawan.
     */
    protected function syncEmployeeLink(User $user, ?int $employeeId): void
    {
        Employee::where('user_id', $user->id)
            ->when($employeeId !== null, fn ($query) => $query->where('id', '!=', $employeeId))
            ->update(['user_id' => null]);

        if ($user->role === 'karyawan' && $employeeId !== null) {
            Employee::whereKey($employeeId)->update(['user_id' => $user->id]);
        }
    }

    /**
     * Fetch employee profiles that are unlinked or already linked to the given user.
     *
     * @return Collection<int, Employee>
     */
    protected function availableEmployees(?User $account = null): Collection
    {
        return Employee::where(function ($query) use ($account): void {
            $query->whereNull('user_id');
            if ($account) {
                $query->orWhere('user_id', $account->id);
            }
        })
            ->orderBy('name')
            ->get();
    }
}
