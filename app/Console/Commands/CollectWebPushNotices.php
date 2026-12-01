<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Notifications\WebPush\NoticeBus;
final class CollectWebPushNotices extends Command {
 protected $signature='notifications:web-push-review';
 protected $description='Revisar motivos vigentes de avisos voluntarios (transporte local simulado)';
 public function handle():int{if(!config('notifications.web_push.enabled'))return self::SUCCESS;DB::table('push_preferences')->where('enabled',true)->select(['organization_id','user_id'])->distinct()->orderBy('user_id')->get()->each(function($p){$u=\App\Models\User::find($p->user_id);if(!$u)return;try{app(NoticeBus::class)->scan($u,$p->organization_id);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if(!in_array($e->getStatusCode(),[403,404]))throw $e;}});return self::SUCCESS;}
}
