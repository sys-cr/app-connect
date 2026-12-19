<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\E2E;

/**
 * "Stud.App Verbindung" for root: the logo box with its messages, the
 * legal notice in the help bar and the pairing code (#31).
 */
final class ConnectPageTest extends E2ETestCase
{
    private string $cookieJar = '';

    protected function setUp(): void
    {
        $this->cookieJar = (string) tempnam(sys_get_temp_dir(), 'app-connect-e2e');
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'true');
        self::signInAsRoot($this->cookieJar);
    }

    protected function tearDown(): void
    {
        self::helper('config', 'APP_CONNECT_WEB_LOGIN_PRIVILEGED', 'false');
        @unlink($this->cookieJar);
    }

    public function testTheConfiguredDisclaimerShowsOnThePage(): void
    {
        $notice = 'Die Stud.App ist eine Drittanwendung und keine Einrichtung der Hochschule.';
        self::assertStringNotContainsString($notice, $this->page()->body, 'no notice without configuration');
        self::helper('config', 'APP_CONNECT_DISCLAIMER', $notice);
        try {
            self::assertStringContainsString($notice, $this->page()->body);
        } finally {
            self::helper('config', 'APP_CONNECT_DISCLAIMER', '');
        }
    }

    public function testTheLogoBoxFollowsAnUploadAndItsRemoval(): void
    {
        $page = $this->page();
        self::assertStringContainsString('Logo für die App', $page->body);
        self::assertStringContainsString('app-connect wurde von Bodo Steffen', $page->body, 'the notice in the help bar');

        $uploaded = $this->upload($page->csrfToken(), __DIR__ . '/../Fixtures/logo/logo.png');
        self::assertSame(302, $uploaded->status, $uploaded->body);
        $page = $this->page();
        self::assertMatchesRegularExpression('/Hochgeladen am \d\d\.\d\d\.\d{4} \d\d:\d\d \(PNG, 64 × 48 Pixel\)/', $page->body);
        self::assertStringContainsString('messagebox_success', $page->body);

        $removed = self::request('POST', self::url('plugins.php/appconnect/logo/remove'), [
            'security_token' => $page->csrfToken(),
            'remove_logo' => '',
        ], [], $this->cookieJar);
        self::assertSame(302, $removed->status, $removed->body);
        self::assertStringNotContainsString('Hochgeladen am', $this->page()->body);
    }

    public function testRootIsToldWhileACoreKeyIsMissing(): void
    {
        self::assertStringNotContainsString('Die App kann sich nicht anmelden', $this->page()->body);

        self::hideCoreKey(true, 'encryption_key.php');
        try {
            $page = $this->page();
        } finally {
            self::hideCoreKey(false, 'encryption_key.php');
        }

        self::assertStringContainsString('Die App kann sich nicht anmelden', $page->body);
        self::assertStringNotContainsString('encryption_key.php', $page->body, 'no file names on the page');
        self::assertStringNotContainsString('config/oauth2', $page->body, 'no paths on the page');
        self::assertStringContainsString('Fehlerbehebung', $page->body);
    }

    public function testANewCodeCountsDownFromTheController(): void
    {
        $created = self::request('POST', self::url('plugins.php/appconnect/connect/create_code'), [
            'security_token' => $this->page()->csrfToken(),
            'create' => '',
        ], [], $this->cookieJar);

        self::assertSame(200, $created->status, $created->body);
        self::assertMatchesRegularExpression('/data-expires-in="(29\d|300)"/', $created->body);
        self::assertStringContainsString('data-text-waiting="Wartet auf die App … noch %s"', $created->body);
        self::assertMatchesRegularExpression('~<script defer="" src="[^"]+/assets/js/connect\.js\?v=[^"]+">~', $created->body);
        self::assertDoesNotMatchRegularExpression('~<script>\s*\(function~', $created->body, 'no inline script of the plugin');
    }

    private function page(): Response
    {
        $page = self::request('GET', self::url('plugins.php/appconnect/connect'), null, [], $this->cookieJar);
        self::assertSame(200, $page->status, (string) $page->header('Location'));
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
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_COOKIEJAR => $this->cookieJar,
        ]);
        $raw = (string) curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        unset($curl);
        return new Response($status, [], substr($raw, $headerSize));
    }

    /** A web session of root through the web login of the app. */
}
