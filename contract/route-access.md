<!-- SPDX-License-Identifier: GPL-3.0-or-later -->
<!-- SPDX-FileCopyrightText: 2026 Bodo Steffen -->
<!-- Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt -->

# Availability and access of the routes

Which plugin routes of the JSON:API answer when, and who may call them.

## Availability

Every route answers `404 app-connect-disabled` unless the app connection is
switched on (`APP_CONNECT_ENABLED`) **and** the app client exists. Routes with
an operator switch answer `404` with their own code while it is off:

| Route | Switch | Code |
|---|---|---|
| `GET user-events` | `APP_CONNECT_FEATURE_USER_EVENTS` | `app-connect-feature-off` |
| `GET course-dates/places` | `APP_CONNECT_FEATURE_EVENT_PLACES` | `app-connect-feature-off` |
| `GET`/`DELETE me/ical-key` | `APP_CONNECT_FEATURE_ICAL_KEY` | `app-connect-ical-key-disabled` |
| `POST web-login` | `APP_CONNECT_FEATURE_WEB_LOGIN` | `app-connect-web-login-disabled` |
| `POST attestation/challenge` | `APP_CONNECT_APP_ATTESTATION` (`off`) | `app-connect-attestation-off` |

The codes differ for historical reasons and stay as they are: both apps read
them. A new switch uses `app-connect-feature-off`.

## Access

| Route | Access | Why |
|---|---|---|
| `GET discovery`, `GET logo` | none | public facts of the instance |
| `POST token`, `POST revoke` | none, the app's `client_id` | OAuth2 endpoints of a public client (RFC 6749, RFC 7009) |
| `POST attestation/challenge` | none, rate-limited | an app asks for it before it has tokens ([attestation.md](attestation.md)) |
| `POST devices` | OAuth2 token of the app client | binds the token's lineage to a device; no other credential has one. A browser sign-in must do this with its first access token: a sign-in without a device cannot be refreshed |
| `GET`/`DELETE me/ical-key` | OAuth2 token of the app client | the key gives lasting access to the calendar, beyond the token; a third-party token must not turn into it |
| `POST web-login` | OAuth2 token of the app client | the link becomes a web session; nothing but an app connection may turn into one ([web-login.md](web-login.md)) |
| `GET user-events`, `GET course-dates/places`, `GET user-language` | OAuth2 token of the app client | the plugin serves the Stud.App only; a session, HTTP Basic or a token of another client gets nothing from it |

Refusals: `401 app-connect-sign-in-required` without authentication, `401
app-connect-token-required` when the app's token is required and missing or
invalid, `403 app-connect-wrong-client` for a token of another client. `POST web-login` and
`GET me/ical-key` also need a registered device for the token and answer `403
app-connect-device-required` without one: neither a web session nor the calendar key may
come from a sign-in that never showed up as a device.

## Sign-ins without a device

A browser sign-in gets its tokens first and registers the device with `POST devices`. The
Stud.App does that at once. A refresh token whose sign-in has no active device is refused
(`invalid_grant`), the pair is revoked, and the person gets the mail "Anmeldung der App
beendet". A sign-in that never registers therefore ends with its first access token, after
an hour at most, and it cannot go unnoticed.

A person root has blocked for the app gets `403 app-connect-access-blocked` for any
request with a token of the app client at the JSON:API, core routes included; the token is
revoked with that answer. Pairing, refresh and the web login refuse the person as a locked
account (`invalid_grant`).

Where the operator keeps admin and root out of the app
(`APP_CONNECT_WEB_LOGIN_PRIVILEGED` off, the default), a token of such an account gets
`403 app-connect-access-privileged` for any request at the JSON:API, core routes included,
and pairing, refresh and the web login refuse it. Unlike a block this is a reversible
policy: the token is not revoked, so turning the switch back on lets the same token work
again. The Stud.App itself signs out on this answer and drops its tokens, so it has to be
connected anew. The profile entry "Stud.App Verbindung" is hidden for these accounts unless
they still have devices to remove.

An account that may not use the app any more (locked, expired, not yet activated, deleted,
or a role without app access) gets `401 app-connect-account-unavailable` for any request with
a token of the app client at the JSON:API, core routes included. The token is not revoked
here; the refresh that follows is refused like the pairing, so the app signs out.

When these checks cannot be made, for instance because the database does not answer, a
request with a token of the app client, or with one whose client cannot be told, gets
`503 app-connect-check-failed` with `Retry-After: 60`. The app keeps its tokens and tries again. A block refuses the request
even when revoking the token fails.

These rules hold for every request the core's `jsonapi.php` handles, however its address is
written. The one exception is a session in which root runs Stud.IP without plugins: there only
the revocation of the tokens applies.

## Reason at the token endpoint

An access token lives for an hour, so the app often meets a refusal when it refreshes. The
OAuth2 error of `POST token` stays as RFC 6749 defines it and additionally carries the member
`app_connect_code` when the account is kept out of the app:

```json
{
  "error": "invalid_request",
  "error_description": "The refresh token is invalid.",
  "app_connect_code": "app-connect-access-blocked"
}
```

| Value | Meaning |
|---|---|
| `app-connect-access-blocked` | root has blocked the person for the app |
| `app-connect-access-privileged` | the operator keeps admin and root out of the app |

It is set for all three grants: `refresh_token` (`401 invalid_request`),
`authorization_code` and pairing (`400 invalid_grant`). Only someone who presents a genuine
token or code of the account gets it; a refresh token counts even after it was revoked,
because a block revokes it at once. Without the member, a refused refresh token means that
the device was removed or the sign-in expired. Apps ignore values they do not know.
