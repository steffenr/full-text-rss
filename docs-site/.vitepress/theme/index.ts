import DefaultTheme from 'vitepress/theme'
import { inBrowser } from 'vitepress'
import type { Theme } from 'vitepress'
import { installMermaidZoom } from './mermaid-zoom'
import './custom.css'

export default {
  extends: DefaultTheme,
  enhanceApp() {
    if (inBrowser) {
      installMermaidZoom()
    }
  },
} satisfies Theme
