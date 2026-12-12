<?php

namespace App\Http\Controllers;

use App\Models\Endpoint;
use App\Services\EndpointGuardService;
use Illuminate\Http\RedirectResponse;

class EndpointCircuitController extends Controller
{
    public function __invoke(Endpoint $endpoint, EndpointGuardService $guards): RedirectResponse
    {
        $guards->reset($endpoint);

        return back()->with('status', 'Circuit breaker reset and endpoint cooldown cleared.');
    }
}
