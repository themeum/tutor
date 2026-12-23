# JS bundle size: 4.2.4, 4.2.5 and the `build/qol-combined` config

Measured 2026-12-22 on commit `9ac2fa94f`, `@rspack/core` 2.3.7. KB = 1,000 bytes. "Gzip" is zlib level 6 per file, summed. Totals cover `assets/js/*.js` and `assets/js/lazy-chunks/*.js`, 28 files in each release.

**Status:** changes 1 to 4 are implemented in `rspack.config.mjs` and `classes/Assets.php`. Change 5 (axios) and the optional items are not. "Today" below means before these changes.

Experiments were built outside the repo and passed `node --check` for the recommended build. The implemented build was started in headless Chrome with stubbed AJAX data and behaved like the previous build. It was not tested on a live WordPress site.

## Result

| Build | Raw KB | Gzip KB |
|---|---:|---:|
| 4.2.4 zip | 8,974 | 2,422 |
| 4.2.5 zip (old config) | 9,606 | 2,645 |
| New config, as built today | 8,259 | 2,442 |
| 1. Strip comments, build with `NODE_ENV=production` | 6,223 | 1,973 |
| 2. Also split builder tabs and settings pair, keep licences in separate files | 5,673 | 1,797 |
| 3. Optional: also newer browser targets and axios without its fetch adapter | 5,379 | 1,700 |

The new config is 7.7% smaller than 4.2.5 and 0.8% larger than 4.2.4. Steps 1 and 2 remove another 26%.

### What the new config changed

Rebuilt from the same source, all with `NODE_ENV=production`:

| Config | Gzip KB |
|---|---:|
| No compiler, `compress: false` (old settings) | 2,650 |
| React Compiler only | 2,918 |
| React Compiler and `compress` (new settings) | 2,430 |
| `compress` without React Compiler | 2,176 |

- `compress` saves far more than the compiler adds.
- React Compiler costs about 245-254 KB gzip across all bundles.
- `RestoreCommentsPlugin` costs 1.4 KB gzip.

## JS per route (gzip KB)

Tutor files only. Excludes React, WordPress scripts, `tutor.js` and `tutor-admin.js` on admin pages, and third-party libraries.

| Route | 4.2.4 | 4.2.5 | Today | Step 1 | Step 2 | Step 3 |
|---|---:|---:|---:|---:|---:|---:|
| Course builder, Basics tab | 426.0 | 459.4 | 406.9 | 316.1 | 317.0 | 301.0 |
| Course builder, Basics then Curriculum | 671.1 | 714.1 | 708.6 | 573.7 | 535.1 | 508.5 |
| Course builder, all three tabs | 770.4 | 819.8 | 823.4 | 662.1 | 599.8 | 569.4 |
| Coupon | 253.0 | 284.2 | 260.3 | 194.4 | 194.4 | 184.3 |
| Settings (tax and payment load together) | 410.2 | 461.0 | 412.0 | 339.1 | 224.5 | 212.1 |
| Order details | 183.4 | 208.5 | 189.0 | 154.5 | 154.5 | 145.1 |
| Import/export | 198.3 | 222.8 | 200.2 | 157.4 | 157.4 | 148.2 |
| Add-ons | 143.4 | 162.9 | 135.9 | 105.8 | 105.9 | 98.9 |
| Dashboard | 89.5 | 99.8 | 89.2 | 76.8 | 76.8 | 73.0 |
| Learning area | 90.9 | 101.1 | 87.1 | 75.1 | 75.1 | 71.0 |
| Legacy frontend | 64.8 | 65.5 | 60.8 | 48.4 | 48.5 | 46.3 |

Every route shrinks against today at every step. Step 2 alone adds 0.9 KB to the first builder load compared with step 1, because the same code compresses slightly worse in five files than in two. It also adds three requests there and one on settings.

## Recommended changes

### 1. Strip comments

