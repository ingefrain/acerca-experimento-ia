<?php

namespace App\Attendance;

use App\Identity\EmployeeNumbers;
use App\Identity\IdentitySupport;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Organization-serialized labor commands. This service never changes a global credential or access grant. */
final class LaborDomain
{
    private const SUBJECTS=['employer_entities'=>'employer_entity_id','employees'=>'employee_id','employments'=>'employment_id',
        'employee_account_links'=>'account_link_id','labor_management_permissions'=>'permission_id'];
    public const OPERATIONS=[
        'employer.create'=>['employer.view','employer.manage'], 'employer.identity'=>['employer.view','employer.manage'],
        'employer.state'=>['employer.view','employer.manage'], 'employee.create'=>['employee.view','employee.create'],
        'employee.edit'=>['employee.view','employee.edit'], 'employment.create'=>['employee.view','employer.view','employment.create'],
        'employment.end'=>['employee.view','employment.end'], 'employment.cancel'=>['employee.view','employment.end'],
        'employment.dates'=>['employee.view','employment.edit'], 'employment.rehire'=>['employee.view','employer.view','employment.rehire'],
        'employment.transfer'=>['employee.view','employer.view','employment.end','employment.create'],
        'account.propose'=>['employee.view','account.link'], 'account.revoke'=>['employee.view','account.link'],
        'own.accept'=>[], 'own.reject'=>[], 'own.revoke'=>[],
    ];
    private int $org;
    private User $actor;
    private string $command;
    private string $digest;
    private int $eventIndex=0;
    private array $result=[];

    public function execute(User $actor, int $org, string $operation, array $input, ?int $target=null): array
    {
        abort_unless(LaborPolicy::enabled() && EmployeeAccessFeature::allows($org),404);
        abort_unless(array_key_exists($operation,self::OPERATIONS),404);
        $data=$this->validate($operation,$input);
        $canonical=$data; unset($canonical['current_password']); ksort($canonical);
        $digest=hash('sha256',json_encode([$operation,$target,$canonical],JSON_THROW_ON_ERROR));
        return IdentitySupport::transaction(function () use ($actor,$org,$operation,$data,$target,$digest) {
            $organization=Organization::withoutGlobalScope('tenant')->whereKey($org)->lockForUpdate()->firstOrFail();
            $this->org=$org; $this->actor=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $this->command=$data['command_id']; $this->digest=$digest; $this->eventIndex=0; $this->result=[];
            abort_unless($organization->is_active && $this->actor->is_active && ! $this->actor->activation_pending,403);
            if (str_starts_with($operation,'own.')) {
                app(LaborPolicy::class)->ownGrant($this->actor,$org);
                IdentitySupport::password($this->actor,$data['current_password']);
                abort_unless($this->row('employee_account_links',$target)->user_id===$this->actor->id,404);
            } else {
                $this->lockAuthority($this->actor->id);
                foreach(self::OPERATIONS[$operation] as $cap) $this->require($cap);
                if ($operation==='employment.dates' && array_key_exists('ends_on',$data)) $this->require('employment.end');
            }
            $previous=DB::table('labor_domain_events')->where('organization_id',$org)->where('command_id',$this->command)->orderBy('event_index')->get();
            if ($previous->isNotEmpty()) {
                abort_unless($previous->every(fn($e)=>$e->actor_user_id===$this->actor->id && hash_equals($e->request_digest,$digest)),409);
                return $previous->map(fn($e)=>['id'=>$e->id,'action'=>$e->action,'subject'=>self::eventSubject($e),'revision'=>$e->subject_revision])->all();
            }
            match($operation) {
                'employer.create'=>$this->employerCreate($data), 'employer.identity'=>$this->employerIdentity($target,$data),
                'employer.state'=>$this->employerState($target,$data), 'employee.create'=>$this->employeeCreate($data),
                'employee.edit'=>$this->employeeEdit($target,$data), 'employment.create'=>$this->employmentCreate($target,$data),
                'employment.end'=>$this->employmentEnd($target,$data), 'employment.cancel'=>$this->employmentCancel($target,$data),
                'employment.dates'=>$this->employmentDates($target,$data), 'employment.rehire'=>$this->rehire($target,$data),
                'employment.transfer'=>$this->transfer($target,$data), 'account.propose'=>$this->propose($target,$data),
                'account.revoke'=>$this->closeLink($target,$data,'manager_revoked'),
                'own.accept'=>$this->accept($target,$data), 'own.reject'=>$this->closeLink($target,$data,'holder_rejected'),
                'own.revoke'=>$this->closeLink($target,$data,'holder_revoked'),
            };
            return $this->result;
        },3);
    }

