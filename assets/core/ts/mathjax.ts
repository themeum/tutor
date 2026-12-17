/**
 * Renders LaTeX on server-rendered Tutor pages, including content added later
 * (AJAX lists, Q&A replies, preview cards). MathJaxHelper prints this script only
 * where the MathJax-LaTeX plugin is active; MathJax itself downloads only once
 * math is found.
 *
 * React owns its DOM and renders math through the `Text` atom, so React-managed
 * nodes are never typeset here.
 */
import { hasMath, typesetElements } from '@Core/ts/utils/mathjax';

// Text that is never math to render: MathJax's own output, code, form controls.
const SKIP_SELECTOR =
  'mjx-container, script, style, noscript, textarea, select, template, pre, code, [contenteditable]';
const FLUSH_DELAY = 100;

const pending = new Set<Element>();
let flushTimer: number | undefined;

/** React marks the DOM it manages with `__reactContainer$…` (roots) and `__reactFiber$…` (nodes, portals included). */
const isReactNode = (element: Element): boolean => {
  return Object.keys(element).some((key) => key.startsWith('__reactContainer$') || key.startsWith('__reactFiber$'));
};

const isOwnedByReact = (element: Element): boolean => {
  for (let node: Element | null = element; node && node !== document.body; node = node.parentElement) {
    if (isReactNode(node)) {
      return true;
    }
  }

  return false;
};

/** Text that MathJax would render: skips scripts, form controls, rendered math and React's DOM. */
const getMathText = (root: Element): string => {
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
    acceptNode: (node) => {
      if (node.nodeType === Node.TEXT_NODE) {
        return NodeFilter.FILTER_ACCEPT;
      }

      const element = node as Element;
      return element.matches(SKIP_SELECTOR) || isReactNode(element) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_SKIP;
    },
  });

  let text = '';

  while (walker.nextNode()) {
    text += walker.currentNode.nodeValue;
  }

  return text;
};

/** The parts of `root` outside React's DOM, so MathJax never walks into it. */
const collectTypesetRoots = (root: Element): Element[] => {
  if (!root.querySelector('*') || !Array.from(root.querySelectorAll('*')).some(isReactNode)) {
    return [root];
  }

  return Array.from(root.children).flatMap((child) => (isReactNode(child) ? [] : collectTypesetRoots(child)));
};

const flush = (): void => {
  flushTimer = undefined;

  const candidates = Array.from(pending).filter(
    (element) => element.isConnected && !element.closest(SKIP_SELECTOR) && !isOwnedByReact(element),
  );
  pending.clear();

  // Keep only the outermost elements; MathJax walks their children anyway.
  const roots = candidates.filter(
    (element) => !candidates.some((other) => other !== element && other.contains(element)),
  );
  const elements = roots.filter((element) => hasMath(getMathText(element))).flatMap(collectTypesetRoots);

  if (elements.length) {
    typesetElements(document, elements);
  }
};

const queue = (element: Element | null): void => {
  if (!element) {
    return;
  }

  pending.add(element);
  window.clearTimeout(flushTimer);
  flushTimer = window.setTimeout(flush, FLUSH_DELAY);
};

const init = (): void => {
  queue(document.body);

  new MutationObserver((mutations) => {
    mutations.forEach((mutation) => {
      mutation.addedNodes.forEach((node) => {
        queue(node.nodeType === Node.ELEMENT_NODE ? (node as Element) : node.parentElement);
      });
    });
  }).observe(document.body, { childList: true, subtree: true });
};

if (document.body) {
  init();
} else {
  document.addEventListener('DOMContentLoaded', init);
}
