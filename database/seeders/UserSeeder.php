<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'owner@jumbsum.com'],
            [
                'name' => 'Owner JumbSum',
                'username' => 'owner',
                'password' => Hash::make('Owner12345678'),
                'role' => 'owner',
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@jumbsum.com'],
            [
                'name' => 'Admin JumbSum',
                'username' => 'admin',
                'password' => Hash::make('Adminjumbsum123'),
                'role' => 'admin',
                'is_active' => true,
            ]
        );

        $karyawanUser = User::updateOrCreate(
            ['email' => 'karyawan@jumbsum.com'],
            [
                'name' => 'Budi Santoso',
                'username' => 'karyawan1',
                'password' => Hash::make('Karyawan12345678'),
                'role' => 'karyawan',
                'is_active' => true,
            ]
        );

        Employee::updateOrCreate(
            ['user_id' => $karyawanUser->id],
            [
                'name' => 'Budi Santoso',
                'phone' => '081234567890',
                'address' => 'Jl. Merdeka No. 10, Bandung',
                'status' => 'aktif',
            ]
        );
    }
}
