<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * What root manages for the institution, with the app closed to privileged
 * accounts (the default): the logo from the configuration, and the notices
 * under Admin → System → "Stud.App".
 */
final class OperatorPagesTest extends E2ETestCase
{
    private const CONFIGURATION = 'dispatch.php/admin/configuration/configuration';

    private static string $jar = '';

    /** root signs in once: the web login is limited per person. */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$jar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        self::signInAsRoot(self::$jar);
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
    }

    public static function tearDownAfterClass(): void
    {
        @unlink(self::$jar);
    }

    public function testTheConfigurationLeadsToTheLogo(): void
    {
        $configuration = $this->page(self::CONFIGURATION);
        self::assertStringContainsString('Logo für die App verwalten', $configuration->body);
        self::assertMatchesRegularExpression('~href="[^"]*plugins\.php/appconnect/logo/index[^"]*"[^>]*data-dialog|data-dialog[^>]*href="[^"]*plugins\.php/appconnect/logo/index~', $configuration->body, 'opens as a dialog');
        self::assertStringContainsString('Logo für die App', $this->page('plugins.php/appconnect/logo/index')->body);

        self::assertStringContainsString('Logo für die App verwalten', $this->page('plugins.php/appconnect/manage/statistics')->body);

        $other = $this->page('dispatch.php/admin/configuration/user_configuration');
        self::assertStringNotContainsString('Logo für die App verwalten', $other->body);
    }

    public function testTheLogoFollowsAnUploadAndItsRemovalAndReturnsToTheConfiguration(): void
    {
        $uploaded = $this->upload($this->logo()->csrfToken(), __DIR__ . '/../Fixtures/logo/logo.png');
        self::assertSame(302, $uploaded->status, $uploaded->body);
        self::assertStringContainsString(self::CONFIGURATION, (string) $uploaded->header('Location'));
        self::assertStringContainsString('Das Logo wurde hochgeladen.', $this->page(self::CONFIGURATION)->body);
        $logo = $this->logo();
        self::assertMatchesRegularExpression('/Hochgeladen am \d\d\.\d\d\.\d{4} \d\d:\d\d \(PNG, 64 × 48 Pixel\)/', $logo->body);

        $removed = self::request('POST', self::url('plugins.php/appconnect/logo/remove'), [
            'security_token' => $logo->csrfToken(),
            'remove_logo' => '',
        ], [], self::$jar);
        self::assertSame(302, $removed->status, $removed->body);
        self::assertStringNotContainsString('Hochgeladen am', $this->logo()->body);
    }

    public function testRootIsToldWhileACoreKeyIsMissing(): void
    {
        self::assertStringNotContainsString('Die App kann sich nicht anmelden', $this->page('plugins.php/appconnect/manage/statistics')->body);

        self::hideCoreKey(true, 'encryption_key.php');
        try {
            $page = $this->page('plugins.php/appconnect/manage/statistics');
        } finally {
            self::hideCoreKey(false, 'encryption_key.php');
        }

        self::assertStringContainsString('Die App kann sich nicht anmelden', $page->body);
        self::assertStringNotContainsString('encryption_key.php', $page->body, 'no file names on the page');
        self::assertStringNotContainsString('config/oauth2', $page->body, 'no paths on the page');
        self::assertStringContainsString('Fehlerbehebung', $page->body);
    }

    public function testTheErrorLogIsBoundedAndSearchedByReference(): void
    {
        self::helper('clear-errors');
        $tokens = self::pair(self::AUTOR);
        $wrong = static fn (): Response => self::request(
            'GET',
            self::url('jsonapi.php/v1/app-connect/user-events?filter[timestamp]=notatime'),
            null,
            ['Authorization: Bearer ' . $tokens['access_token']]
        );
        $reference = (string) ($wrong()->json()['errors'][0]['id'] ?? '');
        self::assertMatchesRegularExpression('/^[0-9a-f]{10}$/', $reference);
        for ($i = 0; $i < 20 && self::helper('errors')['errors'] === []; $i++) {
            usleep(100000);
        }

        self::assertStringContainsString('<code>' . $reference . '</code>', $this->page('plugins.php/appconnect/manage/errors?reference=' . $reference)->body);
        self::assertStringContainsString('Zu dieser Referenz gibt es keinen Eintrag.', $this->page('plugins.php/appconnect/manage/errors?reference=zzz')->body);

        self::helper('log-errors', '50');
        $full = $wrong();
        self::assertSame(400, $full->status);
        self::assertArrayNotHasKey('id', $full->json()['errors'][0], 'no reference for an error that is not logged');
        self::helper('clear-errors');
    }

    public function testNoReferenceWhileNothingIsLogged(): void
    {
        $tokens = self::pair(self::AUTOR);
        self::helper('config', 'APP_CONNECT_STATISTICS_RETENTION_DAYS', '0');
        try {
            $error = self::request(
                'GET',
                self::url('jsonapi.php/v1/app-connect/user-events?filter[timestamp]=notatime'),
                null,
                ['Authorization: Bearer ' . $tokens['access_token']]
            );
            self::assertSame(400, $error->status);
            self::assertArrayNotHasKey('id', $error->json()['errors'][0]);
            self::assertStringNotContainsString('In den letzten', $this->page('plugins.php/appconnect/manage/statistics')->body);
        } finally {
            self::helper('config', 'APP_CONNECT_STATISTICS_RETENTION_DAYS', '90');
        }
    }

    private function logo(): Response
    {
        return $this->page('plugins.php/appconnect/logo/index');
    }

    private function page(string $path): Response
    {
        $page = self::request('GET', self::url($path), null, [], self::$jar);
        self::assertSame(200, $page->status, $path . ' ' . $page->header('Location'));
        return $page;
    }

    private function upload(string $token, string $file): Response
    {
        $curl = curl_init(self::url('plugins.php/appconnect/logo/upload'));
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'security_token' => $token,
                'upload_logo' => '',
                'logo' => new \CURLFile($file, 'image/png', 'logo.png'),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_COOKIEFILE => self::$jar,
            CURLOPT_COOKIEJAR => self::$jar,
        ]);
        $raw = (string) curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $location = (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL);
        unset($curl);
        return new Response($status, ['location' => $location], substr($raw, $headerSize));
    }
}
