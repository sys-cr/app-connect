<!-- SPDX-License-Identifier: GPL-3.0-or-later -->
<!-- SPDX-FileCopyrightText: 2026 Bodo Steffen -->
<!-- Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt -->

# Anonymous statistics and error log

The plugin counts the app's requests and logs the ones that likely went
wrong, so the operator can tell a correct rejection from a real problem. Both
are anonymous: no person, no device, no token is kept, only the device
platform (`ios`, `android`, or empty) and, in the log, the app version the
request announced. Both are kept for `APP_CONNECT_STATISTICS_RETENTION_DAYS`
days; `0` switches counting off and the next cleanup deletes what was kept.

A request counts as the app's when it carries a valid access token of the app
client, or goes to one of app-connect's own routes.

## Reason and category

For its own routes the plugin returns a machine-readable error code (the
`code` of the JSON:API error, see the other contract documents). That code is
the **reason**. An OAuth2 error of the token endpoint has the reason `oauth-`
plus its type, such as `oauth-invalid-grant`, or the `app_connect_code` of the
answer ([route-access.md](route-access.md)). Core routes carry no code, so there
the reason is empty and only the status speaks. A request refused before the
core routes it has its reason but no route.

Each counted request is sorted into a **category** from its status and reason:

| Category | When |
|---|---|
| `ok` | status below 400 |
| `refused` | a correct rejection: 401 (token refresh), 429 (rate limit), or a reason that is a known policy rejection (`app-connect-feature-off`, `app-connect-disabled`, `app-connect-access-blocked`, `app-connect-access-privileged`, `app-connect-sign-in-required`, `app-connect-web-login-disabled`, `app-connect-ical-key-disabled`, `app-connect-no-logo`, `app-connect-too-many-requests`, `app-connect-wrong-client`, `app-connect-token-required`, `app-connect-already-registered`, `app-connect-attestation-off`, `app-connect-attestation-required`, any `oauth-…`) |
| `error` | any 5xx, and a plugin 4xx whose reason is not a policy rejection (the app sent something wrong) |
| `unclear` | a 4xx without a reason, typically a core route; judged by the route |

## Error log

Only requests of category `error` are written to the error log, one row each:
the time, HTTP method, route pattern, reason, platform, app / core / plugin
version, a short fixed title (the error's `title`, or empty for a core route)
and a random reference. Correct rejections and `unclear` core 4xx are not
logged, only counted; this keeps high-volume expected rejections out of the
log.

At most 50 errors with the same status and reason enter the log per hour, so a
failing server cannot flood it; the statistics count every request.

Every logged error carries a reference, a core 5xx without its own code
included. For each logged error the plugin also writes one line to the
server's PHP error log, `app-connect error [<reference>] <status> <method>
<route pattern>`. A core error renders its own document and stack trace to
that same log, so a search for the reference lands next to it and makes a
core error quick to track down even though it has no plugin code. The marker
holds only the reference, status, method and route pattern: no person, no
concrete id.

## Error reference (app)

When the plugin returns an error of category `error` from one of its own
routes, the JSON:API error object carries an `id`: a short random reference
(10 hex characters), also stored in the log row. The app may show this
reference to the person, so a reported problem can be found again in the log.
An error that is not logged has no `id`: while the statistics are off, or once
the hour's entries of its kind are used up.
Errors of category `refused` carry no reference. A core error carries no `id`
in its response, so the app shows none for it, but the core 5xx still gets a
reference in the log row and the server-log marker.

## Linking to a person

The table holds no identifier of a person. By its time or reference an entry can
still be matched with the web server's logs, and a reported reference with the
person who reports it. The marker in PHP's error log follows the retention of
the server logs, not the setting above.

## App version header

The app sends its own version in the request header `X-App-Version`, for
example `X-App-Version: 1.4.0`. The plugin keeps only plain characters, at
most 32, and records it only in the error log. It names the build, not the
device or the person, and is never tied to an identity.
