#!/usr/bin/env bash
# Turn raw recordings into WhatsApp-safe videos and upload them to Bunny under whatsapp/.
#
# Usage: scripts/bunny-upload-whatsapp.sh [--no-upload] <video-or-folder> [more...]
#
# Each video becomes an MP4 that WhatsApp plays everywhere: 720x1280 (9:16, padded if the
# source is another shape), H.264 Main with no B-frames, AAC audio, +faststart, aimed at
# about 8 MB and never over 16 MB (Meta's limit). The file name gets a hash of its content
# (hi-im-deenu-1a2b3c4d.mp4): Bunny caches for 30 days, so a changed video always gets a
# new name. Copies are kept in scripts/whatsapp/video-out/ (gitignored).
#
# Needs: pip3 install --user imageio-ffmpeg (the same ffmpeg the gallery scripts use),
# and a local .env with BUNNY_STORAGE_HOST, BUNNY_STORAGE_ZONE, BUNNY_STORAGE_PASSWORD
# and BUNNY_CDN_HOST (as for scripts/bunny-upload-masterclass.sh).
# Paste the printed link into the template (Templates > Video link) or Settings.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/scripts/whatsapp/video-out"
TARGET_BYTES=$((8 * 1024 * 1024))     # aim
LIMIT_BYTES=$((16 * 1024 * 1024))     # Meta refuses anything bigger
AUDIO_KBPS=96

UPLOAD=1
if [ "${1:-}" = "--no-upload" ]; then
  UPLOAD=0
  shift
fi
[ $# -ge 1 ] || { echo "Usage: bunny-upload-whatsapp.sh [--no-upload] <video-or-folder> [more...]" >&2; exit 2; }

# imageio-ffmpeg's ffmpeg, from whichever Python has it (Homebrew's and the system's differ);
# else an ffmpeg on the PATH.
FFMPEG=""
for py in python3 /usr/bin/python3; do
  FFMPEG="$("$py" -c 'import imageio_ffmpeg; print(imageio_ffmpeg.get_ffmpeg_exe())' 2>/dev/null)" && break || FFMPEG=""
done
[ -n "$FFMPEG" ] || FFMPEG="$(command -v ffmpeg || true)"
[ -n "$FFMPEG" ] || { echo "ffmpeg not found. Run: pip3 install --user imageio-ffmpeg" >&2; exit 1; }

if [ "$UPLOAD" = 1 ]; then
  [ -f "$ROOT/.env" ] || { echo "No .env in $ROOT (see scripts/bunny-upload-masterclass.sh)." >&2; exit 1; }
  set -a && . "$ROOT/.env" && set +a
  : "${BUNNY_STORAGE_HOST:?missing in .env}" "${BUNNY_STORAGE_ZONE:?missing in .env}"
  : "${BUNNY_STORAGE_PASSWORD:?missing in .env}" "${BUNNY_CDN_HOST:?missing in .env}"
fi
mkdir -p "$OUT"

# Every video file named on the command line, or found in a named folder.
inputs=()
for arg in "$@"; do
  if [ -d "$arg" ]; then
    while IFS= read -r f; do inputs+=("$f"); done < <(find "$arg" -type f \( -iname '*.mp4' -o -iname '*.mov' -o -iname '*.m4v' -o -iname '*.mkv' -o -iname '*.webm' \) | sort)
  elif [ -f "$arg" ]; then
    inputs+=("$arg")
  else
    echo "Not found: $arg" >&2; exit 1
  fi
done
[ ${#inputs[@]} -ge 1 ] || { echo "No videos found." >&2; exit 1; }

# Seconds, from ffmpeg's own report (imageio-ffmpeg ships ffmpeg without ffprobe).
duration() {
  { "$FFMPEG" -hide_banner -i "$1" 2>&1 || true; } | sed -n 's/.*Duration: \([0-9]*\):\([0-9]*\):\([0-9.]*\).*/\1 \2 \3/p' | head -1 \
    | awk '{ printf "%d", $1 * 3600 + $2 * 60 + $3 + 0.999 }'
}

encode() { # in out video_kbps
  "$FFMPEG" -hide_banner -loglevel error -y -i "$1" \
    -vf "scale=720:1280:force_original_aspect_ratio=decrease,pad=720:1280:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1,fps=30" \
    -c:v libx264 -profile:v main -level 3.1 -pix_fmt yuv420p -bf 0 -preset slow \
    -b:v "${3}k" -maxrate "$(( $3 * 3 / 2 ))k" -bufsize "$(( $3 * 2 ))k" \
    -c:a aac -b:a "${AUDIO_KBPS}k" -ac 2 -ar 44100 \
    -map 0:v:0 -map '0:a:0?' -movflags +faststart "$2"
}

fail=0
for src in "${inputs[@]}"; do
  base="$(basename "$src")"
  slug="$(printf '%s' "${base%.*}" | tr '[:upper:]' '[:lower:]' | sed -e 's/[^a-z0-9]\{1,\}/-/g' -e 's/^-//' -e 's/-$//' | cut -c1-50)"
  [ -n "$slug" ] || slug="video"
  secs="$(duration "$src" || true)"
  [ "${secs:-0}" -gt 0 ] || { echo "FAIL: can't read the length of $base" >&2; fail=1; continue; }
  [ "$secs" -le 180 ] || echo "note: $base is ${secs}s long; the plan is 30 to 60 seconds." >&2

  # Video bitrate that lands near 8 MB for this length, between 600 and 2,500 kbps.
  kbps=$(( TARGET_BYTES * 8 / 1000 / secs - AUDIO_KBPS ))
  [ "$kbps" -le 2500 ] || kbps=2500
  [ "$kbps" -ge 600 ] || kbps=600
  tmp="$OUT/.$slug.tmp.mp4"
  encode "$src" "$tmp" "$kbps"
  size=$(wc -c < "$tmp" | tr -d ' ')
  # Over Meta's limit (a long clip): squeeze until it fits.
  while [ "$size" -gt "$LIMIT_BYTES" ] && [ "$kbps" -gt 250 ]; do
    kbps=$(( kbps * 3 / 4 ))
    encode "$src" "$tmp" "$kbps"
    size=$(wc -c < "$tmp" | tr -d ' ')
  done
  if [ "$size" -gt "$LIMIT_BYTES" ]; then
    echo "FAIL: $base is still over 16 MB; trim it." >&2; rm -f "$tmp"; fail=1; continue
  fi

  hash="$(shasum -a 256 "$tmp" | cut -c1-8)"
  name="$slug-$hash.mp4"
  mv -f "$tmp" "$OUT/$name"
  mb="$(awk -v b="$size" 'BEGIN { printf "%.1f", b / 1048576 }')"

  if [ "$UPLOAD" = 0 ]; then
    echo "made $OUT/$name (${mb} MB, ${secs}s, not uploaded)"
    continue
  fi
  code=$(curl -s -o /dev/null -w "%{http_code}" --upload-file "$OUT/$name" \
    -H "AccessKey: $BUNNY_STORAGE_PASSWORD" -H "Content-Type: video/mp4" \
    "https://$BUNNY_STORAGE_HOST/$BUNNY_STORAGE_ZONE/whatsapp/$name")
  if [ "$code" = "201" ]; then
    echo "ok   https://$BUNNY_CDN_HOST/whatsapp/$name  (${mb} MB, ${secs}s)"
  else
    echo "FAIL ($code): $name" >&2
    fail=1
  fi
done
exit $fail