`format.comments: /translators/i` keeps **every** comment. The installed types accept only `false | 'some' | 'all'` (`@rspack/core/dist/builtin-plugin/SwcJsMinimizerPlugin.d.ts:58`). The RegExp serialises to `{}`, which SWC reads as `true` ([minify.rs](https://github.com/web-infra-dev/rspack/blob/v2.3.7/crates/rspack_javascript_compiler/src/compiler/minify.rs#L54)).

```js
new rspack.SwcJsMinimizerRspackPlugin({
  extractComments: true, // writes *.LICENSE.txt beside each bundle
  minimizerOptions: {
    format: { comments: false },
    // the rest unchanged
```

- Translator comments survive, because `RestoreCommentsPlugin` runs after minification. `wp i18n make-pot` on the output found all 1,460 strings and 97 translator comments with steps 1 and 2.
- Today's output has 101 comments. The 4 extra sit on `Cancel`, `Title`, `OFF` and `No minimum requirements`. They look like neighbouring strings' comments attached to the wrong string.
- `extractComments: true` keeps marked third-party notices ([docs](https://rspack.rs/plugins/rspack/swc-js-minimizer-rspack-plugin)). Notices without a `@license`, `@preserve` or `/*!` style marker are not extracted. Whether a separate file satisfies each licence was not checked.

### 2. Build releases with `NODE_ENV=production`

The 13:33 build contains 3,946 Emotion `label:` strings, against 961 in a clean build. `~/.zshrc` exports `NODE_ENV=development`, and Rspack CLI only sets the variable when it is undefined (`@rspack/cli/dist/index.js:631`). Rebuilding with that value reproduced the shipped total exactly: 8,259,381 bytes.

Cost: 57 KB raw, 12 KB gzip. Fix: `rspack.config.mjs` sets `process.env.NODE_ENV` from `--mode`.

### 3. Split the course builder tabs

Basics, Curriculum and Additional each carry their own copies of the same packages. Extract only `node_modules` code used by at least two of them. The runtime loads the resulting chunks itself, so PHP does not change.

### 4. Share code between tax and payment settings

`classes/Assets.php` always loads both bundles, so their common code downloads twice. This is the largest per-route saving after comments: 115 KB gzip.

```js
// settingsEntries is the { name: path } object that is also spread into jsEntries.
splitChunks: {
  cacheGroups: {
    default: false,
    defaultVendors: false,
    settings: {
      name: 'tutor-settings-shared',
      chunks: (chunk) => chunk.name in settingsEntries,
      minChunks: 2,
      enforce: true,
    },
    builderVendors: {
      test: /[\\/]node_modules[\\/]/,
      chunks: (chunk) => chunk.name?.startsWith('tutor-course-builder-'),
      minChunks: 2,
      enforce: true,
    },
  },
},
```

`classes/Assets.php` registers `js/tutor-settings-shared.js` as a dependency of both settings scripts. Development builds emit it too, because they compile both entries together. If it is missing, neither app starts: Rspack defers an entry until all its chunks load ([on_chunk_loaded.ejs](https://github.com/web-infra-dev/rspack/blob/v2.3.7/crates/rspack_plugin_runtime/src/runtime_module/runtime/on_chunk_loaded.ejs)). It contains translated strings; `tutor_script_text_domain()` (`classes/Assets.php`) attaches translations to any registered script under `tutor/assets/js`.

### 5. Ship axios once

All seven React apps bundle their own axios. Extracting only axios into `js/tutor-axios.js` (58 KB raw, 21 KB gzip) takes the total from 1,797 to 1,690 KB gzip on top of changes 1 to 4.

Per route, gzip against changes 1 to 4: order details +0.3 KB, add-ons +0.1 KB, all other React routes slightly smaller, frontend routes unchanged. Each React page makes one more request, but the file is cached across those pages.

```js
axios: {
  name: 'tutor-axios',
  test: /[\\/]node_modules[\\/]axios[\\/]/,
  chunks: (chunk) => reactEntries.includes(chunk.name), // the seven React entries
  minChunks: 7,
  enforce: true,
  priority: 40, // must win over the settings group
},
```

`tutor-axios` must be registered in PHP and made a dependency of all seven scripts: six in `classes/Assets.php`, one in `classes/Course.php:1596`. An app whose page lacks the file does not start. Replacing axios later would make this chunk unnecessary.

## Optional, each with a cost

| Change | Gzip saving, all bundles | Cost |
|---|---:|---|
| Raise targets to Chrome/Edge 109, Firefox 115, Safari 15.6 | about 73 KB | Drops older browsers. WordPress itself supports [recent versions only](https://github.com/WordPress/gutenberg/blob/trunk/packages/browserslist-config/index.js) |
| Alias axios's fetch adapter to a stub | about 27 KB | Undocumented. Recheck on every axios update |
| Replace axios with a small fetch wrapper | up to 148 KB, about 21 KB per React route | Interceptors, errors and upload behaviour need rewriting. Figure is a ceiling: axios stubbed out, wrapper not included |
| React Compiler `compilationMode: 'annotation'` | up to 245 KB, 44 KB on builder Basics | Only components marked `"use memo"` stay optimised ([docs](https://react.dev/reference/react-compiler/compilationMode)). Runtime effect not measured |
| Also share the builder tabs' own components | 83 KB more over all three tabs | Adds about 2.4 KB to Basics. New chunk has strings, so it needs `get_script_locale_data()` wiring like the existing tabs |

The savings overlap, so do not add them up.

## Rejected

- **One chunk shared by all seven React apps.** Smallest zip change for the effort (383 KB gzip), but adds 4.2 to 4.6 KB gzip to order details, import/export and add-ons.
- **Automatic `chunks: 'all'`.** Total falls to 1,045 KB gzip, but coupon, order details, import/export, add-ons and the frontend routes all grow against step 1, and pages need up to 20 scripts enqueued from PHP.
- **More minifier passes, `ecma: 2020`.** Under 3 KB gzip together.
- **Turning `conditionals` back on.** Not measured. It could merge `cond ? __('A') : __('B')` into one call that string extraction cannot read.

## Zip size

The local `tutor-4.2.5.zip` (8,226,033 bytes) is not comparable with the release zip (7,877,032). It includes a git-ignored `ecommerce/PaymentGateways/Stripe/` folder (614 KB compressed) and lacks the built Droip and Kirki files (187 KB). Compare JS instead: 2,451 KB compressed, down from 2,645 KB. It also ships `AGENTS.md`, `debug-storybook.log` and `stylelint.config.ts`.

## Tutor Pro

Changes 1 and 2 are implemented in the Pro `rspack.config.mjs`. All 62 JS files together went from 5,206 to 3,885 KB raw and from 1,585 to 1,263 KB gzip (-20%). No file grew.

Changes 3 and 4 do not apply. Pro compiles each addon separately, so addons cannot share chunks. Splitting vendor code between the two bundle builder tabs saved under 0.2 KB.
