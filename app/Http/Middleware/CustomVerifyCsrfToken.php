<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as BaseVerifier;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;

class CustomVerifyCsrfToken extends BaseVerifier
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     *
     * @throws \Illuminate\Session\TokenMismatchException
     */
    public function handle($request, Closure $next)
    {
        // Check if this route should be excluded from CSRF verification
        if ($this->isReading($request) || $this->tokensMatch($request) || $this->shouldSkipCsrf($request)) {
            return $this->addCookieToResponse($request, $next($request));
        }

        // ============================================
        // TOKEN MISMATCH - HANDLE IT HERE
        // ============================================
        
        // For AJAX/API requests
        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Your session has expired. Please log in again.',
                'redirect' => route('login') . '?expired=1',
            ], 419);
        }

        self::expireSession($request);

        return redirect()->route('login')
            ->with('session_expired', true)
            ->with('error', 'Your session has expired. Please log in again.');
    }

    /**
     * Log out, start a fresh session and remember the page the user was on
     * (not the form's POST address) so login brings them back to it.
     */
    public static function expireSession($request): void
    {
        $back = url()->previous();
        $sameSite = $back && parse_url($back, PHP_URL_HOST) === $request->getHost();
        $isAuthPage = $back && preg_match('#/(login|logout|password|register|forgot-password|account/password)(/|\\?|$)#', (string) parse_url($back, PHP_URL_PATH) . '/');

        if (Auth::check()) {
            Auth::logout();
        }
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($sameSite && !$isAuthPage) {
                $request->session()->put('url.intended', $back);
            }
        }
    }

    /**
     * Check if the request should skip CSRF verification.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return bool
     */
    protected function shouldSkipCsrf($request)
    {
        foreach ($this->getExcludedPaths() as $uri) {
            if ($request->is($uri) || $request->is($uri . '/*')) {
                return true;
            }
        }
        return false;
    }
}