import { afterEach, describe, expect, it, vi } from 'vitest';

import type { PlayerEventMap, TutorPlayer } from '@Core/ts/types/player';

import {
  getPercentage,
  type LessonEnvironment,
  LessonPlaybackController,
  type PlayerData,
  readPlayerData,
} from '@LearningArea/lesson/player';

type Handler = (payload: unknown) => void;

function createFakePlayer(overrides: Partial<TutorPlayer> = {}) {
  const handlers = new Map<string, Set<Handler>>();

  const player: TutorPlayer = {
    provider: 'html5',
    element: document.createElement('div'),
    media: null,
    getCurrentTime: vi.fn(() => 0),
    getDuration: vi.fn(() => 100),
    isPaused: vi.fn(() => true),
    getVolume: vi.fn(() => 1),
    setVolume: vi.fn(),
    isMuted: vi.fn(() => false),
    setMuted: vi.fn(),
    isFullscreen: vi.fn(() => false),
    play: vi.fn(async () => undefined),
    pause: vi.fn(),
    seek: vi.fn(),
    on: vi.fn((event: keyof PlayerEventMap, handler: Handler) => {
      const set = handlers.get(event) ?? new Set<Handler>();
      set.add(handler);
      handlers.set(event, set);
      return () => set.delete(handler);
    }),
    dispose: vi.fn(),
    ...overrides,
  };

  const emit = <E extends keyof PlayerEventMap>(event: E, payload: Partial<PlayerEventMap[E]> = {}): void => {
    handlers.get(event)?.forEach((handler) => handler({ player, ...payload }));
  };

  return { player, emit };
}

function createEnvironment(overrides: Partial<LessonEnvironment> = {}): LessonEnvironment {
  return {
    proActive: true,
    autoPlayNext: false,
    isMobile: false,
    syncIntervalSeconds: 10,
    syncPlayback: vi.fn(),
    fetchNextUrl: vi.fn(async () => null),
    toastWarning: vi.fn(),
    openUrl: vi.fn(),
    document,
    ...overrides,
  };
}

const strictData: PlayerData = {
  strict_mode: true,
  control_video_lesson_completion: true,
  lesson_completed: false,
  is_enrolled: true,
  post_id: 1,
  required_percentage: 80,
  video_duration: 100,
};

