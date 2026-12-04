<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Course\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Course\CoursePayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin > Payments: card payments for courses, and what each instructor is owed (paid, not yet paid out).
 * Payouts happen outside the site (bank transfer); "Mark as paid out" records them.
 */
class PaymentController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request): View
    {
        $status = PaymentStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('search'));

        $payments = CoursePayment::query()
            ->with(['user:id,name,email', 'instructor:id,name', 'course:id,slug'])
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('course_title', 'like', $like)
                    ->orWhere('promo_code', 'like', $like)
                    ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->latest()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.payments.index', [
            'payments' => $payments,
            'statuses' => PaymentStatus::cases(),
            'filters' => ['status' => $status->value ?? '', 'search' => $search],
            'owed' => CoursePayment::query()
                ->with('instructor:id,name,email')
                ->where('status', PaymentStatus::Paid)
                ->whereNull('paid_out_at')
                ->whereNotNull('instructor_id')
                ->selectRaw('instructor_id, currency, count(*) as payments_count, sum(amount) as total, sum(platform_fee) as fees, sum(instructor_amount) as owed')
                ->groupBy('instructor_id', 'currency')
                ->get(),
            'totals' => CoursePayment::where('status', PaymentStatus::Paid)
                ->selectRaw('currency, count(*) as payments_count, sum(amount) as total, sum(platform_fee) as fees')
                ->groupBy('currency')
                ->get(),
            'commission' => (float) config('muallam.course_commission_percent', 0),
        ]);
    }

    /**
     * Records that an instructor's share in one currency was paid to them.
     */
    public function payout(Request $request, User $instructor): RedirectResponse
    {
        $validated = $request->validate(['currency' => ['required', Rule::in(config('muallam.course_currencies'))]]);

        $count = CoursePayment::where('instructor_id', $instructor->getKey())
            ->where('currency', $validated['currency'])
            ->where('status', PaymentStatus::Paid)
            ->whereNull('paid_out_at')
            ->update(['paid_out_at' => now()]);

        return back()->with('success', "Marked {$count} ".str('payment')->plural($count)." in {$validated['currency']} as paid out to {$instructor->name}.");
    }
}
