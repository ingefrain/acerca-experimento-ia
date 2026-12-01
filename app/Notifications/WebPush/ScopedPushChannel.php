<?php
namespace App\Notifications\WebPush;
final class ScopedPushChannel {public function send(object $notifiable,ScopedPushNotice $notification):void{app(NoticeBus::class)->deliver($notification->noticeId);}}
