<script setup>
import DefaultTheme from 'vitepress/theme-without-fonts'
import { useData, withBase } from 'vitepress'
import { computed } from 'vue'
import { guide } from '../guide.mjs'

const { lang } = useData()
const en = computed(() => lang.value.startsWith('en'))
</script>

<template>
  <DefaultTheme.Layout>
    <template #sidebar-nav-after>
      <div class="guide-download">
        <a :href="withBase('/downloads/' + guide.zip)" download>
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>
          </svg>
          {{ en ? 'Download ZIP' : 'Descarregar ZIP' }}
        </a>
        <span>v{{ guide.version }} · Moodle 5.2</span>
      </div>
    </template>
    <template #doc-footer-before>
      <div class="guide-credits">
        <span>{{ en ? 'By' : 'Por' }} <a href="https://jcpaiva.dev/" target="_blank" rel="noopener noreferrer">José Carlos Paiva</a></span>
        <a :href="guide.repo + '/blob/main/NOTICE.md'">{{ en ? 'Licensing' : 'Licenças' }}</a>
        <a :href="guide.repo + '/issues'">{{ en ? 'Report an issue' : 'Comunicar um problema' }}</a>
      </div>
    </template>
    <template #aside-outline-after>
      <div class="related-guide">
        <span>{{ en ? 'Also for Workshop' : 'Também para o Workshop' }}</span>
        <a :href="guide.companion + (en ? 'en/' : '')">
          {{ guide.companionName[en ? 1 : 0] }}
          <svg width="15" height="15" viewBox="0 0 16 16" stroke="currentColor" fill="none" stroke-width="1.6" aria-hidden="true">
            <path d="M3 13 13 3M5 3h8v8"/>
          </svg>
        </a>
      </div>
    </template>
  </DefaultTheme.Layout>
</template>
