import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync } from 'node:fs'

const film = JSON.parse(readFileSync('.vitepress/theme/film.json', 'utf8'))
const { chapters } = film
const stamp = t => new Date(Math.round(t * 1000)).toISOString().slice(11, 23)

test('each Moodle interface has its own video and poster', () => {
  for (const file of ['demo.mp4', 'poster.jpg']) {
    assert.ok(!readFileSync('public/' + file).equals(readFileSync('public/en/' + file)), file)
  }
})

for (const [dir, start, duration] of [['public/', 't', film.duration], ['public/en/', 'tEn', film.durationEn]]) {
  test(dir + 'demo.mp4 is a streamable H.264 recording with the documented duration', () => {
    const bytes = readFileSync(dir + 'demo.mp4')
    assert.equal(bytes.toString('ascii', 4, 8), 'ftyp')
    assert.ok(bytes.includes(Buffer.from('avc1')))
    assert.ok(bytes.indexOf('moov') > 0 && bytes.indexOf('moov') < bytes.indexOf('mdat'))
    assert.ok(readFileSync(dir + 'poster.jpg').length > 10000)
    // The movie header stores the duration in units of its own timescale.
    const mvhd = bytes.indexOf('mvhd')
    assert.ok(mvhd > 0)
    const long = bytes[mvhd + 4] === 1
    const scale = bytes.readUInt32BE(mvhd + (long ? 24 : 16))
    const ticks = long ? Number(bytes.readBigUInt64BE(mvhd + 28)) : bytes.readUInt32BE(mvhd + 20)
    assert.ok(Math.abs(ticks / scale - duration) < 0.01)
  })

  test(dir + 'captions in both languages follow this recording’s chapters and transcript', () => {
    assert.equal(chapters[0][start], 0)
    assert.ok(chapters.filter(c => c.chapter?.length === 2).length >= 3)
    for (const [locale, field] of [['pt-PT', 'pt'], ['en', 'en']]) {
      const [head, ...rows] = readFileSync(dir + locale + '.vtt', 'utf8').trim().split('\n\n')
      assert.equal(head, 'WEBVTT')
      assert.equal(rows.length, chapters.length)
      chapters.forEach((cue, i) => {
        const stop = (chapters[i+1]?.[start] ?? duration) - 0.05
        assert.ok(stop > cue[start])
        const [timing, ...text] = rows[i].split('\n')
        const expected = stamp(cue[start]) + ' --> ' + stamp(stop)
        assert.ok(timing === expected || timing === expected + ' line:5%', timing)
        assert.equal(text.join('\n'), cue[field])
      })
    }
  })
}
