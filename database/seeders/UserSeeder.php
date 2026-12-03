<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::forceCreate(['name' => 'Администратор', 'login' => 'admin', 'password' => 'toor', 'role' => User::ROLE_ADMIN]);
        User::forceCreate(['name' => 'Аналитик', 'login' => 'analyst', 'password' => 'an@lyst-2026', 'role' => User::ROLE_ANALYST]);
    }
}
