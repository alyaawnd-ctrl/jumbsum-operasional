<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MenuController extends Controller
{
    /**
     * Display the list of dimsum menus for Owner and Admin.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $statusFilter = (string) $request->query('status', '');

        $menus = Menu::withCount('saleDetails')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where('menu_name', 'like', '%'.$search.'%');
            })
            ->when(in_array($statusFilter, ['aktif', 'nonaktif'], true), function ($query) use ($statusFilter): void {
                $query->where('is_active', $statusFilter === 'aktif');
            })
            ->orderByDesc('is_active')
            ->orderBy('menu_name')
            ->paginate(10)
            ->withQueryString();

        return view('menus.index', compact('menus', 'search', 'statusFilter'));
    }

    /**
     * Show the form for creating a new menu item.
     */
    public function create(): View
    {
        return view('menus.create');
    }

    /**
     * Store a newly created menu item.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateMenu($request);

        Menu::create($validated);

        return redirect()
            ->route('menus.index')
            ->with('success', 'Menu baru berhasil ditambahkan.');
    }

    /**
     * Show the form for editing an existing menu item.
     */
    public function edit(Menu $menu): View
    {
        return view('menus.edit', compact('menu'));
    }

    /**
     * Update an existing menu item without affecting saved sale_details snapshots.
     */
    public function update(Request $request, Menu $menu): RedirectResponse
    {
        $validated = $this->validateMenu($request, $menu);

        $menu->update($validated);

        return redirect()
            ->route('menus.index')
            ->with('success', 'Data menu berhasil diperbarui.');
    }

    /**
     * Toggle the active status of a menu item.
     */
    public function toggleStatus(Menu $menu): RedirectResponse
    {
        $newStatus = ! $menu->is_active;

        $menu->update([
            'is_active' => $newStatus,
        ]);

        $statusText = $newStatus ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('menus.index')
            ->with('success', "Menu {$menu->menu_name} berhasil {$statusText}.");
    }

    /**
     * Validate menu input fields with Indonesian error messages.
     *
     * @return array{menu_name: string, selling_price: float, is_active: bool}
     */
    protected function validateMenu(Request $request, ?Menu $menu = null): array
    {
        $validated = $request->validate(
            [
                'menu_name' => [
                    'required',
                    'string',
                    'max:100',
                    Rule::unique('menus', 'menu_name')->ignore($menu?->id),
                ],
                'selling_price' => ['required', 'numeric', 'gt:0'],
                'is_active' => ['required', 'boolean'],
            ],
            [
                'menu_name.required' => 'Nama menu wajib diisi.',
                'menu_name.max' => 'Nama menu maksimal 100 karakter.',
                'menu_name.unique' => 'Nama menu tersebut sudah terdaftar.',
                'selling_price.required' => 'Harga jual menu wajib diisi.',
                'selling_price.numeric' => 'Harga jual menu harus berupa angka.',
                'selling_price.gt' => 'Harga jual menu harus lebih besar dari 0.',
                'is_active.required' => 'Status menu wajib dipilih.',
                'is_active.boolean' => 'Status menu tidak valid.',
            ]
        );

        return [
            'menu_name' => trim($validated['menu_name']),
            'selling_price' => round((float) $validated['selling_price'], 2),
            'is_active' => (bool) $validated['is_active'],
        ];
    }
}
