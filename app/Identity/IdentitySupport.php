<?php

namespace App\Identity;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class IdentitySupport
{
    public static function transaction(\Closure $callback, int $attempts = 3): mixed
    {
        try { return DB::transaction($callback,$attempts); }
        catch (\Illuminate\Database\QueryException $error) {
            if (in_array($error->errorInfo[0] ?? '',['23505','23000'],true)) {
                throw ValidationException::withMessages(['identity'=>'La operación no pudo completarse con esos datos. Revisa el estado actual e intenta de nuevo.']);
            }
            throw $error;
        }
    }
    public static function enabled(): bool { return \App\Attendance\LaborRuntime::allowed() && config('identity.enabled', false); }
    public static function installed(): bool { return Schema::hasColumn('users', 'username'); }
    public static function password(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
    }
    public static function username(string $value): string
    {
        $value = strtolower(trim($value));
        if (! preg_match('/\A[a-z][a-z0-9._-]{2,31}\z/', $value) || in_array($value, ['admin','root','acerca','support','soporte','system','login','api'], true)) {
            throw ValidationException::withMessages(['username' => 'Usa de 3 a 32 letras, números, puntos, guiones o guiones bajos, comenzando por una letra; el nombre debe estar disponible.']);
        }
        return $value;
    }
    public static function email(string $value): string { return mb_strtolower(trim($value), 'UTF-8'); }
    public static function manager(User $actor, Organization $org): void
    {
        abort_unless(self::enabled(), 404);
        $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
        DB::table('organization_user')->where('organization_id',$org->id)->where('user_id',$actor->id)->lockForUpdate()->first();
        DB::table('employee_access_managers')->where('organization_id',$org->id)->where('user_id',$actor->id)->lockForUpdate()->first();
        abort_unless(app(\App\Attendance\EmployeeAccess::class)->canManage($actor,$org),403);
    }
    public static function audit(string $action, ?int $user, ?int $actor, ?int $org = null, ?int $case = null, ?int $challenge = null, ?int $invitation = null): void
    {
        DB::table('account_security_events')->insert(['action'=>$action,'user_id'=>$user,'actor_user_id'=>$actor,
            'organization_id'=>$org,'case_id'=>$case,'challenge_id'=>$challenge,'invitation_id'=>$invitation,'result'=>'confirmed','created_at'=>now()]);
    }
    public static function active(User $user): void { abort_unless($user->is_active && ! $user->activation_pending,403); }
}
