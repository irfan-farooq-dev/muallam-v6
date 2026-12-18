<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course\AcademicTerm;
use Illuminate\View\View;

/**
 * Admin > Academic terms: every term instructors entered, for an overview. Admins edit them on the same pages as
 * instructors (Teaching > Academic terms), which let admins change any term.
 */
class AcademicTermController extends Controller
{
    public function index(): View
    {
        return view('admin.academic-terms.index', [
            'terms' => AcademicTerm::query()->with('owner:id,name')->withCount(['courses', 'events'])->latest('classes_start_on')->get(),
        ]);
    }
}
