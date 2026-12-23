/**
 * Shared MathJax loading and typesetting for the page runtime (`assets/core/ts/mathjax.ts`)
 * and the React `Text` atom.
 *
 * Tutor ships no MathJax. It reuses the copy a MathJax plugin (e.g. MathJax-LaTeX)
 * loads, so sites without such a plugin download nothing. On Tutor pages the
 * plugin's script is held back (`window.tutorMathJaxSrc`, see MathJaxHelper) until
 * math is first shown.
 */

import { TUTOR_CUSTOM_EVENTS } from '@Core/ts/constant';

const MATH_PATTERN = /\$\$[^$]+\$\$|\\\(|\\\[|\\begin\{/;
// `$` pairs follow the TeX/pandoc rule (no inner edge spaces, no digit after) so prices like `$5 or $10` stay plain text.
// No lookbehind: Safari before 16.4 rejects it, which would fail the whole bundle.
const SINGLE_DOLLAR_PATTERN = /\$[^$\s](?:[^$]*[^$\s])?\$(?!\d)/;

const INLINE_STYLE_ID = 'tutor-mathjax-inline-style';
const INLINE_STYLE = `
  mjx-container,
  .MathJax_Display {
    display: inline !important;
  }
`;

type MathJaxInstance = {
  typesetPromise?: (elements: Element[]) => Promise<void>;
  typesetClear?: () => void;
  startup?: { promise?: Promise<unknown> };
  /** The configuration the page set before loading MathJax. */
  config?: Record<string, unknown>;
};

type MathJaxWindow = Window & { MathJax?: MathJaxInstance; tutorMathJaxSrc?: unknown };

/** MathJax ignores `$…$` unless the site adds it to `tex.inlineMath`, so `10$/month or 99$/year` is not math by default. */
const isSingleDollarEnabled = (): boolean => {
  const mathJax = (window as MathJaxWindow).MathJax;
  // Before MathJax loads, `window.MathJax` is still the plugin's plain config object.
  const config = (mathJax?.config ?? mathJax) as { tex?: { inlineMath?: unknown } } | undefined;

  return JSON.stringify(config?.tex?.inlineMath ?? []).includes('"$"');
};

export const hasMath = (text: string): boolean => {
  return MATH_PATTERN.test(text) || (SINGLE_DOLLAR_PATTERN.test(text) && isSingleDollarEnabled());
};

/** The plugin's script URL. Read from a read-only property PHP defines, never the DOM, which content could forge. */
const getMathJaxSrc = (): string | undefined => {
  const src = (window as MathJaxWindow).tutorMathJaxSrc;
  return typeof src === 'string' ? src : undefined;
};

const getWindowMathJax = (doc: Document): MathJaxInstance | undefined => {
  return (doc.defaultView as MathJaxWindow | null)?.MathJax;
};

const mathJaxLoading = new WeakMap<Document, Promise<void>>();

/**
 * Added only to documents Tutor typesets (preview iframes included), not to a
 * stylesheet: Tutor's CSS also loads on blog posts, whose equations must stay as they are.
 */
const ensureInlineStyle = (doc: Document): void => {
  if (!doc.head || doc.getElementById(INLINE_STYLE_ID)) {
    return;
  }

  const style = doc.createElement('style');
  style.id = INLINE_STYLE_ID;
  style.textContent = INLINE_STYLE;
  doc.head.appendChild(style);
};

/** Resolves once the page's MathJax is ready, or after 30s if its script never loads (e.g. CDN blocked). */
const waitForMathJax = (doc: Document): Promise<void> => {
  return new Promise<void>((resolve) => {
    let attempts = 0;
    const check = () => {
      if (getWindowMathJax(doc)?.typesetPromise || ++attempts > 300) {
        resolve();
        return;
      }

      window.setTimeout(check, 100);
    };

    check();
  });
};

/**
 * Iframes (quiz preview, TinyMCE) need their own MathJax, because MathJax adds
 * its styles and fonts to the document it runs in. Load the plugin's script
 * there with the plugin's config.
 */
const loadIntoIframe = (doc: Document, win: MathJaxWindow): Promise<void> => {
  const src = getMathJaxSrc();
  const mathJax = getWindowMathJax(document);
  // Before MathJax loads, `window.MathJax` is still the plugin's plain config object.
  const config = mathJax?.typesetPromise ? mathJax.config : (mathJax as Record<string, unknown> | undefined);

  if (!src || !config) {
    return Promise.resolve();
  }

  return new Promise<void>((resolve) => {
    // Parse inside the iframe so MathJax's `instanceof Object/Array` config checks pass there.
    const iframeConfig = (win as unknown as { JSON: typeof JSON }).JSON.parse(JSON.stringify(config));
    // `startup` holds the parent's runtime state (e.g. its `document`), so start clean.
    iframeConfig.startup = { typeset: false };
    win.MathJax = iframeConfig;

    const script = doc.createElement('script');
    script.src = src;
    script.async = true;
    script.addEventListener('load', () => resolve());
    script.addEventListener('error', () => resolve());
    doc.head.appendChild(script);
  }).then(() => waitForMathJax(doc));
};

/** Adds the plugin's held-back script to the page, once across all Tutor bundles. */
const loadIntoPage = (): Promise<void> => {
  const src = getMathJaxSrc();

  if (src && !document.querySelector('script[data-tutor-mathjax]')) {
    const script = document.createElement('script');
    script.src = src;
    script.async = true;
    script.dataset.tutorMathjax = '';
    document.head.appendChild(script);
  }

  return waitForMathJax(document);
};

const loadMathJax = (doc: Document): Promise<void> => {
  const win = doc.defaultView as MathJaxWindow | null;

  // No MathJax plugin on the page: leave the text as it is.
  if (!win || !getWindowMathJax(document) || win.MathJax?.typesetPromise) {
    return Promise.resolve();
  }

  let loading = mathJaxLoading.get(doc);

  if (!loading) {
    loading = win === window ? loadIntoPage() : loadIntoIframe(doc, win);
    mathJaxLoading.set(doc, loading);
  }

  return loading;
};

/**
 * Loads MathJax if needed, then typesets the elements still in the page.
 * Runs are chained on `MathJax.startup.promise`, which every Tutor bundle shares,
 * because MathJax must not typeset twice at once.
 *
 * @param clear Forget earlier math first, for nodes React has already replaced.
 */
export const typesetElements = (doc: Document, elements: Element[], clear = false): Promise<void> => {
  return loadMathJax(doc)
    .then(() => {
      const mathJax = getWindowMathJax(doc);

      if (!mathJax?.typesetPromise) {
        return;
      }

      const run = () => {
        const active = elements.filter((element) => element.isConnected);

        if (!active.length) {
          return;
        }

        ensureInlineStyle(doc);

        if (clear) {
          mathJax.typesetClear?.();
        }

        return mathJax.typesetPromise?.(active).then(() => {
          doc.dispatchEvent(new CustomEvent(TUTOR_CUSTOM_EVENTS.MATH_RENDERED));
        });
      };

      const startup = mathJax.startup;

      if (!startup?.promise) {
        return run();
      }

      startup.promise = startup.promise.then(run).catch(() => {});
      return startup.promise;
    })
    .then(() => {})
    .catch(() => {});
};