    private function validate(string $op,array $input): array
    {
        $date=['date_format:Y-m-d']; $id=['integer','min:1'];
        $rules=['command_id'=>['required','uuid'],'note'=>['nullable','string','max:240']];
        if (! in_array($op,['employer.create','employee.create'])) $rules['revision']=['required',...$id];
        $rules+=match($op) {
            'employer.create'=>['legal_name'=>['required','string','max:200'],'effective_on'=>['required',...$date]],
            'employer.identity'=>['legal_name'=>['required','string','max:200'],'effective_on'=>['required',...$date],
                'change_kind'=>['required',Rule::in(['name_change','correction'])]],
            'employer.state'=>['status'=>['required',Rule::in(['active','archived'])]],
            'employee.create'=>['display_name'=>['required','string','max:160'],'number_mode'=>['required',Rule::in(['automatic','manual','reservation'])],
                'employee_number'=>['nullable','required_if:number_mode,manual','string','max:32'],
                'identifier_id'=>['nullable','required_if:number_mode,reservation',...$id],
                'employer_entity_id'=>['nullable',...$id],'starts_on'=>['required_with:employer_entity_id','nullable',...$date],
                'calendar_timezone'=>['required_with:employer_entity_id','nullable','timezone','max:64']],
            'employee.edit'=>['display_name'=>['required','string','max:160'],'status'=>['required',Rule::in(['open','archived'])]],
            'employment.create'=>['employer_entity_id'=>['required',...$id],'starts_on'=>['required',...$date],
                'calendar_timezone'=>['required','timezone','max:64'],'concurrency_reason'=>['nullable','string','max:240']],
            'employment.end'=>['ends_on'=>['required',...$date],'end_reason_code'=>['required',Rule::in(['period_end','other'])]],
            'employment.cancel'=>[],
            'employment.dates'=>['starts_on'=>['required',...$date],'ends_on'=>['nullable',...$date]],
            'employment.rehire'=>['starts_on'=>['required',...$date],'concurrency_reason'=>['nullable','string','max:240']],
            'employment.transfer'=>['ends_on'=>['required',...$date],'starts_on'=>['required',...$date],'employer_entity_id'=>['required',...$id]],
            'account.propose'=>['identifier_revision'=>['required',...$id],'grant_revision'=>['required',...$id],
                'verification_method'=>['required',Rule::in(['in_person','existing_labor_record'])]],
            'account.revoke'=>['close_reason'=>['required',Rule::in(['manager_revoked','identity_conflict'])]],
            default=>['current_password'=>['required','string','max:512']],
        };
        if(in_array($op,['employee.create','employment.create']))$rules+=['schedule_version_id'=>['nullable',...$id]];
        foreach(array_diff(array_keys($input),array_keys($rules)) as $key) throw ValidationException::withMessages([$key=>'Campo no permitido.']);
        foreach(['legal_name','display_name','note','concurrency_reason'] as $field) if(isset($input[$field])) $input[$field]=trim($input[$field]);
        $data=Validator::make($input,$rules)->validate();
        $data['command_id']=strtolower($data['command_id']);
        if (isset($data['number_mode'])) {
            if ($data['number_mode']!=='reservation' && !empty($data['identifier_id'])) $this->invalid('identifier_id','Elige un solo origen del número.');
            if ($data['number_mode']!=='manual' && !empty($data['employee_number'])) $this->invalid('employee_number','Elige un solo origen del número.');
        }
        return $data;
    }

