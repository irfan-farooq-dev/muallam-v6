<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostShareLink;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PostShareLink>
 */
class PostShareLinkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory()->private(),
            'token' => Str::random(40),
            'code' => '4821',
            'channel' => 'whatsapp',
            'recipient' => '+92 300 1234567',
            'expires_at' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subHour()]);
    }
}
