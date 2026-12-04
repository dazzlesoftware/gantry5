<?php
// Demonstration presets for Pulse (static fixtures only: manual particle content and the
// placeholder images in common/images/demo). Included by generate-layouts.php.

$GLOBALS['PULSE_DEMO'] = true;

$creators = [
    ['Nova Rivers', 'avatar-01.svg'], ['Kai Mercer', 'avatar-02.svg'], ['Juniper Vale', 'avatar-03.svg'],
    ['Orion Pike', 'avatar-04.svg'], ['Mira Chen', 'avatar-05.svg'], ['Leo Hart', 'avatar-06.svg'],
    ['Sam Okafor', 'avatar-07.svg'], ['Ada Brooks', 'avatar-08.svg'],
];
$videoTitles = [
    'Neon highway: one hour of synthwave driving', 'Pixel platformer devlog #7: wall jumps', 'Synth jam session #14: modular basics',
    'Warp drive ambience for deep focus', 'Generative painting timelapse: autumn sky', 'Arena tactics: positioning explained',
    'Speedrun route explained in ten minutes', 'Building a retro racing game in a weekend', 'Mapping a solar system from scratch',
    'Watercolour skies for absolute beginners', 'Mixing lo-fi beats on a laptop', 'Top ten plays of the season',
];
$liveTitles = [
    'Late night synth session — taking requests', 'Ranked climb to diamond, chill vibes', 'Painting a forest at dusk (live)',
    'Deep space ambience & community Q&A', 'Indie game marathon: day 3', 'Night drive radio: synthwave 24/7',
];
$shortTitles = ['One-take latte art', 'The perfect bounce loop', 'Hypnotic colour swirl', 'Sunset in 30 seconds', 'Espresso spiral, slowed down', 'Ball physics at dusk'];
$categories = [
    ['Just Chatting', '312K viewers', 'IRL'], ['Music', '84.1K viewers', 'Creative'], ['Retro Games', '41.7K viewers', 'Gaming'],
    ['Art & Design', '28.9K viewers', 'Creative'], ['Cooking', '19.2K viewers', 'Food'], ['Science & Tech', '16.5K viewers', 'Learning'],
    ['Strategy', '15.8K viewers', 'Gaming'], ['Travel', '12.3K viewers', 'IRL'], ['Fitness', '9.7K viewers', 'Sports'],
    ['Podcasts', '8.4K viewers', 'Talk'], ['Makers', '6.1K viewers', 'Creative'], ['Esports', '57.6K viewers', 'Gaming'],
];
$durations = ['12:48', '24:05', '8:31', '41:12', '15:00', '6:44', '19:27', '1:02:10', '9:58', '13:36', '7:21', '28:03'];
$ago = ['2 days ago', '5 hours ago', '1 week ago', '3 weeks ago', 'Yesterday', '4 days ago', '2 months ago', '6 days ago', '3 days ago', '10 hours ago', '1 month ago', '2 weeks ago'];
$views = ['84K views', '1.2M views', '12K views', '402K views', '9.8K views', '230K views', '61K views', '3.4K views', '118K views', '27K views', '845K views', '5.1K views'];
$viewers = ['12.4K', '3.1K', '842', '27.9K', '1.6K', '560'];

function demo_videos(int $count, array $creators, array $titles, array $durations, array $ago, array $views, string $img, int $offset = 0, bool $progress = false): array
{
    $items = [];
    for ($i = 0; $i < $count; $i++) {
        $n = ($i + $offset) % 12;
        $c = $creators[($i + $offset) % count($creators)];
        $item = [
            'title' => $titles[$n], 'link' => '#', 'image' => $img . sprintf('media/thumb-%02d.jpg', $n + 1), 'alt' => '',
            // The first six have a hover preview (generate-demo-media.mjs).
            'video' => $n < 6 ? $img . sprintf('media/video-%02d.mp4', $n + 1) : '',
            'status' => $n === 4 ? 'new' : ($n === 9 ? 'members' : ''), 'duration' => $durations[$n], 'views' => $views[$n], 'meta' => $ago[$n],
            'channel' => $c[0], 'channellink' => '#', 'avatar' => $img . $c[1], 'verified' => $n % 3 === 0 ? '1' : '0',
        ];
        if ($progress && $i % 3 === 1) {
            $item['progress'] = 35 + ($i * 7) % 60;
        }
        $items[] = $item;
    }
    return $items;
}