    private function lockAuthority(int $user): void
    {
        DB::table('organization_user')->where('organization_id',$this->org)->where('user_id',$user)->lockForUpdate()->first();
        DB::table('employee_access_managers')->where('organization_id',$this->org)->where('user_id',$user)->lockForUpdate()->first();
        DB::table('labor_management_permissions')->where('organization_id',$this->org)->where('manager_user_id',$user)->orderBy('id')->lockForUpdate()->get();
    }
    private function require(string $cap): void
    {
        abort_unless(app(LaborPolicy::class)->allows($this->actor,Organization::withoutGlobalScope('tenant')->find($this->org),$cap),403);
    }
    private function row(string $table,?int $id): object
    {
        abort_unless(isset(self::SUBJECTS[$table]) || in_array($table,['employee_access_identifiers','employee_access_grants']),500);
        $row=DB::table($table)->where('organization_id',$this->org)->where('id',$id)->lockForUpdate()->first();
        abort_unless($row,404); return $row;
    }
    private function revision(object $row,array $data,string $key='revision'): void { abort_unless((int)$row->revision===(int)$data[$key],409,'El registro cambió. Actualiza antes de continuar.'); }
    private function invalid(string $key,string $message): never { throw ValidationException::withMessages([$key=>$message]); }
    private function today(object $period): string { return CarbonImmutable::now($period->calendar_timezone)->format('Y-m-d'); }

