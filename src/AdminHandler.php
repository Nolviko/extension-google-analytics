<?php

declare(strict_types=1);

namespace NolvikoExt\GoogleAnalytics;

use Closure;
use InvalidArgumentException;
use Nolviko\Core\Http\ErrorResponder;
use Nolviko\Core\Http\InstallerPage;
use Nolviko\Core\Http\RouteHandler;
use Nolviko\Core\Locale\MessageTranslator;
use Nolviko\Core\Routing\CoreRoutes;
use Nolviko\Core\Routing\Router;
use Nolviko\Core\Session\CsrfTokens;
use Nolviko\Core\Session\Session;
use Nolviko\Core\View\SafeHtml;
use Nolviko\Core\View\TemplateRenderer;
use Nolviko\Modules\Admin\Http\AdminNavigation;
use Nolviko\Modules\Admin\Http\AdminSession;
use Nolviko\Modules\Admin\Infrastructure\DbalAdminAudit;
use Nolviko\Modules\Users\Http\RequestSubject;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * `/ext/nolviko/google-analytics/admin` (2026-11-26): the GA4 measurement ID and a few options, for
 * administrators only, with a password confirmation from the last 15 minutes; every change is audited.
 */
final class AdminHandler implements RouteHandler
{
    public const ROUTE = 'nolviko.google_analytics.admin';

    private const FLASH = '_nolviko_google_analytics_notice';

    private const OPTIONS = ['exclude_admins', 'exclude_members', 'respect_dnt', 'member_property', 'consent_mode',
        'signals', 'debug'];

    /** @param Closure(): GaSettings $settings */
    public function __construct(
        private readonly MessageTranslator $translator,
        private readonly TemplateRenderer $views,
        private readonly RequestSubject $subjects,
        private readonly AdminSession $admin,
        private readonly CsrfTokens $csrf,
        private readonly Router $router,
        private readonly Session $session,
        private readonly DbalAdminAudit $audit,
        private readonly ErrorResponder $errors,
        private readonly Closure $settings,
    ) {
    }

    public function handle(Request $request, array $parameters): Response
    {
        $subject = $this->subjects->of($request);
        if ($subject->userId === null || !$subject->allows('admin.access')) {
            return $subject->userId === null
                ? InstallerPage::redirect($this->router->generate(CoreRoutes::LOGIN)) : $this->errors->denied();
        }

        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->admin->isFresh()) {
                $error = $this->text('reauth');
            } else {
                try {
                    $this->save($request->request->all(), (int) $subject->userId);

                    return InstallerPage::redirect($this->router->generate(self::ROUTE));
                } catch (InvalidArgumentException) {
                    $error = $this->text('error_id');
                } catch (Throwable) {
                    $error = $this->text('error_failed');
                }
            }
        }

        $notice = $this->session->get(self::FLASH);
        $this->session->remove(self::FLASH);
        $html = $this->views->render('extensions/admin_page.twig', [
            'title' => $this->text('title'),
            'nav' => AdminNavigation::items($this->router, $this->translator, CoreRoutes::ADMIN_EXTENSIONS),
            'body' => new SafeHtml($this->body(is_string($notice) ? $notice : null, $error)),
        ]);

        return new Response($html, $error === null ? 200 : 422, [
            'Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @param array<string, mixed> $input */
    private function save(array $input, int $userId): void
    {
        $id = strtoupper(trim(is_string($input['measurement_id'] ?? null) ? $input['measurement_id'] : ''));
        if ($id !== '' && !GaSettings::validId($id)) {
            throw new InvalidArgumentException('id');
        }
        $data = ['measurement_id' => $id];
        foreach (self::OPTIONS as $option) {
            $data[$option] = ($input[$option] ?? '') === '1';
        }
        ($this->settings)()->save($data);
        $this->audit->record($userId, 'nolviko.google_analytics.saved');
        $this->session->set(self::FLASH, $this->text($id === '' ? 'turned_off' : 'saved'));
    }

    private function body(?string $notice, ?string $error): string
    {
        $settings = ($this->settings)();
        $data = $settings->data;
        $fresh = $this->admin->isFresh();
        $active = $settings->active();

        $html = ($notice === null ? '' : '<p role="status">' . $this->e($notice) . '</p>')
            . ($error === null ? '' : '<p role="alert">' . $this->e($error) . '</p>')
            . '<section class="panel panel-pad stack"><p><span class="chip ' . ($active ? 'chip-new' : 'chip-amber')
            . '">' . $this->e($this->text($active ? 'status_on' : 'status_off')) . '</span> '
            . $this->e($this->text($active ? 'status_on_help' : 'status_off_help')) . '</p>'
            . '<p class="meta">' . $this->e($this->text('privacy')) . '</p></section>'
            . '<section class="panel panel-pad stack"><h2>' . $this->e($this->text('steps_title')) . '</h2>'
            . '<ol class="stack"><li>' . $this->e($this->text('step_property'))
            . ' <a href="https://analytics.google.com/" rel="noopener noreferrer" target="_blank">'
            . 'analytics.google.com</a></li><li>' . $this->e($this->text('step_stream')) . '</li><li>'
            . $this->e($this->text('step_paste')) . '</li><li>' . $this->e($this->text('step_check'))
            . '</li></ol></section>';

        $html .= ($fresh ? '' : '<p>' . $this->e($this->text('reauth_hint')) . ' <a href="'
                . $this->e($this->router->generate(CoreRoutes::ADMIN_REAUTH)) . '">'
                . $this->e($this->translator->translate('admin.reauth.title')) . '</a></p>')
            . '<form method="post" action="' . $this->e($this->router->generate(self::ROUTE))
            . '" class="panel panel-pad stack"><input type="hidden" name="' . $this->e(CsrfTokens::FIELD)
            . '" value="' . $this->e($this->csrf->token()) . '">'
            . '<p><label for="ga-id">' . $this->e($this->text('measurement_id')) . '</label>'
            . '<input id="ga-id" name="measurement_id" type="text" maxlength="20" spellcheck="false" autocomplete="off"'
            . ' pattern="[Gg]-[A-Za-z0-9]{4,16}" placeholder="G-XXXXXXXXXX" value="'
            . $this->e($data['measurement_id']) . '"><span class="hint">' . $this->e($this->text('measurement_hint'))
            . '</span></p><fieldset class="stack"><legend>' . $this->e($this->text('options')) . '</legend>';
        foreach (self::OPTIONS as $option) {
            $html .= '<p><label><input type="checkbox" name="' . $option . '" value="1"'
                . ($data[$option] ? ' checked' : '') . '> ' . $this->e($this->text('option_' . $option))
                . '</label><span class="hint">' . $this->e($this->text('option_' . $option . '_help'))
                . '</span></p>';
        }

        return $html . '</fieldset><p><button type="submit"' . ($fresh ? '' : ' disabled') . '>'
            . $this->e($this->text('save')) . '</button></p></form>';
    }

    private function text(string $key): string
    {
        return $this->translator->translate('nolviko.google_analytics.' . $key);
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
