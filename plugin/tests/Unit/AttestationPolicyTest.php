<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Attestation\AppAttestVerifier;
use AppConnect\Attestation\AppIdentity;
use AppConnect\Attestation\AttestationPolicy;
use AppConnect\Attestation\AttestationRefused;
use AppConnect\Attestation\AttestationResult;
use AppConnect\Attestation\Base64Url;
use AppConnect\Attestation\DeviceKey;
use AppConnect\Attestation\DeviceProof;
use AppConnect\Attestation\InMemoryChallengeStore;
use AppConnect\Attestation\KeyAttestationVerifier;
use AppConnect\Attestation\RevocationList;
use AppConnect\Tests\Support\AttestationFactory;
use AppConnect\Usage\AttestationCount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The modes off, observe and enforce against valid, missing and invalid attestations and refresh signatures. */
final class AttestationPolicyTest extends TestCase
{
    private const CHALLENGE = 'q2xsZW5nZS1vZi10aGlydHktdHdvLWJ5dGVzLWhlcmU';
    private const CLIENT = 'client-7';
    private const TOKEN = 'def502001234';

    private AttestationFactory $factory;
    private InMemoryChallengeStore $challenges;
    /** @var list<array{string, string, string, bool}> point, result, chain, refused */
    private array $counted = [];
    private int $now;

    protected function setUp(): void
    {
        $this->factory = new AttestationFactory();
        $this->challenges = new InMemoryChallengeStore();
        $this->now = time();
        $this->challenges->add(self::CHALLENGE, $this->now + 300);
    }

    public function testOffChecksAndCountsNothing(): void
    {
        $policy = $this->policy(AttestationPolicy::OFF);

        self::assertNull($policy->attest(AttestationPolicy::POINT_PAIRING, ['attestation' => 'x']));
        $check = $policy->refresh([], self::CLIENT, self::TOKEN, null);
        self::assertNull($check->newKey);
        self::assertNull($check->counter);
        self::assertSame([], $this->counted);
    }

    /** @return iterable<string, array{string}> */
    public static function modes(): iterable
    {
        yield 'observe' => [AttestationPolicy::OBSERVE];
        yield 'enforce' => [AttestationPolicy::ENFORCE];
    }

    #[DataProvider('modes')]
    public function testAValidAttestationGivesAKeyToBind(string $mode): void
    {
        $key = $this->policy($mode)->attest(AttestationPolicy::POINT_PAIRING, $this->androidParams());

        self::assertNotNull($key);
        self::assertSame(AttestationResult::FORMAT_ANDROID, $key->format);
        self::assertSame(AttestationResult::CHAIN_RKP, $key->chain);
        self::assertSame($this->now, $key->attestedAt);
        self::assertSame([['pairing', 'valid', 'rkp', false]], $this->counted);
    }

    public function testAnAppleAttestationIsCheckedAgainstTheHashOfTheChallenge(): void
    {
        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, hash('sha256', (string) Base64Url::decode(self::CHALLENGE), true));

        $key = $this->policy(AttestationPolicy::ENFORCE)->attest(AttestationPolicy::POINT_CODE, [
            'attestation_format' => 'apple-appattest',
            'attestation_challenge' => self::CHALLENGE,
            'attestation' => Base64Url::encode($attestation['object']),
            'attestation_key_id' => $attestation['keyId'],
        ]);

