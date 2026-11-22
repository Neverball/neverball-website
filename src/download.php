<?php
$title = "Download | Neverball";
include("includes/header.php");
?>

<main id="main">
	<div id="contents">
		<h2>Downloads</h2>
		<?php
			if(isset($_GET["error"])){
				echo "<p class=\"error-img\"><span>Our download servers seem to be offline. Sorry... Please try again later.</span></p>\n";
			}
		?>
		<p>Neverball and Neverputt are available for download here. Have a look at the <a href="release.php">release notes</a> for what's new in this release. Neverball is released under the GNU GPLv2 (or a later version at your option).</p>
		<dl class="add-colons">
			<dt>Source</dt>
				<dd><p><a href="neverball-1.6.0.tar.gz" title="Neverball Source Code" id="src">neverball-1.6.0.tar.gz</a> (37 MB)</p></dd>
			<dt>Microsoft Windows</dt>
				<dd><p><a href="neverball-1.6.0.zip" title="Neverball for Microsoft Windows" id="win">neverball-1.6.0.zip</a> (73 MB)</p></dd>
			<dt>Mac OS X (Universal Binary)</dt>
				<dd><p><a href="neverball-1.5.3.dmg" title="Neverball for Mac OS X" id="mac">neverball-1.5.3.dmg</a> (52.04 MB)<br>Neverball 1.6.0 is currently not available on Mac OS X. Give <a href="http://uppgarn.com/nuncabola/" title="Nuncabola">Nuncabola</a> a try!</p></dd>
		</dl>
		<h2>What else is there?</h2>
		<p>If the default level sets are not enough to satiate your appetite for gravity-assisted ball action, use the in-game addon screen to get even more Neverball content.</p>
		<p>If you've played everything, know the in-game addons like the back of your hand, and have resorted to practicing Nevermania in Challenge mode, you are ready to take on Neverball content that not even the in-game addons screen know about. <a href="https://discord.gg/HhMfr4N6H6" target="_blank">Join us on Discord</a> and ask around.</p>
	</div>
</main>

<?php
include("includes/footer.php");