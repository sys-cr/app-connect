# Android test chains

Real Key Attestation chains from the test data of Google's verification
library, https://github.com/android/keyattestation (directory `testdata/`),
licensed under the Apache License 2.0 (text in
[`LICENSES/Apache-2.0.txt`](../../../../LICENSES/Apache-2.0.txt)). Copied unchanged:

| File | Source |
|---|---|
| `rkp-tee.pem` | `testdata/tegu/sdk36/TEE_EC_2026_ROOT.pem` |
| `rkp-strongbox.pem` | `testdata/tegu/sdk36/SB_EC_2026_ROOT.pem` |
| `rkp-rsa-root.pem` | `testdata/akita/sdk34/TEE_EC_NONE.pem` |
| `factory-tee.pem` | `testdata/sony-xperia10-iii/sdk33/TEE_EC.pem` |

The chains were created by other apps (other package names and signing
certificates), so they test the checks of the chain and the key description;
the cases in `../index.json` name the identity each one expects.
