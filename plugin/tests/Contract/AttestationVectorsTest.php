<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);


namespace AppConnect\Tests\Contract;

use AppConnect\Attestation\AppAttestVerifier;
use AppConnect\Attestation\AppIdentity;
use AppConnect\Attestation\Certificate;
use AppConnect\Attestation\DeviceProof;
use AppConnect\Attestation\KeyAttestationVerifier;
use AppConnect\Attestation\RevocationList;
use AppConnect\Attestation\TrustAnchors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The shared attestation vectors (contract/test-vectors/attestation) against
 * the plugin's verifiers, with the root certificates the plugin ships.
 */
final class AttestationVectorsTest extends TestCase
{
    private const DIR = __DIR__ . '/../../../contract/test-vectors/attestation';

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function cases(): iterable
    {
        $document = json_decode((string) file_get_contents(self::DIR . '/index.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($document['cases'] as $case) {
            yield $case['name'] => [$case];
        }
    }

    /** @param array<string, mixed> $case */
    #[DataProvider('cases')]
    public function testCase(array $case): void
    {
        $result = $case['format'] === 'apple-appattest' ? $this->apple($case) : $this->android($case);

        self::assertSame($case['expect']['result'], $result->result, (string) $result->reason);
        self::assertSame($case['expect']['chain'], $result->chain);
        self::assertSame($case['expect']['result'] === 'valid', $result->publicKey !== null);
    }

    public function testTheRefreshMessage(): void
    {
        $vector = json_decode((string) file_get_contents(self::DIR . '/refresh-message.json'), true, 512, JSON_THROW_ON_ERROR);
        $message = DeviceProof::message($vector['clientId'], $vector['refreshToken'], $vector['time']);

        self::assertSame($vector['message'], $message);
        self::assertSame($vector['messageSha256Hex'], hash('sha256', $message));
    }

    public function testTheShippedRootsAreTheOnesDocumented(): void
    {
        $anchors = new TrustAnchors();
        // Apple: SHA-256 of the certificate; Google: of the public key, which
        // the RSA root shares with older issues of itself.
        $fingerprints = [
            TrustAnchors::GOOGLE_RSA => 'feb2ea7551ee316ed4bb443c8293b884dbfdea40b603ee3e4f4a897e4580fbae',
            TrustAnchors::GOOGLE_CA1 => '3ee44512a1af2beb39c889490c60ea3f82e43f5d5a5532f5ab9419f676cd07ec',
        ];
        self::assertSame(
            '1cb9823ba28ba6ad2d33a006941de2ae4f513ef1d4e831b9f7e0fa7b6242c932',
            hash('sha256', $anchors->certificate(TrustAnchors::APPLE)->der)
        );
        foreach ([TrustAnchors::GOOGLE_RSA, TrustAnchors::GOOGLE_CA1] as $name) {
            self::assertSame($fingerprints[$name], hash('sha256', $anchors->certificate($name)->subjectPublicKeyInfo()), $name);
        }
    }

    /** @param array<string, mixed> $case */
    private function apple(array $case): \AppConnect\Attestation\AttestationResult
    {
        $sample = json_decode((string) file_get_contents(self::DIR . '/' . $case['file']), true, 512, JSON_THROW_ON_ERROR);
        $identity = new AppIdentity(hash('sha256', $case['appId'] ?? $sample['appId']), AppIdentity::ANDROID_PACKAGE, []);
        $verifier = new AppAttestVerifier(
            $identity,
            new TrustAnchors(),
            ($case['skipCategory'] ?? false) ? null : AppAttestVerifier::ALLOWED_CATEGORIES
        );
        $clientDataHash = ($case['clientDataHash'] ?? $sample['clientDataHash'])['utf8'];
        return $verifier->attest((string) base64_decode($sample['attestation'], true), $sample['keyId'], $clientDataHash, $case['now']);
    }

    /** @param array<string, mixed> $case */
    private function android(array $case): \AppConnect\Attestation\AttestationResult
    {
        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', (string) file_get_contents(self::DIR . '/' . $case['file']), $pems);
        $chain = array_map(static fn (string $pem): string => Certificate::fromPem($pem)->der, $pems[0]);
        if ($case['dropRoot'] ?? false) {
            array_pop($chain);
        }
        $revocations = isset($case['revocationListAgeDays'])
            ? RevocationList::fromSerials($case['revoked'] ?? [], $case['now'] - $case['revocationListAgeDays'] * 86400)
            : null;
        $identity = new AppIdentity(AppIdentity::IOS_RP_ID_HASH, $case['package'], $case['digests']);
        return (new KeyAttestationVerifier($identity, new TrustAnchors()))
            ->verify($chain, (string) base64_decode($case['challenge'], true), $case['now'], $revocations, $case['rkpOnly'] ?? false);
    }
}
