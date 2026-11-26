<?php

declare(strict_types=1);

/*
 * Nolviko Google Analytics extension (2026-11-26, PLG-05b): adds the GA4 Google tag (gtag.js) to every public
 * page, with the CSP nonce and the needed Google hosts. Settings only in the admin panel.
 */

use Doctrine\DBAL\Connection;
use Nolviko\Core\Container\Lazy;
use Nolviko\Core\Extensions\ExtensionContext;
use Nolviko\Core\Extensions\ExtensionProvider;
use Nolviko\Core\Http\CspNonce;
use Nolviko\Core\Http\ErrorResponder;
use Nolviko\Core\Http\ThemeRequest;
use Nolviko\Core\Locale\MessageTranslator;
use Nolviko\Core\Routing\RouteDefinition;
use Nolviko\Core\Routing\Router;
use Nolviko\Core\Session\CsrfTokens;
use Nolviko\Core\Session\Session;
use Nolviko\Core\View\SafeHtml;
use Nolviko\Core\View\TemplateRenderer;
use Nolviko\Modules\Admin\Http\AdminSession;
use Nolviko\Modules\Admin\Infrastructure\DbalAdminAudit;
use Nolviko\Modules\Permissions\Domain\PermissionDefinition;
use Nolviko\Modules\Permissions\Domain\PermissionType;
use Nolviko\Modules\Users\Http\RequestSubject;
use NolvikoExt\GoogleAnalytics\AdminHandler;
use NolvikoExt\GoogleAnalytics\GaSettings;
use NolvikoExt\GoogleAnalytics\GaTag;

require_once __DIR__ . '/GaSettings.php';
require_once __DIR__ . '/GaTag.php';
require_once __DIR__ . '/AdminHandler.php';

return new class implements ExtensionProvider {
    public function register(ExtensionContext $context): void
    {
        $directory = $context->storage();
        $settings = GaSettings::load($directory);

        if ($settings->active()) {
            $context->contentSecurity(GaTag::SOURCES);
            $context->service(
                'nolviko.google_analytics.tag',
                static fn(CspNonce $nonce, ThemeRequest $request, Closure $subjects): Closure
                    => static fn(): SafeHtml => GaTag::forRequest($settings->data, $nonce, $request, $subjects),
                [CspNonce::class, ThemeRequest::class, new Lazy(RequestSubject::class)],
            );
            $tag = $context->lazy('nolviko.google_analytics.tag');
            // Same output for every guest on a page: the guest render cache stays on.
            $context->slot('layout.head', static fn(array $slot): SafeHtml => $tag()(), true);
        }

        $context->permission(new PermissionDefinition(
            'nolviko.google_analytics.manage',
            PermissionType::Bool,
            default: true,
        ));
        $context->route(
            new RouteDefinition(
                AdminHandler::ROUTE,
                '/ext/nolviko/google-analytics/admin',
                ['GET', 'POST'],
                requiresHttps: true,
            ),
            'nolviko.google_analytics.manage',
            static fn(
                MessageTranslator $translator,
                TemplateRenderer $views,
                RequestSubject $subjects,
                AdminSession $admin,
                CsrfTokens $csrf,
                Router $router,
                Session $session,
                Connection $db,
                ErrorResponder $errors,
            ): AdminHandler => new AdminHandler(
                $translator,
                $views,
                $subjects,
                $admin,
                $csrf,
                $router,
                $session,
                new DbalAdminAudit($db),
                $errors,
                static fn(): GaSettings => GaSettings::load($directory),
            ),
            [
                MessageTranslator::class, TemplateRenderer::class, RequestSubject::class, AdminSession::class,
                CsrfTokens::class, Router::class, Session::class, Connection::class, ErrorResponder::class,
            ],
        );
        $context->adminPage(AdminHandler::ROUTE);
    }
};
