<?php

/*
 * This file is part of fof/top-posters-widget.
 *
 * Copyright (c) 2021 FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\TopPosters\Job;

use Flarum\Queue\AbstractJob;
use FoF\TopPosters\UserRepository;

class RefreshTopPosters extends AbstractJob
{
    public function __construct(protected string $token)
    {
        parent::__construct();
    }

    public function handle(UserRepository $repository): void
    {
        $repository->refreshTopPosters($this->token);
    }
}
