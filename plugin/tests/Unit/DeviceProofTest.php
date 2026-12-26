<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Attestation\AppAttestVerifier;
use AppConnect\Attestation\AppIdentity;
use AppConnect\Attestation\AttestationFailure;
use AppConnect\Attestation\AttestationResult;
use AppConnect\Attestation\DeviceProof;
use AppConnect\Attestation\RevocationList;
use AppConnect\Tests\Support\AttestationFactory;
use PHPUnit\Framework\TestCase;

final class DeviceProofTest extends TestCase
{
    private const CLIENT = 'client-1';
    private const TOKEN = 'def50200abc';

    private AttestationFactory $factory;
    private DeviceProof $proof;

    protected function setUp(): void
    {
        $this->factory = new AttestationFactory();
        $this->proof = new DeviceProof(new AppAttestVerifier(AttestationFactory::identity(), $this->factory->anchors()));
    }

    public function testTheMessageNamesClientTokenAndTime(): void
    {
        self::assertSame(
            "app-connect-refresh-v1\nclient-1\n" . hash('sha256', self::TOKEN) . "\n1766491200\n",
            DeviceProof::message(self::CLIENT, self::TOKEN, 1766491200)
        );
    }

    public function testAndroidSignaturesOverTheMessage(): void
    {
        $chain = $this->factory->androidChain('c', AppIdentity::ANDROID_PACKAGE, AppIdentity::ANDROID_SIGNING_DIGESTS[0]);
        $key = (new \AppConnect\Attestation\KeyAttestationVerifier(AttestationFactory::identity(), $this->factory->anchors()))
            ->verify($chain['chain'], 'c', time(), RevocationList::fromSerials([], time()))->publicKey;
        self::assertNotNull($key);
        $now = time();
        openssl_sign(DeviceProof::message(self::CLIENT, self::TOKEN, $now), $signature, $chain['key'], OPENSSL_ALGO_SHA256);

        self::assertNull($this->verify(AttestationResult::FORMAT_ANDROID, $signature, $now, $now, $key, null));
        $this->assertRefused('proof-signature', fn () => $this->verify(AttestationResult::FORMAT_ANDROID, $signature, $now, $now, $key, null, 'other token'));
        $this->assertRefused('proof-signature', fn () => $this->verify(AttestationResult::FORMAT_ANDROID, $signature, $now + 1, $now, $key, null));
        $this->assertRefused('proof-time', fn () => $this->verify(AttestationResult::FORMAT_ANDROID, $signature, $now, $now + 301, $key, null));
        $this->assertRefused('proof-format', fn () => $this->verify('other', $signature, $now, $now, $key, null));
    }

    public function testAppleAssertionsReturnTheirCounter(): void
    {
        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, hash('sha256', 'c', true));
        $key = AttestationFactory::publicKeyInfo($attestation['key']);
        $now = time();
        $hash = hash('sha256', DeviceProof::message(self::CLIENT, self::TOKEN, $now - 299), true);
        $assertion = AttestationFactory::assertion($attestation['key'], AttestationFactory::IOS_APP_ID, 3, $hash);

        self::assertSame(3, $this->verify(AttestationResult::FORMAT_APPLE, $assertion, $now - 299, $now, $key, 2));
        $this->assertRefused('assertion-counter', fn () => $this->verify(AttestationResult::FORMAT_APPLE, $assertion, $now - 299, $now, $key, 3));
    }

    private function verify(string $format, string $proof, int $time, int $now, string $key, ?int $counter, string $token = self::TOKEN): ?int
    {
        return $this->proof->verify($format, $proof, $time, $now, self::CLIENT, $token, $key, $counter);
    }

    private function assertRefused(string $reason, \Closure $check): void
    {
        try {
            $check();
            self::fail('Expected a refusal: ' . $reason);
        } catch (AttestationFailure $failure) {
            self::assertSame($reason, $failure->getMessage());
        }
    }
}
