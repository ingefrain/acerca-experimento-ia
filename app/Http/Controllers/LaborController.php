<?php

namespace App\Http\Controllers;

use App\Attendance\{EmployeeContext,LaborDomain,LaborPolicy};
use App\Tenancy\OrganizationContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LaborController extends Controller
{
    private function viewData(Request $request, OrganizationContext $context, string $cap): array
    {
        $organization=$context->organization;
        abort_unless(app(LaborPolicy::class)->allows($request->user(),$organization,$cap),403);
        return ['organization'=>$organization,'can'=>fn(string $c)=>app(LaborPolicy::class)->allows($request->user(),$organization,$c)];
    }
    private function row(string $table,int $org,int $id): object
    {
        $row=DB::table($table)->where('organization_id',$org)->where('id',$id)->first(); abort_unless($row,404); return $row;
    }
    private function employersFor(int $org)
    {
        return DB::table('employer_entities')->where('organization_id',$org)->orderBy('id')->get()->map(function($e) use ($org) {
            $e->legal_name=DB::table('employer_identity_versions')->where('organization_id',$org)->where('employer_entity_id',$e->id)
                ->where('effective_on','<=',now()->format('Y-m-d'))->orderByDesc('effective_on')->orderByDesc('version')->value('legal_name')??'Identidad programada';
            return $e;
        });
    }
    public function index(Request $r,OrganizationContext $context)
    {
        if(!app(LaborPolicy::class)->allows($r->user(),$context->organization,'employee.view')) return redirect()->route('admin.labor.employers');
        $data=$this->viewData($r,$context,'employee.view');
        $search=mb_substr(trim((string)$r->query('q','')),0,160);
        $employees=DB::table('employees as e')->join('employee_access_identifiers as i',fn($j)=>$j->on('i.id','=','e.identifier_id')->on('i.organization_id','=','e.organization_id'))
            ->where('e.organization_id',$context->id())->when($search!=='',fn($q)=>$q->where(fn($q)=>$q->where('e.display_name','like','%'.$search.'%')->orWhere('i.employee_number',$search)))
            ->when(in_array($r->query('status'),['open','archived'],true),fn($q)=>$q->where('e.status',$r->query('status')))
            ->when($r->filled('employer'),fn($q)=>$q->whereExists(fn($q)=>$q->selectRaw('1')->from('employments as p')->whereColumn('p.employee_id','e.id')->whereColumn('p.organization_id','e.organization_id')->where('p.employer_entity_id',(int)$r->query('employer'))->where('p.status','confirmed')))
            ->select('e.id','e.display_name','e.status','i.employee_number')->orderBy('e.display_name')->orderBy('e.id')->paginate(20)->withQueryString();
        $reservations=DB::table('employee_access_identifiers as i')->where('i.organization_id',$context->id())->whereIn('i.status',['reserved','linked'])
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('employees as e')->whereColumn('e.organization_id','i.organization_id')->whereColumn('e.identifier_id','i.id'))
            ->orderBy('i.employee_number')->limit(100)->pluck('employee_number','id');
        $employers=($data['can'])('employer.view')?$this->employersFor($context->id()):collect();
        $scheduleOptions=$this->scheduleOptions($r,$context->id());
        $scheduleCatalog=DB::table('labor_schedule_versions')->where('organization_id',$context->id())->whereIn('id',array_keys($scheduleOptions))->get(['id','calendar_timezone'])->keyBy('id');
        foreach($employees as $person){$person->periods=$this->periods($context->id(),$person->id,($data['can'])('history.view'));foreach($person->periods as $period){$period->schedule_name='Sin asignar';if(\App\Attendance\Schedules\ScheduleAccess::allows($r->user(),$context->id(),'schedules.view',$period)){$today=CarbonImmutable::now($period->calendar_timezone)->toDateString();$period->schedule_name=DB::table('labor_schedule_assignments as a')->join('labor_schedule_versions as v',fn($j)=>$j->on('v.id','=','a.version_id')->on('v.organization_id','=','a.organization_id'))->leftJoin('labor_schedule_templates as t',fn($j)=>$j->on('t.id','=','v.template_id')->on('t.organization_id','=','v.organization_id'))->where('a.organization_id',$context->id())->where('a.employment_id',$period->id)->whereNull('a.superseded_at')->where('a.valid_from','<=',$today)->where(fn($q)=>$q->whereNull('a.valid_until')->orWhere('a.valid_until','>',$today))->orderByDesc('a.layer')->value('t.name')??'Sin asignar';}else $period->schedule_name='Fuera de alcance';}}
        return view('labor.index',$data+compact('employees','search','reservations','employers','scheduleOptions','scheduleCatalog'));

    }
    public function employers(Request $r,OrganizationContext $context)
    {
        return view('labor.employers',$this->viewData($r,$context,'employer.view')+['employers'=>$this->employersFor($context->id())]);
    }
    public function employer(Request $r,OrganizationContext $context,int $target)
    {
        $data=$this->viewData($r,$context,'employer.view'); $employer=$this->row('employer_entities',$context->id(),$target);
        $query=DB::table('employer_identity_versions')->where('organization_id',$context->id())->where('employer_entity_id',$target)->orderByDesc('version');
        $versions=($data['can'])('history.view')?$query->get():$query->where('effective_on','<=',now()->format('Y-m-d'))->reorder()->orderByDesc('effective_on')->orderByDesc('version')->limit(1)->get();
        return view('labor.employer',$data+compact('employer','versions'));
    }
    private function periods(int $org,int $employee,bool $history)
    {
        return DB::table('employments as p')->join('employer_identity_versions as v',fn($j)=>$j->on('v.id','=','p.hire_identity_version_id')->on('v.organization_id','=','p.organization_id'))
            ->where('p.organization_id',$org)->where('p.employee_id',$employee)->select('p.*','v.legal_name')->orderByDesc('p.starts_on')->get()->filter(function($p) use($history) {
                $today=CarbonImmutable::now($p->calendar_timezone)->format('Y-m-d');
                $p->effective_status=$p->status==='cancelled'?'Cancelada':($p->starts_on>$today?'Programada':($p->ends_on && $p->ends_on<$today?'Finalizada':'Vigente'));
                return $history || in_array($p->effective_status,['Vigente','Programada']);
            });
    }
    public function employee(Request $r,OrganizationContext $context,int $target)
    {
        $data=$this->viewData($r,$context,'employee.view'); $org=$context->id();
        $employee=$this->row('employees',$org,$target); $identifier=$this->row('employee_access_identifiers',$org,$employee->identifier_id);
        $grant=$identifier->user_id?DB::table('employee_access_grants')->where('organization_id',$org)->where('user_id',$identifier->user_id)->first():null;
        $links=DB::table('employee_account_links')->where('organization_id',$org)->where('employee_id',$target)->whereIn('status',['pending','accepted'])->get();
        $periods=$this->periods($org,$target,($data['can'])('history.view'));
        $employers=($data['can'])('employer.view')?$this->employersFor($org):collect();
        $scheduleOptions=$this->scheduleOptions($r,$org);
        return view('labor.employee',$data+compact('employee','identifier','grant','links','periods','employers','scheduleOptions'));
    }
    private function scheduleOptions(Request $r,int $org):array
    {
        if(!\App\Attendance\Schedules\ScheduleAccess::allows($r->user(),$org,'schedules.assign'))return [];
        return DB::table('labor_schedule_templates as t')->join('labor_schedule_versions as v',fn($j)=>$j->on('v.template_id','=','t.id')->on('v.organization_id','=','t.organization_id'))->where('t.organization_id',$org)->whereNull('t.archived_at')->whereNotNull('v.sealed_at')->orderByDesc('v.version')->get(['v.id','v.template_id','t.name'])->unique('template_id')->pluck('name','id')->all();
    }
    public function history(Request $r,OrganizationContext $context,int $target)
    {
        $data=$this->viewData($r,$context,'employee.view'); abort_unless(($data['can'])('history.view'),403);
        $employee=$this->row('employees',$context->id(),$target);
        $periods=$this->periods($context->id(),$target,true);
        $links=DB::table('employee_account_links')->where('organization_id',$context->id())->where('employee_id',$target)->pluck('id');
        $events=DB::table('labor_domain_events')->where('organization_id',$context->id())->where(fn($q)=>$q->where('employee_id',$target)
            ->orWhereIn('employment_id',$periods->pluck('id'))->orWhereIn('account_link_id',$links))->orderByDesc('id')->paginate(30);
        return view('labor.history',$data+compact('employee','periods','events'));
    }
    public function mutate(Request $r,OrganizationContext $context,LaborDomain $domain)
    {
        $target=$r->route('target') ? (int)$r->route('target') : null;
        abort_unless((int)$r->input('context_id')===$context->id(),409,'El contexto cambió. Abre de nuevo el formulario.');
        $data=$r->except(['_token','_method','context_id']);
        if(in_array($r->route('operation'),['employee.create','employment.create'],true)&&$r->filled('calendar_timezone')){$r->validate(['calendar_timezone'=>'string|timezone']);\App\Attendance\LaborTimezones::validateSelection($context->id(),$r->input('calendar_timezone'));}
        $result=$domain->execute($r->user(),$context->id(),$r->route('operation'),$data,$target);
        if($r->expectsJson())return response()->json(['confirmed'=>true,'message'=>'Cambio laboral registrado.','result'=>$result,'redirect'=>str_starts_with($r->route('operation'),'employer.')?route('admin.labor.employers'):($r->route('operation')==='employee.edit'?route('admin.labor.employee',$target):route('admin.labor.index'))]);
        return redirect()->route(str_starts_with($r->route('operation'),'employer.')?'admin.labor.employers':'admin.labor.index')->with('status','Cambio laboral registrado.');
    }
    public function personal(Request $r,EmployeeContext $context)
    {
        $grant=$context->grant; app(LaborPolicy::class)->ownGrant($r->user(),$grant->organization_id); $org=$grant->organization_id;
        $links=DB::table('employee_account_links as l')->join('employee_access_identifiers as i',fn($j)=>$j->on('i.id','=','l.identifier_id')->on('i.organization_id','=','l.organization_id')->on('i.user_id','=','l.user_id'))
            ->where('l.organization_id',$org)->where('l.user_id',$r->user()->id)->where('i.status','linked')->whereIn('l.status',config('attendance.portal_enabled',false) === true ? ['pending','accepted','revoked'] : ['pending','accepted'])
            ->select('l.*','i.employee_number')->get();
        $accepted=$links->firstWhere('status','accepted');
        $employee=$accepted?$this->row('employees',$org,$accepted->employee_id):null;
        $periods=$employee?$this->periods($org,$employee->id,true):collect();
        return view('labor.personal',compact('grant','links','employee','periods'));
    }
    public function ownMutate(Request $r,EmployeeContext $context,LaborDomain $domain,int $target)
    {
        abort_unless((int)$r->input('context_id')===$context->grant->organization_id,409);
        $domain->execute($r->user(),$context->grant->organization_id,$r->route('operation'),$r->except(['_token','_method','context_id']),$target);
        return redirect()->route('employee.labor')->with('status','Solicitud registrada.');
    }
}
