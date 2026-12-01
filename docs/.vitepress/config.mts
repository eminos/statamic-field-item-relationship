import { defineConfig } from 'vitepress'
import { themeImages } from './theme-images'

const base = '/statamic-field-item-relationship/'
const repo = 'https://github.com/eminos/statamic-field-item-relationship'

export default defineConfig({
  base,
  lang: 'en-US',
  title: 'Field Item Relationship',
  titleTemplate: ':title · Statamic Field Item Relationship',
  description:
    'A Statamic 6 fieldtype for picking one or more items from another field: a Grid row, a List value, an image from an Assets field or an option from a Global set.',
  cleanUrls: true,
  lastUpdated: false,

  head: [
    ['link', { rel: 'icon', type: 'image/svg+xml', href: `${base}favicon.svg` }],
    ['meta', { name: 'theme-color', content: '#1c1917' }],
    ['meta', { property: 'og:type', content: 'website' }],
    ['meta', { property: 'og:title', content: 'Statamic Field Item Relationship' }],
    [
      'meta',
      {
        property: 'og:description',
        content: 'Pick items from another field in Statamic: Grid rows, List values, images from an Assets field, Global set options.',
      },
    ],
  ],

  markdown: {
    theme: { light: 'github-dark', dark: 'github-dark' },
    languageAlias: { antlers: 'html' },
    config: (md) => {
      md.use(themeImages)
    },
  },

  themeConfig: {
    logo: { src: '/favicon.svg', alt: '' },
    siteTitle: 'Field Item Relationship',

    nav: [
      { text: 'Guide', link: '/guide/getting-started', activeMatch: '^/guide/(?!templates)' },
      { text: 'Templates', link: '/guide/templates' },
      { text: 'Reference', link: '/reference/configuration', activeMatch: '/reference/' },
      {
        text: 'v2.1',
        items: [
          { text: 'Changelog & upgrading', link: '/changelog' },
          { text: '1.x (Statamic 3–5)', link: `${repo}/tree/1.x` },
          { text: 'Packagist', link: 'https://packagist.org/packages/eminos/statamic-field-item-relationship' },
        ],
      },
    ],

    sidebar: [
      {
        text: 'Introduction',
        items: [
          { text: 'Getting started', link: '/guide/getting-started' },
        ],
      },
      {
        text: 'Guide',
        items: [
          { text: 'Sources', link: '/guide/sources' },
          { text: 'Assets as source', link: '/guide/assets' },
          { text: 'Input types & multiple', link: '/guide/input-types' },
          { text: 'Save as modes', link: '/guide/save-as' },
          { text: 'Templates & the fir tag', link: '/guide/templates' },
        ],
      },
      {
        text: 'Reference',
        items: [
          { text: 'Configuration', link: '/reference/configuration' },
          { text: 'Troubleshooting', link: '/reference/troubleshooting' },
          { text: 'Changelog & upgrading', link: '/changelog' },
        ],
      },
    ],

    socialLinks: [{ icon: 'github', link: repo }],

    editLink: {
      pattern: `${repo}/edit/main/docs/:path`,
      text: 'Edit this page on GitHub',
    },

    search: { provider: 'local' },

    outline: { level: [2, 3], label: 'On this page' },

    footer: {
      message: `Released under the MIT License. <a class="kk-made-by" href="https://kiwikiwi.se" target="_blank" rel="noopener"><img src="${base}kiwikiwi-logo.svg" alt="" width="22" height="24"> Made with fruit by kiwikiwi</a>`,
      copyright: 'Statamic is a trademark of Statamic, LLC. This add-on is not affiliated with Statamic.',
    },
  },
})
