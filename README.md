# Cuaca Lembah Klang

A fast, data-dense weather page for the Klang Valley, Malaysia, that puts warnings first. The layout is inspired by the US National Weather Service.

This is an unofficial prototype, not a government website. Always confirm warnings at [met.gov.my](https://www.met.gov.my).

![Screenshot of the home page](screenshot.png)

## Features

- 7-day forecasts for 29 towns
- Active warnings that mention the Klang Valley
- Current conditions for each town
- National radar and the latest significant weather advisory
- A clear notice when data is more than 60 minutes old

## Run locally

Requires Docker.

```
docker compose up -d --build
```

Open http://127.0.0.1:8000. The first data load takes a few seconds.

| Task | Command |
|---|---|
| Apply code changes | `docker compose up -d --build` |
| View the update log | `docker compose logs refresher` |
| Stop | `docker compose down` |

## How it works

The `refresher` container fetches all data every 10 minutes and saves it to a shared cache. The page only reads that cache, so visitors never trigger downloads.

| Path | Purpose |
|---|---|
| `public/` | The page and its assets. Only this folder is served. |
| `bin/refresh.php` | Fetches data and updates the cache |
| `src/lib.php` | Shared helpers and town coordinates |
| `docker/site.conf` | Apache configuration |
| `locations.csv` | Location IDs, names and states |
| `check_location.py` | Regenerates `locations.csv` from the API |

## Data sources

- [data.gov.my](https://developer.data.gov.my/realtime-api/weather): forecasts and warnings
- [MetMalaysia](https://www.met.gov.my): radar and significant weather advisory
- [Open-Meteo](https://open-meteo.com): current conditions, estimated by weather models rather than measured at stations
- [US National Weather Service](https://www.weather.gov): weather icons
