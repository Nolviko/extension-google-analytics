# Google Analytics for Nolviko

Official [Nolviko](https://github.com/Nolviko/nolviko) extension that adds the Google Analytics 4 tag (gtag.js) to
every public forum page. Settings only in the admin panel: **Admin → Extensions → Google Analytics**.

## Features

- Paste the GA4 measurement ID (`G-XXXXXXXXXX`); the tag is added to the `<head>` of every public page with the
  page's CSP nonce, and the Google hosts are added to the Content-Security-Policy only while the extension is on.
- The admin area is never measured; administrators are left out by default; optionally measure guests only.
- `visitor_type` user property (guest or member) — never names, e-mail addresses or member IDs.
- Consent Mode v2: optionally deny storage until a cookie banner grants consent.
- Google signals and ad personalization off by default; debug mode for DebugView.
- Guest pages stay in Nolviko's render cache (the tag is the same for every guest).

Forum searches use the `q` parameter, which GA4 Enhanced measurement reports as site search.

Google Analytics sends visitor data to Google and sets cookies; asking for consent where the law requires it is the
site owner's duty. For statistics without third parties, use the separate **Analytics** extension (`nolviko/analytics`).

## Installation

1. Download `nolviko-ext-nolviko-google_analytics-<version>.zip` and copy its SHA-256.
2. **Admin → Extensions → Upload**, choose the ZIP, paste the SHA-256 and confirm.
3. Enable it, open its settings page and paste your measurement ID.

Requires Nolviko with extension API 1.4 or newer.

## Development

Tests run against a Nolviko core checkout with its development dependencies:

```bash
php <nolviko-dev-vendor>/bin/phpunit --bootstrap <nolviko-dev-vendor>/autoload.php tests
```

## License

[Apache License 2.0](LICENSE), like Nolviko itself.
