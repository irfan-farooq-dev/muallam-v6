<?php

namespace App\Services\Course;

use App\Enums\Course\ChangeRequestStatus;
use App\Enums\Course\CourseDeliveryMode;
use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Models\Course\CourseChangeRequest;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Changes to the main details of an approved course go through an admin: the instructor proposes new values with a
 * reason, the live course keeps its details meanwhile, and an admin applies or turns down the request. One request
 * waits per course at a time; asking again replaces it.
 */
class CourseChangeRequests
{
    public function __construct(private readonly CourseThumbnailProcessor $thumbnails, private readonly Notifier $notifier) {}

    /**
     * Labels of the fields, in the order they are shown.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'delivery_mode' => 'Format',
            'title' => 'Title',
            'code' => 'Code',
            'course_category_id' => 'Category',
            'summary' => 'Summary',
            'description' => 'Description',
            'thumbnail' => 'Cover image',
            'is_free' => 'Free or paid',
            'fee_amount' => 'Fee',
            'currency' => 'Currency',
        ];
    }

    /**
     * Records (or replaces) the waiting request. Returns null when nothing would change.
     *
     * @param  array<string, mixed>  $details  Validated values of Course::LOCKED_DETAILS (without the thumbnail).
     */
    public function submit(Course $course, User $instructor, array $details, ?UploadedFile $thumbnail, bool $removeThumbnail, string $reason): ?CourseChangeRequest
    {
        $changes = $this->changedDetails($course, $details);

        if ($thumbnail !== null) {
            $changes['thumbnail'] = 'new';
        } elseif ($removeThumbnail && $course->thumbnail !== null) {
            $changes['thumbnail'] = null;
        }

        if ($changes === []) {
            return null;
        }

        if ($thumbnail !== null) {
            $changes['thumbnail'] = $this->thumbnails->store($instructor, $thumbnail);
        }

        $changeRequest = $course->pendingChangeRequest() ?? new CourseChangeRequest;
        $this->deleteProposedThumbnail($changeRequest);

        $changeRequest->forceFill([
            'course_id' => $course->getKey(),
            'user_id' => $instructor->getKey(),
            'changes' => $changes,
            'previous' => collect($changes)->mapWithKeys(fn ($value, string $field): array => [$field => $this->currentValue($course, $field)])->all(),
            'reason' => $reason,
            'status' => ChangeRequestStatus::Pending,
        ])->save();

        $this->notifier->courseChangeRequested($changeRequest);

        return $changeRequest;
    }

    /**
     * Applies the new values to the course.
     */
    public function approve(CourseChangeRequest $changeRequest, User $admin, ?string $note): void
    {
        DB::transaction(function () use ($changeRequest, $admin, $note): void {
            $course = $changeRequest->course()->lockForUpdate()->firstOrFail();
            $changes = $changeRequest->changes;

            if (array_key_exists('thumbnail', $changes)) {
                $this->thumbnails->delete($course->thumbnail);
            }

            $course->forceFill($changes);

            if ($course->is_free) {
                $course->forceFill(['fee_amount' => 0, 'payment_instructions' => null]);
            }

            if ($course->isDirty('delivery_mode')) {
                $this->adjustToDeliveryMode($course);
            }

            $course->save();
            $this->decide($changeRequest, ChangeRequestStatus::Approved, $admin, $note);
        });

        $this->notifier->courseChangeDecided($changeRequest);
    }

    public function reject(CourseChangeRequest $changeRequest, User $admin, string $note): void
    {
        $this->deleteProposedThumbnail($changeRequest);
        $this->decide($changeRequest, ChangeRequestStatus::Rejected, $admin, $note);
        $this->notifier->courseChangeDecided($changeRequest);
    }

    public function withdraw(CourseChangeRequest $changeRequest): void
    {
        $this->deleteProposedThumbnail($changeRequest);
        $changeRequest->forceFill(['status' => ChangeRequestStatus::Withdrawn])->save();
    }

    /**
     * A value made readable for the admin's comparison (category names, prices, images as URLs).
     */
    public static function display(string $field, mixed $value): string
    {
        return match ($field) {
            'delivery_mode' => CourseDeliveryMode::tryFrom((string) $value)?->label() ?? '—',
            'course_category_id' => $value ? (CourseCategory::find($value)?->name ?? 'Removed category') : 'No category',
            'is_free' => $value ? 'Free' : 'Paid',
            'fee_amount' => $value !== null ? number_format((float) $value, floor((float) $value) === (float) $value ? 0 : 2) : '—',
            'thumbnail' => $value ? Storage::disk('public')->url($value) : 'No image',
            default => $value === null || $value === '' ? '—' : (string) $value,
        };
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function changedDetails(Course $course, array $details): array
    {
        $isFree = (bool) $details['is_free'];
        $changes = [];

        foreach (['delivery_mode', 'title', 'code', 'course_category_id', 'summary', 'description', 'is_free', 'fee_amount', 'currency'] as $field) {
            // A free course has no price to change.
            if ($isFree && $course->is_free && in_array($field, ['fee_amount', 'currency'], true)) {
                continue;
            }

            $new = $this->normalize($field, $details[$field] ?? null);

            if ($new !== $this->normalize($field, $this->currentValue($course, $field))) {
                $changes[$field] = $new;
            }
        }

        return $changes;
    }

    private function currentValue(Course $course, string $field): mixed
    {
        return match ($field) {
            'delivery_mode' => $course->delivery_mode->value,
            'thumbnail' => $course->thumbnail,
            default => $course->getAttribute($field),
        };
    }

    private function normalize(string $field, mixed $value): mixed
    {
        return match ($field) {
            'is_free' => (bool) $value,
            'course_category_id' => $value === null || $value === '' ? null : (int) $value,
            'fee_amount' => $value === null || $value === '' ? null : number_format((float) $value, 2, '.', ''),
            default => $value === null || $value === '' ? null : (string) $value,
        };
    }

    /**
     * Switching format: self-paced courses have no dates or class size, and are simply open.
     */
    private function adjustToDeliveryMode(Course $course): void
    {
        if ($course->isSelfPaced()) {
            $course->forceFill([
                'start_date' => null, 'end_date' => null, 'min_students' => 1, 'max_students' => null, 'allows_late_joining' => false,
                'status' => $course->status === CourseStatus::InProgress ? CourseStatus::Enrolling : $course->status,
            ]);
        }
    }

    private function decide(CourseChangeRequest $changeRequest, ChangeRequestStatus $status, User $admin, ?string $note): void
    {
        $changeRequest->forceFill([
            'status' => $status,
            'review_note' => $note,
            'reviewed_by' => $admin->getKey(),
            'reviewed_at' => now(),
        ])->save();
    }

    private function deleteProposedThumbnail(CourseChangeRequest $changeRequest): void
    {
        $proposed = $changeRequest->changes['thumbnail'] ?? null;

        if ($changeRequest->exists && $changeRequest->isPending() && $proposed) {
            $this->thumbnails->delete($proposed);
        }
    }
}
