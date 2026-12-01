<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OnboardingProgressService;
use App\Services\SubscriptionStatusService;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Models\SupportRequest;

class WelcomeController extends Controller
{
    public function show(OrganizationContext $context, OnboardingProgressService $progress)
    {
        if ($context->user->is_super_admin) {
            return redirect()->route('admin.dashboard');
        }
        if (app(SubscriptionStatusService::class)->status($context->organization) === 'suspended') {
            return redirect()->route('admin.subscription');
        }

        $setupProgress = $progress->forOrganization($context->organization);

        return view('admin.onboarding.welcome', [
            'organization' => $context->organization,
            'readiness' => $progress->clientReadiness($context->organization, $setupProgress,
                Gate::allows('operate'), Gate::allows('viewAny', SupportRequest::class),
                app(\App\Services\PrivacyAccess::class)->canManage($context->organization)),
        ]);
    }

    public function complete(Request $request)
    {
        if (! $request->user()->welcome_seen_at) {
            $request->user()->forceFill(['welcome_seen_at' => now()])->save();
        }

        return redirect()->route('admin.dashboard');
    }
}
