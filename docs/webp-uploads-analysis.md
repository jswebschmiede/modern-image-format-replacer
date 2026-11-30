# Phase 1: How Modern Image Formats stores images, and how to replace them

Analysis of the Performance Lab plugin **Modern Image Formats** (`webp-uploads`) as the base for replacing an image file behind an existing attachment.

## Sources

| What                                             | Version                                                                                                                                                                       |
| ------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `WordPress/performance` → `plugins/webp-uploads` | trunk `38bb924` (2026-11-26), header version 2.7.1. Code marked `@since n.e.x.t` (client side media processing) is **not released yet**; the wordpress.org build may lack it. |
| `WordPress/wordpress-develop`                    | trunk `b853d48` (7.3-alpha) for `wp-admin/includes/image.php`, `wp-includes/post.php`, `class-wp-rest-attachments-controller.php`                                             |
| Runtime check                                    | Playground CLI, WP 7.1.5, PHP 8.3, webp-uploads release 2.7.1 and trunk (see [Runtime tests](#runtime-tests))                                                                 |

Statements marked **(verified)** were reproduced in Playground. Everything else is read from the code.

## Settings that change the storage model

All options belong to the `media` settings group (**Settings → Media**).

| Option                                | Default                                                        | Effect                                                                           |
| ------------------------------------- | -------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| `perflab_modern_image_format`         | `avif` (falls back to `webp` if the server cannot encode AVIF) | Target format                                                                    |
| `perflab_generate_webp_and_jpeg`      | `current_theme_supports( 'html5', 'picture' )`                 | **Fallback mode**: keep the upload's format and add the modern format next to it |
| `perflab_generate_all_fallback_sizes` | `false`                                                        | Add the modern format to every registered size, not only the core ones           |
| `webp_uploads_use_picture_element`    | theme support for `picture`                                    | Output `<picture>` with `<source>` per format (only effective in fallback mode)  |

The mapping "upload format → formats to keep" comes from `webp_uploads_get_upload_image_mime_transforms()` (filter `webp_uploads_upload_image_mime_transforms`):

| Mode                  | `image/jpeg` →           | `image/png` →           | `image/webp` →                                                 | `image/avif` →                                                 |
| --------------------- | ------------------------ | ----------------------- | -------------------------------------------------------------- | -------------------------------------------------------------- |
| Default (no fallback) | `[ modern ]`             | `[ modern ]`            | `[ modern ]`                                                   | `[ image/avif ]`                                               |
| Fallback              | `[ image/jpeg, modern ]` | `[ image/png, modern ]` | `[ webp, image/jpeg ]` if modern = webp, otherwise not handled | `[ avif, image/jpeg ]` if modern = avif, otherwise not handled |

If the upload's own format is **not** in its list, the upload is converted and the converted file becomes the attachment.

## Storage model

Nothing is stored outside the normal attachment: one `attachment` post, `_wp_attached_file`, `_wp_attachment_metadata`. The plugin adds a `sources` array (format → `file`, `filesize`) at the top level (full size) and inside each entry of `sizes`. Two extra post meta keys exist only after an image was edited: `_wp_attachment_backup_sources` (next to core's `_wp_attachment_backup_sizes`).

### Default mode (no fallback): the upload is converted (verified)

Core does the conversion itself. `wp_create_image_subsizes()` asks `wp_get_image_editor_output_format()`; the plugin's `image_editor_output_format` filter maps `image/jpeg → image/webp|avif`, so core saves `photo.webp` and calls `_wp_image_meta_replace_original()`, which moves `_wp_attached_file` to the converted file and records the upload as `original_image`. Sub-sizes are created from the upload directly in the modern format.

Upload `photo.jpg` (1600×1200), target WebP:

```
post_mime_type        image/jpeg          ← NOT updated, still the upload's type
_wp_attached_file     2026/11/photo.webp
metadata.file         2026/11/photo.webp
metadata.original_image  photo.jpg        ← upload kept on disk
metadata.sources      { image/webp: photo.webp }
metadata.sizes.medium { file: photo-300x225.webp, mime-type: image/webp,
                        sources: { image/webp: photo-300x225.webp } }
metadata.sizes.1536x1536 { file: photo-1536x1152.webp }   ← no `sources` (not a core size, see below)
```

Files: `photo.jpg`, `photo.webp`, `photo-{w}x{h}.webp`.

Over the big image threshold (2560 px) core writes `photo-scaled.webp` instead; `original_image` is still `photo.jpg` (verified).

### Fallback mode: the upload stays, modern copies are added (verified)

`image_editor_output_format` returns no mapping because `image/jpeg` is in its own list, so core keeps `photo.jpg` and JPEG sub-sizes. The plugin's `wp_generate_attachment_metadata` callback then creates additional files:

```
_wp_attached_file     2026/11/photo.jpg
metadata.sources      { image/jpeg: photo.jpg, image/webp: photo-jpg.webp }
metadata.sizes.medium { file: photo-300x225.jpg, mime-type: image/jpeg,
                        sources: { image/jpeg: photo-300x225.jpg,
                                   image/webp: photo-300x225-jpg.webp } }
```

Naming: full size `{name}-{ext}.{modern}`, sub-size `{name}-{w}x{h}-{ext}.{modern}` (the `-{ext}` suffix keeps names unique).

These files exist **only** in `sources`. Core's `wp_delete_attachment_files()` does not know them; the plugin deletes them itself on `delete_attachment` (`webp_uploads_remove_sources_files()`).

### Rules that apply in both modes

- Only `thumbnail`, `medium`, `medium_large`, `large`, `post-thumbnail` get `sources` by default. Other sizes need `provide_additional_mime_types` in `$_wp_additional_image_sizes`, the "all fallback sizes" option, or the filter `webp_uploads_image_sizes_with_additional_mime_type_support`. In fallback mode the plugin opts in `1536x1536` and `2048x2048` on `plugins_loaded`.
- A generated modern file that is not smaller than the original is deleted and not recorded (`webp_uploads_should_discard_additional_image_file()`, filter `webp_uploads_discard_larger_generated_images`).
- Source for every generated file is `wp_get_original_image_path()`, i.e. the upload, not the scaled or converted file.
- `post_mime_type` keeps the upload's type in default mode although the attached file is WebP/AVIF. The plugin reads the real type from the file name (`webp_uploads_get_attachment_file_mime_type()`).

### Client side media processing (WordPress 7.1+, unreleased plugin code)

On HTTPS or `localhost`, the block editor uploads the original with `generate_sub_sizes=false`, encodes the sub-sizes in the browser, sends them to `POST /wp/v2/media/{id}/sideload` and closes with `POST /wp/v2/media/{id}/finalize`, which runs `wp_generate_attachment_metadata` with context `update`. The plugin detects these REST requests (`rest_request_before_callbacks`) and switches `webp_uploads_client_side_media_processing` on, so the format choice ignores server encoder support. Core sets the client side flag only for the block editor script (`wp_set_client_side_media_processing_flag()`); server side code paths, such as a replace handler of ours, are unaffected.

## Hooks registered by webp-uploads

| Hook                                                                                                          | Callback                                         | Purpose                                                                                                                      | Relevant for replacing                                                       |
| ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| filter `wp_generate_attachment_metadata` (10)                                                                 | `webp_uploads_create_sources_property`           | Builds `sources`, generates modern / fallback files                                                                          | **Yes**: runs automatically when we call `wp_generate_attachment_metadata()` |
| filter `wp_get_missing_image_subsizes`                                                                        | `webp_uploads_wp_get_missing_image_subsizes`     | Workaround: re-runs the above when `wp_update_image_subsizes()` finds no missing core sizes (detected via `debug_backtrace`) | Indirect                                                                     |
| filter `image_editor_output_format`                                                                           | `webp_uploads_filter_image_editor_output_format` | Tells core to convert the upload (default mode)                                                                              | **Yes**: decides the attached file's format                                  |
| filter `wp_save_image_editor_file`                                                                            | `webp_uploads_update_image_onchange`             | Image editor (crop/rotate): writes modern copies of the edited image                                                         | Edit flow only                                                               |
| filter `wp_update_attachment_metadata`                                                                        | `webp_uploads_update_attachment_metadata`        | Backs up / restores `sources` during `wp_save_image` / `wp_restore_image` (via `debug_backtrace`)                            | Stale backups after a replace                                                |
| action `delete_attachment`                                                                                    | `webp_uploads_remove_sources_files`              | Deletes files that exist only in `sources` and `_wp_attachment_backup_sources`                                               | **Yes**: reusable for cleanup                                                |
| filter `rest_prepare_attachment`                                                                              | `webp_uploads_update_rest_attachment`            | Adds `source_url` to every `sources` entry in the REST response                                                              | Editor UI data                                                               |
| filters `rest_request_before_callbacks` / `_after_callbacks`                                                  | client side processing switch                    | See above                                                                                                                    | Only if we use the REST flow                                                 |
| filter `wp_editor_set_quality`                                                                                | `webp_uploads_modify_webp_quality`               | WebP quality 82                                                                                                              | No                                                                           |
| filters `wp_handle_upload_prefilter`, `wp_handle_sideload_prefilter`                                          | `webp_uploads_convert_palette_png_to_truecolor`  | GD: palette PNG → truecolor before conversion                                                                                | Yes, if our upload uses `wp_handle_upload()` / `wp_handle_sideload()`        |
| filters `wp_content_img_tag`, `wp_get_attachment_image`, `render_block_core/cover`, `render_block_core/group` | frontend rewriters                               | Swap URLs to the modern file or wrap in `<picture>` at render time                                                           | URLs follow the new metadata automatically                                   |
| action `plugins_loaded`                                                                                       | `webp_uploads_opt_in_extra_image_sizes`          | Fallback mode: `1536x1536`, `2048x2048` get `sources`                                                                        | No                                                                           |

The plugin fires **no own action** on create, regenerate or delete. Its own extension points are filters:

| Filter                                                                                                                                                                           | Use                                         |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| `webp_uploads_upload_image_mime_transforms`                                                                                                                                      | Change which formats are produced           |
| `webp_uploads_pre_generate_additional_image_source`                                                                                                                              | Short-circuit generation of one modern file |
| `webp_uploads_image_sizes_with_additional_mime_type_support`                                                                                                                     | Which sizes get `sources`                   |
| `webp_uploads_discard_larger_generated_images`                                                                                                                                   | Keep modern files even if larger            |
| `webp_uploads_content_image_mimes`, `webp_uploads_pre_replace_additional_image_source`, `webp_uploads_picture_element_mime_types`, `webp_uploads_filter_wp_get_attachment_image` | Frontend output                             |
| `webp_uploads_client_side_media_processing`                                                                                                                                      | Client side flow switch                     |

Public helpers we can call (global functions, guard with `function_exists()`): `webp_uploads_get_upload_image_mime_transforms()`, `webp_uploads_get_image_output_format()`, `webp_uploads_is_fallback_enabled()`, `webp_uploads_remove_sources_files()`, `webp_uploads_get_attachment_file_mime_type()`. They are not marked `@access private`, but they are plugin internals without a stability promise.

## How URLs reach the content

- Block markup and `post_content` store the URL that was current when the image was inserted: in default mode the `.webp`/`.avif` URL, in fallback mode the `.jpg` URL.
- In fallback mode the frontend swaps URLs at render time by matching file basenames from the **current** metadata (`webp_uploads_img_tag_update_mime_type()`), so a stored `.jpg` URL is enough.
- Sub-size file names contain dimensions (`photo-1024x768.webp`). If the replacement has a different aspect ratio or size, the sub-size names change and every stored URL to an old sub-size breaks, or keeps pointing to an old file if that file was not deleted.
- Core builds `srcset` at render time only if the `src` basename is found in the current metadata.

## Runtime tests

Scripts: [`tests/playground/upload-layout.php`](../tests/playground/upload-layout.php) checks the storage model above, [`tests/playground/replace-strategies.php`](../tests/playground/replace-strategies.php) the replacement below. Run them with `tests/playground/run.sh <script>` (see [tests/playground/README.md](../tests/playground/README.md)); both pass against the wordpress.org release 2.7.1 and trunk.

`replace-strategies.php` uploads a generated 1600×1200 JPEG with `media_handle_sideload()`, then replaces it with a 1200×900 JPEG using two strategies, in default and fallback mode (target WebP). `*` marks files on disk that no metadata entry references.

**A – overwrite in place** (what a simple replace does): copy the new JPEG over `get_attached_file()`, then `wp_generate_attachment_metadata()`.

| Mode     | Result                                                                                                                                                                                                                                                                                                                                  |
| -------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Default  | JPEG bytes are written to `photo.webp`; core detects JPEG, converts and overwrites `photo.webp` again. `original_image` becomes `photo.webp` (self-reference, the real original is lost). `* photo.jpg` still holds the **old** image and stays publicly reachable. `* photo-1536x1152.webp` (old size no longer produced) is orphaned. |
| Fallback | Works for sizes produced again; old files for sizes no longer produced are orphaned (`* photo-1536x1152.jpg`, `* photo-1536x1152-jpg.webp`).                                                                                                                                                                                            |

**B – delete, then rebuild**: `webp_uploads_remove_sources_files()` + `wp_delete_attachment_files()` + delete attached file, write the new upload under the original base name with its real extension, `update_attached_file()`, set `post_mime_type`, delete `_wp_attachment_backup_sizes` / `_wp_attachment_backup_sources`, `wp_generate_attachment_metadata()`.

| Mode     | Result                                                                                  |
| -------- | --------------------------------------------------------------------------------------- |
| Default  | `photo.jpg` (new) + `photo.webp` + sub-sizes, `original_image = photo.jpg`, no orphans. |
| Fallback | Same layout as a fresh upload, no orphans.                                              |

The plugin's `wp_generate_attachment_metadata` callback did its work without any extra call from us in both cases.

Playground caveats: the PHP-WASM GD build reports AVIF support but wrote several 0-byte `.avif` files, so the tests use WebP. `run.sh` activates the plugins through a blueprint, so their `init` / `plugins_loaded` callbacks run; only `webp_uploads_opt_in_extra_image_sizes()` is called again after switching the fallback option.

## Why existing replace plugins likely fail with it

Derived from the code and tests above, not from the replace plugins' code (not analyzed yet):

1. **Default mode, attached file is the converted file.** A replace that writes the new upload to `get_attached_file()` writes JPEG/PNG bytes into a `.webp`/`.avif` path. Core converts again, but `original_image` ends up pointing to the attached file itself, and the old upload (`photo.jpg`) is left on disk with the old content.
2. **`post_mime_type` ≠ file type.** The post says `image/jpeg`, the file is WebP. Plugins that compare old and new type by `post_mime_type` see "same type" and keep the old file name and extension.
3. **Files only listed in `sources`.** Cleanup code that walks `sizes`, `file`, `original_image` misses `*-jpg.webp` / `*-jpg.avif` and the backup sources.
4. **Changed dimensions.** Sub-size names change; stored URLs in content break or point to orphaned old files unless content is rewritten.
5. **Same file names after replace.** Browsers and CDNs keep serving the cached old file.
6. **Stale image editor backups.** `_wp_attachment_backup_sizes` / `_wp_attachment_backup_sources` survive; "Restore original image" brings back the old picture.

## Options for our plugin

| Option                             | Description                                                                                                                                                                                    | Assessment                                                                                                                                                          |
| ---------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A. Overwrite in place              | Write the new file over the attached file, regenerate                                                                                                                                          | Rejected: broken `original_image`, stale public originals, orphans (see tests)                                                                                      |
| **B. Delete and rebuild via core** | Keep attachment ID; delete all old files (core + `sources` + original + backups); store the new upload; set `_wp_attached_file` and `post_mime_type`; call `wp_generate_attachment_metadata()` | **Recommended.** webp-uploads hooks in on its own; result is identical to a fresh upload (verified for default and fallback mode)                                   |
| C. Client side REST flow           | Reuse `/wp/v2/media/{id}/sideload` + `/finalize` so the browser encodes                                                                                                                        | Open: these routes add sub-sizes to an attachment; replacing the main file through them is not verified. Only on HTTPS/localhost, depends on unreleased plugin code |

Option B still needs decisions for phase 2:

1. **File name**: keep the base name (URLs stay valid only if dimensions match; cache issue) or use a new name (cache safe; requires rewriting URLs in content).
2. **Content update**: rewrite old URLs (full, every sub-size, every `sources` file) in `post_content` and block attributes, or accept broken links when sizes change. Page builder data in post meta is a further case.
3. **Format change** (e.g. PNG replaces JPEG): allowed? Then `post_mime_type` and the transforms for the new type apply.
4. **Cleanup of old files**: call `webp_uploads_remove_sources_files()` (plugin internal, reads `sources` from the **current** metadata, so it must run before the metadata is replaced) or walk `sources` ourselves.
5. **UI location**: "Replace file" in the media modal / attachment edit screen (all uses of the attachment change) versus the block editor's own "Replace" in the image block (core already swaps the attachment for one block). The request reads like the first.

### First implementation (phase 2)

Option B is implemented in `src/Services/ImageReplacer.php`, reached through `POST /modern-image-format-replacer/v1/attachments/{id}/replace` (`src/Controllers/ReplaceController.php`) and a "Replace file" button in the attachment details (`assets/js/media-replace.js`). Decisions taken for the decision points listed above:

1. **File name**: kept. The new file is stored as `{old base name}.{extension of the new file}`, where the base name comes from `original_image` (or the attached file) without `-scaled`, `-rotated` and `-e{13 digits}`. If another attachment owns that name, `wp_unique_filename()` adds a suffix.
2. **Content update**: `src/Services/ContentUrlUpdater.php` maps every old file (full, original, each sub-size, each `sources` file) to the new file of the same size. A size the new image no longer has maps to the full size. It rewrites `post_content` of every post type except revisions. That covers `img` `src`, media file links and URLs in block attributes such as the cover block's `url`. In `<img>` tags, `width` and `height` are updated only when they equal the old file's dimensions. The update writes the posts table directly: no revision, no new modified date, no KSES on other authors' content. Not covered: post meta (page builders), options and widgets, JSON with escaped slashes, revisions.
3. **Format change**: allowed for JPEG, PNG, GIF, WebP and AVIF. `post_mime_type` follows the new file. In default mode the public URL keeps its modern extension.
4. **Cleanup**: `webp_uploads_remove_sources_files()` before `wp_delete_attachment_files()`.
5. **UI**: "Replace file" in the media modal sidebar and the media library's two-column details (added by `assets/js/media-replace.js` to `wp.media.view.Attachment.Details`), in the media list view's row actions (`media_row_actions`) and in the Save box of the attachment edit screen (`attachment_submitbox_misc_actions`, priority 11). The list view and the edit screen reload after a replacement.

Runtime checks are in `tests/playground/replace-service.php` and `tests/playground/content-urls.php`. The HTTP upload path (`wp_handle_upload()`) was checked once by hand with curl against a Playground server.

## Open questions

- Which replace plugin was tried, and what exactly failed? Its repository would confirm or refute the causes listed above.
- Does the production site use default or fallback mode, AVIF or WebP? Both are handled by option B, but the URL rewrite differs.
- Is the client side flow (WP 7.1+, HTTPS) in use on the target sites, and must the replacement use the browser encoder?
