<?php
namespace Tests\Feature;
use Tests\TestCase;
use Tests\Concerns\CreatesOfflineCapture;
use Illuminate\Support\Facades\DB;
use App\Notifications\WebPush\{Subscriptions,NoticeBus};
class WebPushQueueTest extends TestCase {
 use CreatesOfflineCapture;
 protected function tearDown():void{try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_existing_durable_queue_encrypts_job_and_worker_creates_fallback_once():void {
  $this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);$realQueue=\Illuminate\Support\Facades\Queue::getFacadeRoot();$f=$this->offlineFixture();\Illuminate\Support\Facades\Queue::swap($realQueue);$org=$f['e']->organization_id;config(['notifications.web_push.enabled'=>true,'notifications.web_push.transport'=>'simulated','notifications.queue_connection'=>'database']);
  app(Subscriptions::class)->preference($this->responsible,$org,['topic'=>'sync_reminder','enabled'=>true,'advance_minutes'=>15]);$this->at509('08:00');$id=app(NoticeBus::class)->emit($this->responsible,$org,'sync_reminder',DB::table('labor_offline_authorizations')->value('id'));
  $job=DB::table('jobs')->where('queue',config('notifications.queue'))->first();$this->assertNotNull($job);$payload=json_decode($job->payload,true);$this->assertStringNotContainsString($id,$payload['data']['command']);$this->assertDatabaseCount('notifications',0);
  $this->artisan('queue:work',['connection'=>'database','--once'=>true,'--queue'=>config('notifications.queue'),'--tries'=>3])->assertExitCode(0);$this->assertDatabaseCount('notifications',1);$this->assertDatabaseCount('failed_jobs',0);app(NoticeBus::class)->deliver($id);$this->assertDatabaseCount('notifications',1);$this->assertSame('/mi-espacio',app(\App\Notifications\WebPush\LaborNoticePolicy::class)->destination($org,'binding_approved',1));
 }
}
