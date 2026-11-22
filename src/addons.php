<?php
defined('IN_APP') || exit;

$title = "Submit an Addon | Neverball";
$description = "Validate and submit custom Neverball level sets for inclusion in the in-game downloads.";
include("includes/header.php");

$addonUrl = ADDON_SERVICE_URL;
$iframeSrc = $addonUrl . '/?embed=1';
?>

<main id="main">
	<div id="contents">
		<h2>Submit an Addon</h2>
		<iframe
			id="addon-tool-iframe"
			src="<?php echo htmlspecialchars($iframeSrc, ENT_QUOTES, 'UTF-8'); ?>"
			title="Neverball Addon Tool"
			style="width: 100%; height: 620px; border: 0; display: block; background: transparent;"
			scrolling="no"
			allowtransparency="true"
		></iframe>
		<noscript>
			<p>JavaScript is required to use the embedded tool. You can open the <a href="<?php echo htmlspecialchars($addonUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Addon Tool directly</a>.</p>
		</noscript>
	</div>
</main>

<script>
(function () {
	var iframe = document.getElementById('addon-tool-iframe');
	if (!iframe) return;

	var allowedOrigin;
	try {
		allowedOrigin = new URL(<?php echo json_encode($addonUrl); ?>).origin;
	} catch (e) {
		return;
	}

	window.addEventListener('message', function (event) {
		if (event.origin !== allowedOrigin) return;
		if (!event.data || event.data.type !== 'neverball-addon-resize') return;
		var h = Number(event.data.height);
		if (Number.isFinite(h) && h > 0) {
			iframe.style.height = Math.ceil(h) + 'px';
		}
	});
}());
</script>

<?php
include("includes/footer.php");
