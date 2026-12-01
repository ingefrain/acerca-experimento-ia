<?php
namespace App\Notifications\WebPush;
/** Deliberately no HTTP client. This is a local transport contract, not Web Push delivery. */
class SimulatedTransport {
 public function send(array $subscription,array $message):string{if(!app()->environment(['local','testing'])||config('notifications.web_push.transport')!=='simulated')throw new \RuntimeException('push_transport_not_authorized');return 'simulated';}
}
