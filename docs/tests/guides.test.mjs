import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync } from 'node:fs'
import { guide } from '../.vitepress/guide.mjs'

test('each article has two locales, an opening title and its own route', () => {
  const pages = guide.groups.flatMap(group => group.items.map(([slug]) => slug || 'index'))
  assert.equal(new Set(pages).size, pages.length)
  for (const name of pages) {
    const read = prefix => readFileSync(prefix + name + '.md', 'utf8')
    assert.notEqual(read(''), read('en/'))
    for (const text of [read(''), read('en/')]) {
      assert.match(text, /^# .+/m)
      assert.equal(text.includes('<WorkshopDemo'), name === 'demo')
    }
  }
})
test('site versions match the Moodle manifest', () => {
  const manifest = readFileSync('../version.php', 'utf8')
  assert.ok(manifest.includes("'" + guide.version + "'"))
  assert.ok(manifest.includes("'" + guide.component + "'"))
  assert.equal(guide.zip, guide.component + '-' + guide.version + '.zip')
})
