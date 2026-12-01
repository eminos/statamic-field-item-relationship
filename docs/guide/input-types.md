# Input types & multiple selection

The **Input type** setting controls how the options are shown. The saved value is the same for every input type. Only **Save as** and **Allow multiple** change what is stored.

| Input type | `input_type` | Single | Multiple |
| --- | --- | --- | --- |
| Select dropdown (default) | `select` | Dropdown | Multi-select with chips |
| Radio buttons / Checkboxes | `radio` | Radio buttons | Checkboxes |
| Button group | `button_group` | One active button | Several active buttons |
| Image grid | `image_grid` | Click a tile | Click several tiles |

<figure class="shot medium">

![The same Sizes list shown as a select dropdown, radio buttons, inline radio buttons and a button group](/screenshots/input-types-single.png)

<figcaption>The same List source with four input types.</figcaption>
</figure>

## Select dropdown

The default. It becomes searchable once there are more than 8 options. When the source is an Assets field, or an [Option image source](#option-image-source-for-grid-rows) is set, the options and the selected value show a small thumbnail.

<figure class="shot medium">

![Dropdown of gallery images with a thumbnail next to each file name](/screenshots/dropdown-thumbnails.png)

<figcaption>Dropdown with thumbnails from an Assets source.</figcaption>
</figure>

## Radio buttons / Checkboxes

Radio buttons for single selection. With **Allow multiple** they become checkboxes. Turn on **Inline** (`inline: true`) to put them next to each other. A single selection can be removed with the **Clear** button.

## Button group

A segmented button group, for short lists such as sizes or brand colours. With **Allow multiple** several buttons can be active at once.

## Image grid

::: info Statamic 6.44+
The image grid reuses Statamic's own image grid component, added in Statamic 6.44. On older versions this input type is hidden in the field settings, and a field that is already set to it shows the select dropdown (with thumbnails) instead.
:::

The same UI as Statamic's *Image Choice* fieldtype. It needs images: either an **Assets source field**, or object items with an **Option image source**. Without either, the tiles show a placeholder and the field shows a warning.

| Option | YAML | Default | |
| --- | --- | --- | --- |
| Columns | `columns` | `4` | Images per row. |
| Aspect ratio | `aspect_ratio` | `4/3` | `1/1`, `4/3`, `3/2`, `16/9` or `3/4`. |
| Show labels | `show_labels` | `true` | Show the label (or file name) under each image. |

<figure class="shot medium">

![An image grid of six gallery images, three columns, with sunset.jpg selected](/screenshots/image-grid.png)

<figcaption><code>columns: 3</code>, <code>aspect_ratio: 3/2</code>.</figcaption>
</figure>

## Multiple selection

Turn on **Allow multiple** (`multiple: true`) to let editors pick more than one item. The value is then saved as a **list**:

```yaml
sizes_buttons:
  - Small
  - Large
```

Set **Max items** (`max_items`) to cap the number of selections. Once the limit is reached, further picks are rejected and removing an item always works. The image grid shows a "2 of 3 selected" counter, and the dropdown shows `1/2` next to the input.

```yaml
- handle: featured
  field:
    type: field_item_relationship
    display: Featured images
    source_field: gallery
    save_as: value
    input_type: image_grid
    multiple: true
    max_items: 3
    columns: 6
    aspect_ratio: 1/1
    show_labels: false
```

<div class="kk-shots">
<figure class="shot">

![Six square image tiles, two selected, with "2 of 3 selected" below](/screenshots/multiple-max.png)

<figcaption>Image grid, multiple, max 3, labels hidden.</figcaption>
</figure>
<figure class="shot">

![Multi-select dropdown showing "2 items selected", a 2/3 counter and chips for Bob and Dave](/screenshots/multiple-select.png)

<figcaption>Multi-select dropdown with a 2/3 counter.</figcaption>
</figure>
</div>

In templates, loop over the selection. For Assets sources the field is already a list of assets. For other sources, use the `fir` tag pair:

```antlers
{{ fir:reviewers }}
  <div class="card"><strong>{{ name }}</strong> · {{ email }}</div>
{{ /fir:reviewers }}
```

::: tip Switching an existing field to multiple (or back)
You can change `multiple` on a field that already has content. A single saved value is read as a one-item list. A list left over from multiple mode is read as its first item in single mode.
:::

<figure class="shot medium">

![Checkboxes saved as index, a multiple button group, and a multi-select dropdown limited to 2](/screenshots/input-types-multiple.png)

<figcaption>Checkboxes (radio + multiple), a multi-select button group and a dropdown with <code>max_items: 2</code>.</figcaption>
</figure>

## Option image source for Grid rows

When the source items are objects (Grid rows, Replicator sets) that contain an Assets field, set **Option image source** to that field's handle. Each option then gets the row's image as a thumbnail, in the image grid and in the dropdown.

```yaml
- handle: team_lead
  field:
    type: field_item_relationship
    display: Team lead
    source_field: team          # a Grid with name, role, email, photo
    option_label_source: name
    option_image_source: photo  # the Assets field inside each row
    save_as: object_key
    object_key: name
    input_type: image_grid
    columns: 4
    aspect_ratio: 1/1
```

<figure class="shot medium">

![Team members from a Grid as square image tiles with their names](/screenshots/grid-source-image-grid.png)

<figcaption>Grid rows with a <code>photo</code> become image tiles.</figcaption>
</figure>

- Dot notation works for nested keys, for example `media.image`.
- If the Assets field holds several files, the first one is used.
- This also works for Global sources: the images are loaded with the global's data.
- Not needed when the source itself is an Assets field.

## Labels

For object items, **Option label source** is the key to use as the label, for example `name`, or `author.name` with dot notation.

For anything more complex, use a **string literal** in back ticks. The item is available as `o`:

```yaml
option_label_source: '`${o.name} — ${o.role}`'
```

<figure class="shot medium">

![Dropdown with labels like "Alice — Design lead" and "Carol — Editor", each with a photo thumbnail](/screenshots/string-literal-label.png)

<figcaption>A string-literal label combining two keys of each Grid row.</figcaption>
</figure>

Without a label source, the field falls back to sensible defaults: the string itself for lists, the file name for assets, and the value for keyed Array sources.
