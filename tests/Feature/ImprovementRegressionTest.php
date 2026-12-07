<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\CreatesBasicData;

class ImprovementRegressionTest extends TestCase
{
    use CreatesBasicData, RefreshDatabase;

    public function test_writer_post_list_and_search_only_show_their_posts(): void
    {
        $writer = User::factory()->create(['role_id' => 2]);
        $otherWriter = User::factory()->create(['role_id' => 2]);
        $category = Category::factory()->create(['user_id' => $writer->id]);
        Post::factory()->create([
            'title' => 'Shared needle owned', 'slug' => 'shared-needle-owned',
            'user_id' => $writer->id, 'category_id' => $category->id,
        ]);
        Post::factory()->create([
            'title' => 'Shared needle private', 'slug' => 'shared-needle-private',
            'user_id' => $otherWriter->id, 'category_id' => $category->id,
        ]);

        $this->actingAs($writer)->get(route('admin.post.index'))
            ->assertOk()->assertSee('Shared needle owned')->assertDontSee('Shared needle private');
        $this->actingAs($writer)->get(route('admin.post.search', ['search' => 'needle']))
            ->assertOk()->assertSee('Shared needle owned')->assertDontSee('Shared needle private');
    }

    public function test_post_page_escapes_stored_markup(): void
    {
        $fixture = $this->createBasicData();
        $post = Post::factory()->create([
            'status' => true,
            'content' => '<script>alert(1)</script><p>Safe text</p>',
            'user_id' => $fixture['user']->id,
            'category_id' => $fixture['category']->id,
        ]);

        $this->get(route('post.show', $post->slug))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;&lt;p&gt;Safe text&lt;/p&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_tag_index_counts_posts_without_loading_the_post_collection(): void
    {
        $writer = User::factory()->create(['role_id' => 2]);
        $category = Category::factory()->create(['user_id' => $writer->id]);
        $tag = Tag::factory()->create();
        $post = Post::factory()->create(['user_id' => $writer->id, 'category_id' => $category->id]);
        $post->tags()->attach($tag);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $response = $this->actingAs($writer)->get(route('admin.tag.index'));
        $response->assertOk();
        $this->assertSame(1, $response->viewData('tags')->first()->posts_count);

        $this->assertFalse(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'select * from "posts" inner join "post_tag"')));
    }

    public function test_category_api_detail_does_not_query_posts(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->getJson(route('categories.show', $category))
            ->assertOk()->assertJsonPath('data.id', $category->id);

        $this->assertFalse(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, ' from "posts"')));
    }

    public function test_post_factory_creates_valid_foreign_key_records_without_existing_fixtures(): void
    {
        $post = Post::factory()->create();

        $this->assertDatabaseHas('users', ['id' => $post->user_id]);
        $this->assertDatabaseHas('categories', ['id' => $post->category_id]);
    }
}
