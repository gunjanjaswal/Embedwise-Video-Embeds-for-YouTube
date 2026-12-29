<p align="center">
  <img src=".wordpress-org/banner-772x250.png" alt="Embedwise Video Embeds for YouTube" width="772">
</p>

<h1 align="center">Embedwise Video Embeds for YouTube</h1>

<p align="center">
  <strong>Relevant, safe YouTube videos placed through every article, matched to what the article is about.</strong><br>
  Readers get something to watch right where they'd leave, so they stay longer.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/WordPress-6.5%2B-21759B?logo=wordpress&logoColor=white" alt="WordPress 6.5+">
  <img src="https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white" alt="PHP 7.4+">
  <img src="https://img.shields.io/badge/Tested%20up%20to-7.2-21759B?logo=wordpress&logoColor=white" alt="Tested up to 7.2">
  <img src="https://img.shields.io/badge/License-GPLv2%2B-3DA639?logo=gnu&logoColor=white" alt="License GPLv2+">
  <img src="https://img.shields.io/badge/version-1.3.0-e11d48" alt="Version 1.3.0">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/YouTube%20Data%20API-v3-e11d48?logo=youtube&logoColor=white" alt="YouTube Data API v3">
  <img src="https://img.shields.io/badge/safe%20search-strict%2C%20always-2EA043" alt="Strict safe search, always">
  <img src="https://img.shields.io/badge/quota-stays%20in%20the%20free%20tier-2EA043" alt="Stays in the free quota">
  <img src="https://img.shields.io/badge/post%20content-never%20modified-2EA043" alt="Post content never modified">
  <img src="https://img.shields.io/badge/player-click%20to%20load-f97316" alt="Click-to-load player">
  <img src="https://img.shields.io/badge/dependencies-none-brightgreen" alt="No dependencies">
  <a href="https://ko-fi.com/gunjanjaswal"><img src="https://img.shields.io/badge/Support-Ko--fi-FF5E5B?logo=kofi&logoColor=white" alt="Support on Ko-fi"></a>
</p>

---

<p align="center">
  <a href="#what-it-does">What it does</a> ·
  <a href="#features-at-a-glance">Features</a> ·
  <a href="#how-videos-are-picked">Smart picks</a> ·
  <a href="#where-videos-go">Placement</a> ·
  <a href="#safety">Safety</a> ·
  <a href="#staying-inside-the-free-quota">Quota</a> ·
  <a href="#installation">Install</a> ·
  <a href="#settings">Settings</a> ·
  <a href="#faq">FAQ</a>
</p>

## What it does

Write a post called **"GTA 6: Everything We Know About the Release Date"** with three videos per post, and Embedwise will:

1. Work out the topic from the title and the article, and search for it.
2. Work out that it's a gaming topic from what YouTube returns.
3. Put **Rockstar's official trailer** in the first slot, even though its title says "Grand Theft Auto VI", not "GTA 6".
4. Fill the other two slots with **GTA 6 gameplay videos** from popular creators.
5. Space all three evenly through the article, between paragraphs.

It does the same for every other topic. A recipe post gets videos about that dish. A music post leads with the official video.

Nothing is written into your post content. Videos are stored separately and added when the post is shown, so you can take them away again whenever you like.

## What makes it different

| | Embedwise | Typical auto-embed plugins |
|---|---|---|
| First video | Official trailer or official video | Whatever ranks first |
| Other videos | The ones that fit the article best, gameplay for games. None if nothing fits | Random or first results |
| Adult content | Strict safe search, age-restricted excluded, blocked word list | Often unchecked |
| Deleted videos | Found daily and replaced | Left as broken embeds |
| Existing YouTube in the post | Detected, counted, never duplicated | Added again |
| Old posts | All, by date or your latest articles, with the cost shown first | All or nothing |
| Removing videos | From all posts or just some, nothing left behind | Edit every post by hand |
| API quota | Searches left and refill time on screen, plus a reserve for new posts | Runs out mid-afternoon |
| Page speed | Thumbnail first, YouTube loads on click | Full player on every load |

## Features at a glance

