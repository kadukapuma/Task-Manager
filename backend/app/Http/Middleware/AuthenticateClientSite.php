<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateClientSite
{
    /**
     * Identify the client site (customer) from its X-Api-Key header. Used by
     * the help-desk integration endpoints, which client sites call
     * server-to-server -- no staff login involved.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $customer = Customer::findByApiKey($request->header('X-Api-Key'));

        if (! $customer || ! $customer->active) {
            return response()->json(['message' => 'Invalid API key.'], 401);
        }

        $request->attributes->set('client_customer', $customer);

        return $next($request);
    }
}
