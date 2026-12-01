# Field Item Relationship for Statamic

**Pick items from another field.** Let editors choose a Grid row, a List value, an image from a gallery or an option from a Global set. The choices always come from the content you already have.

**📖 [Documentation](https://eminos.github.io/statamic-field-item-relationship/)** · [Getting started](https://eminos.github.io/statamic-field-item-relationship/guide/getting-started) · [The `fir` tag](https://eminos.github.io/statamic-field-item-relationship/guide/templates)

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/public/screenshots/hero-dark.webp">
  <img src="docs/public/screenshots/hero.webp" alt="A Team Grid with four rows on the left, and a Field Item Relationship field on the right that turns those rows into an image grid labelled with each person's name and role, with Alice selected.">
</picture>

## Install

```bash
composer require eminos/statamic-field-item-relationship
```

Requires PHP 8.3+ and Statamic 6 (the image grid input type needs Statamic 6.44+). Add a **Field Item Relationship** field to any blueprint and point it at a source field.

| Statamic version | Add-on version | Branch |
| --- | --- | --- |
| Statamic 3, 4, 5 | `1.x` | [`1.x`](https://github.com/eminos/statamic-field-item-relationship/tree/1.x) |
| Statamic 6 | `2.x` | `main` |

## Features

<table>
<tr>
<td width="33%" valign="top">
<picture><source media="(prefers-color-scheme: dark)" srcset="docs/public/screenshots/cards/sources-dark.webp"><img src="docs/public/screenshots/cards/sources.webp" alt="A List field called Sizes and a select dropdown offering the same sizes"></picture>

**Any list is a source**<br>
List, Grid, Replicator, Array, Checkboxes or Assets. The source is a sibling field, an ancestor, or a field in a Global set (multisite aware).<br>
[Sources →](https://eminos.github.io/statamic-field-item-relationship/guide/sources)
</td>
<td width="33%" valign="top">
<picture><source media="(prefers-color-scheme: dark)" srcset="docs/public/screenshots/cards/assets-dark.webp"><img src="docs/public/screenshots/cards/assets.webp" alt="An image grid picking the hero image from the entry's gallery"></picture>

**Pick images from a gallery**<br>
Point it at an Assets field and editors click thumbnails. Templates get real Asset objects, so `url`, `alt` and Glide work as usual.<br>
[Assets as source →](https://eminos.github.io/statamic-field-item-relationship/guide/assets)
</td>
<td width="33%" valign="top">
<picture><source media="(prefers-color-scheme: dark)" srcset="docs/public/screenshots/cards/input-types-dark.webp"><img src="docs/public/screenshots/cards/input-types.webp" alt="The same options as a select dropdown, radio buttons, a button group and an image grid"></picture>

**Four input types**<br>
Select dropdown, radio buttons or checkboxes, button group, or an image grid. Single or multiple selection, with an optional maximum.<br>
[Input types →](https://eminos.github.io/statamic-field-item-relationship/guide/input-types)
</td>
</tr>
<tr>
<td width="33%" valign="top">
<picture><source media="(prefers-color-scheme: dark)" srcset="docs/public/screenshots/cards/nested-dark.webp"><img src="docs/public/screenshots/cards/nested.webp" alt="A Replicator set with its own images and a Cover picker for those images"></picture>

**Works inside Grid and Replicator**<br>
A field in a Replicator set or Grid row looks in its own row first, then walks up to the top level. Each set only sees its own items.<br>
[Nested sources →](https://eminos.github.io/statamic-field-item-relationship/guide/sources#inside-grid-rows-and-replicator-sets)
</td>
<td width="33%" valign="top">
<picture><source media="(prefers-color-scheme: dark)" srcset="docs/public/screenshots/cards/save-as-dark.webp"><img src="docs/public/screenshots/cards/save-as.webp" alt="A Team Grid and a dropdown with labels like Carol — Editor and a photo for each person"></picture>

**Your labels, your thumbnails**<br>
Build option labels from any key, or a template like `${o.name} — ${o.role}`, and show thumbnails from a photo column in Grid rows.<br>
[Labels & thumbnails →](https://eminos.github.io/statamic-field-item-relationship/guide/input-types#labels)
</td>
<td width="33%" valign="top">
<picture><source media="(prefers-color-scheme: dark)" srcset="docs/public/screenshots/cards/fir-tag-dark.webp"><img src="docs/public/screenshots/cards/fir-tag.webp" alt="The fir tag in a template and the image it renders"></picture>

**The `fir` tag**<br>
Get the item an editor picked from any template, with paths, loops and Global sets: `fir:team_lead:name`.<br>
[Template reference →](https://eminos.github.io/statamic-field-item-relationship/guide/templates)
</td>
</tr>
</table>

## Get the picked item back

The field saves a reference: a value, key, index, row ID or object, you choose with [Save as](https://eminos.github.io/statamic-field-item-relationship/guide/save-as). The `fir` tag looks up the item it points to, from a sibling field or a Global set.

```antlers
{{ fir:team_lead }}
  <strong>{{ name }}</strong>, {{ role }} · {{ email }}
{{ /fir:team_lead }}

{{# Assets sources augment to real assets #}}
<img src="{{ glide :src="hero_image" width="1200" }}" alt="{{ hero_image:alt }}">
```

More examples, every tag syntax and the full field configuration are in the [documentation](https://eminos.github.io/statamic-field-item-relationship/):
[configuration reference](https://eminos.github.io/statamic-field-item-relationship/reference/configuration) ·
[troubleshooting](https://eminos.github.io/statamic-field-item-relationship/reference/troubleshooting) ·
[changelog & upgrading](https://eminos.github.io/statamic-field-item-relationship/changelog).

## Development

```bash
composer test        # Pest
npm test             # Vitest
npm run docs:dev     # docs site (VitePress, in docs/); run `npm --prefix docs install` once first
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

Made with care by [kiwikiwi](https://kiwikiwi.se).
