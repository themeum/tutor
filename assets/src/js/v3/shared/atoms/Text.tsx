import { type HTMLAttributes, useCallback } from 'react';

import { hasMath, typesetElements } from '@Core/ts/utils/mathjax';

/**
 * Renders LaTeX in read-only text with MathJax (see `@Core/ts/utils/mathjax`).
 *
 * MathJax markup is injected into an element that React has no children for, so
 * typesetting cannot break React reconciliation. Use it only for display text,
 * never for an editable field.
 */
let flushTimer: number | undefined;

const pendingElements = new Set<HTMLElement>();

const flushTypeset = (): void => {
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

  // Forget earlier math (clear): React has already replaced those nodes, and MathJax would keep them alive.
  elementsByDocument.forEach((elements, doc) => {
    typesetElements(doc, elements, true);
  });
};

type TinyMCEEditor = {
  getBody?: () => HTMLElement | null;
};

/**
 * Typesets a TinyMCE editor body in place. Only use it for read-only editors:
 * MathJax replaces the source text in the DOM.
 */
export const typesetEditorMath = (editor: TinyMCEEditor, onDone?: () => void): void => {
  const body = editor.getBody?.();

  if (!body) {
    return;
  }

  // Editors are their own document, so without this check every read-only
  // description would load MathJax, math or not.
  if (!hasMath(body.textContent || '')) {
    onDone?.();
    return;
  }

  typesetElements(body.ownerDocument, [body], true).then(() => onDone?.());
};

const scheduleTypeset = (element: HTMLElement): void => {
  pendingElements.add(element);
  window.clearTimeout(flushTimer);
  flushTimer = window.setTimeout(flushTypeset, 50);
};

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

      if (hasMath(text)) {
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
