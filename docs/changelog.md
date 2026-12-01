# Changelog & upgrading

## 2.1.0 <Badge type="tip" text="latest" />

The biggest release since the Statamic 6 port. It adds new ways to pick items (images, multiple selection, four input types), makes the field work inside Grid rows and Replicator sets, and fixes the `fir` tag for Global sources.

### Requirements

- **Still Statamic 6.0 or newer.** Only the **Image grid** input type needs Statamic 6.44+, because it reuses Statamic's `ChoiceGrid` component (the one behind the Image Choice fieldtype). On older 6.x versions the option is hidden in the field settings, and a field already set to Image grid falls back to the select dropdown, which also shows thumbnails.
- PHP 8.3 or newer (unchanged).

### New

- **Assets as source.** Pick one or more files from an Assets field. Saves the asset ID (`container::path`) and shows thumbnails. [Read more](./guide/assets)
- **Image grid** input type, with *Columns*, *Aspect ratio* and *Show labels* options.
- **Radio buttons / checkboxes** and **button group** input types, next to the select dropdown. [Read more](./guide/input-types)
- **Allow multiple** with an optional **Max items**. The value is saved as a list.
- **Option image source**: thumbnails for Grid/Replicator rows that contain an Assets field.
- **Thumbnails in the dropdown** for Assets sources and rows with an image.
- **Nested sources**: a field in a Grid row or Replicator set finds its source in its own row first, then walks up to the top level. [Read more](./guide/sources#inside-grid-rows-and-replicator-sets)
- **Live updates**: the options follow the source field while it is being edited, before saving. Newly uploaded images get thumbnails straight away.
- **Readable listings and previews**: entry listing columns show labels and file names, and Replicator set previews show the selected labels.
- An **empty source** is no longer an error. The field shows "has no items".

### Fixed

- **`fir` tag crash with Global sources.** Every Global-sourced field threw `Undefined array key "source_global"`, because the config key is `source_global_set`. The old `source_global` key is still read.
- **Two-part global syntax.** `fir:global_set:field` (without a path) now works for FIR fields stored in a Global set. Before, only the three-part form resolved.
- **Nested sibling lookup.** FIR fields inside Replicator sets or Grid rows could not find a sibling source ("source field could not be found" in the control panel, and the raw value on the front end).
- **Legacy global asset values.** Global asset sources used to save a plain path (`demo/logos/acme.png`). These values are recognised again and resolve to the asset.
- **Unique input names for repeated fields.** Radio buttons in repeated fields (e.g. the same FIR field in several Replicator sets) no longer share a `name`, so selecting in one set doesn't clear another.
- Unknown or misconfigured sources render empty on the front end instead of throwing.

### Behaviour change <Badge type="warning" text="check your templates" />

**Fields with an Assets source now augment to Asset objects** instead of the saved ID string.

Before (2.0):

```antlers
{{ hero_image }}         {{# → "assets::photos/sunset.jpg" #}}
{{ hero_image:url }}     {{# → empty #}}
```

After (2.1):

```antlers
{{ hero_image }}         {{# → the asset URL #}}
{{ hero_image:url }}     {{# → /assets/photos/sunset.jpg #}}
{{ glide :src="hero_image" width="800" }}
```

If a template relied on the raw ID string, read the ID from the asset instead:

```antlers
{{ hero_image:id }}      {{# → "assets::photos/sunset.jpg" #}}
```

Fields with any other kind of source are unchanged. They still return the saved value, and the `fir` tag looks up the item.

### Upgrading from 2.0

1. Update the add-on (Statamic 6.0+; 6.44+ if you want the image grid):

   ```bash
   composer update eminos/statamic-field-item-relationship
   ```

2. Search your templates for FIR fields with an **Assets** source and check the behaviour change above.
3. Optional: switch Assets-sourced fields to **Save as: Value** if they used *Index*. Value survives reordering.

There are no config changes: existing blueprints keep working.

### Upgrading from 1.x (Statamic 3–5)

2.x requires Statamic 6. Field configs from 1.x are compatible. Upgrade Statamic first, then require `^2.1`. For Statamic 3–5, stay on the [`1.x` branch](https://github.com/eminos/statamic-field-item-relationship/tree/1.x).

## 2.0.0 (2026-02-05)

- Statamic 6 support (Vue 3).
- Reactive sibling field values: reads the publish container values directly instead of a fragile DOM/component lookup.
- *Save as: Index* allowed for simple string lists.
- Pest test suite for the `fir` tag.

## 1.x

| Version | Date | Changes |
| --- | --- | --- |
| 1.4.0 | 2025-11-04 | Fix globals on multisite (site detection from the URL query parameter). Thanks [@salamanderbe](https://github.com/salamanderbe). |
| 1.3.0 | 2024-05-09 | Statamic 5 support. |
| 1.2.1 | 2023-10-18 | Build/minification fix. |
| 1.2.0 | 2023-10-18 | String-literal labels, `field` and `path` parameters on the `fir` tag. |
| 1.1.0 | 2023-10-10 | Better source field lookup and option labels. |
| 1.0.0 | 2023-09-29 | Initial release. |
