<script setup>
import { computed, ref } from 'vue'
import { useData, withBase } from 'vitepress'
import film from './film.json'

const { lang } = useData()
const en = computed(() => lang.value === 'en')
const video = ref(null)
const time = ref(0)
const sections = film.chapters.filter(cue => cue.chapter)
const current = computed(() => sections.filter(cue => cue.t <= time.value).at(-1))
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
           :poster="withBase('/poster.jpg')" :src="withBase('/demo.mp4')" @timeupdate="time = $event.target.currentTime">
      <track kind="captions" label="Português (Portugal)" srclang="pt-PT" :src="withBase('/pt-PT.vtt')" :default="!en">
      <track kind="captions" label="English" srclang="en" :src="withBase('/en.vtt')" :default="en">
    </video>
    <div class="film-actions">
      <span>{{ stamp(film.duration) }} · {{ en ? 'Silent · PT / EN captions' : 'Sem som · Legendas PT / EN' }}</span>
      <a :href="withBase('/demo.mp4')" download="report_workshopreviews.mp4">{{ en ? 'Download MP4' : 'Descarregar MP4' }}</a>
      <a :href="withBase(en ? '/en.vtt' : '/pt-PT.vtt')" download>{{ en ? 'Captions' : 'Legendas' }}</a>
    </div>
    <nav class="chapter-nav" :aria-label="en ? 'Chapters' : 'Capítulos'">
      <button type="button" v-for="cue in sections" :key="cue.t" @click="jump(cue.t)" :aria-current="cue === current ? 'true' : undefined">
        <time>{{ stamp(cue.t) }}</time>{{ cue.chapter[en ? 1 : 0] }}
      </button>
    </nav>
    <details class="transcript">
      <summary>{{ en ? 'Read the transcript' : 'Ler a transcrição' }}</summary>
      <p v-for="cue in film.chapters" :key="cue.t">
        <button type="button" @click="jump(cue.t)" :aria-label="(en ? 'Play from ' : 'Ver a partir de ') + stamp(cue.t)">{{ stamp(cue.t) }}</button>
        <span>{{ en ? cue.en : cue.pt }}</span>
      </p>
    </details>
  </div>
</template>
