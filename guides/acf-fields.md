# ACF fields on existing posts

Use `post acf list` with `post_id` to discover applicable fields. `post acf get`, `post acf validate` and `post acf update` take that `post_id` and a stable `field_key`. Validate and update require `value` in the field’s native JSON shape. Discovery includes choices, collection limits, stable subfield keys and flexible-content layouts.

```json
{
  "commands": [
    {
      "command": "post acf update",
      "input": {
        "post_id": 6282,
        "field_key": "field_68263783c1a61",
        "value": "98%"
      }
    }
  ]
}
```

The equivalent ability is `guest-key/manage-acf-fields` with `action` set to `list`, `get`, `validate` or `update`. Use normal Guest Key authentication and command access. ACF must be active, version 6.8.11 or later, with its form-save APIs available. Public ACF REST exposure is unnecessary and field-group REST settings stay unchanged.

Supported standard value fields: text, textarea, WYSIWYG, URL, email, password, number, range, select, checkbox, radio, button group, true/false, image, file, gallery, link, post object, page link, relationship, taxonomy, user, date, date/time, time, color, oEmbed, Google Map, group, repeater, flexible content and clone. Existing posts, pages, custom post types and attachments use their applicable ACF field groups. Revisions and ACF definitions are excluded. Presentation-only fields and unknown custom field types require their provider’s native workflow; do not bypass a denial with raw metadata writes.

Fields removed by ACF preparation or the native allowed-field filter are excluded. Missing fields, inapplicable groups, readonly/disabled fields and object permission failures return explicit errors. Supplied nested fields are checked too, including again after validation. Conditional logic controls display; it is not an additional authorization rule. ACF’s native validation and permission checks still apply. This pathway always uses ACF’s submitted-value permission context, including when called from a CLI process.

Use strings for text-like fields, numbers for numeric fields, booleans for true/false, attachment IDs for image/file fields, and the field’s native array/object shape for other fields. Optional scalar fields can be cleared with an empty string or null; collections use an empty array. Required and native validation can reject empty values. `get` returns unformatted ACF values, so attachment and reference IDs may be numeric strings; convert IDs to JSON integers before resubmitting media fields.

## Replace one gallery image

Read the current gallery using `post acf get`. Its value is the complete ordered list of image attachment IDs, regardless of the gallery’s configured display return format. Replace only the intended ID, retain all other IDs in order, and send the resulting list to `post acf validate` and then `post acf update`:

```json
{
  "commands": [{
    "command": "post acf update",
    "input": {"post_id": 6282, "field_key": "field_gallery_example", "value": [101, 205, 103]}
  }]
}
```

This example replaces the middle image with attachment 205. IDs must refer to accessible, existing images. ACF attachment validation enforces configured file types, dimensions and sizes; gallery selection limits and custom validation still apply. Upload new images through `media upload` or the native media REST endpoint first. Updating membership does not delete the old attachment.

## Edit an image’s alt text or caption

These are properties of the media attachment, not the gallery field. Use `rest request` (or `guest-key/request`) with the native media endpoint and the attachment ID:

```json
{
  "commands": [{
    "command": "rest request",
    "input": {
      "method": "POST", "path": "/wp/v2/media/205",
      "parameters": {"alt_text": "A useful image description", "caption": "Updated caption"}
    }
  }]
}
```

Native attachment permissions, validation and hooks apply. Changes affect that attachment everywhere it is used and leave gallery membership/order unchanged. ACF custom fields attached to that image use `post acf` with the attachment ID as `post_id`.

## Nested fields and clones

Group and clone values are objects keyed by the stable subfield keys returned by discovery. Repeater values are ordered arrays of such row objects. Flexible-content rows also include `acf_fc_layout` with a layout name returned by discovery. Seamless clones are submitted under their containing clone key, as in ACF forms; use the discovered composite subfield keys. Read unformatted values before changing an individual nested field and preserve unchanged siblings/rows. Row collections are replaced as supplied, so omitting rows removes them; native ACF deletion hooks run. Refresh immediately before writing to reduce the chance of overwriting another editor’s changes.

For example, a group update can use `"value": {"field_subtitle": "Updated subtitle", "field_source": "https://example.org/"}`. Do not infer subfield names or storage keys from this example; discover the actual keys on the target post.

Validation runs required and native field-type checks (including ACF URL validation), `acf/validate_value` variations and `acf/validate_save_post`, including on drafts. Validation errors contain ACF's input names (`acf[field_key]`) and messages. Save uses `acf_save_post`, preserving field references and field-specific update hooks. The response contains the resulting unformatted value. WordPress metadata sanitizers also run. A storage verification failure reports current value/reference data; inspect these before retrying because hooks may have made changes.

Each update writes one field. A command batch stops at the first error and returns earlier completed results and `failed_index`; it does not roll back prior commands. Site-defined PHP hooks can have their own side effects, just as when editing through WordPress.

Generic `post meta` and `post save` metadata permissions retain their existing behavior. When ACF denies a generic metadata operation, use this explicit pathway. `auth_allowed: true` describes an earlier metadata authorization stage; later capability mapping can still deny the operation.

## Implementation evidence

Inspected installed ACF Pro 6.8.11 source:

- `includes/forms/form-post.php`: restrict input before validation and `acf_save_post`.
- `includes/acf-form-functions.php`: `acf_filter_save_values` applies location rules and `acf/form/post/allowed_field_keys`. Guest Key supplies no signed render lists and independently requires an applicable group, so that filter cannot widen access to unrelated groups.
- `includes/acf-field-functions.php`: `acf_prepare_field` applies field hiding/preparation filters. Guest Key additionally rejects disabled and readonly fields, including supplied nested fields.
- `includes/validation.php`: `acf_validate_save_post` invokes form validation and the per-field validation pipeline.
- `includes/acf-value-functions.php`: ACF saves values and references through its update hooks. `acf_save_post` alone does not report persistence failure, so Guest Key observes native metadata writes/deletions and verifies parent and child storage. Intercepted ACF storage that cannot be verified reports a failure rather than claiming success.

No capability guard is removed, no `do_not_allow` override is added, and failed ACF operations never fall back to raw metadata writes. This pathway uses ACF's editor/form APIs, rather than ACF's separate optional abilities provider.

See [ACF's 6.8.11 security release explanation](https://www.advancedcustomfields.com/blog/acf-6-8-11-security-release/).

Run the local regression with ACF active:

```sh
wp --user=admin eval-file tests/acf-fields.php
wp --user=admin eval-file tests/acf-gallery.php
wp --user=admin eval-file tests/acf-value-types.php
```

For a local test site without active ACF, set `GUEST_KEY_ACF_TEST_PLUGIN` to an existing local ACF entrypoint. The test loads it only within that CLI process, forces ACF's untrusted submitted-value context, creates temporary fixtures and removes them afterwards. It does not activate or install ACF on the site.
