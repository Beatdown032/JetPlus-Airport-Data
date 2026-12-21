# Airport Data Research: Competitor Analysis, Free Sources and WordPress Plan

_Prepared for JetPlus, 21 Dec 2026_

## Summary

- **JetMate gets its airport data from OurAirports**, most likely from an older public-domain export of it (or a GitHub mirror such as `mwgg/Airports`). The coordinates, elevation and city names on their pages match those files exactly, including odd rounding and values OurAirports has since changed. The prose on each page looks templated or machine-written and contains visible copy-paste errors.
- **OurAirports does the same job for free.** It has about 86,600 records (49,300 open airports and strips) plus runways, radio frequencies and navaids. It is public domain, updated daily and published on GitHub. This should be the core of the JetPlus database.
- **Free extras:** live METAR/TAF weather from aviationweather.gov (free, no API key), and descriptions, photos and passenger counts from Wikidata/Wikipedia. JetPlus's own handling, FBO, fuel, customs and slot details are the part that sets you apart, and no free dataset has them.
- **WordPress approach:** build a custom plugin. It should import the OurAirports CSVs into custom database tables on a daily WP-Cron job, create one SEO page per airport through a virtual route (not 80,000 posts), let staff add their own notes on top of the imported data, and fetch weather live with a short cache.
- **Cost:** $0 in data fees to launch. The only real cost is hosting that can hold about 100k rows (a $10–30/month VPS or managed WordPress plan). Paid feeds such as AC-U-KWIK or Boeing/Jeppesen only make sense later, when you need verified operational data (FBO contacts, slot/PPR rules, fuel suppliers) and have the leads to pay for it.

---

## 1. Competitor research: JetMate (jetmate.aero)

### Access note
The research environment could not reach `jetmate.aero` directly (the domain is outside its network allowlist). The analysis below uses the text search engines have indexed from JetMate's pages, compared with the raw open datasets, which were downloaded and checked line by line. Before relying on these findings, open a page in a browser and confirm the technical clues in section 1.4 (WordPress paths, schema markup).

### 1.1 What their airport page shows
From the indexed Dubai page (`/airport/dubai-international-airport/`):

| Field | Value shown |
|---|---|
| ICAO / IATA | OMDB · DXB |
| Latitude | 25.25279999 |
| Longitude | 55.36439896 |
| Altitude (ft) | 62 |
| Text | Description of DXB as a global hub for commercial, private and VIP traffic, with strict slot coordination |

Other indexed pages cover very small strips, for example *P & R Airport* (Cedar Creek, 1,100 ft), *Depue Airport* (Lenwood, 2,313 ft), *Stanwix Heights Airport* (Rome NY, 610 ft), *Rosapata Airport* (Bolivia, 12,240 ft) and *Fortmeyer Airport* (Goodland KS, 3,650 ft). That means they bulk-imported a whole global dataset, not a hand-picked list of business-aviation airports.

### 1.2 Where the data comes from
I compared their values with the main open datasets:

| Evidence | OurAirports (current) | OurAirports-derived `mwgg/Airports` | OpenFlights `airports.dat` | JetMate |
|---|---|---|---|---|
| OMDB latitude/longitude | 25.24979, 55.370992 (corrected since) | **25.2527999878, 55.3643989563** | **25.2527999878, 55.3643989563** | **25.25279999, 55.36439896** |
| OMDB elevation | 62 | 34 | 62 | **62** |
| Has tiny US strips (P & R, Depue…) | yes | yes | **no** (only about 7,700 airports) | yes |
| Depue Airport city | "Barstow" (now; "Lenwood" is a keyword) | **"Lenwood"** | not present | **"Lenwood"** |
| Fortmeyer Airport | now marked **closed** | listed (5KS2) | not present | listed |

**Conclusion:** JetMate's data matches an **older OurAirports `airports.csv` snapshot**: the old float coordinates, elevation 62, city "Lenwood", and Fortmeyer still listed as open. The source could also be a tool built on that snapshot. OpenFlights is ruled out because it lacks the small strips. `mwgg/Airports` is ruled out as the only source because its OMDB elevation differs. The data does not appear to be refreshed: values OurAirports has corrected are still old on their site.

