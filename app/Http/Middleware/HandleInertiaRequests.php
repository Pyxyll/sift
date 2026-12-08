<?php

namespace App\Http\Middleware;

use App\Models\Engineer;
use App\Models\EngineerNotification;
use App\Triage\Pipeline\BudgetGuard;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $personaId = $request->session()->get('persona_id');
        $budget = app(BudgetGuard::class);

        return [
            ...parent::share($request),
            'org' => config('sift.org.name'),
            'persona' => fn () => $personaId ? Engineer::find($personaId)?->only(['id', 'name', 'handle', 'title', 'color']) : null,
            'unread' => fn () => $personaId ? EngineerNotification::where('engineer_id', $personaId)->whereNull('read_at')->count() : 0,
            'team' => fn () => Engineer::orderBy('name')->get(['id', 'name', 'handle', 'title', 'color', 'on_leave']),
            'ai' => fn () => [
                'off_reason' => $budget->aiUnavailableReason(),
                'spent_today' => round($budget->spentToday(), 4),
                'daily_limit' => $budget->dailyLimit(),
            ],
            'flash' => fn () => $request->session()->get('flash'),
        ];
    }
}
