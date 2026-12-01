<?php

namespace App\Http\Controllers\Admin;

class ServiceController extends AgendaResourceController
{
    protected function kind(): string
    {
        return 'services';
    }
}
