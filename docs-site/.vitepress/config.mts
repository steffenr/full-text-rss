import { defineConfig } from 'vitepress'
import { withMermaid } from 'vitepress-plugin-mermaid'

// The docs are served from /<repo>/docs/ next to the project page (see .github/workflows/pages.yml).
export default withMermaid(
  defineConfig({
    title: 'Full-Text RSS',
    description: 'Documentation for the Laravel rebuild of Full-Text RSS: architecture, hosting, configuration and usage.',
    base: '/full-text-rss/docs/',
    cleanUrls: true,
    lastUpdated: true,
    head: [['link', { rel: 'icon', href: '/full-text-rss/docs/icon.svg', type: 'image/svg+xml' }]],
    themeConfig: {
      logo: '/icon.svg',
      nav: [
        { text: 'Why the rewrite', link: '/why-the-rewrite' },
        { text: 'Architecture', link: '/architecture' },
        { text: 'Hosting', link: '/hosting/' },
        { text: 'Usage', link: '/usage' },
        { text: 'Project page', link: 'https://steffenr.github.io/full-text-rss/', target: '_self' },
      ],
      sidebar: [
        {
          text: 'Background',
          items: [
            { text: 'Why the rewrite', link: '/why-the-rewrite' },
            { text: 'Architecture', link: '/architecture' },
          ],
        },
        {
          text: 'Hosting',
          items: [
            { text: 'Choosing a path', link: '/hosting/' },
            { text: 'Self-hosting (plain)', link: '/hosting/self-hosting' },
            { text: 'Docker', link: '/hosting/docker' },
            { text: 'Unraid', link: '/hosting/unraid' },
          ],
        },
        {
          text: 'Running it',
          items: [
            { text: 'Configuration', link: '/configuration' },
            { text: 'Usage and parameters', link: '/usage' },
            { text: 'Site patterns', link: '/site-patterns' },
            { text: 'Migrating from legacy', link: '/migrating' },
            { text: 'Troubleshooting', link: '/troubleshooting' },
          ],
        },
      ],
      socialLinks: [{ icon: 'github', link: 'https://github.com/steffenr/full-text-rss' }],
      search: { provider: 'local' },
      editLink: {
        pattern: 'https://github.com/steffenr/full-text-rss/edit/main/docs-site/:path',
        text: 'Suggest a change on GitHub',
      },
      footer: {
        message: 'Released under the AGPL-3.0-only licence.',
        copyright: 'Independent clean-room implementation.',
      },
    },
    // A system font stack is available immediately, so labels are measured with the font they are drawn in
    // (the web font loads later and would leave clipped text).
    mermaid: { fontFamily: 'ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, sans-serif', flowchart: { padding: 12 } },
    vite: {
      // Mermaid pulls in CommonJS-only packages (fastdom, dayjs, …). Without pre-bundling them the dev server
      // fails with "does not provide an export named 'default'", which stops the whole client app: no search,
      // no diagrams and a dead theme switch. The production build is not affected.
      optimizeDeps: { include: ['mermaid'] },
    },
  }),
)
