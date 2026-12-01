<?php

namespace App\Http\Middleware;

use App\Attendance\EmployeeAccess;
use App\Attendance\EmployeeAccessFeature;
use App\Attendance\EmployeeContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeePersonalContext
{
    public function handle(Request $request, Closure $next)
    {
        $response = $this->resolve($request, $next);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        return $response;
    }

    private function resolve(Request $request, Closure $next)
    {
        abort_unless(EmployeeAccessFeature::enabled(), 404);
        $context = app(EmployeeContext::class);
        $context->grant = null;
        $user = $request->user()->refresh();
        if (! $user->is_active || $user->activation_pending) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('login');
        }
        try {
            if (! $request->routeIs('employee.organizations', 'employee.context')) {
                $grants = app(EmployeeAccess::class)->eligible($user)->with('organization')->orderBy('organization_id')->get();
                $selected = $request->session()->get('employee_organization_id');
                if ($selected !== null) {
                    $context->grant = $grants->firstWhere('organization_id', $selected);
                    if (! $context->grant) {
                        $request->session()->forget('employee_organization_id');
                        return response()->view('employee.unavailable', [], 403);
                    }
                } elseif ($grants->count() === 1 && $request->isMethod('GET')) {
                    $context->grant = $grants->first();
                    $request->session()->put('employee_organization_id', $context->grant->organization_id);
                } elseif ($grants->isNotEmpty() && $request->isMethod('GET')) {
                    return redirect()->route('employee.organizations');
                } else {
                    return response()->view('employee.unavailable', [], 403);
                }
            }
            return $next($request);
        } finally {
            $context->grant = null;
        }
    }
}
