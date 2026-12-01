<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
/** Kiosk activation destroys the resident session. This also blocks new navigation
 * to account/admin routes until explicit exit; deleting the cookie cannot restore it. */
final class LaborKioskIsolation {
 public function handle(Request $r,Closure $next){
  if($r->cookie('acerca_labor_kiosk')&&!$r->routeIs('labor.flow.terminal.kiosk*','labor.flow.terminal.exit*'))abort(403,'Terminal compartida activa. Finaliza la terminal con el responsable para abrir otra sección.');
  $response=$next($r);if($r->cookie('acerca_labor_kiosk')||$r->routeIs('labor.flow.terminal.*'))$response->headers->set('Cache-Control','private, no-store');return $response;
 }
}
