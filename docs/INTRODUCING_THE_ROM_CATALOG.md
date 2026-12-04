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

**For students and researchers.** Browse 951 video games, plus books, tabletop games, film and audio, by platform, developer,
publisher, decade or region, with cover art, release dates and credits, linked out to IGDB,
Wikidata and MobyGames.

**For lab staff.** An intake screen: type a title, pick the match from IGDB, and the game's
details fill themselves in; then record the copy's platform, lot, shelf and condition. A
box of donations can also go in as one spreadsheet (CSV) batch. Every physical item gets an
accession number (year.lot.item), and its parts (box, manual, disc 2) are linked to it.
Beside every record sits an **IP Justification** check (below), so staff can see at a
glance whether the lab holds the originals behind what the arcade plays.

## Keeping the arcade grounded in the collection

Much of what visitors play in the arcade runs from preservation copies: ROMs on flash
cartridges and kiosk machines, so that fragile original cartridges and discs can stay on the
shelf. The principle the lab works to is simple: **every game the arcade plays should be
backed by an original copy the lab physically owns.** The IP Justification engine is how
the catalog keeps that principle checkable, rather than something staff have to remember.

For every game, it works out how many complete, playable original copies the lab holds,
platform by platform:

- **Only the parts that carry the game count.** A cartridge or disc counts; a box, manual
  or registration card doesn't. An item and its parts are never counted twice.
- **Copies count for their own platform.** A Switch cartridge backs the Switch version, not
  the PC one.
- **Multi-disc games must be complete.** A four-disc PC game is one copy, not four. Discs
  pool across donations: three copies of disc 1 and two of disc 2 make two playable copies,
  and the panel flags the spare disc. Named discs (such as *Resident Evil 2*'s "Leon" and
  "Claire" discs) are matched by name.
- **Compilations count.** A game held only inside a compilation or bundle is credited to
  that game. So are games built into a console: the Super NES Classic's System part carries
  its 21 games the same way a compilation disc does, so each counts as a Super Nintendo copy.
  Early dedicated consoles such as the Coleco Telstar and Magnavox Odyssey 300 carry their
  built-in game the same way.
- **Every station keeps a list of what's on it.** Each flash cart, kiosk, console or
  headset in the arcade is catalogued, and its record lists the games installed on it and
  where. Each install needs its own complete copy on that platform. One that doesn't have
  one is flagged in red, on the game and on the station, so it can be backed by a purchase
  or donation, or taken off.
- **Two strengths of evidence.** When the lab dumps its own cartridge (the lab uses a Sanni
  OSCR cartridge reader), the dump's checksum is recorded. If the file on the station has
  the same checksum, it is an exact match: *this* cartridge is *that* file. Otherwise the
  install is matched by title.

Staff see this as a small panel next to each record in the staff catalog: copies by
platform, the stations the game is on, the parts it counted, and any problems. A station's
record shows the same from the other side: everything installed on it, each backed or not.
It is deliberately staff-only. Checksums and file paths never appear on the public site.

The point is not legal paperwork for its own sake. It lets MARLA say with confidence, and
show anyone who asks, that the arcade is a playable extension of a real collection on its
shelves.

## The collection in numbers

As of 3 December 2026:

| | |
| --- | --- |
| Playable Works (video games, compilations, tabletop games, books, film and audio) | 972 |
| Hardware & Merchandise models (consoles, accessories, merchandise) | 78 |
| Physical artifacts | 1,315 |
| Component parts linked to them (boxes, manuals, discs...) | 186, across 62 artifacts |
| Playable Works with cover art | 825 |
| Playable Works linked to IGDB / Wikidata | 792 / 663 |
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

The same idea covers more than games. A book, a film or a soundtrack is a Work too, and so
is a product model: "Nintendo GameCube Controller" is one Work, and the lab's Platinum and
Spice Orange controllers are two Artifacts of it. So the catalog can answer "how many of
this model do we have?" as easily as "how many copies of this game?". Content is listed as
*Playable Works*; consoles, accessories and merchandise have their own *Hardware &
Merchandise* section. The approach follows established standards: the FRBR / IFLA LRM model
used by libraries (and by the University of Washington's video game metadata schema) for
content, and the CIDOC CRM museum standard's product types for manufactured models.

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
- **Sign in with IU accounts.** The aim is to connect the staff side to IU's single
  sign-on, so staff log in with the IU username they already have, nobody manages separate
  passwords, access ends automatically when someone leaves the lab, and the change history
  shows who catalogued what.
- **Catalogue the arcade's stations.** Add each flash cart and kiosk and list the games on
  it, and record checksums as cartridges are dumped, so the IP Justification check covers
  everything the arcade plays and more matches are exact rather than by title.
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
7. **The IP Justification panel** on a game's staff record: copies by platform, and which
   arcade stations it is installed on. Black & White 2 shows one complete copy of a
   four-disc set, not four.
