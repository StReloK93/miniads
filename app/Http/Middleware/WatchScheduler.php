<?php

namespace App\Http\Middleware;

use App\Services\SchedulerHealth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Scheduler to'xtaganini oddiy so'rovlar orqali payqaydi. Javobdan keyin ishlaydi — foydalanuvchi kutmaydi. */
class WatchScheduler
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(): void
    {
        SchedulerHealth::check();
    }
}
