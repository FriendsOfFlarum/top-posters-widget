<?php

/*
 * This file is part of fof/top-posters-widget.
 *
 * Copyright (c) 2021 FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\TopPosters\Tests\integration;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\TopPosters\Job\RefreshTopPosters;
use FoF\TopPosters\UserRepository;
use Illuminate\Contracts\Queue\Queue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

class RefreshTopPostersTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-suspend', 'fof-forum-widgets-core', 'fof-top-posters-widget');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'poster', 'email' => 'poster@machine.local', 'is_email_confirmed' => 1],
                ['id' => 4, 'username' => 'lurker', 'email' => 'lurker@machine.local', 'is_email_confirmed' => 1],
                ['id' => 5, 'username' => 'suspended', 'email' => 'suspended@machine.local', 'is_email_confirmed' => 1, 'suspended_until' => Carbon::now()->addYear()],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Test', 'user_id' => 2, 'comment_count' => 4],
            ],
            Post::class => [
                $this->comment(1, 2),
                $this->comment(2, 2),
                $this->comment(3, 3),
                $this->comment(4, 5),
            ],
        ]);
    }

    private function comment(int $id, int $userId): array
    {
        return ['id' => $id, 'discussion_id' => 1, 'number' => $id, 'user_id' => $userId, 'type' => 'comment', 'content' => '<t><p>a</p></t>', 'created_at' => Carbon::now()->subWeek()];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** As the next request sees it: each has an instance of its own. */
    private function topPosters(): array
    {
        return $this->app()->getContainer()->make(UserRepository::class)->getTopPosters();
    }

    private function post(int $userId): void
    {
        $this->database()->table('posts')->insert($this->comment(10 + $userId, $userId));
    }

    private function suspend(int $userId, ?Carbon $until): void
    {
        $response = $this->send($this->request('PATCH', "/api/users/$userId", [
            'authenticatedAs' => 1,
            'json' => ['data' => ['attributes' => ['suspendedUntil' => $until?->toIso8601String()]]],
        ]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
    }

    /** Stands in for a queue with a worker, which runs its jobs later. Collects this extension's. */
    private function queueJobs(): \ArrayObject
    {
        $jobs = new \ArrayObject();
        $queue = $this->createStub(Queue::class);
        $queue->method('push')->willReturnCallback(function ($job) use ($jobs) {
            if ($job instanceof RefreshTopPosters) {
                $jobs[] = $job;
            }
        });
        $this->app()->getContainer()->instance(Queue::class, $queue);

        return $jobs;
    }

    #[Test]
    public function the_list_is_kept_until_it_expires()
    {
        $this->assertEquals([2 => 2, 3 => 1], $this->topPosters());

        $this->post(4);

        $this->assertEquals([2 => 2, 3 => 1], $this->topPosters());
    }

    #[Test]
    public function an_expired_list_is_served_while_one_job_refreshes_it()
    {
        $jobs = $this->queueJobs();

        $this->topPosters();
        $this->post(4);

        Carbon::setTestNow(Carbon::now()->addHours(13));

        $this->assertEquals([2 => 2, 3 => 1], $this->topPosters());
        $this->assertEquals([2 => 2, 3 => 1], $this->topPosters());
        $this->assertCount(1, $jobs);

        $this->app()->getContainer()->call([$jobs[0], 'handle']);

        $this->assertEquals([2 => 2, 3 => 1, 4 => 1], $this->topPosters());
        $this->assertCount(1, $jobs);

        Carbon::setTestNow(Carbon::now()->addHours(13));
        $this->topPosters();

        $this->assertCount(2, $jobs);
    }

    #[Test]
    public function an_expired_list_is_counted_again_when_no_worker_refreshes_it()
    {
        $this->queueJobs();

        $this->topPosters();
        $this->post(4);

        Carbon::setTestNow(Carbon::now()->addHours(25));

        $this->assertEquals([2 => 2, 3 => 1, 4 => 1], $this->topPosters());
    }

    #[Test]
    public function the_sync_queue_refreshes_an_expired_list_at_once()
    {
        $this->topPosters();
        $this->post(4);

        Carbon::setTestNow(Carbon::now()->addHours(13));

        $this->assertEquals([2 => 2, 3 => 1, 4 => 1], $this->topPosters());
    }

    #[Test]
    public function suspending_a_top_poster_removes_them_at_once()
    {
        $jobs = $this->queueJobs();
        $this->topPosters();

        $this->suspend(2, Carbon::now()->addWeek());

        $this->assertEquals([3 => 1], $this->topPosters());
        $this->assertCount(1, $jobs);
    }

    #[Test]
    public function suspending_anyone_else_keeps_the_list()
    {
        $jobs = $this->queueJobs();
        $this->topPosters();

        $this->suspend(4, Carbon::now()->addWeek());

        $this->assertEquals([2 => 2, 3 => 1], $this->topPosters());
        $this->assertCount(0, $jobs);
    }

    #[Test]
    public function lifting_a_suspension_refreshes_the_list()
    {
        $this->topPosters();

        $this->suspend(5, null);

        $this->assertEquals([2 => 2, 3 => 1, 5 => 1], $this->topPosters());
    }

    #[Test]
    #[TestWith([2, [3 => 1, 4 => 3]], 'on the list')]
    #[TestWith([4, [2 => 2, 3 => 1]], 'about to enter it')]
    public function a_count_made_before_a_suspension_does_not_undo_it(int $userId, array $expected)
    {
        $jobs = $this->queueJobs();
        $this->topPosters();
        $this->database()->table('posts')->insert([$this->comment(20, 4), $this->comment(21, 4), $this->comment(22, 4)]);

        Carbon::setTestNow(Carbon::now()->addHours(13));
        $this->topPosters();

        $suspended = false;
        $this->database()->listen(function ($query) use (&$suspended, $userId) {
            if (! $suspended && str_contains($query->sql, 'count(id) as count')) {
                $suspended = true;
                User::query()->findOrFail($userId)->forceFill(['suspended_until' => Carbon::now()->addWeek()])->save();
            }
        });

        $this->app()->getContainer()->call([$jobs[0], 'handle']);

        $this->assertTrue($suspended);
        $this->assertArrayNotHasKey($userId, $this->topPosters());

        $this->assertCount(2, $jobs);
        $this->app()->getContainer()->call([$jobs[1], 'handle']);
        $this->assertEquals($expected, $this->topPosters());
    }

    #[Test]
    public function another_job_is_queued_when_one_fails()
    {
        $jobs = $this->queueJobs();
        $this->topPosters();

        Carbon::setTestNow(Carbon::now()->addHours(13));
        $this->topPosters();
        Carbon::setTestNow(Carbon::now()->addHours(2));
        $this->topPosters();

        $this->assertCount(2, $jobs);
    }

    #[Test]
    public function posts_of_deleted_users_are_not_ranked()
    {
        $this->database()->table('posts')->where('user_id', 2)->update(['user_id' => null]);
        $this->database()->table('users')->where('id', 5)->update(['suspended_until' => null]);

        $this->assertEquals([3 => 1, 5 => 1], $this->topPosters());
    }
}
