<?php
/**
 * MARLA Intake form orchestrator. Renders Providence-integrated section partials and loads
 * modular CSS/JS assets under app/plugins/marlaIntake/themes/default/.
 */
$data = $this->getVar('data');
$asset_base = __CA_URL_ROOT__ . '/app/plugins/marlaIntake/themes/default';
?>
<div class="mi" id="mi-app">
	<div class="control-box rounded mi-topbar">
		<div>
			<h1 class="mi-topbar-title">MARLA Intake</h1>
			<div class="mi-sub">Link an existing catalog record or create a new one. Lot, shelf and condition carry forward between saves.</div>
		</div>
		<div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
			<button type="button" class="mi-btn-ghost" id="mi-top-reset" title="Reset item fields for a fresh lookup">Reset Item</button>
			<button type="button" class="mi-btn" id="mi-top-save">Save &amp; Next Item</button>
		</div>
	</div>

	<div id="mi-msg"></div>

	<?php
		print $this->render('partials/_sidebar.php');
		print $this->render('partials/_sec_lookup.php');
		print $this->render('partials/_sec_work.php');
		print $this->render('partials/_sec_item.php');
		print $this->render('partials/_sec_lot.php');
		print $this->render('partials/_sec_components.php');
		print $this->render('partials/_save_result.php');
	?>
</div>

<script type="text/javascript">
window.MARLA_INTAKE_DATA = <?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script type="text/javascript" src="<?= $asset_base ?>/js/intake_core.js?v=1"></script>
<script type="text/javascript" src="<?= $asset_base ?>/js/intake_lot.js?v=1"></script>
<script type="text/javascript" src="<?= $asset_base ?>/js/intake_components.js?v=1"></script>
<script type="text/javascript" src="<?= $asset_base ?>/js/intake_lookup.js?v=1"></script>
