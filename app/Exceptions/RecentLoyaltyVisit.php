<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

class RecentLoyaltyVisit extends ValidationException
{
    public function __construct(public readonly int $visitId)
    {
        parent::__construct(validator([], []));
        $this->validator->errors()->add('recent_visit', 'Este cliente ya tiene una visita registrada recientemente. ¿Deseas registrar otra?');
    }
}
