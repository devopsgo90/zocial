<?php

namespace App\Enums;

enum AdPlacement: string
{
    case FeedBanner = 'feed_banner';

    case FeedVideo = 'feed_video';

    case SidebarBanner = 'sidebar_banner';

    case ExploreBanner = 'explore_banner';

    public function label(): string
    {
        return match ($this) {
            self::FeedBanner => 'Feed banner',
            self::FeedVideo => 'Feed video',
            self::SidebarBanner => 'Sidebar banner',
            self::ExploreBanner => 'Explore banner',
        };
    }
}