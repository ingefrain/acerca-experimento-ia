<?php
namespace App\Notifications\WebPush;
final class ScopedPushNotice extends \App\Notifications\FoundationNotification {
 public function __construct(public string $noticeId){parent::__construct();}
 public function via(object $notifiable):array{return [ScopedPushChannel::class];}
 public function shouldSend(object $notifiable,string $channel):bool{return config('notifications.web_push.enabled')&&$notifiable->is_active;}
}
