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
use AppConnect\Attestation\CborBytes;
use AppConnect\Tests\Support\AttestationFactory;
use AppConnect\Tests\Support\CborWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * App Attest below a test root; Apple's real sample object is a contract
 * vector (AttestationVectorsTest).
 */
final class AppAttestVerifierTest extends TestCase
{
    private AttestationFactory $factory;
    private AppIdentity $identity;
    private string $clientDataHash;

    protected function setUp(): void
    {
        $this->factory = new AttestationFactory();
        $this->identity = AttestationFactory::identity();
        $this->clientDataHash = hash('sha256', 'challenge', true);
    }

    public function testAValidAttestationGivesTheKeyToBind(): void
    {
        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, $this->clientDataHash);

        $result = $this->verifier()->attest($attestation['object'], $attestation['keyId'], $this->clientDataHash, time());

        self::assertSame(AttestationResult::VALID, $result->result, (string) $result->reason);
        self::assertSame(AttestationResult::CHAIN_APPLE, $result->chain);
        self::assertSame(AttestationFactory::publicKeyInfo($attestation['key']), $result->publicKey);
        self::assertSame($attestation['keyId'], $result->keyId);
        self::assertSame(0, $result->counter);
        self::assertSame('ios', $result->platform());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusedAttestations(): iterable
    {
        yield 'development environment' => [['aaguid' => "appattestdevelop"], 'attestation-environment'];
        yield 'counter not zero' => [['counter' => 1], 'attestation-counter'];
        yield 'signed for development' => [['extensions' => ['apple_validation_category_01' => new CborBytes(pack('V', 3))]], 'category-3'];
        yield 'ad hoc as a number' => [['extensions' => ['apple_validation_category_01' => 5]], 'category-5'];
        yield 'category of the wrong size' => [['extensions' => ['apple_validation_category_01' => new CborBytes('x')]], 'category--1'];
        yield 'bundle version not text' => [['extensions' => ['apple_bundle_version_01' => 1]], 'extensions-version'];
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('refusedAttestations')]
    public function testRefusesWhatIsNotTheStoreApp(array $options, string $reason): void
    {
        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, $this->clientDataHash, $options);

        $result = $this->verifier()->attest($attestation['object'], $attestation['keyId'], $this->clientDataHash, time());

        self::assertSame(AttestationResult::INVALID, $result->result);
        self::assertSame($reason, $result->reason);
        self::assertNull($result->publicKey);
    }

    public function testTestFlightAndMissingExtensionsAreAccepted(): void
    {
        foreach ([['apple_validation_category_01' => new CborBytes(pack('V', 2))], null] as $extensions) {
            $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, $this->clientDataHash, ['extensions' => $extensions]);
            $result = $this->verifier()->attest($attestation['object'], $attestation['keyId'], $this->clientDataHash, time());
            self::assertTrue($result->isValid(), (string) $result->reason);
        }
    }

    public function testRefusesAnotherAppAnotherChallengeAndAnotherKey(): void
    {
        $other = $this->factory->appAttest('ABCDE12345.de.studapp.ios2', $this->clientDataHash);
        self::assertSame('attestation-rp-id', $this->verifier()->attest($other['object'], $other['keyId'], $this->clientDataHash, time())->reason);

        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, $this->clientDataHash);
        self::assertSame('attestation-nonce', $this->verifier()->attest($attestation['object'], $attestation['keyId'], hash('sha256', 'other', true), time())->reason);
        self::assertSame('attestation-key-id', $this->verifier()->attest($attestation['object'], $other['keyId'], $this->clientDataHash, time())->reason);
        self::assertSame('attestation-key-id', $this->verifier()->attest($attestation['object'], 'not base64!', $this->clientDataHash, time())->reason);
    }

    public function testRefusesAChainOfAnotherRootAndAnExpiredOne(): void
    {
        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, $this->clientDataHash);
        $elsewhere = new AttestationFactory();
        $verifier = new AppAttestVerifier($this->identity, $elsewhere->anchors());

        self::assertSame('attestation-chain', $verifier->attest($attestation['object'], $attestation['keyId'], $this->clientDataHash, time())->reason);
        self::assertSame('attestation-expired', $this->verifier()->attest($attestation['object'], $attestation['keyId'], $this->clientDataHash, time() + 5 * 86400)->reason);
    }

    public function testRefusesMalformedObjects(): void
    {
        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, $this->clientDataHash);
        foreach (['', 'garbage', CborWriter::encode(['fmt' => 'packed']), substr($attestation['object'], 0, -10)] as $object) {
            self::assertSame(AttestationResult::INVALID, $this->verifier()->attest($object, $attestation['keyId'], $this->clientDataHash, time())->result);
        }
    }

    public function testAssertionsNeedTheKeyAndARisingCounter(): void
    {
        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, $this->clientDataHash);
        $key = AttestationFactory::publicKeyInfo($attestation['key']);
        $hash = hash('sha256', 'message', true);

        self::assertSame(5, $this->verifier()->assert(AttestationFactory::assertion($attestation['key'], AttestationFactory::IOS_APP_ID, 5, $hash), $hash, $key, 4));

        $this->assertRefused('assertion-counter', fn () => $this->verifier()->assert(AttestationFactory::assertion($attestation['key'], AttestationFactory::IOS_APP_ID, 4, $hash), $hash, $key, 4));
        $this->assertRefused('assertion-signature', fn () => $this->verifier()->assert(AttestationFactory::assertion($attestation['key'], AttestationFactory::IOS_APP_ID, 5, $hash), hash('sha256', 'other', true), $key, 4));
        $other = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, $this->clientDataHash);
        $this->assertRefused('assertion-signature', fn () => $this->verifier()->assert(AttestationFactory::assertion($other['key'], AttestationFactory::IOS_APP_ID, 5, $hash), $hash, $key, 4));
        $this->assertRefused('assertion-rp-id', fn () => $this->verifier()->assert(AttestationFactory::assertion($attestation['key'], 'ABCDE12345.x', 5, $hash), $hash, $key, 4));
        $this->assertRefused('category-3', fn () => $this->verifier()->assert(
            AttestationFactory::assertion($attestation['key'], AttestationFactory::IOS_APP_ID, 5, $hash, ['validationCategory' => 3]),
            $hash,
            $key,
            4
        ));
        $this->assertRefused('assertion-structure', fn () => $this->verifier()->assert(CborWriter::encode(['signature' => 'text']), $hash, $key, 4));
    }

    private function verifier(): AppAttestVerifier
    {
        return new AppAttestVerifier($this->identity, $this->factory->anchors());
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
