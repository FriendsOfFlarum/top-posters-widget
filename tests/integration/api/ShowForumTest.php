<?php

/*
 * This file is part of fof/top-posters-widget.
 *
 * Copyright (c) 2021 FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\TopPosters\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\Test;

class ShowForumTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-forum-widgets-core', 'fof-top-posters-widget');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'poster', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'email' => 'poster@machine.local', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Test', 'user_id' => 2, 'comment_count' => 3],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>a</p></t>', 'created_at' => Carbon::now()->subWeek()],
                ['id' => 2, 'discussion_id' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>b</p></t>', 'created_at' => Carbon::now()->subWeek()],
                ['id' => 3, 'discussion_id' => 1, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>c</p></t>', 'created_at' => Carbon::now()->subWeek()],
            ],
        ]);
    }

    #[Test]
    public function top_poster_counts_attribute_is_present()
    {
        $response = $this->send($this->request('GET', '/api', ['authenticatedAs' => 1]));

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);

        $this->assertArrayHasKey('fof-top-posters-widget.topPosterCounts', $json['data']['attributes']);
    }

    #[Test]
    public function top_poster_counts_reflect_post_counts()
    {
        $response = $this->send($this->request('GET', '/api', ['authenticatedAs' => 1]));

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        // JSON object keys are always strings after json_decode
        $counts = $json['data']['attributes']['fof-top-posters-widget.topPosterCounts'];

        // User 2 has 2 posts, user 3 has 1 post
        $this->assertArrayHasKey('2', $counts);
        $this->assertArrayHasKey('3', $counts);
        $this->assertGreaterThan($counts['3'], $counts['2']);
    }

    #[Test]
    public function raw_top_poster_counts_are_unformatted_integers()
    {
        $response = $this->send($this->request('GET', '/api', ['authenticatedAs' => 1]));

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);

        // Unformatted, so the frontend can rank by them: "1.00K" cannot be compared as a number.
        $this->assertSame(['2' => 2, '3' => 1], $json['data']['attributes']['fof-top-posters-widget.topPosterRawCounts']);
    }

    /** @return string[] */
    private function topPosterIds(?int $actorId): array
    {
        $response = $this->send($this->request('GET', '/api', $actorId ? ['authenticatedAs' => $actorId] : []));

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);

        return Arr::pluck(Arr::get($json, 'data.relationships.topPosters.data', []), 'id');
    }

    #[Test]
    public function top_posters_are_sent_with_the_forum()
    {
        $this->assertEqualsCanonicalizing(['2', '3'], $this->topPosterIds(1));
    }

    #[Test]
    public function top_posters_are_not_sent_to_those_who_cannot_search_users()
    {
        $this->assertSame([], $this->topPosterIds(null));
    }

    #[Test]
    public function preferring_initial_data_sends_top_posters_to_those_who_cannot_search_users()
    {
        $this->setting('fof-forum-widgets-core.prefer_data_with_initial_load', '1');

        $this->assertEqualsCanonicalizing(['2', '3'], $this->topPosterIds(null));
    }

    #[Test]
    public function preferring_initial_data_does_not_bypass_user_visibility()
    {
        $this->setting('fof-forum-widgets-core.prefer_data_with_initial_load', '1');
        $this->database()->table('group_permission')->where('permission', 'viewForum')->delete();

        $this->assertSame([], $this->topPosterIds(null));
        $this->assertSame(['2'], $this->topPosterIds(2));
    }

    #[Test]
    public function top_posters_come_with_their_groups_without_a_query_for_each()
    {
        $users = $posts = $memberships = [];

        foreach (range(11, 15) as $id) {
            $users[] = ['id' => $id, 'username' => "poster$id", 'email' => "poster$id@machine.local", 'is_email_confirmed' => 1];
            $memberships[] = ['user_id' => $id, 'group_id' => Group::MODERATOR_ID];

            foreach (range(1, 3) as $n) {
                $posts[] = ['id' => $id * 10 + $n, 'discussion_id' => 1, 'user_id' => $id, 'type' => 'comment', 'content' => '<t><p>a</p></t>', 'created_at' => Carbon::now()->subWeek()];
            }
        }

        $this->prepareDatabase([User::class => $users, Post::class => $posts, 'group_user' => $memberships]);

        $this->database()->enableQueryLog();
        $response = $this->send($this->request('GET', '/api', ['authenticatedAs' => 1]));
        $queries = Arr::pluck($this->database()->getQueryLog(), 'query');

        $included = Arr::where(
            json_decode($response->getBody()->getContents(), true)['included'],
            fn (array $resource) => $resource['type'] === 'users' && $resource['id'] >= 11
        );

        $this->assertCount(5, $included);
        foreach ($included as $user) {
            $this->assertSame([(string) Group::MODERATOR_ID], Arr::pluck($user['relationships']['groups']['data'], 'id'));
        }

        // One for the actor's groups, one for those of every top poster.
        $this->assertCount(2, Arr::where($queries, fn (string $sql) => str_contains($sql, 'group_user') && ! str_contains($sql, 'not in')));
    }

    #[Test]
    public function posts_older_than_one_month_are_excluded_from_counts()
    {
        $this->prepareDatabase([
            Post::class => [
                // Extra old post for user 3 — should NOT be counted
                ['id' => 4, 'discussion_id' => 1, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>old</p></t>', 'created_at' => Carbon::now()->subMonths(2)],
            ],
        ]);

        $response = $this->send($this->request('GET', '/api', ['authenticatedAs' => 1]));

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        $counts = $json['data']['attributes']['fof-top-posters-widget.topPosterCounts'];

        // User 3 still only has 1 recent post (the old one is excluded)
        $this->assertArrayHasKey('3', $counts);
        $this->assertEquals(1, $counts['3']);
    }

    #[Test]
    public function users_in_excluded_group_are_omitted_from_counts()
    {
        $this->prepareDatabase([
            'group_user' => [
                ['user_id' => 2, 'group_id' => Group::MODERATOR_ID],
            ],
        ]);

        $this->setting('fof-top-posters-widget.excludeGroups', json_encode([Group::MODERATOR_ID]));

        $response = $this->send($this->request('GET', '/api', ['authenticatedAs' => 1]));

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        $counts = $json['data']['attributes']['fof-top-posters-widget.topPosterCounts'];

        $this->assertArrayNotHasKey('2', $counts);
        $this->assertArrayHasKey('3', $counts);
    }
}
