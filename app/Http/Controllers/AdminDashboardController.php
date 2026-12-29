<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\AdminDashboard;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function __invoke(Request $request, AdminDashboard $dashboard)
    {
        return response()->view('admin.dashboard', $dashboard->read($request->user()))->header('Cache-Control', 'no-store, private');
    }
}
