<?php
/**
 * Legal page resolution (Impressum & Privacy Policy), upgrade-safe user overrides,
 * and safe operator placeholder substitution for ZonPHP.
 *
 * Security guarantees:
 * - Strict allow-list for document type ('impressum', 'privacy') and language ('de', 'en', 'fr', 'nl').
 * - Strict realpath() boundary check with symlink rejection and max file size limit.
 * - All substituted operator fields are stripped of control characters and rendered via
 *   renderMarkdownToSafeHtml() which HTML-escapes all content before inline formatting.
 */

require_once __DIR__ . '/markdown.php';

/**
 * Check whether a legal document type is enabled in configuration.
 */
function isLegalTypeEnabled(string $type, array $params): bool
{
    $legal = isset($params['legal']) && is_array($params['legal']) ? $params['legal'] : array();
    if ($type === 'impressum') {
        return !array_key_exists('showImpressum', $legal) || (bool)$legal['showImpressum'];
    }
    if ($type === 'privacy') {
        return !array_key_exists('showPrivacy', $legal) || (bool)$legal['showPrivacy'];
    }
    return false;
}

/**
 * Validate requested legal document type against strict allow-list.
 */
function normalizeLegalType(string $rawType): ?string
{
    $type = strtolower(trim($rawType));
    if ($type === 'impressum' || $type === 'privacy') {
        return $type;
    }
    return null;
}

/**
 * Resolve the Markdown template file for a legal type and language with upgrade-safe overrides:
 * 1. <legalRoot>/<type>_<lang>.custom.md
 * 2. <legalRoot>/<type>.custom.md
 * 3. <legalRoot>/<type>_<lang>.md
 * 4. <legalRoot>/<type>_en.md (fallback)
 */
