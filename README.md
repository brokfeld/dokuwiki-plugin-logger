# Logger Plugin for DokuWiki

This plugin logs every request to DokuWiki: page views and other actions
as well as media file requests. For each request it can log the date, time,
IP address, user name, host name, query string and user agent.

All documentation for this plugin can be found at
https://www.dokuwiki.org/plugin:logger

## Requirements

* DokuWiki 2026-07-14 "Mort" (the current release)
* PHP 8.2 or newer (required by DokuWiki itself)

## Installation

Install the plugin with the Extension Manager in DokuWiki's admin area.

If you install this plugin manually, make sure it is installed in
`lib/plugins/logger/`. If the folder has a different name, the plugin
will not work!

Please refer to https://www.dokuwiki.org/plugins for additional info
on how to install plugins in DokuWiki.

## Log files

The log files are stored in the media directory under the namespace
`admin:logs`, i.e. in `data/media/admin/logs/`:

* `2026.csv`: one file per year (default)
* `2026-12.csv`: one file per month, if *Monthly log file* is enabled

Each request is written as one line. The fields are separated by semicolons
and enclosed in double quotes. Only the fields enabled in the configuration
are written, always in this order:

    date;time;ip;user;host name;query string;user agent

Example:

    "2026-12-14";"14:03:12";"192.0.2.10";"jens";"do=edit&id=wiki:start";"Mozilla/5.0 (X11; Linux x86_64) ..."

The fields are cleaned before they are written:

* Quotes are doubled (`"` becomes `""`), so each file is valid CSV.
* Line breaks and other control characters are replaced by spaces.
* Each field is cut after 1000 characters (`...` is appended).
* Values starting with `=`, `+`, `-` or `@` get a leading `'`, so that
  spreadsheet programs do not run them as formulas.
* The values of the query parameters `p`, `pass`, `passchk`, `pwauth` and
  `sectok` (passwords and tokens) are replaced by `***`.

## Configuration

All options can be changed in the Configuration Manager.

| Option | Default | Description |
|---|---|---|
| Logger enabled | on | Turns logging on or off. |
| Log date | on | Date of the request (`YYYY-MM-DD`). |
| Log time | on | Time of the request (`HH:MM:SS`). |
| Log IP address | on | IP address of the client. |
| Log user name | on | Name of the logged-in user, empty for anonymous visitors. |
| Log host name | **off** | Host name of the client, found by a reverse DNS lookup. |
| Log query string | on | Query string of the request (passwords and tokens are masked). |
| Log user agent | on | User agent (browser) of the client. |
| Exclude namespaces | *(empty)* | Namespaces that are not logged, separated by semicolons, e.g. `private;wiki:intern`. Subnamespaces are excluded too. Applies to pages and media files. |
| Monthly log file | off | One log file per month instead of per year. |

**Note on the host name:** The reverse DNS lookup runs on every request and
blocks it until the DNS server answers. This slows down the wiki, and an
attacker who controls the DNS entry of their IP address can use slow answers
to tie up the web server. Only enable this option if you need it.

## Security and privacy

**Protect the log files with an ACL rule.** The logs are regular media
files. Without an ACL rule, everyone who may read the `admin` namespace can
download them via `lib/exe/fetch.php`, and everyone with upload or delete
permission there can change or remove them. Add this rule in the ACL
Manager (or to `conf/acl.auth.php`):

    admin:logs:*	@ALL	0

Superusers can still read the logs.

**Privacy:** The logs contain personal data such as IP addresses and user
names. Depending on your country (e.g. under the GDPR in the EU) you may need
a legal basis for logging, need to inform your users, and should delete old
log files regularly. Only enable the fields you really need.

## License

Copyright © 2015-2026 Jens Brokfeld

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; version 2 of the License

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
[GNU General Public License](LICENSE) for more details.
