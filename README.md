# Logged Plugin for DokuWiki

Logs every page and media request through DokuWiki's own logging facility, so
the records rotate daily, honour `$conf['dontlog']`, and show up in the
**Log Viewer** admin panel alongside the error and deprecation logs.

## What it writes

One file per day at `$conf['logdir']/logged/YYYY-MM-DD.log` — by default
`data/log/logged/`. One line per request, three tab-separated columns:

```
2026-08-20 14:03:11	192.0.2.10	{"id":"wiki:syntax","act":"edit","user":"bob","query":"id=wiki:syntax&do=edit","ua":"Mozilla/5.0 ..."}
```

| Column | Contents                                     |
| ------ | -------------------------------------------- |
| 1      | Timestamp, `Y-m-d H:i:s`                     |
| 2      | Client IP, as resolved by DokuWiki           |
| 3      | The rest of the record, as a JSON object     |

The JSON object holds:

| Key     | Meaning                                                                |
| ------- | ---------------------------------------------------------------------- |
| `id`    | Page id, or media id for a media request                               |
| `act`   | Action (`show`, `edit`, `save`, …), or `media` for a media request     |
| `user`  | Logged in user, empty for anonymous visitors                           |
| `host`  | Reverse DNS name of the client                                         |
| `query` | Raw query string                                                       |
| `ua`    | User agent                                                             |

`id` and `act` are always written. The others appear only while their setting is
on, so the shape of the object follows your configuration.

Because the payload is JSON, anything a client sends is escaped: a user agent or
query string containing quotes, tabs or newlines can neither break the one line
per request structure nor forge an extra entry.

### Reading the log

The Log Viewer admin panel gives you a date picker and a table. From the shell,
the third column is a stream of JSON objects, so `jq` works directly:

```sh
# hits per user, busiest first
cut -f3 data/log/logged/*.log | jq -r .user | sort | uniq -c | sort -rn

# every edit made today
cut -f3 data/log/logged/$(date +%F).log | jq 'select(.act == "edit")'

# unique visitors per day
for f in data/log/logged/*.log; do echo "$(basename "$f" .log) $(cut -f2 "$f" | sort -u | wc -l)"; done
```

## Configuration

| Setting        | Default | Effect                                                                                       |
| -------------- | ------- | -------------------------------------------------------------------------------------------- |
| `enabled`      | on      | Master switch                                                                                 |
| `ip`           | on      | Write the client IP in column 2                                                               |
| `user`         | on      | Include `user`                                                                                |
| `host_name`    | **off** | Include `host`. This is a reverse DNS lookup on every request and blocks the response until it finishes or times out — switch it on only if your resolver is fast and local |
| `query_string` | on      | Include `query`                                                                               |
| `user_agent`   | on      | Include `ua`                                                                                  |
| `ns_exclude`   | empty   | Regular expression; requests whose page id matches are not logged. Empty logs everything. See below |

To turn the log off entirely without disabling the plugin, add `logged` to
DokuWiki's own `dontlog` setting.

### Excluding pages

`ns_exclude` is one regular expression, matched against the page id (the media
id for media requests) and nothing else. It is applied unanchored and case
insensitively, as `/your pattern/ui` — the same delimiter and flags the config
manager validates your input with, so a pattern the settings page accepts is
exactly the pattern that runs. Write it without delimiters.

Unanchored means a bare name is a substring match, which is what makes one
pattern cover a translated wiki. With the translation plugin putting each
language in its own root namespace:

| Pattern                   | Excludes                                                            |
| ------------------------- | ------------------------------------------------------------------- |
| `playground`              | `playground`, `en:playground`, `jp:playground` — and `playgrounds`   |
| `^[a-z]{2}:playground(:\|$)` | `en:playground` and everything below it, in any two-letter language |
| `^(en\|jp):internal:`      | `internal:` only under those two languages                          |
| `^wiki:`                  | the `wiki` namespace at the root, but not `en:wiki:`                 |
| `internal\|private`        | either word, anywhere in the id                                     |

Anchor with `^` and `$` when a substring match is too broad. Because the id ends
at the page name, `(:|$)` after a namespace is the idiom for "this namespace and
everything below it, but not `playgrounds`".

If a pattern that does not compile reaches the plugin — only possible by editing
`conf/local.php` by hand, since the settings page rejects them — logging
continues rather than stopping. For an audit log, recording too much is the safer
failure.

## Requirements

Current DokuWiki releases, on PHP 8.2 or newer. Tested against PHP 8.2 and 8.5.

## Installation

Install into `lib/plugins/logged/`. If the directory has any other name the
plugin will not load.

Or install from URL:
```
https://github.com/tracyhatemice/dokuwiki-plugin-logged/zipball/master
```

Please refer to https://www.dokuwiki.org/plugins for additional info on how to
install plugins in DokuWiki.

## Upgrading from the 2021 release

The log moved, so nothing is written to `data/media/admin/logs/*.csv` any more.
Existing CSVs are left untouched; archive or delete them yourself.

Beyond the new location and format:

- The `date`, `time` and `monthly` settings are gone. The facility always stamps
  each line with the full timestamp and always rotates daily.
- `host_name` now defaults to off, because of the blocking DNS lookup.
- `ns_exclude` is now a **regular expression** matched against the resolved page
  id, replacing the semicolon separated list of namespace prefixes. Rewrite a
  list as an alternation: `playground;wiki:internal` becomes
  `playground|wiki:internal`. A single-entry setting needs no change.
- That id is also what fixes a long standing bug: the old check compared against
  `id=…` at the start of the query string, which is empty on rewritten URLs, so
  exclusions silently did nothing on any wiki with `userewrite` enabled. Check
  your pattern still says what you want, because it is about to start taking
  effect.

## Development

The tests run inside a DokuWiki checkout, which supplies the test harness:

```sh
ln -s "$PWD" /path/to/dokuwiki/lib/plugins/logged
cd /path/to/dokuwiki/_test && composer install
vendor/bin/phpunit ../lib/plugins/logged/_test/
```

## License

Copyright © 2026 tracyhatemice  <tracyhatemice@users.noreply.github.com>
Copyright © 2015-2021 Jens Brokfeld <geofreak.de@gmail.com>

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; version 2 of the License

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
[GNU General Public License](LICENSE) for more details.
