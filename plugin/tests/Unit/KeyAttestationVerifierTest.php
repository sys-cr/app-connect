<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Attestation\AppIdentity;
use AppConnect\Attestation\AttestationResult;
use AppConnect\Attestation\Certificate;
use AppConnect\Attestation\KeyAttestationVerifier;
use AppConnect\Attestation\RevocationList;
use AppConnect\Tests\Support\AttestationFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Key Attestation below test roots; real device chains are contract
 * vectors (AttestationVectorsTest).
 */
final class KeyAttestationVerifierTest extends TestCase
{
    private const CHALLENGE = 'a challenge of thirty-two bytes!';

    private AttestationFactory $factory;
    private AppIdentity $identity;

    protected function setUp(): void
    {
        $this->factory = new AttestationFactory();
        $this->identity = AppIdentity::studApp();
    }

    public function testValidChainsGiveTheKeyAndTheirKind(): void
    {
        foreach ([true => AttestationResult::CHAIN_RKP, false => AttestationResult::CHAIN_FACTORY] as $rkp => $kind) {
            $chain = $this->chain(['rkp' => (bool) $rkp]);

            $result = $this->verify($chain['chain']);

            self::assertSame(AttestationResult::VALID, $result->result, (string) $result->reason);
            self::assertSame($kind, $result->chain);
            self::assertSame(AttestationFactory::publicKeyInfo($chain['key']), $result->publicKey);
            self::assertSame('verified', $result->bootState);
            self::assertSame('android', $result->platform());
        }
    }

    public function testAnUnlockedBootloaderIsCountedNotRefused(): void
    {
        $result = $this->verify($this->chain(['bootState' => 2])['chain']);

        self::assertTrue($result->isValid());
        self::assertSame('unverified', $result->bootState);
    }

