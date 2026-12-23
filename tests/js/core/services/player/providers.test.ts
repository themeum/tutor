import { describe, expect, it } from 'vitest';

import { detectSource, providerFromUrl, vimeoVideoId, youtubeVideoId } from '@Core/ts/services/player/providers';

describe('youtubeVideoId', () => {
  it.each([
    ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
    ['https://www.youtube.com/watch?x=1&v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
    ['https://youtu.be/dQw4w9WgXcQ?t=10', 'dQw4w9WgXcQ'],
    ['https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0', 'dQw4w9WgXcQ'],
    ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
    ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
    ['https://www.youtube.com/live/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
    ['https://www.youtube.com/watch?v=abc%26list=x', null],
    ['https://www.youtube.com/watch?v=invalid!id@', null],
    ['https://www.youtube.com/embed/videoseries?list=PL123', null],
    ['https://www.youtube.com/watch?v=watch', null],
    ['https://www.youtube.com/live_stream?channel=UC123', null],
    ['https://www.youtube.com/embed/live_stream?channel=UC123', null],
    ['https://example.com/dQw4w9WgXcQ', null],
    ['not a url', null],
  ])('%s -> %s', (url, expected) => {
    expect(youtubeVideoId(url)).toBe(expected);
  });
});

describe('vimeoVideoId', () => {
  it('parses plain, unlisted and player urls', () => {
    expect(vimeoVideoId('https://vimeo.com/12345')).toEqual({ id: '12345', hash: undefined });
    expect(vimeoVideoId('https://vimeo.com/12345/abcdef')).toEqual({ id: '12345', hash: 'abcdef' });
    expect(vimeoVideoId('https://vimeo.com/12345/1234567890')).toEqual({ id: '12345', hash: '1234567890' });
    expect(vimeoVideoId('https://player.vimeo.com/video/12345?h=abcdef')).toEqual({ id: '12345', hash: 'abcdef' });
    expect(vimeoVideoId('https://player.vimeo.com/video/12345/abcdef')).toEqual({ id: '12345', hash: 'abcdef' });
    expect(vimeoVideoId('https://vimeo.com/channels/staffpicks/12345')).toEqual({ id: '12345', hash: undefined });
    expect(vimeoVideoId('https://vimeo.com/showcase/1/video/12345')).toEqual({ id: '12345', hash: undefined });
    expect(vimeoVideoId('https://vimeo.com/groups/team/videos/12345')).toEqual({ id: '12345', hash: undefined });
    // A listing URL has no video id; the numbers before `videos` are group ids.
    expect(vimeoVideoId('https://vimeo.com/groups/123/videos')).toBeNull();
    expect(vimeoVideoId('https://vimeo.com/showcase/1/video')).toBeNull();
    expect(vimeoVideoId('https://vimeo.com/notanid')).toBeNull();
    expect(vimeoVideoId('https://example.com/12345')).toBeNull();
  });
});

describe('providerFromUrl', () => {
  it('classifies known hosts and same/cross-origin files', () => {
    expect(providerFromUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ')).toBe('youtube');
    expect(providerFromUrl('https://vimeo.com/123')).toBe('vimeo');
    expect(providerFromUrl('https://cdn.example.com/a.mp4', 'lesson.test')).toBe('external');
    expect(providerFromUrl('https://lesson.test/wp-content/uploads/a.mp4', 'lesson.test')).toBe('html5');
    expect(providerFromUrl('/wp-content/uploads/a.mp4', 'lesson.test')).toBe('html5');
  });
});

describe('detectSource', () => {
  it('reads a native video element and its source', () => {
    const root = document.createElement('div');
    root.innerHTML =
      '<video class="tutorPlayer" poster="p.jpg"><source src="https://cdn.example.com/a.mp4" type="video/mp4"></video>';

    expect(detectSource(root.querySelector('video') as Element)).toEqual({
      provider: 'external',
      src: 'https://cdn.example.com/a.mp4',
      poster: 'p.jpg',
    });
  });

  it('reads a YouTube iframe embed', () => {
    const root = document.createElement('div');
    root.innerHTML = '<div class="tutorPlayer"><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe></div>';

    expect(detectSource(root.querySelector('.tutorPlayer') as Element)).toEqual({
      provider: 'youtube',
      src: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    });
  });

  it('reads a native video element with a relative source', () => {
    const root = document.createElement('div');
    root.innerHTML = '<video src="media/video.mp4"></video>';

    expect(detectSource(root.querySelector('video') as Element)).toEqual({
      provider: 'html5',
      src: 'media/video.mp4',
      poster: undefined,
    });
  });

  it('returns null when nothing playable is present', () => {
    const root = document.createElement('div');
    root.innerHTML = '<div class="tutorPlayer"></div>';

    expect(detectSource(root.querySelector('.tutorPlayer') as Element)).toBeNull();
  });
});
