<?php

declare(strict_types=1);

namespace NolvikoExt\GoogleAnalytics;

use Closure;
use Nolviko\Core\Http\CspNonce;
use Nolviko\Core\Http\ThemeRequest;
use Nolviko\Core\View\SafeHtml;
use Nolviko\Modules\Users\Http\RequestSubject;

/**
 * The Google tag (gtag.js) for one page (2026-11-26): the loader and a short inline setup, both with the page's
 * CSP nonce. Values are JSON-encoded with HTML characters escaped, so nothing in the settings can end the script.
 * The output is the same for every guest, so guest pages stay in the render cache.
 */
final class GaTag
{
    public const SOURCES = [
        'script-src' => ['https://*.googletagmanager.com'],
        'connect-src' => ['https://*.google-analytics.com', 'https://*.analytics.google.com',
            'https://*.googletagmanager.com'],
        'img-src' => ['https://*.google-analytics.com', 'https://*.googletagmanager.com'],
    ];

    private const JSON = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;

    /**
     * @param array<string, mixed> $settings GaSettings::$data
     * @param 'guest'|'member'|'admin' $viewer
     * @param string $path The request path (the admin area is never measured).
     */
    public static function render(array $settings, string $nonce, string $viewer, string $path): SafeHtml
    {
        $id = (string) ($settings['measurement_id'] ?? '');
        if (
            !GaSettings::validId($id) || self::adminArea($path)
            || ($viewer === 'admin' && ($settings['exclude_admins'] ?? true))
            || ($viewer !== 'guest' && ($settings['exclude_members'] ?? false))
        ) {
            return new SafeHtml('');
        }

        $attribute = htmlspecialchars($nonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $config = ['send_page_view' => true];
        if (!($settings['signals'] ?? false)) {
            $config['allow_google_signals'] = false;
            $config['allow_ad_personalization_signals'] = false;
        }
        if ($settings['debug'] ?? false) {
            $config['debug_mode'] = true;
        }
        $script = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}';
        if ($settings['consent_mode'] ?? false) {
            // Consent Mode v2: nothing is stored until a consent banner calls gtag('consent','update',...).
            $script .= "gtag('consent','default'," . json_encode([
                'ad_storage' => 'denied', 'ad_user_data' => 'denied', 'ad_personalization' => 'denied',
                'analytics_storage' => 'denied', 'wait_for_update' => 500,
            ], self::JSON) . ');';
        }
        $script .= "gtag('js',new Date());";
        if ($settings['member_property'] ?? true) {
            $script .= "gtag('set','user_properties'," . json_encode(['visitor_type' => $viewer === 'guest'
                ? 'guest' : 'member'], self::JSON) . ');';
        }
        $script .= "gtag('config'," . json_encode($id, self::JSON) . ',' . json_encode($config, self::JSON) . ');';

        $loader = 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($id);
        if ($settings['respect_dnt'] ?? true) {
            // 1.1.0: with Do Not Track or Global Privacy Control nothing is loaded and nothing is sent to Google.
            // The loader is added by the setup script (its host is allowed by the extension's CSP source).
            return new SafeHtml('<script nonce="' . $attribute . '">(function(){var n=navigator;'
                . 'if(n.globalPrivacyControl||n.doNotTrack==="1"||window.doNotTrack==="1")return;'
                . 'var s=document.createElement("script");s.async=true;s.src=' . json_encode($loader, self::JSON)
                . ';s.nonce=' . json_encode($nonce, self::JSON) . ';document.head.appendChild(s);' . $script
                . 'window.gtag=gtag;})();</script>' . "\n");
        }

        return new SafeHtml('<script async src="' . htmlspecialchars($loader, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '" nonce="' . $attribute . '"></script>' . "\n" . '<script nonce="' . $attribute . '">' . $script
            . '</script>' . "\n");
    }

    /**
     * The tag for the current request: guest, member or administrator from the request's subject.
     *
     * @param array<string, mixed> $settings
     * @param Closure(): RequestSubject $subjects
     */
    public static function forRequest(
        array $settings,
        CspNonce $nonce,
        ThemeRequest $request,
        Closure $subjects,
    ): SafeHtml {
        $current = $request->request;
        if ($current === null) {
            return new SafeHtml('');
        }
        $subject = $subjects()->of($current);
        $viewer = $subject->userId === null ? 'guest' : ($subject->allows('admin.access') ? 'admin' : 'member');

        return self::render($settings, $nonce->value, $viewer, $current->getPathInfo());
    }

    public static function adminArea(string $path): bool
    {
        return preg_match('~(?:^|/)admin(?:/|$)~', $path) === 1;
    }
}
