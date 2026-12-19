=== Embedwise Video Embeds for YouTube ===
Contributors: gunjanjaswal
Donate link: https://ko-fi.com/gunjanjaswal
Tags: youtube, video, embed, auto embed, engagement
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds relevant, safe YouTube videos inside your posts, picked from each title and spaced through the article. Bulk add, bulk remove, category rules.

== Description ==

Embedwise reads each post title, finds YouTube videos that match it and places them between paragraphs, spread evenly through the article. Readers get something to watch at the point they would otherwise leave, which keeps them on the page longer.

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

* Choose which posts to cover: all of them, the last so many days or months, or just your latest articles.
* Choose how many videos each post gets for that run, from 1 to 5.
* See the cost first. Before you start, Embedwise tells you how many posts match, how many free searches the run will use and whether it finishes today.
* Follow a progress bar while videos are added or removed, with a Stop button. If your server stops answering, it tells you and lets you try again.
* Remove Embedwise videos from the same choice of posts. Nothing is written into your post content, so nothing is left behind, and videos you added yourself are never touched.
* Add or remove videos for selected posts from the Posts list bulk actions menu.
* New posts get videos by themselves within a few minutes of being published. You can turn this off.

= Category rules =

Leave every category unticked to add videos everywhere, or tick the categories that should get them. A per-post switch turns videos off for a single post.

= Removed-video checks =

Once a day the plugin rechecks videos picked more than a week ago. Videos that were deleted, made private, age-restricted or blocked from embedding are dropped and replaced. Titles and view counts are refreshed at the same time.

= Stays inside the free YouTube quota =

Google gives every project 100 free YouTube searches a day. The dashboard shows how many are left and when they refill, with a countdown. Most posts need one search. Film and music posts can need two, and gaming posts up to three.

Bulk runs leave some searches for the posts you publish today (15 by default). When the rest are used, the run pauses and carries on by itself after the refill at midnight Pacific Time. The same search is not repeated for a week.

Google has no way for plugins to read your remaining quota, so Embedwise counts its own searches. If other sites use the same key, lower the daily number in Settings.

= Easy setup =

Embedwise has its own menu in the dashboard with four tabs: a Dashboard with live counts, your remaining searches and the bulk tools, Settings, a step-by-step API key guide with direct links into Google Cloud, and About & support. A "Test saved key" button confirms the key works before you start.

= Fast pages =

The lightweight player shows the video thumbnail and only loads YouTube when a visitor clicks play. Videos load from youtube-nocookie.com. You can switch to the standard player if you prefer.

= Not affiliated with YouTube =

Embedwise is an independent plugin. YouTube is a trademark of Google LLC, and this plugin is not affiliated with or endorsed by Google or YouTube.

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
3. Open the new Embedwise menu in your dashboard and follow the API key guide tab. It walks you through creating a free key in Google Cloud, with a button for each step.
4. Paste the key in the Settings tab, save, and click "Test saved key".
5. On the Dashboard tab, choose which posts to cover and click "Add videos", or just publish a new post.

== Frequently Asked Questions ==

= Is the YouTube API free? =

Yes. You need a Google Cloud project with the YouTube Data API v3 enabled, but no billing account. You get 100 searches a day, which covers roughly 30 to 100 posts depending on how many searches each one needs. You can ask Google for more in the Cloud console.

= Is the free quota per day or per month? =

Per day. It refills at midnight Pacific Time, and unused searches do not carry over. The dashboard shows the refill time in your own site's timezone.

= I have 1,000 old posts. Do I have to do them all? =

No. Pick the last 30 days, the last 3 months, your latest 30 articles or any other number, and choose how many videos each post gets. The number of searches it will use is shown before you start.

= Does it change my post content? =

No. Videos are stored separately and added when the post is displayed. Deactivate the plugin or use "Remove videos" on the dashboard and they are gone.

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

1. Dashboard: searches left today, the refill countdown, bulk options with the cost shown first, and a run in progress.
2. Settings: API key with a test button, videos per post, words per video, categories, searches per day and blocked words.
3. API key guide: step-by-step setup with a button that opens each Google Cloud page.
4. About & support.

== Changelog ==

= 1.1.0 =
* New: see how many free YouTube searches are left today and when they refill.
* New: bulk add for the last so many days or months, or only your latest articles, with 1 to 5 videos per post.
* New: the number of free searches a bulk run will use is shown before you start.
* New: bulk remove for the same choice of posts.
* New: progress bar for adding and removing, with a Stop button, and a clear message with a "Try again" button if your server stops answering.
* New: option to go over posts already handled and bring them to a new number of videos.
* Changed: the quota is counted in searches, 100 a day, to match Google's current free limit. Your saved budget and reserve are converted for you.
* Fixed: posts published before an API key was added could be marked as failed. They now wait and get their videos once the key is saved.
* Fixed: the background job and an open dashboard could work on the same post at once.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.0 =
Shows your free searches left, adds bulk options by date or number of articles with the cost shown first, and a progress bar with Stop.

= 1.0.0 =
First release.
