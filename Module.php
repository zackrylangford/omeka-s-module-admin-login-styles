<?php
namespace AdminLoginStyles;

use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\Mvc\Controller\AbstractController;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Module\AbstractModule;

/**
 * Admin Login Styles — restyle the Omeka S login screen.
 *
 * Omeka S renders its login, forgot-password and create-password pages through
 * a stripped-down layout that no site theme touches. That is sensible — those
 * pages exist before a site is chosen — but it means the first screen anyone
 * sees is the only one that cannot be branded.
 *
 * This module attaches a stylesheet to those pages and nothing else. It adds no
 * routes, no controllers and no database tables.
 *
 * Branding is applied by overriding CSS custom properties from an inline block,
 * rather than by generating the whole stylesheet. The stylesheet stays a real
 * static file the browser can cache; only the handful of values an
 * administrator actually set are dynamic.
 */
class Module extends AbstractModule
{
    public const SETTING_HEADING = 'admin_login_styles_heading';
    public const SETTING_PRIMARY = 'admin_login_styles_primary';
    public const SETTING_ACCENT = 'admin_login_styles_accent';
    public const SETTING_FONT = 'admin_login_styles_font';
    public const SETTING_HIDE_POWERED_BY = 'admin_login_styles_hide_powered_by';

    /**
     * Defaults, duplicated as the `var()` fallbacks in login.css.
     *
     * The stylesheet is the one that actually applies them; these exist so the
     * configuration form can show an administrator what they are overriding.
     */
    private const DEFAULT_PRIMARY = '#334155';
    private const DEFAULT_ACCENT = '#2563eb';

    public function attachListeners(SharedEventManagerInterface $sharedEventManager)
    {
        // One identifier covers all four pages. Omeka's `view.layout` event is
        // triggered from the layout view script, and its identifier is the
        // *routed controller* rather than the class doing the rendering (see
        // Omeka\View\Helper\Trigger). All of login, logout, forgot-password and
        // create-password route to Omeka\Controller\Login, so attaching here
        // reaches every page this module styles -- and nothing else.
        $sharedEventManager->attach(
            'Omeka\Controller\Login',
            'view.layout',
            [$this, 'addLoginStyles']
        );
    }

    public function addLoginStyles($event)
    {
        $view = $event->getTarget();
        $settings = $this->getServiceLocator()->get('Omeka\Settings');

        $font = self::safeFontFamily((string) $settings->get(self::SETTING_FONT, ''));

        // Prepended so the font is requested before the stylesheet that uses
        // it, and loaded as a link rather than an @import -- an @import inside
        // login.css would serialise the two requests.
        if ($font !== '') {
            $view->headLink()->prependStylesheet(sprintf(
                'https://fonts.googleapis.com/css2?family=%s&display=swap',
                str_replace(' ', '+', $font)
            ));
        }

        $view->headLink()->appendStylesheet($view->assetUrl('css/login.css', 'AdminLoginStyles'));

        // After the stylesheet: layout.phtml echoes headStyle() below
        // headLink(), so these win without needing !important.
        $overrides = $this->buildOverrides($settings, $font);
        if ($overrides !== '') {
            $view->headStyle()->appendStyle($overrides);
        }
    }

    /**
     * Build the inline override block, or '' when nothing is configured.
     *
     * Every value is re-validated here rather than trusted because it was
     * checked on the way in. These strings are interpolated into a <style>
     * block, so a value that escaped its declaration could restyle or hide
     * arbitrary parts of the page. Validating at the point of output means that
     * holds however the setting got into the database -- a hand-edited row, a
     * restored backup, or a future migration.
     */
    private function buildOverrides($settings, string $font): string
    {
        $properties = [];

        $primary = self::safeColour((string) $settings->get(self::SETTING_PRIMARY, ''));
        if ($primary !== '') {
            $properties[] = '--als-primary: ' . $primary;
        }

        $accent = self::safeColour((string) $settings->get(self::SETTING_ACCENT, ''));
        if ($accent !== '') {
            $properties[] = '--als-accent: ' . $accent;
        }

        if ($font !== '') {
            $properties[] = '--als-font: "' . $font . '"';
        }

        $css = '';
        if ($properties) {
            $css .= ':root{' . implode(';', $properties) . '}';
        }

        // Replaces the heading with CSS generated content rather than rewriting
        // it in JavaScript. Scoped to `.login`: the forgot-password and
        // create-password headings are instructions ("Forgot password"), and
        // overwriting those with an institution's name would lose information
        // the reader needs.
        //
        // line-height is zeroed alongside font-size because collapsing the type
        // does not collapse an explicitly set line box, which would leave a gap
        // above the replacement.
        $heading = self::cssString((string) $settings->get(self::SETTING_HEADING, ''));
        if ($heading !== '') {
            $css .= '.login #content h1{font-size:0;line-height:0}'
                . '.login #content h1::before{content:"' . $heading . '";'
                . 'display:block;font-size:1.75rem;line-height:1.25}';
        }

        // Omeka's attribution is left in place unless an administrator asks for
        // it to go. Hiding it by default would be making that call for them.
        if ($settings->get(self::SETTING_HIDE_POWERED_BY)) {
            $css .= '.login footer .powered-by,.minimal footer .powered-by{display:none}';
        }

        return $css;
    }

