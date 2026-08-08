<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;

class DashboardController extends Controller
{
    /**
     * Display Admin Dashboard
     */
    public function index()
    {
        $categoryCount = Category::count();

        return view('admin.dashboard.index', compact('categoryCount'));
    }
}