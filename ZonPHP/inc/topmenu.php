<?php
global $params, $colors, $new_version_label;

$showDebugMenu = true;
if ($params['debugMenu'] == "never") {
    $showDebugMenu = false;
} elseif ($params['debugMenu'] == "onerror" && !hasErrorOrWarnings()) {
    $showDebugMenu = false;
}

$escapeMenuHtml = function ($val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$sanitizeSwatchColor = function ($val, string $fallback): string {
    $trimmed = trim((string)$val);
    if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $trimmed)) {
        return $trimmed;
    }
    return $fallback;
};

// Determine current script path relative to ROOT_DIR (e.g. "index.php", "pages/day.php", "docs.php")
$currentRelPath = '';
if (!empty($_SERVER['SCRIPT_FILENAME'])) {
    $realScript = realpath((string)$_SERVER['SCRIPT_FILENAME']);
    $realRoot = realpath(ROOT_DIR);
    if ($realScript !== false && $realRoot !== false) {
        $normScript = str_replace('\\', '/', $realScript);
        $normRoot = rtrim(str_replace('\\', '/', $realRoot), '/') . '/';
        if (strpos($normScript, $normRoot) === 0) {
            $currentRelPath = strtolower(substr($normScript, strlen($normRoot)));
        }
    }
}
if ($currentRelPath === '' && !empty($_SERVER['SCRIPT_NAME'])) {
    $currentRelPath = strtolower(basename((string)$_SERVER['SCRIPT_NAME']));
}

// Active theme key (load_themes.php stores the default theme array when "zonphp" is active)
$activeTheme = is_string($_SESSION['theme'] ?? null) ? strtolower($_SESSION['theme']) : 'zonphp';

// Active language code
$activeLang = strtolower((string)($_SESSION['language'] ?? 'en'));
$languages = array(
    'en' => 'English',
    'de' => 'Deutsch',
    'nl' => 'Nederlands',
    'fr' => 'Français',
);
if (!isset($languages[$activeLang])) {
    $activeLang = 'en';
}
$activeLangLabel = $languages[$activeLang];

// Preserve safe page query params when switching theme or language
$preservedParams = array();
foreach (array('date', 'jaar', 'doc', 'type', 'sort', 'inverters', 'months', 'years') as $allowedParam) {
    if (isset($_GET[$allowedParam]) && is_scalar($_GET[$allowedParam]) && (string)$_GET[$allowedParam] !== '') {
        $preservedParams[$allowedParam] = (string)$_GET[$allowedParam];
    }
}
$buildSwitchUrl = function (string $key, string $value) use ($preservedParams): string {
    $query = $preservedParams;
    $query[$key] = $value;
    return '?' . http_build_query($query);
};

$navItems = array(
    array('path' => 'index.php', 'label' => getTxt('index')),
    array('path' => 'pages/day.php', 'label' => getTxt('chart_day_view')),
    array('path' => 'pages/month.php', 'label' => getTxt('chart_month_view')),
    array('path' => 'pages/year.php', 'label' => getTxt('chart_year_view')),
    array('path' => 'pages/years.php', 'label' => getTxt('chart_years_view')),
    array('path' => 'pages/months.php', 'label' => getTxt('chart_months_view')),
    array('path' => 'pages/years_cumulative.php', 'label' => getTxt('chart_years_cumulative_view')),
    array('path' => 'pages/ranking.php', 'label' => getTxt('ranking')),
);

