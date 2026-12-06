# Tufte Places

Places for photos and posts, for sites running a block theme like [Tufte Blocks](https://github.com/dhanson-wp/tufte-blocks).

I'm backfilling photo posts from team meetups and trips, and I want each photo to say where it was taken. My photos lose their GPS on the way into WordPress, and that's fine; I'd rather choose what a place is than have the camera decide, because the one place I never want pinned is my home. This plugin gives me a reusable place record, so every visit to the same spot adds up over time.

## What places are

A place is a term in a hierarchical `place` taxonomy on posts and attachments, so a city can hold the cafés and coworking spaces inside it. Places are public, have archives at `/place/{slug}/`, and show up in the REST API at `/wp/v2/places`.

Every place has a precision:

- **Exact** places have an address, a Google Maps link, and `lat` and `lng` coordinates, and they can link to a map.
- **General** places show only a name. This is my privacy rule: a general place never stores or outputs an address, map link, or coordinates. They're deleted when the place is saved, and blanked in REST responses as a second guard.

`tufte_places_get_place( $term_id )` returns a place as a plain array.

## Place search

Most of the time I just want to type a name and be done. The place screen has a "Find the place" box: type a name or address, press Enter or Search, and pick a result. Picking fills in the address and coordinates, and the name if it's still empty. Nothing's saved until you save the place.

- Results come from [OpenStreetMap's Nominatim](https://nominatim.org/), credited under the box. The address is the short version: street, town, then state and postcode.
- The search goes through the site, on a REST route (`GET /tufte-places/v1/search?q=…`) only people who can manage places can use. Your browser never talks to Nominatim.
- It follows Nominatim's usage policy: it searches when you ask, never as you type; it sends one request a second for the whole site; it names the plugin in its user agent and nothing about you or your site; and it caches each search for 15 minutes.
- The box hides with the other exact-only fields when a place is General, so a general place still never gets an address or coordinates.

## Map links

I never want to type coordinates, so an exact place can take a Google Maps link instead. Paste one into the "Google Maps link" field on the place screen, or send it as `meta.map_url` over REST, and saving fills in `lat` and `lng` from the link. If the link only has a search (`?q=Name,+Address`), it fills an empty address and leaves the coordinates blank.

- Share links from the Maps app (`maps.app.goo.gl`) are followed to the full link when the place is saved. The share link itself is what's kept. In my testing, a phone share link for a business or park leads to a search, so it fills the address but not the coordinates. Open the share link in a browser, where Google rewrites it to a place link with the pin, and save that link instead.
- The pin in a place link (`!3d…!4d…`) wins over the `@lat,lng` view center, which is only where the map was scrolled.
- Coordinates typed or sent in the same save win over the link, so photo GPS can still be exact.
- Saving the same link again doesn't touch the coordinates. Only a new link refills them.
- Only Google Maps links are accepted; anything else is dropped on the form and refused over REST.

The Places list has a Map column that links to each place's map, or says "Needs coordinates" for an exact place without them. The place line's Map link goes to the Google listing when there is one, and to OpenStreetMap otherwise. A general place never keeps a map link.

## Tagging photos

Tag a photo with a place in the Places field of the media modal. Tag a post the same way, or let the plugin do it for you: when a post uses tagged photos, the plugin adds those places to the post, and it removes them again when the photos go away. A place you added by hand that also comes from a photo is removed when that photo goes away, so add a place by hand only when no photo carries it.

## Finding a place from the editor

I don't want to leave a post to tag its photos, so the Place panel on image and gallery blocks has a search box. Search, and it lists your own places first; if the place isn't there yet, the "Search OpenStreetMap" button asks OpenStreetMap through the same route as the place screen, with the same limits.

- Picking one of your places adds it to the photo. Picking an OpenStreetMap result makes a new exact, top-level place with its name, address, and coordinates. If a place with that name already exists (in any case), it's reused as is, so a general place stays general.
- On a gallery block, a pick goes to every photo in the gallery. Select a single image inside the gallery to give just that photo a place.
- Picking only adds. The places already on the photos are listed above the search box, each with a Remove button.
- Anyone who can edit the photos can tag them with existing places, but only people who can manage places (editors and up) can make new ones.

The panel saves through `POST /tufte-places/v1/photo-place` (and `DELETE` to remove), which takes `attachments` and either a `place` ID or a `result` from the search route. Posts that use the photos update their places either way.

## Keep off the map

Each photo has a "keep off the map" flag, a checkbox in the media modal and a toggle in the block sidebar for image and gallery blocks. The flag is stored for a future map. It doesn't change the page yet; the place line still shows.

## Captions

The library caption shows under a photo, and it stays live, so editing it in the media library updates every post. A caption typed into the block overrides it and is left exactly as saved. A block caption that's identical to the library caption counts as none, so the live one keeps showing.

## The place line

Under an image or gallery whose photos have places, the plugin adds a line wrapped in a `tufte-places-group` div. Images inside a gallery get a caption but no line of their own.

Some apps, like the Jetpack app, can put a place on a post but not on its photos. When none of a post's photos have a place, the post's own places show under its first image or gallery instead. Once any photo in the post has a place, the photos win. A place tagged along with its own child (NYC with NoHo) folds into the child's locality, so the line reads NoHo, NYC once. The markup and class names are public API, so themes can style them:

- `tufte-places-group`: wrapper around the block and its line (it carries the block's alignment class).
- `tufte-places-line`: the line itself.
- `tufte-places-place`: one place.
- `tufte-places-pin`: the pin icon.
- `tufte-places-name`: the place name.
- `tufte-places-locality`: the city or region.
- `tufte-places-map`: the map link, for exact places with coordinates.
- `tufte-places-more`: the "More from here" link to the archive.
- `tufte-places-sep`: the separator between parts.

## Filters

- `tufte_places_map_url( $url, $place )` changes the map link. It defaults to the place's Google Maps link, or OpenStreetMap when there isn't one.
- `tufte_places_object_types( $types )` changes which post types can carry a place. It defaults to `post` and `attachment`.

## The archive

A place archive shows the place header, the posts there with pagination, and a grid of photos taken there. The plugin registers a block template named `taxonomy-place`. To override it, add `templates/taxonomy-place.html` to your theme (or edit the template in the Site Editor). The `tufte-places/place-header` and `tufte-places/photos` blocks hold the header and the grid.

## Requirements

I build and test it on WordPress 7.1 with PHP 8.3. There's no build step and no dependency on Tufte Blocks or Tufte Formats.

## Install

Copy this folder into `wp-content/plugins/tufte-places` and activate it. Activating flushes the rewrite rules, so `/place/{slug}/` works right away.

## Tests

The tests are plain PHP and run inside WordPress:

```
wp eval-file wp-content/plugins/tufte-places/tests/run.php
```

The runner prints one PASS or FAIL line per case and exits non-zero on a failure. The tests create real terms on the site and delete them when they finish.
