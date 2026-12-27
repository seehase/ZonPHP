<?php
global $params, $colors, $version, $new_version_label;

$legalCfg = isset($params['legal']) && is_array($params['legal']) ? $params['legal'] : array();
$showImpressumLink = !array_key_exists('showImpressum', $legalCfg) || (bool)$legalCfg['showImpressum'];
$showPrivacyLink = !array_key_exists('showPrivacy', $legalCfg) || (bool)$legalCfg['showPrivacy'];
?>

<div id="footer" style="background-color: <?= h($colors['color_footerbackground'] ?? '') ?>;">
    <div class="zp-footer-main">
        <?= h("ZonPHP " . $version) ?>
        <span class="smallFooter">
            &nbsp;-&nbsp;<b>PHP8 compliant</b>&nbsp;-&nbsp;
            <a href="https://github.com/seehase/ZonPHP" target="_blank" rel="noopener noreferrer">https://github.com/seehase/ZonPHP</a>
        </span>
    </div>
    <?php if ($showImpressumLink || $showPrivacyLink): ?>
        <nav class="zp-footer-legal" aria-label="<?= h(getTxt('legal_title')) ?>">
            <?php if ($showImpressumLink): ?>
                <a href="<?= h(HTML_PATH . 'legal.php?type=impressum') ?>"><?= h(getTxt('legal_impressum')) ?></a>
            <?php endif; ?>
            <?php if ($showImpressumLink && $showPrivacyLink): ?>
                <span class="zp-footer-sep" aria-hidden="true">|</span>
            <?php endif; ?>
            <?php if ($showPrivacyLink): ?>
                <a href="<?= h(HTML_PATH . 'legal.php?type=privacy') ?>"><?= h(getTxt('legal_privacy')) ?></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
