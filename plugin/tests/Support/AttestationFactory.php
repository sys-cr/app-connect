<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Support;

use AppConnect\Attestation\AppAttestVerifier;
use AppConnect\Attestation\AppIdentity;
use AppConnect\Attestation\CborBytes;
use AppConnect\Attestation\Certificate;
use AppConnect\Attestation\KeyAttestationVerifier;
use AppConnect\Attestation\TrustAnchors;
use OpenSSLAsymmetricKey;

/**
 * Builds attestations like Apple and Google do, below test roots of its own
 * that a {@see TrustAnchors} of a temporary directory trusts. Real objects
 * are in contract/test-vectors/attestation; these cover the cases no real
 * device produces on request (other app, software key, counters, ...).
 */
final class AttestationFactory
{
    /** Invented App ID the test attestations are made for. */
    public const IOS_APP_ID = 'ABCDE12345.org.example.app';

    private readonly string $directory;
    /** @var array<string, array{cert: string, key: OpenSSLAsymmetricKey}> */
    private array $roots = [];

    public function __construct()
    {
        $this->directory = sys_get_temp_dir() . '/app-connect-anchors-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->roots[TrustAnchors::APPLE] = $this->selfSigned('Apple App Attestation Root CA', 'secp384r1');
        $this->roots[TrustAnchors::GOOGLE_RSA] = $this->selfSigned('f92009e853b6b045', 'prime256v1');
        $this->roots[TrustAnchors::GOOGLE_CA1] = $this->selfSigned('Key Attestation CA1', 'secp384r1');
        foreach ($this->roots as $name => $root) {
            file_put_contents($this->directory . '/' . $name, $root['cert']);
        }
    }

