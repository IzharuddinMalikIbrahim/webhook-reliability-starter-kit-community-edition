<?php

namespace App\Http\Controllers;

use App\Models\Source;
use Illuminate\View\View;

class DocsController extends Controller
{
    public function __invoke(): View
    {
        $source = Source::query()->orderBy('id')->first();

        return view('docs', compact('source'));
    }
}
