# Playground test scripts

Reproducible runtime checks against a fresh WordPress Playground site with **Modern Image Formats** (`webp-uploads`) and this plugin active. Every run starts from an empty site, so results are comparable between runs.

```bash
tests/playground/run.sh <script.php> [--source=release|trunk] [--format=webp|avif] [--refresh] [-- <extra CLI options>]
```

| Option      | Default   | Meaning                                                                                                  |
| ----------- | --------- | -------------------------------------------------------------------------------------------------------- |
| `--source`  | `release` | `release`: latest wordpress.org build. `trunk`: `WordPress/performance` trunk (includes unreleased code) |
| `--format`  | `webp`    | Value of `perflab_modern_image_format`. AVIF output is unreliable in Playground (0-byte files)           |
| `--refresh` | –         | Download `webp-uploads` again                                                                            |

Downloads are cached in `tests/playground/.cache/` (git-ignored). Extra options after `--` go to `wp-playground-cli php`, e.g. `-- --wp=7.0`.

## Scripts

| Script                   | Checks                                                                                                                    |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------- |
| `upload-layout.php`      | How `webp-uploads` stores a fresh upload (default mode, big image, fallback mode). Fails if an update changes the layout  |
| `replace-strategies.php` | Overwrite in place (printed for reference) versus delete and rebuild (must leave no orphans)                              |
| `replace-service.php`    | The plugin's `ImageReplacer` (names, format change, size change, fallback mode, invalid file) and the REST route's guards |
| `content-urls.php`       | `ContentUrlUpdater` after a replacement with the same, another and a smaller aspect ratio/size, in both modes             |

Output: per attachment the post fields, metadata and every file on disk with its real MIME type. `*` marks files no metadata entry refers to. Checks print `PASS`/`FAIL`, the last line is `RESULT: …`.

## Writing a script

Start with `require __DIR__ . '/bootstrap.php';` and use the helpers in namespace `Jswebforge\ModernImageFormatReplacer\Tests\Playground`: `print_environment()`, `set_fallback()`, `make_jpeg()`, `upload()`, `dump()`, `orphans()`, `referenced_files()`, `check()`, `finish()`. The bootstrap loads WordPress and the admin includes and aborts if `webp-uploads` is not loaded.
