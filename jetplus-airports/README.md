# JetPlus Airports (WordPress plugin) – MVP

This plugin publishes one search-friendly page per airport, built from free open data. Each page also shows JetPlus's own service notes and a lead form.

- **Data:** [OurAirports](https://ourairports.com/data/) (public domain): airports, runways and radio frequencies, synced daily. Time zones come from [airportsdata](https://github.com/mborsetti/airportsdata) (MIT).
- **Live:** METAR/TAF from the [NOAA Aviation Weather Center API](https://aviationweather.gov/data/api/) (free, no key), plus a Wikipedia summary. Both are cached.
- **Cost:** no data fees. Pages are virtual (no posts are created), and the data lives in four custom tables.

## What you get

| Feature | Details |
|---|---|
| Airport pages | `/airport/dubai-international-airport-omdb/`. `/airport/dxb/` and `/airport/omdb/` redirect there (301). |
| Content | Codes, type, location, local time, elevation, coordinates, time zone, longest runway, runway table with an indicative "suitable for" label, frequencies, live METAR/TAF, OpenStreetMap map, Wikipedia summary, nearby airports (NM), lead form, sources and disclaimer |
| JetPlus content | For any airport, staff can add services, ground handling, FBO/agents, slots/PPR/permits, fuel, customs, hours, a hero image and a custom description, and mark it **Featured** or **noindex**. The sync never overwrites these. |
| Directory | `/airport/` with live search (autocomplete) and the list of featured airports |
| SEO | Title, meta description, canonical, Open Graph, `schema.org/Airport` JSON-LD, and a core XML sitemap (`/wp-sitemap-airports-1.xml`). Works with Yoast SEO and Rank Math (title, description, canonical and robots filters). Thin pages are `noindex`: by default only large and medium airports, airports with a runway of 4,000 ft or more, and featured airports are indexed (about 11,000 pages). |
| Leads | Built-in form → saved under **Airports → Leads** and emailed. Honeypot + rate limit. Can be swapped for a Contact Form 7, WPForms or similar shortcode. |
| REST API | `GET /wp-json/jetplus/v1/airports?search=dubai` and `GET /wp-json/jetplus/v1/airports/OMDB` |
| Shortcodes | `[jetplus_airport code="OMDB" show="facts,runways,weather,map"]`, `[jetplus_airport_weather code="EGLL"]`, `[jetplus_airport_search]`, `[jetplus_featured_airports limit="24"]` |
| WP-CLI | `wp jetplus-airports sync`, `wp jetplus-airports stats`, `wp jetplus-airports get DXB` |
| Themes | Classic and block themes (tested with Twenty Twenty-Five and a classic theme). Templates can be overridden in `your-theme/jetplus-airports/`. |

## Install

1. Copy the `jetplus-airports` folder to `wp-content/plugins/` (or zip it and upload it under Plugins → Add New → Upload).
2. Activate it. Then go to **Airports → Data sync → Sync now**, or run `wp jetplus-airports sync`. The first import takes about 5–60 seconds depending on the host.
3. Go to **Settings → Permalinks** and save once if `/airport/...` returns a 404.
4. In **Airports → Settings**, set the brand name and the lead email, and review which airport types to import and index.
5. Under **Airports → All airports**, add JetPlus content and mark your key airports as **Featured**.

Requirements: WordPress 6.4+, PHP 7.4+ (tested on PHP 8.0.30 and 8.3; PHPCompatibility scan clean for 7.4 and newer), MySQL 5.7+/MariaDB 10.3+. The database grows by about 40 MB with the default import types.

## Sync details

- A WP-Cron job runs daily at 03:17 site time. On low-traffic sites, set up a real cron job: `wp cron event run --due-now` or `wp jetplus-airports sync`.
- Each sync downloads the CSVs, stream-parses them, upserts in batches of 500 rows, then deletes rows that are no longer in the source.
- If the airport file looks incomplete (fewer than 100 rows), the sync stops before deleting anything.
- Your overrides are keyed by the OurAirports airport ID. They are kept even if an airport is temporarily excluded.
- Wrong imported data (runway length, coordinates…)? Fix it on OurAirports; the edit screen links there. The correction flows back in the next daily sync.

## Hooks

| Hook | Use |
|---|---|
| `jp_airports_sections` (filter) | Reorder, remove or add page sections: `[ 'header' => callable, ... ]` |
| `jp_airports_airport` (filter) | Modify the airport object after loading |
| `jp_airports_json_ld` (filter) | Extend the structured data |
| `jp_airports_rest_airport` (filter) | Extend the REST response |
| `jp_airports_lead_services` (filter) | Edit the service options in the lead form |
| `jp_airports_lead_created` (action) | Push leads to a CRM: `( $post_id, $fields, $airport )` |
| `jp_airports_after_sync` (action) | Notify or clear caches after a sync: `( $stats )` |
| `jp_airports_override_saved` (action) | Purge the page cache for an airport |
| `jp_airports_edit_capability` (filter) | Who may edit airport content (default `edit_others_posts`) |

## Notes and limits

- **Page cache:** airport pages are cache-friendly. Weather is fetched server-side and cached for 20 minutes, so with full-page caching it can be up to the cache lifetime old. The lead form only checks the nonce for logged-in users, so it keeps working on cached pages.
- **Yoast/Rank Math sitemaps** replace the core sitemap, so the airport sitemap is not added to them automatically. Either keep core sitemaps for airports, or submit `/wp-sitemap-airports-1.xml` in Search Console directly.
- The weather, map and Wikipedia sections need outbound HTTPS from the server to `aviationweather.gov`, `*.wikipedia.org` and `www.openstreetmap.org`. If a call fails, the section is simply left out.
- **Not for navigation.** Every page shows a disclaimer and the data sources.

## Next steps (phase 2)

- Gutenberg blocks wrapping the shortcodes.
- Yoast/Rank Math sitemap integration.
- Country and region landing pages (`/airport/country/ae/`).
- Flight schedules (AeroDataBox) and an FBO directory.
- CRM webhook for leads.
