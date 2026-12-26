<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreatePostPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_open_create_post_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/posts/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Posts/Create'));
    }

    public function test_guest_is_redirected_to_login_from_create_post_page(): void
    {
        $this->get('/posts/create')->assertRedirect('/auth/login');
    }
}
