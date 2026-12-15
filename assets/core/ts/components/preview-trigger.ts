// Preview Trigger Component
// Shows course/lesson preview card on hover

import { __, sprintf } from '@wordpress/i18n';

import { type AlpineComponentMeta } from '@Core/ts/types';
import { escapeAttr, escapeHtml, sanitizeUrl } from '@Core/ts/utils/security';

import { popover, type PopoverProps } from './popover';

export interface PreviewData {
  title: string;
  url: string;
  thumbnail: string;
  instructor: string;
  instructor_url: string;
}

export interface PreviewTriggerProps extends PopoverProps {
  data?: PreviewData;
  delay?: number;
}

export const previewTrigger = (props: PreviewTriggerProps = {}) => {
  const popoverInstance = popover({
    placement: props.placement || 'bottom-start',
    offset: props.offset ?? 4,
    onShow: props.onShow,
    onHide: props.onHide,
  });

  return {
    ...popoverInstance,
    previewData: props.data || null,
    isTouchDevice: false,
    hoverTimeout: null as number | null,
    hoverDelay: props.delay || 300,
    $nextTick: undefined as ((callback: () => void) => void) | undefined,

    init() {
      popoverInstance.init.call(this);
      this.isTouchDevice = 'ontouchstart' in window || navigator.maxTouchPoints > 0;
      this.setupPreviewTriggers();
    },

    setupPreviewTriggers() {
      const trigger = this.$refs.trigger;
      if (!trigger) return;

      // Get hover delay from data attribute
      if (trigger.hasAttribute('data-tutor-preview-delay')) {
        this.hoverDelay = parseInt(trigger.getAttribute('data-tutor-preview-delay') || '300', 10);
      }

      if (this.isTouchDevice) {
        // Mobile: tap to toggle
        trigger.addEventListener('click', (e: Event) => this.handleTap(e as MouseEvent));

        // Prevent clicks inside content from bubbling to trigger on mobile
        // This ensures links inside content work and tapping content doesn't toggle the popover
        const content = this.$refs.content;
        if (content) {
          content.addEventListener('click', (e: Event) => {
            e.stopPropagation();
          });
        }
      } else {
        // Desktop: hover to show
        trigger.addEventListener('mouseenter', () => this.handleMouseEnter());
        trigger.addEventListener('mouseleave', () => this.handleMouseLeave());
        trigger.addEventListener('keydown', (e: KeyboardEvent) => this.handleKeyDown(e));

        // Keep popover open when hovering over content
        const content = this.$refs.content;
        if (content) {
          content.addEventListener('mouseenter', () => {
            if (this.hoverTimeout) {
              clearTimeout(this.hoverTimeout);
              this.hoverTimeout = null;
            }
          });
          content.addEventListener('mouseleave', () => this.handleMouseLeave());
        }
      }
    },

    handleTap(event: MouseEvent) {
      const target = event.target as HTMLElement;
      const content = this.$refs.content;

      // If the tap is inside the preview content, let it be handled there
      // This is a fallback in case propagation wasn't stopped
      if (content && content.contains(target)) {
        return;
      }

      event.preventDefault();
      if (this.open) {
        this.hide();
        return;
      }
      this.showPreview();
    },

    handleMouseEnter() {
      // Clear any existing timeout
      if (this.hoverTimeout) {
        clearTimeout(this.hoverTimeout);
      }

      // Show after delay
      this.hoverTimeout = window.setTimeout(() => {
        this.showPreview();
      }, this.hoverDelay);
    },

    handleMouseLeave() {
      // Clear timeout if user moves away before delay
      if (this.hoverTimeout) {
        clearTimeout(this.hoverTimeout);
        this.hoverTimeout = null;
      }

      // Hide preview after a short delay
      setTimeout(() => {
        const content = this.$refs.content;
        if (!content?.matches(':hover') && !this.$refs.trigger?.matches(':hover')) {
          this.hide();
        }
      }, 100);
    },

    handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        this.hide();
      }

      if (event.key === 'Enter' || event.key === ' ') {
        const content = this.$refs.content;
        if (content && content.contains(event.target as Node)) {
          return;
        }

        event.preventDefault();
        if (this.open) {
          this.hide();
        } else {
          this.showPreview();
        }
      }
    },

    showPreview() {
      if (!this.previewData) return;

      // Show popover
      this.show();
      // Render content
      this.renderPreview();

      // Reposition after content is rendered
      if (this.$nextTick) {
        this.updatePosition();
      } else {
        this.updatePosition();
      }
    },

    renderPreview() {
      const content = this.$refs.content;
      if (!content || !this.previewData) return;

      this.renderCoursePreview(content);
    },

    renderCoursePreview(content: HTMLElement) {
      if (!this.previewData) return;

      const data = this.previewData;

      // Attribute context: quotes must be escaped, URLs restricted to http(s).
      const url = escapeAttr(sanitizeUrl(data.url));
      const thumbnail = escapeAttr(sanitizeUrl(data.thumbnail));
      const instructorUrl = escapeAttr(sanitizeUrl(data.instructor_url));
      const titleAttr = escapeAttr(data.title ?? '');

      const title = escapeHtml(data.title ?? '');
      const instructorName = escapeHtml(data.instructor ?? '');

      const thumbnailHtml = thumbnail
        ? `<img src="${thumbnail}" alt="${titleAttr}" class="tutor-preview-card-thumbnail" />`
        : '';

      const instructorHtml = instructorUrl ? `<a href="${instructorUrl}">${instructorName}</a>` : instructorName;

      content.innerHTML = `
        <div class="tutor-preview-card-content">
          ${thumbnail ? (url ? `<a tabindex="-1" href="${url}">${thumbnailHtml}</a>` : thumbnailHtml) : ''}
          <div class="tutor-preview-card-body">
            <h4 class="tutor-preview-card-title">${url ? `<a href="${url}">${title}</a>` : title}</h4>
            ${data.instructor ? `<div class="tutor-preview-card-instructor">${sprintf(__('by %s', 'tutor'), instructorHtml)}</div>` : ''}
          </div>
        </div>
      `;

      // The card is built after page load, so the page's MathJax (e.g. MathJax-LaTeX plugin) never saw its title.
      const { MathJax } = window as Window & { MathJax?: { typesetPromise?: (elements: Element[]) => Promise<void> } };
      MathJax?.typesetPromise?.([content])
        .then(() => this.updatePosition())
        .catch(() => {});
    },

    destroy() {
      if (this.hoverTimeout) {
        clearTimeout(this.hoverTimeout);
      }
      popoverInstance.destroy.call(this);
    },
  };
};

export const previewTriggerMeta: AlpineComponentMeta<PreviewTriggerProps> = {
  name: 'previewTrigger',
  component: previewTrigger,
};
