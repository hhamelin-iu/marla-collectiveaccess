<?php
/**
 * Bottom Save bar, duplicate feedback area, and session log.
 */
print caFormControlBox(
	caFormJSButton($this->request, __CA_NAV_ICON_SAVE__, "<span class='mi-save-label'>" . _t("Save") . "</span>", 'mi-save', ['href' => '#']) . ' ' .
	caFormJSButton($this->request, __CA_NAV_ICON_DUPLICATE__, "<span class='mi-dup-label'>" . _t("Save and keep context") . "</span>", 'mi-save-dup', ['href' => '#']) . ' ' .
	caFormJSButton($this->request, __CA_NAV_ICON_CANCEL__, _t("Cancel"), 'mi-bottom-reset', ['href' => '#']),
	'',
	''
);
?>
<div id="mi-msg-bottom"></div>

<div class="bundleLabel" id="mi-log-wrap" style="display:none">
	<span class="formLabelText">Added in this session</span>
	<div class="bundleContainer">
		<div class="caItemList">
			<div class="labelInfo">
				<ul id="mi-log" class="mi-log"></ul>
			</div>
		</div>
	</div>
</div>
