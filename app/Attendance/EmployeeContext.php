<?php

namespace App\Attendance;

use App\Models\EmployeeAccessGrant;

final class EmployeeContext
{
    public ?EmployeeAccessGrant $grant = null;
}
