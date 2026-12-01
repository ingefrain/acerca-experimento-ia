<?php
namespace App\Http\Controllers;

use App\Http\Middleware\ObserveSitePresence;
use App\Services\SitePresence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class SitePresenceController extends Controller
{
    public function heartbeat(Request $request, SitePresence $presence)
    {
        abort_if(ObserveSitePresence::excluded($request), 403);
        abort_if($request->header('Sec-Fetch-Site') === 'cross-site', 403);
        $ticket = $presence->verify($request);
        try { $status = $presence->beat($request, $ticket); }
        catch (\Throwable) { $status = 503; }
        return response()->json($status === 200 ? ['ticket' => $presence->ticket($request, $ticket['section'])] : ['available' => false], $status)
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function index()
    {
        Gate::authorize('internal');
        return response()->view('admin.activity.index')->header('Cache-Control', 'private, no-store');
    }

    public function status(SitePresence $presence)
    {
        Gate::authorize('internal');
        return response()->json($presence->snapshot())->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
