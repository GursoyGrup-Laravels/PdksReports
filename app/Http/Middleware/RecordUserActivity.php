<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserActivityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordUserActivity
{
    public function __construct(private readonly UserActivityService $activity) {}

    /**
     * İstekten sonra yazar; böylece giriş yapan kişi girişin kendisiyle görünür, çıkış yapan yeniden yazılmaz.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->hasSession() && auth()->user() instanceof User) {
            $this->activity->seen(auth()->user());
        }

        return $response;
    }
}
