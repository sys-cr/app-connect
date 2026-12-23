# Root certificates for app attestation

The plugin checks attestations against these roots
(`AppConnect\Attestation\TrustAnchors`, `contract/attestation.md`):

| File | Certificate | Source | SHA-256 |
|---|---|---|---|
| `apple-app-attestation-root-ca.pem` | Apple App Attestation Root CA, P-384, valid until 2045-03-15 | https://www.apple.com/certificateauthority/Apple_App_Attestation_Root_CA.pem | certificate `1cb9823ba28ba6ad2d33a006941de2ae4f513ef1d4e831b9f7e0fa7b6242c932` |
| `google-hardware-attestation-root.pem` | Google hardware attestation root, RSA-4096, `serialNumber=f92009e853b6b045`, valid until 2042-03-15 | https://android.googleapis.com/attestation/root | public key `feb2ea7551ee316ed4bb443c8293b884dbfdea40b603ee3e4f4a897e4580fbae` |
| `google-key-attestation-ca1.pem` | Key Attestation CA1, P-384, valid until 2035-07-15 | https://android.googleapis.com/attestation/root | public key `3ee44512a1af2beb39c889490c60ea3f82e43f5d5a5532f5ab9419f676cd07ec` |

Google issued its RSA root several times with the same key; the plugin
therefore compares public keys. `AttestationVectorsTest` checks the values
above.
