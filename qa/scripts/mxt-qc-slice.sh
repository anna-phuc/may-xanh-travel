#!/usr/bin/env bash
# Cắt ảnh dài thành các lát để xem: bash scripts/mxt-qc-slice.sh <ảnh.png> <thư-mục-ra> [cao-lát]
# sips -c <cao> <rộng> --cropOffset <y> <x>
set -u
IMG="$1"; OUT="$2"; STEP="${3:-1300}"
mkdir -p "$OUT"
W=$(sips -g pixelWidth "$IMG" | awk '/pixelWidth/{print $2}')
H=$(sips -g pixelHeight "$IMG" | awk '/pixelHeight/{print $2}')
BASE=$(basename "$IMG" .png)
i=0; y=0
while [ "$y" -lt "$H" ]; do
  h=$STEP; [ $((y+h)) -gt "$H" ] && h=$((H-y))
  sips -c "$h" "$W" --cropOffset "$y" 0 "$IMG" --out "$OUT/${BASE}-s${i}.png" >/dev/null 2>&1
  i=$((i+1)); y=$((y+STEP))
done
echo "$BASE: ${W}x${H} -> $i lát"
