<?php

namespace App\Http\Requests\Profile;

use App\Enums\Gender;
use App\Enums\SocialPlatform;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public const BIO_MAX = 1000;

    public const SOCIAL_LINKS_MAX = 8;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Str::squish((string) $this->input('name')),
            'email' => Str::lower(trim((string) $this->input('email'))),
            'phone' => Str::squish((string) $this->input('phone')) ?: null,
            'bio' => trim((string) $this->input('bio')) ?: null,
            'gender' => $this->input('gender') ?: null,
            'is_bio_public' => $this->boolean('is_bio_public'),
            'show_online_status' => $this->boolean('show_online_status'),
            'social_links' => $this->socialLinksFromForm(),
        ]);
    }

    /**
     * Rows with neither a platform nor a link are dropped (an empty "Add a link" row); links get https:// in front.
     *
     * @return list<array{platform: string, url: string}>
     */
    private function socialLinksFromForm(): array
    {
        $rows = is_array($this->input('social_links')) ? $this->input('social_links') : [];
        $links = [];

        foreach ($rows as $row) {
            $platform = is_array($row) ? trim((string) ($row['platform'] ?? '')) : '';
            $url = is_array($row) ? SocialPlatform::normalizeUrl((string) ($row['url'] ?? '')) : '';

            if ($platform !== '' || $url !== '') {
                $links[] = ['platform' => $platform, 'url' => $url];
            }
        }

        return $links;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100', "regex:/^[\pL\pM][\pL\pM\s.'-]*$/u"],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($this->user())],
            'current_password' => [Rule::requiredIf(fn (): bool => $this->changesEmail()), 'nullable', 'string', 'current_password'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9\s\-()]{6,19}$/'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'bio' => ['nullable', 'string', 'max:'.self::BIO_MAX],
            'is_bio_public' => ['boolean'],
            'show_online_status' => ['boolean'],
            'social_links' => ['array', 'max:'.self::SOCIAL_LINKS_MAX],
            'social_links.*.platform' => ['required', 'distinct', Rule::enum(SocialPlatform::class)],
            'social_links.*.url' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                $platform = SocialPlatform::tryFrom((string) $this->input(str_replace('.url', '.platform', $attribute)));

                if ($platform !== null && ! $platform->matches((string) $value)) {
                    $fail("Enter {$platform->article()} {$platform->label()} link like {$platform->example()}.");
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'The name may only contain letters, spaces, dots, apostrophes and hyphens.',
            'email.unique' => 'Another account already uses this email.',
            'current_password.required' => 'Enter your current password to change your email.',
            'current_password.current_password' => 'The current password is incorrect.',
            'phone.regex' => 'Enter a phone number using digits, spaces, dashes or brackets, optionally starting with +.',
            'social_links.max' => 'Add at most '.self::SOCIAL_LINKS_MAX.' profile links.',
            'social_links.*.platform.required' => 'Choose the platform for this link.',
            'social_links.*.platform.distinct' => 'Each platform can be added once.',
            'social_links.*.platform.enum' => 'Choose one of the listed platforms.',
            'social_links.*.url.required' => 'Enter the link, or remove this row.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'full name'];
    }

    public function changesEmail(): bool
    {
        return $this->input('email') !== $this->user()->email;
    }
}