        self::assertNotNull($key);
        self::assertSame($attestation['keyId'], $key->keyId);
        self::assertSame(0, $key->counter);
        self::assertSame([['code', 'valid', 'apple', false]], $this->counted);
    }

    public function testObserveNeverRefuses(): void
    {
        $policy = $this->policy(AttestationPolicy::OBSERVE);

        self::assertNull($policy->attest(AttestationPolicy::POINT_PAIRING, []));
        self::assertNull($policy->attest(AttestationPolicy::POINT_CODE, ['attestation_format' => 'android-key', 'attestation' => '!']));
        self::assertSame([['pairing', 'missing', 'none', false], ['code', 'invalid', 'none', false]], $this->counted);
    }

    public function testEnforceRefusesMissingAsRequiredAndTheRestAsInvalid(): void
    {
        $policy = $this->policy(AttestationPolicy::ENFORCE);

        $this->assertRefused(AttestationRefused::REQUIRED, fn () => $policy->attest(AttestationPolicy::POINT_PAIRING, []));
        $params = $this->androidParams(['packages' => ['org.example.copy']]);
        $this->assertRefused(AttestationRefused::INVALID, fn () => $policy->attest(AttestationPolicy::POINT_PAIRING, $params));
        self::assertSame([['pairing', 'missing', 'none', true], ['pairing', 'invalid', 'rkp', true]], $this->counted);
    }

    public function testAChallengeWorksOnceAndOnlyWhileValid(): void
    {
        $policy = $this->policy(AttestationPolicy::ENFORCE);
        $params = $this->androidParams();
        self::assertNotNull($policy->attest(AttestationPolicy::POINT_PAIRING, $params));

        $this->assertRefused(AttestationRefused::INVALID, fn () => $policy->attest(AttestationPolicy::POINT_PAIRING, $params));

        $this->challenges->add('ZXhwaXJlZA', $this->now - 1);
        $expired = ['attestation_challenge' => 'ZXhwaXJlZA'] + $params;
        $this->assertRefused(AttestationRefused::INVALID, fn () => $policy->attest(AttestationPolicy::POINT_PAIRING, $expired));
    }

    public function testFactoryChainsNeedACurrentRevocationListAndRkpOnlyRefusesThem(): void
    {
        $params = $this->androidParams(['rkp' => false]);

        $this->assertRefused(AttestationRefused::INVALID, fn () => $this->policy(AttestationPolicy::ENFORCE, null)->attest(AttestationPolicy::POINT_PAIRING, $params));
        self::assertSame(['pairing', 'outdated', 'factory', true], $this->counted[0]);

        $this->challenges->add(self::CHALLENGE, $this->now + 300);
        $list = RevocationList::fromSerials([], $this->now);
        $this->assertRefused(AttestationRefused::INVALID, fn () => $this->policy(AttestationPolicy::ENFORCE, $list, true)->attest(AttestationPolicy::POINT_PAIRING, $params));
    }

    public function testRefreshWithTheBoundAndroidKey(): void
    {
        $chain = $this->factory->androidChain('x', AppIdentity::ANDROID_PACKAGE, AppIdentity::ANDROID_SIGNING_DIGESTS[0]);
        $bound = new DeviceKey(AttestationResult::FORMAT_ANDROID, 'rkp', AttestationFactory::publicKeyInfo($chain['key']), null, null, 1);
        openssl_sign(DeviceProof::message(self::CLIENT, self::TOKEN, $this->now), $signature, $chain['key'], OPENSSL_ALGO_SHA256);
        $proof = ['device_proof_format' => 'android-key', 'device_proof_time' => (string) $this->now, 'device_proof' => Base64Url::encode($signature)];

        $check = $this->policy(AttestationPolicy::ENFORCE)->refresh($proof, self::CLIENT, self::TOKEN, $bound);
        self::assertNull($check->newKey);
        self::assertNull($check->counter);

        $this->assertRefused(AttestationRefused::INVALID, fn () => $this->policy(AttestationPolicy::ENFORCE)->refresh($proof, self::CLIENT, 'stolen-elsewhere', $bound));
        $this->assertRefused(AttestationRefused::REQUIRED, fn () => $this->policy(AttestationPolicy::ENFORCE)->refresh([], self::CLIENT, self::TOKEN, $bound));
        $this->policy(AttestationPolicy::OBSERVE)->refresh([], self::CLIENT, self::TOKEN, $bound);
        self::assertSame([
            ['refresh', 'valid', 'rkp', false],
            ['refresh', 'invalid', 'rkp', true],
            ['refresh', 'missing', 'none', true],
            ['refresh', 'missing', 'none', false],
        ], $this->counted);
    }

    public function testRefreshWithAnAppleAssertionReturnsTheCounter(): void
    {
        $attestation = $this->factory->appAttest(AttestationFactory::IOS_APP_ID, hash('sha256', 'c', true));
        $bound = new DeviceKey(AttestationResult::FORMAT_APPLE, 'apple', AttestationFactory::publicKeyInfo($attestation['key']), $attestation['keyId'], 4, 1);
        $hash = hash('sha256', DeviceProof::message(self::CLIENT, self::TOKEN, $this->now), true);
        $proof = [
            'device_proof_format' => 'apple-appattest',
            'device_proof_time' => (string) $this->now,
            'device_proof' => Base64Url::encode(AttestationFactory::assertion($attestation['key'], AttestationFactory::IOS_APP_ID, 5, $hash)),
        ];

        self::assertSame(5, $this->policy(AttestationPolicy::ENFORCE)->refresh($proof, self::CLIENT, self::TOKEN, $bound)->counter);
        $this->assertRefused(AttestationRefused::INVALID, fn () => $this->policy(AttestationPolicy::ENFORCE)->refresh($proof, self::CLIENT, self::TOKEN, $bound->withCounter(5)));
        $wrongFormat = ['device_proof_format' => 'android-key'] + $proof;
        $this->assertRefused(AttestationRefused::INVALID, fn () => $this->policy(AttestationPolicy::ENFORCE)->refresh($wrongFormat, self::CLIENT, self::TOKEN, $bound));
    }

    public function testADeviceWithoutAKeyMayAddOneUnderObserveOnly(): void
    {
        $check = $this->policy(AttestationPolicy::OBSERVE)->refresh($this->androidParams(), self::CLIENT, self::TOKEN, null);
        self::assertNotNull($check->newKey);
        self::assertSame(['refresh', 'valid', 'rkp', false], $this->counted[0]);

        $this->challenges->add(self::CHALLENGE, $this->now + 300);
        $params = $this->androidParams();
        $this->assertRefused(AttestationRefused::REQUIRED, fn () => $this->policy(AttestationPolicy::ENFORCE)->refresh($params, self::CLIENT, self::TOKEN, null));
    }

    public function testCountLabels(): void
    {
        $result = AttestationResult::valid('android-key', 'factory', 'k', null, null, 'unverified');

        self::assertSame(
            ['/app-connect/attestation/code/valid/factory', '/app-connect/attestation/boot/unverified'],
            AttestationCount::labels('code', $result)
        );
        self::assertSame(['/app-connect/attestation/refresh/missing/none'], AttestationCount::labels('refresh', AttestationResult::missing()));
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, string>
     */
    private function androidParams(array $options = []): array
    {
        $chain = $this->factory->androidChain(
            (string) Base64Url::decode(self::CHALLENGE),
            AppIdentity::ANDROID_PACKAGE,
            AppIdentity::ANDROID_SIGNING_DIGESTS[0],
            $options
        );
        return [
            'attestation_format' => 'android-key',
            'attestation_challenge' => self::CHALLENGE,
            'attestation' => implode('.', array_map([Base64Url::class, 'encode'], $chain['chain'])),
        ];
    }

    private function policy(string $mode, ?RevocationList $list = null, bool $rkpOnly = false): AttestationPolicy
    {
        $identity = AttestationFactory::identity();
        $anchors = $this->factory->anchors();
        return new AttestationPolicy(
            $mode,
            $rkpOnly,
            $this->challenges,
            new AppAttestVerifier($identity, $anchors),
            new KeyAttestationVerifier($identity, $anchors),
            func_num_args() >= 2 ? $list : RevocationList::fromSerials([], $this->now),
            function (string $point, AttestationResult $result, bool $refused): void {
                $this->counted[] = [$point, $result->result, $result->chain, $refused];
            },
            $this->now
        );
    }

    private function assertRefused(string $error, \Closure $check): void
    {
        try {
            $check();
            self::fail('Expected a refusal: ' . $error);
        } catch (AttestationRefused $refused) {
            self::assertSame($error, $refused->error);
        }
    }
}
