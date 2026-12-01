<?php

namespace Tests\Concerns;

use App\Identity\EmployeeInvitations;
use App\Identity\EmployeeNumbers;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

trait CreatesEmployeeIdentity
{
    use CreatesEmployeeAccess;

    protected function identityFixtures(): void
    {
        $this->employeeFixtures();
        config(['identity.enabled'=>true,'notifications.email_enabled'=>true,'notifications.queue_connection'=>'database','mail.default'=>'array']);
        Mail::fake(); Queue::fake();
        $this->employerA->forceFill(['employee_login_code'=>'HRZ'])->save();
        $this->employerB->forceFill(['employee_login_code'=>'VLL'])->save();
        $this->employerB->users()->attach($this->responsible,['role'=>'organization_admin','is_active'=>true]);
        DB::table('employee_access_managers')->insert(['organization_id'=>$this->employerB->id,'user_id'=>$this->responsible->id,
            'authorized_by'=>$this->responsible->id,'authorized_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
    }
    protected function invitation(?Organization $org = null, ?string $number = null, string $channel = 'qr', ?string $email = null): array
    {
        $org ??= $this->employerA;
        $id=app(EmployeeNumbers::class)->reserve($this->responsible,$org->id,$number);
        return [...app(EmployeeInvitations::class)->issue($this->responsible,$org->id,$id->id,$channel,$email),$id];
    }
    protected function newIdentity(?Organization $org = null, string $username = 'ficticia', ?string $number = null): User
    {
        [, $token]=$this->invitation($org,$number);
        return app(EmployeeInvitations::class)->consume($token,null,['name'=>'Persona ficticia '.$username,'username'=>$username,'password'=>'IdentityPassword2026']);
    }
    protected function ownIdentity(User $user): static
    {
        $user=$user->fresh();
        return $this->actingAs($user)->withSession(['credential_version'=>(int)$user->credential_version,'password_hash_web'=>$user->password]);
    }
    protected function latestMailJob(): \App\Jobs\SendIdentityMail
    {
        return Queue::pushed(\App\Jobs\SendIdentityMail::class)->last();
    }
    protected function mailToken(\App\Jobs\SendIdentityMail $job): string
    {
        return (new \ReflectionProperty($job,'token'))->getValue($job);
    }
}
