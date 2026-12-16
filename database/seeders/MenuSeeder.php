<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $menus = [
            [
                'menu_name' => 'Dimsum Ori',
                'selling_price' => 15000.00,
                'is_active' => true,
            ],
            [
                'menu_name' => 'Dimsum Mentai',
                'selling_price' => 17000.00,
                'is_active' => true,
            ],
        ];

        $officialNames = array_column($menus, 'menu_name');

        // Clean up unused dummy menus safely; deactivate if referenced by existing sales.
        Menu::whereNotIn('menu_name', $officialNames)
            ->get()
            ->each(function (Menu $menu): void {
                if ($menu->saleDetails()->exists()) {
                    $menu->update(['is_active' => false]);
                } else {
                    $menu->delete();
                }
            });

        foreach ($menus as $menu) {
            Menu::updateOrCreate(
                ['menu_name' => $menu['menu_name']],
                [
                    'selling_price' => $menu['selling_price'],
                    'is_active' => $menu['is_active'],
                ]
            );
        }
    }
}