    /**
     * Escape arbitrary text for use inside a double-quoted CSS string.
     *
     * Unlike the colour and font values this cannot be whitelisted — an
     * institution's name may legitimately contain apostrophes, ampersands and
     * punctuation — so it is escaped instead.
     *
     * `<` and `>` are escaped as hex even though they are harmless *within* a
     * CSS string, because this string is emitted inside a <style> element and
     * the HTML parser will end that element at the first `</style>` regardless
     * of CSS quoting. Escaping the angle brackets means no input can produce
     * that sequence, which is what keeps a stylesheet from becoming markup.
     */
    private static function cssString(string $value): string
    {
        // Control characters cannot appear literally in a CSS string.
        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', trim($value));
        $value = mb_substr((string) $value, 0, 120);

        // Backslash first: it must not re-escape the escapes added after it.
        $value = str_replace('\\', '\\\\', $value);
        $value = str_replace('"', '\\"', $value);

        // Trailing space terminates a CSS hex escape.
        return str_replace(['<', '>'], ['\\3C ', '\\3E '], $value);
    }

    /**
     * A 3- or 6-digit hex colour, lowercased, or '' if it is anything else.
     */
    private static function safeColour(string $value): string
    {
        $value = trim($value);

        return preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $value)
            ? strtolower($value)
            : '';
    }

    /**
     * A Google Fonts family name, or '' if it is anything else.
     *
     * The permitted set is deliberately narrower than what Google accepts: it
     * contains no quote, backslash, comma or semicolon, which is what makes the
     * value safe to drop into both a URL and a quoted CSS string with no
     * further escaping.
     */
    private static function safeFontFamily(string $value): string
    {
        $value = trim($value);

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]{0,63}$/', $value)
            ? $value
            : '';
    }

    public function getConfigForm(PhpRenderer $renderer)
    {
        $settings = $this->getServiceLocator()->get('Omeka\Settings');
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        // No placeholder carries a usable value. Putting the default hex in the
        // placeholder attribute was this form's worst idea: a greyed-out
        // `#334155` sitting in an empty field reads as something to type, and on
        // the first real install all three fields were saved as their own
        // placeholders — a blue button on a red-branded site, with the module
        // doing exactly what it had been told. "Leave blank for the default
        // shown" in the explanation was not enough to counteract it.
        //
        // Instead: the field is empty, and a rendered line states what is
        // actually in force. That is strictly more informative than a hint,
        // because it distinguishes "unset, using the default" from "set to the
        // same value as the default".
        $field = function (string $name, string $label, string $value, string $inForce, string $explanation) use ($e) {
            return '<div class="field">'
                . '<div class="field-meta"><label for="' . $name . '">' . $e($label) . '</label></div>'
                . '<div class="inputs"><input type="text" name="' . $name . '" id="' . $name . '"'
                . ' value="' . $e($value) . '" /></div>'
                . '<p class="explanation">' . $inForce . ' ' . $explanation . '</p>'
                . '</div>';
        };

        // "In force" for a text setting: the stored value, or the default with
        // the reason it applies.
        $inForce = function (string $value, string $fallback) use ($e) {
            return $value !== ''
                ? '<strong>In use:</strong> <code>' . $e($value) . '</code>.'
                : '<strong>Unset</strong>, so <code>' . $e($fallback) . '</code> applies.';
        };

        // The installation title is suggested in prose rather than offered in
        // the field, for the same reason the colours are: anything sitting in an
        // empty input gets typed.
        $heading = (string) $settings->get(self::SETTING_HEADING, '');
        $installationTitle = (string) $settings->get('installation_title', '');
        $html = $field(
            self::SETTING_HEADING,
            'Login heading',
            $heading,
            $heading !== ''
                ? '<strong>In use:</strong> <code>' . $e($heading) . '</code>.'
                : '<strong>Unset</strong>, so Omeka\'s own "Log in" is left alone.',
            'Replaces "Log in" above the form. '
                . ($installationTitle !== ''
                    ? 'Your installation title is <code>' . $e($installationTitle) . '</code>, '
                        . 'which is usually what you want here. '
                    : '')
                . 'Only the login page is affected — the password recovery and account '
                . 'activation headings are instructions and are left alone.'
        );

        $html .= $field(
            self::SETTING_PRIMARY,
            'Primary colour',
            (string) $settings->get(self::SETTING_PRIMARY, ''),
            $inForce((string) $settings->get(self::SETTING_PRIMARY, ''), self::DEFAULT_PRIMARY),
            'Headings and link text. A 3- or 6-digit hex colour. Leave blank to use the default.'
        );

        $html .= $field(
            self::SETTING_ACCENT,
            'Accent colour',
            (string) $settings->get(self::SETTING_ACCENT, ''),
            $inForce((string) $settings->get(self::SETTING_ACCENT, ''), self::DEFAULT_ACCENT),
            'The log-in button. Its hover state is derived from this, so there is nothing '
                . 'further to set. Leave blank to use the default.'
        );

        $font = (string) $settings->get(self::SETTING_FONT, '');
        $html .= $field(
            self::SETTING_FONT,
            'Heading font',
            $font,
            $font !== ''
                ? '<strong>In use:</strong> <code>' . $e($font) . '</code>, loaded from Google Fonts.'
                : '<strong>Unset</strong>, so the system font stack applies and '
                    . '<strong>no external request is made at all</strong>.',
            'A Google Fonts family name such as Roboto or Playfair Display. Only letters, '
                . 'digits, spaces and hyphens are accepted. Leave blank if this installation '
                . 'must not call out to Google.'
        );

        $html .= '<div class="field">'
            . '<div class="field-meta"><label for="' . self::SETTING_HIDE_POWERED_BY . '">'
            . 'Hide "Powered by Omeka S"</label></div>'
            . '<div class="inputs"><input type="checkbox" name="' . self::SETTING_HIDE_POWERED_BY . '"'
            . ' id="' . self::SETTING_HIDE_POWERED_BY . '" value="1"'
            . ($settings->get(self::SETTING_HIDE_POWERED_BY) ? ' checked' : '') . ' /></div>'
            . '<p class="explanation">Off by default. Omeka S is GPL software and removing its '
            . 'attribution is permitted, but it is not a decision this module makes for you.</p>'
            . '</div>';

        return $html;
    }

    public function handleConfigForm(AbstractController $controller)
    {
        $settings = $this->getServiceLocator()->get('Omeka\Settings');
        $params = $controller->params()->fromPost();

        // Rejected input is reported rather than silently dropped. A colour
        // that does not apply and does not complain is the kind of thing
        // somebody debugs by clearing their browser cache for ten minutes.
        $rejected = [];

        // Stored raw. It is escaped at the point it is written into CSS, not
        // here — storing a pre-escaped value would mean the form redisplayed
        // backslashes the administrator never typed.
        $settings->set(self::SETTING_HEADING, trim((string) ($params[self::SETTING_HEADING] ?? '')));

        foreach ([self::SETTING_PRIMARY => 'primary colour', self::SETTING_ACCENT => 'accent colour'] as $key => $label) {
            $raw = trim((string) ($params[$key] ?? ''));
            $safe = self::safeColour($raw);
            if ($raw !== '' && $safe === '') {
                $rejected[] = sprintf('%s ("%s" is not a hex colour)', $label, $raw);
                continue;
            }
            $settings->set($key, $safe);
        }

        $rawFont = trim((string) ($params[self::SETTING_FONT] ?? ''));
        $safeFont = self::safeFontFamily($rawFont);
        if ($rawFont !== '' && $safeFont === '') {
            $rejected[] = sprintf('heading font ("%s" contains unsupported characters)', $rawFont);
        } else {
            $settings->set(self::SETTING_FONT, $safeFont);
        }

        $settings->set(self::SETTING_HIDE_POWERED_BY, !empty($params[self::SETTING_HIDE_POWERED_BY]));

        if ($rejected) {
            $controller->messenger()->addError(
                'Not saved: ' . implode('; ', $rejected) . '. Other settings were saved.'
            );
        }

        return true;
    }
}
