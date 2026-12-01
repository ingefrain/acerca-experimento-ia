<?php

namespace App\Jobs;

use App\Identity\EmployeeInvitations;
use App\Models\EmployeeAccessInvitation;
use App\Models\IdentityChallenge;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Mail;

class SendIdentityMail implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, Queueable;
    public int $tries=1;
    public int $timeout=20;
    public function __construct(private string $kind, private int $record, private string $token) {}
    public static function enqueue(string $kind, int $record, string $token): void
    {
        \Illuminate\Support\Facades\DB::afterCommit(function () use ($kind,$record,$token) {
            try {
                if (! app(\App\Services\NotificationDispatcher::class)->canDeliverEmail()) throw new \RuntimeException('Transport disabled.');
                self::dispatch($kind,$record,$token)->onConnection(config('notifications.queue_connection'))->onQueue(config('notifications.queue'));
            } catch (\Throwable) {
                if ($kind==='invitation') EmployeeAccessInvitation::whereKey($record)->where('status','pending')->update(['delivery_status'=>'failed']);
                else IdentityChallenge::whereKey($record)->whereNull('used_at')->update(['revoked_at'=>now()]);
            }
        });
    }
    public function handle(): void
    {
        $inv=$this->kind==='invitation' ? app(EmployeeInvitations::class)->inspect($this->token) : null;
        $challenge=$this->kind==='challenge' ? IdentityChallenge::find($this->record) : null;
        if ($this->kind==='invitation' && (! $inv || $inv->id!==$this->record)) return;
        if ($inv?->delivery_status==='provider_accepted') return;
        if ($challenge && ($challenge->used_at || $challenge->revoked_at || ! $challenge->expires_at->isFuture()
            || ! hash_equals($challenge->token_hash,hash('sha256',$this->token)))) return;
        if (! $inv && ! $challenge) return;
        if ($challenge) {
            $user=\App\Models\User::find($challenge->user_id);
            if (! $user || ! $user->is_active || $user->activation_pending || $user->credential_version!==$challenge->credential_version) return;
        }
        try {
            if (! app(\App\Services\NotificationDispatcher::class)->canDeliverEmail()) throw new \RuntimeException('Transport disabled.');
            $url=$inv ? route('identity.invitation.show',$this->token) : route('identity.challenge.show',$this->token);
            $destination=$inv ? $inv->recipient : $challenge->destination;
            if (! $destination) return;
            Mail::to($destination)->send(new \App\Mail\IdentityMail($url,$inv ? 'Invitación personal' : ($challenge->purpose==='verify_email' ? 'Verificar correo personal' : 'Recuperar acceso')));
            if ($inv) EmployeeAccessInvitation::whereKey($inv->id)->where('status','pending')->update(['delivery_status'=>'provider_accepted','sent_at'=>now()]);
        } catch (\Throwable) {
            if ($inv) EmployeeAccessInvitation::whereKey($inv->id)->where('status','pending')->update(['delivery_status'=>'failed']);
            if ($challenge) IdentityChallenge::whereKey($challenge->id)->whereNull('used_at')->update(['revoked_at'=>now()]);
            // Do not log exception text: a transport may include the destination or token.
            \Illuminate\Support\Facades\Log::warning('identity.delivery_failed',['kind'=>$this->kind,'record'=>$this->record]);
        }
    }
}
