<?php
/**
 * MARLA Intake form orchestrator. Renders native CollectiveAccess control boxes and bundle partials.
 */
$data = $this->getVar('data');
$asset_base = __CA_URL_ROOT__ . '/app/plugins/marlaIntake/themes/default';
$js_v = @filemtime(__DIR__ . '/../js/intake_core.js') ?: 2;

print caFormControlBox(
	caFormJSButton($this->request, __CA_NAV_ICON_SAVE__, "<span class='mi-save-label'>" . _t("Save") . "</span>", 'mi-top-save', ['href' => '#']) . ' ' .
	caFormJSButton($this->request, __CA_NAV_ICON_DUPLICATE__, "<span class='mi-dup-label'>" . _t("Save and keep context") . "</span>", 'mi-top-save-dup', ['href' => '#']) . ' ' .
	caFormJSButton($this->request, __CA_NAV_ICON_CANCEL__, _t("Cancel"), 'mi-top-reset', ['href' => '#']),
	'',
	''
);
?>
<div class="sectionBox">
	<div class="mi" id="mi-app">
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
</div>

<div class="editorBottomPadding"><!-- empty --></div>

<script type="text/javascript">
window.MARLA_INTAKE_DATA = <?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script type="text/javascript" src="<?= $asset_base ?>/js/intake_core.js?v=<?= $js_v ?>"></script>
<script type="text/javascript" src="<?= $asset_base ?>/js/intake_lot.js?v=<?= $js_v ?>"></script>
<script type="text/javascript" src="<?= $asset_base ?>/js/intake_components.js?v=<?= $js_v ?>"></script>
<script type="text/javascript" src="<?= $asset_base ?>/js/intake_lookup.js?v=<?= $js_v ?>"></script>
