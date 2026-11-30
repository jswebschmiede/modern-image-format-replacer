#!/usr/bin/env bash
#
# Runs a Playground test script with Modern Image Formats (webp-uploads) and this plugin active.
#
# Usage: tests/playground/run.sh <script.php> [--source=release|trunk] [--format=webp|avif] [--refresh] [-- <extra CLI options>]
#
#   --source   release: latest wordpress.org build (default), trunk: WordPress/performance trunk
#   --format   value of perflab_modern_image_format (default: webp; AVIF output is unreliable in Playground)
#   --refresh  download webp-uploads again
#
# Example: tests/playground/run.sh replace-strategies.php --format=webp

set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
cache="$here/.cache"

script=""
source="release"
format="webp"
refresh=0
extra=()

while [[ $# -gt 0 ]]; do
	case "$1" in
		--source=*) source="${1#*=}" ;;
		--format=*) format="${1#*=}" ;;
		--refresh) refresh=1 ;;
		--) shift; extra=("$@"); break ;;
		-*) echo "Unknown option: $1" >&2; exit 2 ;;
		*) script="$1" ;;
	esac
	shift
done

if [[ -z "$script" ]]; then
	sed -n '4,12p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
	exit 2
fi
script="$(basename "$script")"
if [[ ! -f "$here/$script" ]]; then
	echo "Not found: tests/playground/$script" >&2
	exit 2
fi

case "$source" in
	release)
		plugin_dir="$cache/release/webp-uploads"
		if [[ $refresh -eq 1 || ! -f "$plugin_dir/load.php" ]]; then
			rm -rf "$cache/release"
			mkdir -p "$cache/release"
			curl -fsSL -o "$cache/release/webp-uploads.zip" https://downloads.wordpress.org/plugin/webp-uploads.zip
			unzip -q "$cache/release/webp-uploads.zip" -d "$cache/release"
			rm "$cache/release/webp-uploads.zip"
		fi
		;;
	trunk)
		repo="$cache/trunk"
		plugin_dir="$repo/plugins/webp-uploads"
		if [[ $refresh -eq 1 || ! -f "$plugin_dir/load.php" ]]; then
			rm -rf "$repo"
			git clone --quiet --depth 1 --filter=blob:none --sparse https://github.com/WordPress/performance.git "$repo"
			git -C "$repo" sparse-checkout set plugins/webp-uploads
		fi
		;;
	*)
		echo "Unknown source: $source (use release or trunk)" >&2
		exit 2
		;;
esac

# The plugin directory name must equal the slug for --auto-mount.
cd "$root"
exec npx -y @wp-playground/cli@latest php \
	--auto-mount \
	--php=8.3 \
	--mount="$plugin_dir:/wordpress/wp-content/plugins/webp-uploads" \
	--mount="$here:/tests" \
	--blueprint="$here/blueprint.json" \
	--define-bool WP_DEBUG true \
	--define-bool WP_DEBUG_LOG true \
	--define MODERN_IMAGE_FORMAT_REPLACER_TEST_FORMAT "$format" \
	"${extra[@]}" \
	-- "/tests/$script"
