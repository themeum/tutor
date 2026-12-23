import { type Page } from '@playwright/test';
import { createCourse, getPlugins, setOption } from '@Test/e2e/support/factories';
import { expect, test } from '@Test/e2e/support/test';
import { backendUrls } from '@Test/e2e/support/urls';

// Tutor renders LaTeX only through the MathJax-LaTeX plugin; skip where it isn't installed.
const MATHJAX_PLUGIN = 'mathjax-latex/mathjax-latex.php';

// MathJax itself, not Tutor's small runtime (tutor-mathjax.js).
const trackMathJaxRequests = (page: Page) => {
  const requests: string[] = [];
  page.on('request', (request) => {
    const url = request.url();
    if (/mathjax/i.test(url) && !url.includes('tutor-mathjax')) {
      requests.push(url);
    }
  });
  return requests;
};

test.describe('LaTeX rendering with the MathJax-LaTeX plugin @feature', () => {
  let previousPlugins: string[] = [];

  test.beforeAll(() => {
    const plugins = getPlugins();
    test.skip(!plugins.installed.includes(MATHJAX_PLUGIN), 'MathJax-LaTeX plugin is not installed');

    previousPlugins = plugins.active;
    setOption('active_plugins', [...new Set([...plugins.active, MATHJAX_PLUGIN])]);
  });

  test.afterAll(() => {
    if (previousPlugins.length) {
      setOption('active_plugins', previousPlugins);
    }
  });

  test('renders a LaTeX course title on the admin course list and its single page', async ({ adminPage }) => {
    const course = createCourse({ title: `E2E Math \\(x^2\\) ${Date.now()}` });

    await adminPage.goto(`${backendUrls.courses}&search=${encodeURIComponent('E2E Math')}`);
    const link = adminPage.locator('a.tutor-table-link').filter({ hasText: 'E2E Math' }).first();
    await expect(link.locator('mjx-container')).toBeVisible();
    // MathJax markup inside a dropdown option breaks it, so options stay plain text.
    await expect(adminPage.locator('option mjx-container')).toHaveCount(0);

    await adminPage.goto(course.courseUrl);
    await expect(adminPage.locator('.tutor-course-details-title mjx-container').first()).toBeVisible();
  });

  test('renders $$ equations that have spaces inside', async ({ adminPage }) => {
    const course = createCourse({ title: `E2E Dollars $$ x^2 $$ ${Date.now()}` });

    await adminPage.goto(course.courseUrl);
    await expect(adminPage.locator('.tutor-course-details-title mjx-container').first()).toBeVisible();
  });

  test('downloads no MathJax for prices with the currency sign on the right', async ({ adminPage }) => {
    const requests = trackMathJaxRequests(adminPage);
    const course = createCourse({ title: `E2E Price 10$/month or 99$/year ${Date.now()}` });

    await adminPage.goto(course.courseUrl);
    await adminPage.waitForLoadState('networkidle');

    expect(requests).toEqual([]);
  });

  test('downloads no MathJax on a Tutor page without math', async ({ adminPage }) => {
    const requests = trackMathJaxRequests(adminPage);

    // Not a list page: their course filter shows every course title, math included.
    await adminPage.goto(backendUrls.tools);
    await adminPage.waitForLoadState('networkidle');

    expect(requests).toEqual([]);
  });
});
