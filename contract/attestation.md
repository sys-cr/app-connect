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

<!-- attestation-protocol -->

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
   CA" and valid now.
2. The extension `1.2.840.113635.100.8.2` of the credential certificate holds
   `SHA256(authData || clientDataHash)`.
3. SHA-256 of the certificate's public key (uncompressed point) is the key id.
4. In `authData`: the RP ID hash is SHA-256 of `HF7XPUZURF.de.studapp.ios2`,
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
     certificates must be valid now.
   - **factory:** any other chain below the RSA root. Validity dates are not
     checked, as Google asks.
   - Below "Key Attestation CA1" only rkp chains are accepted.
3. KeyDescription (`1.3.6.1.4.1.11129.2.1.17`) in the key's certificate:
   attestation and KeyMint security level 1 (TEE) or 2 (StrongBox), never 0;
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
packages, assertion counters, wrong signatures) are built by the plugin's
unit tests below test roots.
