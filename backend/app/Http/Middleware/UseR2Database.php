<?php

namespace App\Http\Middleware;

use App\Services\BridgeDatabase;
use App\Services\R2DatabaseException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class UseR2Database
{
    public function __construct(private BridgeDatabase $database) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (config('bridge.data_store') !== 'r2') {
            return $next($request);
        }

        try {
            return $this->database->usingR2(fn () => $next($request));
        } catch (R2DatabaseException $exception) {
            report($exception);
            abort(503);
        }
    }
}
