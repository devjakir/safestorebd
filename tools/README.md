# tools/

Build helpers for the SafeStoreBD theme. `cd tools && npm install` once.

| Command | What it does |
|---|---|
| `npm run minify` | both of the next two |
| `npm run minify-css` | `style.css` → `style.min.css`, `css/*.css` → `css/*.min.css` (csso, one line, no comments) |
| `npm run minify-js` | `js/*.js` → `js/*.min.js` (terser, ES5, globals not renamed) |
| `npm run optimize-images` | resizes / re-encodes theme images (sharp) |

You normally do not need to run `minify` yourself. `.github/workflows/minify.yml` runs it on
every push that touches CSS, JS or `tools/`, and commits the rebuilt `.min` files and
`assets/min-manifest.php` to the same branch. Pull before you continue on that branch.

The theme serves a `.min.css` / `.min.js` twin only while the source has the content hash
recorded in `assets/min-manifest.php` (`safestore_perf_min_asset_src()` in
`inc/performance.php`; `SCRIPT_DEBUG` forces the source). An edit without a rebuild is
served unminified, never stale. `?ver=` is the content hash of the served file, so a deploy
only makes visitors download the files that really changed.
