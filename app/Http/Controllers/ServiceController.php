<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function home(): View
    {
        $services = Service::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return view('welcome', [
            'services' => $services,
        ]);
    }

    public function index(): View
    {
        $services = Service::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return view('services.index', [
            'services' => $services,
        ]);
    }
}
