# Research: replacing the Vimeo prototype patch (`vimeoPatch.ts`)

- **Question:** we monkey-patch `VimeoAdapter.prototype` (`assets/core/ts/services/player/vimeoPatch.ts`, loaded from `elements.ts:20-26`) so Vimeo behaves like the other providers. Are we misusing Video.js 10, and what is the maintainable, provider-agnostic replacement?
- **Method:** read-only. Installed sources (`@videojs/html|media|core|vimeo-video|youtube-video@10.10.0`, `@vimeo/player@2.30.3`), the upstream repo `videojs/video.js` (`packages/adapters/vimeo-video`, the `repository` field of `node_modules/@videojs/vimeo-video/package.json`) at `main`, its issues/PRs via `gh`, and the Vimeo SDK README shipped in `@vimeo/player`. Browser facts 1–4 are the ones you supplied; I did not re-run them.
- **Fixed point:** branch `feat/videojs-migration` @ `c4ea141ed`. `@videojs/*` pinned `10.10.0` (`package.json:128-130`). npm `latest` = `10.10.0` (checked 2026-12-21). Release PR videojs/video.js#10048 (open) prepares `10.10.1`.

## 0. Summary and recommendation

**We are not really misusing the library.** Three of the four problems are upstream adapter bugs. One is fixed on `main` and is waiting for release. One is caused by how our PHP template declares `<vimeo-video>`. The prototype patch works around all of them in the most fragile possible place: it rewrites the vendor prototype, adds private `__tutor*` fields, and re-implements `error`, `ended` and `paused`.

Recommended path (in order):