function resolveLegalTemplatePath(string $legalRoot, string $type, string $lang = 'en'): ?string
{
    $safeType = normalizeLegalType($type);
    if ($safeType === null) {
        return null;
    }

    $safeLang = (function_exists('isValidLanguage') && isValidLanguage($lang)) ? strtolower($lang) : 'en';
    $realRoot = realpath($legalRoot);
    if ($realRoot === false || !is_dir($realRoot)) {
        return null;
    }
    $rootPrefix = rtrim($realRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    $candidates = array(
        $safeType . '_' . $safeLang . '.custom.md',
        $safeType . '.custom.md',
        $safeType . '_' . $safeLang . '.md',
        $safeType . '_en.md',
    );

    foreach ($candidates as $filename) {
        $candidate = $realRoot . DIRECTORY_SEPARATOR . $filename;
        if (is_link($candidate) || !is_file($candidate)) {
            continue;
        }
        $realFile = realpath($candidate);
        if ($realFile === false || strpos($realFile, $rootPrefix) !== 0) {
            continue;
        }
        $size = @filesize($realFile);
        if ($size === false || $size > ZONPHP_MAX_DOC_BYTES) {
            continue;
        }
        return $realFile;
    }

    return null;
}

/**
 * Sanitize a single-line operator config value by stripping control chars/newlines.
 */
function sanitizeLegalConfigField(string $value): string
{
    $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    return trim((string)$cleaned);
}

/**
 * Normalize plain text fields for Markdown insertion without introducing raw backslashes.
 * Raw HTML is always escaped by renderMarkdownToSafeHtml().
 */
function escapeLegalMdPlain(string $value): string
{
    return $value;
}

/**
 * Localized labels used when building operator and contact sections.
 *
 * @return array<string, string>
 */
function getLegalLocalizedLabels(string $lang): array
{
    $labels = array(
        'de' => array(
            'operator_heading' => 'Angaben gemäß § 5 DDG',
            'controller_heading' => 'Verantwortlicher',
            'contact_heading' => 'Kontakt',
            'email' => 'E-Mail',
            'phone' => 'Telefon',
        ),
        'en' => array(
            'operator_heading' => 'Site Operator',
            'controller_heading' => 'Controller',
            'contact_heading' => 'Contact',
            'email' => 'Email',
            'phone' => 'Phone',
        ),
        'fr' => array(
            'operator_heading' => 'Éditeur du site',
            'controller_heading' => 'Responsable du traitement',
            'contact_heading' => 'Contact',
            'email' => 'E-mail',
            'phone' => 'Téléphone',
        ),
        'nl' => array(
            'operator_heading' => 'Beheerder van de website',
            'controller_heading' => 'Verwerkingsverantwoordelijke',
            'contact_heading' => 'Contact',
            'email' => 'E-mail',
            'phone' => 'Telefoon',
        ),
    );

    $safeLang = isset($labels[$lang]) ? $lang : 'en';
    return $labels[$safeLang];
}

/**
 * Substitute operator/contact placeholders and runtime session cookie name into a
 * legal Markdown template, cleanly omitting empty fields and sections.
 */
function renderLegalTemplateMarkdown(string $template, array $params, string $lang = 'en', string $sessionCookieName = ''): string
{
    $safeLang = (function_exists('isValidLanguage') && isValidLanguage($lang)) ? strtolower($lang) : 'en';
    $labels = getLegalLocalizedLabels($safeLang);
    $legal = isset($params['legal']) && is_array($params['legal']) ? $params['legal'] : array();

    $name = sanitizeLegalConfigField((string)($legal['name'] ?? ''));
    $street = sanitizeLegalConfigField((string)($legal['street'] ?? ''));
    $city = sanitizeLegalConfigField((string)($legal['city'] ?? ''));
    $country = sanitizeLegalConfigField((string)($legal['country'] ?? ''));
    $email = sanitizeLegalConfigField((string)($legal['email'] ?? ''));
    $phone = sanitizeLegalConfigField((string)($legal['phone'] ?? ''));

    $safeSessionCookie = sanitizeLegalConfigField($sessionCookieName);
    if ($safeSessionCookie === '') {
        $safeSessionCookie = 'PHPSESSID';
    }

    // Build address lines (multi-line with Markdown hard line breaks)
    $operatorLines = array();
    if ($name !== '') {
        $operatorLines[] = '**' . escapeLegalMdPlain($name) . '**';
    }
    if ($street !== '') {
        $operatorLines[] = escapeLegalMdPlain($street);
    }
    if ($city !== '') {
        $operatorLines[] = escapeLegalMdPlain($city);
    }
    if ($country !== '') {
        $operatorLines[] = escapeLegalMdPlain($country);
    }
    $operatorBlock = implode("  \n", $operatorLines);

    // Format email (clickable mailto link only if valid email address)
    $emailMd = '';
    if ($email !== '') {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            $emailMd = '[' . $email . '](mailto:' . $email . ')';
        } else {
            $emailMd = escapeLegalMdPlain($email);
        }
    }

    // Build contact list items
    $contactItems = array();
    if ($emailMd !== '') {
        $contactItems[] = '- **' . $labels['email'] . ':** ' . $emailMd;
    }
    if ($phone !== '') {
        $contactItems[] = '- **' . $labels['phone'] . ':** ' . escapeLegalMdPlain($phone);
    }
    $contactBlock = implode("\n", $contactItems);
    $contactSection = ($contactBlock !== '')
        ? '## ' . $labels['contact_heading'] . "\n\n" . $contactBlock
        : '';

    // Build operator section for Impressum (omitted if all address fields are empty)
    $operatorSection = ($operatorBlock !== '')
        ? '## ' . $labels['operator_heading'] . "\n\n" . $operatorBlock
        : '';

    // Build inline summary & controller section for Privacy Policy
    $inlineParts = array();
    foreach (array($name, $street, $city, $country) as $part) {
        if ($part !== '') {
            $inlineParts[] = escapeLegalMdPlain($part);
        }
    }
    if ($emailMd !== '') {
        $inlineParts[] = $labels['email'] . ': ' . $emailMd;
    }
    if ($phone !== '') {
        $inlineParts[] = $labels['phone'] . ': ' . escapeLegalMdPlain($phone);
    }
    $operatorInline = implode(', ', $inlineParts);
    $controllerSection = ($operatorInline !== '')
        ? '## ' . $labels['controller_heading'] . "\n\n" . $operatorInline
        : '';

    $replacements = array(
        '{{operator_section_de}}' => $operatorSection,
        '{{operator_section_en}}' => $operatorSection,
        '{{operator_section_fr}}' => $operatorSection,
        '{{operator_section_nl}}' => $operatorSection,
        '{{operator_section}}'    => $operatorSection,
        '{{operator_block}}'      => $operatorBlock,
        '{{operator_inline}}'     => $operatorInline,
        '{{contact_section}}'     => $contactSection,
        '{{contact_block}}'       => $contactBlock,
        '{{controller_section}}'  => $controllerSection,
        '{{name}}'                => escapeLegalMdPlain($name),
        '{{street}}'              => escapeLegalMdPlain($street),
        '{{city}}'                => escapeLegalMdPlain($city),
        '{{country}}'             => escapeLegalMdPlain($country),
        '{{email}}'               => $emailMd,
        '{{phone}}'               => escapeLegalMdPlain($phone),
        '{{session_cookie_name}}' => $safeSessionCookie,
    );

    $rendered = strtr($template, $replacements);
    // Collapse excess blank lines created when optional sections are omitted
    $rendered = preg_replace("/\n{3,}/", "\n\n", $rendered);
    return trim((string)$rendered) . "\n";
}
