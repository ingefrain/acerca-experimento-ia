<?php

namespace App\Notifications\Middleware;

use App\Tenancy\OrganizationContext;

class WithoutOrganizationContext
{
    public function handle(object $job, callable $next): mixed
    {
        $context = app(OrganizationContext::class);
        $previous = clone $context;
        $context->clear();
        try {
            return $next($job);
        } finally {
            foreach (get_object_vars($previous) as $key => $value) {
                $context->$key = $value;
            }
        }
    }
}
