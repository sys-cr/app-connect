<!-- SPDX-License-Identifier: GPL-3.0-or-later -->
<!-- SPDX-FileCopyrightText: 2026 Bodo Steffen -->
<!-- Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt -->

# App attestation

An instance can require the app to prove that it is the Stud.App as Apple
and Google sign it, running on a real device: a copy built from the same
sources must not get tokens. The proof comes from the operating system:

- **iOS:** App Attest (DeviceCheck). The app creates a key in the Secure
  Enclave and has Apple attest it once; later signatures are assertions.
- **Android:** Key Attestation. The app creates a key in the Android
  Keystore with the plugin's challenge; the device returns a certificate
  chain up to Google's hardware attestation root.

The plugin checks both offline against the root certificates it ships. It
calls neither Apple nor Google; the cron job only fetches Google's public
revocation list. Once attested, the key is bound to the device, and every
token refresh is signed with it.

## Modes

The operator chooses per instance (`APP_CONNECT_APP_ATTESTATION`):

| Mode | Discovery | Checks |
|---|---|---|
| `off` (default) | no `attestation` block | none; the fields below are ignored, nothing is counted |
| `observe` | `"mode": "observe"` | checked and counted, never refused; valid keys are bound to the device |
| `enforce` | `"mode": "enforce"` | pairing, code exchange and refresh only with a valid proof |

`APP_CONNECT_APP_ATTESTATION_ANDROID_RKP_ONLY` (default off) refuses Android
keys from the factory (see Checks).

## Discovery

```json
"attestation": {
  "version": 1,
  "mode": "observe",
  "challengeEndpoint": "https://studip.example.org/jsonapi.php/v1/app-connect/attestation/challenge"
}
```

Without the block an app sends no attestation, so an instance on `off` makes
no app talk to Apple for it. An app ignores the block when `mode` is unknown
or `challengeEndpoint` is on another origin than the instance (test vectors
`discovery/attestation-*.json`).

## Challenge

`POST /jsonapi.php/v1/app-connect/attestation/challenge`, without sign-in
and without a body. Answer `201`, `Cache-Control: no-store`:

```json
{"challenge": "<base64url of 32 random bytes>", "expiresIn": 300}
```

The challenge is valid for 300 seconds and once; the plugin keeps only its
SHA-256. Errors: `404 app-connect-disabled`, `404 app-connect-attestation-off`,
`429 app-connect-too-many-requests` with `Retry-After` (300 per address in
10 minutes, 3000 per minute for the instance). An app fetches a new
challenge for every attestation.

## Pairing and code exchange

Extra form fields at the token endpoint with
`grant_type=urn:studip:app-connect:pairing` and `authorization_code`:

| Field | iOS | Android |
|---|---|---|
| `attestation_format` | `apple-appattest` | `android-key` |
| `attestation_challenge` | the challenge as received | the challenge as received |
| `attestation` | see Encodings | see Encodings |
| `attestation_key_id` | the key id of `generateKey` | not sent |