$themes = isset($_SESSION['themes']) && is_array($_SESSION['themes']) ? $_SESSION['themes'] : array();
?>
<nav class="navbar navbar-expand zp-navbar" style="background-color: <?= $escapeMenuHtml($colors['color_menubackground']) ?>;" aria-label="Main navigation">
    <div class="container-fluid zp-navbar-inner">
        <div class="nav-item zp-nav-dropdown">
            <a class="nav-link zp-menu-trigger zp-logo-trigger" id="navbarDropdown" role="button"
               href="<?= $escapeMenuHtml(HTML_PATH . 'index.php') ?>"
               aria-haspopup="true" aria-expanded="false" aria-label="Navigation menu">
                <img src="<?= $escapeMenuHtml(HTML_PATH . 'inc/images/logo_reverse.svg') ?>" alt="ZonPHP logo" height="28">
                <i class="fas fa-chevron-down zp-menu-caret" aria-hidden="true"></i>
            </a>
            <ul class="dropdown-menu zp-dropdown-menu" role="menu" aria-labelledby="navbarDropdown">
                <?php foreach ($navItems as $item):
                    $isActive = ($currentRelPath === $item['path']);
                    ?>
                    <li role="none">
                        <a class="dropdown-item<?= $isActive ? ' active' : '' ?>" role="menuitem"
                           href="<?= $escapeMenuHtml(HTML_PATH . $item['path']) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                            <span class="zp-menu-label"><?= $escapeMenuHtml($item['label']) ?></span>
                            <?php if ($isActive): ?>
                                <i class="fas fa-check zp-menu-check" aria-hidden="true"></i>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <span class="navbar-nav me-auto mb-0 navbar-title-wrap">
            <a id="headerinverter" href="<?= $escapeMenuHtml(HTML_PATH) ?>"><?= $escapeMenuHtml($params['farm']['name']) ?></a>
        </span>

        <div class="zp-nav-actions">
            <div class="nav-item zp-nav-dropdown">
                <a class="nav-link zp-menu-trigger" id="themeMenuTrigger" href="#" role="button"
                   aria-haspopup="true" aria-expanded="false" aria-label="Theme" title="Theme">
                    <img src="<?= $escapeMenuHtml(HTML_PATH . 'inc/images/themes_4x3.svg') ?>" class="theme" alt="Theme">
                </a>
                <ul class="dropdown-menu dropdown-menu-end zp-dropdown-menu" role="menu" aria-labelledby="themeMenuTrigger">
                    <?php foreach ($themes as $key => $theme):
                        $themeKey = strtolower((string)$key);
                        $isActive = ($themeKey === $activeTheme);
                        $themeName = $theme['info']['name'] ?? $key;
                        $swatchBg = $sanitizeSwatchColor($theme['colors']['color_menubackground'] ?? '', '#ffffff');
                        $swatchAccent = $sanitizeSwatchColor(
                            $theme['colors']['color_button_background'] ?? ($theme['colors']['color_chartbar1'] ?? ''),
                            '#286090'
                        );
                        ?>
                        <li role="none">
                            <a class="dropdown-item<?= $isActive ? ' active' : '' ?>" role="menuitem"
                               href="<?= $escapeMenuHtml($buildSwitchUrl('theme', $themeKey)) ?>"<?= $isActive ? ' aria-current="true"' : '' ?>>
                                <span class="zp-theme-swatch" aria-hidden="true"
                                      style="background: linear-gradient(135deg, <?= $escapeMenuHtml($swatchBg) ?> 50%, <?= $escapeMenuHtml($swatchAccent) ?> 50%);"></span>
                                <span class="zp-menu-label"><?= $escapeMenuHtml($themeName) ?></span>
                                <?php if ($isActive): ?>
                                    <i class="fas fa-check zp-menu-check" aria-hidden="true"></i>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="nav-item zp-nav-dropdown">
                <a class="nav-link zp-menu-trigger" id="langMenuTrigger" href="#" role="button"
                   aria-haspopup="true" aria-expanded="false"
                   aria-label="<?= $escapeMenuHtml($activeLangLabel) ?>" title="<?= $escapeMenuHtml($activeLangLabel) ?>">
                    <img src="<?= $escapeMenuHtml(HTML_PATH . 'inc/images/' . $activeLang . '.svg') ?>" class="flag"
                         alt="<?= $escapeMenuHtml($activeLangLabel) ?>">
                </a>
                <ul class="dropdown-menu dropdown-menu-end zp-dropdown-menu" role="menu" aria-labelledby="langMenuTrigger">
                    <?php foreach ($languages as $langCode => $langLabel):
                        $isActive = ($langCode === $activeLang);
                        ?>
                        <li role="none">
                            <a class="dropdown-item<?= $isActive ? ' active' : '' ?>" role="menuitem"
                               href="<?= $escapeMenuHtml($buildSwitchUrl('language', $langCode)) ?>"<?= $isActive ? ' aria-current="true"' : '' ?>>
                                <img src="<?= $escapeMenuHtml(HTML_PATH . 'inc/images/' . $langCode . '.svg') ?>" class="flag"
                                     alt="" aria-hidden="true">
                                <span class="zp-menu-label"><?= $escapeMenuHtml($langLabel) ?></span>
                                <?php if ($isActive): ?>
                                    <i class="fas fa-check zp-menu-check" aria-hidden="true"></i>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <?php if ($showDebugMenu): ?>
                <div class="nav-item zp-nav-dropdown">
                    <a class="nav-link zp-menu-trigger zp-help-trigger" id="helpMenuTrigger" href="#" role="button"
                       aria-haspopup="true" aria-expanded="false" aria-label="Help and tools" title="Help">
                        ?
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end zp-dropdown-menu" role="menu" aria-labelledby="helpMenuTrigger">
                        <li role="none">
                            <a class="dropdown-item" role="menuitem"
                               href="<?= $escapeMenuHtml(HTML_PATH . 'inc/destroy.php') ?>">
                                <span class="zp-menu-label"><?= $escapeMenuHtml(getTxt('clearsession')) ?></span>
                            </a>
                        </li>
                        <li role="none">
                            <?php $isValidateActive = ($currentRelPath === 'validate.php'); ?>
                            <a class="dropdown-item<?= $isValidateActive ? ' active' : '' ?>" role="menuitem"
                               href="<?= $escapeMenuHtml(HTML_PATH . 'validate.php') ?>"<?= $isValidateActive ? ' aria-current="page"' : '' ?>>
                                <span class="zp-menu-label"><?= $escapeMenuHtml(getTxt('validateparams')) ?></span>
                                <?php if ($isValidateActive): ?>
                                    <i class="fas fa-check zp-menu-check" aria-hidden="true"></i>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li role="none">
                            <?php $isDocsActive = ($currentRelPath === 'docs.php'); ?>
                            <a class="dropdown-item<?= $isDocsActive ? ' active' : '' ?>" role="menuitem"
                               href="<?= $escapeMenuHtml(HTML_PATH . 'docs.php') ?>"<?= $isDocsActive ? ' aria-current="page"' : '' ?>>
                                <span class="zp-menu-label"><?= $escapeMenuHtml(getTxt('documentation')) ?></span>
                                <?php if ($isDocsActive): ?>
                                    <i class="fas fa-check zp-menu-check" aria-hidden="true"></i>
                                <?php endif; ?>
                            </a>
                        </li>
                        <?php if (strlen((string)$new_version_label) > 0): ?>
                            <li role="none">
                                <hr class="dropdown-divider">
                            </li>
                            <li role="none">
                                <a class="dropdown-item" role="menuitem" target="_blank" rel="noopener noreferrer"
                                   href="https://github.com/seehase/ZonPHP/releases">
                                    <span class="zp-menu-label"><?= $escapeMenuHtml(getTxt('newversion')) ?></span>
                                    <i class="fas fa-external-link-alt zp-menu-ext" aria-hidden="true"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</nav>
<?php
if (!empty($GLOBALS['zonphpProgressBannerState']) && is_array($GLOBALS['zonphpProgressBannerState'])) {
    require_once ROOT_DIR . '/inc/progress_view.php';
    echo renderSlimProgressBanner($GLOBALS['zonphpProgressBannerState'], $colors ?? array());
}
?>
