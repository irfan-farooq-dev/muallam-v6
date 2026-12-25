<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViewAsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->student = User::factory()->create(['name' => 'Fatima Musharaf', 'last_seen_at' => null]);
    }

    private function viewAsStudent(): void
    {
        $this->actingAs($this->admin)->from(route('admin.users.edit', $this->student))
            ->post(route('admin.users.view-as', $this->student))->assertRedirect(route('dashboard'));
    }

    public function test_an_admin_sees_the_site_as_a_student_and_goes_back(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk()->assertSee(route('admin.users.view-as', $this->student));
        $this->viewAsStudent();

        $this->assertAuthenticatedAs($this->student);
        $this->get(route('dashboard'))->assertOk()->assertSee('data-view-as', false)->assertSee('Viewing as');
        $this->get(route('admin.users.index'))->assertForbidden();

        $this->post(route('view-as.stop'))->assertRedirect(route('admin.users.edit', $this->student));
        $this->assertAuthenticatedAs($this->admin);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('data-view-as', false);
        $this->get(route('admin.users.index'))->assertOk();
    }

    public function test_nothing_changes_while_viewing_as_a_student(): void
    {
        $post = Post::factory()->published()->create();
        $views = $post->fresh()->views_count;
        $this->viewAsStudent();

        $this->from(route('profile.edit'))->patch(route('profile.update'), ['name' => 'Changed'])->assertRedirect(route('profile.edit'))->assertSessionHas('error');
        $this->patchJson(route('profile.theme.update'), ['theme' => 'dark'])->assertForbidden();
        $this->get(route('posts.show', $post))->assertOk();

        $this->assertSame('Fatima Musharaf', $this->student->fresh()->name);
        $this->assertNull($this->student->fresh()->last_seen_at, 'The student must not look online.');
        $this->assertSame($views, $post->fresh()->views_count);
    }

    public function test_it_can_start_in_the_students_classroom(): void
    {
        $course = Course::factory()->enrolling()->create();
        CourseEnrollment::factory()->for($course)->for($this->student)->approved()->create();

        $this->actingAs($this->admin)->post(route('admin.users.view-as', $this->student), ['course' => $course->id])->assertRedirect(route('classroom.show', $course));
        $this->get(route('classroom.show', $course))->assertOk();
    }

    public function test_logging_out_goes_back_to_the_admin(): void
    {
        $token = $this->student->fresh()->remember_token;
        $this->viewAsStudent();

        $this->post(route('logout'));

        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame($token, $this->student->fresh()->remember_token);
    }

    public function test_it_ends_when_the_admin_loses_the_role(): void
    {
        $this->viewAsStudent();
        $this->admin->forceFill(['role' => UserRole::Author])->save();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->app['auth']->forgetGuards();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_only_admins_can_view_as_and_only_active_members(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other)->post(route('admin.users.view-as', $this->student))->assertForbidden();
        $this->actingAs($other)->post(route('view-as.stop'))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($other);

        foreach ([User::factory()->admin()->create(), User::factory()->inactive()->create(), $this->admin] as $user) {
            $this->actingAs($this->admin)->post(route('admin.users.view-as', $user))->assertSessionHas('error');
            $this->assertAuthenticatedAs($this->admin);
        }
    }
}