The code exchange also takes the device fields of the pairing: `device_id`,
`device_name`, `platform`. With them the plugin connects the device at the
exchange, with its key; the app's following `POST devices` answers `409
app-connect-already-registered`, which the apps take as success. Without them
the exchange works as before, and the attested key waits for `POST devices`
(at most as long as the access token lives). Under `enforce`, `POST devices`
refuses a sign-in without such a key with `403
app-connect-attestation-required`.

The app client gets tokens only at the plugin's token endpoint. The core's
endpoint `dispatch.php/api/oauth2/token` refuses every grant of the app
client with `400 invalid_grant`: there neither the attestation nor the rules
who may use the app would be checked. The core can also run a request without
plugins; it then refuses the client by itself, because the client has a
secret nobody knows, and answers with its error page.

A refused attestation leaves the pairing code or the authorization code
unused and the challenge used; a refused pairing counts as a failed attempt for the rate limit.

## Refresh

Extra form fields with `grant_type=refresh_token`, once the device has a key:

| Field | Content |
|---|---|
| `device_proof_format` | `apple-appattest` or `android-key`, as attested |
| `device_proof_time` | Unix seconds |
| `device_proof` | see Encodings |

The time may be off by 300 seconds at most. App Attest counters must rise.
The refresh token is single-use, apart from a repeat after a lost answer
(`token-revocation.md`); the app signs such a repeat anew.

A device without a key (connected before, or under `off`) may add one under
`observe`: instead of `device_proof*` the refresh carries the fields of an
attestation (with a new challenge). Under `enforce` such a device cannot
refresh and must connect again.

## Errors

OAuth2 errors of their own (RFC 6749 § 5.2 allows extension codes), HTTP 400:

| `error` | Meaning | The app shows |
|---|---|---|
| `app_connect_attestation_required` | `enforce`, no proof | "Bitte aktualisieren Sie die Stud.App." / "Please update Stud.App." |
| `app_connect_attestation_invalid` | proof invalid, revoked, outdated or of another app | "Diese App oder dieses Gerät kann sich nicht als Stud.App ausweisen." / "This app or device cannot prove that it is Stud.App." |

`error_description` names no detail of the check. Older apps take an unknown
error as a general failure; at a refresh their session ends, which is the
point of `enforce`.

## Counting

Every check is counted in the request statistics, anonymously, as method
`CHECK` and label `/app-connect/attestation/<point>/<result>/<chain>` with
the platform: point `pairing`, `code` or `refresh`, result `valid`,
`missing`, `invalid`, `revoked` or `outdated`, chain `apple`, `rkp`,
`factory` or `none`. Android's verified boot state is a row of its own,
`/app-connect/attestation/boot/<state>`. No person, no device, no key.

## Stored data

Per device: format, key id (iOS), public key, App Attest counter, kind of
chain and time of the attestation, deleted with the device and named in the
data export. Challenges: only their hash, until they expire. Keys waiting for
`POST devices`: until the access token expires.

## Encodings

All binary values in form fields are base64url without padding
(RFC 4648 § 5), except `attestation_key_id`, which the app passes on as
iOS returns it (standard base64).

| Format | `attestation` | refresh `device_proof` |
|---|---|---|
| `apple-appattest` | the CBOR attestation object of `attestKey` | the CBOR assertion object of `generateAssertion` |
| `android-key` | the DER certificates of `KeyStore.getCertificateChain`, each base64url, joined with `.`, the key's certificate first | the DER ECDSA signature (`SHA256withECDSA`) |

### What the app attests

The challenge is 32 random bytes from the challenge endpoint, sent as
base64url text in `attestation_challenge`. The app uses its decoded bytes:

- **iOS:** `attestKey(keyId, clientDataHash: SHA256(challenge))`.
- **Android:** an EC P-256 key with `setAttestationChallenge(challenge)`,
  purpose sign, digest SHA-256. StrongBox is not required.

### The refresh signature

The device signs this message, UTF-8, each line ended by `\n` (also the
last):

```
app-connect-refresh-v1
<client_id>
<hex(SHA-256(refresh_token))>
<device_proof_time>
```

`<hex(…)>` is lower-case hex of the SHA-256 of the refresh token as sent;
`<device_proof_time>` is Unix seconds as decimal digits, the same value as
the field `device_proof_time`.

- **iOS:** `generateAssertion(keyId, clientDataHash: SHA256(message))`.
- **Android:** `SHA256withECDSA` over the message with the attested key.

Test vector: `test-vectors/attestation/refresh-message.json`.

## Checks

### App Attest

As Apple's "Validating apps that connect to your server" describes:

1. `fmt` is `apple-appattest`; `attStmt.x5c` holds the credential and the
   intermediate certificate, signed up to the "Apple App Attestation Root
   CA" and valid now. "Valid now" allows a certificate that starts up to 300
   seconds later, for a server clock slightly behind.
2. The extension `1.2.840.113635.100.8.2` of the credential certificate holds
   `SHA256(authData || clientDataHash)`.
3. SHA-256 of the certificate's public key (uncompressed point) is the key id.
4. In `authData`: the RP ID hash is SHA-256 of the Stud.App's App ID (team id and
   bundle id; the plugin holds only the hash, `AppIdentity::IOS_RP_ID_HASH`),
   the counter is 0, the AAGUID is `appattest` followed by seven zero bytes
   (production; development builds are refused), the credential id is the
   key id.
5. After the COSE key, `authData` may carry extensions (CBOR map), also when
   the flag for extensions is not set. `apple_validation_category_01` must
   be 2 (TestFlight) or 4 (App Store), given as four bytes little-endian or
   as a number. Missing extensions are accepted (older iOS versions).

An assertion is checked with the bound key: ECDSA over
`SHA256(authenticatorData || clientDataHash)`, the same RP ID hash, a counter
above the stored one; extensions, if any, follow the same category rule
(also under the names `validationCategory` and `bundleVersion`).

### Key Attestation

1. 2 to 8 certificates, each signed by the next; the last carries the public
   key of one of Google's roots: the RSA root (`serialNumber=f92009e853b6b045`)
   or "Key Attestation CA1" (P-384).
2. Kind of chain:
   - **rkp** (remote key provisioning): the certificate below the root is
     `CN=Droid CA2, O=Google LLC` and the attestation certificate (second in
     the chain) carries ProvisioningInfo (`1.3.6.1.4.1.11129.2.1.30`). All
     certificates must be valid now, again with 300 seconds of tolerance for
     the start.
   - **factory:** any other chain below the RSA root. Validity dates are not
     checked, as Google asks.
   - Below "Key Attestation CA1" only rkp chains are accepted.
3. KeyDescription (`1.3.6.1.4.1.11129.2.1.17`) in the key's certificate,
   and in no other certificate of the chain: every Keystore key gets one,
   also a signing key of another app, so a certificate signed by such a key
   is refused. The attestation certificates above the key are not required
   to be CAs; real factory chains mark them `CA:FALSE`.
   In the key's certificate: an EC key on P-256 or P-384 (the Stud.App
   generates P-256; other keys are `invalid`), attestation and KeyMint
   security level 1 (TEE) or 2 (StrongBox), never 0;
   `attestationChallenge` is the challenge; `attestationApplicationId`
   (tag 709) names exactly one package, `studapp.android`, and among its
   signing digests one of the Stud.App's certificates. The root of trust
   (tag 704) is only counted.
4. Revocation: no serial number of the chain may be on Google's list
   (lower-case hex without leading zeros): `revoked`. A factory chain needs a
   list fetched within the last 7 days, otherwise `outdated`.
5. With the operator's switch "RKP only", factory chains are invalid.

Results: `valid`, `invalid`, `revoked`, `outdated`; with the kind of chain
`apple`, `rkp`, `factory` or `none`.

## Test vectors

`test-vectors/attestation/index.json` lists the cases with their attestation,
the identity expected, the time of the check and the result:

- Apple's sample object from the "Attestation object validation guide"
  (`apple-sample.json`). Its client data hash is the raw text
  `example_server_challenge`, and its category is 1, so it is checked once
  without the category rule and once with it (refused).
- Real Android chains from Google's verification library (`android/`, see
  the README there): rkp below CA1 in TEE and StrongBox, rkp below the RSA
  root, a factory chain; with other package, other digest, wrong challenge,
  expired, revoked, outdated list, "RKP only" and a chain without its root.

Cases that need keys of their own (software security level, several
packages, assertion counters, wrong signatures, a certificate signed by a
Keystore key of another app) are built by the plugin's unit tests below test
roots.
