import type { DragEndEvent, Draggable, DragOverEvent, DragStartEvent, Droppable } from '@dnd-kit/dom';
import { __, sprintf } from '@wordpress/i18n';

import type { AlpineComponentMeta } from '@Core/ts/types';

type DragStartPayload = Parameters<DragStartEvent>[0];
type DragOverPayload = Parameters<DragOverEvent>[0];
type DragEndPayload = Parameters<DragEndEvent>[0];

const loadDndKit = async () => {
  const dom = await import(/* webpackChunkName: "tutor-dnd-kit" */ '@dnd-kit/dom');

  return {
    Accessibility: dom.Accessibility,
    DragDropManager: dom.DragDropManager,
    Draggable: dom.Draggable,
    Droppable: dom.Droppable,
    Feedback: dom.Feedback,
    KeyboardSensor: dom.KeyboardSensor,
    PointerSensor: dom.PointerSensor,
  };
};

const DROPPED_SELECTOR = '[data-option="dropped"]';

const QUESTION_MATCHING_CONSTANTS = {
  CLASSES: {
    QUESTION_OPTION: 'tutor-quiz-question-option',
    DROP_ZONE: 'tutor-quiz-question-option-drop-zone',
    TEXT_SUBDUED: 'tutor-text-subdued',
    DROPPED: 'dropped',
    REPLACE_TARGET: 'is-replace-target',
    DROP_TARGET: 'is-drop-target',
  },
  ATTRS: {
    OPTION: 'data-option',
    ID: 'data-id',
    DROP_ZONE_ID: 'data-drop-zone-id',
    DROP_PLACEHOLDER: 'data-drop-placeholder',
    DROP_PLACEHOLDER_TEXT: 'data-drop-placeholder-text',
    REPLACE_LABEL: 'data-replace-label',
    CLEAR: 'data-clear',
  },
  VALUES: {
    DRAGGABLE: 'draggable',
    DRAGGING: 'dragging',
    DROPPED: 'dropped',
    HOME_EMPTY: 'home-empty',
  },
  DATASET: {
    ID: 'id',
    DROP_ZONE_ID: 'dropZoneId',
    DROP_PLACEHOLDER_TEXT: 'dropPlaceholderText',
  },
} as const;

/**
 * Question Matching Component
 * Handles drag-and-drop matching of quiz question options to drop zones
 */
