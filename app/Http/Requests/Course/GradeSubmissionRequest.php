<?php

namespace App\Http\Requests\Course;

use App\Models\Course\CourseActivity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The instructor's marks and feedback for one submission, or a request to redo it.
 */
class GradeSubmissionRequest extends FormRequest
{
    protected $errorBag = 'grade';

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('course'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var CourseActivity $activity */
        $activity = $this->route('activity');
        $asksAgain = $this->input('action') === 'resubmit';

        return [
            'action' => ['required', 'in:grade,resubmit'],
            'obtained_marks' => [$asksAgain ? 'nullable' : 'required', 'numeric', 'min:0', 'max:'.(float) $activity->total_marks],
            'feedback' => [$asksAgain ? 'required' : 'nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'obtained_marks.required' => 'Enter the marks.',
            'obtained_marks.max' => 'The marks can be at most :max.',
            'feedback.required' => 'Tell the student what to change.',
        ];
    }
}