function demo_live(int $count, array $creators, array $titles, array $viewers, string $img): array
{
    $items = [];
    for ($i = 0; $i < $count; $i++) {
        $c = $creators[($i + 2) % count($creators)];
        $items[] = [
            'title' => $titles[$i % 6], 'link' => '#', 'image' => $img . sprintf('media/live-%02d.jpg', $i % 6 + 1), 'alt' => '',
            'video' => $img . sprintf('media/live-%02d.mp4', $i % 6 + 1),
            'status' => 'live', 'viewers' => $viewers[$i % 6], 'meta' => ['Music', 'Strategy', 'Art & Design', 'Just Chatting', 'Retro Games', 'Makers'][$i % 6],
            'channel' => $c[0], 'channellink' => '#', 'avatar' => $img . $c[1], 'verified' => $i % 2 ? '1' : '0',
        ];
    }
    return $items;
}

function demo_shorts(array $titles, string $img): array
{
    $items = [];
    foreach ($titles as $i => $t) {
        $items[] = ['title' => $t, 'link' => '#', 'image' => $img . sprintf('media/short-%02d.jpg', $i + 1), 'alt' => '', 'video' => $i < 2 ? $img . sprintf('media/short-%02d.mp4', $i + 1) : '', 'views' => ['2.1M', '880K', '64K', '1.4M', '312K', '97K'][$i] . ' views'];
    }
    return $items;
}

function demo_categories(int $count, array $categories, string $img): array
{
    $items = [];
    for ($i = 0; $i < $count; $i++) {
        $c = $categories[$i % 12];
        $items[] = ['title' => $c[0], 'link' => '#', 'image' => $img . sprintf('category-%02d.svg', $i % 12 + 1), 'alt' => '', 'meta' => $c[1], 'tags' => $c[2], 'status' => $i === 0 ? 'live' : ''];
    }
    return $items;
}

$chips = [];
foreach (['All', 'Live', 'Music', 'Gaming', 'Podcasts', 'Esports', 'Art & Design', 'Learning', 'Travel', 'Cooking', 'Science & Tech', 'Fitness', 'Comedy', 'Recently uploaded'] as $i => $t) {
    $chips[] = ['text' => $t, 'link' => '#', 'active' => $i === 0 ? '1' : '0'];
}

$following = [];
foreach (array_slice($creators, 0, 6) as $i => $c) {
    $following[] = ['text' => $c[0], 'link' => '#', 'image' => $img . $c[1], 'status' => $i < 3 ? 'live' : '', 'badge' => $i < 3 ? ['12.4K', '842', '3.1K'][$i] : '', 'subtitle' => $i < 3 ? ['Music', 'Art & Design', 'Strategy'][$i] : ''];
}
$followingNav = ['sidebarnav-3010' => ['title' => 'Following', 'attributes' => ['source' => 'manual', 'title' => 'Following', 'separator' => '1', 'visible' => 4, 'items' => $following]]];

$cardActions = [
    ['text' => 'Save to Watch later', 'icon' => 'fa-regular fa-clock', 'link' => '#'],
    ['text' => 'Add to playlist', 'icon' => 'fa-solid fa-list', 'link' => '#'],
    ['text' => 'Share', 'icon' => 'fa-solid fa-share', 'link' => '#'],
    ['divider' => '1'],
    ['text' => 'Not interested', 'icon' => 'fa-solid fa-ban', 'link' => '#'],
];

function demo_nav_rows(): array
{
    return [['sidebarnav-3001'], ['sidebarnav-3010'], ['sidebarnav-3002'], ['position-position-3003']];
}

