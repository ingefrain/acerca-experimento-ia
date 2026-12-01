<?php
namespace Tests\Feature;
use Tests\TestCase;
use Tests\Concerns\CreatesOfflineCapture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Attendance\Offline\ReviewPresentation;
class OfflineReviewUxTest extends TestCase {
 use RefreshDatabase,CreatesOfflineCapture;
 public function test_coherent_groups_keep_incomplete_and_clock_discrepancies_separate():void{$base=['employment_id'=>1,'name'=>'Persona ficticia','timezone'=>'America/Mexico_City','operational_date'=>'2026-12-01','received_at'=>'2026-12-02 12:00:00','reasons'=>['supervised_declaration_requires_admission']];$events=[];foreach([['entry','2026-12-02 04:00:00'],['break_start','2026-12-02 08:00:00'],['break_end','2026-12-02 09:00:00'],['exit','2026-12-02 12:00:00'],['entry','2026-12-02 22:00:00']] as $i=>[$kind,$time])$events[]=$base+['id'=>$i+1,'kind'=>$kind,'declared_at'=>$time];$g=ReviewPresentation::groups($events);$this->assertCount(2,$g);$this->assertTrue($g[0]['candidate']);$this->assertSame(28800,$g[0]['declared_elapsed_seconds']);$this->assertSame(3600,$g[0]['closed_break_seconds']);$this->assertSame('2026-12-01',$g[0]['operational_date']);$this->assertFalse($g[1]['candidate']);$this->assertNull($g[1]['declared_elapsed_seconds']);}
 public function test_ordinary_resident_cannot_resolve_and_originals_are_not_edited():void{$f=$this->offlineFixture();$item=$this->offlineItem($f,'entry','08:00');$this->at509('09:00');$this->uploadOffline($f,[$item]);$before=DB::table('labor_offline_declarations')->get()->toJson();$org=$f['e']->organization_id;DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$this->responsible->id)->whereIn('capability',['incidents.view','adjustments.propose','adjustments.resolve'])->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);$this->actingAs($this->responsible)->getJson('/laboral/'.$org.'/captura/declaraciones')->assertForbidden();$this->assertSame($before,DB::table('labor_offline_declarations')->get()->toJson());}

 public function test_rejected_receipt_is_not_presented_as_compatible_or_pending():void{$base=['employment_id'=>1,'name'=>'Persona ficticia','timezone'=>'America/Mexico_City','operational_date'=>'2026-12-01','reasons'=>['supervised_declaration_requires_admission'],'status'=>'review_rejected'];$g=ReviewPresentation::groups([$base+['id'=>1,'kind'=>'entry','declared_at'=>'2026-12-01 14:00:00'],$base+['id'=>2,'kind'=>'exit','declared_at'=>'2026-12-01 23:00:00']]);$this->assertFalse($g[0]['candidate']);$this->assertSame('Revisión rechazada',$g[0]['status']);$this->assertNull($g[0]['declared_elapsed_seconds']);}
}
