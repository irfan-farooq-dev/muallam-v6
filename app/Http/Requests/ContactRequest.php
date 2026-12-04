<?php

namespace App\Http\Requests;

use App\Enums\ContactSubject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
{
    /**
     * Fewest seconds a person takes between the form appearing and sending it.
     */
    public const MINIMUM_SECONDS_TO_FILL = 3;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalises the input, then sends bots away with the usual thank-you before any validation runs,
     * so they cannot tell they were caught and nothing is saved or sent.
     *
     * @throws HttpResponseException
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Str::squish((string) $this->input('name')),
            'email' => Str::lower(trim((string) $this->input('email'))),
            'message' => trim((string) $this->input('message')),
        ]);

        if ($this->looksLikeABot()) {
            throw new HttpResponseException(to_route('contact')->with('success', $this->thankYouMessage()));
        }
    }

    /**
     * A bot fills in the hidden website_url field, or sends the form too soon after it was shown
     * (or without the form_rendered_at timestamp at all).
     */
    public function looksLikeABot(): bool
    {
        if ($this->filled('website_url')) {
            return true;
        }

        $renderedAt = $this->input('form_rendered_at');

        if (! is_scalar($renderedAt) || ! ctype_digit((string) $renderedAt)) {
            return true;
        }

        return now()->timestamp - (int) $renderedAt < self::MINIMUM_SECONDS_TO_FILL;
    }

    public function thankYouMessage(): string
    {
        return 'Thank you, your message has been sent. We will reply to '.$this->input('email').' as soon as we can.';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'subject' => ['required', Rule::enum(ContactSubject::class)],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subject.required' => 'Please choose a subject.',
            'subject.enum' => 'Please choose a subject from the list.',
            'message.min' => 'Please write at least a sentence (10 characters).',
        ];
    }
}
