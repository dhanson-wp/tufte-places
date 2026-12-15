=== Tufte Places ===
Tags: places, photos, location, block theme
Stable tag: 0.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Places for photos and posts, shown as a line under images and galleries.

== Description ==

The full description, tests, and deploy notes live in README.md.

== Changelog ==

= 0.5.0 =
* Give a photo a place without leaving the post. The Place panel on image and gallery blocks has a search box that finds your own places first, then searches OpenStreetMap when you ask.
* Picking an OpenStreetMap result makes a new exact place with its address and coordinates, or reuses the place you already have with that name, without changing it.
* Picking a place on a gallery adds it to every photo in it, and the places already on the photos show with a Remove button. Posts using those photos update either way.

= 0.4.0 =
* Find a place by name or address right on the place screen. Pick a result from OpenStreetMap and it fills in the address and coordinates, plus the name if it's empty, so there's no trip to Google Maps for the exact spot.
* The search runs through the site for people who can manage places, searches only when asked, and keeps to one request a second, as OpenStreetMap asks.

= 0.3.0 =
* Places you set on a post now show under its first photo or gallery when the photos themselves don't have a place. That's how posts from the Jetpack app get their place line.
* A place tagged with its own parent, like NoHo and NYC, shows once as "NoHo, NYC" instead of twice.

= 0.2.0 =
* A place can be made from a Google Maps link. Paste one on the place screen, or send it over REST, and saving fills in the coordinates; a link that's only a search fills in an empty address instead.
* Share links from the Maps app work too. They're followed to the full link when the place is saved, and the share link is what's kept.
* The Places list has a Map column that links to each place's map, or says "Needs coordinates" for an exact place without them.
* The Map link under a photo goes to the place's Google listing when it has one, and to OpenStreetMap otherwise. General places never keep a map link.
* The `wp tufte-places sync` command is gone. Saving a post already keeps its places in step with its photos.

= 0.1.0 =
* First release: the place taxonomy with exact and general precision, places on photos in the media modal, the place line under images and galleries, places synced from photos to posts, and place archives.