// ---------------------------------------------------------------- Demo: Home
$home = layout(['name' => 'demo_home', 'image' => 'default', 'mainRows' => [
    ['categorynav-7001'],
    ['mediafeatured-7002'],
    ['mediacarousel-7003'],
    ['mediagrid-7004'],
    ['mediacarousel-7005'],
    ['categorycards-7006'],
    ['profilecards-7007'],
    ['system-messages-2002'],
    ['system-content-2003'],
]]);
$home['layout']['/container-main/'][0][0]['navsidebar 2'] = demo_nav_rows();
$home['content'] += $followingNav + [
    'categorynav-7001' => ['title' => 'Category Navigation', 'attributes' => ['label' => 'Filter by topic', 'items' => $chips]],
    'mediafeatured-7002' => ['title' => 'Featured', 'attributes' => ['eyebrow' => 'Featured live stream', 'player' => '1', 'autoplay' => '1', 'primarytext' => 'Open stream', 'secondarytext' => 'Browse live', 'secondarylink' => '#', 'upnext' => 3, 'upnexttitle' => 'Also live',
        'items' => array_merge(
            [['title' => 'Late night synth session — taking requests', 'link' => '#', 'image' => $img . 'media/featured.jpg', 'video' => $img . 'media/featured.mp4', 'alt' => '', 'status' => 'live', 'viewers' => '12.4K', 'views' => '12.4K watching', 'meta' => 'Music', 'channel' => 'Juniper Vale', 'channellink' => '#', 'avatar' => $img . 'avatar-03.svg', 'verified' => '1',
              'text' => 'Patching a modular synth from scratch and turning your requests into loops. Headphones recommended.']],
            array_slice(demo_live(4, $creators, $liveTitles, $viewers, $img), 1)
        )]],
    'mediacarousel-7003' => ['title' => 'Live now', 'attributes' => ['title' => 'Live now', 'titleicon' => 'fa-solid fa-tower-broadcast', 'linktext' => 'View all', 'link' => '#', 'items' => demo_live(6, $creators, $liveTitles, $viewers, $img), 'minwidth' => '18rem', 'actions' => $cardActions]],
    'mediagrid-7004' => ['title' => 'Recommended', 'attributes' => ['title' => 'Recommended for you', 'items' => demo_videos(12, $creators, $videoTitles, $durations, $ago, $views, $img, 0, true), 'rows' => 2, 'maxcolumns' => 4, 'actions' => $cardActions]],
    'mediacarousel-7005' => ['title' => 'Shorts', 'attributes' => ['title' => 'Shorts', 'titleicon' => 'fa-solid fa-bolt', 'ratio' => '9x16', 'layout' => 'overlay', 'show_avatar' => '0', 'show_channel' => '0', 'minwidth' => '11rem', 'items' => demo_shorts($shortTitles, $img)]],
    'categorycards-7006' => ['title' => 'Top categories', 'attributes' => ['title' => 'Top categories', 'linktext' => 'Browse all', 'link' => '#', 'items' => demo_categories(8, $categories, $img), 'maxcolumns' => 8]],
    'profilecards-7007' => ['title' => 'Creators to follow', 'attributes' => ['title' => 'Creators to follow', 'items' => array_map(static fn ($c, $i) => [
        'name' => $c[0], 'handle' => '@' . strtolower(str_replace(' ', '', $c[0])), 'link' => '#', 'avatar' => $img . $c[1], 'banner' => $img . sprintf('banner-%02d.svg', $i % 4 + 1),
        'description' => ['Modular synths and late-night jams.', 'Speedruns, routing and retro games.', 'Painting landscapes, one sky at a time.', 'Small builds and big repairs.'][$i],
        'followers' => ['128K followers', '54K followers', '312K followers', '9.4K followers'][$i], 'status' => $i === 0 ? 'live' : '', 'verified' => $i % 2 ? '0' : '1', 'buttontext' => 'Follow', 'buttonlink' => '#'], array_slice($creators, 2, 4), range(0, 3))]],
];
$layouts['demo_home'] = $home;

