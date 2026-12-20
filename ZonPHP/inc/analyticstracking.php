<!-- Global site tag (gtag.js) - Google Analytics -->
<?php
global $params;
$gaTrackingId = preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)$params['googleTrackingId']));
if ($gaTrackingId !== ''):
?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= rawurlencode($gaTrackingId) ?>"></script>
<script>
    window.dataLayer = window.dataLayer || [];

    function gtag() {
        dataLayer.push(arguments);
    }

    gtag('js', new Date());

    gtag('config', <?= json_encode($gaTrackingId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
</script>
<?php endif; ?>
