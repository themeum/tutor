import { afterEach, describe, expect, it, vi } from 'vitest';

import {
  applyUnsupportedControlsPatch,
  createMediaElement,
  createPlayerElement,
  defineVideoPlayer,
  loadProviderModule,
  resolveProvider,
  setPlayerElementHooks,
  type VideoPlayerElement,
} from '@Core/ts/services/player/elements';

describe('elements', () => {
  it('creates video element for html5 source', () => {
    const el = createMediaElement(
      { provider: 'html5', src: 'https://test.com/a.mp4', poster: 'https://test.com/p.jpg' },
      document,
    );
    expect(el.tagName.toLowerCase()).toBe('video');
    expect(el.getAttribute('src')).toBe('https://test.com/a.mp4');
    expect(el.getAttribute('poster')).toBe('https://test.com/p.jpg');
    expect(el.hasAttribute('playsinline')).toBe(true);
  });

  it('creates youtube-video element for youtube source', () => {
    const el = createMediaElement(
      { provider: 'youtube', src: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' },
      document,
    );
    expect(el.tagName.toLowerCase()).toBe('youtube-video');
    expect(el.getAttribute('src')).toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
  });

  it('creates vimeo-video element for vimeo source', () => {
    const el = createMediaElement({ provider: 'vimeo', src: 'https://vimeo.com/123456789' }, document);
    expect(el.tagName.toLowerCase()).toBe('vimeo-video');
    expect(el.getAttribute('src')).toBe('https://vimeo.com/123456789');
  });

  it('patches shadow root with styles to hide unsupported controls', () => {
    const host = document.createElement('div');
    const shadow = host.attachShadow({ mode: 'open' });
    applyUnsupportedControlsPatch(host);

    const hasAdopted = shadow.adoptedStyleSheets?.some((s) => {
      const rules = Array.from(s.cssRules || [])
        .map((r) => r.cssText)
        .join(' ');
      return rules.includes('media-cast-button') || rules.includes('media-pip-button');
    });
    const style = shadow.querySelector('style');
    const hasStyle = style && style.textContent?.includes('media-cast-button');

    expect(Boolean(hasAdopted || hasStyle)).toBe(true);
  });

  it('creates player element tree with host and skin', () => {
    const player = createPlayerElement({ provider: 'html5', src: 'https://test.com/a.mp4' }, document);
    expect(player.tagName.toLowerCase()).toBe('tutor-video-player');
    const skin = player.querySelector('video-skin');
    expect(skin).not.toBeNull();
    const video = skin?.querySelector('video');
    expect(video).not.toBeNull();
    expect(video?.getAttribute('src')).toBe('https://test.com/a.mp4');
  });
});

describe('resolveProvider', () => {
  const container = (html: string): HTMLElement => {
    const host = document.createElement('div');
    host.innerHTML = html;
    return host;
  };

  it('reads embed providers from their tags', () => {
    expect(resolveProvider(container('<youtube-video src="https://www.youtube.com/watch?v=a"></youtube-video>'))).toBe(
      'youtube',
    );
    expect(resolveProvider(container('<vimeo-video src="https://vimeo.com/1"></vimeo-video>'))).toBe('vimeo');
  });

  it('classifies native video by source host', () => {
    expect(resolveProvider(container('<video src="https://cdn.other.test/a.mp4"></video>'))).toBe('external');
    expect(resolveProvider(container('<video src="/uploads/a.mp4"></video>'))).toBe('html5');
    expect(resolveProvider(container('<video><source src="/uploads/a.mp4"></video>'))).toBe('html5');
  });

  it('falls back to html5 without media', () => {
    expect(resolveProvider(container(''))).toBe('html5');
  });
});

describe('deferred provider adapters', () => {
  afterEach(() => {
    document.body.innerHTML = '';
  });

  it('loads a provider adapter on demand, exactly once, holding a declared src until it upgrades', async () => {
    expect(customElements.get('vimeo-video')).toBeUndefined();
    defineVideoPlayer();

    // A declared <vimeo-video src> connects before the chunk is requested. Upgrading with
    // `src` set would build the embed and then `loadVideo` it a second time.
    const host = createPlayerElement({ provider: 'vimeo', src: 'https://vimeo.com/123456789' }, document);
    document.body.appendChild(host);
    const media = host.querySelector('vimeo-video');
    expect(media?.hasAttribute('src')).toBe(false);

    const first = loadProviderModule('vimeo');
    expect(loadProviderModule('vimeo')).toBe(first);

    await first;
    await Promise.resolve();

    expect(customElements.get('vimeo-video')).toBeDefined();
    expect(media?.getAttribute('src')).toBe('https://vimeo.com/123456789');

    host.player?.dispose();
  });
});

describe('tutor-video-player element', () => {
  afterEach(() => {
    document.body.innerHTML = '';
    setPlayerElementHooks({});
  });

  it('boots a handle on connect and releases it on dispose', () => {
    defineVideoPlayer();
    const onMount = vi.fn();
    const onDispose = vi.fn();
    setPlayerElementHooks({ onMount, onDispose });

    const host = createPlayerElement({ provider: 'html5', src: 'https://test.com/a.mp4' }, document);
    document.body.appendChild(host);

    expect(host.player).not.toBeNull();
    expect(host.getAttribute('content-title')).toBe('');
    expect(onMount).toHaveBeenCalledWith(host.player);

    const player = host.player;
    player?.dispose();

    expect(host.player).toBeNull();
    expect(onDispose).toHaveBeenCalledWith(player);
  });

  it('covers an embed with the lesson poster, else the YouTube thumbnail', () => {
    defineVideoPlayer();
    const poster = (host: Element) => (host as unknown as { poster?: string }).poster;

    const thumb = createPlayerElement({ provider: 'youtube', src: 'https://youtu.be/dQw4w9WgXcQ' }, document);
    document.body.appendChild(thumb);
    expect(poster(thumb)).toBe('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg');

    const own = createPlayerElement({ provider: 'youtube', src: 'https://youtu.be/dQw4w9WgXcQ' }, document);
    own.querySelector('youtube-video')?.setAttribute('poster', 'https://test.com/poster.jpg');
    document.body.appendChild(own);
    expect(poster(own)).toBe('https://test.com/poster.jpg');

    // Vimeo has no thumbnail fallback: only a lesson poster.
    const vimeo = createPlayerElement({ provider: 'vimeo', src: 'https://vimeo.com/123456789' }, document);
    vimeo.querySelector('vimeo-video')?.setAttribute('poster', 'https://test.com/vimeo.jpg');
    document.body.appendChild(vimeo);
    expect(poster(vimeo)).toBe('https://test.com/vimeo.jpg');

    // HTML5: the native poster alone hides on the resume seek, so the skin poster carries it too.
    const html5 = createPlayerElement(
      { provider: 'html5', src: 'https://test.com/a.mp4', poster: 'https://test.com/h.jpg' },
      document,
    );
    document.body.appendChild(html5);
    expect(poster(html5)).toBe('https://test.com/h.jpg');
  });

  it('removes the no-JS controls fallback on connect', () => {
    defineVideoPlayer();
    const host = createPlayerElement({ provider: 'html5', src: 'https://test.com/a.mp4' }, document);
    host.querySelector('video')?.setAttribute('controls', '');

    document.body.appendChild(host);

    expect(host.querySelector('video')?.hasAttribute('controls')).toBe(false);

    host.player?.dispose();
  });

  it('releases the handle when the vendor base destroys the element', () => {
    defineVideoPlayer();
    const onDispose = vi.fn();
    setPlayerElementHooks({ onDispose });

    const host = createPlayerElement({ provider: 'html5', src: 'https://test.com/a.mp4' }, document);
    document.body.appendChild(host);
    const player = host.player;

    (host as unknown as { destroy(): void }).destroy();

    expect(host.player).toBeNull();
    expect(onDispose).toHaveBeenCalledWith(player);
  });

  it('does not boot twice when the element reconnects', () => {
    defineVideoPlayer();
    const onMount = vi.fn();
    setPlayerElementHooks({ onMount });

    const host = createPlayerElement({ provider: 'html5', src: 'https://test.com/a.mp4' }, document);
    document.body.appendChild(host);
    const player = host.player;

    document.body.removeChild(host);
    document.body.appendChild(host);

    expect(host.player).toBe(player);
    expect(onMount).toHaveBeenCalledTimes(1);

    player?.dispose();
  });

  it('detects portrait YouTube video from /shorts/ in source URL', () => {
    defineVideoPlayer();
    const host = createPlayerElement(
      { provider: 'youtube', src: 'https://www.youtube.com/shorts/12345678901' },
      document,
    );
    document.body.appendChild(host);

    expect(host.classList.contains('is-portrait')).toBe(true);
    expect(host.querySelector('youtube-video')?.classList.contains('is-portrait')).toBe(true);

    host.player?.dispose();
  });

  it('detects portrait YouTube video from postMessage videoContentRect', () => {
    defineVideoPlayer();
    const host = createPlayerElement(
      { provider: 'youtube', src: 'https://www.youtube.com/watch?v=12345678901' },
      document,
    );
    document.body.appendChild(host);

    expect(host.classList.contains('is-portrait')).toBe(false);

    window.dispatchEvent(
      new MessageEvent('message', {
        data: JSON.stringify({
          event: 'infoDelivery',
          info: { videoContentRect: { width: 360, height: 640 } },
        }),
      }),
    );

    expect(host.classList.contains('is-portrait')).toBe(true);
    expect(host.querySelector('youtube-video')?.classList.contains('is-portrait')).toBe(true);

    host.player?.dispose();
  });

  it('detects narrow 4:3 YouTube video from postMessage videoContentRect', () => {
    defineVideoPlayer();
    const host = createPlayerElement(
      { provider: 'youtube', src: 'https://www.youtube.com/watch?v=12345678901' },
      document,
    );
    document.body.appendChild(host);

    expect(host.classList.contains('is-portrait')).toBe(false);

    window.dispatchEvent(
      new MessageEvent('message', {
        data: JSON.stringify({
          event: 'infoDelivery',
          info: { videoContentRect: { width: 640, height: 480 } },
        }),
      }),
    );

    expect(host.classList.contains('is-portrait')).toBe(true);
    expect(host.querySelector('youtube-video')?.classList.contains('is-portrait')).toBe(true);

    host.player?.dispose();
  });

  it('dispatches tutor-player:ready and tutor-player:dispose events on connect and dispose', () => {
    defineVideoPlayer();
    const host = createPlayerElement(
      { provider: 'youtube', src: 'https://www.youtube.com/watch?v=12345678901' },
      document,
    );

    const onReady = vi.fn();
    const onDispose = vi.fn();
    host.addEventListener('tutor-player:ready', onReady);
    host.addEventListener('tutor-player:dispose', onDispose);

    document.body.appendChild(host);

    expect(onReady).toHaveBeenCalledTimes(1);
    expect(onReady.mock.calls[0][0].detail.player).toBe(host.player);

    host.player?.dispose();
    expect(onDispose).toHaveBeenCalledTimes(1);
  });

  // Defines `video-skin`, so keep this test last in the file.
  it('patches a declared skin whose class registers after the host', async () => {
    defineVideoPlayer();

    const host = document.createElement('tutor-video-player') as unknown as VideoPlayerElement;
    host.innerHTML = '<video-skin></video-skin>';
    document.body.appendChild(host);

    const skin = host.querySelector('video-skin') as HTMLElement;
    expect(skin.shadowRoot).toBeNull();

    customElements.define(
      'video-skin',
      class extends HTMLElement {
        connectedCallback(): void {
          this.attachShadow({ mode: 'open' });
        }
      },
    );

    await Promise.resolve();

    const root = skin.shadowRoot;
    const patched = Boolean(root?.querySelector('style')) || (root?.adoptedStyleSheets?.length ?? 0) > 0;
    expect(patched).toBe(true);

    host.player?.dispose();
  });
});
