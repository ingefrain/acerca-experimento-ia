<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationFollowup extends Model
{
    use Concerns\BelongsToTenant;

    protected $fillable = ['note', 'due_date'];

    protected function casts(): array
    {
        return ['due_date' => 'immutable_date', 'completed_at' => 'immutable_datetime'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function completedBy()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
