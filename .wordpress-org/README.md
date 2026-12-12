# WordPress.org assets

Files in this folder are the plugin's **directory assets**, the images shown on the
WordPress.org listing. They are kept here in the repo but do **not** ship inside the
plugin ZIP. On WordPress.org they live in the SVN `/assets/` folder, separate from
`/trunk/`, so they never bloat the download.

## What goes here

| File | Size | Purpose |
|------|------|---------|
| `banner-772x250.png` | 772 x 250 | Header banner on the plugin page. |
| `banner-1544x500.png` | 1544 x 500 | Retina banner. |
| `icon-128x128.png` | 128 x 128 | Plugin icon in search results. |
| `icon-256x256.png` | 256 x 256 | Retina icon. |
| `screenshot-1.png` to `screenshot-4.png` | 1240px wide | Match the lines under `== Screenshots ==` in `readme.txt`, in order. |

## Getting them onto WordPress.org

After the plugin is approved, these files go into the SVN `/assets/` directory:

```
svn co https://plugins.svn.wordpress.org/videoforge-automatic-embeds-for-youtube
# copy this folder's files into videoforge-automatic-embeds-for-youtube/assets/
svn add assets/*
svn ci -m "Add plugin assets"
```
