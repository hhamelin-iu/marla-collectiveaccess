# Introducing the ROM Collection catalog

*A working proof of concept for the Media Arts Research and Learning Arcade (MARLA),
Indiana University Indianapolis. December 2026.*

- Public catalog: <https://marla.lore-club.org/>
- Staff catalog: <https://marla-cms.lore-club.org/> (lab staff only)

## Why

Until now, the lab's collection lived in spreadsheets: `Catalog.xlsx`, `Accessions.xlsx`,
`Equipment.xlsx` and a ROM index. They worked as lists, but a list can't hold the shape of
a game collection:

- Three copies of the same game (one Japanese, two US) were squeezed into one row or
  repeated by hand.
- A cartridge, its box, its manual and its registration card had no way to belong together.
- "Multi-Platform" hid both what the lab owns and what the game originally came out on.
- Shelf codes and condition notes drifted out of step with typos.
- Nobody outside the lab could see what MARLA holds.

## What it does today

**For a visitor in the arcade, on a phone.** Search a title and the page answers three
questions at the top: *Is it playable here? Which shelf is it on? Which platform is the
lab's copy?* Browse cards mark the platforms the lab holds a copy on, so "what MARLA has"
and "what the game came out on" are never confused.

**For students and researchers.** Browse 1,048 games and other works by platform, developer,
publisher, decade or region, with cover art, release dates and credits, linked out to IGDB,
Wikidata and MobyGames.

**For lab staff.** An intake screen: type a title, pick the match from IGDB, and the game's
details fill themselves in; then record the copy's platform, lot, shelf and condition. A
box of donations can also go in as one spreadsheet (CSV) batch. Every physical item gets an
accession number (year.lot.item), and its parts (box, manual, disc 2) are linked to it.

## The collection in numbers

As of 3 December 2026:

| | |
| --- | --- |
| Works (games, compilations, publications) | 1,048 |
| Physical artifacts | 1,315 |
| Component parts linked to them (boxes, manuals, discs...) | 178, across 54 artifacts |
| Works the lab holds at least one copy of | 1,019 |
| Works with cover art | 831 |
| Works linked to IGDB / Wikidata | 822 / 675 |
| Platforms the lab holds items for | 48, from the Magnavox Odyssey 300 to the Nintendo Switch |
| Games released | 1976 (Sea Wolf) to 2025 |
| Artifacts recorded on the arcade floor (IT 420) | 150 |

## How it's built

**On established software.** The catalog is [CollectiveAccess](https://collectiveaccess.org/),
free, open-source collections software used by museums and archives. There is no licence
fee, and nothing about the lab's data is locked into a custom system.

**Small, separable additions.** MARLA's own work sits in three modules: the public look
(in IU's Rivet design system), the staff intake screen, and some styling for the staff
side. Take them away and you have a standard CollectiveAccess install with all the same
data.

**One idea at its centre.** A *Work* is the game itself: its English title, every platform
it was released on, its credits and cover art. An *Artifact* is one physical thing on the
lab's shelf: its own regional title, platform, accession number, shelf and condition.
One Work, many Artifacts. That single distinction is what the spreadsheets were missing.

**Staff knowledge comes first.** Details pulled from IGDB, Wikidata and MobyGames fill gaps,
but anything a staff member entered by hand is never overwritten by an automatic update.

**Hosted at MARLA.** The catalog runs on a Raspberry Pi 4 (8 GB) in the Backrooms back
office. A Cloudflare tunnel publishes it to the web, so no ports are opened on the lab's
network. The whole catalog fits comfortably: about 2.3 GB of images and a 460 MB database.

**Rebuildable and backed up.** Everything needed to recreate the system lives in one
repository plus a backup. In December 2026 it was rebuilt from scratch and produced pages
identical to the running site. The database and images are backed up nightly, a restore
is tested every month, and copies are kept off the Pi.

**Open to everyone, careful with details.** The public site aims for WCAG 2.2 AA, the
standard IU expects for public web pages. It passes automated accessibility checks and
works on a phone and with a keyboard. Condition grades, serial numbers and donor details
are staff-only. The staff site sits behind a second sign-in in front of the login.

## What's next

- **Shelves.** 185 of the 1,315 artifacts have a shelf recorded. A shelf-by-shelf pass
  would make "which shelf is it on?" answerable for the whole collection, and the
  catalog can already list everything assigned to a given shelf to check against.
- **Staff accounts.** Give each staff member their own login, so the change history shows
  who catalogued what.
- **Labels on the shelf.** Print a QR code for each item that opens its catalog page, so a
  visitor can scan a cartridge and see what it is.
- **Photos of the lab's own copies,** alongside the publisher cover art.

## Demo path

1. **Home page, on a phone:** what the collection is, its size, a search box.
2. **Search "Secret of Mana":** *Playable here in the arcade (IT 420)*, the shelf, and the
   lab's copy on Super Nintendo.
3. **Browse Works and filter by "In the lab on: GameCube":** the ticked icon marks the
   lab's platform among everything the game came out on.
4. **Quake III: Gold:** seven identical copies shown as one entry with their accession
   numbers.
5. **Oculus Quest:** one artifact with its seven parts (headset, controllers, manuals, box),
   each with its own accession number.
6. **Staff side:** accession a new item through the intake screen with an IGDB lookup.
