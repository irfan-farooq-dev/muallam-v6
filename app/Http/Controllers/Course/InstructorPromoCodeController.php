<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SavePromoCodeRequest;
use App\Models\Course\Course;
use App\Models\Course\CoursePromoCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Instructor studio > Promo codes: discount codes (and sales) for a paid course, with a share link for each.
 */
class InstructorPromoCodeController extends Controller
{
    public function index(Course $course): View
    {
        Gate::authorize('manage', $course);

        return view('courses.instructor.promo-codes', [
            'course' => $course,
            'promoCodes' => $course->promoCodes()->latest()->get(),
            'canEdit' => Gate::allows('update', $course) && ! $course->is_free,
        ]);
    }

    public function store(SavePromoCodeRequest $request, Course $course): RedirectResponse
    {
        $promo = $course->promoCodes()->create($request->promoAttributes());

        return redirect()->route('instructor.courses.promo-codes.index', $course)->with('success', "Promo code {$promo->code} is ready to share.");
    }

    /**
     * Switches a code off (or on again).
     */
    public function toggle(Course $course, CoursePromoCode $promoCode): RedirectResponse
    {
        Gate::authorize('update', $course);

        $promoCode->forceFill(['is_active' => ! $promoCode->is_active])->save();

        return back()->with('success', $promoCode->is_active ? "{$promoCode->code} is on again." : "{$promoCode->code} is switched off.");
    }

    /**
     * Deletes a code nobody has used yet; used codes are kept (payments refer to them) and can be switched off.
     */
    public function destroy(Course $course, CoursePromoCode $promoCode): RedirectResponse
    {
        Gate::authorize('update', $course);

        if ($promoCode->used_count > 0) {
            return back()->with('error', "{$promoCode->code} has been used, so it is kept for your records. Switch it off instead.");
        }

        $promoCode->delete();

        return back()->with('success', "{$promoCode->code} was deleted.");
    }
}
