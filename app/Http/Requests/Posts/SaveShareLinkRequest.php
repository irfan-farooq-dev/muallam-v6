<?php

namespace App\Http\Requests\Posts;

use App\Models\PostShareLink;
use App\Services\ShareLinks;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Creating a share link (who it's for, the code, an optional expiry) or changing its expiry.
 * Expiry times are typed in the owner's time zone and saved in UTC.
 */
class SaveShareLinkRequest extends FormRequest
{
    protected $errorBag = 'shareLink';

    public function authorize(): bool
    {
        $post = $this->route('post');

        return (bool) $this->user()?->can('update', $post) && ShareLinks::canShare($post);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'channel' => $this->input('channel') ?: null,
            'recipient' => Str::squish((string) $this->input('recipient')) ?: null,
            'code' => preg_replace('/\s+/', '', (string) $this->input('code')) ?: null,
            'expires_at' => $this->input('expires_at') ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Changing an existing link only sets a new expiry; who it's for and its code stay as they are.
        $isNew = $this->route('shareLink') === null;
        $newLinkRules = [
            'channel' => ['nullable', Rule::in(array_keys(PostShareLink::CHANNELS))],
            'recipient' => ['nullable', 'string', 'max:100', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->input('channel') === 'whatsapp' && preg_match('/^\+?[0-9][0-9 ()-]{6,19}$/', (string) $value) !== 1) {
                    $fail('Enter the WhatsApp number with its country code, e.g. +92 300 1234567.');
                }
            }],
            'code' => ['nullable', 'regex:/^[0-9]{'.ShareLinks::CODE_MIN.','.ShareLinks::CODE_MAX.'}$/'],
        ];

        return [
            ...($isNew ? $newLinkRules : []),
            'expires_at' => ['nullable', 'date', function (string $attribute, mixed $value, Closure $fail): void {
                $expiresAt = $this->expiresAt();

                if ($expiresAt === null) {
                    $fail('Enter a valid date and time.');
                } elseif ($expiresAt->isPast()) {
                    $fail('The expiry must be in the future.');
                }
            }],
            'timezone' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.regex' => 'The code must be '.ShareLinks::CODE_MIN.' to '.ShareLinks::CODE_MAX.' digits.'];
    }

    public function expiresAt(): ?Carbon
    {
        $value = $this->input('expires_at');

        if (! is_string($value) || $value === '') {
            return null;
        }

        return rescue(
            fn (): Carbon => Carbon::parse($value, SavePostRequest::validTimezone($this->input('timezone')))->setTimezone(config('app.timezone')),
            null,
            report: false,
        );
    }
}
