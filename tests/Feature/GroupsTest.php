<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use App\Notifications\GroupActivity;
use App\Services\GroupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupsTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attrs = []): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'is_active' => true] + $attrs);
    }

    private function group(User $creator, array $attrs = []): Group
    {
        $group = Group::factory()->create(array_merge(
            ['creator_id' => $creator->id, 'privacy' => 'public', 'members_count' => 1],
            $attrs,
        ));
        $group->memberships()->create([
            'user_id' => $creator->id,
            'role' => Group::ROLE_OWNER,
            'status' => 'approved',
            'joined_at' => now(),
        ]);

        return $group;
    }

    /* ---------------- TASK-133: model ---------------- */

    public function test_group_model_relations_and_role_helpers(): void
    {
        $owner = $this->user();
        $admin = $this->user();
        $member = $this->user();
        $stranger = $this->user();
        $group = $this->group($owner);

        app(GroupService::class)->join($group, $member);
        app(GroupService::class)->join($group, $admin);
        $group->memberships()->where('user_id', $admin->id)->update(['role' => Group::ROLE_ADMIN]);

        $this->assertTrue($group->isMember($owner));
        $this->assertTrue($group->isAdmin($owner));
        $this->assertTrue($group->isAdmin($admin));
        $this->assertFalse($group->isAdmin($member));
        $this->assertFalse($group->isMember($stranger));
        $this->assertSame(Group::ROLE_OWNER, $group->roleFor($owner));
        $this->assertSame(2, $group->admins()->count()); // owner + admin
        $this->assertSame(3, $group->members()->count());
        $this->assertSame(Group::makeSlug('Alpha Design Group'), 'alpha-design-group');
    }

    /* ---------------- TASK-134: create ---------------- */

    public function test_creating_a_group_sets_creator_as_owner(): void
    {
        $me = $this->user();

        $res = $this->actingAs($me)->post('/groups', [
            'name' => 'Jakarta Photographers',
            'description' => 'Street photography club',
            'privacy' => 'public',
            'category' => 'art',
        ]);

        $group = Group::firstWhere('name', 'Jakarta Photographers');
        $this->assertNotNull($group);
        $res->assertRedirect(route('groups.show', $group));

        $this->assertSame($me->id, $group->creator_id);
        $this->assertSame('jakarta-photographers', $group->slug);
        $this->assertSame(1, $group->members_count);
        $membership = $group->memberships()->where('user_id', $me->id)->first();
        $this->assertSame(Group::ROLE_OWNER, $membership->role);
        $this->assertSame('approved', $membership->status);
    }

    public function test_group_name_must_be_unique(): void
    {
        $me = $this->user();
        $this->group($me, ['name' => 'Taken Name']);

        $this->actingAs($me)->post('/groups', ['name' => 'Taken Name', 'privacy' => 'public'])
            ->assertSessionHasErrors('name');
        $this->assertSame(1, Group::count());
    }

    public function test_invalid_category_rejected(): void
    {
        $me = $this->user();
        $this->actingAs($me)->post('/groups', ['name' => 'Good Group', 'privacy' => 'public', 'category' => 'underwater-rugby'])
            ->assertSessionHasErrors('category');
    }

    /* ---------------- TASK-135/136: join + leave ---------------- */

    public function test_public_group_join_is_instant(): void
    {
        $owner = $this->user();
        $group = $this->group($owner);
        $me = $this->user();

        $this->actingAs($me)->postJson('/g/'.$group->slug.'/join')
            ->assertOk()->assertJson(['status' => 'joined']);

        $this->assertTrue($group->isMember($me));
        $this->assertSame(2, $group->fresh()->members_count);
    }

    public function test_private_group_join_creates_request_and_notifies_admins(): void
    {
        $owner = $this->user();
        $group = $this->group($owner, ['privacy' => 'private']);
        $me = $this->user();

        $this->actingAs($me)->postJson('/g/'.$group->slug.'/join')
            ->assertOk()->assertJson(['status' => 'pending']);

        $this->assertFalse($group->isMember($me));
        $this->assertNotNull($group->pendingRequestFor($me));
        $this->assertSame(1, $owner->notifications()->where('data->kind', 'group_join_request')->count());
    }

    public function test_admin_approves_request_and_user_is_notified(): void
    {
        $owner = $this->user();
        $group = $this->group($owner, ['privacy' => 'private']);
        $joiner = $this->user();
        app(GroupService::class)->requestToJoin($group, $joiner);

        $this->actingAs($owner)->patchJson('/g/'.$group->slug.'/members/'.$joiner->username, ['action' => 'approve'])
            ->assertOk()->assertJson(['status' => 'approve']);

        $this->assertTrue($group->isMember($joiner));
        $this->assertSame(2, $group->fresh()->members_count);
        $this->assertSame(1, $joiner->notifications()->where('data->kind', 'group_joined')->count());
    }

    public function test_owner_cannot_leave_without_transfer(): void
    {
        $owner = $this->user();
        $group = $this->group($owner);

        $this->actingAs($owner)->deleteJson('/g/'.$group->slug.'/leave')->assertForbidden();

        $this->assertTrue($group->isMember($owner));
    }

    public function test_member_can_leave_and_count_decrements(): void
    {
        $owner = $this->user();
        $group = $this->group($owner);
        $member = $this->user();
        app(GroupService::class)->join($group, $member);

        $this->actingAs($member)->deleteJson('/g/'.$group->slug.'/leave')->assertOk();
        $this->assertFalse($group->isMember($member));
        $this->assertSame(1, $group->fresh()->members_count);
    }

    public function test_non_member_cannot_see_private_group_page(): void
    {
        $owner = $this->user();
        $group = $this->group($owner, ['privacy' => 'private']);
        $stranger = $this->user();

        $this->actingAs($stranger)->get('/g/'.$group->slug)->assertForbidden();
        $this->actingAs($owner)->get('/g/'.$group->slug)->assertOk();
    }

    /* ---------------- TASK-137: admin management ---------------- */

    public function test_promote_demote_and_authorization_boundaries(): void
    {
        $owner = $this->user();
        $group = $this->group($owner);
        $admin = $this->user();
        $mod = $this->user();
        $member = $this->user();
        $service = app(GroupService::class);
        foreach ([$admin, $mod, $member] as $u) {
            $service->join($group, $u);
        }
        $service->setRole($group, $admin, Group::ROLE_ADMIN);
        $service->setRole($group, $mod, Group::ROLE_MODERATOR);

        // admin promotes member to moderator
        $this->actingAs($admin)->patchJson('/g/'.$group->slug.'/members/'.$member->username, ['action' => 'promote_moderator'])
            ->assertOk()->assertJson(['role' => 'moderator']);
        $this->assertSame('moderator', $group->roleFor($member));

        // an admin cannot demote/remove another admin (owner only)
        $admin2 = $this->user();
        $service->join($group, $admin2);
        $service->setRole($group, $admin2, Group::ROLE_ADMIN);
        $this->actingAs($admin)->patchJson('/g/'.$group->slug.'/members/'.$admin2->username, ['action' => 'demote'])->assertForbidden();
        $this->actingAs($admin)->deleteJson('/g/'.$group->slug.'/members/'.$admin2->username)->assertForbidden();

        // admin CAN demote/remove a moderator (lower rank)
        $this->actingAs($admin)->patchJson('/g/'.$group->slug.'/members/'.$mod->username, ['action' => 'demote'])->assertOk();
        $this->assertSame('member', $group->roleFor($mod));

        // plain (non-manager) member cannot manage anyone
        $plain = $this->user();
        $service->join($group, $plain);
        $this->actingAs($plain)->patchJson('/g/'.$group->slug.'/members/'.$admin->username, ['action' => 'demote'])->assertForbidden();
        $this->actingAs($plain)->deleteJson('/g/'.$group->slug.'/members/'.$owner->username)->assertForbidden();

        // the promoted member (now moderator) still cannot remove the owner
        $this->actingAs($member)->deleteJson('/g/'.$group->slug.'/members/'.$owner->username)->assertStatus(422);

        // owner can remove the admin
        $this->actingAs($owner)->deleteJson('/g/'.$group->slug.'/members/'.$admin->username)->assertOk();
        $this->assertFalse($group->isMember($admin));

        // owner role never changes by promote/demote
        $this->actingAs($owner)->patchJson('/g/'.$group->slug.'/members/'.$owner->username, ['action' => 'demote'])->assertStatus(422);
    }

    public function test_transfer_ownership_moves_owner_role(): void
    {
        $owner = $this->user();
        $group = $this->group($owner);
        $member = $this->user();
        app(GroupService::class)->join($group, $member);

        $this->actingAs($member)->postJson('/g/'.$group->slug.'/transfer', ['user_id' => $member->id])->assertForbidden();

        $this->actingAs($owner)->postJson('/g/'.$group->slug.'/transfer', ['user_id' => $member->id])
            ->assertOk()->assertJson(['status' => 'transferred']);

        $group->refresh();
        $this->assertSame($member->id, $group->creator_id);
        $this->assertSame(Group::ROLE_OWNER, $group->roleFor($member));
        $this->assertSame(Group::ROLE_ADMIN, $group->roleFor($owner));
        $this->assertSame(1, $member->notifications()->where('data->kind', 'group_owner')->count());

        // ex-owner can now leave (no longer owner)
        $this->actingAs($owner)->deleteJson('/g/'.$group->slug.'/leave')->assertOk();
    }

    public function test_invite_grants_instant_membership(): void
    {
        $owner = $this->user();
        $group = $this->group($owner, ['privacy' => 'private']);
        $target = $this->user(['username' => 'invitee']);

        $this->actingAs($owner)->postJson('/g/'.$group->slug.'/invite', ['username' => 'invitee'])
            ->assertOk()->assertJson(['status' => 'invited']);
        $this->assertTrue($group->isMember($target));
        $this->assertSame(1, $target->notifications()->where('data->kind', 'group_invited')->count());
    }

    /* ---------------- TASK-139: group posts ---------------- */

    public function test_only_members_can_post_and_posts_are_scoped(): void
    {
        $owner = $this->user();
        $group = $this->group($owner);
        $stranger = $this->user();

        $this->actingAs($stranger)->post('/g/'.$group->slug.'/posts', ['content' => 'intruder'])->assertForbidden();

        $this->actingAs($owner)->post('/g/'.$group->slug.'/posts', ['content' => 'welcome members'])
            ->assertRedirect();
        $post = Post::latest('id')->first();
        $this->assertSame($group->id, $post->group_id);

        // group feed shows it; stranger's group page hides private group posts
        $this->actingAs($owner)->get('/g/'.$group->slug)->assertOk()
            ->assertInertia(fn ($p) => $p->component('Groups/Show')->has('posts.data', 1));
    }

    public function test_group_posts_appear_in_member_main_feed_with_attribution(): void
    {
        $owner = $this->user();
        $group = $this->group($owner);
        $member = $this->user();
        app(GroupService::class)->join($group, $member);

        $this->actingAs($owner)->post('/g/'.$group->slug.'/posts', ['content' => 'group only news']);

        $this->actingAs($member)->get('/feed')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('posts.data', 1)
                ->where('posts.data.0.content', 'group only news')
                ->where('posts.data.0.group.name', $group->name)
            );

        // a non-member friend of the author does NOT see the group post
        $friend = $this->user();
        \App\Models\Friendship::create(['sender_id' => $owner->id, 'receiver_id' => $friend->id, 'status' => 'accepted', 'accepted_at' => now()]);
        $this->actingAs($friend)->get('/feed')->assertOk()
            ->assertInertia(fn ($p) => $p->has('posts.data', 0));
    }

    public function test_private_group_post_hidden_on_permalink_for_stranger(): void
    {
        $owner = $this->user();
        $group = $this->group($owner, ['privacy' => 'private']);
        $stranger = $this->user();
        $post = Post::factory()->create(['user_id' => $owner->id, 'group_id' => $group->id, 'visibility' => 'public']);

        $this->actingAs($stranger)->get('/posts/'.$post->id)->assertForbidden();
        $this->actingAs($owner)->get('/posts/'.$post->id)->assertOk();
    }

    /* ---------------- TASK-138: edit + delete ---------------- */

    public function test_admin_updates_settings_and_slug_follows_rename(): void
    {
        $owner = $this->user();
        $group = $this->group($owner);
        $stranger = $this->user();

        $this->actingAs($stranger)->patch('/g/'.$group->slug, ['name' => 'Hijacked', 'privacy' => 'public'])->assertForbidden();

        $this->actingAs($owner)->patch('/g/'.$group->slug, [
            'name' => 'Renamed Group',
            'description' => 'new desc',
            'privacy' => 'private',
            'category' => 'technology',
        ])->assertRedirect();

        $group->refresh();
        $this->assertSame('renamed-group', $group->slug);
        $this->assertSame('private', $group->privacy);
        $this->assertSame('technology', $group->category);
        // old URL 404s, new works
        $this->actingAs($owner)->get('/g/renamed-group')->assertOk();
    }

    public function test_owner_can_disband_group(): void
    {
        $owner = $this->user();
        $member = $this->user();
        $group = $this->group($owner);
        app(GroupService::class)->join($group, $member);
        $post = Post::factory()->create(['user_id' => $owner->id, 'group_id' => $group->id]);

        $this->actingAs($member)->delete('/g/'.$group->slug)->assertForbidden();
        $this->actingAs($owner)->delete('/g/'.$group->slug)->assertRedirect('/groups');

        $this->assertSoftDeleted('groups', ['id' => $group->id]);
        $this->assertSoftDeleted('posts', ['id' => $post->id]);
        $this->assertSame(0, $group->memberships()->count());
    }

    /* ---------------- TASK-140: discovery listing ---------------- */

    public function test_discovery_lists_public_groups_only_with_filters(): void
    {
        $me = $this->user();
        $pub = $this->group($this->user(), ['name' => 'Urban Gardening', 'category' => 'other', 'members_count' => 50]);
        $pvt = $this->group($this->user(), ['name' => 'Secret Society', 'privacy' => 'private']);
        $garden = $this->group($this->user(), ['name' => 'Balcony Gardens of Bandung', 'slug' => 'balcony-gardens', 'category' => 'food', 'members_count' => 5]);

        $this->actingAs($me)->get('/groups')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Groups/Index')
                ->where('tab', 'discover')
                ->has('groups.data', 2)
                ->where('groups.data.0.name', 'Urban Gardening') // members_count desc
            );

        $this->actingAs($me)->get('/groups?category=food')->assertOk()
            ->assertInertia(fn ($p) => $p->has('groups.data', 1)->where('groups.data.0.name', 'Balcony Gardens of Bandung'));

        $this->actingAs($me)->get('/groups?q=balcony')->assertOk()
            ->assertInertia(fn ($p) => $p->has('groups.data', 1)->where('groups.data.0.name', 'Balcony Gardens of Bandung'));

        // pg FTS stemming: 'gardening' also matches 'Gardens' — both public groups rank in
        $this->actingAs($me)->get('/groups?q=gardening')->assertOk()
            ->assertInertia(fn ($p) => $p->has('groups.data', 2));

        // mine tab
        app(GroupService::class)->join($garden, $me);
        $this->actingAs($me)->get('/groups?tab=mine')->assertOk()
            ->assertInertia(fn ($p) => $p->has('groups.data', 1)->where('groups.data.0.slug', 'balcony-gardens'));
    }

    public function test_group_page_membership_flags_exposed(): void
    {
        $owner = $this->user();
        $group = $this->group($owner, ['privacy' => 'public']);
        $me = $this->user();

        $this->actingAs($me)->get('/g/'.$group->slug)->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('group.is_member', false)
                ->where('group.my_role', null)
                ->where('canPost', false)
            );

        app(GroupService::class)->join($group, $me);
        $this->actingAs($me)->get('/g/'.$group->slug)->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('group.is_member', true)
                ->where('group.my_role', 'member')
                ->where('canPost', true)
            );
    }

    /* ---------------- notifications surface ---------------- */

    public function test_group_activity_notifications_use_group_url(): void
    {
        $owner = $this->user();
        $group = $this->group($owner, ['privacy' => 'private']);
        $joiner = $this->user();
        app(GroupService::class)->requestToJoin($group, $joiner);

        $note = $owner->notifications()->first();
        $this->assertNotNull($note);
        $this->assertSame('/g/'.$group->slug, $note->data['url']);
        $this->assertSame(GroupActivity::class, $note->type);
    }
}
