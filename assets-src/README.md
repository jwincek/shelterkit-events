# Listing artwork sources

`icon.svg` and `banner.svg` are the sources. The PNGs in `../.wordpress-org/`
are rendered from them — edit here, then re-render:

```sh
rsvg-convert -w 256  -h 256 icon.svg   -o ../.wordpress-org/icon-256x256.png
rsvg-convert -w 128  -h 128 icon.svg   -o ../.wordpress-org/icon-128x128.png
rsvg-convert -w 772  -h 250 banner.svg -o ../.wordpress-org/banner-772x250.png
rsvg-convert -w 1544 -h 500 banner.svg -o ../.wordpress-org/banner-1544x500.png
cp icon.svg ../.wordpress-org/icon.svg
```

Neither this directory nor `.wordpress-org/` ships to users — both are excluded
in `.distignore`, and the build's leak guard fails if either reaches the zip.
`.wordpress-org/` is synced to SVN `assets/`, which is a *sibling* of `trunk/`.

## The ShelterKit system

Shared with ShelterKit Pets and ShelterKit Donations, so the family reads as
one set. See either of those plugins' `assets-src/README.md` for the same table.

| Element | Value |
| --- | --- |
| Icon background | vertical `#17A398` → `#0B6E67`, `rx="56"` on 256 |
| Banner background | diagonal `#17A398` → `#0E7E76` → `#095B55` |
| Glyph | solid white, one shape |
| Badge | `#0B6E67` ring, `#FBBF3C` → `#EE9613` fill, white symbol, at (192,192) |
| Tagline | `#BFF0EA`, 19px |
| Pills | `#BFF0EA` at 95%, `#0B5F59` text, 30px tall, `rx="15"` |

Each plugin keeps the shell and changes the **glyph** and the **badge symbol**,
which stands for what that plugin distinctly does — Pets syncs, so two arrows;
Donations takes contributions, so a plus; Events runs on a schedule, so a clock.

## What was specific to this one

**The calendar is drawn as holes, not layers.** The header rule and the six
date cells are punched through a white rectangle with a mask, so the background
gradient itself shows in them. Drawing them in a flat teal instead leaves them
visibly banding against the gradient, because the gradient has moved on by the
time it reaches the middle of the glyph.

**The clock is a solid disc with the hands punched out**, not a stroked ring
with drawn hands. The badge is `r=46` on a 256 canvas, which is roughly 7px
across in a 40px WordPress.org search row — line work at that size disappears
entirely, so the mark has to be mass with holes in it. Rendered at 40px the
disc-and-holes version still reads as a clock; a ring-and-hands version tested
first read as a plain amber dot.

**The glyph is centred on x=102, not x=128**, for the same reason the Donations
heart is centred on 112: the badge needs genuinely clear space or it crops the
glyph into an unrecognisable shape.

The title is 56px, between Pets (15 characters at 58) and Donations (20 at 50).
Baselines and the pill row match both exactly, so the three line up when
stacked — which is worth re-checking after any edit:

```sh
magick ../../shelterkit-pets/.wordpress-org/banner-772x250.png \
       ../../shelterkit-donations/.wordpress-org/banner-772x250.png \
       ../.wordpress-org/banner-772x250.png -append /tmp/stacked.png
```
