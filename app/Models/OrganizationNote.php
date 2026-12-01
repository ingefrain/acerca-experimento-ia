<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationNote extends Model
{
    use Concerns\BelongsToTenant;

    protected $fillable = ['note'];

    /** Presentation only: never rewrite the evidence used by historical access. */
    public function trialOfferEvent(): ?array
    {
        $prefix = 'Oferta de prueba: ';
        if (! str_starts_with($this->note, $prefix)) return null;
        $data = json_decode(substr($this->note, strlen($prefix)), true);
        if (! is_array($data) || ! isset($data['subscription_id'], $data['offer_id'], $data['revision'])
            || ! array_key_exists('before', $data) || ! is_array($data['after'] ?? null) || ! is_array($data['after']['solutions'] ?? null)) return null;
        // Older changeOffer evidence uses raw JSON attributes; normalize only this view copy.
        foreach (['before', 'after'] as $side) {
            if ($data[$side] === null) continue;
            if (! is_array($data[$side]) || ! is_array($data[$side]['solutions'] ?? null)) return null;
            foreach ($data[$side]['solutions'] as &$solution) {
                if (! is_array($solution)) return null;
                $limits = $solution['limits'] ?? [];
                if (is_string($limits)) $limits = json_decode($limits, true);
                if (! is_array($limits)) return null;
                foreach ($limits as $capacity) {
                    if ($capacity !== null && ! is_scalar($capacity)) return null;
                }
                $solution['limits'] = $limits;
            }
            unset($solution);
        }
        return $data;
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
