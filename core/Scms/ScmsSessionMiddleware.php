<?php

declare(strict_types=1);

namespace Gfh\Core\Scms;

use Gfh\Core\Auth\Session;
use Gfh\Core\Http\Request;
use Gfh\Core\Http\Response;
use Gfh\Core\Support\Services;

/**
 * Opens or reuses the staff session for Ace Bistro SCMS routes and attaches it to the Request.
 */
final class ScmsSessionMiddleware
{
    public function __construct(private readonly Services $services)
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        if ($request->attribute('session') instanceof Session) {
            return $next($request);
        }

        $session = $this->services->session('staff', $request);
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            $session->start();
        }

        return $next($request->withAttribute('session', $session));
    }
}
