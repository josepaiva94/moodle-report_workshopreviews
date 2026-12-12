import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync } from 'node:fs'

const film = JSON.parse(readFileSync('.vitepress/theme/film.json', 'utf8'))
const { chapters, duration } = film
const stamp = t => new Date(Math.round(t * 1000)).toISOString().slice(11, 23)
test('video and poster are bundled locally', () => {
  const bytes = readFileSync('public/demo.mp4')
  assert.equal(bytes.toString('ascii', 4, 8), 'ftyp')
  assert.ok(bytes.includes(Buffer.from('avc1')))
  assert.ok(bytes.indexOf('moov') < bytes.indexOf('mdat'))
  assert.ok(readFileSync('public/poster.jpg').length > 10000)
})
test('chapter starts and captions match the PT and EN transcripts', () => {
  assert.equal(chapters[0].t, 0)
  assert.ok(chapters.filter(c => c.chapter?.length === 2).length >= 3)
  for (const [locale, field] of [['pt-PT','pt'],['en','en']]) {
    const [head, ...rows] = readFileSync('public/' + locale + '.vtt', 'utf8').trim().split('\n\n')
    assert.equal(head, 'WEBVTT')
    assert.equal(rows.length, chapters.length)
    chapters.forEach((cue, i) => {
      const stop = (chapters[i+1]?.t ?? duration) - 0.05
      assert.ok(stop > cue.t)
      assert.equal(rows[i], stamp(cue.t) + ' --> ' + stamp(stop) + '\n' + cue[field])
    })
  }
})
