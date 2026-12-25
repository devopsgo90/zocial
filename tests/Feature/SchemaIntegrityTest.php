<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\Like;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_friend_ids_is_symmetric_and_excludes_self(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        Friendship::create([
            'sender_id' => $a->id,
            'receiver_id' => $b->id,
            'status' => Friendship::STATUS_ACCEPTED,
            'accepted_at' => now(),
        ]);

        $this->assertSame([$b->id], $a->friendIds());
        $this->assertSame([$a->id], $b->friendIds());
        $this->assertTrue($a->isFriendsWith($b));
    }

    public function test_pending_friendships_are_not_friends(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id]);

        $this->assertEmpty($a->friendIds());
        $this->assertFalse($a->isFriendsWith($b));
    }

    public function test_feed_visibility_gates_friends_only_posts(): void
    {
        $author = User::factory()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();

        Friendship::create([
            'sender_id' => $author->id, 'receiver_id' => $friend->id,
            'status' => Friendship::STATUS_ACCEPTED, 'accepted_at' => now(),
        ]);

        $public = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);
        $friendsOnly = Post::factory()->for($author, 'user')->create(['visibility' => 'friends']);
        $private = Post::factory()->for($author, 'user')->create(['visibility' => 'private']);

        $strangerVisible = Post::visibleTo($stranger)->pluck('id');
        $friendVisible = Post::visibleTo($friend)->pluck('id');
        $authorVisible = Post::visibleTo($author)->pluck('id');

        $this->assertTrue($strangerVisible->contains($public->id));
        $this->assertFalse($strangerVisible->contains($friendsOnly->id));
        $this->assertFalse($strangerVisible->contains($private->id));
        $this->assertTrue($friendVisible->contains($friendsOnly->id));
        $this->assertTrue($authorVisible->contains($private->id));
    }

    public function test_user_cannot_like_same_post_twice(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create();

        Like::create(['user_id' => $user->id, 'likeable_id' => $post->id, 'likeable_type' => Post::class]);

        $this->expectException(UniqueConstraintViolationException::class);
        Like::create(['user_id' => $user->id, 'likeable_id' => $post->id, 'likeable_type' => Post::class]);
    }

    public function test_force_deleting_user_cascades(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user, 'user')->create();
        Comment::factory()->for($post)->create(['user_id' => $user->id]);
        Like::create(['user_id' => $user->id, 'likeable_id' => $post->id, 'likeable_type' => Post::class]);

        $user->forceDelete();

        $this->assertSame(0, Post::count());
        $this->assertSame(0, Comment::count());
        $this->assertSame(0, Like::count());
    }

    public function test_one_to_one_conversation_deduplicates(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $first = Conversation::oneToOne($a, $b);
        $second = Conversation::oneToOne($b, $a);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Conversation::count());
    }

    public function test_unread_message_count_respects_last_read(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $conv = Conversation::oneToOne($a, $b);

        Message::create(['conversation_id' => $conv->id, 'sender_id' => $b->id, 'body' => 'one']);
        Message::create(['conversation_id' => $conv->id, 'sender_id' => $b->id, 'body' => 'two']);

        $this->assertSame(2, $conv->unreadCountFor($a));

        $conv->members()->updateExistingPivot($a->id, ['last_read_at' => now()]);
        Message::forceCreate([
            'conversation_id' => $conv->id,
            'sender_id' => $b->id,
            'body' => 'three',
            'created_at' => now()->addSeconds(5),
        ]);

        $this->assertSame(1, $conv->unreadCountFor($a));
        $this->assertSame(0, $conv->unreadCountFor($b));
    }

    public function test_group_slug_is_generated_and_unique(): void
    {
        $creator = User::factory()->create();
        $g1 = Group::factory()->create(['name' => 'Design Hub', 'slug' => null, 'creator_id' => $creator->id]);
        $g2 = Group::factory()->create(['name' => 'Design Hub', 'slug' => null, 'creator_id' => $creator->id]);

        $this->assertSame('design-hub', $g1->slug);
        $this->assertSame('design-hub-2', $g2->slug);
    }
}
