// Run: node --test scripts/restore-comments.test.mjs
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';

import { extractSourceComments, literalPattern, restore } from './restore-comments.mjs';

const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'restore-comments-'));
let count = 0;
const commentsIn = (source, misplaced) => {
  const file = path.join(dir, `${count++}.tsx`);
  fs.writeFileSync(file, source);
  return [...extractSourceComments([file], misplaced).values()];
};

test('attaches a comment to a call in the same expression', () => {
  for (const code of [
    "__('Hi %s', 't')",
    "sprintf(__('Hi %s', 't'), a)",
    "return sprintf(\n  __('Hi %s', 't'), a)",
    "const x = ok ? sprintf(__('Hi %s', 't'), a) : ''",
    "errors.push(sprintf(__('Hi %s', 't'), a))",
  ]) {
    assert.deepEqual(commentsIn(`// translators: %s name\n${code}`), ['/* translators: %s name */'], code);
  }
});

test('does not carry a comment over to a later call', () => {
  for (const code of [
    "foo(x);\nconst y = __('Other', 't');",
    "foo(x)\nconst y = __('Other', 't')",
    "__(name, 't'); __('Other', 't')",
    "a: 1, b: __('Other', 't')",
    "if (ok) a = __('Other', 't')",
    'noCall',
  ]) {
    const misplaced = [];
    assert.deepEqual(commentsIn(`// translators: %s name\n${code}`, misplaced), [], code);
    assert.match(misplaced.join(), /\.tsx:1$/, code);
  }
});

test('finds a string however the minifier wrote it', () => {
  const found = (id, code) => literalPattern(id).test(code);
  assert.ok(found('Delete "%s"', `a='Delete "%s"'`));
  assert.ok(found('Delete "%s"', 'a="Delete \\"%s\\""'));
  assert.ok(found('Don\u2019t', 'a="Don\\u2019t"'));
  assert.ok(found('Don\u2019t', 'a="Don\u2019t"'));
  assert.ok(found('a\nb', 'a="a\\nb"'));
  assert.ok(!found('Delete "%s"', 'a="Delete"'));
  assert.ok(found('\u00e9', 'a="\\xE9"'));
  assert.ok(!found('Cancel', 'a="cancel"'));
  assert.ok(!found('Title', 'a="Title is"'));
});

test('restores after return without a line break', () => {
  const file = path.join(dir, 'return.tsx');
  fs.writeFileSync(file, "/* translators: 1: a\n 2: b */\n__('Hi', 't')");
  assert.equal(
    restore('return(0,i.__)("Hi","t")', extractSourceComments([file]), new Set()),
    'return/* translators: 1: a 2: b */ (0,i.__)("Hi","t")',
  );
});