// ---------------------------------------------------------------- Demo: Browse
$browse = layout(['name' => 'demo_browse', 'image' => 'default', 'mainRows' => [
    ['sectionheader-7101'], ['categorynav-7102'], ['categorycards-7103'], ['mediagrid-7104'], ['system-messages-2002'], ['system-content-2003'],
]]);
$browse['layout']['/container-main/'][0][0]['navsidebar 2'] = demo_nav_rows();
$browse['content'] += $followingNav + [
    'sectionheader-7101' => ['title' => 'Browse', 'attributes' => ['title' => 'Browse', 'heading' => 'h1', 'size' => 'large', 'subtitle' => 'Find something live, or catch up on what you missed.']],
    'categorynav-7102' => ['title' => 'Category Navigation', 'attributes' => ['label' => 'Browse by', 'sticky' => '1', 'items' => [
        ['text' => 'Categories', 'icon' => 'fa-solid fa-shapes', 'link' => '#', 'active' => '1'], ['text' => 'Live channels', 'icon' => 'fa-solid fa-tower-broadcast', 'link' => '#'],
        ['text' => 'Videos', 'icon' => 'fa-solid fa-film', 'link' => '#'], ['text' => 'Shorts', 'icon' => 'fa-solid fa-bolt', 'link' => '#']]]],
    'categorycards-7103' => ['title' => 'Categories', 'attributes' => ['title' => 'Categories', 'titlelevel' => 'h2', 'items' => demo_categories(12, $categories, $img)]],
    'mediagrid-7104' => ['title' => 'Live channels', 'attributes' => ['title' => 'Live channels', 'layout' => 'vertical', 'items' => demo_live(6, $creators, $liveTitles, $viewers, $img), 'maxcolumns' => 4]],
];
$layouts['demo_browse'] = $browse;

// ---------------------------------------------------------------- Demo: Content detail (focused, with right sidebar)
$watch = layout(['name' => 'demo_watch', 'nav' => 'overlay', 'right' => true, 'containerClass' => 'pulse-watch', 'image' => 'right-sidebar',
    'mainRows' => [['mediafeatured-7201'], ['system-messages-2002'], ['system-content-2003'], ['emptystate-7202']],
    'rightRows' => [['mediagrid-7203'], ['position-position-6001']]]);
$watch['layout']['/container-main/'][0][0]['navsidebar 2'] = demo_nav_rows();
$watch['content'] += $followingNav + [
    'mediafeatured-7201' => ['title' => 'Media Stage', 'attributes' => ['class' => 'pulse-featured-stage', 'heading' => 'h1', 'eyebrow' => '', 'primarytext' => '', 'upnext' => 0, 'ratio' => '16x9',
        'player' => '1', 'autoplay' => '0',
        'items' => [['title' => 'Neon highway: one hour of synthwave driving', 'image' => $img . 'media/live-06.jpg', 'video' => $img . 'media/live-06.mp4', 'alt' => '', 'duration' => '1:02:10', 'views' => '61K views', 'meta' => 'Jan 4, 2026', 'channel' => 'Orion Pike', 'channellink' => '#', 'avatar' => $img . 'avatar-04.svg', 'verified' => '1',
            'text' => 'A drive down an endless neon road, drawn frame by frame. The stage plays the item video with the browser controls; a future player component can replace it.']]]],
    'emptystate-7202' => ['title' => 'Comments placeholder', 'attributes' => ['variant' => 'panel', 'icon' => 'fa-regular fa-comments', 'title' => 'Comments are not available yet', 'heading' => 'h2', 'text' => 'A future comments component can be placed in this area.']],
    'mediagrid-7203' => ['title' => 'Up next', 'attributes' => ['title' => 'Up next', 'titlelevel' => 'h2', 'layout' => 'horizontal', 'heading' => 'h3', 'show_avatar' => '0', 'minwidth' => '16rem', 'maxcolumns' => 1, 'items' => demo_videos(8, $creators, $videoTitles, $durations, $ago, $views, $img, 3)]],
];
$layouts['demo_watch'] = $watch;

