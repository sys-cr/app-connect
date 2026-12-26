<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\OAuth2;

use AppConnect\AfterResponse;
use AppConnect\Devices\DeviceRecord;
use AppConnect\Devices\DeviceService;
use AppConnect\Devices\TokenLedger;
use AppConnect\Devices\TokenLineage;
use AppConnect\Mail\ConnectedMail;
use AppConnect\Pairing\PairingService;
use AppConnect\RateLimit\Limits;
use AppConnect\RateLimit\RateLimiter;
use AppConnect\RateLimit\DatabaseCounterStore;
use AppConnect\Runtime;
use AppConnect\Settings\Settings;
use DateInterval;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;

/**
 * The authorization server behind the plugin's token endpoint: the core
 * server with its keys and repositories, the authorization code grant with the
 * rule who may use the app, the refresh grant replaced by the lineage-aware
 * one and the pairing grant added; all three check the instance's app
 * attestation. Enabling a grant hands it the core's client repository, so the
 * plugin's own ({@see AppClientRepository}) is set after that.
 */
final class TokenServer
{
    public static function create(Settings $settings, string $clientAddress): AuthorizationServer
    {
        $container = new \Studip\OAuth2\Container();
        $server = $container->get(AuthorizationServer::class);
        $refreshTokens = $container->get(RefreshTokenRepositoryInterface::class);
        $ledger = new TokenLedger();
        $devices = new DeviceService($ledger, (string) $settings->clientId());
        $clients = new AppClientRepository((string) $settings->clientId());

        // Ten minutes for the code and PKCE, as the core sets up this grant.
        $authCode = new GatedAuthCodeGrant(
            $container->get(AuthCodeRepositoryInterface::class),
            $refreshTokens,
            new DateInterval('PT10M')
        );
        $authCode->setRefreshTokenTTL(new DateInterval('P1M'));
        $mail = static function (string $userId, DeviceRecord $device): void {
            AfterResponse::run(static fn () => ConnectedMail::send($userId, $device));
        };
        $attestation = Runtime::attestationPolicy($settings);
        $authCode->withDevices($attestation, $devices, $mail);
        $server->enableGrantType($authCode, new DateInterval('PT1H'));
        $authCode->setClientRepository($clients);

        $refresh = new LineageRefreshTokenGrant($refreshTokens, new TokenLineage($ledger), $devices, $attestation);
        $refresh->setRefreshTokenTTL(new DateInterval('P1M'));
        $server->enableGrantType($refresh, new DateInterval('PT1H'));
        $refresh->setClientRepository($clients);

        $server->enableGrantType(
            new PairingGrant(
                $refreshTokens,
                $settings,
                new PairingService(),
                $devices,
                new RateLimiter(new DatabaseCounterStore(), Limits::pairingFailures(), $settings->rateLimitKey()),
                $clientAddress,
                $mail,
                $attestation
            ),
            new DateInterval('PT1H')
        );
        return $server;
    }
}