**Smart picks**
- 🎬 Official trailer or official video first, found by views, not by guessing titles
- 🔥 The best-fitting videos for the remaining slots, popular ones preferred
- 🎮 Gameplay from popular creators for gaming posts
- 🔑 Topic taken from the title, text and tags, or your Yoast SEO / Rank Math focus keyword
- ✏️ Your own search keywords per post, from the editor sidebar
- 📰 Optional: news only from international channels in English
- 🚫 Never the same video twice in one post

**Placement**
- 🔢 1 to 5 videos per post
- 📏 Fewer videos on short posts (words-per-video setting)
- ⚖️ Spread evenly between top-level paragraphs, never inside lists, tables or quotes
- 🧩 YouTube videos you added yourself count toward the limit

**Bulk and automation**
- ⚡ Bulk add for all posts, the last so many days or months, or your latest articles
- 🎚️ Pick 1 to 5 videos per post for each run
- 🧮 See how many free searches a run will use before you start it
- 📊 Progress bar with a Stop button, and a warning with "Try again" if the server stops answering
- 🔍 Check existing videos: takes off the ones that don't fit and finds better ones
- 🧹 Bulk remove for the same choice of posts
- ☑️ Add or remove for selected posts from the Posts list
- 🆕 New posts get videos by themselves within a few minutes of publishing
- 🗂️ Limit to chosen categories, or leave it on everywhere
- 🔁 Daily check that replaces deleted videos and ones that don't fit

**Safety and speed**
- 🛡️ Strict safe search on every request
- 🔞 Age-restricted videos always excluded
- 📝 Built-in blocked word list plus your own
- 🚀 Click-to-load player from youtube-nocookie.com

## How videos are picked

```mermaid
flowchart LR
    A[Title, text and tags] --> B[Topic<br/>names, main words, year]
    B --> C[YouTube search<br/>strict safe search]
    C --> D[Video details<br/>views, duration, rating]
    D --> E{Safe and<br/>on topic?}
    E -- no --> X[Skipped]
    E -- yes --> F{Topic}
    F -- Gaming / Film --> G[Slot 1: most-watched trailer]
    F -- Music --> H[Slot 1: official video]
    F -- Anything else --> I[Slot 1: best fit]
    G --> J[Other slots: gameplay that fits best]
    H --> K[Other slots: next best fits]
    I --> K
    style A fill:#1e293b,color:#fff,stroke:#334155
    style G fill:#e11d48,color:#fff,stroke:#be123c
    style H fill:#e11d48,color:#fff,stroke:#be123c
    style I fill:#e11d48,color:#fff,stroke:#be123c
    style J fill:#f97316,color:#fff,stroke:#ea580c
    style K fill:#f97316,color:#fff,stroke:#ea580c
    style X fill:#64748b,color:#fff,stroke:#475569
```

**Topic.** Embedwise takes the meaningful words of the title and weighs them by how much the article uses them. Names of brands, games and products count most, tags help, and words most of your titles share count as background only. If the post has a Yoast SEO or Rank Math focus keyword, that's used instead. You can also type keywords for any post.

**Kind of post.** Embedwise looks at the YouTube category of the best matches. Mostly Gaming means a gaming post, Music means a music post, Film & Animation or Trailers means a film post.

**On topic.** Each video gets a score for how much of the topic is in its title, with the description and tags as support. A single shared word isn't enough. Short forms count, so "Grand Theft Auto VI Trailer 1" fits "GTA 6", and a video about another year is left out. If the first search finds nothing that fits, a broader one is tried. If that fails too, the post gets no video.

**Slot 1.** For games and films, it's the most-watched match with "trailer" in the title. Studios rarely put "official" in trailer titles, but the real trailer always has far more views than re-uploads and reactions. For music, it's the most-watched match with "official" in the title. For everything else, it's the best fit.

**The other slots.** Gaming posts get another search for `<topic> gameplay`. After that the best-fitting videos fill the remaining slots. Views decide between videos that fit about equally well, and videos that fit much worse than the best one are left out.

## Where videos go

Embedwise only places videos between **top-level paragraphs**. Paragraphs inside lists, tables, quotes, figures and other containers are ignored, so a video never lands in the middle of a list.

