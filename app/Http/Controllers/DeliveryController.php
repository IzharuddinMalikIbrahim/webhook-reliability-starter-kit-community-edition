<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Services\SensitiveDataMasker;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    public function index(Request $request): View
    {
        $query = Delivery::query()
            ->with([
                'event:id,uuid,event_type,source_id',
                'event.source:id,name',
                'endpoint:id,name',
            ])
            ->latest();

        $status = $request->string('status')->toString();

        if (in_array($status, DeliveryStatus::values(), true)) {
            $query->where('status', $status);
        }

        if ($request->filled('endpoint')) {
            $query->where('endpoint_id', $request->integer('endpoint'));
        }

        if ($request->filled('q')) {
            $search = '%'.$request->string('q')->trim()->toString().'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('uuid', 'like', $search)
                    ->orWhereHas('event', fn ($event) => $event->where('event_type', 'like', $search));
            });
        }

        $deliveries = $query->paginate(15)->withQueryString();

        $endpoints = Endpoint::query()->orderBy('name')->get(['id', 'name']);

        return view('deliveries.index', compact('deliveries', 'endpoints', 'status'));
    }

    public function show(Delivery $delivery, SensitiveDataMasker $masker): View
    {
        $delivery->load(['event.source', 'endpoint', 'attempts', 'waitingOn.event']);

        return view('deliveries.show', [
            'delivery' => $delivery,
            'masker' => $masker,
        ]);
    }
}