// ---------------------------------------------------------------- Demo: Creator channel
$channel = layout(['name' => 'demo_channel', 'image' => 'default', 'mainRows' => [
    ['profilecards-7301'], ['categorynav-7302'], ['mediacarousel-7303'], ['mediagrid-7304'], ['system-messages-2002'], ['system-content-2003'],
]]);
$channel['layout']['/container-main/'][0][0]['navsidebar 2'] = demo_nav_rows();
$channel['content'] += $followingNav + [
    'profilecards-7301' => ['title' => 'Channel header', 'attributes' => ['layout' => 'header', 'items' => [[
        'name' => 'Juniper Vale', 'handle' => '@junipervale', 'link' => '#', 'avatar' => $img . 'avatar-03.svg', 'banner' => $img . 'banner-01.svg',
        'description' => 'Painting landscapes, one sky at a time. New videos every Thursday, live sessions on weekends.', 'followers' => '312K followers · 214 videos',
        'status' => 'live', 'verified' => '1', 'buttontext' => 'Follow', 'buttonlink' => '#']]]],
    'categorynav-7302' => ['title' => 'Channel tabs', 'attributes' => ['label' => 'Channel sections', 'items' => [
        ['text' => 'Home', 'link' => '#', 'active' => '1'], ['text' => 'Videos', 'link' => '#'], ['text' => 'Live', 'link' => '#'], ['text' => 'Shorts', 'link' => '#'], ['text' => 'Playlists', 'link' => '#'], ['text' => 'About', 'link' => '#']]]],
    'mediacarousel-7303' => ['title' => 'Popular', 'attributes' => ['title' => 'Popular uploads', 'show_avatar' => '0', 'show_channel' => '0', 'items' => demo_videos(8, [['Juniper Vale', 'avatar-03.svg']], $videoTitles, $durations, $ago, $views, $img, 4)]],
    'mediagrid-7304' => ['title' => 'Videos', 'attributes' => ['title' => 'Latest videos', 'show_avatar' => '0', 'show_channel' => '0', 'maxcolumns' => 4, 'items' => demo_videos(8, [['Juniper Vale', 'avatar-03.svg']], $videoTitles, $durations, $ago, $views, $img, 1)]],
];
$layouts['demo_channel'] = $channel;

// ---------------------------------------------------------------- Demo: Dashboard
$dash = layout(['name' => 'demo_dashboard', 'right' => true, 'containerClass' => 'pulse-dashboard', 'mainClass' => 'pulse-dense', 'image' => 'two-sidebars',
    'mainRows' => [['sectionheader-7401'], ['statcards-7402'], ['mediagrid-7403'], ['componentshowcase-7404'], ['system-messages-2002'], ['system-content-2003']],
    'rightRows' => [['notifications-7405'], ['emptystate-7406'], ['position-position-6001']]]);