    private function save(string $table,?object $before,array $values,string $action,string $reason,?string $note=null): object
    {
        $stamp=['updated_at'=>now(),'updated_by'=>$this->actor->id,'revision'=>$before ? $before->revision+1 : 1];
        if ($before) { DB::table($table)->where('organization_id',$this->org)->where('id',$before->id)->update($values+$stamp); $id=$before->id; }
        else $id=DB::table($table)->insertGetId($values+$stamp+['organization_id'=>$this->org,'created_at'=>now(),'created_by'=>$this->actor->id]);
        $after=$this->row($table,$id);
        // These tables contain only the deliberately minimal labor schema, never credential/contact models.
        $event=DB::table('labor_domain_events')->insertGetId(['organization_id'=>$this->org,'actor_user_id'=>$this->actor->id,
            'created_at'=>now(),self::SUBJECTS[$table]=>$id,'subject_revision'=>$after->revision,'action'=>$action,
            'reason_code'=>$reason,'note'=>$note,'command_id'=>$this->command,'event_index'=>$this->eventIndex++,
            'request_digest'=>$this->digest,'before_data'=>$before ? json_encode($before,JSON_THROW_ON_ERROR) : null,
            'after_data'=>json_encode($after,JSON_THROW_ON_ERROR)]);
        $this->result[]=['id'=>$event,'action'=>$action,'subject'=>$id,'revision'=>$after->revision];
        return $after;
    }
    public static function eventSubject(object $event): int
    {
        foreach(self::SUBJECTS as $field) if($event->$field!==null) return (int)$event->$field;
        throw new \LogicException('Untyped labor event.');
    }
    private function employerCreate(array $d): void
    {
        $e=$this->save('employer_entities',null,['status'=>'active'],'employer_created','initial_identity',$d['note']??null);
        $this->identity($e,$d,'initial');
    }
    private function identity(object $e,array $d,string $kind): void
    {
        $version=(int)DB::table('employer_identity_versions')->where('organization_id',$this->org)->where('employer_entity_id',$e->id)->max('version')+1;
        DB::table('employer_identity_versions')->insert(['organization_id'=>$this->org,'employer_entity_id'=>$e->id,'version'=>$version,
            'legal_name'=>$d['legal_name'],'effective_on'=>$d['effective_on'],'change_kind'=>$kind,
            'reason_code'=>match($kind){'initial'=>'initial_identity','name_change'=>'same_employer_rename',default=>'data_correction'},
            'note'=>$d['note']??null,'created_by'=>$this->actor->id,'created_at'=>now()]);
    }
    private function employerIdentity(int $id,array $d): void
    {
        $e=$this->row('employer_entities',$id); $this->revision($e,$d);
        $this->identity($e,$d,$d['change_kind']);
        $this->save('employer_entities',$e,[],'employer_identity_added',$d['change_kind'],$d['note']??null);
    }
    private function employerState(int $id,array $d): void
    {
        $e=$this->row('employer_entities',$id); $this->revision($e,$d);
        abort_if($e->status===$d['status'],409);
        if ($d['status']==='archived') $this->noOpenPeriods('employer_entity_id',$id);
        $this->save('employer_entities',$e,['status'=>$d['status'],'archived_at'=>$d['status']==='archived'?now():null],
            $d['status']==='archived'?'employer_archived':'employer_restored','padrón_state',$d['note']??null);
    }
    private function noOpenPeriods(string $field,int $id): void
    {
        foreach(DB::table('employments')->where('organization_id',$this->org)->where($field,$id)->where('status','confirmed')->get() as $p) {
            if (!$p->ends_on || $p->ends_on >= $this->today($p)) $this->invalid('status','Existen relaciones vigentes o programadas.');
        }
    }
    private function employeeCreate(array $d): void
    {
        if ($d['number_mode']==='reservation') $identifier=$this->row('employee_access_identifiers',(int)$d['identifier_id']);
        else $identifier=app(EmployeeNumbers::class)->reserve($this->actor,$this->org,$d['number_mode']==='manual'?$d['employee_number']:null);
        abort_if($identifier->status==='disabled',409,'Referencia deshabilitada: consulta su historia.');
        abort_if(DB::table('employees')->where('organization_id',$this->org)->where('identifier_id',$identifier->id)->exists(),409,'La reserva ya tiene expediente.');
        $e=$this->save('employees',null,['identifier_id'=>$identifier->id,'display_name'=>$d['display_name'],'status'=>'open'],
            'employee_created','identity_checked',$d['note']??null);
        if(!empty($d['schedule_version_id'])&&empty($d['employer_entity_id']))$this->invalid('schedule_version_id','Para asignar un horario, elige también una entidad patronal y el inicio de la relación.');
        if (!empty($d['employer_entity_id'])) {
            $this->require('employment.create'); $this->require('employer.view');
            $this->period($e,(int)$d['employer_entity_id'],$d['starts_on'],$d['calendar_timezone'],'hire',null,$d);
        }
    }
    private function employeeEdit(int $id,array $d): void
    {
        $e=$this->row('employees',$id); $this->revision($e,$d);
        if($d['status']==='archived') $this->noOpenPeriods('employee_id',$id);
        $action=$e->status===$d['status']?'employee_updated':($d['status']==='archived'?'employee_archived':'employee_restored');
        $this->save('employees',$e,['display_name'=>$d['display_name'],'status'=>$d['status'],'archived_at'=>$d['status']==='archived'?($e->archived_at??now()):null],$action,'data_correction',$d['note']??null);
    }
    private function identityAt(int $employer,string $date): int
    {
        $version=DB::table('employer_identity_versions')->where('organization_id',$this->org)->where('employer_entity_id',$employer)
            ->where('effective_on','<=',$date)->where('created_at','<=',now())->orderByDesc('effective_on')->orderByDesc('version')->value('id');
        if(!$version) $this->invalid('starts_on','No hay identidad patronal efectiva para esa fecha.');
        return (int)$version;
    }
    private function ranges(int $employee,int $employer,string $start,?string $end,array $d,?int $exclude=null): void
    {
        if($end && $end<$start) $this->invalid('ends_on','El fin no puede ser anterior al inicio.');
        $overlaps=DB::table('employments')->where('organization_id',$this->org)->where('employee_id',$employee)->where('status','confirmed')
            ->when($exclude,fn($q)=>$q->where('id','<>',$exclude))->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$start))
            ->when($end,fn($q)=>$q->where('starts_on','<=',$end))->get();
        if($overlaps->contains('employer_entity_id',$employer)) $this->invalid('starts_on','Los periodos de la misma entidad no pueden solaparse.');
        if($overlaps->isNotEmpty() && !filled($d['concurrency_reason']??null)) $this->invalid('concurrency_reason','Confirma el motivo de relaciones simultáneas con distintas entidades.');
    }
    private function period(object $employee,int $employer,string $start,string $zone,string $kind,?int $previous,array $d): object
    {
        $entity=$this->row('employer_entities',$employer); abort_unless($entity->status==='active' && $employee->status==='open',409);
        $this->ranges($employee->id,$employer,$start,null,$d);
        $period=$this->save('employments',null,['employee_id'=>$employee->id,'employer_entity_id'=>$employer,
            'hire_identity_version_id'=>$this->identityAt($employer,$start),'starts_on'=>$start,'calendar_timezone'=>$zone,
            'status'=>'confirmed','entry_kind'=>$kind,'predecessor_id'=>$previous,'concurrency_reason'=>$d['concurrency_reason']??null],
            'employment_started',$kind,$d['note']??null);
        if(!empty($d['schedule_version_id'])){
            $service=app(\App\Attendance\Schedules\LaborSchedules::class);
            $from=max($start,CarbonImmutable::now($zone)->addDay()->toDateString());
            $change=['command_id'=>$this->command,'action'=>'assign','version_id'=>(int)$d['schedule_version_id'],'employment_ids'=>[$period->id],'valid_from'=>$from,'reason'=>'Horario seleccionado al incorporar la relación laboral'];
            $preview=$service->preview($this->actor,$this->org,$change);$service->execute($this->actor,$this->org,$change,$preview['token']);
        }
        return $period;
    }
    private function employmentCreate(int $employee,array $d): void
    {
        $e=$this->row('employees',$employee); $this->revision($e,$d);
        // A previous period with this employer must use the explicit rehire command.
        if(DB::table('employments')->where('organization_id',$this->org)->where('employee_id',$employee)->where('employer_entity_id',$d['employer_entity_id'])->where('status','confirmed')->exists())
            $this->invalid('employer_entity_id','Usa Recontratar desde el periodo anterior.');
        $this->period($e,(int)$d['employer_entity_id'],$d['starts_on'],$d['calendar_timezone'],'hire',null,$d);
    }
    private function employmentEnd(int $id,array $d): void
    {
        $p=$this->row('employments',$id); $this->revision($p,$d); $this->endPeriod($p,$d['ends_on'],$d['end_reason_code'],$d);
    }
    private function endPeriod(object $p,string $end,string $reason,array $d): void
    {
        abort_unless($p->status==='confirmed' && !$p->ends_on,409);
        if($end<$p->starts_on) $this->invalid('ends_on','El fin no puede ser anterior al inicio.');
        $this->save('employments',$p,['ends_on'=>$end,'end_reason_code'=>$reason,'end_identity_version_id'=>$this->identityAt($p->employer_entity_id,$end)],
            'employment_ended',$reason,$d['note']??null);
    }
    private function employmentCancel(int $id,array $d): void
    {
        $p=$this->row('employments',$id); $this->revision($p,$d);
        abort_unless($p->status==='confirmed' && $p->starts_on>$this->today($p),409,'Sólo se cancelan relaciones que aún no comienzan.');
        abort_if(DB::table('employments')->where('organization_id',$this->org)->where('predecessor_id',$id)->exists(),409);
        $this->save('employments',$p,['status'=>'cancelled','cancelled_at'=>now(),'cancelled_by'=>$this->actor->id,'cancellation_reason'=>'scheduled_error'],
            'employment_cancelled','scheduled_error',$d['note']??null);
    }
    private function employmentDates(int $id,array $d): void
    {
        $p=$this->row('employments',$id); $this->revision($p,$d); abort_unless($p->status==='confirmed',409);
        $end=array_key_exists('ends_on',$d)?$d['ends_on']:$p->ends_on;
        if($end!==$p->ends_on) $this->require('employment.end');
        abort_if($p->ends_on && (!$end || ($p->ends_on<$this->today($p) && $end>$p->ends_on)),409,'No se reabre una relación finalizada.');
        abort_if(!$p->ends_on && $end,409,'Registra el fin mediante Baja.');
        if($p->predecessor_id) { $prev=$this->row('employments',$p->predecessor_id); abort_unless($prev->ends_on && $prev->ends_on<$d['starts_on'],409); }
        foreach(DB::table('employments')->where('organization_id',$this->org)->where('predecessor_id',$id)->get() as $next) abort_unless($end && $end<$next->starts_on,409);
        $this->ranges($p->employee_id,$p->employer_entity_id,$d['starts_on'],$end,['concurrency_reason'=>$p->concurrency_reason],$id);
        $this->save('employments',$p,['starts_on'=>$d['starts_on'],'ends_on'=>$end,
            'hire_identity_version_id'=>$this->identityAt($p->employer_entity_id,$d['starts_on']),
            'end_identity_version_id'=>$end?$this->identityAt($p->employer_entity_id,$end):null],
            'employment_dates_corrected','data_correction',$d['note']??null);
    }
    private function rehire(int $id,array $d): void
    {
        $p=$this->row('employments',$id); $this->revision($p,$d);
        abort_unless($p->status==='confirmed' && $p->ends_on && $p->ends_on<$this->today($p) && $p->ends_on<$d['starts_on'],409);
        $e=$this->row('employees',$p->employee_id);
        if($e->status==='archived') { $this->require('employee.edit'); $e=$this->save('employees',$e,['status'=>'open','archived_at'=>null],'employee_restored','rehire'); }
        $this->period($e,$p->employer_entity_id,$d['starts_on'],$p->calendar_timezone,'rehire',$id,$d);
    }
    private function transfer(int $id,array $d): void
    {
        $p=$this->row('employments',$id); $this->revision($p,$d);
        abort_if((int)$d['employer_entity_id']===$p->employer_entity_id,409);
        if(CarbonImmutable::parse($d['ends_on'])->addDay()->format('Y-m-d')!==$d['starts_on']) $this->invalid('starts_on','La transferencia secuencial inicia al día siguiente.');
        $this->endPeriod($p,$d['ends_on'],'employer_change',$d);
        $this->period($this->row('employees',$p->employee_id),(int)$d['employer_entity_id'],$d['starts_on'],$p->calendar_timezone,'employer_transfer',$id,$d);
    }
    private function propose(int $id,array $d): void
    {
        $employee=$this->row('employees',$id); $this->revision($employee,$d);
        $identifier=$this->row('employee_access_identifiers',$employee->identifier_id); $this->revision($identifier,$d,'identifier_revision');
        abort_unless($identifier->status==='linked' && $identifier->user_id && $identifier->user_id!==$this->actor->id,409,'Se requiere una referencia compatible y otro responsable para comprobar la identidad.');
        $user=User::whereKey($identifier->user_id)->lockForUpdate()->firstOrFail();
        $grant=app(LaborPolicy::class)->ownGrant($user,$this->org); $this->revision($grant,$d,'grant_revision');
        foreach(DB::table('employee_account_links')->where('organization_id',$this->org)->where('employee_id',$id)->where('status','pending')->lockForUpdate()->get() as $link) {
            if(CarbonImmutable::parse($link->expires_at)->isPast()) $this->save('employee_account_links',$link,['status'=>'revoked','closed_at'=>now(),'closed_by'=>$this->actor->id,'close_reason'=>'proposal_expired'],'account_link_revoked','proposal_expired');
        }
        abort_if(DB::table('employee_account_links')->where('organization_id',$this->org)->where('employee_id',$id)->whereIn('status',['pending','accepted'])->exists(),409);
        $this->save('employee_account_links',null,['employee_id'=>$id,'identifier_id'=>$identifier->id,'user_id'=>$user->id,'grant_id'=>$grant->id,
            'status'=>'pending','verified_by'=>$this->actor->id,'verified_at'=>now(),'verification_method'=>$d['verification_method'],
            'proposed_at'=>now(),'expires_at'=>now()->addDays(7)],'account_link_proposed','identity_checked',$d['note']??null);
    }
    private function accept(int $id,array $d): void
    {
        $link=$this->row('employee_account_links',$id); $this->revision($link,$d);
        abort_unless($link->status==='pending' && CarbonImmutable::parse($link->expires_at)->isFuture(),409);
        $checker=User::whereKey($link->verified_by)->lockForUpdate()->firstOrFail(); $this->lockAuthority($checker->id);
        abort_unless(app(LaborPolicy::class)->allows($checker,Organization::withoutGlobalScope('tenant')->find($this->org),'account.link'),403);
        $identifier=$this->row('employee_access_identifiers',$link->identifier_id);
        abort_unless($identifier->status==='linked' && $identifier->user_id===$this->actor->id,403);
        $grant=app(LaborPolicy::class)->ownGrant($this->actor,$this->org);
        abort_unless($grant->id===$link->grant_id,403);
        $this->save('employee_account_links',$link,['status'=>'accepted','accepted_at'=>now(),'accepted_grant_revision'=>$grant->revision],
            'account_link_accepted','holder_accepted');
    }
    private function closeLink(int $id,array $d,string $reason): void
    {
        $link=$this->row('employee_account_links',$id); $this->revision($link,$d);
        abort_unless(in_array($link->status,['pending','accepted']),409);
        if($reason==='holder_rejected') abort_unless($link->status==='pending',409);
        $reason=$d['close_reason']??$reason;
        $this->save('employee_account_links',$link,['status'=>$reason==='holder_rejected'?'rejected':'revoked',
            'closed_at'=>now(),'closed_by'=>$this->actor->id,'close_reason'=>$reason],
            $reason==='holder_rejected'?'account_link_rejected':'account_link_revoked',$reason,$d['note']??null);
    }
}
