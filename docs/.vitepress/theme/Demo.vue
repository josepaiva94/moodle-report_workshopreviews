<script setup>
import { computed, ref } from 'vue'
import { useData, withBase } from 'vitepress'
import film from './film.json'
import { guide } from '../guide.mjs'

const { lang } = useData()
const en = computed(() => lang.value === 'en')
const video = ref(null)
const time = ref(0)
const media = file => withBase((en.value ? '/en/' : '/') + file)
const filename = computed(() => guide.component + (en.value ? '-en' : '-pt-PT'))
const duration = computed(() => en.value ? film.durationEn : film.duration)
const cues = computed(() => film.chapters.map(cue => ({
  t: en.value ? cue.tEn : cue.t,
  chapter: cue.chapter?.[en.value ? 1 : 0],
  text: en.value ? cue.en : cue.pt
})))
const sections = computed(() => cues.value.filter(cue => cue.chapter))
const current = computed(() => sections.value.filter(cue => cue.t <= time.value).at(-1))
const stamp = t => Math.floor(t/60) + ':' + String(Math.floor(t % 60)).padStart(2, '0')
function jump(second) {
  const player = video.value
  player.currentTime = second
  player.play().catch(() => player.focus())
  player.scrollIntoView({ block: 'nearest' })
}
</script>

<template>
  <div class="film">
    <video :key="lang" ref="video" controls playsinline preload="metadata"
           :aria-label="en ? 'Workshop video tutorial' : 'Demonstração no Workshop'"
           :poster="media('poster.jpg')" :src="media('demo.mp4')"
           @loadedmetadata="time = 0" @timeupdate="time = $event.target.currentTime">
      <track kind="captions" label="Português (Portugal)" srclang="pt-PT" :src="media('pt-PT.vtt')" :default="!en">
      <track kind="captions" label="English" srclang="en" :src="media('en.vtt')" :default="en">
    </video>
    <div class="film-actions">
      <span>{{ stamp(duration) }} · {{ en ? 'Silent · PT / EN captions' : 'Sem som · Legendas PT / EN' }}</span>
      <a :href="media('demo.mp4')" :download="filename + '.mp4'">{{ en ? 'Download MP4' : 'Descarregar MP4' }}</a>
      <a :href="media(en ? 'en.vtt' : 'pt-PT.vtt')" :download="filename + '.vtt'">{{ en ? 'Captions' : 'Legendas' }}</a>
    </div>
    <nav class="chapter-nav" :aria-label="en ? 'Chapters' : 'Capítulos'">
      <button type="button" v-for="cue in sections" :key="cue.t" @click="jump(cue.t)" :aria-current="cue === current ? 'true' : undefined">
        <time>{{ stamp(cue.t) }}</time>{{ cue.chapter }}
      </button>
    </nav>
    <details class="transcript">
      <summary>{{ en ? 'Read the transcript' : 'Ler a transcrição' }}</summary>
      <p v-for="cue in cues" :key="cue.t">
        <button type="button" @click="jump(cue.t)" :aria-label="(en ? 'Play from ' : 'Ver a partir de ') + stamp(cue.t)">{{ stamp(cue.t) }}</button>
        <span>{{ cue.text }}</span>
      </p>
    </details>
  </div>
</template>
