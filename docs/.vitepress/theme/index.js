// SPDX-License-Identifier: MIT
import DefaultTheme from 'vitepress/theme-without-fonts'
import '@fontsource-variable/manrope'
import '@fontsource-variable/source-sans-3'
import Layout from './Layout.vue'
import Demo from './Demo.vue'
import Example from './Example.vue'
import './style.css'

export default {
  extends: DefaultTheme,
  Layout,
  enhanceApp({ app }) {
    app.component('WorkshopDemo', Demo)
    app.component('WorkedExample', Example)
  }
}
