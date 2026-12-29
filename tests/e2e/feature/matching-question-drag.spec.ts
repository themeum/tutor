import { expect, type Locator, type Page } from '@playwright/test';

import { createCourseTree, enrollStudent } from '../support/factories';
import { test } from '../support/test';

const option = (list: Locator, title: string) =>
  list.locator('[data-option="draggable"]').filter({ hasText: title }).first();

const center = async (locator: Locator) => {
  const box = await locator.boundingBox();
  if (!box) {
    throw new Error('Element has no bounding box');
  }
  return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
};

const startDrag = async (page: Page, source: Locator, target: Locator) => {
  await source.scrollIntoViewIfNeeded();
  const from = await center(source);
  const to = await center(target);

  await page.mouse.move(from.x, from.y);
  await page.mouse.down();
  await page.mouse.move(from.x + 6, from.y + 6);
  await page.mouse.move(to.x, to.y, { steps: 12 });
};

const dragOption = async (page: Page, source: Locator, target: Locator) => {
  await startDrag(page, source, target);
  await page.mouse.up();
};

test('matching options vacate their slot, return on clear, and replace on drop @feature', async ({
  studentPage: page,
}) => {
  test.setTimeout(120_000);

  const stamp = Date.now();
  const course = await createCourseTree({
    title: `E2E Matching Course ${stamp}`,
    topics: [
      {
        title: `Matching Topic ${stamp}`,
        quizzes: [
          {
            title: `Matching Quiz ${stamp}`,
            questions: [
              {
                title: `Match the states ${stamp}`,
                type: 'matching',
                answers: [
                  { title: 'Gas', match: 'Gas' },
                  { title: 'Solid', match: 'Solid' },
                  { title: 'Liquid', match: 'Liquid' },
                ],
              },
            ],
          },
        ],
      },
    ],
  });

  enrollStudent({ courseId: course.courseId });

  await page.goto(course.topics[0].quizzes[0].url);
  await page.getByRole('button', { name: 'Start Quiz' }).click();

  const list = page.locator('.tutor-quiz-question-draggable');
  const zone = page.locator('.tutor-quiz-question-option-drop-zone').first();
  await expect(list).toBeVisible({ timeout: 30_000 });

  await test.step('dragging leaves an empty home slot and moves the option into the zone', async () => {
    await startDrag(page, option(list, 'Gas'), zone);

    // dnd-kit keeps the source footprint while the option follows the pointer.
    await expect(list.locator('[data-dnd-placeholder]')).toHaveCount(1);

    await page.mouse.up();
    await expect(zone.locator('[data-option="dropped"]')).toContainText('Gas');
    await expect(list.locator('[data-option="home-empty"]')).toHaveCount(1);
    await expect(list.locator('[data-option="draggable"]')).toHaveCount(2);
  });

  await test.step('clearing the zone returns the option to its home slot', async () => {
    await zone.locator('[data-clear]').click();

    await expect(zone.locator('[data-option="dropped"]')).toHaveCount(0);
    await expect(zone.locator('[data-drop-placeholder]')).toBeVisible();
    await expect(list.locator('[data-option="home-empty"]')).toHaveCount(0);
    await expect(option(list, 'Gas')).toBeVisible();
  });

  await test.step('dropping on an occupied zone signals replace and sends the previous option home', async () => {
    await dragOption(page, option(list, 'Gas'), zone);
    await expect(zone.locator('[data-option="dropped"]')).toContainText('Gas');

    await startDrag(page, option(list, 'Solid'), zone);
    await expect(zone.locator('[data-replace-label]')).toBeVisible();
    await expect(zone.locator('[data-clear]')).toBeHidden();
    await page.mouse.up();

    await expect(zone.locator('[data-option="dropped"]')).toContainText('Solid');
    await expect(option(list, 'Gas')).toBeVisible();
    await expect(list.locator('[data-option="home-empty"]')).toHaveCount(1);
  });
});