afterEach(() => {
  document.body.innerHTML = '';
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('getPercentage', () => {
  it('rounds the ratio and guards zero/negative totals', () => {
    expect(getPercentage(85, 100)).toBe(85);
    expect(getPercentage(1, 3)).toBe(33);
    expect(getPercentage(0, 100)).toBe(0);
    expect(getPercentage(5, 0)).toBe(0);
  });
});

describe('readPlayerData', () => {
  it('parses the hidden tracking input', () => {
    const input = document.createElement('input');
    input.id = 'tutor_video_tracking_information';
    input.value = JSON.stringify({ post_id: 3, strict_mode: true });
    document.body.append(input);

    expect(readPlayerData(document)).toEqual({ post_id: 3, strict_mode: true });
  });

  it('coerces numeric fields localized as strings', () => {
    const input = document.createElement('input');
    input.id = 'tutor_video_tracking_information';
    input.value = JSON.stringify({ best_watch_time: '0.666892', video_duration: '61', post_id: 3, lesson_title: '7' });
    document.body.append(input);

    expect(readPlayerData(document)).toEqual({
      best_watch_time: 0.666892,
      video_duration: 61,
      post_id: 3,
      lesson_title: '7',
    });
  });

  it('returns an empty object when missing or invalid', () => {
    expect(readPlayerData(document)).toEqual({});

    const input = document.createElement('input');
    input.id = 'tutor_video_tracking_information';
    input.value = 'not json';
    document.body.append(input);

    expect(readPlayerData(document)).toEqual({});

    input.value = 'null';

    expect(readPlayerData(document)).toEqual({});
  });
});

describe('LessonPlaybackController strict mode', () => {
  it('seeks back and warns on a forward jump', () => {
    const { player, emit } = createFakePlayer();
    const env = createEnvironment();
    const controller = new LessonPlaybackController(player, strictData, env);
    controller.start();

    emit('ready');
    emit('timeupdate', { currentTime: 50 });

    expect(player.seek).toHaveBeenCalledWith(0);
    expect(env.toastWarning).toHaveBeenCalledTimes(1);
  });

  it('allows natural playback progression within tolerance', () => {
    const { player, emit } = createFakePlayer();
    const controller = new LessonPlaybackController(player, strictData, createEnvironment());
    controller.start();

    emit('ready');
    emit('timeupdate', { currentTime: 1 });
    emit('timeupdate', { currentTime: 2 });

    expect(player.seek).not.toHaveBeenCalled();
  });

  it('allows progress that arrived late while timers were throttled', () => {
    let now = 0;
    vi.spyOn(performance, 'now').mockImplementation(() => now);

    const { player, emit } = createFakePlayer();
    const controller = new LessonPlaybackController(player, strictData, createEnvironment());
    controller.start();

    emit('ready');
    emit('play');

    now = 5_000;
    emit('timeupdate', { currentTime: 6 });
    expect(player.seek).not.toHaveBeenCalled();

    now = 6_500;
    emit('timeupdate', { currentTime: 30 });
    expect(player.seek).toHaveBeenCalledWith(6);
  });

  it('blocks a forward seek performed while paused', () => {
    let now = 0;
    vi.spyOn(performance, 'now').mockImplementation(() => now);

    const { player, emit } = createFakePlayer();
    const controller = new LessonPlaybackController(player, strictData, createEnvironment());
    controller.start();

    emit('ready');
    emit('play');

    now = 1_000;
    emit('timeupdate', { currentTime: 1 });
    expect(player.seek).not.toHaveBeenCalled();

    emit('pause');

    now = 700_000;
    emit('timeupdate', { currentTime: 301 });
    expect(player.seek).toHaveBeenCalledWith(1);
  });

  it('rejects is_ended sync in strict mode when duration has not been watched', () => {
    const { player, emit } = createFakePlayer();
    player.getDuration = vi.fn(() => 100);
    const env = createEnvironment({ proActive: true });
    const controller = new LessonPlaybackController(player, strictData, env);
    controller.start();

    emit('ready');
    // maxSeekTime is 0, duration is 100
    emit('ended');

    expect(env.syncPlayback).toHaveBeenCalledWith(expect.not.objectContaining({ is_ended: true }));
  });

  it('destroys controller and clears timers when player is disposed', () => {
    vi.useFakeTimers();
    const { player, emit } = createFakePlayer();
    const env = createEnvironment({ proActive: true });
    const controller = new LessonPlaybackController(player, { post_id: 1 }, env);
    controller.start();

    emit('play');
    vi.advanceTimersByTime(10_000);
    expect(env.syncPlayback).toHaveBeenCalledTimes(1);

    emit('dispose', { player });

    vi.advanceTimersByTime(20_000);
    expect(env.syncPlayback).toHaveBeenCalledTimes(1);
  });
});

describe('LessonPlaybackController sync', () => {
  it('syncs on the interval while playing and again on pause', () => {
    vi.useFakeTimers();
    const { player, emit } = createFakePlayer();
    const env = createEnvironment();
    const controller = new LessonPlaybackController(player, { post_id: 1 }, env);
    controller.start();

    emit('play');
    vi.advanceTimersByTime(10_000);
    expect(env.syncPlayback).toHaveBeenCalledTimes(1);

    emit('pause');
    expect(env.syncPlayback).toHaveBeenCalledTimes(2);

    vi.advanceTimersByTime(10_000);
    expect(env.syncPlayback).toHaveBeenCalledTimes(2);
  });

  it('does not sync when pro is inactive', () => {
    vi.useFakeTimers();
    const { player, emit } = createFakePlayer();
    const env = createEnvironment({ proActive: false });
    const controller = new LessonPlaybackController(player, { post_id: 1 }, env);
    controller.start();

    emit('play');
    vi.advanceTimersByTime(30_000);
    emit('pause');

    expect(env.syncPlayback).not.toHaveBeenCalled();
  });
});

describe('LessonPlaybackController resume', () => {
  it('seeks to the floored best watch time on ready', () => {
    const { player, emit } = createFakePlayer();
    const controller = new LessonPlaybackController(player, { best_watch_time: 42.7, post_id: 1 }, createEnvironment());
    controller.start();

    emit('ready');

    expect(player.seek).toHaveBeenCalledWith(42);
  });

  it('does not seek for a localized best watch time under a second', () => {
    const { player, emit } = createFakePlayer();
    // A seek to 0 would only hide the native poster.
    const data = { best_watch_time: 0.666892, post_id: 1 };
    const controller = new LessonPlaybackController(player, data, createEnvironment());
    controller.start();

    emit('ready');

    expect(player.seek).not.toHaveBeenCalled();
  });

  it('does not resume when pro is inactive', () => {
    const { player, emit } = createFakePlayer();
    const env = createEnvironment({ proActive: false });
    const controller = new LessonPlaybackController(player, { best_watch_time: 42, post_id: 1 }, env);
    controller.start();

    emit('ready');

    expect(player.seek).not.toHaveBeenCalled();
  });
});

describe('LessonPlaybackController completion button', () => {
  it('disables the button and adds the legacy tooltip when Alpine is absent', () => {
    document.body.innerHTML = '<button name="complete_lesson_btn"></button>';
    const { player, emit } = createFakePlayer();
    const controller = new LessonPlaybackController(player, strictData, createEnvironment());
    controller.start();

    emit('ready');

    const btn = document.querySelector('button[name="complete_lesson_btn"]') as HTMLButtonElement;
    expect(btn.disabled).toBe(true);
    expect(btn.parentElement?.classList.contains('tooltip-wrap')).toBe(true);
    expect(btn.nextElementSibling?.classList.contains('tooltip-txt')).toBe(true);
  });

  it('uses the Alpine tooltip when Alpine is present', () => {
    const globalWindow = window as unknown as { Alpine?: { initTree: (node: HTMLElement) => void } };
    globalWindow.Alpine = { initTree: vi.fn() };

    try {
      document.body.innerHTML = '<button name="complete_lesson_btn"></button>';
      const { player, emit } = createFakePlayer();
      const controller = new LessonPlaybackController(player, strictData, createEnvironment());
      controller.start();

      emit('ready');

      const btn = document.querySelector('button[name="complete_lesson_btn"]') as HTMLButtonElement;
      const wrapper = btn.parentElement;
      const template = btn.nextElementSibling as HTMLTemplateElement | null;
      expect(wrapper?.classList.contains('tutor-tooltip-wrap')).toBe(true);
      expect(wrapper?.getAttribute('x-ref')).toBe('trigger');
      expect(template?.tagName).toBe('TEMPLATE');
      expect(template?.getAttribute('x-teleport')).toBe('body');
      expect(template?.content.querySelector('.tutor-tooltip')?.textContent).toContain('80%');
      expect(globalWindow.Alpine.initTree).toHaveBeenCalledTimes(1);
    } finally {
      delete globalWindow.Alpine;
    }
  });

  it('enables the button once the required percentage is reached', () => {
    document.body.innerHTML = '<button name="complete_lesson_btn" disabled></button>';
    const { player, emit } = createFakePlayer({
      getCurrentTime: vi.fn(() => 85),
      getDuration: vi.fn(() => 100),
    });
    const controller = new LessonPlaybackController(
      player,
      { ...strictData, best_watch_time: 85 },
      createEnvironment(),
    );
    controller.start();

    emit('ready');

    const btn = document.querySelector('button[name="complete_lesson_btn"]') as HTMLButtonElement;
    expect(btn.disabled).toBe(false);
    expect(btn.nextElementSibling).toBeNull();
  });
});

describe('LessonPlaybackController mobile vimeo', () => {
  it('starts muted and unmutes on play for mobile vimeo', () => {
    const { player, emit } = createFakePlayer({ provider: 'vimeo' });
    const env = createEnvironment({ isMobile: true });
    const controller = new LessonPlaybackController(player, { post_id: 1 }, env);
    controller.start();

    emit('ready');
    expect(player.setMuted).toHaveBeenCalledWith(true);

    emit('play');
    expect(player.setMuted).toHaveBeenCalledWith(false);
  });
});

describe('LessonPlaybackController fullscreen', () => {
  it('toggles is-fullscreen on the host element', () => {
    const { player, emit } = createFakePlayer();
    const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
    controller.start();

    emit('fullscreenchange', { fullscreen: true });
    expect(player.element.classList.contains('is-fullscreen')).toBe(true);

    emit('fullscreenchange', { fullscreen: false });
    expect(player.element.classList.contains('is-fullscreen')).toBe(false);
  });

  it('sets the lesson title on fullscreen and clears it on exit', () => {
    const { player, emit } = createFakePlayer();
    const controller = new LessonPlaybackController(
      player,
      { post_id: 1, lesson_title: 'Direct Links To Video Files' },
      createEnvironment(),
    );
    controller.start();

    emit('fullscreenchange', { fullscreen: true });
    expect(player.element.getAttribute('content-title')).toBe('Direct Links To Video Files');

    emit('fullscreenchange', { fullscreen: false });
    expect(player.element.getAttribute('content-title')).toBe('');
  });

  it('clears the title on fullscreen without a lesson title', () => {
    const { player, emit } = createFakePlayer();
    const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
    controller.start();

    emit('fullscreenchange', { fullscreen: true });
    expect(player.element.getAttribute('content-title')).toBe('');
  });

  it('resets a stuck provider flag and re-syncs the store on exit', async () => {
    Object.defineProperty(document, 'fullscreenElement', { configurable: true, value: null });
    const resync = vi.fn();
    document.addEventListener('webkitfullscreenchange', resync);

    try {
      const exitFullscreen = vi.fn(() => undefined);
      const media = Object.assign(document.createElement('div'), { exitFullscreen });
      const { player, emit } = createFakePlayer({ isFullscreen: vi.fn(() => true), media });
      const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
      controller.start();

      emit('fullscreenchange', { fullscreen: false });

      expect(exitFullscreen).toHaveBeenCalledTimes(1);
      await vi.waitFor(() => expect(resync).toHaveBeenCalledTimes(1));
      controller.destroy();
    } finally {
      document.removeEventListener('webkitfullscreenchange', resync);
    }
  });

  it('skips the re-sync on a healthy exit', () => {
    Object.defineProperty(document, 'fullscreenElement', { configurable: true, value: null });
    const resync = vi.fn();
    document.addEventListener('webkitfullscreenchange', resync);

    try {
      const exitFullscreen = vi.fn(() => undefined);
      const media = Object.assign(document.createElement('div'), { exitFullscreen });
      const { player, emit } = createFakePlayer({ isFullscreen: vi.fn(() => false), media });
      const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
      controller.start();

      emit('fullscreenchange', { fullscreen: false });

      expect(exitFullscreen).not.toHaveBeenCalled();
      expect(resync).not.toHaveBeenCalled();
      controller.destroy();
    } finally {
      document.removeEventListener('webkitfullscreenchange', resync);
    }
  });

  it('still re-syncs when the media has no fullscreen API or it rejects', async () => {
    Object.defineProperty(document, 'fullscreenElement', { configurable: true, value: null });
    const resync = vi.fn();
    document.addEventListener('webkitfullscreenchange', resync);

    try {
      const { player, emit } = createFakePlayer({ isFullscreen: vi.fn(() => true), media: null });
      const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
      controller.start();

      emit('fullscreenchange', { fullscreen: false });

      await vi.waitFor(() => expect(resync).toHaveBeenCalledTimes(1));

      const rejecting = Object.assign(document.createElement('div'), {
        exitFullscreen: vi.fn(() => Promise.reject(new Error('gone'))),
      });
      const retry = createFakePlayer({ isFullscreen: vi.fn(() => true), media: rejecting });
      const retryController = new LessonPlaybackController(retry.player, { post_id: 1 }, createEnvironment());
      retryController.start();

      retry.emit('fullscreenchange', { fullscreen: false });

      await vi.waitFor(() => expect(resync).toHaveBeenCalledTimes(2));
      controller.destroy();
      retryController.destroy();
    } finally {
      document.removeEventListener('webkitfullscreenchange', resync);
    }
  });
});

describe('LessonPlaybackController auto-next', () => {
  it('loads the next url after playing once and ending', async () => {
    const { player, emit } = createFakePlayer();
    const env = createEnvironment({ autoPlayNext: true, fetchNextUrl: vi.fn(async () => 'https://next.example') });
    const controller = new LessonPlaybackController(player, { post_id: 5 }, env);
    controller.start();

    emit('play');
    emit('ended');

    await vi.waitFor(() => expect(env.openUrl).toHaveBeenCalledWith('https://next.example'));
  });

  it('does not load the next url when the video never played', () => {
    const { player, emit } = createFakePlayer();
    const env = createEnvironment({ autoPlayNext: true });
    const controller = new LessonPlaybackController(player, { post_id: 5 }, env);
    controller.start();

    emit('ended');

    expect(env.fetchNextUrl).not.toHaveBeenCalled();
  });
});

describe('LessonPlaybackController loading spinner', () => {
  it('keeps spinner visible until media has data, then removes it', () => {
    vi.useFakeTimers();
    const container = document.createElement('div');
    container.className = 'tutor-video-player';
    const spinner = document.createElement('div');
    spinner.className = 'loading-spinner';
    const playerEl = document.createElement('div');
    container.appendChild(spinner);
    container.appendChild(playerEl);
    document.body.appendChild(container);

    let duration = 0;
    const { player, emit } = createFakePlayer({
      element: playerEl,
      getDuration: () => duration,
    });
    const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
    controller.start();

    emit('ready');
    expect(container.querySelector('.loading-spinner')).not.toBeNull();
    expect(spinner.classList.contains('hide')).toBe(false);

    duration = 120;
    emit('timeupdate', { currentTime: 0, duration: 120 });

    expect(spinner.classList.contains('hide')).toBe(true);
    vi.advanceTimersByTime(300);
    expect(container.querySelector('.loading-spinner')).toBeNull();

    container.remove();
  });

  it('removes spinner immediately if play starts', () => {
    vi.useFakeTimers();
    const container = document.createElement('div');
    container.className = 'tutor-video-player';
    const spinner = document.createElement('div');
    spinner.className = 'loading-spinner';
    const playerEl = document.createElement('div');
    container.appendChild(spinner);
    container.appendChild(playerEl);
    document.body.appendChild(container);

    const { player, emit } = createFakePlayer({
      element: playerEl,
      getDuration: () => 0,
    });
    const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
    controller.start();

    emit('ready');
    expect(container.querySelector('.loading-spinner')).not.toBeNull();

    emit('play');
    expect(spinner.classList.contains('hide')).toBe(true);
    vi.advanceTimersByTime(300);
    expect(container.querySelector('.loading-spinner')).toBeNull();

    container.remove();
  });

  it('keeps the spinner while buffering and drops it on error', () => {
    vi.useFakeTimers();
    const container = document.createElement('div');
    container.className = 'tutor-video-player';
    const spinner = document.createElement('div');
    spinner.className = 'loading-spinner';
    const playerEl = document.createElement('div');
    container.appendChild(spinner);
    container.appendChild(playerEl);
    document.body.appendChild(container);

    const { player, emit } = createFakePlayer({
      element: playerEl,
      getDuration: () => 0,
    });
    const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
    controller.start();

    emit('ready');
    expect(container.querySelector('.loading-spinner')).not.toBeNull();

    // A slow buffer must not hide the spinner: metadata still hasn't arrived.
    vi.advanceTimersByTime(2600);
    expect(spinner.classList.contains('hide')).toBe(false);

    // A failed load removes it so the error dialog is visible.
    emit('error');
    expect(spinner.classList.contains('hide')).toBe(true);
    vi.advanceTimersByTime(300);
    expect(container.querySelector('.loading-spinner')).toBeNull();

    container.remove();
  });

  it('drops the spinner at the hard cap when the provider never becomes ready', () => {
    vi.useFakeTimers();
    const container = document.createElement('div');
    container.className = 'tutor-video-player';
    const spinner = document.createElement('div');
    spinner.className = 'loading-spinner';
    const playerEl = document.createElement('div');
    container.appendChild(spinner);
    container.appendChild(playerEl);
    document.body.appendChild(container);

    const { player, emit } = createFakePlayer({
      element: playerEl,
      getDuration: () => 0,
    });
    const controller = new LessonPlaybackController(player, { post_id: 1 }, createEnvironment());
    controller.start();

    emit('ready');
    vi.advanceTimersByTime(2500);
    expect(spinner.classList.contains('hide')).toBe(false);

    vi.advanceTimersByTime(7500);
    expect(spinner.classList.contains('hide')).toBe(true);
    vi.advanceTimersByTime(300);
    expect(container.querySelector('.loading-spinner')).toBeNull();

    container.remove();
  });
});
