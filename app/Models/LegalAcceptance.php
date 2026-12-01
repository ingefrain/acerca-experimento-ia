<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegalAcceptance extends Model
{
    public const KINDS = ['shown', 'contractual_acceptance', 'specific_consent'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime', 'metadata' => 'array'];
    }

    public function document()
    {
        return $this->belongsTo(LegalDocument::class, 'document_id');
    }
}
