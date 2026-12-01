---
layout: home
title: Field Item Relationship
titleTemplate: Pick items from another field in Statamic

hero:
  name: Statamic 6 add-on
  text: Pick items from <span class="kk-mark">another field</span>.
  tagline: Let editors choose a Grid row, a List value, an image from a gallery or an option from a Global set. The choices always come from the content you already have.
  image:
    light: { src: /screenshots/hero.webp, width: 1600, height: 763, loading: lazy }
    dark: { src: /screenshots/hero-dark.webp, width: 1600, height: 763, loading: lazy }
    alt: A Team Grid with four rows on the left, and a Field Item Relationship field on the right that turns those rows into an image grid, with Alice selected.
  actions:
    - theme: brand
      text: Get started
      link: /guide/getting-started
    - theme: alt
      text: ▶ Watch the video
      link: '#watch-video'
    - theme: alt
      text: The fir tag
      link: /guide/templates
    - theme: alt
      text: GitHub
      link: https://github.com/eminos/statamic-field-item-relationship

features:
  - title: Any list is a source
    icon:
      light: { src: /screenshots/cards/sources.webp, loading: lazy }
      dark: { src: /screenshots/cards/sources-dark.webp, loading: lazy }
      alt: "A List field called Sizes and a select dropdown opened below it, offering the same sizes"
      width: 800
      height: 800
    details: List, Grid, Replicator, Array, Checkboxes or Assets. The source is a sibling field, an ancestor, or a field in a Global set (multisite aware).
    link: /guide/sources
    linkText: Sources
  - title: Pick images from a gallery
    icon:
      light: { src: /screenshots/cards/assets.webp, loading: lazy }
      dark: { src: /screenshots/cards/assets-dark.webp, loading: lazy }
      alt: "An image grid picking the hero image from the entry's gallery"
      width: 800
      height: 800
    details: Point it at an Assets field and editors click thumbnails. Templates get real Asset objects, so url, alt and Glide work as usual.
    link: /guide/assets
    linkText: Assets as source
  - title: Four input types
    icon:
      light: { src: /screenshots/cards/input-types.webp, loading: lazy }
      dark: { src: /screenshots/cards/input-types-dark.webp, loading: lazy }
      alt: "The same options shown as a select dropdown, radio buttons, a button group and an image grid"
      width: 800
      height: 800
    details: Select dropdown, radio buttons or checkboxes, button group, or an image grid. Single or multiple selection, with an optional maximum.
    link: /guide/input-types
    linkText: Input types
  - title: Works inside Grid and Replicator
    icon:
      light: { src: /screenshots/cards/nested.webp, loading: lazy }
      dark: { src: /screenshots/cards/nested-dark.webp, loading: lazy }
      alt: "A Replicator Gallery block with its own images, a Cover picker for those images and an Accent button group reading the top-level palette"
      width: 800
      height: 800
    details: A field in a Replicator set or Grid row looks in its own row first, then walks up to the top level. Each set only sees its own items.
    link: /guide/sources#inside-grid-rows-and-replicator-sets
    linkText: Nested sources
  - title: Your labels, your thumbnails
    icon:
      light: { src: /screenshots/cards/save-as.webp, loading: lazy }
      dark: { src: /screenshots/cards/save-as-dark.webp, loading: lazy }
      alt: "A Team Grid source and a dropdown with labels like Carol — Editor and a photo thumbnail for each person"
      width: 800
      height: 800
    details: "Build option labels from any key, or a template like ${o.name} — ${o.role}, and show thumbnails from a photo column in Grid rows."
    link: /guide/input-types#labels
    linkText: Labels & thumbnails
  - title: The fir tag
    icon:
      light: { src: /screenshots/cards/fir-tag.webp, loading: lazy }
      dark: { src: /screenshots/cards/fir-tag-dark.webp, loading: lazy }
      alt: "The fir tag in a template and the image it renders"
      width: 800
      height: 800
    details: "Get the item an editor picked from any template, with paths, loops and Global sets: fir:team_lead:name."
    link: /guide/templates
    linkText: Template reference
