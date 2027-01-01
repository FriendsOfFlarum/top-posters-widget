<?php

/*
 * This file is part of fof/top-posters-widget.
 *
 * Copyright (c) 2021 FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\TopPosters;

use FoF\ForumWidgets\SafeCacheRepositoryAdapter;
use Carbon\Carbon;
use Flarum\Extension\ExtensionManager;
use Flarum\Post\CommentPost;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\TopPosters\Job\RefreshTopPosters;
use Illuminate\Contracts\Cache\Repository as IlluminateCache;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Support\Str;

class UserRepository
{
    private const CACHE_KEY = 'fof-top-posters-widget.top_posters';

    /** Exists while the counts are fresh. Without it they are still served, and a job counts again. */
    private const FRESH_KEY = self::CACHE_KEY.'.fresh';

    /** The token of the job that is to count again. Without it, that job's count is out of date. */
    private const REFRESHING_KEY = self::CACHE_KEY.'.refreshing';

    private const FRESH_FOR = 43200;

    /** Past this the page request counts again itself, in case no worker is running the jobs. */
    private const KEEP_FOR = 86400;

    /** Past this another job is queued, in case that one failed. */
    private const REFRESH_WITHIN = 3600;

    private ?array $memo = null;

    public function __construct(
        protected SafeCacheRepositoryAdapter $cache,
        protected SettingsRepositoryInterface $settings,
        protected IlluminateCache $illuminateCache,
        protected ExtensionManager $extensions,
        protected Queue $queue
    ) {}

    /**
     * @return array<int, int> Post counts by user ID.
     */
    public function getTopPosters(): array
    {
        return $this->memo ??= $this->cachedTopPosters();
    }

    protected function cachedTopPosters(): array
    {
        $counts = $this->cache->remember(self::CACHE_KEY, self::KEEP_FOR, function (): array {
            $counts = $this->countTopPosters();

            $this->markFresh();
            $this->illuminateCache->forget(self::REFRESHING_KEY);

            return $counts;
        });

        if ($counts === null) {
            return [];
        }

        $token = Str::random();

        if (
            !$this->illuminateCache->has(self::FRESH_KEY)
            && $this->illuminateCache->add(self::REFRESHING_KEY, $token, self::REFRESH_WITHIN)
        ) {
            $this->queue->push(new RefreshTopPosters($token));

            // The sync queue has already run the job.
            return $this->illuminateCache->get(self::CACHE_KEY, $counts);
        }

        return $counts;
    }

    public function refreshTopPosters(string $token): void
    {
        if ($this->illuminateCache->get(self::REFRESHING_KEY) !== $token) {
            return;
        }

        $counts = $this->countTopPosters();

        // Someone may have been suspended while it counted.
        if ($this->illuminateCache->get(self::REFRESHING_KEY) !== $token) {
            return;
        }

        $this->illuminateCache->put(self::CACHE_KEY, $counts, self::KEEP_FOR);
        $this->markFresh();
        $this->illuminateCache->forget(self::REFRESHING_KEY);
    }

    protected function markFresh(): void
    {
        $this->illuminateCache->put(self::FRESH_KEY, true, self::FRESH_FOR);
    }

    protected function countTopPosters(): array
    {
        $excludeGroups = $this->getExcludeGroups();

        $query = CommentPost::query()
            ->selectRaw('user_id, count(id) as count')
            // Those of deleted users have none.
            ->whereNotNull('user_id')
            ->where('created_at', '>', Carbon::now()->subMonth())
            ->groupBy('user_id')
            ->orderBy('count', 'desc')
            ->limit(5)
            ->toBase();

        if (!empty($excludeGroups)) {
            $query->whereNotIn('user_id', function ($q) use ($excludeGroups) {
                $q->select('user_id')
                    ->from('group_user')
                    ->whereIn('group_id', $excludeGroups);
            });
        }

        if ($this->extensions->isEnabled('flarum-suspend')) {
            $query->whereNotIn('user_id', function ($q) {
                $q->select('id')
                    ->from('users')
                    ->where('suspended_until', '>', Carbon::now());
            });
        }

        return $query->get()
            ->sortByDesc('count')
            ->mapWithKeys(function (\stdClass $post) {
                return [$post->user_id => (int) $post->count];
            })
            ->toArray();
    }

    protected function getExcludeGroups(): array
    {
        return array_map('intval', json_decode($this->settings->get('fof-top-posters-widget.excludeGroups'), true) ?? []);
    }

    public function clearTopPosterCache(): bool
    {
        $this->expireTopPosters();

        return $this->illuminateCache->forget(self::CACHE_KEY);
    }

    /** The counts are still served until a job has made them again. */
    public function expireTopPosters(): void
    {
        $this->memo = null;

        $this->illuminateCache->forget(self::FRESH_KEY);
        $this->illuminateCache->forget(self::REFRESHING_KEY);
    }

    public function removeTopPoster(int $userId): void
    {
        // A count being made may be about to add them.
        $this->illuminateCache->forget(self::REFRESHING_KEY);

        $counts = $this->illuminateCache->get(self::CACHE_KEY);

        if (!isset($counts[$userId])) {
            return;
        }

        unset($counts[$userId]);

        $this->expireTopPosters();
        $this->illuminateCache->put(self::CACHE_KEY, $counts, self::KEEP_FOR);
    }
}