    public function __destruct()
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->directory);
    }

    public function anchors(): TrustAnchors
    {
        return new TrustAnchors($this->directory);
    }

    /**
     * An Android Key Attestation chain, key certificate first.
     *
     * @param array{rkp?: bool, securityLevel?: int, packages?: list<string>, digests?: list<string>, bootState?: int, softwareBootState?: int, days?: int, rsaKey?: bool} $options
     * @return array{chain: list<string>, key: OpenSSLAsymmetricKey}
     */
    public function androidChain(string $challenge, string $package, string $digestHex, array $options = []): array
    {
        $rkp = $options['rkp'] ?? true;
        $level = $options['securityLevel'] ?? 1;
        $days = $options['days'] ?? 30;
        $root = $this->roots[$rkp ? TrustAnchors::GOOGLE_CA1 : TrustAnchors::GOOGLE_RSA];
        $keyDescription = self::keyDescription($challenge, $level, $options['packages'] ?? [$package], $options['digests'] ?? [$digestHex], $options['bootState'] ?? 0, $options['softwareBootState'] ?? null);

        $issuer = $root;
        $chain = [$root['cert']];
        if ($rkp) {
            $droid = $this->signed(['O' => 'Google LLC', 'CN' => 'Droid CA2'], 'prime256v1', $issuer, ['basicConstraints=critical,CA:true'], $days);
            $attest = $this->signed(['O' => 'TEE', 'CN' => bin2hex(random_bytes(16))], 'prime256v1', $droid, [
                'basicConstraints=critical,CA:true',
                KeyAttestationVerifier::PROVISIONING_INFO_OID . '=DER:A0',
            ], $days);
            array_unshift($chain, $droid['cert']);
        } else {
            $attest = $this->signed(['serialNumber' => bin2hex(random_bytes(8))], 'prime256v1', $issuer, ['basicConstraints=critical,CA:true'], $days);
        }
        array_unshift($chain, $attest['cert']);
        $leafKey = ($options['rsaKey'] ?? false) ? self::newRsaKey() : 'prime256v1';
        $leaf = $this->signed(['CN' => 'Android Keystore Key'], $leafKey, $attest, [
            KeyAttestationVerifier::KEY_DESCRIPTION_OID . '=DER:' . bin2hex($keyDescription),
        ], $days);
        array_unshift($chain, $leaf['cert']);
        return [
            'chain' => array_map(static fn (string $pem): string => Certificate::fromPem($pem)->der, $chain),
            'key' => $leaf['key'],
        ];
    }

    /**
     * A chain whose first certificate carries a KeyDescription of its own
     * choosing, signed by the key of the genuine chain $below, as a foreign
     * app could build with a signing key of its own from the Keystore.
     *
     * @param array{chain: list<string>, key: OpenSSLAsymmetricKey} $below
     * @return list<string>
     */
    public function forgedOnTopOf(array $below, string $challenge, string $package, string $digestHex): array
    {
        $issuer = ['cert' => Certificate::fromDer($below['chain'][0])->pem(), 'key' => $below['key']];
        $forged = $this->signed(['CN' => 'Android Keystore Key'], 'prime256v1', $issuer, [
            KeyAttestationVerifier::KEY_DESCRIPTION_OID . '=DER:' . bin2hex(self::keyDescription($challenge, 1, [$package], [$digestHex], 0)),
        ], 30);
        return [Certificate::fromPem($forged['cert'])->der, ...$below['chain']];
    }

    /** The Stud.App with the invented App ID in place of its own. */
    public static function identity(): AppIdentity
    {
        return new AppIdentity(hash('sha256', self::IOS_APP_ID), AppIdentity::ANDROID_PACKAGE, AppIdentity::ANDROID_SIGNING_DIGESTS);
    }

    /**
     * An App Attest attestation object.
     *
     * @param array{aaguid?: string, counter?: int, extensions?: array<string, mixed>|null, keyIdOf?: OpenSSLAsymmetricKey} $options
     * @return array{object: string, keyId: string, key: OpenSSLAsymmetricKey}
     */
    public function appAttest(string $appId, string $clientDataHash, array $options = []): array
    {
        $key = self::newKey('prime256v1');
        $details = openssl_pkey_get_details($key);
        $point = "\x04" . str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT) . str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
        $keyId = hash('sha256', $point, true);
        $cose = CborWriter::encode([1 => 2, 3 => -7, -1 => 1, -2 => new CborBytes(substr($point, 1, 32)), -3 => new CborBytes(substr($point, 33))]);
        $extensions = array_key_exists('extensions', $options)
            ? $options['extensions']
            : ['apple_bundle_version_01' => '1.1.0', 'apple_validation_category_01' => new CborBytes(pack('V', 4))];
        $authData = hash('sha256', $appId, true) . "\x40" . pack('N', $options['counter'] ?? 0)
            . ($options['aaguid'] ?? AppAttestVerifier::AAGUID_PRODUCTION)
            . pack('n', strlen($keyId)) . $keyId . $cose
            . ($extensions !== null ? CborWriter::encode($extensions) : '');
        $nonce = hash('sha256', $authData . $clientDataHash, true);

        $intermediate = $this->signed(['CN' => 'Apple App Attestation CA 1'], 'secp384r1', $this->roots[TrustAnchors::APPLE], ['basicConstraints=critical,CA:true'], 30);
        $credential = $this->signed(['CN' => bin2hex($keyId)], $key, $intermediate, [
            AppAttestVerifier::NONCE_OID . '=DER:' . bin2hex(DerWriter::sequence(DerWriter::explicit(1, DerWriter::octets($nonce)))),
        ], 3);
        $object = CborWriter::encode([
            'fmt' => 'apple-appattest',
            'attStmt' => [
                'x5c' => [new CborBytes(Certificate::fromPem($credential['cert'])->der), new CborBytes(Certificate::fromPem($intermediate['cert'])->der)],
                'receipt' => new CborBytes('receipt'),
            ],
            'authData' => new CborBytes($authData),
        ]);
        return ['object' => $object, 'keyId' => base64_encode($keyId), 'key' => $key];
    }

    /**
     * An App Attest assertion over $clientDataHash.
     *
     * @param array<string, mixed>|null $extensions
     */
    public static function assertion(OpenSSLAsymmetricKey $key, string $appId, int $counter, string $clientDataHash, ?array $extensions = null): string
    {
        $authData = hash('sha256', $appId, true) . "\x00" . pack('N', $counter)
            . ($extensions !== null ? CborWriter::encode($extensions) : '');
        openssl_sign(hash('sha256', $authData . $clientDataHash, true), $signature, $key, OPENSSL_ALGO_SHA256);
        return CborWriter::encode(['signature' => new CborBytes($signature), 'authenticatorData' => new CborBytes($authData)]);
    }

    /**
     * A KeyDescription as the Keystore writes it into a key's certificate.
     *
     * @param list<string> $packages
     * @param list<string> $digests hex
     */
    private static function keyDescription(string $challenge, int $level, array $packages, array $digests, int $bootState, ?int $softwareBootState = null): string
    {
        $packageItems = array_map(
            static fn (string $name): string => DerWriter::sequence(DerWriter::octets($name), DerWriter::integer(7)),
            $packages
        );
        $digestItems = array_map(
            static fn (string $hex): string => DerWriter::octets((string) hex2bin($hex)),
            $digests
        );
        $applicationId = DerWriter::sequence(DerWriter::set(...$packageItems), DerWriter::set(...$digestItems));
        $rootOfTrust = static fn (int $state): string => DerWriter::explicit(704, DerWriter::sequence(
            DerWriter::octets(str_repeat("\x01", 32)),
            DerWriter::boolean(true),
            DerWriter::enumerated($state),
            DerWriter::octets(str_repeat("\x02", 32))
        ));
        $software = $softwareBootState !== null ? [$rootOfTrust($softwareBootState)] : [];
        return DerWriter::sequence(
            DerWriter::integer(300),
            DerWriter::enumerated($level),
            DerWriter::integer(300),
            DerWriter::enumerated($level),
            DerWriter::octets($challenge),
            DerWriter::octets(''),
            DerWriter::sequence(...[...$software, DerWriter::explicit(709, DerWriter::octets($applicationId))]),
            DerWriter::sequence($rootOfTrust($bootState))
        );
    }

    /** The DER SubjectPublicKeyInfo of $key. */
    public static function publicKeyInfo(OpenSSLAsymmetricKey $key): string
    {
        $pem = openssl_pkey_get_details($key)['key'];
        return (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $pem));
    }

    /** @return array{cert: string, key: OpenSSLAsymmetricKey} */
    private function selfSigned(string $commonName, string $curve): array
    {
        $key = self::newKey($curve);
        return ['cert' => $this->sign(['CN' => $commonName], $key, null, $key, ['basicConstraints=critical,CA:true'], 3650), 'key' => $key];
    }

    /**
     * @param array<string, string> $subject
     * @param array{cert: string, key: OpenSSLAsymmetricKey} $issuer
     * @param list<string> $extensions
     * @return array{cert: string, key: OpenSSLAsymmetricKey}
     */
    private function signed(array $subject, string|OpenSSLAsymmetricKey $curveOrKey, array $issuer, array $extensions, int $days): array
    {
        $key = is_string($curveOrKey) ? self::newKey($curveOrKey) : $curveOrKey;
        return ['cert' => $this->sign($subject, $key, $issuer['cert'], $issuer['key'], $extensions, $days), 'key' => $key];
    }

    /**
     * @param array<string, string> $subject
     * @param list<string> $extensions
     */
    private function sign(array $subject, OpenSSLAsymmetricKey $key, ?string $issuerCert, OpenSSLAsymmetricKey $issuerKey, array $extensions, int $days): string
    {
        $config = $this->directory . '/openssl-' . bin2hex(random_bytes(4)) . '.cnf';
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n[ext]\n" . implode("\n", $extensions) . "\n");
        $options = ['config' => $config, 'x509_extensions' => 'ext', 'digest_alg' => 'sha256'];
        $csr = openssl_csr_new($subject, $key, $options);
        $cert = openssl_csr_sign($csr, $issuerCert, $issuerKey, $days, $options, random_int(1, PHP_INT_MAX));
        unlink($config);
        if ($cert === false || !openssl_x509_export($cert, $pem)) {
            throw new \RuntimeException('Test certificate not created: ' . openssl_error_string());
        }
        return $pem;
    }

    private static function newRsaKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        if ($key === false) {
            throw new \RuntimeException('Test key not created');
        }
        return $key;
    }

    private static function newKey(string $curve): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $curve]);
        if ($key === false) {
            throw new \RuntimeException('Test key not created');
        }
        return $key;
    }
}
