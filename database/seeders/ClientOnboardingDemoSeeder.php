<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use App\Services\AccountActivationService;
use Illuminate\Database\Seeder;
use RuntimeException;

class ClientOnboardingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo de onboarding sólo disponible en local/testing.');
        }
        $this->call(SaasDemoSeeder::class);
        if (User::where('email', 'activacion@example.test')->exists()) {
            return;
        }
        $organization = Organization::where('slug', 'barberia-acerca')->firstOrFail();
        $issuer = User::where('is_super_admin', true)->where('is_active', true)->firstOrFail();
        [, $link] = app(AccountActivationService::class)->createMember($organization, ['name' => 'Invitación demo', 'email' => 'activacion@example.test'], 'organization_viewer', $issuer->id);
        if ($link) {
            $this->command?->line('Enlace demo de un solo uso (no se guarda en texto plano): '.$link);
        }
    }
}
