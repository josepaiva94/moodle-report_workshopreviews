// SPDX-License-Identifier: MIT
import { execFileSync } from 'node:child_process'
import { copyFileSync, mkdirSync, readFileSync, existsSync } from 'node:fs'
import { guide } from '../.vitepress/guide.mjs'

const dist = '.vitepress/dist'
mkdirSync(dist + '/licences', { recursive: true })
for (const font of ['manrope', 'source-sans-3']) {
  copyFileSync('node_modules/@fontsource-variable/' + font + '/LICENSE', dist + '/licences/' + font + '.txt')
}
copyFileSync('../LICENSE', dist + '/licences/MIT.txt')
execFileSync('sh', ['../scripts/package.sh', dist + '/downloads'], { stdio: 'inherit' })
if (!existsSync(dist + '/downloads/' + guide.zip)) throw Error('Plugin and site versions do not match')
for (const locale of ['', 'en/']) {
  for (const [slug] of guide.groups.flatMap(group => group.items)) {
    const file = dist + '/' + locale + (slug || 'index') + '.html'
    const html = readFileSync(file, 'utf8')
    if (!html.includes(guide.base + 'downloads/' + guide.zip)) throw Error('Download missing on ' + file)
    for (const [, href] of html.matchAll(/(?:href|src)="(\/[^"]*)"/g)) {
      if (href.startsWith('//')) continue
      if (!href.startsWith(guide.base)) throw Error('Outside the project path: ' + href)
      let path = decodeURI(href.slice(guide.base.length).split(/[?#]/)[0])
      if (path === '' || path.endsWith('/')) path += 'index.html'
      if (!existsSync(dist + '/' + path)) throw Error(file + ' links to missing ' + path)
    }
  }
}
console.log('Verified both languages, project paths, local assets and plugin ZIP.')