1. **Delete the RangeError handling once `@videojs/vimeo-video@10.10.1` ships.** It contains videojs/video.js#9992, which fixes exactly "seek past the duration raises a fatal error" (issue #9991). Until then, a `pnpm patch` of the one `on("error")` handler is a smaller and more honest stopgap than the prototype patch.
2. **Fix resume at its cause: the double load.** A declarative `<vimeo-video src>` builds the embed in the element constructor, then the `src` attribute triggers `loadVideo()` for the same video. That reload throws away a seek made at `loadedmetadata`. Stop declaring `src` in PHP, or create the media element in JS (we already do this in `createMediaElement`). Then one plain seek after `ready` works. No verify/re-apply loop is needed. Separately, upvote/track videojs/video.js#10035 (`#t=` start time) for a real start-time API.
3. **Handle "seek to end = finished" once, in our own `Player.ts` event bridge, for every provider.** Vimeo does not fire `ended` after a seek to the end. Upstream knows this (listed as a known issue in #9992) but has no fix. This is lesson policy as much as media behaviour, so it belongs in our layer, not in the Vimeo prototype.
4. **Remove `vimeoPatch.ts` and its test.** After 1–3, nothing needs the prototype. File the upstream issues in §4.

Expected result: about 230 lines of patch become about 15 lines in `Player.ts` plus a template change. Provider-specific code goes down to zero.

## 1. Ranked options

| # | Option | Fixes | Effort | Risk / trade-off |
| --- | --- | --- | --- | --- |
| A | **Upgrade to 10.10.1** when published (pin bump) | P1 (RangeError fatal) | tiny | None; upstream-tested. Blocked until npm publish (#10048). |
| B | **Single load for Vimeo**: no `src` attribute in the PHP-declared `<vimeo-video>`; set `src` from JS (or build via `createMediaElement`) | P4 (resume to 0) | small | Must check that the no-JS/upgrade path still renders. The seek still runs after `loaded`, and Vimeo starts playback on a seek made before the first play (§2 P4). |
| C | **End detection in `Player.ts` `sync()`**: emit `ended` once when `currentTime >= duration - ε` and playback is not advancing | P2 (no `ended`) for all providers, including skin slider/hotkey seeks | small | Duplicate `ended` if a provider later fires a real one. Guard it with a latch that resets on `play`/`seeking`. |
| D | `pnpm patch @videojs/vimeo-video` with the #9992 `error` handler, until A | P1 interim | tiny | Patch file must be dropped on upgrade (pnpm warns when it no longer applies). |
| E | Subclass `VimeoAdapter` and define our own `<tutor-vimeo-video>` | P1, P2 | medium | **Not supported.** Wiring an adapter into an element needs `CustomMediaElement`, which is `@internal`. Adapter state lives in `#private` fields, so a subclass cannot set `ended`/`paused` either. |
| F | Keep the prototype patch | all | — | Breaks silently on any adapter refactor. It already duplicates #9992. It also changes `error` semantics (code 4 vs upstream's 1). |
| G | Custom store feature / middleware | — | — | `definePlayerFeature` is exported but marked `@internal`. The features guide only documents composing built-in bundles. |

## 2. Per-problem root cause

### P1. Seek past the end raises a fatal `{code:1}` error

**Root cause (upstream, fixed on main):**

- The 10.10.0 adapter maps **every** Vimeo `error` event to a fatal media error. See `node_modules/@videojs/vimeo-video/dist/default/adapter.js:540-547`.
- Vimeo's SDK also fires `error` for a rejected *method call*, with a `method` field. Vimeo says to use `.catch()` per call instead of the global event (`@vimeo/player/README.md:1849-1856`).
- `setCurrentTime` rejects with `RangeError` when the time is "less than 0 or greater than the video's duration" (`README.md:1064-1086`).

**Why clamping in `Player.seek` (`Player.ts:158-170`) and the store does not fully protect us:**

- The store `seek` already clamps to `media.duration` (`@videojs/core/dist/default/core/store/features/time.js:23`). Skin seek buttons (`core/ui/seek-button/core.js:57`), hotkeys (`dom/media-actions.js:36`, `dom/hotkey/actions.js:35`) and the time slider all go through it. So the clamp covers every UI path.
- But the adapter's `duration` is wrong in two ways:
  - In 10.10.0 it overwrites `duration` from every `timeupdate` (`adapter.js:514-516`). Upstream measured that `timeupdate` reports a slightly *longer* duration than the one `setCurrentTime` checks (61.867 vs 61.853, videojs/video.js#9992 body).
  - Vimeo documents that `getDuration()` is "rounded to the nearest second before playback begins" (`README.md:1093`). For a 40.7 s video, the pre-play duration can therefore be 41.
- So a clamp to `duration` can still exceed Vimeo's limit, and you get a RangeError. Your `currentTime = 100` test bypasses all clamps. That only happens from code writing `media.currentTime` directly; our code has no such caller (`grep "currentTime =" assets/core/ts assets/src/js` finds only an unrelated `v3/shared/utils/video.ts:163`).

**Upstream status:**

- videojs/video.js#9991 "Vimeo Raises an Error When Seeking Past the Duration": closed by PR #9992 (merged 2026-12-18, commit `5dda423`).
- On `main` (`packages/adapters/vimeo-video/src/adapter.ts`):
  - the error listener ignores method errors except a failed `loadVideo` or a `PrivacyError` play (`:743-757`);
  - a rejected seek re-reads the position and dispatches `seeked` (`:580-585`, `:340`);
  - `duration` comes only from `getDuration`/`durationchange` (`:714-720`).
- The fix is listed for `@videojs/vimeo-video` **10.10.1** in release PR #10048 (open).
- Related: #9304 (open; error detail dropped, `ready()` rejection not surfaced), #10038 and #10039 (closed as duplicates of #9991/#9304).

**Verdict:** a real bug, already fixed upstream. The patch's handlers 1 and 2 are redundant after 10.10.1. Handler 2 ("step back from the end until accepted") is also unnecessary with a correct `duration`.

### P2. Seek exactly to the end: no `ended`, the lesson never advances

**Root cause:**

- The adapter sets `#ended` only from Vimeo's `ended` event (`adapter.js:497-501`).
- Vimeo documents `ended` as "triggered any time the video playback reaches the end" (`README.md:1683-1694`). In practice it fires for playback, not for a seek. Your fact 2 shows the same.
- `getEnded()` would report true (`currentTime === duration`, `README.md:1105-1108`), but nothing polls it.

**Upstream status:**

- Acknowledged, not filed and not fixed. PR #9992 lists it under "Known issues": "A seek close to the end can stall: Vimeo sends `seeking` but no `seeked` or `ended` … This happens on main too."
- The related #9796/#9797 (merged) only clears a stale `ended` on replay.

**Cross-provider behaviour:**

- **YouTube:** the adapter emits `ended` on player state `0` (ENDED) (`node_modules/@videojs/youtube-video/dist/default/adapter.js:599-604`). `seekTo(duration)` is expected to reach that state. Not browser-verified here; add it to the test matrix.
- **HTML5:** the HTML spec fires `ended` when the current playback position *reaches* the end while playing forwards. A seek counts (WHATWG HTML, "media element … reaches the end"). Browsers fire it for a seek to `duration`. Verify on Safari.

**Verdict:** an upstream Vimeo/adapter gap. For us it is really a *product rule*: "a learner who moves to the end has finished the video". That rule belongs in our bridge, not the Vimeo prototype. Option C:

- in `Player.ts` `sync()` (`:76-104`), emit `ended` once when `next.duration > 0 && next.currentTime >= next.duration - 0.25 && next.paused` and not already ended. Reset the latch on `play` or a backwards seek;
- this covers skin, hotkey and `Player.seek` paths for every provider, because they all update the store;
- a provider that also fires a real `ended` is de-duplicated by the latch;
- it removes the patch's synthetic `play()` → 1.5 s timer → `pause()` sequence. That sequence also starts playback the user did not ask for.

### P3. Seek before the embed is ready

Works in 10.10.0, as you found. The adapter queues the call on `#loadComplete` (`adapter.js:215-218`, `#afterLoad` at `:407-409`). Nothing to do.

### P4. Resume position ends at 0 without the verify loop

**Root cause (upstream adapter behaviour, triggered by our markup):**

1. `templates/single/video/vimeo.php:51` renders `<vimeo-video src="…">`. The element is upgraded when the code-split module loads (`elements.ts:25`).
2. During upgrade, the constructor builds the shadow template. The template puts the embed URL straight into the `<iframe src>` from the attributes (`@videojs/html/dist/default/media/vimeo-video/adapter.js:8-12`).
3. The constructor then creates the adapter and calls `attach()` (`@videojs/media/dist/default/dom/custom-media-element/custom-media-element.js:247-248`). Because the iframe already has a `src`, `#createPlayer` builds the `VimeoPlayer` at once (`vimeo-video adapter.js:75-80`, `:163-185`).
4. After the constructor, the browser calls `attributeChangedCallback('src', null, url)` (`custom-media-element.js:305-312`). That runs `adapter.src = url` and then the `source` setter. The adapter's `#src` is still `""`, so `srcChanged` is true and `load()` runs (`adapter.js:308-316`). The player already exists, so `load()` calls `player.loadVideo()` **for the same video** (`:152-156`).
5. The first `loaded` (from the initial embed) resolves the new load barrier. The adapter then dispatches `loadedmetadata` (`:438-464`), and our `#onReady` sends the resume seek (`lesson/player.ts:215`).
6. The queued `loadVideo` then completes and resets Vimeo to 0. Vimeo does not carry a position or `#t=` across `loadVideo`; a maintainer measured `loadVideo({url:'…#t=20s'})` → 0.0, while `setCurrentTime(20)` after `loaded` → 20.0 (comment on videojs/video.js#10035).

The same code is still on `main`: the `source` setter is at `adapter.ts:452-466`, and the constructor attach is at `packages/media/src/dom/custom-media-element/custom-media-element.ts:324-325`. The JS-created path does **not** double-load:

- `createMediaElement` (`elements.ts:378-391`) creates the element without attributes, so `attach` finds no iframe `src` and creates no player (`adapter.js:165-174`);
- the later `setAttribute('src')` then builds one embed through `load()` → `#createPlayer` (`:141-149`).

This is a strong inference from source. Confirm with one breakpoint on `VimeoPlayer.prototype.loadVideo` on a lesson page.

**Is there a supported start-time / resume API?**

- **`currentTime` attribute/prop:** no. `currentTime` is not in the element's `properties` (`custom-media-element.js:134-169`), and the adapter resets it on every load (`adapter.js:420-422`).
- **`source.engine.vimeo` embed params:** these *are* passed through, both to the first iframe URL (`adapter.js:589-601`) and to `loadVideo` (`:619-626`). But they become query parameters (`serializeEmbedParams`). Vimeo reads a start time only from the `#t=` URL **fragment**, so this cannot express a start time.
- **`#t=` in `src`:** not supported. `parseVimeoSource` keeps only id and hash (`@videojs/media/dist/default/core/source/vimeo.js:12-43`). Feature request videojs/video.js#10035 (open, maintainer-acknowledged, branch exists) adds it for the first embed only.
- **YouTube** already supports `t=` → `startSeconds` (`youtube-video adapter.js:189-190`; `parseStartTime` in `@videojs/media/.../source/youtube.js:44-52`). This asymmetry is why a resume API at our layer should stay `seek after ready`, not provider URL tricks.
- **Caveat for any pre-play seek on Vimeo:** "Setting the current time before playback has started will cause playback to start" (`README.md:1066-1069`). Resume via `seek()` on `ready` may therefore autoplay a Vimeo lesson. `#t=` would avoid that once #10035 ships.

**Verdict:** the verify/re-apply loop fights a reload we cause ourselves. Option B removes the reload. A single `seek` after `ready` then sticks, and P3 shows queued seeks work.

## 3. Extension points in v10 (why not subclass)

- **Adapter injection:** `CustomMediaElement(tag, Adapter)` is the only way to bind an adapter to an element. It is marked `@internal` (`@videojs/media/dist/dev/dom/custom-media-element/custom-media-element.d.ts:48-49`). The public `@videojs/html/media/vimeo-video` export gives a `VimeoVideo` class whose adapter is fixed in a closure (`media/vimeo-video/adapter.js:6,25`). Upstream's bring-your-own-media PR (#2603, per `videojs-v10-maintainability.md` F5) is still not public API.
- **Subclassing `VimeoAdapter`:** it is exported (`@videojs/vimeo-video`). Overriding `set currentTime` with `super` is possible. But all state (`#ended`, `#paused`, `#duration`, `#player` events) is in ES private fields (`adapter.js:30-63`), so a subclass cannot raise `ended` properly. That is exactly why the patch needs `__tutorEnded` getter overrides.
- **Store features:** `definePlayerFeature` is `@internal` (`@videojs/core/dist/dev/core/feature.d.ts:35-37`). The features guide documents only combining built-in bundles (`@videojs/html/docs/guides/features.md:45-54`).
- **Supported seams we already own:** the `TutorPlayer` bridge (`Player.ts:44-104`, store subscription) and the media element we create (`elements.ts:378-405`). Both are public-API-only. All three remaining fixes fit there.

## 4. Upstream issues to file or link

| Status | Item | Action |
| --- | --- | --- |
| Fixed, unreleased | #9991 / PR #9992: seek past duration is fatal; `timeupdate` duration drift | Track release PR #10048 → bump to 10.10.1, delete P1 code |
| Open | #9304: Vimeo swallows exceptions / drops error detail / ignores `ready()` rejection | Link; it explains why the patch remapped `code` to 4 |
| Open | #10035: Vimeo `#t=` start time | 👍 + comment with our resume use case (first-embed start time avoids the "seek starts playback" rule) |
| **To file** | Vimeo: a seek to the end fires no `ended` (and sometimes no `seeked`); mentioned only as a known issue in #9992 | New bug: suggest checking `getEnded()` on `seeked`, or treating `seconds >= duration` in `seeked` as ended |
| **To file** | Declarative `<vimeo-video src>` loads twice: the constructor builds the embed, then `attributeChangedCallback('src')` calls `loadVideo` for the same video and resets any seek made at `loadedmetadata` | New bug against `vimeo-video`: `source` setter/`load()` should skip `loadVideo` when the attached embed already shows that video. Include the line references from §2 P4 |

## 5. Risks and checks before deleting the patch

- Re-run your four browser cases after A+B+C on Vimeo, YouTube and HTML5. Also add "drag the slider to the end before first play" for Vimeo: it uses the rounded pre-play duration.
- `tests/js/core/services/player/vimeoPatch.test.ts` goes away. Move the end-detection cases to `Player` tests (fake store: `currentTime === duration`, paused → one `ended`; replay → latch reset).
- Keep the Vimeo fullscreen resync (`videojs-v10-maintainability.md` F8). It is unrelated to this patch.
- Until 10.10.1 is on npm, choose between D (pnpm patch) and keeping only the error part of the current patch. Do not ship both.
