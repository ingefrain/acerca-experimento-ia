<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class MenuPdfJob extends Model
{
    use BelongsToTenant;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $attributes = ['total_pages'=>0, 'completed_pages'=>0, 'current_page'=>0, 'attempts'=>0];

    public const ACTIVE = ['queued', 'processing', 'retry_wait'];

    protected function casts(): array
    {
        return ['started_at'=>'datetime', 'heartbeat_at'=>'datetime', 'available_at'=>'datetime',
            'expires_at'=>'datetime', 'finished_at'=>'datetime', 'source_deleted_at'=>'datetime',
            'total_pages'=>'integer', 'completed_pages'=>'integer', 'current_page'=>'integer',
            'attempts'=>'integer', 'reserved_bytes'=>'integer', 'expected_published_id'=>'integer'];
    }

    public function payload(): array
    {
        $waitingForConsumer = (in_array($this->state, ['queued', 'retry_wait'], true)
                && $this->available_at?->lte(now()->subMinutes(2)))
            || ($this->state === 'processing' && $this->error_code === 'local_launch_pending'
                && $this->heartbeat_at?->lte(now()->subSeconds(30)));

        return ['id'=>$this->id, 'version_id'=>$this->version_id, 'state'=>$this->state,
            'total_pages'=>$this->total_pages, 'completed_pages'=>$this->completed_pages,
            'current_page'=>$this->current_page, 'percent'=>$this->total_pages ? (int) floor(100*$this->completed_pages/$this->total_pages) : 0,
            'started_at'=>$this->started_at?->toIso8601String(), 'heartbeat_at'=>$this->heartbeat_at?->toIso8601String(),
            'created_at'=>$this->created_at?->toIso8601String(), 'available_at'=>$this->available_at?->toIso8601String(),
            'consumer_stalled'=>$waitingForConsumer,
            'can_retry'=>$this->state === 'failed' && $this->attempts < config('menu_pdf.max_attempts') && $this->expires_at->isFuture() && ! $this->source_deleted_at,
            'error'=>$this->error_code === 'local_launch_pending' ? null : ($this->error_code === 'combined_page_limit'
                ? 'El PDF excedería el máximo combinado de 40 páginas. El menú anterior se conserva; quita páginas y vuelve a cargar un documento más corto.'
                : ($this->error_code ? 'No se pudo completar el PDF. El menú anterior se conserva. Revisa el documento o reintenta cuando esté disponible.' : null))];
    }
}
