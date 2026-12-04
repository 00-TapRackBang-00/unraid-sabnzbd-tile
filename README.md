# SABnzbd Tile — Unraid Dashboard Plugin

An Unraid dashboard tile for SABnzbd. Refreshes every 10 seconds.

## Features

- **Current download** with progress bar, speed and ETA, plus the last completed item
- **Speed graph** for the last 30 minutes, with peak and average speed
- **Server list** showing active/total connections per server
- **Speed units**: MB/s or Mbps
- **Fixed-height compact layout**
- **Settings page** with a built-in connection test

## Installation

Paste the following URL into **Unraid → Plugins → Install Plugin**:

```
https://raw.githubusercontent.com/00-TapRackBang-00/unraid-sabnzbd-tile/main/sabnzbd-tile.plg
```

**Requires Unraid 6.11.9+**

## Configuration

After installing, go to **Settings → SABnzbd Tile** and enter:

- **SABnzbd URL** — e.g. `http://192.168.1.100:8080`
- **API Key** — found in SABnzbd under *Config → General → Security → API Key*

Click **Test Connection** to verify, then **Apply** to save.

## License

MIT
