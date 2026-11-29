#!/bin/sh
# Downloads the astrometry.net index files the plate solving needs, see README-tudomany.md.
#   science/download-index.sh /srv/astrometry-index          the default set, ~9.5 GB: fields from ~10′ to ~19°
#   science/download-index.sh /srv/astrometry-index 5201     a series more (5201: ~10 GB, for fields of ~5′)
# Already downloaded files are skipped, a broken download is continued, so it can be run again any time.
#
# 4100: Tycho-2, the scales 4107-4119 (fields wider than ~1°, 0.4 GB)
# 5200 LITE: Tycho-2 + Gaia DR2 in 48 parts per scale; 5206: ~0.3 GB, 5205: 0.6, 5204: 1.2, 5203: 2.4, 5202: ~5
set -e

dir="${1:?usage: $0 <directory> [series...]}"
shift
series="${*:-4107 4108 4109 4110 4111 4112 4113 4114 4115 4116 4117 4118 4119 5206 5205 5204 5203 5202}"

mkdir -p "$dir"
cd "$dir"

get() {
    if [ -f "$1" ] && [ ! -f "$1.part" ]; then
        return
    fi
    echo "$1"
    touch "$1.part"
    curl -fsSL -C - -o "$1" "$2/$1"
    rm "$1.part"
}

for s in $series; do
    case "$s" in
        41*)
            get "index-$s.fits" https://data.astrometry.net/4100
            ;;
        52*)
            for p in $(seq -w 0 47); do
                get "index-$s-$p.fits" https://portal.nersc.gov/project/cosmo/temp/dstn/index-5200/LITE
            done
            ;;
        *)
            echo "unknown series $s" >&2
            exit 1
            ;;
    esac
done

du -sh .
