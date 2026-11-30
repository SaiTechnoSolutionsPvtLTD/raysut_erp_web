<?php

namespace App\Http\Middleware;

use App\Models\EcommerceApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EcommerceApiMiddleware
{
    /**
     * Handle an incoming request for E-commerce API.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $authHeader = $request->header('Authorization', '');
        if (! preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: API key required in Authorization Bearer header.',
            ], 401);
        }

        $token = trim($matches[1]);
        $hash = hash('sha256', $token);

        $apiKey = EcommerceApiKey::where('key_hash', $hash)
            ->where('is_active', true)
            ->first();

        if (! $apiKey) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Invalid or inactive API key.',
            ], 401);
        }

        // Update last_used_at at most once per minute
        if (! $apiKey->last_used_at || $apiKey->last_used_at->diffInSeconds(now()) >= 60) {
            $apiKey->update(['last_used_at' => now()]);
        }

        $request->attributes->set('ecommerce_api_key', $apiKey);

        return $next($request);
    }
}
