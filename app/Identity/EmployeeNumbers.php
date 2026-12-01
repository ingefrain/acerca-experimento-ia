<?php

namespace App\Identity;

use App\Models\EmployeeAccessIdentifier;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployeeNumbers
{
    public function companyCode(User $actor, int $orgId, string $code): void
    {
        $code = CompanyCode::normalized($code);
        IdentitySupport::transaction(function () use ($actor,$orgId,$code) {
            $org = Organization::withoutGlobalScope('tenant')->whereKey($orgId)->lockForUpdate()->firstOrFail();
            IdentitySupport::manager($actor,$org);
            if ($org->employee_login_code && $org->employee_login_code !== $code) throw ValidationException::withMessages(['company_code'=>'El código ya asignado se conserva.']);
            if (Organization::withoutGlobalScope('tenant')->where('employee_login_code',$code)->where('id','<>',$orgId)->exists()) throw ValidationException::withMessages(['company_code'=>'El código no está disponible.']);
            $org->forceFill(['employee_login_code'=>$code])->save();
            IdentitySupport::audit('company_code_assigned',null,$actor->id,$orgId);
        },3);
    }

    public function reserve(User $actor, int $orgId, ?string $manual = null): EmployeeAccessIdentifier
    {
        return IdentitySupport::transaction(function () use ($actor,$orgId,$manual) {
            $org = Organization::withoutGlobalScope('tenant')->whereKey($orgId)->lockForUpdate()->firstOrFail();
            IdentitySupport::manager($actor,$org);
            $number = filled($manual) ? strtoupper(trim($manual)) : $this->next($orgId);
            if (! preg_match('/\A[A-Z0-9][A-Z0-9-]{0,31}\z/', $number)) throw ValidationException::withMessages(['employee_number'=>'El número admite hasta 32 letras, números o guiones; se conservan los ceros.']);
            if (EmployeeAccessIdentifier::where('organization_id',$orgId)->where('employee_number',$number)->exists()) throw ValidationException::withMessages(['employee_number'=>'El número ya está reservado o asignado; consulta su registro.']);
            $identifier = new EmployeeAccessIdentifier;
            $identifier->forceFill(['organization_id'=>$orgId,'employee_number'=>$number,'status'=>'reserved','revision'=>1,'created_by'=>$actor->id])->save();
            IdentitySupport::audit('employee_number_reserved',null,$actor->id,$orgId);
            return $identifier;
        },3);
    }

    private function next(int $orgId): string
    {
        // Organization lock serializes manual and automatic reservations, including historical numbers.
        // Decimal strings avoid integer overflow and preserve manually entered leading zeros.
        $max = '0';
        foreach (EmployeeAccessIdentifier::where('organization_id',$orgId)->pluck('employee_number') as $number) {
            if (! ctype_digit($number)) continue;
            $number = ltrim($number,'0') ?: '0';
            if (strlen($number)>strlen($max) || (strlen($number)===strlen($max) && strcmp($number,$max)>0)) $max=$number;
        }
        $digits = str_split($max); $carry=1;
        for ($i=count($digits)-1;$i>=0 && $carry;$i--) { $n=(int)$digits[$i]+1; $digits[$i]=(string)($n%10); $carry=intdiv($n,10); }
        if ($carry) array_unshift($digits,'1');
        $next = str_pad(implode('',$digits),3,'0',STR_PAD_LEFT);
        if (strlen($next)>32) throw ValidationException::withMessages(['employee_number'=>'No quedan números consecutivos disponibles; utiliza un identificador manual válido.']);
        return $next;
    }
}
