<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
final class LaborRequest {
 public function handle(Request $r,Closure $next) {
  if(!$r->isMethodSafe()){
   $origin=$r->header('Origin');$expected=$r->getSchemeAndHttpHost();
   abort_unless(is_string($origin)&&hash_equals($expected,$origin),403,'La solicitud debe originarse en este sitio.');
   abort_if($r->header('Sec-Fetch-Site')==='cross-site',403);
  }
  // no-referrer serializes native form POST Origin as null in browsers.
  // same-origin keeps exact-origin validation and suppresses cross-origin referrers.
  $response=$next($r);
  return $response->withHeaders(['Cache-Control'=>'private, no-store','Referrer-Policy'=>'same-origin','X-Robots-Tag'=>'noindex, nofollow','X-Content-Type-Options'=>'nosniff']);
 }
}
