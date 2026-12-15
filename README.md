# Parcel map – Jičín district

A web application that shows cadastral parcels on a map. Clicking a parcel shows its number,
cadastral area, size and a link to Nahlížení do KN (the official cadastre viewer).

Covered cadastral areas: **Jičín** (659541), **Popovice u Jičína** (725838),
**Radim u Jičína** (737828), **Robousy** (740225) and **Valdice** (776530), 18,020 parcels in total.

## Requirements

- PHP **8.2+** with the extensions `pdo_sqlite`, `xmlreader`, `dom`, `zip` (usually included in PHP)
- [Composer](https://getcomposer.org/)
- Internet connection (data download from ČÚZK, OpenStreetMap base map and the MapLibre library from a CDN)
- A modern browser (Chrome, Firefox)

No database server is needed: SQLite is a single file created by the import script.

## Running

```bash
composer dump-autoload              # class autoloading (PSR-4)
php scripts/download.php            # downloads the data from ČÚZK into data/raw/
php scripts/import.php              # loads the parcels into data/parcels.sqlite
php -S localhost:8000 -t public public/index.php
```

Then open http://localhost:8000. Parcels appear from zoom level 16; when zoomed out,
only the cadastral area borders are shown.

More areas: `php scripts/download.php <code> <code> …` and run `php scripts/import.php` again.
Area codes are listed at [cuzk.gov.cz/pusobnost604](https://cuzk.gov.cz/pusobnost604).

## Structure

```
public/index.php                     front controller, every request goes here
public/app.js, app.css               the map (MapLibre GL JS)
views/map.html                       HTML of the map page
src/Router.php                       URL -> handler
src/Controller/ParcelController.php  input validation, building the response (GeoJSON)
src/Repository/ParcelRepository.php  all SQL queries
src/Http/JsonResponse.php            sending JSON responses
src/Database.php                     SQLite connection, table creation
src/GmlParcelReader.php              reading INSPIRE GML files from ČÚZK
scripts/download.php                 data download from ČÚZK
scripts/import.php                   import GML -> SQLite
```

## API

| Endpoint | Response |
|---|---|
| `GET /api/parcels?bbox=minLon,minLat,maxLon,maxLat` | parcels in the visible area (GeoJSON, max. 5,000) |
| `GET /api/parcels/{id}` | details of one parcel |
| `GET /api/areas` | cadastral area borders (GeoJSON) |

## How it works

### 1. Data preparation (run once)

```mermaid
flowchart LR
    A["ČÚZK ATOM service<br/>one ZIP per cadastral area"] -->|"scripts/download.php<br/>streams + unzips"| B["data/raw/*.xml<br/>INSPIRE GML, EPSG:4258"]
    B -->|"scripts/import.php<br/>GmlParcelReader (XMLReader)"| C[("data/parcels.sqlite")]
```

1. `download.php` downloads one ZIP per cadastral area and saves the XML inside as `data/raw/{code}.xml`.
2. `import.php` reads each file with `GmlParcelReader`: it goes through the XML piece by piece,
   swaps latitude/longitude, converts every shape to GeoJSON and computes its bounding box.
3. Everything is saved into SQLite (one transaction per file).

### 2. Showing the map

```mermaid
flowchart LR
    A["Browser<br/>app.js"] -->|request| B["index.php"]
    B --> C["Router"]
    C --> D["ParcelController"]
    D --> E["ParcelRepository"]
    E --> F[("SQLite")]
    D -->|JSON| A
```

1. When the map moves, `app.js` asks for the parcels in the visible area (`/api/parcels?bbox=...`).
   A click on a parcel asks for its details (`/api/parcels/{id}`).
2. `index.php` receives the request and the `Router` picks the controller method by the URL.
3. `ParcelController` checks the input and asks `ParcelRepository`, the only place with SQL.
4. The answer goes back to the browser as JSON and the map draws it.

## Database schema

SQLite file `data/parcels.sqlite`, created by `src/Database.php` and filled by `scripts/import.php`.

```mermaid
erDiagram
    cadastral_areas ||--o{ parcels : "1 : N"
    cadastral_areas {
        INTEGER code PK "cadastral area code, e.g. 659541"
        TEXT name "e.g. Jičín"
        TEXT geometry "border as GeoJSON"
    }
    parcels {
        INTEGER id PK "ČÚZK parcel ID"
        INTEGER area_code FK "cadastral_areas.code"
        TEXT label "parcel number, e.g. st. 466"
        INTEGER area_m2 "size in m²"
        TEXT geometry "shape as GeoJSON"
        REAL min_lon "bounding box"
        REAL min_lat "bounding box"
        REAL max_lon "bounding box"
        REAL max_lat "bounding box"
    }
```

**Relationship 1 : N**: one cadastral area (1) contains many parcels (N). Each parcel belongs to exactly one area via `parcels.area_code` → `cadastral_areas.code`.

**`cadastral_areas`**: one row per cadastral area (katastrální území).

| Column | Type | Description |
|---|---|---|
| `code` | INTEGER, primary key | cadastral area code, e.g. `659541` |
| `name` | TEXT | name, e.g. `Jičín` |
| `geometry` | TEXT | border of the area as GeoJSON (Polygon / MultiPolygon) |

**`parcels`**: one row per parcel.

| Column | Type | Description |
|---|---|---|
| `id` | INTEGER, primary key | ČÚZK parcel ID (also used in the Nahlížení do KN link) |
| `area_code` | INTEGER | cadastral area of the parcel, refers to `cadastral_areas.code` |
| `label` | TEXT | parcel number, e.g. `st. 466` (building plot) or `1234/5` |
| `area_m2` | INTEGER | official size in m² |
| `geometry` | TEXT | shape of the parcel as GeoJSON, `[longitude, latitude]` |
| `min_lon`, `min_lat`, `max_lon`, `max_lat` | REAL | bounding box: the smallest rectangle around the parcel |

**Index `parcels_box_index`** on `(min_lon, max_lon, min_lat, max_lat)`: makes the query
"which parcels are in the visible part of the map" fast without reading every row.

Geometry is stored as ready-made GeoJSON text, so the API sends it to the map without any
conversion.

## Notebook: decisions

**Data downloaded in advance, not live WFS.** The main requirement is smoothness. Requests
to the ČÚZK WFS are slow and limited in the number of features, so they would not work for
a whole area. The data is therefore downloaded once (INSPIRE Cadastral Parcels, ČÚZK ATOM
service, one ZIP per cadastral area) and the map only queries the local database.

**Data is not in git.** Jičín alone is ~145 MB of XML, and the cadastre changes every day.
Instead of the data, the repository contains `download.php`, which fetches the current version.

**Coordinate system EPSG:4258 (ETRS89), not S-JTSK (EPSG:5514).** Coordinates are in degrees
and differ from WGS84, which web maps use, by less than 1 m. So no reprojection is needed.

**SQLite, not PostgreSQL/PostGIS.** It is enough for this amount of data, nothing has to be
installed, and the project starts with a few commands. Each parcel stores the rectangle
around it (bounding box) with an index, so the query "what is visible on the map" is fast
(~20 ms for the whole Valdice area).

**Parcels only from zoom 16, only the visible area is sent.** The browser never receives all
18,000 parcels at once. When zoomed out, only the area borders (5 shapes) are shown, so the
map stays smooth even when the whole territory is visible. When the map is moved quickly,
the previous request is cancelled (`AbortController`). The server also returns at most 5,000 parcels.

**Plain PHP without a framework, but MVC for the web part.** Router, controller and repository
(model) are separated; the view is the map page plus the JSON API. The import is a simple CLI
script, because MVC solves handling HTTP requests and the import has none.
Classes live in the `App` namespace and are loaded by Composer (PSR-4).

**Owners are not shown.** They are not in the open data, so each parcel links to Nahlížení do KN.

## Notebook: surprises

- In GML files in EPSG:4258 the coordinate order is **latitude, longitude**, but GeoJSON and
  web maps want **longitude, latitude**. They are swapped in one place, right when reading the file.
- The official INSPIRE schema has a typo: `nationalCadastalZoningReference` (missing "r").
- The download script worked for a small area (Valdice, 11 MB) but ran out of memory on
  Jičín (145 MB). It was rewritten to copy files piece by piece (streams). The import avoids
  the same problem by design: `XMLReader` reads the file gradually.
- ČÚZK recently moved from `cuzk.cz` to `cuzk.gov.cz`, so older tutorials have old addresses.

## Possible improvements with more time


- **The whole Jičín district** (all its cadastral areas): just add the codes to `download.php`;
  for that amount of data an R*Tree index in SQLite or PostGIS would be the better choice.
- **Land type** (arable land, forest…) and colouring parcels by it: available in the extended
  INSPIRE CPX dataset or in RÚIAN VFR.
- **Search** by parcel number.
- Automated tests (PHPUnit) for GML reading and for the API.