---

<script setup>
import { ref, watch, onMounted } from 'vue'
import { useData, withBase } from 'vitepress'

// The live-updates video has a dark twin (`-dark` suffix). Sources are set on
// the client so they follow the theme switch; SSR renders an empty frame.
const { isDark } = useData()
const liveVideo = ref(null)
const reducedMotion = ref(false)

function loadLiveVideo() {
  const video = liveVideo.value
  if (!video) return
  const suffix = isDark.value ? '-dark' : ''
  video.muted = true
  video.poster = withBase(`/media/live-updates-poster${suffix}.webp`)
  video.replaceChildren(
    ...['webm', 'mp4'].map((ext) => {
      const source = document.createElement('source')
      source.src = withBase(`/media/live-updates${suffix}.${ext}`)
      source.type = `video/${ext}`
      return source
    }),
  )
  video.load()
  if (!reducedMotion.value) video.play().catch(() => { reducedMotion.value = true })
}

onMounted(() => {
  reducedMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  loadLiveVideo()
})

watch(isDark, loadLiveVideo)
</script>

<div class="kk-home-section">
<div class="kk-split">
<div>

<span class="kk-eyebrow">Install</span>

## One composer command

<p class="kk-lead">Requires PHP 8.3+ and Statamic 6 (the image grid needs 6.44+). Add a <strong>Field Item Relationship</strong> field to any blueprint and point it at a source field.</p>

```bash
composer require eminos/statamic-field-item-relationship
```

Using Statamic 3, 4 or 5? Use the [`1.x` branch](https://github.com/eminos/statamic-field-item-relationship/tree/1.x).

</div>
<div>

<span class="kk-eyebrow">In your templates</span>

## Get the picked item back

<p class="kk-lead">The field saves a reference: a value, key, index, row ID or object, you choose with <a href="./guide/save-as">Save as</a>. The <code>fir</code> tag looks up the item it points to, from a sibling field or a Global set.</p>

```antlers
{{ fir:team_lead }}
  <strong>{{ name }}</strong>, {{ role }} · {{ email }}
{{ /fir:team_lead }}

{{# Assets sources augment to real assets #}}
<img src="{{ glide :src="hero_image" width="1200" }}" alt="{{ hero_image:alt }}">
```

</div>
</div>
</div>

<div class="kk-home-section">

<span class="kk-eyebrow">See it in action</span>

## Live, nested and multilingual

<p class="kk-lead">The options follow the source while editors work, each Replicator set gets its own items, and Global sources switch with the site.</p>

<div class="kk-live">
<figure class="kk-media kk-media-video">
<video ref="liveVideo" :controls="reducedMotion" muted loop playsinline preload="metadata" width="700" height="902" aria-label="Screen recording: images are removed from and added to a Gallery assets field, and the image grid picker below updates instantly">
</video>
</figure>
<div class="kk-live-text">

### Live updates

Drag, remove or add images in the gallery and every picker follows instantly, before you save.

<ul class="kk-checklist">
<li>New uploads get thumbnails straight away.</li>
<li>Renamed or reordered List and Grid items show up in the options as you type.</li>
<li>A new Replicator set or Grid row works before the entry is saved.</li>
</ul>

<p class="kk-more"><a href="./guide/sources">How sources are found →</a></p>

</div>
</div>

<div class="kk-media-grid">
<figure class="kk-media">

![The control panel in Swedish: the pickers show Swedish brand colours, logos and offices from the Swedish Global set](/screenshots/media/global-multisite.webp)

<figcaption><strong>Multisite globals.</strong> Switch the entry to Swedish and the options come from the Swedish global.</figcaption>
</figure>
<figure class="kk-media">

![A Replicator gallery block whose Cover picker only offers that block's own images](/screenshots/media/replicator-covers.webp)

<figcaption><strong>Nested sources.</strong> Each Replicator set picks its cover from its own images.</figcaption>
</figure>
</div>

</div>
