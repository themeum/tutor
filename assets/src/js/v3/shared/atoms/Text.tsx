import { type HTMLAttributes, useCallback } from 'react';

/**
 * Renders LaTeX in read-only text with MathJax.
 *
 * Tutor ships no MathJax. It reuses the copy a MathJax plugin (e.g. MathJax-LaTeX)
 * loads on the page, so sites without such a plugin download nothing. On Tutor
 * pages the plugin's script is held back (`window.tutorMathJaxSrc`, see
 * MathJaxHelper) until math is first shown.
 *
 * MathJax markup is injected into an element that React has no children for, so
 * typesetting cannot break React reconciliation. Use it only for display text,
 * never for an editable field.
 */
// `$` pairs follow the TeX/pandoc rule (no inner edge spaces, no digit after) so prices like `$5 or $10` stay plain text.
// No lookbehind: Safari before 16.4 rejects it, which would fail the whole chunk.
const MATH_PATTERN = /\$[^$\s](?:[^$]*[^$\s])?\$(?!\d)|\\\(|\\\[|\\begin\{/;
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
  /** The configuration the page set before loading MathJax. */
  config?: Record<string, unknown>;
};

type MathJaxWindow = Window & { MathJax?: MathJaxInstance; tutorMathJaxSrc?: unknown };

/** The plugin's script URL. Read from a read-only property PHP defines, never the DOM, which content could forge. */
function getMathJaxSrc(): string | undefined {
  const src = (window as MathJaxWindow).tutorMathJaxSrc;
  return typeof src === 'string' ? src : undefined;
}

function getWindowMathJax(doc: Document): MathJaxInstance | undefined {
  return (doc.defaultView as MathJaxWindow | null)?.MathJax;
}

const mathJaxLoading = new WeakMap<Document, Promise<void>>();
const typesetQueue = new WeakMap<Document, Promise<void>>();

let flushTimer: number | undefined;

const pendingElements = new Set<HTMLElement>();

/**
 * MathJax styles injected by one component cannot reach the preview iframe,
 * so the inline rule is added to the document each MathJax output lives in.
 */
function ensureInlineStyle(doc: Document): void {
  if (!doc.head || doc.getElementById(INLINE_STYLE_ID)) {
    return;
  }

  const style = doc.createElement('style');
  style.id = INLINE_STYLE_ID;
  style.textContent = INLINE_STYLE;
  doc.head.appendChild(style);
}

/** Resolves once the page's MathJax is ready, or after 30s if its script never loads (e.g. CDN blocked). */
function waitForMathJax(doc: Document): Promise<void> {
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
}

/**
 * Iframes (quiz preview, TinyMCE) need their own MathJax, because MathJax adds
 * its styles and fonts to the document it runs in. Load the plugin's script
 * there with the plugin's config.
 */
function loadIntoIframe(doc: Document, win: MathJaxWindow): Promise<void> {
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
}

/** Adds the plugin's held-back script to the page. loadMathJax caches the result, so this runs once. */
function loadIntoPage(): Promise<void> {
  const src = getMathJaxSrc();

  if (src) {
    const script = document.createElement('script');
    script.src = src;
    script.async = true;
    document.head.appendChild(script);
  }

  return waitForMathJax(document);
}

function loadMathJax(doc: Document): Promise<void> {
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
}

function flushTypeset(): void {
  flushTimer = undefined;

  const elementsByDocument = new Map<Document, HTMLElement[]>();

  pendingElements.forEach((element) => {
    if (!element.isConnected) {
      return;
    }

    const elements = elementsByDocument.get(element.ownerDocument) ?? [];
    elements.push(element);
    elementsByDocument.set(element.ownerDocument, elements);
  });

  pendingElements.clear();

  elementsByDocument.forEach((elements, doc) => {
    typesetElements(doc, elements);
  });
}

function typesetElements(doc: Document, elements: Element[], onDone?: () => void): void {
  const prev = typesetQueue.get(doc) ?? Promise.resolve();
  const next = prev
    .then(() => loadMathJax(doc))
    .then(() => {
      const activeElements = elements.filter((element) => element.isConnected && element.ownerDocument.defaultView);
      if (!activeElements.length) {
        return;
      }

      const mathJax = getWindowMathJax(doc);

      if (!mathJax?.typesetPromise) {
        return;
      }

      ensureInlineStyle(doc);
      // Forget earlier math: React has already replaced those nodes, and MathJax would keep them alive.
      mathJax.typesetClear?.();
      return mathJax.typesetPromise(activeElements);
    })
    .catch(() => {})
    .finally(() => {
      onDone?.();
    });

  typesetQueue.set(doc, next);
}

type TinyMCEEditor = {
  getBody?: () => HTMLElement | null;
};

/**
 * Typesets a TinyMCE editor body in place. Only use it for read-only editors:
 * MathJax replaces the source text in the DOM.
 */
export function typesetEditorMath(editor: TinyMCEEditor, onDone?: () => void): void {
  const body = editor.getBody?.();

  if (!body) {
    return;
  }

  // Editors are their own document, so without this check every read-only
  // description would load MathJax, math or not.
  if (!MATH_PATTERN.test(body.textContent || '')) {
    onDone?.();
    return;
  }

  typesetElements(body.ownerDocument, [body], onDone);
}

function scheduleTypeset(element: HTMLElement): void {
  pendingElements.add(element);
  window.clearTimeout(flushTimer);
  flushTimer = window.setTimeout(flushTypeset, 50);
}

interface TextProps extends Omit<HTMLAttributes<HTMLElement>, 'children'> {
  text: string;
  /** Element to render, defaults to `span`. */
  as?: 'span' | 'div';
  /** Treat `text` as HTML instead of plain text. */
  asHtml?: boolean;
}

const Text = ({ text, as = 'span', asHtml = false, ...rest }: TextProps) => {
  const Tag = as;

  const setRef = useCallback(
    (element: HTMLElement | null) => {
      if (!element) {
        return;
      }

      if (asHtml) {
        element.innerHTML = text;
      } else {
        element.textContent = text;
      }

      if (MATH_PATTERN.test(text)) {
        scheduleTypeset(element);
      } else {
        pendingElements.delete(element);
      }
    },
    [text, asHtml],
  );

  return <Tag ref={setRef} {...rest} />;
};

export default Text;
