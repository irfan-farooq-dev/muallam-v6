<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndexPhpRedirectTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A request as the web server passes it to public/index.php.
     */
    private function visit(string $method, string $uri): TestResponse
    {
        return $this->call($method, $uri, server: [
            'SCRIPT_NAME' => '/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
            'PHP_SELF' => '/index.php',
        ]);
    }

    #[DataProvider('addresses')]
    public function test_index_php_addresses_move_to_the_clean_address(string $from, string $to): void
    {
        $response = $this->visit('GET', $from)->assertStatus(301);

        $this->assertSame(rtrim(config('app.url'), '/').$to, $response->headers->get('Location'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function addresses(): array
    {
        return [
            'home' => ['/index.php', '/'],
            'a page' => ['/index.php/courses', '/courses'],
            'with a query' => ['/index.php/courses/cloud-computing?code=HE660U&promo=a%20b', '/courses/cloud-computing?code=HE660U&promo=a%20b'],
            'never another site' => ['/index.php//example.com', '/example.com'],
        ];
    }

    public function test_clean_addresses_forms_and_signed_links_are_left_alone(): void
    {
        $this->visit('GET', '/courses')->assertOk();
        $this->assertNotSame(301, $this->visit('POST', '/index.php/login')->getStatusCode());
        $this->assertNotSame(301, $this->visit('GET', '/index.php/courses?signature=abc')->getStatusCode());
    }
}