Other quality problems found in indexed pages:
- Some pages name **a different airport** in the services text. The Los Maitenes, Yapacani and Rosapata pages mention "Casas Viejas", "RAF Molesworth" and "Salinas". This is a sign of templated or AI-generated text produced in bulk.
- The Matatiele page shows **the same value for latitude and longitude**. A related `/location/9178/` page for the UAE shows longitude 25.25 and the code **"JFK - JFKS"** for Dubai. These look like template field-mapping bugs.
- AC-U-KWIK lists **JetMate Aviation as an FBO/handler at OMDB**. Their operational content (handling, permits) probably comes from their own operations, not a data feed.

### 1.3 How they collect, manage and display it (inferred)
1. **Collect:** a one-time (or rare) import of OurAirports `airports.csv`. There is no sign of runway or frequency data on the indexed pages.
2. **Manage:** one CMS post per airport with slug `/airport/<airport-name-slug>/`, plus `/location/<id>/` country/region pages and `/articles/` for SEO content. The page titles follow `"<Name> - JetMate Aviation"`, the default title format of WordPress/Yoast (likely, not confirmed).
3. **Display:** a fixed set of fields (codes, latitude/longitude, altitude), plus generated text that mentions handling and charter services, with internal links to their service pages. The goal is clearly **SEO long-tail traffic** (tens of thousands of indexable pages) rather than operational accuracy.

### 1.4 What to verify in a browser (5 minutes)
View the page source of the Dubai page and look for:
- `/wp-content/plugins/<name>/` and `/wp-content/themes/<name>/`, which would confirm WordPress and show the plugin used (for example Elementor, JetEngine, ACF or WP All Import).
- `application/ld+json`, which would show schema markup such as `Airport` or `Place`.
- `/sitemap_index.xml` or `/airport-sitemap.xml` (Yoast/RankMath), which would show the page count.
- Map embeds (Google Maps, Leaflet/OpenStreetMap, Mapbox).

### 1.5 Opportunity for JetPlus
JetMate's pages are thin: coordinates and altitude only, with errors. JetPlus can do better at no data cost by adding **runways (length, width, surface, lighting), frequencies, live METAR/TAF, local time, a map, nearby airports, Wikipedia summaries and photos, and JetPlus's own handling notes**. Use **current, daily-refreshed** data so you don't repeat their stale-data problem.

---

## 2. Free data sources

