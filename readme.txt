=== VideoForge Automatic Embeds for YouTube ===
Contributors: gunjanjaswal
Donate link: https://ko-fi.com/gunjanjaswal
Tags: youtube, video, embed, auto embed, engagement
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds relevant, safe YouTube videos inside your posts, picked from each title and spaced through the article. Bulk add, bulk remove, category rules.

== Description ==

VideoForge reads each post title, finds YouTube videos that match it and places them between paragraphs, spread evenly through the article. Readers get something to watch at the point they would otherwise leave, which keeps them on the page longer.

It is careful about what it picks. Every search uses YouTube's strict safe search, age-restricted videos are never used, and a built-in list of blocked words keeps adult content out. You can add your own blocked words too.

= Smart picks =

The first video is the official one when there is one. For a game or a film that is the official trailer, found by looking for the most-watched trailer (so "GTA 6" still finds Rockstar's "Grand Theft Auto VI Trailer 1"). For music it is the official video. The rest are the most-watched videos that match the post. For games those come from a separate gameplay search, so you get popular creators playing the game.

* Keywords come from the title, with filler words removed. If you use Yoast SEO or Rank Math, the focus keyword is used instead.
* You can type your own search keywords for any post in the editor sidebar.
* The same video is never added twice to one post.
* Shorts, live streams, private, deleted and non-embeddable videos are skipped.
* Videos are only used when they are on topic: the title has to match the keywords, or YouTube has to rank the video in its top five in the same category as the other results.

= Placement that fits the article =

* Choose how many videos each post gets, from 1 to 5.
* Short posts get fewer videos. Set the number of words needed per video (300 by default).
* Videos go between top-level paragraphs, never inside lists, tables or quotes, and never at the very end.
* If a post already has YouTube videos you added yourself, those count toward the limit and are never repeated.

= Bulk tools =

* Add videos to every matching post with one click, with a live progress screen. It keeps working in the background after you close the page.
* Remove every plugin video from every post with one click. Nothing is written into your post content, so removal is instant and leaves no trace.
* Add or remove videos for selected posts from the Posts list bulk actions menu.
* New posts get videos automatically when they are published. You can turn this off.

= Category rules =

Leave every category unticked to add videos everywhere, or tick the categories that should get them. A per-post switch turns videos off for a single post.

= Removed-video checks =

Once a day the plugin rechecks videos picked more than a week ago. Videos that were deleted, made private, age-restricted or blocked from embedding are dropped and replaced. Titles and view counts are refreshed at the same time.

= Stays inside the free YouTube quota =

The YouTube Data API is free, with a default quota of 10,000 units a day. A search costs 100 units and video details cost 1, and searches are cached for a week. You set a daily budget (9,000 by default) and an amount kept back for new posts (1,500 by default). Bulk runs on old posts stop when they reach the reserve and carry on after the quota resets at midnight Pacific Time, so they never use up the quota your new posts need.

= Easy setup =

VideoForge has its own menu in the dashboard with four tabs: a Dashboard with live counts and the quota bar, Settings, a step-by-step API key guide with direct links into Google Cloud, and About & support. A "Test saved key" button confirms the key works before you start.

= Fast pages =

The lightweight player shows the video thumbnail and only loads YouTube when a visitor clicks play. Videos load from youtube-nocookie.com. You can switch to the standard player if you prefer.

= Not affiliated with YouTube =

VideoForge is an independent plugin. YouTube is a trademark of Google LLC, and this plugin is not affiliated with or endorsed by Google or YouTube.

== External services ==

This plugin connects to services run by Google to find and show videos.

**YouTube Data API v3** (googleapis.com). Used to search for videos and to look up their details (title, channel, duration, view count, embed and age-restriction status). Requests are sent from your server when a post is processed, during bulk runs and during the daily recheck. Each request sends your API key and the search keywords taken from the post title, focus keyword or your own keywords. No visitor data is sent.

**YouTube player and thumbnails** (youtube-nocookie.com, youtube.com, i.ytimg.com). Posts with videos load the video thumbnail from i.ytimg.com when the page is viewed. The YouTube player itself loads from youtube-nocookie.com only when a visitor clicks play (or straight away if you turn off the lightweight player). These requests come from the visitor's browser, so Google receives the visitor's IP address and browser details.

* YouTube Terms of Service: https://www.youtube.com/t/terms
* YouTube API Services Terms of Service: https://developers.google.com/youtube/terms/api-services-terms-of-service
* Google Privacy Policy: https://policies.google.com/privacy

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the folder to `/wp-content/plugins/`.
2. Activate it.
3. Open the new VideoForge menu in your dashboard and follow the API key guide tab. It walks you through creating a free key in Google Cloud, with a button for each step.
4. Paste the key in the Settings tab, save, and click "Test saved key".
5. On the Dashboard tab, click "Add videos to all matching posts", or just publish a new post.

== Frequently Asked Questions ==

= Is the YouTube API free? =

Yes. You need a Google Cloud project with the YouTube Data API v3 enabled, but no billing account. The default quota is 10,000 units a day, which covers roughly 30 to 90 posts a day depending on how many searches each post needs. Google offers a free quota increase request if you need more.

= Does it change my post content? =

No. Videos are stored separately and added when the post is displayed. Deactivating the plugin or using "Remove videos from all posts" takes them away completely.

= Can adult or explicit videos appear? =

The plugin does everything it can to prevent it: strict safe search on every search, age-restricted videos excluded, a built-in blocked word list checked against titles, descriptions and tags, and your own blocked words on top. If a video ever slips through, remove it from the post in the editor sidebar and it will never be picked for that post again.

= What happens if a video is deleted from YouTube? =

The daily recheck finds it, removes it from the post and finds a replacement.

= My post already has a YouTube video. Will it add the same one? =

No. Videos already in the post are detected (links, embeds, Shorts links and embed blocks), count toward the per-post limit and are never added again.

= Can I choose the videos myself? =

You can remove any picked video from the editor sidebar, type your own search keywords, or click "Find videos now" to pick again.

= Will it slow my site down? =

No. Searches run in the background or from the admin screen, never while a visitor waits. On the front end the lightweight player loads only a thumbnail until play is clicked.

== Screenshots ==

1. Dashboard: live counts, today's YouTube quota and the bulk add and remove buttons.
2. Settings: API key with a test button, videos per post, words per video, categories, quota budget and blocked words.
3. API key guide: step-by-step setup with a button that opens each Google Cloud page.
4. About & support.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
