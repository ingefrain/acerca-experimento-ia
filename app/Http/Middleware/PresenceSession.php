<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/** Technical polling reads authentication without extending its lifetime. */
class PresenceSession extends StartSession
{
    private function isPresencePolling(): bool
    {
        return request()->routeIs('presence.heartbeat', 'admin.activity.status');
    }

    protected function saveSession($request)
    {
        if (! $this->isPresencePolling()) {
            parent::saveSession($request);
        }
    }

    protected function addCookieToResponse(Response $response, Session $session)
    {
        if (! $this->isPresencePolling()) {
            parent::addCookieToResponse($response, $session);
        }
    }
}
