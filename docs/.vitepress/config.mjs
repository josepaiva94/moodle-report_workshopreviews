// SPDX-License-Identifier: MIT
import { defineConfig } from 'vitepress'
import { guide } from './guide.mjs'

const content = english => {
  const local = pair => pair[english ? 1 : 0]
  const root = english ? '/en/' : '/'
  const path = slug => root + slug
  const sidebar = guide.groups.map(group => ({
    text: local(group.title),
    items: group.items.map(([slug, pt, en]) => ({ text: english ? en : pt, link: path(slug) }))
  }))
  return {
    label: local(['Português', 'English']),
    lang: local(['pt-PT', 'en']),
    title: local(guide.name),
    description: local(["Guias para acompanhar, moderar e exportar revisões no Workshop do Moodle.","Practical guides to monitoring, moderating and exporting peer reviews in Moodle Workshop."]),
    themeConfig: {
      siteTitle: local(guide.name),
      sidebar,
      nav: [
        { text: local(['Guia', 'Guide']), link: root, activeMatch: '^/(?:en/)?(?:criteria|library|review|overview|allocate|moderate|grades|export|feedback)?$' },
        { text: local(['Administração', 'Administration']), link: path('install'), activeMatch: '/(install|access|faq)$' },
        { text: local(['Demonstração', 'Demo']), link: path('demo') }
      ],
      outline: { label: local(['Nesta página', 'On this page']), level: 2 },
      sidebarMenuLabel: local(['Menu do guia', 'Guide menu']),
      returnToTopLabel: local(['Voltar ao início', 'Back to top']),
      langMenuLabel: local(['Idioma', 'Language']),
      darkModeSwitchLabel: local(['Tema', 'Theme']),
      lightModeSwitchTitle: local(['Usar tema claro', 'Use light theme']),
      darkModeSwitchTitle: local(['Usar tema escuro', 'Use dark theme']),
      skipToContentLabel: local(['Saltar para o conteúdo', 'Skip to content']),
      docFooter: { prev: local(['Anterior', 'Previous']), next: local(['Seguinte', 'Next']) },
      notFound: {
        title: local(['Página não encontrada', 'Page not found']),
        quote: local(['Use a pesquisa ou regresse ao guia.', 'Try searching or return to the guide.']),
        linkLabel: local(['Abrir o guia', 'Open the guide']), linkText: local(['Abrir o guia', 'Open the guide']), link: root
      }
    }
  }
}

export default defineConfig({
  base: guide.base,
  title: guide.name[0],
  lang: 'pt-PT',
  head: [['link', { rel: 'icon', href: guide.base + 'mark.svg' }], ['meta', { name: 'author', content: 'José Carlos Paiva' }]],
  locales: { root: content(false), en: content(true) },
  srcExclude: ['scripts/**', 'tests/**', 'node_modules/**'],
  themeConfig: {
    logo: '/mark.svg',
    socialLinks: [{ icon: 'github', link: guide.repo, ariaLabel: 'GitHub' }],
    search: {
      provider: 'local',
      options: {
        translations: {
          button: { buttonText: 'Pesquisar', buttonAriaLabel: 'Pesquisar nos guias' },
          modal: {
            displayDetails: 'Mostrar detalhes', resetButtonTitle: 'Limpar pesquisa', backButtonTitle: 'Voltar',
            noResultsText: 'Sem resultados para', footer: { selectText: 'abrir', navigateText: 'navegar', closeText: 'fechar' }
          }
        },
        locales: { en: { translations: {
          button: { buttonText: 'Search', buttonAriaLabel: 'Search the guides' },
          modal: { displayDetails: 'Show details', resetButtonTitle: 'Clear search', backButtonTitle: 'Back',
            noResultsText: 'No results for', footer: { selectText: 'open', navigateText: 'navigate', closeText: 'close' } }
        } } }
      }
    }
  }
})
