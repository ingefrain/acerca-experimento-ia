<?php
namespace Tests\Concerns;
use App\Attendance\{LaborControl,LaborAuthorities};
use App\Attendance\Security\{ProfileAccess,Authorization};
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
trait CreatesSecurityProfiles {
 use CreatesSchedules509;
 protected function fixture():array {$f=$this->schedulesFixture();config(['attendance.security_management_enabled'=>true]);foreach([$f['u'],$this->responsible] as $u)$u->organizations()->syncWithoutDetaching([$f['e']->organization_id=>['role'=>'organization_viewer','is_active'=>true]]);return $f;}
 protected function account(int $org):User {$u=User::factory()->create(['name'=>'Integrante ficticio','is_active'=>true,'activation_pending'=>false,'is_super_admin'=>false,'internal_role'=>null]);$u->organizations()->attach($org,['role'=>'organization_viewer','is_active'=>true]);return $u;}
 protected function input(array $f,array $d=[]):array {$d=isset($d['expires_at'])?array_replace($d,['expiry_timezone'=>'America/Mexico_City','exact_expiry'=>\Carbon\CarbonImmutable::parse($d['expires_at'])->setTimezone('America/Mexico_City')->format('Y-m-d\TH:i')]):$d;return array_replace(['action'=>'assign','template'=>'audit','user_ids'=>[$f['u']->id],'scope_kind'=>'organization','expiry_mode'=>'indefinite','command_uuid'=>(string)Str::uuid(),'reason'=>'Asignación ficticia expresamente revisada'],$d);}
 protected function runCommand(array $f,array $d=[],?User $actor=null):array {$s=app(ProfileAccess::class);$org=$f['e']->organization_id;$a=$actor??$this->dual;$p=$s->preview($a,$org,$this->input($f,$d));return $s->execute($a,$org,$p['token']);}
 protected function custom(array $f,array $caps=['employee.view'],string $name='Consulta local'):int {return $this->runCommand($f,['action'=>'create_profile','name'=>$name,'capabilities'=>$caps])['profile_ids'][0];}
 protected function effective(User $u,int $org,string $cap='employee.view'):?object{return LaborControl::authority($u,$org,$cap);}

}
