<?php

namespace App\Identity;

use App\Models\Organization;

final class EmployeePortalBranding
{
    public function for(?Organization $org): array
    {
        $program=$org ? \App\Models\LoyaltyProgram::withoutGlobalScope('tenant')->where('organization_id',$org->id)->first() : null;
        $color=preg_match('/\A#[0-9a-f]{6}\z/i',$program?->primary_color ?? '') ? $program->primary_color : '#7A3CFF';
        $rgb=array_map(function ($offset) use ($color) { $v=hexdec(substr($color,$offset,2))/255; return $v<=.04045 ? $v/12.92 : (($v+.055)/1.055)**2.4; },[1,3,5]);
        $l=.2126*$rgb[0]+.7152*$rgb[1]+.0722*$rgb[2];
        // Pick the higher actual WCAG contrast ratio, rather than a fixed dark gray threshold.
        $ink=($l+.05)/.05 >= 1.05/($l+.05) ? '#000000' : '#FFFFFF';
        return ['name'=>$org?->name ?? 'Tu cuenta Acerca','logo'=>$program?->logoUrl(),'color'=>$color,'ink'=>$ink];
    }
}
