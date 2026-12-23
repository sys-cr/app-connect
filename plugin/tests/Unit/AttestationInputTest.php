<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Attestation\AttestationInput;
use AppConnect\Attestation\AttestationResult;
use AppConnect\Attestation\Base64Url;
use AppConnect\Attestation\DeviceKey;
use AppConnect\Attestation\InMemoryChallengeStore;
use PHPUnit\Framework\TestCase;

/** The form fields of attestations and refresh signatures, and what a device row keeps. */
final class AttestationInputTest extends TestCase
{
    public function testBase64UrlWithoutPadding(): void
    {
        self::assertSame('-_8', Base64Url::encode("\xFB\xFF"));
        self::assertSame("\xFB\xFF", Base64Url::decode('-_8'));
        self::assertSame("\xFB\xFF", Base64Url::decode('-_8='));
        self::assertNull(Base64Url::decode('+/8'));
        self::assertNull(Base64Url::decode(['x']));
    }

    public function testAnAndroidChainIsSplitAtTheDots(): void
    {
        $input = AttestationInput::attestation([
            'attestation_format' => 'android-key',
            'attestation_challenge' => Base64Url::encode('c'),
            'attestation' => Base64Url::encode('leaf') . '.' . Base64Url::encode('root'),
        ]);

        self::assertNotNull($input);
        self::assertSame(['leaf', 'root'], $input->chain);
        self::assertSame('c', $input->challengeBytes());
        self::assertNull($input->keyId);
    }

    public function testMalformedAttestationsAreNull(): void
    {
        $valid = ['attestation_format' => 'apple-appattest', 'attestation_challenge' => 'Yw', 'attestation' => 'AAAA', 'attestation_key_id' => 'a2V5'];
        self::assertNotNull(AttestationInput::attestation($valid));

        foreach ([
            ['attestation_format' => 'packed'],
            ['attestation_key_id' => null],
            ['attestation_challenge' => str_repeat('A', 65)],
            ['attestation' => ''],
            ['attestation' => 'not base64!'],
        ] as $change) {
            self::assertNull(AttestationInput::attestation(array_merge($valid, $change)), json_encode($change));
        }
        self::assertNull(AttestationInput::attestation([
            'attestation_format' => 'android-key', 'attestation_challenge' => 'Yw', 'attestation' => 'AAAA..AAAA',
        ]));
        self::assertTrue(AttestationInput::isPresent(['attestation' => 'x']));
        self::assertFalse(AttestationInput::isPresent(['device_id' => 'x']));
    }

    public function testRefreshSignatures(): void
    {
        self::assertSame(
            ['format' => 'android-key', 'time' => 1766491200, 'proof' => 'sig'],
            AttestationInput::proof(['device_proof_format' => 'android-key', 'device_proof_time' => '1766491200', 'device_proof' => Base64Url::encode('sig')])
        );
        self::assertNull(AttestationInput::proof(['device_proof_format' => 'android-key', 'device_proof_time' => '-1', 'device_proof' => 'c2ln']));
        self::assertNull(AttestationInput::proof(['device_proof_format' => 'android-key', 'device_proof_time' => '1', 'device_proof' => '']));
        self::assertTrue(AttestationInput::hasProof(['device_proof' => 'x']));
    }

    public function testADeviceKeyRoundTripsThroughItsColumns(): void
    {
        $key = new DeviceKey(AttestationResult::FORMAT_APPLE, 'apple', "\x30\x59binary", 'a2V5', 3, 1766491200);

        $columns = $key->columns();
        self::assertSame(base64_encode("\x30\x59binary"), $columns['attest_public_key']);
        self::assertEquals($key, DeviceKey::fromColumns($columns));
        self::assertNull(DeviceKey::fromColumns(['attest_format' => null]));
        self::assertNull(DeviceKey::fromColumns(['attest_format' => 'android-key', 'attest_public_key' => '%%']));
    }

    public function testIssuedChallengesWorkOnce(): void
    {
        $store = new InMemoryChallengeStore();
        $challenge = $store->issue(1000);

        self::assertSame(32, strlen((string) Base64Url::decode($challenge)));
        self::assertFalse($store->consume($challenge, 1301));
        self::assertTrue($store->consume($challenge, 1300));
        self::assertFalse($store->consume($challenge, 1300));
        self::assertSame(1, $store->purge(1301));
    }
}
