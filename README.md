# FoF Top Posters Widget

![License](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square) [![Latest Stable Version](https://img.shields.io/packagist/v/fof/top-posters-widget.svg?style=flat-square)](https://packagist.org/packages/fof/top-posters-widget) [![Total Downloads](https://img.shields.io/packagist/dt/fof/top-posters-widget.svg?style=flat-square)](https://packagist.org/packages/fof/top-posters-widget)

A [Flarum](http://flarum.org) extension. Top Posters in the past month Widget.

![flarum lan_ (5)](https://user-images.githubusercontent.com/20267363/127893614-e4874003-4a2f-451d-9f84-37cebc4430ed.png)

## Installation

This will also install [Forum Widgets Core](https://github.com/FriendsOfFlarum/forum-widgets-core) as it relies on it.

Install with composer:

```sh
composer require fof/top-posters-widget:"*"
```

## Updating

```sh
composer update fof/top-posters-widget:"*" --with-dependencies
php flarum migrate
php flarum cache:clear
```

## How the list is kept up to date

The posts of the past month are counted every 12 hours, and again when a listed member is suspended or a suspension is lifted. When a count is due, a queued job makes it while visitors still get the previous list, so on a forum with a queue worker no page normally waits for it. On the `sync` queue, one page load does. Pages also wait when there is no previous list: the first time, after clearing the cache or changing the excluded groups, and when it is more than 24 hours old.

The members come with the page. Forum Widgets Core's setting to prefer loading data with the initial page response also shows the widget to those who may not search users.

## Links

- [Packagist](https://packagist.org/packages/fof/top-posters-widget)
- [GitHub](https://github.com/FriendsOfFlarum/top-posters-widget)
- [Discuss](https://discuss.flarum.org/d/39067)
