<?php
namespace Tests\Concerns;
use App\Attendance\{LaborAuthorities};
use App\Attendance\Incidents\{IncidentAccess,IncidentService};
use Illuminate\Support\Str;
trait CreatesIncidents511 {
 use CreatesJourneys510;
 protected function incidentFixture():array {$f=$this->journeyFixture();config(['attendance.incidents_enabled'=>true]);foreach(IncidentAccess::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$f['e']->organization_id,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDays(7)->toIso8601String(),'verified_reference'=>'Incidencias ficticias 5.11']);return $f;}
 protected function event511(array $f,string $kind,string $at,?int $source=null):array{return ['kind'=>$kind,'at'=>(str_contains($at,'T')?$at:'2026-12-01T'.$at.':00-06:00'),'source_id'=>$source,'center_id'=>$f['center']];}
 protected function proposal511(array $f,array $events,?object $actor=null):int {$s=app(IncidentService::class);$org=$f['e']->organization_id;$actor??=$this->responsible;$case=$s->open($actor,$org,$f['period']->id,['command_uuid'=>(string)Str::uuid(),'kind'=>'clarification','description'=>'Aclaración ficticia documentada','center_id'=>$f['center']]);return $s->propose($actor,$org,$case['case_id'],['command_uuid'=>(string)Str::uuid(),'reason'=>'Regularización ficticia motivada','events'=>$events])['proposal_id'];}
 protected function admit511(array $f,int $proposal):array {$s=app(IncidentService::class);$org=$f['e']->organization_id;$v=$s->preview($this->responsible,$org,$proposal);return $s->decide($this->responsible,$org,$proposal,['command_uuid'=>(string)Str::uuid(),'review_token'=>$v['token'],'decision'=>'admitted','reason'=>'Evidencia ficticia revisada por responsable']);}
 protected function correction511(array $f,int $decision):array {$s=app(IncidentService::class);$v=$s->correctPreview($this->responsible,$f['e']->organization_id,$decision);return ['command_uuid'=>(string)Str::uuid(),'review_token'=>$v['token'],'reason'=>'Corrección explícita revisada con el trabajador ficticio'];}
}
