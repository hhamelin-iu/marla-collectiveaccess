<?php
/* ----------------------------------------------------------------------
 * views/pageFormat/pageFooter.php : 
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 *
 * Software by Whirl-i-Gig (http://www.whirl-i-gig.com)
 * Copyright 2015-2025 Whirl-i-Gig
 *
 * For more information visit http://www.CollectiveAccess.org
 *
 * This program is free software; you may redistribute it and/or modify it under
 * the terms of the provided license as published by Whirl-i-Gig
 *
 * CollectiveAccess is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTIES whatsoever, including any implied warranty of 
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  
 *
 * This source code is free and modifiable under the terms of 
 * GNU General Public License. (http://www.gnu.org/copyleft/gpl.html). See
 * the "license.txt" file for details, or visit the CollectiveAccess web site at
 * http://www.CollectiveAccess.org
 *
 * ----------------------------------------------------------------------
 */
?>
		<div style="clear:both; height:1px;"><!-- empty --></div>
		</div><!-- end pageArea --></div><!-- end main --></div><!-- end rvt-container -->
	</main>
<?php $vb_official = function_exists('marlaOfficialBranding') && marlaOfficialBranding($this->request); ?>
<?php if ($vb_official) { ?>
		<footer class="rvt-footer rvt-theme-crimson" role="contentinfo">
			<div class="rvt-container">
				<div class="rvt-footer-resources">
					<h2 class="rvt-sr-only">Additional resources</h2>
					<div class="rvt-footer-resources__contact">
						<h3>Luddy School of<br/> Informatics, Computing, and Engineering</h3>
						<p>535 W. Michigan Street</p>
						<p>Indianapolis, IN 46202</p>
						<p><a href="mailto:luddyin@iu.edu">luddyin@iu.edu</a></p>
					</div>
					<div class="rvt-footer-resources__links">
						<div>
							<h3>Explore Luddy</h3>
							<ul>
								<li><a href="https://luddy.indianapolis.iu.edu/academics/undergraduate/media-arts/index.html">Media Arts and Science program</a></li>
								<li><a href="https://luddy.indianapolis.iu.edu/admissions/precollege/index.html">Luddy Pre-college programs</a></li>
								<li><a href="https://luddy.indianapolis.iu.edu/admissions/visit/index.html">Visit Luddy</a></li>
							</ul>
						</div>
					</div>
				</div>
				<div class="rvt-footer-social">
					<h2 class="rvt-sr-only">Social media</h2>
					<ul>
						<li><a class="rvt-social-link rvt-social-link--facebook" href="https://facebook.com/iuiluddy"><span class="rvt-sr-only">Facebook</span></a></li>
						<li><a class="rvt-social-link rvt-social-link--instagram" href="https://www.instagram.com/IUILuddy"><span class="rvt-sr-only">Instagram</span></a></li>
						<li><a class="rvt-social-link rvt-social-link--youtube" href="https://www.youtube.com/user/informaticsiupui"><span class="rvt-sr-only">YouTube</span></a></li>
					</ul>
				</div>
				<div class="rvt-footer-legal">
					<h2 class="rvt-sr-only">Legal</h2>
					<ul>
						<li><a href="https://accessibility.iu.edu/assistance/">Accessibility</a></li>
						<li><a href="https://www.iu.edu/college-scorecard.html">College Scorecard</a></li>
						<li><a href="https://iu.edu/open-to-all.html">Open to All</a></li>
						<li><a href="<?= function_exists('marlaGetMarketingUrl') ? marlaGetMarketingUrl($this->request) : 'https://marla.iu.edu'; ?>/privacy/" target="_self">Privacy Notice</a></li>
						<li><a href="https://www.iu.edu/copyright/index.html">Copyright</a> &copy; <?= date("Y"); ?> The Trustees of <a class="rvt-footer-base__link" href="https://www.iu.edu">Indiana University</a></li>
					</ul>
				</div>
			</div>
		</footer><!-- end footer -->
<?php } else { ?>
		<!-- Proof of concept footer (IU branding switch off: conf/app.conf marla_official_iu_branding) -->
		<footer class="marla-poc-footer" role="contentinfo">
			<div class="rvt-container">
				<p class="marla-poc-footer__title">MARLA ROM Collection &middot; proof of concept</p>
				<p>A prototype catalog of the Media Arts Research and Learning Arcade's holdings, built to show how the collection could be catalogued and shared. It has not been reviewed or approved by Indiana University, is not an official IU website, and does not speak for the university. Indiana University names and marks belong to The Trustees of Indiana University.</p>
				<ul class="marla-poc-footer__links">
					<li><a href="<?= function_exists('marlaGetMarketingUrl') ? marlaGetMarketingUrl($this->request) : 'https://marla.iu.edu'; ?>/">Official MARLA site</a></li>
					<li><a href="https://collectiveaccess.org/">Built with CollectiveAccess</a></li>
				</ul>
			</div>
		</footer><!-- end footer -->
<?php } ?>
		<?= TooltipManager::getLoadHTML(); ?>
		<div id="caMediaPanel" role="complementary"> 
			<div id="caMediaPanelContentArea">
			
			</div>
		</div>
		<script type="text/javascript">
			/*
				Set up the "caMediaPanel" panel that will be triggered by links in object detail
				Note that the actual <div>'s implementing the panel are located here in views/pageFormat/pageFooter.php
			*/
			var caMediaPanel;
			jQuery(document).ready(function() {
				if (caUI.initPanel) {
					caMediaPanel = caUI.initPanel({ 
						panelID: 'caMediaPanel',										/* DOM ID of the <div> enclosing the panel */
						panelContentID: 'caMediaPanelContentArea',		/* DOM ID of the content area <div> in the panel */
						onCloseCallback: function(data) {
							if(data && data.url) {
								window.location = data.url;
							}
						},
						exposeBackgroundColor: '#FFFFFF',						/* color (in hex notation) of background masking out page content; include the leading '#' in the color spec */
						exposeBackgroundOpacity: 0.7,							/* opacity of background color masking out page content; 1.0 is opaque */
						panelTransitionSpeed: 400, 									/* time it takes the panel to fade in/out in milliseconds */
						allowMobileSafariZooming: true,
						mobileSafariViewportTagID: '_msafari_viewport',
						closeButtonSelector: '.close'					/* anything with the CSS classname "close" will trigger the panel to close */
					});
				}
			});
			/*(function(e,d,b){var a=0;var f=null;var c={x:0,y:0};e("[data-toggle]").closest("li").on("mouseenter",function(g){if(f){f.removeClass("open")}d.clearTimeout(a);f=e(this);a=d.setTimeout(function(){f.addClass("open")},b)}).on("mousemove",function(g){if(Math.abs(c.x-g.ScreenX)>4||Math.abs(c.y-g.ScreenY)>4){c.x=g.ScreenX;c.y=g.ScreenY;return}if(f.hasClass("open")){return}d.clearTimeout(a);a=d.setTimeout(function(){f.addClass("open")},b)}).on("mouseleave",function(g){d.clearTimeout(a);f=e(this);a=d.setTimeout(function(){f.removeClass("open")},b)})})(jQuery,window,200);*/
		</script>
		<?= $this->render("Cookies/banner_html.php"); ?>
		<?php $vs_marla_js_v = @filemtime(__CA_THEME_DIR__ . '/assets/pawtucket/js/marla.js') ?: '1'; ?>
		<script src="<?= $this->request->getThemeUrlPath(); ?>/assets/pawtucket/js/marla.js?v=<?= $vs_marla_js_v; ?>"></script>
		<!-- Indiana University Rivet 3 JavaScript (self-hosted, see assets/vendor/) -->
		<script type="module">
			import Rivet from '<?= $this->request->getThemeUrlPath(); ?>/assets/vendor/rivet-core-3.0.0-alpha.9/rivet.js';
			Rivet.init();

			// Align the portaled header search bar flush beneath the header and focus the input when opened
			const searchDialog = document.getElementById('search-bar');
			const siteHeader = document.querySelector('header.rvt-header');
			if (searchDialog && siteHeader) {
				const syncSearchBar = () => {
					if (!searchDialog.hidden) {
						searchDialog.style.top = siteHeader.offsetHeight + 'px';
						const input = searchDialog.querySelector('input[name="search"]');
						if (input) {
							requestAnimationFrame(() => input.focus());
						}
					}
				};
				new MutationObserver(syncSearchBar).observe(searchDialog, {
					attributes: true,
					attributeFilter: ['hidden']
				});
				window.addEventListener('resize', () => {
					if (!searchDialog.hidden) {
						searchDialog.style.top = siteHeader.offsetHeight + 'px';
					}
				});
			}
		</script>
		<!-- Seamless same-tab cross-site navigation -->
		<script>
			document.addEventListener('click', function(e) {
				var a = e.target.closest('a');
				if (!a) return;
				if (e.button === 0 && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
					var href = a.getAttribute('href');
					if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
					var isMarlaHost = a.hostname === 'marla.iu.edu' || a.hostname.endsWith('lore-club.org');
					if (isMarlaHost || a.hostname === window.location.hostname || href.startsWith('/')) {
						a.target = '_self';
						if (isMarlaHost && a.hostname !== window.location.hostname) {
							e.preventDefault();
							window.location.assign(a.href);
						}
					}
				}
			}, true);
		</script>
	</body>
</html>
