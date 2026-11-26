<?php
require_once BASE_DIR . '/includes/Blog.php';
require_once BASE_DIR . '/includes/Releases.php';

$blog = new \Neverball\Blog();
$releasesApi = new \Neverball\Releases();
$releases = $releasesApi->getLatest();
$stableRelease = $releases['stable'];
$prerelease = $releases['prerelease'];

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
		<?php
			$stableDate = !empty($stableRelease['published_at']) ? date('F j, Y', strtotime($stableRelease['published_at'])) : '';
			$stableNotesUrl = $releasesApi->getNotesUrl($stableRelease, $blog);
			$stableGroups = $releasesApi->classifyAssets($stableRelease);
			$stableGroups['Other'][] = [
				'name' => 'linux-flathub',
				'url' => '',
				'note' => 'The easiest way to get Neverball on most Linux distros is to install the Flatpak:<br><a href="https://flathub.org/apps/org.neverball.Neverball" target="_blank" rel="noopener"><img width="120" alt="Get it on Flathub" src="https://flathub.org/api/badge?svg&locale=en" style="margin-top: 0.5rem;"></a>',
			];
			$stableGroups['Other'][] = [
				'name' => 'nuncabola',
				'url' => '',
				'note' => 'You can also try <a href="https://uppgarn.com/nuncabola/" title="Nuncabola" target="_blank" rel="noopener">Nuncabola</a>, a faithful Java-based reimplementation of Neverball.',
			];
		?>
		<p>
			Neverball and Neverputt are available for download here.<br>
			<?php if ($stableDate !== ''): ?>The latest release is from <?= htmlspecialchars($stableDate) ?>.<?php endif; ?>
			<?php if ($stableNotesUrl !== null): ?> Have a look at the <a href="<?= htmlspecialchars($stableNotesUrl) ?>"<?php if (str_starts_with($stableNotesUrl, 'http')): ?> target="_blank" rel="noopener"<?php endif; ?>>release notes</a> for what's new in this release.<?php endif; ?>
			<?php if ($stableDate !== '' || $stableNotesUrl !== null): ?><br><?php endif; ?>
			Neverball is released under the GNU GPLv2 (or a later version at your option).
		</p>
		<dl class="add-colons">
			<?php foreach ($stableGroups as $platform => $items): ?>
				<dt><?= htmlspecialchars($platform) ?></dt>
				<dd>
					<?php foreach ($items as $item): ?>
						<p>
							<?php if (!empty($item['url'])): ?>
								<?php if (!empty($item['icon'])): ?><img src="<?= htmlspecialchars($item['icon']) ?>" width="22" height="22" alt="" style="vertical-align: middle; margin-right: 4px;"><?php endif; ?><a href="<?= htmlspecialchars($item['url']) ?>"><?= htmlspecialchars($item['label']) ?></a> (<?= htmlspecialchars($item['size_label']) ?>)
								<?php if (!empty($item['note'])): ?><br><?= $item['note'] ?><?php endif; ?>
							<?php elseif (!empty($item['note'])): ?>
								<?= $item['note'] ?>
							<?php endif; ?>
						</p>
					<?php endforeach; ?>
				</dd>
			<?php endforeach; ?>
		</dl>

		<?php if ($prerelease !== null): ?>
			<?php
				$preDate = !empty($prerelease['published_at']) ? date('F d, Y', strtotime($prerelease['published_at'])) : '';
				$preNotesUrl = $releasesApi->getNotesUrl($prerelease, $blog);
				$preGroups = $releasesApi->classifyAssets($prerelease);
			?>
			<h2>Development Builds</h2>
			<p>
				The latest development build is from <?= $preDate ?>.<?php if ($preNotesUrl !== null): ?> See the <a href="<?= htmlspecialchars($preNotesUrl) ?>"<?php if (str_starts_with($preNotesUrl, 'http')): ?> target="_blank" rel="noopener"<?php endif; ?>>dev notes</a> for more info.<?php endif; ?>
			</p>
			<dl class="add-colons">
				<?php foreach ($preGroups as $platform => $items): ?>
					<dt><?= htmlspecialchars($platform) ?></dt>
					<dd>
						<?php foreach ($items as $item): ?>
							<p><?php if (!empty($item['icon'])): ?><img src="<?= htmlspecialchars($item['icon']) ?>" width="22" height="22" alt="" style="vertical-align: middle; margin-right: 4px;"><?php endif; ?><a href="<?= htmlspecialchars($item['url']) ?>"><?= htmlspecialchars($item['label']) ?></a> (<?= htmlspecialchars($item['size_label']) ?>)</p>
						<?php endforeach; ?>
					</dd>
				<?php endforeach; ?>
			</dl>
		<?php endif; ?>

		<h2>What else is there?</h2>
		<p>If the default level sets are not enough to satiate your appetite for gravity-assisted ball action, use the in-game addon screen to get even more Neverball content.</p>
		<p>If you've played everything, know the in-game addons like the back of your hand, and have resorted to practicing Nevermania in Challenge mode, you are ready to take on Neverball content that not even the in-game addons screen know about. <a href="https://discord.gg/HhMfr4N6H6" target="_blank">Join us on Discord</a> and ask around.</p>
	</div>
</main>

<?php
include("includes/footer.php");