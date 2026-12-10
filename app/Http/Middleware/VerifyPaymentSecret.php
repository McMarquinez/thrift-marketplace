<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a trusted payment provider (or server) holding PAYMENT_WEBHOOK_SECRET
 * may mark orders paid through the API. With no secret set, every call is
 * refused; customers' GCash payments are confirmed by staff in the admin.
 */
class VerifyPaymentSecret
{
    public const HEADER = 'X-Payment-Secret';

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.payments.webhook_secret');
        $given = (string) $request->header(self::HEADER, '');

        if ($secret === '' || $given === '' || ! hash_equals($secret, $given)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