| Article | Words per video = 300 | Videos per post = 3 | Videos added |
|---|---|---|---|
| 250 words | needs 300 for one video | | **0** |
| 700 words | room for 2 | | **2** |
| 1,500 words | room for 5 | capped at 3 | **3** |
| 1,500 words with 1 YouTube video already | | 3 minus the 1 already there | **2** |

Videos are spread evenly. With two videos in a six-paragraph post they go after paragraphs 2 and 4. A video is never placed after the last paragraph.

## Safety

No adult or explicit content is the rule, and it's enforced in layers:

1. **Strict safe search** on every YouTube search.
2. **Age-restricted videos excluded** (`ytAgeRestricted`), checked on the video details, not just the search.
3. **Built-in blocked words** checked against each video's title, description and tags.
4. **Your own blocked words**, one per line in Settings.
5. **Per-post removal.** Remove a video in the editor sidebar and it's never picked for that post again.

Shorts, live and upcoming streams, private, unlisted, unprocessed and non-embeddable videos are skipped too, as are videos over four hours.

## Removed-video checks

Once a day, Embedwise rechecks videos it picked more than a week ago. This uses none of your daily searches. Anything deleted, made private, age-restricted or blocked from embedding is dropped, and so are videos that don't fit the article. The post is queued for a replacement. Titles and view counts are refreshed at the same time. Posts where nothing suitable was found get another try after 30 days.

To run the same check right away, click **Check existing videos** on the dashboard. It works on the posts you choose, shows its progress and uses no searches. Poor picks go straight away, and replacements follow in the background.

## Bulk runs

You don't have to process a whole archive. On the dashboard, choose:

- **Which posts:** all posts, the last N days, the last N months, or the latest N articles.
- **Videos in each post:** the number from Settings, or 1 to 5 just for this run.
- **Include posts already handled:** goes over finished posts again and brings them to the new number. Going down costs nothing, since the extra videos are simply no longer shown.

Before you start, you see what it costs. For example:

> 30 posts selected.
> This uses about 30 free searches out of your daily quota, or up to 120 if the posts are about games, films or music.
> You have 85 searches left for bulk runs today. It should finish today. Anything left over continues by itself after the refill.

Working this out doesn't call YouTube, so checking different options is free. While it runs you get a progress bar and a Stop button. Close the page and it carries on in the background. If your server stops answering, Embedwise tries three more times, then says it's stuck and offers **Try again**.

**Remove videos** uses the same choice of posts and has the same progress bar and Stop button. Videos you added yourself are never touched.

## Staying inside the free quota

The YouTube Data API is free. Since June 2026 Google gives every project **100 searches a day**, counted separately from everything else. It's a daily limit, not a monthly one, and it refills at midnight Pacific Time.

| What | Searches |
|---|---|
| A typical post (a second, broader search if nothing fits) | 1 to 2 |
| A film or music post (extra search for the official video) | 1 to 3 |
| A gaming post (trailer and gameplay searches) | 2 to 4 |
| Posts that are too short or already have enough videos | 0 |
| Checking existing videos, and the daily check | 0 |

Looking up video details comes out of a separate pool of 10,000 a day, which Embedwise barely touches.

How Embedwise keeps within it:

- **Searches left, on screen:** the dashboard shows how many remain today and counts down to the refill, in your site's timezone.
- **Reserve for new posts** (15 by default): bulk runs stop when only the reserve is left, so posts you publish today still get videos.
- **Picks up by itself:** a paused run carries on after the refill, day after day, until it's finished.
- **Search cache:** identical searches are reused for a week at no cost.

With the defaults, a bulk run gets through roughly 20 to 85 old posts a day.

Google has no way for a plugin to read your remaining quota, so Embedwise counts its own searches. If other sites share the same key, lower **Searches per day** in Settings.

## Screens

<p align="center">
  <img src=".wordpress-org/screenshot-1.png" alt="Embedwise dashboard with searches left today, bulk options and a run in progress" width="860">
</p>

Embedwise gets its own **Embedwise** menu in wp-admin, with four tabs:

