<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * bootstrap/updating.php ends the request, so it runs in its own PHP process, in a copy of the app folder's layout.
 */
class UpdatingPageTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = storage_path('framework/testing/updating-'.uniqid());
        File::ensureDirectoryExists("{$this->base}/bootstrap");
        File::ensureDirectoryExists("{$this->base}/storage/app");
        File::copy(base_path('bootstrap/updating.php'), "{$this->base}/bootstrap/updating.php");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    /**
     * What a visitor gets: "SITE" is the site itself.
     */
    private function visit(string $method = 'GET', string $accept = 'text/html', int $minutesLater = 0): string
    {
        $file = "{$this->base}/bootstrap/updating.php";

        if ($minutesLater > 0) {
            // The change time of a file can't be set, so the clock is moved instead.
            File::replaceInFile('time()', '(time() + '.($minutesLater * 60).')', $file);
        }

        $code = '$_SERVER["REQUEST_METHOD"] = '.var_export($method, true).'; $_SERVER["HTTP_ACCEPT"] = '.var_export($accept, true).';'
            .'register_shutdown_function(fn () => print(" status:".http_response_code()));'
            .'require '.var_export($file, true).'; echo "SITE";';

        return Process::run([PHP_BINARY, '-r', $code])->throw()->output();
    }

    public function test_the_site_opens_when_nothing_is_being_installed(): void
    {
        $this->assertStringStartsWith('SITE', $this->visit());

        File::put("{$this->base}/INCOMING_RELEASE", "abc1234-20261231-120000\n");

        foreach (['abc1234-20261231-120000', 'abc1234-20261231-120000-1'] as $deployed) {
            File::put("{$this->base}/storage/app/deployed-release", $deployed);
            $this->assertStringStartsWith('SITE', $this->visit());
        }
    }

    public function test_visitors_see_the_updating_page_until_the_release_is_deployed(): void
    {
        File::put("{$this->base}/INCOMING_RELEASE", "abc1234-20261231-120000\n");
        File::put("{$this->base}/storage/app/deployed-release", 'old9876-20261230-120000');

        $page = $this->visit();
        $this->assertStringContainsString('Updating, back in a minute', $page);
        $this->assertStringContainsString('http-equiv="refresh"', $page);
        $this->assertStringContainsString('status:503', $page);
        $this->assertStringNotContainsString('SITE', $page);

        $sent = $this->visit('POST');
        $this->assertStringContainsString('was not saved', $sent);
        $this->assertStringNotContainsString('http-equiv="refresh"', $sent);

        $this->assertStringContainsString('{"message":"The site is being updated.', $this->visit(accept: 'application/json'));
    }

    public function test_a_stuck_deploy_does_not_keep_the_site_closed(): void
    {
        File::put("{$this->base}/INCOMING_RELEASE", "abc1234-20261231-120000\n");

        $this->assertStringContainsString('Updating', $this->visit());
        $this->assertStringStartsWith('SITE', $this->visit(minutesLater: 11));
    }

    public function test_the_front_controller_checks_for_an_update_before_loading_anything(): void
    {
        $index = File::get(public_path('index.php'));

        $this->assertLessThan(strpos($index, 'vendor/autoload.php'), strpos($index, 'require $updating'));
    }
}
