<?php

declare(strict_types=1);

namespace NolvikoExt\GoogleAnalytics\Tests;

use Nolviko\Core\Http\CspNonce;
use NolvikoExt\GoogleAnalytics\GaSettings;
use NolvikoExt\GoogleAnalytics\GaTag;
use PHPUnit\Framework\TestCase;

/**
 * Run from the workspace root (not part of the ZIP):
 *   php dev/vendor/bin/phpunit --bootstrap dev/vendor/autoload.php extensions-src/nolviko/google_analytics/tests
 */
final class GaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/src/GaSettings.php';
        require_once dirname(__DIR__) . '/src/GaTag.php';
    }

    public function testTagCarriesNonceAndEscapedConfig(): void
    {
        $settings = ['measurement_id' => 'G-ABC1234', 'respect_dnt' => false] + GaSettings::DEFAULTS;
        $html = GaTag::render($settings, 'n0"nce', 'guest', '/')->html;

        self::assertStringContainsString('gtag/js?id=G-ABC1234" nonce="n0&quot;nce"', $html);
        self::assertStringContainsString('gtag(\'config\',"G-ABC1234"', $html);
        self::assertStringContainsString('"allow_google_signals":false', $html);
        self::assertStringContainsString('"visitor_type":"guest"', $html);
        self::assertStringNotContainsString('consent', $html);
    }

    public function testDoNotTrackSkipsTheTagInTheBrowser(): void
    {
        $html = GaTag::render(['measurement_id' => 'G-ABC1234'] + GaSettings::DEFAULTS, 'n0"nce', 'guest', '/')
            ->html;

        self::assertStringStartsWith('<script nonce="n0&quot;nce">(function(){', $html);
        self::assertStringContainsString('globalPrivacyControl', $html);
        self::assertStringContainsString('s.nonce="n0\u0022nce"', $html);
        self::assertStringNotContainsString('<script async', $html);
        self::assertStringContainsString('window.gtag=gtag', $html);
    }

    public function testExclusionsAndAdminArea(): void
    {
        $settings = ['measurement_id' => 'G-ABC1234'] + GaSettings::DEFAULTS;

        self::assertSame('', GaTag::render($settings, 'n', 'admin', '/')->html);
        self::assertNotSame('', GaTag::render($settings, 'n', 'member', '/')->html);
        self::assertSame('', GaTag::render(['exclude_members' => true] + $settings, 'n', 'member', '/')->html);
        self::assertSame('', GaTag::render($settings, 'n', 'guest', '/admin/settings')->html);
        self::assertSame('', GaTag::render($settings, 'n', 'guest', '/ext/nolviko/seo/admin')->html);
        self::assertSame('', GaTag::render(['measurement_id' => 'UA-1'] + $settings, 'n', 'guest', '/')->html);
    }

    public function testConsentModeDeniesByDefault(): void
    {
        $html = GaTag::render(
            ['measurement_id' => 'G-ABC1234', 'consent_mode' => true] + GaSettings::DEFAULTS,
            'n',
            'guest',
            '/'
        )->html;

        self::assertStringContainsString('"analytics_storage":"denied"', $html);
        self::assertLessThan(strpos($html, "gtag('config'"), strpos($html, "gtag('consent'"));
    }

    public function testSettingsAreCleanedAndHostsAreValidCsp(): void
    {
        $directory = sys_get_temp_dir() . '/nolviko-ga-' . bin2hex(random_bytes(4));
        mkdir($directory);
        GaSettings::load($directory)->save(['measurement_id' => ' g-abc1234 ', 'debug' => 'yes']);
        $loaded = GaSettings::load($directory);
        array_map('unlink', glob($directory . '/*') ?: []);
        rmdir($directory);

        self::assertSame('G-ABC1234', $loaded->data['measurement_id']);
        self::assertFalse($loaded->data['debug']);
        foreach (GaTag::SOURCES as $directive => $sources) {
            foreach ($sources as $source) {
                self::assertTrue(CspNonce::validSource($directive, $source), $source);
            }
        }
    }
}
