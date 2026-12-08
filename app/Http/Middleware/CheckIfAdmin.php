<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;

/**
 * Guards the Backpack admin panel.
 *
 * Storefront customers and admins share the `users` table, so being logged in
 * is NOT enough: the account must have `is_admin = true`.
 * Grant access with: php artisan admin:grant someone@example.com
 */
class CheckIfAdmin
{
    /**
     * @param  \Illuminate\Contracts\Auth\Authenticatable|null  $user
     */
    private function checkIfUserIsAdmin($user): bool
    {
        return $user instanceof User && $user->isAdmin();
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    private function respondToUnauthorizedRequest($request)
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response(trans('backpack::base.unauthorized'), 401);
        }

        return redirect()->guest(backpack_url('login'));
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (backpack_auth()->guest()) {
            return $this->respondToUnauthorizedRequest($request);
        }

        if (! $this->checkIfUserIsAdmin(backpack_user())) {
            if ($request->ajax() || $request->wantsJson()) {
                return response(trans('backpack::base.unauthorized'), 403);
            }

            // Sign the non-admin out of the admin guard only (their storefront
            // session is untouched), otherwise the guest-only admin login page
            // would bounce them straight back here in a loop.
            backpack_auth()->logout();

            return redirect()->guest(backpack_url('login'))
                ->withErrors(['email' => 'This account does not have admin access.']);
        }

        return $next($request);
    }
}
