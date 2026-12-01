<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('acerca.admin_password');

        if (! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('Define ACERCA_ADMIN_PASSWORD con al menos 12 caracteres antes de ejecutar este seeder.');
        }

        $user = User::updateOrCreate(
            ['email' => 'admin@acerca.mx'],
            ['name' => 'Administrador ACERCA', 'password' => Hash::make($password)],
        );
        $user->forceFill(['is_super_admin' => true, 'is_active' => true])->save();
    }
}