    public function testTheBootStateComesFromTheSecureHardwareOnly(): void
    {
        $result = $this->verify($this->chain(['bootState' => 2, 'softwareBootState' => 0])['chain']);

        self::assertTrue($result->isValid());
        self::assertSame('unverified', $result->bootState);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function foreignKeys(): iterable
    {
        yield 'software key' => [['securityLevel' => 0], 'security-level'];
        yield 'other package' => [['packages' => ['studapp.android.debug']], 'application-package'];
        yield 'shared with another package' => [['packages' => ['studapp.android', 'org.example']], 'application-packages'];
        yield 'other signing certificate' => [['digests' => [str_repeat('ab', 32)]], 'application-signature'];
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('foreignKeys')]
    public function testRefusesKeysThatAreNotTheStoreApps(array $options, string $reason): void
    {
        $result = $this->verify($this->chain($options)['chain']);

        self::assertSame(AttestationResult::INVALID, $result->result);
        self::assertSame($reason, $result->reason);
    }

    public function testEitherPlaySigningKeyIsAccepted_alsoWithTheRotationLineage(): void
    {
        [$current, $previous] = AppIdentity::ANDROID_SIGNING_DIGESTS;
        $lineage = ['00' . substr($previous, 2), $current];

        foreach ([[$current], [$previous], $lineage] as $digests) {
            $result = $this->verify($this->chain(['digests' => $digests])['chain']);
            self::assertTrue($result->isValid(), implode(',', $digests) . ': ' . $result->reason);
        }
        $upload = 'b2f86a5967d0846c17ad54a63fb20bf029bd49b74ae9d256961d4503143addd8';
        self::assertSame('application-signature', $this->verify($this->chain(['digests' => [$upload]])['chain'])->reason);
    }

    public function testRefusesAKeyThatIsNotEc(): void
    {
        $result = $this->verify($this->chain(['rsaKey' => true])['chain']);

        self::assertSame(AttestationResult::INVALID, $result->result);
        self::assertSame('key-not-ec', $result->reason);
    }

    public function testRefusesAnotherChallenge(): void
    {
        $chain = $this->factory->androidChain('another challenge', $this->identity->androidPackage, $this->identity->androidSigningDigests[0]);

        self::assertSame('challenge', $this->verify($chain['chain'])->reason);
    }

    public function testRefusesBrokenAndForeignChains(): void
    {
        $chain = $this->chain()['chain'];
        $other = (new AttestationFactory())->androidChain(self::CHALLENGE, $this->identity->androidPackage, $this->identity->androidSigningDigests[0]);

        self::assertSame('chain-signature', $this->verify([$chain[0], ...array_slice($other['chain'], 1)])->reason);
        self::assertSame('chain-root', $this->verify($other['chain'])->reason);
        self::assertSame('chain-root', $this->verify(array_slice($chain, 0, -1))->reason);
        self::assertSame('chain-length', $this->verify([$chain[0]])->reason);
        self::assertSame(AttestationResult::INVALID, $this->verify(['not a certificate', $chain[1]])->result);
    }

    /** A foreign app signs a certificate of its own choosing with a Keystore key of its own. */
    public function testRefusesAKeyDescriptionAboveTheKeysCertificate(): void
    {
        foreach ([true, false] as $rkp) {
            $foreign = $this->factory->androidChain('its own challenge', 'org.example.copy', str_repeat('ab', 32), ['rkp' => $rkp]);
            $forged = $this->factory->forgedOnTopOf($foreign, self::CHALLENGE, $this->identity->androidPackage, $this->identity->androidSigningDigests[0]);

            $result = $this->verify($forged);

            self::assertSame(AttestationResult::INVALID, $result->result);
            self::assertSame('key-description-above-key', $result->reason);
            self::assertNull($result->publicKey);
        }
    }

    public function testRkpChainsMustBeCurrentFactoryChainsNot(): void
    {
        $later = time() + 40 * 86400;
        $list = RevocationList::fromSerials([], $later);

        $rkp = $this->chain(['rkp' => true]);
        self::assertSame('chain-expired', $this->verify($rkp['chain'], $list, false, $later)->reason);

        $factory = $this->chain(['rkp' => false]);
        self::assertTrue($this->verify($factory['chain'], $list, false, $later)->isValid());
    }

    public function testRevocationAndTheAgeOfTheList(): void
    {
        $factory = $this->chain(['rkp' => false])['chain'];
        $serial = Certificate::fromDer($factory[1])->serialHex();

        $revoked = $this->verify($factory, RevocationList::fromSerials([strtoupper('00' . $serial)], time()));
        self::assertSame(AttestationResult::REVOKED, $revoked->result);
        self::assertNull($revoked->publicKey);

        $stale = RevocationList::fromSerials([], time() - 8 * 86400);
        self::assertSame(AttestationResult::OUTDATED, $this->verify($factory, $stale)->result);
        self::assertSame(AttestationResult::OUTDATED, $this->verify($factory, null)->result);
        self::assertTrue($this->verify($this->chain(['rkp' => true])['chain'], $stale)->isValid());
    }

    public function testRkpOnlyRefusesFactoryChains(): void
    {
        $list = RevocationList::fromSerials([], time());

        self::assertSame('factory-chain-refused', $this->verify($this->chain(['rkp' => false])['chain'], $list, true)->reason);
        self::assertTrue($this->verify($this->chain(['rkp' => true])['chain'], $list, true)->isValid());
    }

    /**
     * @param array<string, mixed> $options
     * @return array{chain: list<string>, key: \OpenSSLAsymmetricKey}
     */
    private function chain(array $options = []): array
    {
        return $this->factory->androidChain(self::CHALLENGE, $this->identity->androidPackage, $this->identity->androidSigningDigests[0], $options);
    }

    /** @param list<string> $chain */
    private function verify(array $chain, ?RevocationList $list = null, bool $rkpOnly = false, ?int $now = null): AttestationResult
    {
        $now ??= time();
        $list = func_num_args() >= 2 ? $list : RevocationList::fromSerials([], $now);
        return (new KeyAttestationVerifier($this->identity, $this->factory->anchors()))->verify($chain, self::CHALLENGE, $now, $list, $rkpOnly);
    }
}
