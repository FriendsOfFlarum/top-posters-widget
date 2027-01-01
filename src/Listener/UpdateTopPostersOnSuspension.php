<?php

namespace FoF\TopPosters\Listener;

use Carbon\Carbon;
use Flarum\User\User;
use FoF\TopPosters\UserRepository;

/**
 * On the model rather than core's `Saving` event, which comes before the save:
 * a count made in between would still go by the old suspension.
 */
class UpdateTopPostersOnSuspension
{
    public function __construct(private UserRepository $repository) {}

    public function handle(User $user): void
    {
        if (! $user->wasChanged('suspended_until')) {
            return;
        }

        $until = $user->getAttribute('suspended_until');

        if ($until && Carbon::parse($until)->isFuture()) {
            $this->repository->removeTopPoster($user->id);
        } else {
            $this->repository->expireTopPosters();
        }
    }
}