### Core airport data
| Source | What you get | Format / access | License | Updated |
|---|---|---|---|---|
| **OurAirports** – [ourairports.com/data](https://ourairports.com/data/) · GitHub [davidmegginson/ourairports-data](https://github.com/davidmegginson/ourairports-data) | 86,585 records (42,778 small, 4,116 medium, 1,169 large airports, 23,390 heliports, 13,789 closed…); 10,772 with ICAO and 9,052 with IATA codes; **49,955 runways**; **30,425 frequencies**; navaids; countries; regions; Wikipedia and homepage links | CSV bulk download (direct links like `https://davidmegginson.github.io/ourairports-data/airports.csv`) | **Public domain** (Unlicense) – no attribution required (credit it anyway) | **Daily** |
| **OpenFlights** – [openflights.org/data](https://openflights.org/data.php) · [jpatokal/openflights](https://github.com/jpatokal/openflights) | About 7,700 airports with timezone and DST, plus airlines and routes | `.dat` CSV | **ODbL** (attribution + share-alike on the database) | Rarely; routes are old |
| **mwgg/Airports** – [github.com/mwgg/Airports](https://github.com/mwgg/Airports) | About 29,300 airports keyed by ICAO with **IANA timezone**, state, city | Single JSON | MIT | Occasional |
| **airportsdata** – [mborsetti/airportsdata](https://github.com/mborsetti/airportsdata) | About 28,400 airports with timezone, plus FAA LID | CSV + Python package | MIT (includes mwgg data) | Frequent |
| **datasets/airport-codes** – [github.com/datasets/airport-codes](https://github.com/datasets/airport-codes) | OurAirports airports in clean CSV/JSON | CSV/JSON + Datahub API | ODC-PDDL | Daily (auto) |
| **Wikidata** – [query.wikidata.org](https://query.wikidata.org/) | Descriptions, operator, passenger numbers, images (Commons), official sites, multilingual names | SPARQL / REST | **CC0** (images: per-file Commons license) | Continuous |
| **Wikipedia REST** – `https://en.wikipedia.org/api/rest_v1/page/summary/<title>` | Short summary + lead image (OurAirports gives the link) | JSON | CC BY-SA (attribution required) | Continuous |
| **OpenStreetMap** – Overpass API | Terminal and FBO building outlines, aprons, map tiles | Overpass / tiles | ODbL (attribution) | Continuous |
| **FAA NASR** – [faa.gov/air_traffic/flight_info/aeronav/aero_data/NASR_Subscription](https://www.faa.gov/air_traffic/flight_info/aeronav/aero_data/NASR_Subscription/) | Official US data: runways, FBOs, fuel types, attendance hours | CSV/ZIP | US public domain | 28-day AIRAC cycle |
| **openAIP** – [openaip.net](https://www.openaip.net) · [github.com/openAIP](https://github.com/openAIP) | Airports, runways, frequencies, airspaces; strong in Europe | REST API (free key) | **Unclear for commercial use.** A third party describes it as CC BY-NC 4.0; openaip.net says it can ship inside paid apps but must not be resold as data. **Get written confirmation before use.** | Community, continuous |

### Live and enrichment APIs
| API | Use | Free tier | Notes |
|---|---|---|---|
| **aviationweather.gov Data API** – [docs](https://aviationweather.gov/data/api/) · [OpenAPI spec](https://aviationweather.gov/data/api/swagger.yaml) | METAR, TAF, PIREP, station info for any ICAO, e.g. `https://aviationweather.gov/api/data/metar?ids=OMDB&format=json` | **Free, no key** (US government) | Respect rate limits: cache 10–30 min per airport |
| **API Ninjas Airports** – [api-ninjas.com/api/airports](https://api-ninjas.com/api/airports) | Lookup by ICAO/IATA/name | Free key; some endpoints premium | Built on the same open data; not needed if you self-host |
| **AeroDataBox** (RapidAPI / API.market) | Airport info, **flight schedules, delays**, runway lists | About 400–600 units/month free, paid from about $5–150/month | Good later for live departures and arrivals boards |
| **SkyLink API** (RapidAPI) | Airport + runways + frequencies | About 1,000 requests/month free | Convenience wrapper |
| **Aviationstack** – [aviationstack.com](https://aviationstack.com/product) | Flights, airports | 100 requests/month, **non-commercial only** | Avoid for production |
| **ICAO API Data Service** – [icao.int](https://www.icao.int/Aviation-API-Data-Service) | Official ICAO data sets | 100 free calls, then paid | Official, but costly at scale |
| **airportdb.io** | API over OurAirports, with runways and frequencies (recommended by `epranka/airports-db`) | Free token (not verified) | Only useful if you don't want to self-host |

---

## 3. GitHub repositories

Stars and licenses were read from the GitHub API on 21 Dec 2026.

| Repository | ★ | License | Last push | What it's good for |
|---|---|---|---|---|
| [davidmegginson/ourairports-data](https://github.com/davidmegginson/ourairports-data) | 545 | Unlicense (public domain) | 2026-12-21 | **Primary source.** Daily CSVs: airports, runways, frequencies, navaids, countries, regions |
| [jpatokal/openflights](https://github.com/jpatokal/openflights) | 1,690 | AGPL code / ODbL data | 2026-12-03 | Timezone/DST per airport, airline routes (old) |
| [mwgg/Airports](https://github.com/mwgg/Airports) | 814 | MIT | 2026-10-01 | 29k airports JSON with IANA timezone, a simple join to add timezones |
| [mborsetti/airportsdata](https://github.com/mborsetti/airportsdata) | 177 | MIT | 2026-12-19 | Maintained CSV with timezone + LID; frequent updates |
| [datasets/airport-codes](https://github.com/datasets/airport-codes) | 385 | ODC-PDDL | 2026-12-21 | Auto-refreshed clean CSV/JSON of OurAirports |
| [lxndrblz/Airports](https://github.com/lxndrblz/Airports) | 248 | CC BY-SA 4.0 | 2026-10-28 | IATA-centred list with city codes and timezones (share-alike) |
| [ip2location/ip2location-iata-icao](https://github.com/ip2location/ip2location-iata-icao) | 275 | see README (CC BY-SA) | 2026-10-27 | IATA↔ICAO cross-reference with region names |
| [aashishvanand/airport-data-js](https://github.com/aashishvanand/airport-data-js) | 24 | CC BY 4.0 | 2026-12-20 | JS library: search by code/city, distances, nearby airports (useful for front-end search) |
| [timrogers/iata-code-decoder-api](https://github.com/timrogers/iata-code-decoder-api) | 31 | MIT | 2026-12-21 | Example Node/Express API over airport codes; reference design |
| [cyanheads/ourairports-mcp-server](https://github.com/cyanheads/ourairports-mcp-server) | 2 | Apache-2.0 | 2026-12-03 | Code-lookup, search and **nearest-airport** logic over OurAirports; useful to copy for "nearby airports" |
| [shanet/pirep](https://github.com/shanet/pirep) | 23 | AGPL-3.0 | 2026-12-12 | Collaborative US airport wiki (FAA data + user edits): a good **model** for layering your own notes over imported data |
| [Jonty/airline-route-data](https://github.com/Jonty/airline-route-data) | 125 | see repo | 2026-09-25 | Airport → routes JSON (for "airlines serving this airport") |
| [python-metar/python-metar](https://github.com/python-metar/python-metar) | 310 | BSD-style | 2026-12-09 | METAR decoding reference (PHP port is straightforward) |
| [openAIP/openaip](https://github.com/openAIP/openaip) | 79 | – | 2026-10-20 | openAIP issue tracker and docs (check the license before use) |
| [epranka/airports-db](https://github.com/epranka/airports-db) | 24 | – | 2023-03-04 | **Deprecated**; GitHub-hosted per-ICAO JSON. Reference only |

**WordPress-specific:** searching GitHub for airport-data WordPress plugins finds only taxi/transfer booking plugins and an old METAR widget (`wp-plugins/metar`, last updated 2015). **There is no maintained WordPress plugin for airport data**, so a custom plugin is the right choice.

---

## 4. Comparison

Scores are 1–5 (5 = best for JetPlus's use).

| Source | Coverage | Accuracy | Update frequency | API | License fit (commercial site) | Cost | Overall |
|---|---|---|---|---|---|---|---|
| **OurAirports** | 5 (86k records, runways, frequencies) | 4 (community-maintained; strong for medium/large airports) | 5 (daily) | 2 (CSV only, so self-host) | **5** (public domain) | Free | **Core source** |
| mwgg / airportsdata | 3 (about 29k, no runways) | 4 | 3–4 | 2 | 5 (MIT) | Free | Timezone add-on |
| OpenFlights | 2 (7.7k) | 3 (often outdated) | 1 | 2 | 3 (ODbL share-alike) | Free | Skip / timezone backup |
| Wikidata / Wikipedia | 4 (big airports) | 4 | 5 | 4 | 5 / 4 (CC0 / attribution) | Free | Descriptions and photos |
| aviationweather.gov | 5 (any airport that reports METAR) | 5 (official) | Real-time | 5 | 5 | Free | Weather |
| FAA NASR | US only | 5 (official) | 28 days | 2 | 5 | Free | US FBO and fuel detail |
| openAIP | 4 (best in Europe) | 4 | Continuous | 5 | **? – confirm** | Free key | Optional, after license check |
| AeroDataBox | 4 + schedules | 4 | Real-time | 5 | Paid terms | Free → about $5–150/month | Phase 2 live flights |
| AC-U-KWIK | 5 incl. FBOs, contacts, fees | 5 | Continuous | 5 | Paid licence | $$$ | Phase 3 |

**Data accuracy caveat:** every free source states it is **not for navigation**. Show a disclaimer and a "last updated" date on each page.

### Coverage check (OurAirports, downloaded 21 Dec 2026)
- 5,285 large + medium airports: **95.4% have runway data**, **80.0% have frequencies**, **95.3% have a Wikipedia link**, 33.4% have an official website.
- 7,548 airports have a runway of 5,000 ft or longer, a practical "business-jet capable" subset if you want to start with fewer, higher-quality pages.

---

## 5. WordPress plugin: recommended architecture

### 5.1 Key design decisions
1. **Custom database tables, not one post per airport.** 80k+ posts with post meta make `wp_posts`/`wp_postmeta` slow and bloated. Use dedicated tables and a **virtual page route** (`/airport/{icao}-{slug}/`) rendered by a template. Keep an optional "featured" custom post type only for the about 500 airports where staff write rich content.
2. **Imported data and your own data in separate layers.** Imported rows are overwritten on each sync. JetPlus's own data (FBO/handler, fuel, customs, slot notes, photos, "JetPlus services") goes in an **overrides** table keyed by airport ID that the sync never touches. The display merges the two, with overrides winning.
3. **Daily sync with WP-Cron (or real cron + WP-CLI).** Download the CSVs, stream-parse them, then upsert in batches of about 1,000 rows, keeping a `source_updated_at` per row. Store a hash per row to skip unchanged rows.
4. **Live data through cached proxy calls.** Fetch METAR/TAF server-side with `wp_remote_get`, cache it in transients for 15–30 minutes, and render server-side so it is SEO-friendly and you never expose API keys.
5. **Index only quality pages.** Set `noindex` on closed/heliport/balloonport records and on pages with no runway data, at least at first. This avoids JetMate's thin-content problem and Google's "scaled content" penalties.

### 5.2 Database schema (MySQL)
```sql
CREATE TABLE {prefix}jp_airports (
  id INT UNSIGNED PRIMARY KEY,          -- OurAirports id
  ident VARCHAR(10) UNIQUE, icao CHAR(4), iata CHAR(3), gps_code VARCHAR(10), local_code VARCHAR(10),
  type VARCHAR(20), name VARCHAR(255), slug VARCHAR(190) UNIQUE,
  lat DECIMAL(10,7), lon DECIMAL(10,7), elevation_ft INT,
  continent CHAR(2), iso_country CHAR(2), iso_region VARCHAR(10), municipality VARCHAR(120),
  scheduled_service TINYINT(1), timezone VARCHAR(64),
  home_link VARCHAR(255), wikipedia_link VARCHAR(255), keywords TEXT,
  row_hash CHAR(32), source_updated_at DATETIME,
  KEY (icao), KEY (iata), KEY (iso_country), KEY (type), KEY lat_lon (lat, lon)
);
CREATE TABLE {prefix}jp_runways (
  id INT UNSIGNED PRIMARY KEY, airport_id INT UNSIGNED, length_ft INT, width_ft INT,
  surface VARCHAR(60), lighted TINYINT(1), closed TINYINT(1),
  le_ident VARCHAR(8), le_heading DECIMAL(5,1), he_ident VARCHAR(8), he_heading DECIMAL(5,1),
  KEY (airport_id)
);
CREATE TABLE {prefix}jp_frequencies (
  id INT UNSIGNED PRIMARY KEY, airport_id INT UNSIGNED, type VARCHAR(20),
  description VARCHAR(120), mhz DECIMAL(7,3), KEY (airport_id)
);
CREATE TABLE {prefix}jp_airport_overrides (   -- JetPlus-owned, never overwritten by sync
  airport_id INT UNSIGNED PRIMARY KEY,
  description LONGTEXT, handling_notes LONGTEXT, fbo_json JSON, fuel VARCHAR(120),
  customs VARCHAR(120), slot_ppr_notes TEXT, opening_hours VARCHAR(255),
  hero_image_id BIGINT UNSIGNED, is_featured TINYINT(1) DEFAULT 0, noindex TINYINT(1),
  updated_by BIGINT UNSIGNED, updated_at DATETIME
);
```
Countries and regions come from `countries.csv`/`regions.csv` (small tables). Timezones come from a join on ICAO with `mwgg/Airports` or `airportsdata`.

### 5.3 Plugin structure
```
jetplus-airports/
├── jetplus-airports.php            # bootstrap, activation hooks (dbDelta tables)
├── includes/
│   ├── class-installer.php         # schema + version migrations
│   ├── class-importer.php          # download → stream CSV (fgetcsv) → batched upsert
│   ├── class-sync-cron.php         # daily wp_schedule_event + WP-CLI `wp jetplus sync`
│   ├── class-repository.php        # queries: by icao/iata/slug, search, nearby (haversine)
│   ├── class-router.php            # add_rewrite_rule('^airport/([^/]+)/?$'), template_include
│   ├── class-weather.php           # aviationweather.gov METAR/TAF + transient cache
│   ├── class-enrichment.php        # Wikipedia summary/image, cached 30 days
│   ├── class-seo.php               # title/meta, JSON-LD (schema.org/Airport), sitemap provider
│   ├── class-rest.php              # /wp-json/jetplus/v1/airports?q= (search & autocomplete)
│   └── admin/                      # list table, override editor, sync log, settings
├── templates/single-airport.php    # theme-overridable template
├── blocks/                         # Gutenberg blocks: airport card, runway table, METAR widget, search
└── assets/                         # Leaflet + OSM tiles map, autocomplete JS
```

Core snippets:
```php
// Router
add_action('init', function () {
    add_rewrite_rule('^airport/([a-z0-9-]+)/?$', 'index.php?jp_airport=$matches[1]', 'top');
});
add_filter('query_vars', fn($v) => array_merge($v, ['jp_airport']));
add_filter('template_include', function ($t) {
    if ($slug = get_query_var('jp_airport')) {
        $GLOBALS['jp_airport'] = JP_Repository::by_slug($slug);
        if (!$GLOBALS['jp_airport']) { global $wp_query; $wp_query->set_404(); status_header(404); return get_404_template(); }
        return locate_template('jetplus/single-airport.php') ?: JP_DIR . 'templates/single-airport.php';
    }
    return $t;
});

// Weather (free, no key)
function jp_metar(string $icao): ?array {
    $key = 'jp_metar_' . $icao;
    if (false !== ($c = get_transient($key))) return $c ?: null;
    $r = wp_remote_get("https://aviationweather.gov/api/data/metar?ids={$icao}&format=json",
                       ['timeout' => 8, 'user-agent' => 'JetPlusAirports/1.0']);
    $d = is_wp_error($r) ? null : (json_decode(wp_remote_retrieve_body($r), true)[0] ?? null);
    set_transient($key, $d ?: [], 20 * MINUTE_IN_SECONDS);
    return $d;
}

// Nearby airports (bounding box first, then haversine)
$sql = "SELECT id,name,icao, (3440.065*ACOS(COS(RADIANS(%f))*COS(RADIANS(lat))*COS(RADIANS(lon)-RADIANS(%f))
        +SIN(RADIANS(%f))*SIN(RADIANS(lat)))) AS nm
        FROM {$wpdb->prefix}jp_airports
        WHERE lat BETWEEN %f AND %f AND lon BETWEEN %f AND %f AND type IN('large_airport','medium_airport')
        HAVING nm < 100 ORDER BY nm LIMIT 10";
```

### 5.4 Page content (beyond JetMate)
Header: name, ICAO/IATA, city/country, local time · Map (Leaflet + OSM) · Key facts: elevation, type, timezone, scheduled service · **Runway table** (ident, length × width, surface, lighting) with a "suitable for" label (for example ≥5,000 ft for light/midsize jets) · **Frequencies** · **Live METAR/TAF** (raw + decoded) · Wikipedia summary + image (attributed) · **JetPlus services** (overrides: handling, FBO, fuel, customs, slots) with a **lead-capture form** ("Request handling / charter quote") · Nearby airports · JSON-LD `Airport` (`iataCode`, `icaoCode`, `geo`) · Disclaimer + data sources + last-updated date.

### 5.5 SEO and performance
- Register a custom sitemap provider (`wp_sitemaps_add_provider`, or the Yoast/RankMath filters) split into chunks of 2,000. Start with featured and large/medium airports only.
- Use full-page caching (for example LiteSpeed Cache, WP Rocket or a Cloudflare APO-style service). Airport pages are almost static apart from METAR, which can be loaded by a small REST/AJAX call if you want fully cached HTML.
- Write unique text for the top 100–300 airports that matter to your customers (GCC, Europe, popular private-jet destinations). Don't mass-generate text the way JetMate did.

### 5.6 Delivery plan
| Phase | Scope | Effort (one WP developer) |
|---|---|---|
| 1 – MVP | Tables, importer + daily cron, router/template, runways/frequencies, map, METAR, search REST endpoint, admin overrides | 2–3 weeks |
| 2 – SEO and leads | JSON-LD, sitemaps, Wikipedia enrichment, quote forms tied to CRM, featured airport content | 1–2 weeks |
| 3 – Premium | Flight boards (AeroDataBox), FBO directory, optional paid data feed | As needed |

---

## 6. Cost analysis

| Tier | Stack | Monthly cost | When |
|---|---|---|---|
| **Free (launch)** | OurAirports + mwgg timezones + aviationweather.gov + Wikipedia/Wikidata + OSM/Leaflet | **$0 data** + hosting $10–30 (VPS/managed WP with MySQL; about 150 MB of data) | Now |
| **Low cost** | + AeroDataBox / SkyLink basic plan for schedules or backup; Mapbox/MapTiler free tier if OSM tile limits are a problem | about $5–30 | When you add live flight info |
| **Growth** | + openAIP (if licensed) or FAA NASR for official US detail; part-time data editor to verify top-300 airports | about $0–500 (mostly staff time) | Once leads come in |
| **Premium** | AC-U-KWIK / Jeppesen / Boeing feeds for verified FBO contacts, fees, curfews | Paid licence (quote-based) | When revenue justifies it |

Your own verified handling data for your key airports is worth more to leads than any paid feed. Budget editor time before data licences.

---

## 7. Licensing checklist
- OurAirports: public domain; credit "Data: OurAirports" anyway.
- Wikipedia text: CC BY-SA. Link to the article and state the license. Images: check each Commons file's license.
- OpenStreetMap tiles/data: "© OpenStreetMap contributors" (ODbL). Use a tile provider whose terms allow your traffic level.
- OpenFlights (if used): ODbL attribution; share-alike applies if you publish a derived *database*.
- openAIP: get written confirmation of commercial terms first.
- aviationweather.gov: US government data, free. Label it "not for flight planning".
- Do not copy JetMate's or AC-U-KWIK's content. Both are protected by copyright and database rights.

## Sources
- JetMate indexed pages: [Dubai International](https://jetmate.aero/airport/dubai-international-airport/), [UAE location](https://jetmate.aero/location/9178/), [P & R Airport](https://jetmate.aero/airport/p-r-airport/), [Depue Airport](https://jetmate.aero/airport/depue-airport/), [Matatiele](https://jetmate.aero/airport/matatiele-airport/), [Los Maitenes](https://jetmate.aero/airport/los-maitenes-airport/), [Fortmeyer](https://jetmate.aero/airport/fortmeyer-airport/), [UAE ground-handling article](https://jetmate.aero/articles/aircraft-ground-handling-flight-operations-in-uae/)
- [AC-U-KWIK – JetMate Aviation at OMDB](https://acukwik.com/Basic-Info/OMDB/JETMATE-AVIATION), [AC-U-KWIK OMDB](https://acukwik.com/Airport-Info/OMDB), [AC-U-KWIK Data Licenses](https://acukwik.com/Data-Licenses)
- [OurAirports data](https://ourairports.com/data/), [OpenFlights data](https://openflights.org/data.php)
- [aviationweather.gov Data API](https://aviationweather.gov/data/api/), [API help](https://aviationweather.gov/data/api/help)
- [openAIP](https://openaip.net), [Airfield Directory FAQ (openAIP license summary)](https://airfield.directory/pages/faq)
- [API Ninjas Airports](https://api-ninjas.com/api/airports), [AeroDataBox tutorial](https://api.market/blog/aedbx/aerodatabox/aerodatabox-flight-data-api-tutorial), [Aviationstack pricing](https://aviationstack.com/product), [ICAO API Data Service](https://www.icao.int/Aviation-API-Data-Service), [Boeing Airports & Aerodromes API](https://developer.boeing.com/apis/airports-aerodromes/)
