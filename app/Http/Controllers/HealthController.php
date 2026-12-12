<?php

namespace App\Http\Controllers;

use App\Services\HealthMetricsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HealthController extends Controller
{
    public function __invoke(Request $request, HealthMetricsService $metrics): View
    {
        $window = $request->string('window')->toString();

        if (! array_key_exists($window, $metrics->windows())) {
            $window = '24h';
        }

        return view('health.index', [
            'metrics' => $metrics->forWindow($window),
            'windows' => $metrics->windows(),
            'window' => $window,
            'live' => $request->boolean('live'),
        ]);
    }
}
