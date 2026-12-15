# Field types

Generated from the code by `bin/generate-field-docs.php`. 35 field types. Use the slug in code (`'type' => 'text'`) and in exports.

How values are stored is the same for every type: the value under the field **name**, and the field **key** under `_name`. Repeaters store `{name}_{row}_{sub}`, flexible content stores a list of layout names plus the same row keys. Read values with `nsol_get_field()`; choose what comes back with the field's **return format** setting where it has one.

| Type | Slug | Group | Stores a value | Holds other fields |
|---|---|---|---|---|
| [Text](#text) | `text` | Basic | yes |  |
| [Text Area](#textarea) | `textarea` | Basic | yes |  |
| [Number](#number) | `number` | Basic | yes |  |
| [Range](#range) | `range` | Basic | yes |  |
| [Email](#email) | `email` | Basic | yes |  |
| [URL](#url) | `url` | Basic | yes |  |
| [Password](#password) | `password` | Basic | yes |  |
| [Select](#select) | `select` | Basic | yes |  |
| [Checkbox](#checkbox) | `checkbox` | Basic | yes |  |
| [Radio Button](#radio) | `radio` | Basic | yes |  |
| [Button Group](#button_group) | `button_group` | Basic | yes |  |
| [True / False](#true_false) | `true_false` | Basic | yes |  |
| [Link](#link) | `link` | Basic | yes |  |
| [Date Picker](#date_picker) | `date_picker` | Basic | yes |  |
| [Date Time Picker](#date_time_picker) | `date_time_picker` | Basic | yes |  |
| [Time Picker](#time_picker) | `time_picker` | Basic | yes |  |
| [Color Picker](#color_picker) | `color_picker` | Basic | yes |  |
| [Image](#image) | `image` | Content | yes |  |
| [File](#file) | `file` | Content | yes |  |
| [WYSIWYG Editor](#wysiwyg) | `wysiwyg` | Content | yes |  |
| [oEmbed](#oembed) | `oembed` | Content | yes |  |
| [Gallery](#gallery) | `gallery` | Content | yes |  |
| [Post Object](#post_object) | `post_object` | Relational | yes |  |
| [Page Link](#page_link) | `page_link` | Relational | yes |  |
| [Relationship](#relationship) | `relationship` | Relational | yes |  |
| [Taxonomy](#taxonomy) | `taxonomy` | Relational | yes |  |
| [User](#user) | `user` | Relational | yes |  |
| [Google Map](#google_map) | `google_map` | Advanced | yes |  |
| [Message](#message) | `message` | Layout | no |  |
| [Accordion](#accordion) | `accordion` | Layout | no |  |
| [Tab](#tab) | `tab` | Layout | no |  |
| [Group](#group) | `group` | Layout | yes | sub fields |
| [Repeater](#repeater) | `repeater` | Layout | yes | sub fields |
| [Flexible Content](#flexible_content) | `flexible_content` | Layout | yes | layouts |
| [Clone](#clone) | `clone` | Layout | no |  |

## Basic

### Text
<a id="text"></a>

Slug: `text`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Character limit | `maxlength` | number |  |  |
| Prepend | `prepend` | text |  |  |
| Append | `append` | text |  |  |

### Text Area
<a id="textarea"></a>

Slug: `textarea`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Rows | `rows` | number | 4 |  |
| Character limit | `maxlength` | number |  |  |
| New lines | `new_lines` | select |  | , wpautop, br |

### Number
<a id="number"></a>

Slug: `number`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Minimum value | `min` | number |  |  |
| Maximum value | `max` | number |  |  |
| Step size | `step` | number |  |  |
| Prepend | `prepend` | text |  |  |
| Append | `append` | text |  |  |

### Range
<a id="range"></a>

Slug: `range`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Minimum value | `min` | number | 0 |  |
| Maximum value | `max` | number | 100 |  |
| Step size | `step` | number | 1 |  |
| Prepend | `prepend` | text |  |  |
| Append | `append` | text |  |  |

### Email
<a id="email"></a>

Slug: `email`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Prepend | `prepend` | text |  |  |
| Append | `append` | text |  |  |

### URL
<a id="url"></a>

Slug: `url`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Prepend | `prepend` | text |  |  |
| Append | `append` | text |  |  |

### Password
<a id="password"></a>

Slug: `password`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Prepend | `prepend` | text |  |  |
| Append | `append` | text |  |  |

### Select
<a id="select"></a>

Slug: `select`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Choices | `choices` | textarea |  |  |
| Select multiple values | `multiple` | checkbox | no |  |
| Allow no selection | `allow_null` | checkbox | no |  |
| Searchable dropdown | `ui` | checkbox | no |  |
| Return value | `return_format` | select | value | value, label, array |

### Checkbox
<a id="checkbox"></a>

Slug: `checkbox`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Choices | `choices` | textarea |  |  |
| Layout | `layout` | select | vertical | vertical, horizontal |
| Return value | `return_format` | select | value | value, label, array |

### Radio Button
<a id="radio"></a>

Slug: `radio`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Choices | `choices` | textarea |  |  |
| Allow no selection | `allow_null` | checkbox | no |  |
| Layout | `layout` | select | vertical | vertical, horizontal |
| Return value | `return_format` | select | value | value, label, array |

### Button Group
<a id="button_group"></a>

Slug: `button_group`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Choices | `choices` | textarea |  |  |
| Allow no selection | `allow_null` | checkbox | no |  |
| Layout | `layout` | select | horizontal | vertical, horizontal |
| Return value | `return_format` | select | value | value, label, array |

### True / False
<a id="true_false"></a>

Slug: `true_false`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Message | `message` | text |  |  |
| Ticked by default | `default_on` | checkbox | no |  |
| Show as a switch | `ui` | checkbox | no |  |
| On text | `ui_on_text` | text |  |  |
| Off text | `ui_off_text` | text |  |  |

### Link
<a id="link"></a>

Slug: `link`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Return value | `return_format` | select | array | array, url |

### Date Picker
<a id="date_picker"></a>

Slug: `date_picker`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Storage format | `storage_format` | select | Ymd | Ymd, Y-m-d, U |
| Return format | `return_format` | text | d/m/Y |  |
| Earliest allowed | `min` | text |  |  |
| Latest allowed | `max` | text |  |  |

### Date Time Picker
<a id="date_time_picker"></a>

Slug: `date_time_picker`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Storage format | `storage_format` | select | Y-m-d H:i:s | Y-m-d H:i:s, U |
| Return format | `return_format` | text | d/m/Y g:i a |  |
| Earliest allowed | `min` | text |  |  |
| Latest allowed | `max` | text |  |  |

### Time Picker
<a id="time_picker"></a>

Slug: `time_picker`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Storage format | `storage_format` | select | H:i:s | H:i:s, H:i |
| Return format | `return_format` | text | g:i a |  |
| Earliest allowed | `min` | text |  |  |
| Latest allowed | `max` | text |  |  |

### Color Picker
<a id="color_picker"></a>

Slug: `color_picker`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Return value | `return_format` | select | string | string, array |

## Content

### Image
<a id="image"></a>

Slug: `image`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Return value | `return_format` | select | array | array, url, id |
| Preview size | `preview_size` | select | medium | 10 options |
| Minimum width (px) | `min_width` | number |  |  |
| Maximum width (px) | `max_width` | number |  |  |
| Minimum height (px) | `min_height` | number |  |  |
| Maximum height (px) | `max_height` | number |  |  |
| Allowed file types | `mime_types` | text |  |  |
| Minimum file size (MB) | `min_size` | number |  |  |
| Maximum file size (MB) | `max_size` | number |  |  |

### File
<a id="file"></a>

Slug: `file`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Return value | `return_format` | select | array | array, url, id |
| Allowed file types | `mime_types` | text |  |  |
| Minimum file size (MB) | `min_size` | number |  |  |
| Maximum file size (MB) | `max_size` | number |  |  |

### WYSIWYG Editor
<a id="wysiwyg"></a>

Slug: `wysiwyg`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Tabs | `tabs` | select | all | all, visual, text |
| Toolbar | `toolbar` | select | full | full, basic |
| Show the Add Media button | `media_upload` | checkbox | yes |  |
| Editor height (rows) | `rows` | number | 10 |  |

### oEmbed
<a id="oembed"></a>

Slug: `oembed`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Embed width | `width` | number |  |  |
| Embed height | `height` | number |  |  |

### Gallery
<a id="gallery"></a>

Slug: `gallery`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Minimum images | `min` | number |  |  |
| Maximum images | `max` | number |  |  |
| Add new images to the | `insert` | select | append | append, prepend |
| Return value | `return_format` | select | array | array, url, id |
| Thumbnail size | `preview_size` | select | thumbnail | 10 options |
| Minimum width (px) | `min_width` | number |  |  |
| Maximum width (px) | `max_width` | number |  |  |
| Minimum height (px) | `min_height` | number |  |  |
| Maximum height (px) | `max_height` | number |  |  |
| Allowed file types | `mime_types` | text |  |  |
| Minimum file size (MB) | `min_size` | number |  |  |
| Maximum file size (MB) | `max_size` | number |  |  |

## Relational

### Post Object
<a id="post_object"></a>

Slug: `post_object`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Filter by post type | `post_type` | multiselect |  | 15 options |
| Filter by taxonomy term | `taxonomy` | multiselect |  | 202 options |
| Filter by post status | `post_status` | multiselect |  | 13 options |
| Select multiple values | `multiple` | checkbox | no |  |
| Return value | `return_format` | select | object | object, id |

### Page Link
<a id="page_link"></a>

Slug: `page_link`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Filter by post type | `post_type` | multiselect | page | 15 options |
| Filter by taxonomy term | `taxonomy` | multiselect |  | 202 options |
| Filter by post status | `post_status` | multiselect |  | 13 options |
| Select multiple values | `multiple` | checkbox | no |  |
| Return value | `return_format` | select | url | url, id |

### Relationship
<a id="relationship"></a>

Slug: `relationship`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Filter by post type | `post_type` | multiselect |  | 15 options |
| Filter by taxonomy term | `taxonomy` | multiselect |  | 202 options |
| Filter by post status | `post_status` | multiselect |  | 13 options |
| Minimum posts | `min` | number |  |  |
| Maximum posts | `max` | number |  |  |
| Return value | `return_format` | select | object | object, id |

### Taxonomy
<a id="taxonomy"></a>

Slug: `taxonomy`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Taxonomy | `taxonomy` | select | category | category, post_tag, link_category, wp_pattern_category, product_brand, product_cat, product_tag |
| Appearance | `field_type` | select | checkbox | checkbox, multi_select, radio, select |
| Allow no selection (radio and select) | `allow_null` | checkbox | no |  |
| Also assign the selected terms to the post | `save_terms` | checkbox | no |  |
| Load the value from the post's terms | `load_terms` | checkbox | no |  |
| Return value | `return_format` | select | object | object, id |

### User
<a id="user"></a>

Slug: `user`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Filter by role | `role` | multiselect |  | 14 options |
| Select multiple values | `multiple` | checkbox | no |  |
| Return value | `return_format` | select | array | array, object, id |

## Advanced

### Google Map
<a id="google_map"></a>

Slug: `google_map`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Center latitude | `center_lat` | number | 51.5074 |  |
| Center longitude | `center_lng` | number | -0.1278 |  |
| Zoom | `zoom` | number | 14 |  |
| Map height (px) | `height` | number | 400 |  |

## Layout

### Message
<a id="message"></a>

Slug: `message`. Stores nothing (it only shapes the edit screen). Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Message | `message` | html |  |  |
| New lines | `new_lines` | select | wpautop | wpautop, br,  |
| Escape HTML (show tags as text) | `esc_html` | checkbox | no |  |

### Accordion
<a id="accordion"></a>

Slug: `accordion`. Stores nothing (it only shapes the edit screen). Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Open by default | `open` | checkbox | no |  |
| Allow other accordions to stay open | `multi_expand` | checkbox | no |  |
| Endpoint (closes the previous accordion) | `endpoint` | checkbox | no |  |

### Tab
<a id="tab"></a>

Slug: `tab`. Stores nothing (it only shapes the edit screen). Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Placement | `placement` | select | top | top, left |
| Start a new group of tabs here | `endpoint` | checkbox | no |  |

### Group
<a id="group"></a>

Slug: `group`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Layout | `layout` | select | block | block, table, row |

### Repeater
<a id="repeater"></a>

Slug: `repeater`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Minimum rows | `min` | number |  |  |
| Maximum rows | `max` | number |  |  |
| Layout | `layout` | select | block | block, table, row |
| Add button label | `button_label` | text |  |  |
| Collapsed row title | `collapsed` | subfield |  |  |

### Flexible Content
<a id="flexible_content"></a>

Slug: `flexible_content`. Stores a value. Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Minimum layouts | `min` | number |  |  |
| Maximum layouts | `max` | number |  |  |
| Add button label | `button_label` | text |  |  |

### Clone
<a id="clone"></a>

Slug: `clone`. Stores nothing (it only shapes the edit screen). Settings of its own (the common ones, label, name, instructions, required, wrapper and conditional logic, apply to every type):

| Setting | Key | Kind | Default | Choices |
|---|---|---|---|---|
| Fields or groups to clone | `clone` | multiselect |  |  |
| Display | `display` | select | seamless | seamless, group |
| Layout (group display) | `layout` | select | block | block, table, row |
| Prefix cloned field names with this field's name (seamless) | `prefix_name` | checkbox | no |  |
| Prefix cloned field labels with this field's label | `prefix_label` | checkbox | no |  |
