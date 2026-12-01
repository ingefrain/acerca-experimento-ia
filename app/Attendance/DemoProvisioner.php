<?php
namespace App\Attendance;

use App\Identity\{EmployeeNumbers,EmployeeInvitations};
use App\Models\{Organization,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Fictional, identifiable scenario; calls the same domain services as HTTP. */
final class DemoProvisioner
{
    public function renewInvitation(array $m): array
    {
        DemoEnvironment::validate($m); DemoEnvironment::offline();
        $org=Organization::withoutGlobalScope('tenant')->where('slug','demo-horizonte-'.$m['id'])->firstOrFail();
        DemoEnvironment::flags([$org->id]);
        $event=DB::table('labor_control_events')->where('organization_id',$org->id)->where('action','demo.provisioned')->first();
        if (!$event) throw new RuntimeException('Escenario sin manifiesto de datos.');
        $data=json_decode($event->detail,true,flags:JSON_THROW_ON_ERROR);
        $identifier=DB::table('employee_access_identifiers')->where('organization_id',$org->id)->where('id',$data['people'][1]['identifier'])->first();
        if (!$identifier || $identifier->user_id!==null) throw new RuntimeException('La cuenta ya fue activada; no se reemplaza su identidad.');
        $admin=User::where('username',$data['admin'])->firstOrFail();
        [$inv,$token]=app(EmployeeInvitations::class)->issue($admin,$org->id,$identifier->id,'qr',null);
        return $data+['invitation'=>['id'=>$inv->id,'token'=>$token,'expires_at'=>$inv->expires_at->toIso8601String()],'existing'=>true];
    }

    public function provision(array $m): array
    {
        DemoEnvironment::validate($m);
        DemoEnvironment::offline();
        return DB::transaction(function () use ($m) {
            $slug='demo-horizonte-'.$m['id'];
            $existing=Organization::withoutGlobalScope('tenant')->where('slug',$slug)->lockForUpdate()->first();
            if ($existing) {
                $event=DB::table('labor_control_events')->where('organization_id',$existing->id)->where('action','demo.provisioned')->first();
                if (!$event) throw new RuntimeException('Escenario incompleto; no se sobrescribirá.');
                return json_decode($event->detail,true,flags:JSON_THROW_ON_ERROR)+['existing'=>true];
            }
            $org=Organization::create(['name'=>'Constructora Horizonte · Ficticia','slug'=>$slug]);
            $org->forceFill(['employee_login_code'=>'HZ'.strtoupper(substr($m['id'],0,6))])->save();
            DemoEnvironment::flags([$org->id]);
            $make=function(string $name,string $username)use($m):User {
                $u=new User(['name'=>$name.' · Ficticio','password'=>$m['password']]);
                $u->forceFill(['username'=>$username.'.'.$m['id'],'email'=>null,'auth_identity_mode'=>'personal',
                    'credential_version'=>1,'activation_pending'=>false,'welcome_seen_at'=>now()])->save();
                return $u;
            };
            $operator=$make('Operador de incorporación','operador');
            $admin=$make('Administrador laboral','administrador');
            $resident=$make('Residente Obra Norte','residente');
            $org->users()->attach($admin,['role'=>'organization_admin','is_active'=>true]);
            DB::table('labor_onboarding_operators')->insert(['organization_id'=>$org->id,'user_id'=>$operator->id,'expires_at'=>now()->addDays(7)]);
            $caps=[];
            foreach(LaborControl::CAPS as $cap) $caps[$cap]=app(LaborAuthorities::class)->grant($operator,$org->id,[
                'user_id'=>$admin->id,'capability'=>$cap,'expires_at'=>now()->addDays(7)->toIso8601String(),
                'verified_reference'=>'Escenario sintético '.$m['id'].'; no acredita identidad real']);
            $command=function(string $op,array $data=[],?int $id=null,?User $u=null)use($admin,$org) {
                return app(LaborDomain::class)->execute($u??$admin,$org->id,$op,$data+['command_id'=>(string)Str::uuid()],$id)[0]['subject'];
            };
            $employer=$command('employer.create',['legal_name'=>'Patronal Horizonte de Demostración','effective_on'=>'2025-01-01']);
            $centers=app(LaborCenters::class);$works=[];$plates=[];
            foreach(['Obra Norte','Obra Sur'] as $name) {
                $center=$centers->create($admin,$org->id,['employer_entity_id'=>$employer,'kind'=>'work','name'=>$name.' · Ficticia']);
                $works[]=$center;
                foreach(['Acceso principal','Acceso de personal'] as $label) {
                    $point=$centers->point($admin,$org->id,$center,$label);
                    $plate=$centers->plate($admin,$org->id,$point);
                    $plates[]=['center'=>$center,'point'=>$point,'public_id'=>$plate->public_id];
                }
            }
            $people=[];$invitation=null;
            foreach(['Trabajador de revisión','Trabajador invitado','Trabajador sin cuenta'] as $n=>$name) {
                $employee=$command('employee.create',['display_name'=>$name.' · Ficticio','number_mode'=>'automatic']);
                $e=DB::table('employees')->find($employee);
                $period=$command('employment.create',['revision'=>$e->revision,'employer_entity_id'=>$employer,'starts_on'=>'2025-01-01','calendar_timezone'=>'America/Mexico_City'],$employee);
                $centers->policy($admin,$org->id,$period,'specific');
                $centers->assign($admin,$org->id,$period,$works[0],'2025-01-01');
                $person=['employee'=>$employee,'period'=>$period,'identifier'=>$e->identifier_id];
                if($n<2) {
                    [$inv,$token]=app(EmployeeInvitations::class)->issue($admin,$org->id,$e->identifier_id,'qr',null);
                    if($n===0) {
                        $u=app(EmployeeInvitations::class)->consume($token,null,['name'=>$name.' · Ficticio','username'=>'trabajador.'.$m['id'],'password'=>$m['password']]);
                        $i=DB::table('employee_access_identifiers')->find($e->identifier_id);
                        $g=DB::table('employee_access_grants')->where('organization_id',$org->id)->where('user_id',$u->id)->first();
                        $e=DB::table('employees')->find($employee);
                        $link=$command('account.propose',['revision'=>$e->revision,'identifier_revision'=>$i->revision,'grant_revision'=>$g->revision,'verification_method'=>'in_person'],$employee);
                        $l=DB::table('employee_account_links')->find($link);
                        $command('own.accept',['revision'=>$l->revision,'current_password'=>$m['password']],$link,$u);
                        $person+=['user'=>$u->id,'username'=>$u->username,'link'=>$link];
                    } else $invitation=['id'=>$inv->id,'token'=>$token,'expires_at'=>$inv->expires_at->toIso8601String()];
                }
                $people[]=$person;
            }
            app(LaborAuthorities::class)->grant($admin,$org->id,['user_id'=>$resident->id,'capability'=>'binding.manage',
                'parent_id'=>$caps['binding.manage'],'employer_entity_id'=>$employer,'center_id'=>$works[0],
                'expires_at'=>now()->addDays(6)->toIso8601String(),'verified_reference'=>'Residente ficticio; sólo Obra Norte']);
            app(LaborPrivacy::class)->save($admin,$org->id,$employer,['revision'=>0,'title'=>'Aviso ficticio de revisión',
                'text'=>"# Documento ficticio\nSólo sirve para probar recepción y versiones. No es un aviso jurídico real ni autoriza un piloto con personas reales.",
                'effective_at'=>now()->subMinute()->toIso8601String()]);
            // Separate synthetic browser: initial entry/exit plus an incident. No cookie is exported.
            $u=User::findOrFail($people[0]['user']);$binding=app(LaborBinding::class);
            $request=$binding->request($u,$org->id,['employment_id'=>$people[0]['period'],'center_id'=>$works[0],'browser_label'=>'Semilla ficticia','confirm'=>true]);
            $binding->decide($resident,$org->id,$request['request_id'],true);
            $credential=$binding->consume($u,$org->id,$request['request_id'],$request['nonce']);
            $assignment=LaborCenters::publicPlate($plates[0]['public_id'])[1];
            foreach(['entry','exit','exit'] as $kind) app(LaborAttendance::class)->mark($org->id,$credential['secret'],[
                'context'=>LaborAttendance::context($org->id,$people[0]['employee'],$people[0]['link']),
                'command_id'=>(string)Str::uuid(),'employment_id'=>$people[0]['period'],'plate'=>$plates[0]['public_id'],
                'plate_assignment_id'=>$assignment->id,'kind'=>$kind]);
            $binding->revoke($u,$org->id,$credential['id']);
            $result=['id'=>$m['id'],'organization'=>$org->id,'employer'=>$employer,'works'=>$works,'plates'=>$plates,'people'=>$people,
                'admin'=>$admin->username,'resident'=>$resident->username];
            LaborControl::audit($org->id,$operator->id,'demo.provisioned',$org->id,$result);
            // The raw invitation is private output only; it is never included in the audit event.
            return $result+['invitation'=>$invitation,'existing'=>false];
        },3);
    }
}