- **Dashboard:** live counts (with videos, waiting, already had YouTube, too short, no match yet, errors), searches left today with the refill countdown, the bulk options with their cost, and the Add, Stop, Check and Remove buttons with a progress bar.
- **Settings:** API key with a "Test saved key" button, videos per post, words per video, categories, new-post automation, player options, searches per day, new-post reserve, news videos and blocked words.
- **API key guide:** seven numbered steps with a button that opens each Google Cloud page, plus a table of how many searches each kind of post needs.
- **About & support:** author details, links and Ko-fi.

**Editor sidebar (Embedwise box):** the picked videos with thumbnails, a remove button for each, your own search keywords, "Find videos now", and a switch to turn videos off for that post.

**Posts list:** "Add YouTube videos" and "Remove YouTube videos (Embedwise)" bulk actions.

## Installation

### From your WordPress dashboard

1. Go to **Plugins > Add New** and search for **Embedwise Video Embeds**.
2. Click **Install**, then **Activate**.

### Manual upload

1. Download the latest release ZIP from the [Releases page](https://github.com/gunjanjaswal/Embedwise-Video-Embeds-for-YouTube/releases).
2. Go to **Plugins > Add New > Upload Plugin**, choose the ZIP and activate it.

### Get a free YouTube API key

The plugin's **Embedwise > API key guide** tab walks through this with a button for each step. In short:

1. Open the [Google Cloud console](https://console.cloud.google.com/) and create a project.
2. Go to **APIs & Services > Library**, find **YouTube Data API v3** and click **Enable**.
3. Go to **APIs & Services > Credentials > Create credentials > API key**.
4. Optional but recommended: restrict the key to the YouTube Data API v3.
5. Paste the key into **Embedwise > Settings**, save, and click **Test saved key**.

## Settings

| Setting | Default | What it does |
|---|---|---|
| YouTube API key | (empty) | Your free API key. It's never shown again after saving. Leave the field blank to keep it. |
| Videos per post | 2 | 1 to 5. Includes YouTube videos already in the post. |
| Words per video | 300 | One video per this many words, so short posts get fewer. |
| Categories | All | Tick categories to limit videos to them. None ticked means every category. |
| New posts | On | Add videos automatically when a post is first published. |
| Lightweight player | On | Show the thumbnail and load YouTube only on click. |
| Show caption | On | Video title and channel under each video. |
| Searches per day | 100 | Most searches the plugin makes per day. Lower it if other sites share the key. |
| Keep for new posts | 15 | Searches that bulk runs never touch. |
| News videos | Off | Use news videos only from about 40 international channels in English. Developers can change the list with the `aevf_news_channels` filter. |
| Blocked words | (empty) | Extra words that rule a video out. Adult terms are always blocked. |

## For developers

Post meta used per post:

| Meta key | Meaning |
|---|---|
| `_aevf_videos` | Picked videos: ID, title, channel, category, views, duration, match score, thumbnail size |
| `_aevf_status` | `queued`, `done`, `existing`, `short`, `none`, `refill` or `error` |
| `_aevf_checked` | When the videos were last picked or rechecked |
| `_aevf_excluded` | Videos removed by hand, never picked again for this post |
| `_aevf_disabled` | Videos switched off for this post |
| `_aevf_keywords` | Custom search keywords |
| `_aevf_per` | Number of videos chosen in a bulk run, instead of the general setting |
| `_aevf_run` | Last bulk run that went over this post |

Front-end markup is a `<figure class="aevf-video">` with a 16:9 `.aevf-frame`, so it's easy to restyle from your theme.

The action `aevf_videos_changed` runs with the post ID whenever a post's videos change. Embedwise already clears that post in LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache and Cache Enabler; use the action to clear a CDN as well.

## FAQ

<details>
<summary><strong>Is the YouTube API really free?</strong></summary>

Yes. You need a Google Cloud project with YouTube Data API v3 enabled, but no billing account. If 100 searches a day isn't enough, you can ask Google for more in the Cloud console.
</details>

<details>
<summary><strong>Does it edit my posts?</strong></summary>

No. Videos are stored as post meta and added when the post is displayed. Deactivating the plugin hides them, and they come back if you activate it again. To clear them for good, use "Remove videos" on the dashboard or delete the plugin.
</details>

<details>
<summary><strong>Can adult videos appear?</strong></summary>

It's blocked at several levels: strict safe search, age-restricted videos excluded, built-in and custom blocked words. If anything unsuitable ever appears, remove it from the post in the editor sidebar and it won't be picked for that post again.
</details>

<details>
<summary><strong>What if a video gets deleted from YouTube?</strong></summary>

The daily check finds it, removes it and finds a replacement automatically.
</details>

<details>
<summary><strong>My post already has a YouTube video. Will it be added again?</strong></summary>

No. Links, embeds, Shorts links and embed blocks are all detected. They count toward your per-post number and are never duplicated.
</details>

<details>
<summary><strong>Will a bulk run on 5,000 old posts use up my quota?</strong></summary>

No. It leaves the new-post reserve untouched, pauses when the rest is used, and continues the next day until it's done. If you don't want the whole archive, pick the last 30 days, the last 3 months or your latest articles instead.
</details>

<details>
<summary><strong>Does it slow pages down?</strong></summary>

No. Searches never run while a visitor is waiting, and the lightweight player loads only a thumbnail until someone clicks play.
</details>

## External services

Embedwise uses Google services to find and show videos:

- **YouTube Data API v3** (googleapis.com), called from your server with your API key and the search keywords. No visitor data is sent.
- **YouTube thumbnails and player** (i.ytimg.com, youtube-nocookie.com), loaded by the visitor's browser.

See the [YouTube Terms of Service](https://www.youtube.com/t/terms), the [YouTube API Services Terms](https://developers.google.com/youtube/terms/api-services-terms-of-service) and the [Google Privacy Policy](https://policies.google.com/privacy).

## Roadmap

- Custom post types alongside posts
- Choose the exact position of the first video
- A short list of picks to approve before they go live

Ideas welcome in [Issues](https://github.com/gunjanjaswal/Embedwise-Video-Embeds-for-YouTube/issues).

## Contributing

Pull requests are welcome. Please keep PHP 7.4 compatibility, follow the WordPress coding standards, and escape all output.

## Changelog

### 1.3.0
- New "News videos" setting: use news videos only from about 40 international channels in English, such as BBC News, Reuters and CNN. Off by default, and videos that aren't news aren't affected.

### 1.2.0
- New "Check existing videos" button: compares the videos already on your posts with each article again, takes off the ones that don't fit and finds new ones in the background. Checking uses no searches.
- Videos are matched to what the article is about, using its text, tags, names and year. If nothing fits, the post gets no video.
- How well a video fits counts more than its views.
- The daily check also replaces videos that don't fit.
- New posts always go first when searches are running low.
- Fixed a coloured band on hover and empty space above the video in themes that style buttons and images inside articles.
- Fixed the first click doing nothing on sites that delay scripts for speed.
- Fixed page caches showing old videos after a change.
- Fixed Shorts of up to three minutes still being picked.

### 1.1.0
- See how many free YouTube searches are left today and when they refill.
- Bulk add by last N days, last N months or latest N articles, with 1 to 5 videos per post.
- The searches a bulk run will use are shown before it starts.
- Bulk remove for the same choice of posts.
- Progress bar with Stop for adding and removing, and a "Try again" button if the server stops answering.
- Option to go over posts already handled and bring them to a new number of videos.
- Quota is counted in searches, 100 a day, to match Google's current free limit. Saved settings are converted.
- Fixed posts being marked as failed when published before an API key was added.
- Fixed the background job and an open dashboard working on the same post at once.

### 1.0.0
- First release.

## Support

If Embedwise saves you time, you can [buy me a coffee on Ko-fi](https://ko-fi.com/gunjanjaswal). Bugs and questions go in [Issues](https://github.com/gunjanjaswal/Embedwise-Video-Embeds-for-YouTube/issues).

## Author

**Gunjan Jaswal**
- Website: [gunjanjaswal.me](https://www.gunjanjaswal.me)
- Email: [hello@gunjanjaswal.me](mailto:hello@gunjanjaswal.me)
- GitHub: [@gunjanjaswal](https://github.com/gunjanjaswal)

## License

GPLv2 or later. See [LICENSE](https://www.gnu.org/licenses/gpl-2.0.html).

YouTube is a trademark of Google LLC. This plugin is not affiliated with or endorsed by Google or YouTube.
