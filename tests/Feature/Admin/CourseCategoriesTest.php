<?php

namespace Tests\Feature\Admin;

use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_admins_can_manage_course_categories(): void
    {
        $category = CourseCategory::factory()->create();
        $member = User::factory()->create();

        $this->get(route('admin.course-categories.index'))->assertRedirect(route('login'));
        $this->actingAs($member)->get(route('admin.course-categories.index'))->assertForbidden();
        $this->actingAs($member)->post(route('admin.course-categories.store'), ['name' => 'Physics'])->assertForbidden();
        $this->actingAs($member)->post(route('admin.course-categories.approve', $category))->assertForbidden();
        $this->actingAs($member)->delete(route('admin.course-categories.destroy', $category))->assertForbidden();
    }

    public function test_the_list_shows_categories_with_course_counts_and_suggestions_apart(): void
    {
        $databases = CourseCategory::factory()->create(['name' => 'Databases', 'sort_order' => 1]);
        CourseCategory::factory()->create(['name' => 'Arabic Language', 'sort_order' => 2, 'is_active' => false]);
        Course::factory()->count(2)->for($databases, 'category')->create();
        CourseCategory::factory()->suggested(User::factory()->create(['name' => 'Sara Khan']))->create(['name' => 'Data Science']);

        $this->actingAs($this->admin)->get(route('admin.course-categories.index'))
            ->assertOk()
            ->assertSeeInOrder(['Suggested by members', 'Data Science', 'Sara Khan', 'Approve', 'Reject'])
            ->assertSeeInOrder(['Databases', '2', 'Active', 'Arabic Language', 'Hidden']);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee(route('admin.course-categories.index'));
    }

    public function test_admin_can_add_and_edit_a_category(): void
    {
        $this->actingAs($this->admin)->post(route('admin.course-categories.store'), [
            'name' => '  Cloud   Computing ', 'slug' => '', 'description' => 'AWS, Azure and GCP.', 'is_active' => '1',
        ])->assertRedirect(route('admin.course-categories.index'));

        $category = CourseCategory::sole();
        $this->assertSame('Cloud Computing', $category->name);
        $this->assertSame('cloud-computing', $category->slug);
        $this->assertTrue($category->is_active);
        $this->assertNull($category->suggested_by);

        $this->actingAs($this->admin)->get(route('admin.course-categories.edit', $category))->assertOk()->assertSee('Cloud Computing');
        $this->actingAs($this->admin)->put(route('admin.course-categories.update', $category), ['name' => 'Cloud', 'slug' => 'cloud'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cloud', $category->fresh()->slug);
        $this->assertFalse($category->fresh()->is_active);
    }

    public function test_names_and_links_must_be_unique(): void
    {
        CourseCategory::factory()->create(['name' => 'Databases', 'slug' => 'databases']);

        $this->actingAs($this->admin)->post(route('admin.course-categories.store'), ['name' => 'Databases'])
            ->assertSessionHasErrors(['name' => 'A course category with this name already exists.', 'slug']);
    }

    public function test_approving_a_suggestion_makes_it_active_at_the_end_of_the_list(): void
    {
        CourseCategory::factory()->create(['sort_order' => 4]);
        $suggestion = CourseCategory::factory()->suggested()->create(['name' => 'Data Science']);

        $this->actingAs($this->admin)->post(route('admin.course-categories.approve', $suggestion))
            ->assertRedirect(route('admin.course-categories.index'))
            ->assertSessionHas('success', '"Data Science" approved; instructors can now choose it.');

        $suggestion->refresh();
        $this->assertTrue($suggestion->is_active);
        $this->assertSame(5, $suggestion->sort_order);
        $this->assertFalse($suggestion->isSuggestion());
    }

    public function test_rejecting_a_suggestion_deletes_it(): void
    {
        $suggestion = CourseCategory::factory()->suggested()->create(['name' => 'Gaming']);

        $this->actingAs($this->admin)->delete(route('admin.course-categories.destroy', $suggestion))
            ->assertSessionHas('success', 'Suggestion "Gaming" rejected.');

        $this->assertModelMissing($suggestion);
    }

    public function test_a_category_with_courses_cannot_be_deleted(): void
    {
        $category = CourseCategory::factory()->create(['name' => 'Databases']);
        Course::factory()->for($category, 'category')->create();

        $this->actingAs($this->admin)->delete(route('admin.course-categories.destroy', $category))
            ->assertSessionHas('error', '"Databases" has 1 course; hide it instead of deleting it.');

        $this->assertModelExists($category);
    }

    public function test_categories_can_be_moved_up_and_down(): void
    {
        $first = CourseCategory::factory()->create(['name' => 'First', 'sort_order' => 0]);
        $second = CourseCategory::factory()->create(['name' => 'Second', 'sort_order' => 1]);

        $this->actingAs($this->admin)->post(route('admin.course-categories.move', $second), ['direction' => 'up']);

        $this->assertSame(['Second', 'First'], CourseCategory::orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(1, $first->fresh()->sort_order);
    }
}