const questionMatching = (
  config: {
    questionId?: string;
    onDrop?: (values: string[]) => void;
    onClear?: (values: string[]) => void;
  } = {},
) => {
  // Keep dnd-kit instances outside Alpine's reactive Proxy so ES private-field access does not throw.
  const state = {
    draggableById: {} as Record<string, Draggable>,
    dropZones: [] as Droppable[],
    titles: {} as Record<string, string>,
    matches: {} as Record<string, string>,
    dropZoneOrder: [] as string[],
    hoverTargetEl: null as HTMLElement | null,
    resizeObserver: null as ResizeObserver | null,
    keyboardDrag: false,
  };

  return {
    _questionId: config.questionId,
    _callbacks: {
      onDrop: config.onDrop,
      onClear: config.onClear,
    },
    $el: null as HTMLElement | null,
    $event: null as Event | null,
    initialized: false,

    _getValuesFromMatches(): string[] {
      return state.dropZoneOrder.map((id) => state.matches[id] ?? '');
    },

    _optionTitle(id: string | number): string {
      return state.titles[String(id)] ?? '';
    },

    _previousMatchTitle(zoneId: string | number): string {
      const previousId = state.matches[String(zoneId)];
      return previousId ? this._optionTitle(previousId) : '';
    },

    _emit(kind: 'drop' | 'clear') {
      this._callbacks[kind === 'drop' ? 'onDrop' : 'onClear']?.(this._getValuesFromMatches());
    },

    _setHomeState(optionId: string, empty: boolean) {
      const draggable = state.draggableById[optionId];
      const homeEl = draggable?.element as HTMLElement | undefined;
      if (!homeEl) {
        return;
      }

      homeEl.setAttribute(
        QUESTION_MATCHING_CONSTANTS.ATTRS.OPTION,
        empty ? QUESTION_MATCHING_CONSTANTS.VALUES.HOME_EMPTY : QUESTION_MATCHING_CONSTANTS.VALUES.DRAGGABLE,
      );
      homeEl.setAttribute('tabindex', empty ? '-1' : '0');

      if (empty) {
        // Never leave focus on an element we hide from assistive tech.
        if (document.activeElement === homeEl) {
          homeEl.blur();
        }
        homeEl.setAttribute('aria-hidden', 'true');
      } else {
        homeEl.removeAttribute('aria-hidden');
      }

      draggable.disabled = empty;
    },

    _animate(el: HTMLElement, keyframes: Keyframe[], duration = 180, easing = 'cubic-bezier(0.22, 1, 0.36, 1)') {
      if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        el.animate(keyframes, { duration, easing });
      }
    },

    _animateReturn(homeEl: HTMLElement) {
      this._animate(homeEl, [
        { transform: 'scale(0.94)', opacity: 0.4 },
        { transform: 'scale(1.015)', opacity: 1 },
        { transform: 'scale(1)', opacity: 1 },
      ]);
    },

    _returnHome(optionId: string, animate: boolean) {
      const homeEl = state.draggableById[optionId]?.element as HTMLElement | undefined;
      if (!homeEl) {
        return;
      }

      const wasEmpty =
        homeEl.getAttribute(QUESTION_MATCHING_CONSTANTS.ATTRS.OPTION) === QUESTION_MATCHING_CONSTANTS.VALUES.HOME_EMPTY;
      this._setHomeState(optionId, false);

      if (animate && wasEmpty) {
        this._animateReturn(homeEl);
      }
    },

    _setHoverTarget(zoneEl: HTMLElement | null, sourceEl?: HTMLElement | null) {
      if (state.hoverTargetEl === zoneEl) {
        return;
      }

      if (state.hoverTargetEl) {
        state.hoverTargetEl.classList.remove(
          QUESTION_MATCHING_CONSTANTS.CLASSES.REPLACE_TARGET,
          QUESTION_MATCHING_CONSTANTS.CLASSES.DROP_TARGET,
        );
        state.hoverTargetEl.style.minHeight = '';
      }
      state.hoverTargetEl = zoneEl;

      if (!zoneEl) {
        return;
      }

      zoneEl.classList.add(
        zoneEl.querySelector(DROPPED_SELECTOR)
          ? QUESTION_MATCHING_CONSTANTS.CLASSES.REPLACE_TARGET
          : QUESTION_MATCHING_CONSTANTS.CLASSES.DROP_TARGET,
      );

      if (sourceEl && sourceEl.getBoundingClientRect().height > zoneEl.getBoundingClientRect().height) {
        zoneEl.style.minHeight = `${Math.ceil(sourceEl.getBoundingClientRect().height)}px`;
      }
    },

    _syncDropZoneHeight() {
      const container = this.$el;
      if (!container) {
        return;
      }

      const zoneEls = state.dropZones
        .map((z) => z.element as HTMLElement | undefined)
        .filter((el): el is HTMLElement => Boolean(el));

      zoneEls.forEach((el) => {
        el.style.transition = 'none';
        el.style.minHeight = '46px';
      });

      const maxHeight = Math.max(46, ...zoneEls.map((el) => Math.ceil(el.getBoundingClientRect().height)));

      zoneEls.forEach((el) => {
        el.style.minHeight = '';
        el.style.transition = '';
      });

      container.style.setProperty('--tutor-matching-drop-zone-height', `${maxHeight}px`);
    },

    _createAnnouncements() {
      return {
        dragstart: ({ operation }: DragStartPayload) => {
          const title = this._optionTitle(operation.source?.id ?? '');
          return title ? sprintf(__('%s picked up.', 'tutor'), title) : '';
        },
        dragover: ({ operation }: DragOverPayload) => {
          if (!operation.target) {
            return __('Over no drop zone.', 'tutor');
          }

          const previousTitle = this._previousMatchTitle(operation.target.id);
          return previousTitle
            ? sprintf(__('Replaces %s.', 'tutor'), previousTitle)
            : __('Over an empty drop zone.', 'tutor');
        },
        dragend: ({ operation, canceled }: DragEndPayload) => {
          const title = this._optionTitle(operation.source?.id ?? '');

          if (canceled || !operation.target) {
            return title ? sprintf(__('%s returned.', 'tutor'), title) : '';
          }

          const previousTitle = this._previousMatchTitle(operation.target.id);
          return previousTitle
            ? sprintf(__('%s placed. Replaces %s.', 'tutor'), title, previousTitle)
            : sprintf(__('%s placed.', 'tutor'), title);
        },
      };
    },

    _place(optionId: string, dropZoneEl: HTMLElement) {
      const zoneId = dropZoneEl.dataset[QUESTION_MATCHING_CONSTANTS.DATASET.DROP_ZONE_ID];
      if (!zoneId) {
        return;
      }

      const previousId = state.matches[zoneId];
      if (previousId === optionId) {
        return;
      }

      const droppedEl = document.createElement('div');
      droppedEl.setAttribute(QUESTION_MATCHING_CONSTANTS.ATTRS.OPTION, QUESTION_MATCHING_CONSTANTS.VALUES.DROPPED);
      droppedEl.setAttribute(QUESTION_MATCHING_CONSTANTS.ATTRS.ID, optionId);
      droppedEl.textContent = this._optionTitle(optionId);

      const replaceLabel = document.createElement('span');
      replaceLabel.setAttribute(QUESTION_MATCHING_CONSTANTS.ATTRS.REPLACE_LABEL, '');
      replaceLabel.textContent = __('Replace', 'tutor');
      droppedEl.append(replaceLabel);

      const placeholder = dropZoneEl.querySelector(`[${QUESTION_MATCHING_CONSTANTS.ATTRS.DROP_PLACEHOLDER}]`);
      const existingDropped = dropZoneEl.querySelector(DROPPED_SELECTOR);

      if (existingDropped) {
        existingDropped.replaceWith(droppedEl);
      } else if (placeholder) {
        placeholder.replaceWith(droppedEl);
      } else {
        dropZoneEl.append(droppedEl);
      }

      this._setHomeState(optionId, true);
      if (previousId) {
        this._returnHome(previousId, true);
      }

      state.matches[zoneId] = optionId;
      this._syncDropZoneHeight();
      this._animateDropSnap(dropZoneEl, droppedEl);
      this._emit('drop');

      if (state.keyboardDrag) {
        requestAnimationFrame(() => {
          dropZoneEl.querySelector<HTMLElement>(`[${QUESTION_MATCHING_CONSTANTS.ATTRS.CLEAR}]`)?.focus();
        });
      }
    },

    clearDropZone() {
      const target = this.$event?.target as Element | null;
      const dropZone = target?.closest(`.${QUESTION_MATCHING_CONSTANTS.CLASSES.DROP_ZONE}`) as HTMLElement | null;
      if (!dropZone) {
        return;
      }

      const dropZoneId = dropZone.dataset[QUESTION_MATCHING_CONSTANTS.DATASET.DROP_ZONE_ID];
      const optionId = dropZoneId ? state.matches[dropZoneId] : undefined;
      if (!dropZoneId || !optionId) {
        return;
      }

      dropZone.querySelector(DROPPED_SELECTOR)?.remove();
      this._restoreDropPlaceholder(dropZone);
      delete state.matches[dropZoneId];
      this._returnHome(optionId, true);
      this._syncDropZoneHeight();
      this._emit('clear');
      (state.draggableById[optionId]?.element as HTMLElement | undefined)?.focus();
    },

    _restoreDropPlaceholder(dropZoneEl: HTMLElement) {
      const existingPlaceholder = dropZoneEl.querySelector(`[${QUESTION_MATCHING_CONSTANTS.ATTRS.DROP_PLACEHOLDER}]`);
      if (existingPlaceholder) {
        return;
      }

      const placeholder = document.createElement('span');
      placeholder.setAttribute(QUESTION_MATCHING_CONSTANTS.ATTRS.DROP_PLACEHOLDER, '');
      placeholder.className = QUESTION_MATCHING_CONSTANTS.CLASSES.TEXT_SUBDUED;
      placeholder.textContent =
        dropZoneEl.dataset[QUESTION_MATCHING_CONSTANTS.DATASET.DROP_PLACEHOLDER_TEXT] || __('Drop here', 'tutor');
      dropZoneEl.prepend(placeholder);
    },

    _animateDropSnap(dropZoneEl: HTMLElement, droppedOptionEl: HTMLElement) {
      this._animate(
        dropZoneEl,
        [{ transform: 'scale(0.985)' }, { transform: 'scale(1.02)' }, { transform: 'scale(1)' }],
        220,
        'cubic-bezier(0.2, 0.9, 0.2, 1)',
      );
      this._animate(droppedOptionEl, [
        { transform: 'scale(0.94)', opacity: 0.86 },
        { transform: 'scale(1.015)', opacity: 1 },
        { transform: 'scale(1)', opacity: 1 },
      ]);
    },

    init() {
      if (!this.initialized) {
        this.setupDrag();
        this.initialized = true;
      }
    },

    async setupDrag() {
      const container = this.$el;
      if (!container) {
        return;
      }

      const { Accessibility, DragDropManager, Draggable, Droppable, Feedback, KeyboardSensor, PointerSensor } =
        await loadDndKit();
      if (!this.initialized) {
        return;
      }

      const announcements = this._createAnnouncements();

      const manager = new DragDropManager({
        sensors: [PointerSensor, KeyboardSensor],
        plugins: (defaults) =>
          defaults.map((plugin) => {
            if (plugin === Accessibility) {
              return Accessibility.configure({ announcements });
            }
            if (plugin === Feedback) {
              return Feedback.configure({ dropAnimation: null });
            }
            return plugin;
          }),
      });

      const draggableEls = Array.from(
        container.querySelectorAll<HTMLElement>(
          `.${QUESTION_MATCHING_CONSTANTS.CLASSES.QUESTION_OPTION}[${QUESTION_MATCHING_CONSTANTS.ATTRS.OPTION}="${QUESTION_MATCHING_CONSTANTS.VALUES.DRAGGABLE}"]`,
        ),
      );

      draggableEls.forEach((element, idx) => {
        const id = element.dataset[QUESTION_MATCHING_CONSTANTS.DATASET.ID] ?? String(idx);

        state.titles[id] = element.querySelector('[data-title]')?.textContent?.trim() ?? '';

        state.draggableById[id] = new Draggable(
          {
            id,
            element: element,
            feedback: 'clone',
          },
          manager,
        );
      });

      const dropZoneElements = Array.from(
        container.querySelectorAll<HTMLElement>(`.${QUESTION_MATCHING_CONSTANTS.CLASSES.DROP_ZONE}`),
      );

      dropZoneElements.forEach((element, idx) => {
        const id = element.dataset[QUESTION_MATCHING_CONSTANTS.DATASET.ID] ?? String(idx);
        element.dataset[QUESTION_MATCHING_CONSTANTS.DATASET.DROP_ZONE_ID] = id;
        state.dropZoneOrder.push(id);

        const droppable = new Droppable(
          {
            id,
            element: element,
          },
          manager,
        );

        state.dropZones.push(droppable);
      });

      this._syncDropZoneHeight();
      state.resizeObserver = new ResizeObserver(() => this._syncDropZoneHeight());
      state.resizeObserver.observe(container);

      manager.monitor.addEventListener('dragstart', (event: DragStartPayload) => {
        const operation = event.operation;
        if (!operation.source) {
          return;
        }

        state.keyboardDrag = operation.activatorEvent?.type === 'keydown';

        const sourceElement = operation.source.element;
        if (sourceElement) {
          sourceElement.setAttribute(
            QUESTION_MATCHING_CONSTANTS.ATTRS.OPTION,
            QUESTION_MATCHING_CONSTANTS.VALUES.DRAGGING,
          );
        }
      });

      manager.monitor.addEventListener('dragover', (event: DragOverPayload) => {
        this._setHoverTarget(
          (event.operation.target?.element as HTMLElement | undefined) ?? null,
          (event.operation.source?.element as HTMLElement | undefined) ?? null,
        );
      });

      manager.monitor.addEventListener('dragend', (event: DragEndPayload) => {
        const { operation, canceled } = event;
        if (!operation.source) {
          return;
        }

        const wasKeyboardDrag = state.keyboardDrag;
        const sourceElement = operation.source.element as HTMLElement | null;
        if (sourceElement) {
          sourceElement.setAttribute(
            QUESTION_MATCHING_CONSTANTS.ATTRS.OPTION,
            QUESTION_MATCHING_CONSTANTS.VALUES.DRAGGABLE,
          );
        }

        this._setHoverTarget(null);

        if (!canceled && operation.target?.element) {
          this._place(String(operation.source.id), operation.target.element as HTMLElement);
        } else if (sourceElement) {
          requestAnimationFrame(() => {
            this._animateReturn(sourceElement);
            if (wasKeyboardDrag) {
              sourceElement.focus();
            }
          });
        }

        state.keyboardDrag = false;
      });
    },

    reset() {
      Object.values(state.matches).forEach((optionId) => this._returnHome(optionId, false));

      state.dropZones.forEach((zone) => {
        zone.element?.querySelector(DROPPED_SELECTOR)?.remove();

        if (zone.element) {
          this._restoreDropPlaceholder(zone.element as HTMLElement);
        }
      });

      state.matches = {};
      this._syncDropZoneHeight();
      this._emit('clear');
    },

    destroy() {
      Object.values(state.draggableById).forEach((draggable: Draggable) => draggable.destroy());
      state.draggableById = {};

      state.dropZones.forEach((dropZone: Droppable) => dropZone.destroy());
      state.dropZones = [];

      state.resizeObserver?.disconnect();
      state.resizeObserver = null;
      state.titles = {};
      state.matches = {};
      state.dropZoneOrder = [];
      state.hoverTargetEl = null;
      state.keyboardDrag = false;

      this.initialized = false;
    },
  };
};

export const questionMatchingMeta: AlpineComponentMeta = {
  name: 'questionMatching',
  component: questionMatching,
};
