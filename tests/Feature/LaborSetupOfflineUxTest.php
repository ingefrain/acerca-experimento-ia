<?php
namespace Tests\Feature;
use App\Attendance\{LaborSetup,LaborTerminals};
use App\Attendance\Offline\OfflineAuthorization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOfflineCapture;
use Tests\TestCase;
class LaborSetupOfflineUxTest extends TestCase {
 use RefreshDatabase,CreatesOfflineCapture;
 public function test_offline_preparation_keeps_its_independent_expiry_and_revocation():void {
  $f=$this->offlineFixture();$org=$f['e']->organization_id;$steps=fn()=>collect(app(LaborSetup::class)->summary($this->responsible,$org)['steps'])->keyBy('key');
  $this->assertTrue($steps()['offline']['done']);$this->assertTrue($steps()['terminals']['done']);
  $this->at509('15:00');$this->assertTrue($steps()['offline']['done']);$this->assertFalse($steps()['terminals']['done']);
  $id=\Illuminate\Support\Facades\DB::table('labor_offline_authorizations')->value('id');app(OfflineAuthorization::class)->revoke($this->responsible,$org,$id,'Revocación ficticia de revisión');$this->assertFalse($steps()['offline']['done']);
  $foreign=app(LaborSetup::class)->summary($f['u'],$org);$this->assertNull(collect($foreign['steps'])->firstWhere('key','offline')['done']);
 }
 public function test_revoked_terminal_is_not_shown_as_prepared():void {
  $f=$this->offlineFixture();$org=$f['e']->organization_id;app(LaborTerminals::class)->revoke($this->responsible,$org,$f['terminal']['id']);$steps=collect(app(LaborSetup::class)->summary($this->responsible,$org)['steps'])->keyBy('key');$this->assertFalse($steps['terminals']['done']);$this->assertFalse($steps['offline']['done']);
 }
}
