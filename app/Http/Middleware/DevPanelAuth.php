<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DevPanelAuth
{
    public const SESSION_KEY = 'dev_panel_authenticated';
    public const SESSION_USERNAME_KEY = 'dev_panel_username';
    public const SESSION_LOGIN_AT_KEY = 'dev_panel_logged_in_at';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('backup.dev_panel.enabled', false)) {
            abort(404);
        }

        if ($request->session()->get(self::SESSION_KEY) !== true) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Dev Panel authentication required.'], 401);
            }

            return redirect()->route('dev-panel.login');
        }

        return $next($request);
    }
}