$dash['layout']['/container-main/'][0][0]['navsidebar 2'] = demo_nav_rows();
$dash['content'] += $followingNav + [
    'sectionheader-7401' => ['title' => 'Dashboard', 'attributes' => ['title' => 'Channel dashboard', 'heading' => 'h1', 'size' => 'large', 'subtitle' => 'Demonstration figures — no analytics are collected.', 'linktext' => 'Create', 'link' => '#']],
    'statcards-7402' => ['title' => 'Key figures', 'attributes' => ['items' => [
        ['label' => 'Followers', 'value' => '312,480', 'change' => '+2.4%', 'trend' => 'up', 'note' => 'last 28 days', 'icon' => 'fa-solid fa-user-group'],
        ['label' => 'Views', 'value' => '1.84M', 'change' => '+12.1%', 'trend' => 'up', 'note' => 'last 28 days', 'icon' => 'fa-solid fa-eye'],
        ['label' => 'Watch time (hours)', 'value' => '96.2K', 'change' => '-3.0%', 'trend' => 'down', 'note' => 'last 28 days', 'icon' => 'fa-solid fa-clock'],
        ['label' => 'Storage used', 'value' => '64%', 'note' => '640 GB of 1 TB', 'icon' => 'fa-solid fa-hard-drive', 'progress' => 64],
    ]]],
    'mediagrid-7403' => ['title' => 'Recent uploads', 'attributes' => ['title' => 'Recent uploads', 'layout' => 'horizontal', 'show_avatar' => '0', 'show_channel' => '0', 'minwidth' => '24rem', 'maxcolumns' => 2, 'actions' => [
        ['text' => 'Edit details', 'icon' => 'fa-solid fa-pen', 'link' => '#'], ['text' => 'View analytics', 'icon' => 'fa-solid fa-chart-line', 'link' => '#'], ['divider' => '1'], ['text' => 'Delete', 'icon' => 'fa-solid fa-trash', 'link' => '#']],
        'items' => demo_videos(4, [['Juniper Vale', 'avatar-03.svg']], $videoTitles, $durations, $ago, $views, $img, 2)]],
    'componentshowcase-7404' => ['title' => 'Content table', 'attributes' => ['sections' => ['tables']]],
    'notifications-7405' => ['title' => 'Notifications', 'attributes' => ['visibility' => 'all', 'class' => 'pulse-notifications-inline', 'items' => [
        ['text' => 'Nova Rivers started following you', 'link' => '#', 'time' => '2 min ago', 'avatar' => $img . 'avatar-01.svg', 'name' => 'Nova Rivers', 'unread' => '1'],
        ['text' => 'Your video "Watercolour skies" passed 10K views', 'link' => '#', 'time' => '1 hour ago', 'name' => 'Pulse', 'unread' => '1'],
        ['text' => 'Kai Mercer is live: "Ranked climb to diamond"', 'link' => '#', 'time' => 'Yesterday', 'avatar' => $img . 'avatar-02.svg', 'name' => 'Kai Mercer', 'unread' => '0'],
    ]]],
    'emptystate-7406' => ['title' => 'No comments', 'attributes' => ['variant' => 'panel', 'icon' => 'fa-regular fa-comments', 'title' => 'No comments to review', 'heading' => 'h2', 'text' => 'New comments that need your attention will be listed here.']],
];
$layouts['demo_dashboard'] = $dash;

// ---------------------------------------------------------------- Demo: Empty and loading states
$states = layout(['name' => 'demo_states', 'image' => 'default', 'mainRows' => [
    ['sectionheader-7501'], ['mediagrid-7502'], ['mediacarousel-7503'], ['emptystate-7504'], ['mediagrid-7505'], ['system-messages-2002'], ['system-content-2003'],
]]);
$states['content'] += [
    'sectionheader-7501' => ['title' => 'States', 'attributes' => ['title' => 'Empty and loading states', 'heading' => 'h1', 'size' => 'large']],
    'mediagrid-7502' => ['title' => 'Loading grid', 'attributes' => ['title' => 'Loading grid', 'state' => 'loading', 'skeletons' => 8, 'maxcolumns' => 4]],
    'mediacarousel-7503' => ['title' => 'Loading carousel', 'attributes' => ['title' => 'Loading carousel', 'state' => 'loading', 'skeletons' => 6, 'ratio' => '9x16', 'layout' => 'overlay', 'minwidth' => '11rem']],
    'emptystate-7504' => ['title' => 'Empty state', 'attributes' => ['variant' => 'panel', 'icon' => 'fa-solid fa-magnifying-glass', 'title' => 'No results for “aurora timelapse”', 'text' => 'Check the spelling or try a broader search.', 'buttontext' => 'Clear search', 'buttonlink' => '#']],
    'mediagrid-7505' => ['title' => 'Empty grid', 'attributes' => ['title' => 'Your playlists', 'state' => 'empty', 'emptyicon' => 'fa-solid fa-list', 'emptytitle' => 'No playlists yet', 'emptytext' => 'Playlists you create will appear here.']],
];
$layouts['demo_states'] = $states;

// ---------------------------------------------------------------- Demo: Component library
$components = layout(['name' => 'demo_components', 'image' => 'default', 'mainRows' => [
    ['sectionheader-7601'], ['componentshowcase-7602'], ['system-messages-2002'], ['system-content-2003'],
]]);
$components['content'] += [
    'sectionheader-7601' => ['title' => 'Components', 'attributes' => ['title' => 'Component library', 'heading' => 'h1', 'size' => 'large', 'subtitle' => 'Reusable presentation components of the Pulse theme.']],
    'componentshowcase-7602' => ['title' => 'Component Showcase (Demo)'],
];
$layouts['demo_components'] = $components;
