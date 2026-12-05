<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Trois comptes connus, un par rôle. Mot de passe : password */
class DemoAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['Admin TicketHub', 'admin@tickethub.test', UserRole::Admin],
            ['Organisateur Démo', 'organisateur@tickethub.test', UserRole::Organizer],
            ['Client Démo', 'client@tickethub.test', UserRole::Customer],
        ];

        foreach ($accounts as [$name, $email, $role]) {
            User::factory()->create(['name' => $name, 'email' => $email, 'role' => $role]);
        }
    }
}
