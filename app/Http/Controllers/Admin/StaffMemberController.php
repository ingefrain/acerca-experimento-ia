<?php

namespace App\Http\Controllers\Admin;

class StaffMemberController extends AgendaResourceController
{
    protected function kind(): string
    {
        return 'staff';
    }
}
